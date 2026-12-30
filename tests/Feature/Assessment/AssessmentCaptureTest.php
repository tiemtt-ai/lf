<?php

namespace Tests\Feature\Assessment;

use App\Contracts\Ai\QuestionCaptureProvider;
use App\Exceptions\QuestionCaptureFailure;
use App\Jobs\RunAssessmentCapture;
use App\Models\User;
use App\Services\Assessment\AssessmentQuestionService;
use App\Services\Assessment\Capture\AssessmentCaptureService;
use App\Services\Assessment\Capture\CaptureGate;
use App\Services\Assessment\Capture\CaptureOriginals;
use App\Services\Assessment\Capture\CaptureRunner;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\FakeQuestionCaptureProvider as Fake;
use Tests\TestCase;

/** Tạo đề từ ảnh, PDF, DOCX (ADR-0046): from the form to a draft quiz, with a provider that never leaves the machine. */
class AssessmentCaptureTest extends TestCase
{
    use RefreshDatabase;

    private const ADMIN = 'https://tenant-a.localhost/admin/assessments/quizzes/captures';

    private const TEACHER = 'https://tenant-a.localhost/teacher/assessments/quizzes/captures';

    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];

    private int $customerId;

    private User $admin;

    private User $teacher;

    private Fake $provider;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'https://localhost', 'app.base_domain' => 'localhost', 'app.tenant_scheme' => 'https', 'media.disk' => 'media_local',
            'ai.question_capture.provider' => 'openai', 'ai.question_capture.model' => config('ai.providers.openai.models.0')]);
        Storage::fake('media_local');
        $this->provider = new Fake;
        $this->app->instance(QuestionCaptureProvider::class, $this->provider);

        $this->customerId = $this->createTenant('tenant-a');
        $this->admin = $this->createUser($this->customerId, 'customer_admin');
        $this->teacher = $this->createUser($this->customerId, 'teacher');
        $this->enable($this->customerId);
    }

    public function test_photos_become_reviewed_questions_and_a_draft_quiz(): void
    {
        $this->provider->answers = [
            'exam_questions' => [
                'passages' => [['key' => 'p1', 'title' => 'Đoạn văn', 'text' => 'Nam lives in Hà Nội.', 'page' => 2, 'figures' => []]],
                'questions' => [
                    Fake::question(['number' => '1', 'section' => 'Phần I', 'prompt' => 'Tính \(1+1\)', 'options' => Fake::options('B', '1', '2', '3', '4')]),
                    Fake::question(['number' => '2', 'section' => 'Phần I', 'prompt' => "Diện tích hình bên:\n[[image:1]]", 'answer_source' => 'ai',
                        'options' => Fake::options('A', '4', '5'), 'figures' => [['page' => 1, 'x' => 100, 'y' => 200, 'width' => 400, 'height' => 300]]]),
                    Fake::question(['number' => '3', 'section' => 'Phần II', 'page' => 2, 'passage_key' => 'p1', 'type' => 'true_false', 'prompt' => 'Đúng hay sai?',
                        'statements' => [['text' => 'Nam lives in Hà Nội.', 'answer' => 'true'], ['text' => 'Nam lives in Huế.', 'answer' => 'false']]]),
                    Fake::question(['number' => '4', 'section' => 'Phần II', 'type' => 'short_answer', 'prompt' => 'Tìm x', 'answer_source' => 'none']),
                ],
            ],
            // The second pass is asked by item id and disagrees on question 2.
            'exam_answers' => function (): array {
                $id = fn (string $prompt) => (int) DB::table('core_assessment_capture_items')->where('content', 'like', '%'.$prompt.'%')->value('id');

                return ['results' => [
                    ['id' => $id('1+1'), 'answers' => ['B'], 'other_correct' => ''],
                    ['id' => $id('Diện tích'), 'answers' => ['B'], 'other_correct' => ''],
                    ['id' => $id('Đúng hay sai'), 'answers' => ['true', 'false'], 'other_correct' => ''],
                ]];
            },
        ];

        $id = $this->send($this->teacher, [$this->photo(), $this->photo()]);

        $this->assertSame(['review', 2], [$this->capture($id)->status, (int) $this->capture($id)->page_count]);
        // The second pass gets only the pages with a picture it is asked about.
        $this->assertSame([[1, 2], [1]], array_column($this->provider->calls, 'pages'));
        // SQLite takes any length; the column of ai_model_runs holds 36 characters.
        $this->assertSame([36, 36], DB::table('ai_model_runs')->pluck('correlation_id')->map(fn (string $id) => strlen($id))->all());
        // The cost is worked out although the model name has a dot in it.
        $this->assertSame([[0.007, 'USD'], [0.007, 'USD']], DB::table('ai_model_runs')->get()->map(fn ($run) => [(float) $run->estimated_cost, $run->currency])->all());
        $this->assertStringNotContainsString('"correct"', $this->provider->calls[1]['instructions']);
        $page = $this->actingAs($this->teacher)->get(self::TEACHER.'/'.$id)->assertOk()
            ->assertSee('4 câu')->assertSee('2 cần xem kỹ')->assertSee('Kiểm lại đáp án')->assertSee('Lần kiểm thứ hai ra: B.')->assertSee('Chưa có đáp án');
        $this->assertStringContainsString('/figures/0?v=', $page->getContent());
        $this->assertSame(0, DB::table('core_assessment_questions')->count());

        // Nhận các câu không có nhãn: 1 and 3; the passage of 3 comes with it.
        $this->post(self::TEACHER.'/'.$id.'/accept', [], self::AJAX)->assertOk()->assertJson(['message' => 'Đã nhận 2 câu.']);
        $passage = DB::table('core_assessment_passages')->first();
        $this->assertSame(['Đoạn văn', 'published', (int) $this->teacher->id], [$passage->title, $passage->status, (int) $passage->created_by]);
        $questions = DB::table('core_assessment_questions')->orderBy('id')->get();
        $this->assertSame([['single_choice', 'published', null, 'private'], ['true_false', 'published', (int) $passage->id, 'private']],
            $questions->map(fn ($q) => [$q->question_type, $q->status, $q->passage_id === null ? null : (int) $q->passage_id, $q->share_scope ?? 'private'])->all());

        // The picture is cut out of the page; its frame can be moved first.
        $two = $this->item($id, 'Diện tích');
        $this->get(self::TEACHER.'/'.$id.'/items/'.$two->id.'/figures/0')->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->put(self::TEACHER.'/'.$id.'/items/'.$two->id.'/figures/0', ['x' => 0.5, 'y' => 0.5, 'w' => 0.25, 'h' => 0.5], self::AJAX)->assertOk();
        $jpeg = getimagesizefromstring($this->get(self::TEACHER.'/'.$id.'/items/'.$two->id.'/figures/0')->getContent());
        $this->assertSame([200, 600], [$jpeg[0], $jpeg[1]]);
        $this->put(self::TEACHER.'/'.$id.'/items/'.$two->id.'/figures/0', ['x' => 0.5, 'y' => 0.5, 'w' => 0.001, 'h' => 0.5], self::AJAX)->assertUnprocessable();
        $this->post(self::TEACHER.'/'.$id.'/items/'.$two->id.'/accept', [], self::AJAX)->assertOk()->assertJson(['message' => 'Đã nhận, câu Sẵn sàng.']);
        $this->assertSame(1, DB::table('media_file_usages')->where('owner_type', 'assessment_question')->where('status', 'active')->count());

        // A question without an answer is kept as Nháp and stays out of the quiz.
        $four = $this->item($id, 'Tìm x');
        $this->post(self::TEACHER.'/'.$id.'/items/'.$four->id.'/accept', [], self::AJAX)->assertOk()->assertJsonFragment(['message' => __('lf.LF_assessment_capture_accepted_draft')]);
        $this->post(self::TEACHER.'/'.$id.'/items/'.$four->id.'/accept', [], self::AJAX)->assertConflict();

        $response = $this->post(self::TEACHER.'/'.$id.'/quiz', ['title' => 'Đề chép', 'assessment_type' => 'exercise'], self::AJAX)->assertCreated();
        $quiz = DB::table('core_assessment_quizzes')->first();
        $this->assertSame(['Đề chép', 'draft'], [$quiz->title, $quiz->status]);
        $this->assertStringEndsWith('/teacher/assessments/quizzes/'.$quiz->id, $response->json('redirect'));
        $this->assertStringContainsString('3 câu', $response->json('message'));
        $this->assertStringContainsString('1 câu còn Nháp', $response->json('message'));
        $this->assertSame(['Phần I', 'Phần II'], DB::table('core_assessment_quiz_sections')->orderBy('sort_order')->pluck('title')->all());
        $this->assertSame(['completed', (int) $quiz->id], [$this->capture($id)->status, (int) $this->capture($id)->quiz_id]);

        // Closed: nothing more is decided, but it can still be read.
        $this->post(self::TEACHER.'/'.$id.'/quiz', ['title' => 'Lần hai', 'assessment_type' => 'exercise'], self::AJAX)->assertConflict();
        $this->get(self::TEACHER.'/'.$id)->assertOk()->assertSee('Mở đề đã tạo')->assertDontSee('data-capture-quiz-open', false);
        $this->get(self::TEACHER)->assertOk()->assertSee('Đã tạo đề');
    }

    public function test_only_the_author_sees_a_capture(): void
    {
        $this->answerWith(Fake::question(['options' => Fake::options('A', 'x', 'y')]));
        $id = $this->send($this->teacher, [$this->photo()]);
        $item = $this->item($id, 'Câu hỏi');

        $other = $this->createTenant('tenant-b');
        $this->enable($other);
        foreach ([[$this->admin, self::ADMIN], [$this->createUser($this->customerId, 'teacher'), self::TEACHER],
            [$this->createUser($other, 'teacher'), str_replace('tenant-a', 'tenant-b', self::TEACHER)]] as [$user, $base]) {
            $this->actingAs($user);
            $this->get($base.'/'.$id)->assertNotFound();
            $this->get($base.'/'.$id.'/status', self::AJAX)->assertNotFound();
            $this->get($base.'/'.$id.'/review', self::AJAX)->assertNotFound();
            $this->get($base.'/'.$id.'/items/'.$item->id.'/figures/0')->assertNotFound();
            $this->post($base.'/'.$id.'/items/'.$item->id.'/accept', [], self::AJAX)->assertNotFound();
            $this->post($base.'/'.$id.'/accept', [], self::AJAX)->assertNotFound();
            $this->post($base.'/'.$id.'/quiz', ['title' => 'x', 'assessment_type' => 'exam'], self::AJAX)->assertNotFound();
            $this->post($base.'/'.$id.'/retry', [], self::AJAX)->assertNotFound();
            $this->delete($base.'/'.$id, [], self::AJAX)->assertNotFound();
            $this->get($base)->assertOk()->assertDontSee('data-capture="'.$id.'"', false);
        }
        $this->actingAs($this->createUser($this->customerId, 'student'))->get(self::TEACHER.'/'.$id)->assertStatus(403);
        $this->assertSame(0, DB::table('core_assessment_questions')->count());
    }

    public function test_an_item_of_another_capture_is_refused(): void
    {
        $this->answerWith(Fake::question(['options' => Fake::options('A', 'x', 'y')]));
        $first = $this->send($this->teacher, [$this->photo()]);
        $second = $this->send($this->teacher, [$this->photo()]);
        $item = DB::table('core_assessment_capture_items')->where('capture_id', $first)->value('id');

        $this->post(self::TEACHER.'/'.$second.'/items/'.$item.'/accept', [], self::AJAX)->assertNotFound();
        $this->post(self::TEACHER.'/'.$second.'/items/'.$item.'/dismiss', [], self::AJAX)->assertNotFound();
        $this->put(self::TEACHER.'/'.$second.'/items/'.$item.'/figures/0', ['x' => 0, 'y' => 0, 'w' => 1, 'h' => 1], self::AJAX)->assertNotFound();
    }

    public function test_it_is_hidden_and_refused_until_the_centre_turns_it_on(): void
    {
        $quizzes = str_replace('/captures', '', self::TEACHER);
        $this->actingAs($this->teacher)->get($quizzes)->assertOk()->assertSee('data-capture-entry', false);
        $this->get(str_replace('/quizzes/captures', '/questions', self::TEACHER))->assertOk()->assertSee('data-capture-entry', false);

        $this->artisan('assessment:capture-enable', ['customer' => $this->customerId, '--off' => true])->assertSuccessful();
        $this->get($quizzes)->assertOk()->assertDontSee('data-capture-entry', false);
        $this->get(self::TEACHER)->assertNotFound();
        $this->post(self::TEACHER, $this->form([$this->photo()]), self::AJAX)->assertNotFound();
        $this->assertSame([0, 0], [DB::table('core_assessment_captures')->count(), DB::table('media_files')->count()]);

        // On again, with another number of pages: the old right stays in the history.
        $this->enable($this->customerId, 5);
        $this->enable($this->customerId, 5);
        $this->assertSame([['20', 'inactive'], ['5', 'active']], DB::table('saas_entitlements')->orderBy('id')->get()->map(fn ($e) => [$e->entitlement_value, $e->status])->all());
        $this->artisan('assessment:capture-enable', ['customer' => $this->customerId, '--pages' => 5])->assertFailed();
    }

    public function test_the_monthly_pages_run_out(): void
    {
        $this->enable($this->customerId, 3);
        $this->answerWith(Fake::question(['options' => Fake::options('A', 'x', 'y')]));

        $first = $this->send($this->teacher, [$this->photo(), $this->photo()]);
        $this->assertSame('review', $this->capture($first)->status);
        // Two pages are used; the second pass of the first capture was free.
        $second = $this->send($this->teacher, [$this->photo(), $this->photo()]);
        $this->assertSame(['failed', 'quota'], [$this->capture($second)->status, $this->capture($second)->error_code]);
        $this->get(self::TEACHER.'/'.$second)->assertOk()->assertSee('Trung tâm đã dùng hết số trang AI của tháng này.');
        $third = $this->send($this->teacher, [$this->photo()]);
        $this->assertSame('review', $this->capture($third)->status);
    }

    public function test_a_failed_reading_says_why_and_can_be_tried_again(): void
    {
        $this->provider->answers = ['exam_questions' => new QuestionCaptureFailure('provider_busy')];
        $id = $this->send($this->teacher, [$this->photo()]);
        $this->assertSame(['failed', 'provider_busy'], [$this->capture($id)->status, $this->capture($id)->error_code]);
        $this->assertSame(0, DB::table('core_assessment_capture_items')->count());
        $this->get(self::TEACHER.'/'.$id)->assertOk()->assertSee('Dịch vụ AI đang bận.')->assertSee('Thử lại');
        $this->post(self::TEACHER.'/'.$id.'/accept', [], self::AJAX)->assertOk()->assertJson(['message' => 'Chưa nhận được câu nào.']);

        $this->answerWith(Fake::question(['options' => Fake::options('A', 'x', 'y')]));
        $this->post(self::TEACHER.'/'.$id.'/retry', [], self::AJAX)->assertOk();
        $this->assertSame(['review', null, 2], [$this->capture($id)->status, $this->capture($id)->error_code, (int) $this->capture($id)->attempt_no]);
        $this->post(self::TEACHER.'/'.$id.'/retry', [], self::AJAX)->assertConflict();
        $this->assertSame(1, DB::table('media_files')->count());

        // Pages without a question.
        $this->provider->answers = ['exam_questions' => ['passages' => [], 'questions' => []]];
        $this->assertSame('no_questions', $this->capture($this->send($this->teacher, [$this->photo()]))->error_code);
    }

    public function test_a_failed_second_pass_still_opens_the_review(): void
    {
        $this->answerWith(Fake::question(['prompt' => 'AI giải', 'answer_source' => 'ai', 'options' => Fake::options('A', 'x', 'y')]),
            Fake::question(['prompt' => 'Đáp án in sẵn', 'options' => Fake::options('A', 'x', 'y')]));
        $this->provider->answers['exam_answers'] = new QuestionCaptureFailure('provider_failed');
        $id = $this->send($this->teacher, [$this->photo()]);

        $this->assertSame('review', $this->capture($id)->status);
        $this->assertSame([['unverified'], []], [array_column(json_decode($this->item($id, 'AI giải')->flags, true), 'code'), json_decode($this->item($id, 'Đáp án in sẵn')->flags, true)]);
    }

    public function test_a_pdf_is_read_by_page_range_with_its_text_layer(): void
    {
        if (trim((string) shell_exec('command -v pdftoppm')) === '') {
            $this->markTestSkipped('Poppler is not installed.');
        }
        $this->answerWith(Fake::question(['options' => Fake::options('A', 'x', 'y')]));

        // Longer than one reading: the author is asked for a range, then tries again.
        $id = $this->send($this->teacher, [], $this->pdf(22));
        $this->assertSame(['failed', 'too_many_pages'], [$this->capture($id)->status, $this->capture($id)->error_code]);
        $this->get(self::TEACHER.'/'.$id)->assertOk()->assertSee('tối đa 20 trang')->assertSee('name="from"', false);
        $this->post(self::TEACHER.'/'.$id.'/retry', ['from' => 30, 'to' => 31], self::AJAX)->assertOk();
        $this->assertSame('page_range', $this->capture($id)->error_code);
        $this->post(self::TEACHER.'/'.$id.'/retry', ['from' => 5, 'to' => 4], self::AJAX)->assertUnprocessable();
        $this->post(self::TEACHER.'/'.$id.'/retry', ['from' => 3, 'to' => 4], self::AJAX)->assertOk();

        $this->assertSame(['review', 2], [$this->capture($id)->status, (int) $this->capture($id)->page_count]);
        $this->assertSame([1, 2], $this->provider->calls[0]['pages']);
        $this->assertSame(['Page 3', 'Page 4'], $this->provider->calls[0]['texts']);
        // The document and its two page images.
        $this->assertSame(3, DB::table('media_files')->count());
    }

    public function test_the_form_refuses_what_it_cannot_read(): void
    {
        $this->actingAs($this->teacher);
        $post = fn (array $form) => $this->post(self::TEACHER, $form, self::AJAX);
        $post($this->form([]))->assertUnprocessable()->assertJsonValidationErrors(['photos' => 'Hãy chụp ảnh hoặc chọn tệp.']);
        $post($this->form([$this->photo()], $this->pdf(1)))->assertUnprocessable()->assertJsonValidationErrors('photos');
        $post($this->form(array_fill(0, 21, UploadedFile::fake()->image('a.jpg', 20, 20))))->assertUnprocessable()->assertJsonValidationErrors('photos');
        $post($this->form([UploadedFile::fake()->createWithContent('a.exe', 'MZ')]))->assertUnprocessable();
        $post($this->form([UploadedFile::fake()->createWithContent('a.jpg', 'not an image')]))->assertUnprocessable()->assertJsonValidationErrors(['photos' => 'Không mở được ảnh 1.']);
        // A real file: the type a fake one claims comes from its name.
        $path = tempnam(sys_get_temp_dir(), 'cap');
        file_put_contents($path, 'not a pdf');
        $this->beforeApplicationDestroyed(fn () => @unlink($path));
        $post($this->form([], new UploadedFile($path, 'de.pdf', 'application/pdf', null, true)))->assertUnprocessable()->assertJsonValidationErrors('document');
        $foreign = DB::table('core_assessment_categories')->insertGetId(['customer_id' => $this->createTenant('tenant-c'), 'name' => 'Khác', 'slug' => 'khac', 'framework' => 'general',
            'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $post(['category_id' => $foreign] + $this->form([$this->photo()]))->assertUnprocessable()->assertJsonValidationErrors('category_id');
        $this->assertSame([0, 0], [DB::table('core_assessment_captures')->count(), DB::table('media_files')->count()]);
    }

    public function test_sending_twice_makes_one_capture_and_three_may_wait(): void
    {
        Queue::fake();
        $form = $this->form([$this->photo()]);
        $first = $this->actingAs($this->teacher)->post(self::TEACHER, $form, self::AJAX)->assertCreated()->json('redirect');
        $this->assertSame($first, $this->post(self::TEACHER, ['photos' => [$this->photo()]] + $form, self::AJAX)->assertCreated()->json('redirect'));
        Queue::assertPushed(RunAssessmentCapture::class, 1);

        $this->post(self::TEACHER, $this->form([$this->photo()]), self::AJAX)->assertCreated();
        $this->post(self::TEACHER, $this->form([$this->photo()]), self::AJAX)->assertCreated();
        $this->post(self::TEACHER, $this->form([$this->photo()]), self::AJAX)->assertUnprocessable()->assertJsonValidationErrors('photos');
        $id = (int) basename($first);
        $this->get(self::TEACHER.'/'.$id)->assertOk()->assertSee('data-capture-step="queued"', false);
        $this->delete(self::TEACHER.'/'.$id, [], self::AJAX)->assertConflict();
    }

    public function test_the_same_photo_is_never_shared_with_the_library_or_another_capture(): void
    {
        $this->answerWith(Fake::question(['options' => Fake::options('A', 'x', 'y')]));
        $photo = $this->photo()->getContent();
        $again = fn () => UploadedFile::fake()->createWithContent('de.jpg', $photo);
        $first = $this->send($this->teacher, [$again()]);
        $second = $this->send($this->teacher, [$again()]);
        $this->assertSame(2, DB::table('media_files')->count());
        $this->actingAs($this->admin)->get('https://tenant-a.localhost/admin/media')->assertOk()->assertDontSee('de.jpg');

        $this->actingAs($this->teacher)->delete(self::TEACHER.'/'.$first, [], self::AJAX)->assertOk();
        $this->assertNotSame('deleted', DB::table('media_files')->where('id', DB::table('media_file_usages')->where('owner_type', 'assessment_capture')->where('owner_id', $second)->value('media_file_id'))->value('status'));
        $this->get(self::TEACHER.'/'.$second)->assertOk();
    }

    public function test_deleting_and_expiring_remove_the_files_and_keep_accepted_questions(): void
    {
        $this->answerWith(Fake::question(['prompt' => 'Giữ lại', 'options' => Fake::options('A', 'x', 'y')]), Fake::question(['prompt' => 'Bỏ đi', 'options' => Fake::options('A', 'x', 'y')]));
        $id = $this->send($this->teacher, [$this->photo()]);
        $this->post(self::TEACHER.'/'.$id.'/items/'.$this->item($id, 'Giữ lại')->id.'/accept', [], self::AJAX)->assertOk();
        $empty = $this->send($this->teacher, [$this->photo()]);

        $this->artisan('assessment:capture-prune')->assertSuccessful();
        $this->assertSame(0, DB::table('core_assessment_captures')->whereNotNull('purged_at')->count());

        $this->travel(AssessmentCaptureService::KEEP_DAYS)->days();
        $this->travel(1)->minutes();
        $this->artisan('assessment:capture-prune')->assertSuccessful();

        $this->assertNull($this->capture($empty));
        $capture = $this->capture($id);
        $this->assertNotNull($capture->purged_at);
        $this->assertSame([null, null], [$capture->sources, $capture->pages]);
        $item = DB::table('core_assessment_capture_items')->where('capture_id', $id)->sole();
        $this->assertNull($item->content);
        $this->assertSame((int) DB::table('core_assessment_questions')->sole()->id, (int) $item->question_id);
        $this->assertSame(['deleted'], DB::table('media_files')->distinct()->pluck('status')->all());
        $this->assertSame([], Storage::disk('media_local')->allFiles());
        $this->get(self::TEACHER.'/'.$id)->assertNotFound();
    }

    public function test_a_capture_a_worker_dropped_is_stopped(): void
    {
        Queue::fake();
        $id = (int) basename($this->actingAs($this->teacher)->post(self::TEACHER, $this->form([$this->photo()]), self::AJAX)->json('redirect'));
        DB::table('core_assessment_captures')->where('id', $id)->update(['status' => 'reading']);
        $this->artisan('assessment:capture-prune')->assertSuccessful();
        $this->assertSame('reading', $this->capture($id)->status);
        $this->travel(61)->minutes();
        $this->artisan('assessment:capture-prune')->assertSuccessful();
        $this->assertSame(['failed', 'interrupted'], [$this->capture($id)->status, $this->capture($id)->error_code]);
    }

    public function test_putting_aside_and_restoring_a_question(): void
    {
        $this->answerWith(Fake::question(['options' => Fake::options('A', 'x', 'y')]));
        $id = $this->send($this->teacher, [$this->photo()]);
        $url = self::TEACHER.'/'.$id.'/items/'.$this->item($id, 'Câu hỏi')->id;

        $this->post($url.'/dismiss', [], self::AJAX)->assertOk()->assertJson(['message' => 'Đã bỏ câu.']);
        $this->post($url.'/accept', [], self::AJAX)->assertConflict();
        $this->post(self::TEACHER.'/'.$id.'/quiz', ['title' => 'x', 'assessment_type' => 'exam'], self::AJAX)->assertUnprocessable();
        $this->post($url.'/dismiss', ['restore' => 1], self::AJAX)->assertOk();
        $this->post($url.'/accept', [], self::AJAX)->assertOk();
    }

    public function test_new_questions_are_written_from_a_page(): void
    {
        $made = fn (string $prompt, string $level) => array_diff_key(Fake::question(['prompt' => $prompt, 'cognitive_level' => $level, 'evidence' => 'Tổng là kết quả phép cộng.',
            'options' => Fake::options('A', 'x', 'y')]), ['answer_source' => true]);
        $this->provider->answers = [
            'new_questions' => ['passages' => [], 'questions' => [$made('Câu nhận biết', 'recognition'), $made('Câu vận dụng', 'application')]],
            'exam_answers' => fn (): array => ['results' => DB::table('core_assessment_capture_items')->pluck('id')->map(fn ($id) => ['id' => (int) $id, 'answers' => ['A'], 'other_correct' => ''])->all()],
        ];
        $form = fn (array $values) => $values + ['task' => 'compose', 'levels' => ['recognition' => '1', 'comprehension' => '', 'application' => '1', 'advanced_application' => '0'],
            'types' => ['single_choice'], 'note' => ' Bám phần Ghi nhớ '] + $this->form([$this->photo()]);
        $this->actingAs($this->teacher);
        foreach ([['levels', ['levels' => ['recognition' => '0']]], ['levels', ['levels' => ['recognition' => '30', 'application' => '11']]], ['levels', ['levels' => ['hard' => '3']]],
            ['types', ['types' => []]], ['types.0', ['types' => ['speaking']]], ['task', ['task' => 'variant']]] as [$field, $values]) {
            $this->post(self::TEACHER, $form($values), self::AJAX)->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $this->get(self::TEACHER)->assertOk()->assertSee('Soạn câu mới');

        $id = (int) basename((string) $this->post(self::TEACHER, $form([]), self::AJAX)->assertCreated()->json('redirect'));
        $this->assertSame(['compose', 'review'], [$this->capture($id)->task, $this->capture($id)->status]);
        $this->assertStringContainsString('recognition: đúng 1 câu', $this->provider->calls[0]['instructions']);
        $this->assertStringContainsString('Bám phần Ghi nhớ', $this->provider->calls[0]['instructions']);
        $this->assertStringNotContainsString('comprehension:', $this->provider->calls[0]['instructions']);
        $this->get(self::TEACHER.'/'.$id)->assertOk()->assertSee('Câu do AI soạn.')->assertSee('Tổng là kết quả phép cộng.')->assertSee('Vận dụng');

        $this->post(self::TEACHER.'/'.$id.'/accept', [], self::AJAX)->assertOk()->assertJson(['message' => 'Đã nhận 2 câu.']);
        $this->assertSame(['recognition', 'application'], DB::table('core_assessment_questions')->orderBy('id')->pluck('cognitive_level')->all());
        $this->post(self::TEACHER.'/'.$id.'/quiz', ['title' => 'Đề soạn', 'assessment_type' => 'exercise'], self::AJAX)->assertCreated();

        $this->provider->answers['new_questions'] = ['passages' => [], 'questions' => []];
        $empty = (int) basename((string) $this->post(self::TEACHER, $form([]), self::AJAX)->json('redirect'));
        $this->assertSame('nothing_made', $this->capture($empty)->error_code);
        $this->get(self::TEACHER.'/'.$empty)->assertOk()->assertSee('AI chưa soạn được câu nào dùng được.');
        $this->get(self::TEACHER)->assertOk()->assertSee('Chưa soạn được');
    }

    public function test_similar_questions_join_the_group_of_their_original(): void
    {
        $original = $this->question($this->teacher, ['prompt' => 'Tính 2 + 3', 'default_points' => '2', 'cognitive_level' => 'application', 'difficulty_level' => 'hard']);
        $this->similarAnswers([$original => ['Tính 4 + 5', 'Tính 6 + 7', 'Tính 2 + 3']]);

        $this->actingAs($this->teacher)->get(str_replace('/quizzes/captures', '/questions', self::TEACHER).'?variant_of='.$original)->assertOk()->assertSee('data-similar-open', false);
        $this->get($this->similar('questions', $original), self::AJAX)->assertOk()->assertSee('name="per"', false)->assertDontSee('name="only_missing"', false);
        $this->post($this->similar('questions', $original), ['per' => 9] + $this->similarForm(), self::AJAX)->assertUnprocessable()->assertJsonValidationErrors('per');
        $this->post($this->similar('questions', $original), ['changes' => []] + $this->similarForm(), self::AJAX)->assertUnprocessable()->assertJsonValidationErrors('changes');
        $id = $this->sendSimilar($this->teacher, 'questions', $original, ['per' => 3]);

        $this->assertSame(['variant', 'review', 0], [$this->capture($id)->task, $this->capture($id)->status, (int) $this->capture($id)->page_count]);
        $this->assertSame(1, json_decode($this->capture($id)->options, true)['dropped']);
        $this->assertSame(['assessment_question_variant'], DB::table('ai_model_runs')->distinct()->pluck('purpose')->all());
        // Three candidates count as one page of the month.
        $this->assertSame(1, (int) DB::table('saas_usage_events')->sum('quantity'));
        $this->assertSame([[], []], array_column($this->provider->calls, 'pages'));
        $sent = $this->provider->calls[0]['instructions'];
        $this->assertStringContainsString('"prompt":"Tính 2 + 3"', $sent);
        $this->assertStringNotContainsString($this->teacher->name, $sent);
        $this->get(self::TEACHER.'/'.$id)->assertOk()->assertSee('Tính 2 + 3')->assertSee('Tính 4 + 5')->assertSee('đã bỏ')->assertSee('Mở nhóm câu tương đương')
            ->assertDontSee('data-capture-quiz-open', false)->assertDontSee('data-capture-sheet', false);

        $this->post(self::TEACHER.'/'.$id.'/items/'.$this->item($id, '4 + 5')->id.'/accept', [], self::AJAX)->assertOk()->assertJson(['message' => 'Đã nhận, câu Sẵn sàng.']);
        $this->post(self::TEACHER.'/'.$id.'/items/'.$this->item($id, '6 + 7')->id.'/accept', ['draft' => 1], self::AJAX)->assertOk();
        $this->assertSame([['published', '2.00', 'application', 'hard'], ['draft', '2.00', 'application', 'hard']], DB::table('core_assessment_questions')->where('variant_of_id', $original)->orderBy('id')->get()
            ->map(fn ($q) => [$q->status, number_format((float) $q->default_points, 2), $q->cognitive_level, $q->difficulty_level])->all());
        $this->post(self::TEACHER.'/'.$id.'/quiz', ['title' => 'x', 'assessment_type' => 'exercise'], self::AJAX)->assertNotFound();

        // Again: what is already in the group is told to the AI, and refused when it comes back.
        $again = $this->sendSimilar($this->teacher, 'questions', $original, ['per' => 3]);
        $this->assertSame(['failed', 'nothing_made'], [$this->capture($again)->status, $this->capture($again)->error_code]);
        $this->assertStringContainsString('"existing":["Tính 4 + 5","Tính 6 + 7"]', $this->provider->calls[2]['instructions']);
    }

    public function test_similar_questions_for_a_quiz_take_its_positions_in_order(): void
    {
        $first = $this->question($this->teacher, ['prompt' => 'Vị trí một']);
        $second = $this->question($this->teacher, ['prompt' => 'Vị trí hai']);
        $has = $this->question($this->teacher, ['prompt' => 'Vị trí ba']);
        DB::table('core_assessment_questions')->where('id', $this->question($this->teacher, ['prompt' => 'Đã có']))->update(['variant_of_id' => $has]);
        $speaking = $this->question($this->teacher, ['prompt' => 'Nói về em', 'question_type' => 'speaking', 'options' => []]);
        $quizzes = str_replace('/captures', '', self::TEACHER);
        $this->actingAs($this->teacher)->post($quizzes, ['title' => 'Luyện tập', 'assessment_type' => 'practice', 'duration_minutes' => '', 'max_attempts' => '',
            'pass_score_percentage' => '', 'show_result_mode' => 'immediately'], self::AJAX)->assertCreated();
        $quiz = (int) DB::table('core_assessment_quizzes')->max('id');
        $section = (int) DB::table('core_assessment_quiz_sections')->where('quiz_id', $quiz)->value('id');
        foreach ([$second, $speaking, $first, $has] as $question) {
            $this->post($quizzes.'/'.$quiz.'/questions', ['quiz_section_id' => $section, 'question_ids' => [$question], 'passage_ids' => []], self::AJAX)->assertSuccessful();
        }
        $this->get($quizzes.'/'.$quiz.'?tab=questions')->assertOk()->assertSee('data-similar-open', false);
        $this->get($this->similar('quizzes', $quiz), self::AJAX)->assertOk()->assertSee('Đề có 3 vị trí tạo được, trong đó 2 vị trí chưa có câu tương đương.')->assertSee('name="only_missing"', false);

        $this->similarAnswers([$second => ['Hai mới'], $first => ['Một mới'], $has => ['Ba mới']]);
        $id = $this->sendSimilar($this->teacher, 'quizzes', $quiz, ['per' => 1, 'only_missing' => 1]);
        $this->assertSame([$second, $first], json_decode($this->capture($id)->options, true)['question_ids']);
        $this->assertSame([$second, $first], DB::table('core_assessment_capture_items')->where('capture_id', $id)->orderBy('sort_order')->pluck('source_question_id')->map(fn ($q) => (int) $q)->all());
        $this->get(self::TEACHER.'/'.$id)->assertOk()->assertSee('Mở đề')->assertSee('Câu tương tự: Luyện tập');
        $all = $this->sendSimilar($this->teacher, 'quizzes', $quiz, ['per' => 1]);
        $this->assertSame([$second, $first, $has], json_decode($this->capture($all)->options, true)['question_ids']);

        // The original goes: what was made from it can no longer be accepted, the rest can.
        DB::table('core_assessment_quiz_questions')->where('question_id', $first)->delete();
        DB::table('core_assessment_questions')->where('id', $first)->delete();
        $this->post(self::TEACHER.'/'.$id.'/items/'.$this->item($id, 'Một mới')->id.'/accept', [], self::AJAX)->assertUnprocessable()->assertJsonValidationErrors('item');
        $this->post(self::TEACHER.'/'.$id.'/items/'.$this->item($id, 'Hai mới')->id.'/accept', [], self::AJAX)->assertOk();
        $this->get(self::TEACHER.'/'.$id)->assertOk();

        // An exam draws no equivalents.
        DB::table('core_assessment_quizzes')->where('id', $quiz)->update(['assessment_type' => 'exam']);
        $this->get($quizzes.'/'.$quiz.'?tab=questions')->assertOk()->assertDontSee('data-similar-open', false);
        $this->get($this->similar('quizzes', $quiz), self::AJAX)->assertNotFound();
    }

    public function test_similar_questions_need_the_authors_own_question_and_the_centres_consent(): void
    {
        $mine = $this->question($this->teacher, ['prompt' => 'Của tôi']);
        $variant = $this->question($this->teacher, ['prompt' => 'Câu tương đương']);
        DB::table('core_assessment_questions')->where('id', $variant)->update(['variant_of_id' => $mine]);
        $speaking = $this->question($this->teacher, ['prompt' => 'Nói', 'question_type' => 'speaking', 'options' => []]);
        $this->similarAnswers([$mine => ['Mới']]);

        $this->actingAs($this->createUser($this->customerId, 'teacher'));
        $this->get($this->similar('questions', $mine), self::AJAX)->assertNotFound();
        $this->post($this->similar('questions', $mine), $this->similarForm(), self::AJAX)->assertNotFound();
        $other = $this->createTenant('tenant-b');
        $this->enable($other);
        $this->actingAs($this->createUser($other, 'customer_admin'))->post(str_replace('tenant-a', 'tenant-b', $this->similar('questions', $mine, self::ADMIN)), $this->similarForm(), self::AJAX)->assertNotFound();

        $this->actingAs($this->teacher)->post($this->similar('questions', $variant), $this->similarForm(), self::AJAX)->assertNotFound();
        $this->get($this->similar('questions', $speaking), self::AJAX)->assertOk()->assertSee('Chưa tạo được từ câu này')->assertDontSee('name="per"', false);
        $this->post($this->similar('questions', $speaking), $this->similarForm(), self::AJAX)->assertUnprocessable();

        // Turned on before câu tương tự existed: pages can be read, bank questions are not sent.
        DB::table('saas_customer_settings')->where('customer_id', $this->customerId)->where('setting_key', 'like', '%assessment_question_variant')->delete();
        $this->get($this->similar('questions', $mine), self::AJAX)->assertNotFound();
        $this->post($this->similar('questions', $mine), $this->similarForm(), self::AJAX)->assertNotFound();
        $this->get(self::TEACHER)->assertOk();
        $this->assertSame([[], 0], [$this->provider->calls, DB::table('core_assessment_captures')->count()]);
    }

    public function test_an_original_of_every_type_is_sent_with_its_answer(): void
    {
        $types = [
            'multiple_choice' => ['options' => [['text' => 'a', 'correct' => 1], ['text' => 'b', 'correct' => 0], ['text' => 'c', 'correct' => 1]]],
            'true_false' => ['statements' => [['text' => 'ý đúng', 'answer' => 'true'], ['text' => 'ý sai', 'answer' => 'false']]],
            'short_answer' => ['answer_kind' => 'number', 'accepted_answers' => ['2,5']],
            'fill_blank' => ['prompt' => 'Tôi [[1]] và [[2]]', 'blanks' => [['no' => 1, 'kind' => 'input', 'accepted' => ['đi', 'chạy']],
                ['no' => 2, 'kind' => 'select', 'choices' => [['text' => 'về', 'correct' => 1], ['text' => 'ở', 'correct' => 0]]]]],
            'matching' => ['pairs' => [['left' => 'mèo', 'right' => 'cat'], ['left' => 'chó', 'right' => 'dog']], 'distractors' => ['cow']],
            'ordering' => ['order_items' => ['một', 'hai', 'ba']],
            'essay' => ['reference_answer' => 'Lời giải mẫu'],
        ];
        $answers = [
            'multiple_choice' => ['options', [['text' => 'a', 'correct' => true], ['text' => 'b', 'correct' => false], ['text' => 'c', 'correct' => true]]],
            'true_false' => ['statements', [['text' => 'ý đúng', 'answer' => 'true'], ['text' => 'ý sai', 'answer' => 'false']]],
            'short_answer' => ['accepted_answers', ['2.5']],
            'fill_blank' => ['blanks', [['no' => 1, 'kind' => 'input', 'accepted' => ['đi', 'chạy'], 'choices' => []],
                ['no' => 2, 'kind' => 'select', 'accepted' => [], 'choices' => [['text' => 'về', 'correct' => true], ['text' => 'ở', 'correct' => false]]]]],
            'matching' => ['pairs', [['left' => 'mèo', 'right' => 'cat'], ['left' => 'chó', 'right' => 'dog']]],
            'ordering' => ['order_items', ['một', 'hai', 'ba']],
            'essay' => ['reference_answer', 'Lời giải mẫu'],
        ];
        $ids = [];
        foreach ($types as $type => $values) {
            $ids[$type] = $this->question($this->teacher, $values + ['question_type' => $type, 'prompt' => 'Câu '.$type, 'options' => []]);
        }
        $service = app(CaptureOriginals::class);
        $this->assertEqualsCanonicalizing(array_values($ids), $service->eligible($this->customerId, $this->teacher)->pluck('q.id')->map(fn ($id) => (int) $id)->all());
        $sent = collect(CaptureOriginals::forProvider($service->load($this->customerId, array_values($ids))))->keyBy('question_type');
        foreach ($answers as $type => [$field, $value]) {
            $this->assertEquals($value, $sent[$type][$field], $type);
        }
        $this->assertSame(['cow'], $sent['matching']['distractors']);

        // Each can take one more of its own kind.
        foreach ($service->load($this->customerId, array_values($ids)) as $original) {
            $id = app(AssessmentQuestionService::class)->saveVariant($this->customerId, $this->teacher, $original->id, ['status' => 'published', 'content_format' => 'markup'] + $original->content);
            $this->assertSame($original->id, (int) DB::table('core_assessment_questions')->where('id', $id)->value('variant_of_id'));
            $this->assertEquals($original->content, $service->load($this->customerId, [$id])[$id]->content);
        }
    }

    public function test_a_full_group_takes_no_more(): void
    {
        $original = $this->question($this->teacher, ['prompt' => 'Gốc']);
        $this->similarAnswers([$original => ['Mới 1', 'Mới 2']]);
        $id = $this->sendSimilar($this->teacher, 'questions', $original, ['per' => 2]);
        for ($i = 0; $i < AssessmentQuestionService::VARIANT_GROUP_MAX - 2; $i++) {
            DB::table('core_assessment_questions')->where('id', $this->question($this->teacher, ['prompt' => 'Thêm '.$i]))->update(['variant_of_id' => $original]);
        }
        $this->post(self::TEACHER.'/'.$id.'/items/'.$this->item($id, 'Mới 1')->id.'/accept', [], self::AJAX)->assertOk();
        $this->post(self::TEACHER.'/'.$id.'/items/'.$this->item($id, 'Mới 2')->id.'/accept', [], self::AJAX)->assertUnprocessable();
        $this->assertSame('pending', $this->item($id, 'Mới 2')->status);
        $this->post($this->similar('questions', $original), $this->similarForm(), self::AJAX)->assertUnprocessable()->assertJsonValidationErrors('per');
    }

    public function test_a_call_that_leaves_no_answer_gives_its_pages_back(): void
    {
        $this->enable($this->customerId, 3);
        $held = fn () => DB::table('saas_usage_reservations')->whereIn('status', ['reserved', 'executing', 'settling'])->count();
        foreach ([new QuestionCaptureFailure('provider_busy'), new QuestionCaptureFailure('refused'), ['passages' => [], 'questions' => []]] as $answer) {
            $this->provider->answers = ['exam_questions' => $answer];
            $this->assertSame('failed', $this->capture($this->send($this->teacher, [$this->photo()]))->status);
            $this->assertSame(0, $held());
        }
        // The second pass fails too: its page is not kept either.
        $this->answerWith(Fake::question(['answer_source' => 'ai', 'options' => Fake::options('A', 'x', 'y')]));
        $this->provider->answers['exam_answers'] = new QuestionCaptureFailure('provider_failed');
        $id = $this->send($this->teacher, [$this->photo()]);
        $this->assertSame(['review', 0], [$this->capture($id)->status, $held()]);
        $this->assertSame(1.0, (float) DB::table('saas_usage_events')->sum('quantity'));

        // A worker that died during the first call: its run never ended. The page stays held while the attempt is open, and
        // comes back when the clean-up closes it.
        $this->provider->answers = ['exam_questions' => new QuestionCaptureFailure('provider_busy')];
        $dead = $this->send($this->teacher, [$this->photo()]);
        $run = DB::table('ai_model_runs')->orderByDesc('id')->first();
        DB::table('ai_model_runs')->where('id', $run->id)->update(['status' => 'running', 'error_code' => null, 'completed_at' => null]);
        DB::table('saas_usage_reservations')->where('source_type', 'ai_model_run')->where('source_id', $run->id)->update(['status' => 'executing', 'settled_at' => null, 'reconciled_at' => null]);
        DB::table('core_assessment_captures')->where('id', $dead)->update(['status' => 'reading', 'error_code' => null]);
        app(CaptureGate::class)->settle($this->customerId);
        $this->assertSame(1, $held());
        $this->travel(61)->minutes();
        $this->artisan('assessment:capture-prune')->assertSuccessful();
        $this->assertSame([['failed', 'interrupted'], 0], [[$this->capture($dead)->status, $this->capture($dead)->error_code], $held()]);
        $this->assertSame(1.0, (float) DB::table('saas_usage_events')->sum('quantity'));
    }

    public function test_a_category_archived_since_does_not_stop_the_review(): void
    {
        $category = DB::table('core_assessment_categories')->insertGetId(['customer_id' => $this->customerId, 'name' => 'Toán 7', 'slug' => 'toan-7', 'framework' => 'general',
            'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $this->provider->answers = ['exam_questions' => [
            'passages' => [['key' => 'p', 'title' => 'Bài đọc', 'text' => 'Nội dung.', 'page' => 1, 'figures' => []]],
            'questions' => [Fake::question(['prompt' => 'Trước', 'options' => Fake::options('A', 'x', 'y')]),
                Fake::question(['prompt' => 'Sau', 'passage_key' => 'p', 'options' => Fake::options('A', 'x', 'y')])],
        ]];
        $response = $this->actingAs($this->teacher)->post(self::TEACHER, ['category_id' => $category] + $this->form([$this->photo()]), self::AJAX)->assertCreated();
        $id = (int) basename((string) $response->json('redirect'));
        $this->post(self::TEACHER.'/'.$id.'/items/'.$this->item($id, 'Trước')->id.'/accept', [], self::AJAX)->assertOk();

        DB::table('core_assessment_categories')->where('id', $category)->update(['status' => 'archived']);
        $this->post(self::TEACHER.'/'.$id.'/accept', [], self::AJAX)->assertOk()->assertJson(['message' => 'Đã nhận 1 câu.']);
        $this->assertSame([$category, null], DB::table('core_assessment_questions')->orderBy('id')->pluck('category_id')->all());
        $this->assertNull(DB::table('core_assessment_passages')->value('category_id'));
        $this->post(self::TEACHER.'/'.$id.'/quiz', ['title' => 'Đề', 'assessment_type' => 'exercise'], self::AJAX)->assertCreated();
        $this->assertNull(DB::table('core_assessment_quizzes')->value('category_id'));
    }

    public function test_trying_again_waits_for_the_page_images_of_the_earlier_attempt(): void
    {
        if (trim((string) shell_exec('command -v pdftoppm')) === '') {
            $this->markTestSkipped('Poppler is not installed.');
        }
        $this->provider->answers = ['exam_questions' => new QuestionCaptureFailure('provider_busy')];
        $id = $this->send($this->teacher, [], $this->pdf(2));
        $pages = array_column(json_decode($this->capture($id)->pages, true), 'media_file_id');
        $this->assertSame(['failed', 2], [$this->capture($id)->status, count($pages)]);

        // Thử lại at once: the page images are still being scanned.
        DB::table('media_files')->whereIn('id', $pages)->update(['status' => 'processing']);
        $this->answerWith(Fake::question(['options' => Fake::options('A', 'x', 'y')]));
        Queue::fake();
        $this->post(self::TEACHER.'/'.$id.'/retry', [], self::AJAX)->assertOk();
        $run = function () use ($id): bool {
            $previous = TenantContext::customer();
            TenantContext::set(DB::table('saas_customers')->where('id', $this->customerId)->first());
            try {
                return app(CaptureRunner::class)->run($this->customerId, $id, 2);
            } finally {
                TenantContext::set($previous);
            }
        };
        $this->assertFalse($run());
        $this->assertSame('queued', $this->capture($id)->status);
        DB::table('media_files')->whereIn('id', $pages)->update(['status' => 'ready']);
        $this->assertTrue($run());
        $this->assertSame(['review', null], [$this->capture($id)->status, $this->capture($id)->error_code]);
    }

    /** @param  array<int, list<string>>  $prompts  original id => new prompts */
    private function similarAnswers(array $prompts): void
    {
        $this->provider->answers = [
            'similar_questions' => ['questions' => collect($prompts)->flatMap(fn (array $list, int $id) => array_map(fn (string $prompt) => ['original_id' => $id]
                + array_diff_key(Fake::question(['prompt' => $prompt, 'options' => Fake::options('B', 'Sai', 'Đúng')]), ['type' => true, 'answer_source' => true]), $list))->all()],
            'exam_answers' => fn (): array => ['results' => DB::table('core_assessment_capture_items')->pluck('id')->map(fn ($id) => ['id' => (int) $id, 'answers' => ['B'], 'other_correct' => ''])->all()],
        ];
    }

    private function similar(string $from, int $id, string $base = self::TEACHER): string
    {
        return $base.'/similar/'.$from.'/'.$id;
    }

    private function similarForm(): array
    {
        return ['capture_uuid' => (string) Str::uuid(), 'per' => 2, 'changes' => ['numbers', 'context'], 'note' => ''];
    }

    private function sendSimilar(User $user, string $from, int $sourceId, array $values): int
    {
        $response = $this->actingAs($user)->post($this->similar($from, $sourceId), $values + $this->similarForm(), self::AJAX);
        $this->assertSame(201, $response->status(), (string) $response->getContent());

        return (int) basename((string) $response->json('redirect'));
    }

    /** A published question of `$author`; a choice question has its second choice right. */
    private function question(User $author, array $values): int
    {
        return app(AssessmentQuestionService::class)->save($this->customerId, $author, null, $values + ['question_type' => 'single_choice', 'status' => 'published', 'content_format' => 'markup',
            'category_id' => null, 'skill_type' => null, 'difficulty_level' => null, 'explanation' => null, 'reference_answer' => null,
            'default_points' => '1', 'options' => [['text' => 'Sai', 'correct' => 0], ['text' => 'Đúng', 'correct' => 1]]]);
    }

    private function answerWith(array ...$questions): void
    {
        $this->provider->answers = ['exam_questions' => ['passages' => [], 'questions' => $questions]];
    }

    /** @param  list<UploadedFile>  $photos */
    private function send(User $user, array $photos, ?UploadedFile $document = null): int
    {
        $response = $this->actingAs($user)->post($user->role === 'teacher' ? self::TEACHER : self::ADMIN, $this->form($photos, $document), self::AJAX);
        $this->assertSame(201, $response->status(), (string) $response->getContent());

        return (int) basename((string) $response->json('redirect'));
    }

    private function form(array $photos, ?UploadedFile $document = null): array
    {
        return ['capture_uuid' => (string) Str::uuid(), 'title' => 'Đề giữa kỳ'] + ($photos === [] ? [] : ['photos' => $photos]) + ($document === null ? [] : ['document' => $document]);
    }

    private function photo(): UploadedFile
    {
        $image = imagecreatetruecolor(800, 1200);
        imagefill($image, 0, 0, imagecolorallocate($image, random_int(0, 255), random_int(0, 255), random_int(0, 255)));
        ob_start();
        imagejpeg($image);

        return UploadedFile::fake()->createWithContent('trang.jpg', (string) ob_get_clean());
    }

    /** A PDF whose page n reads "Page n". */
    private function pdf(int $pages): UploadedFile
    {
        $objects = ['<< /Type /Catalog /Pages 2 0 R >>', '', '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>'];
        $kids = [];
        for ($n = 1; $n <= $pages; $n++) {
            $text = "BT /F1 24 Tf 72 700 Td (Page {$n}) Tj ET";
            $objects[] = '<< /Length '.strlen($text)." >>\nstream\n{$text}\nendstream";
            $objects[] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R >> >> /Contents '.count($objects).' 0 R >>';
            $kids[] = count($objects).' 0 R';
        }
        $objects[1] = '<< /Type /Pages /Kids ['.implode(' ', $kids).'] /Count '.$pages.' >>';
        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $i => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($i + 1)." 0 obj\n{$object}\nendobj\n";
        }
        $start = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n".implode('', array_map(fn (int $offset) => sprintf("%010d 00000 n \n", $offset), $offsets));

        return UploadedFile::fake()->createWithContent('de.pdf', $pdf.'trailer << /Size '.(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n{$start}\n%%EOF");
    }

    private function capture(int $id): ?object
    {
        return DB::table('core_assessment_captures')->where('id', $id)->first();
    }

    private function item(int $captureId, string $text): object
    {
        return DB::table('core_assessment_capture_items')->where('capture_id', $captureId)->where('content', 'like', '%'.$text.'%')->first();
    }

    private function enable(int $customerId, int $pages = 20): void
    {
        $this->artisan('assessment:capture-enable', ['customer' => $customerId, '--pages' => $pages, '--accept-retention' => true])->assertSuccessful();
    }

    private function createTenant(string $slug): int
    {
        return DB::table('saas_customers')->insertGetId([
            'name' => $slug, 'slug' => $slug, 'subdomain' => $slug, 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function createUser(int $customerId, string $role): User
    {
        return User::forceCreate([
            'customer_id' => $customerId, 'name' => $role.' '.uniqid(), 'email' => $role.'-'.uniqid().'@example.test',
            'password' => Hash::make('password123'), 'role' => $role, 'status' => 'active', 'email_verified_at' => now(),
        ]);
    }
}
