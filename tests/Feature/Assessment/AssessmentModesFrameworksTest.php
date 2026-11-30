<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use App\Services\Assessment\AnswerLength;
use App\Services\Assessment\AssessmentAttemptService;
use App\Services\Assessment\Frameworks;
use App\Services\Assessment\QuizTemplates;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Đợt 3 of ADR-0036 (D3, D6, D10, D11): ba chế độ, kiểm tra từng câu khi Luyện tập, số lần nghe, lời thoại, giới hạn
 * độ dài và ghi âm, chỉ tiêu phần, mẫu đề, nhân bản đề, bộ khung và "Đang soạn cho".
 */
class AssessmentModesFrameworksTest extends TestCase
{
    use AssignsQuizzes, RefreshDatabase;

    private const ADMIN = 'https://tenant-a.localhost/admin/assessments';

    private const TEACHER = 'https://tenant-a.localhost/teacher/assessments';

    private const SITE = 'https://tenant-a.localhost';

    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];

    private int $customerId;

    private User $admin;

    private User $teacher;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'https://localhost', 'app.base_domain' => 'localhost', 'app.tenant_scheme' => 'https', 'media.disk' => 'media_local']);
        Storage::fake('media_local');
        $this->customerId = DB::table('saas_customers')->insertGetId([
            'name' => 'tenant-a', 'slug' => 'tenant-a', 'subdomain' => 'tenant-a', 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->admin = $this->createUser('customer_admin');
        $this->teacher = $this->createUser('teacher');
        $this->student = $this->createUser('student');
    }

    public function test_modes_carry_their_rules_and_practice_allows_any_number_of_attempts(): void
    {
        // Đề thi always has a time limit, at saving and at publishing.
        $this->adminJson(self::ADMIN.'/quizzes', $this->quizPayload(['assessment_type' => 'exam', 'duration_minutes' => '']))
            ->assertUnprocessable()->assertJsonValidationErrors('duration_minutes');

        $quiz = $this->quiz([$this->choiceQuestion()], ['assessment_type' => 'practice', 'max_attempts' => '', 'show_result_mode' => 'immediately']);
        $row = DB::table('core_assessment_quizzes')->find($quiz);
        $version = DB::table('core_assessment_quiz_versions')->where('quiz_id', $quiz)->first();
        $this->assertSame(['practice', null, null], [$row->assessment_type, $row->max_attempts, $version->max_attempts]);

        // Unlimited: a fourth attempt starts like the first.
        $registration = $this->register($quiz);
        $attempts = app(AssessmentAttemptService::class);
        TenantContext::set(DB::table('saas_customers')->find($this->customerId));
        foreach (range(1, 4) as $i) {
            $attempt = $attempts->start($this->customerId, $registration);
            $attempts->submit($this->customerId, (int) $attempt->id);
        }
        $this->assertSame(4, DB::table('core_assessment_attempts')->where('quiz_registration_id', $registration)->count());
        $this->actingAs($this->student)->get(self::SITE.'/assessments/my')->assertOk()->assertSeeText(__('lf.LF_assessment_quiz_type_practice'));
    }

    public function test_practice_checks_a_question_once_and_submit_keeps_that_grade(): void
    {
        $choice = $this->choiceQuestion();
        $essay = $this->question(['question_type' => 'essay', 'prompt' => 'Viết đoạn văn', 'default_points' => '4']);
        $quiz = $this->quiz([$choice, $essay], ['assessment_type' => 'practice', 'max_attempts' => '', 'show_result_mode' => 'immediately']);
        $attempt = $this->startAsStudent($this->register($quiz));
        $vq = $this->versionQuestions($quiz);
        $check = self::SITE.'/assessments/attempts/'.$attempt.'/check';

        // Nothing chosen, a hand-graded question: refused.
        $this->actingAs($this->student)->postJson($check, ['question' => $vq['single_choice']], self::AJAX)
            ->assertUnprocessable()->assertJsonValidationErrors('question');
        $this->actingAs($this->student)->postJson($check, ['question' => $vq['essay'], 'text' => 'Bài'], self::AJAX)->assertNotFound();

        // The wrong choice, checked: graded at once, then locked.
        $this->actingAs($this->student)->postJson($check, ['question' => $vq['single_choice'], 'option_keys' => [1]], self::AJAX)
            ->assertOk()->assertJsonStructure(['html']);
        $answer = DB::table('core_assessment_answers')->where('attempt_id', $attempt)->where('quiz_version_question_id', $vq['single_choice'])->first();
        $this->assertNotNull($answer->checked_at);
        $this->assertSame([0, '0.00'], [(int) $answer->is_correct, number_format((float) $answer->score, 2, '.', '')]);
        $this->actingAs($this->student)->postJson($check, ['question' => $vq['single_choice'], 'option_keys' => [2]], self::AJAX)
            ->assertUnprocessable();
        $this->actingAs($this->student)->postJson(self::SITE.'/assessments/attempts/'.$attempt.'/answers', ['question' => $vq['single_choice'], 'option_keys' => [2]], self::AJAX)
            ->assertOk();
        $this->assertSame('[1]', DB::table('core_assessment_answers')->where('id', $answer->id)->value('selected_option_keys'));

        // Submit sends the other choice again: the checked grade stays.
        $this->actingAs($this->student)->post(self::SITE.'/assessments/attempts/'.$attempt.'/submit', ['answers' => [
            $vq['single_choice'] => ['present' => '1', 'option_keys' => ['2']],
        ]])->assertRedirect();
        $this->assertSame('[1]', DB::table('core_assessment_answers')->where('id', $answer->id)->value('selected_option_keys'));
        $this->assertSame(0, (int) DB::table('core_assessment_answers')->where('id', $answer->id)->value('is_correct'));

        // Not practice: no check.
        $exam = $this->quiz([$this->choiceQuestion()]);
        $examAttempt = $this->startAsStudent($this->register($exam));
        $this->actingAs($this->student)->postJson(self::SITE.'/assessments/attempts/'.$examAttempt.'/check', [
            'question' => $this->versionQuestions($exam)['single_choice'], 'option_keys' => [2],
        ], self::AJAX)->assertNotFound();
    }

    public function test_listen_limit_is_counted_by_the_server_and_the_transcript_waits_for_the_answers(): void
    {
        $listening = $this->question(['question_type' => 'single_choice', 'prompt' => 'Nghe và chọn', 'transcript' => 'Lời thoại bí mật',
            'options' => [['text' => 'A', 'correct' => 1], ['text' => 'B', 'correct' => 0]],
            'prompt_audio_file' => UploadedFile::fake()->create('nghe.mp3', 32, 'audio/mpeg')], multipart: true);
        $plain = $this->question(['question_type' => 'single_choice', 'prompt' => 'Không nghe', 'transcript' => 'Lời không có audio',
            'options' => [['text' => 'A', 'correct' => 1], ['text' => 'B', 'correct' => 0]]]);
        $quiz = $this->quiz([$listening, $plain], ['listen_limit' => '2', 'show_result_mode' => 'immediately']);

        // The transcript is frozen only beside an audio.
        $snapshots = DB::table('core_assessment_quiz_version_questions')->orderBy('sort_order')->pluck('question_snapshot')->map(fn ($s) => json_decode($s, true));
        $this->assertSame(['Lời thoại bí mật', null], [$snapshots[0]['transcript'] ?? null, $snapshots[1]['transcript'] ?? null]);
        $this->assertSame(2, (int) DB::table('core_assessment_quiz_versions')->where('quiz_id', $quiz)->value('listen_limit'));

        $attempt = $this->startAsStudent($this->register($quiz));
        $audio = (int) $snapshots[0]['media'][0]['media_file_id'];
        $play = self::SITE.'/assessments/attempts/'.$attempt.'/plays/';
        $this->actingAs($this->student)->get(self::SITE.'/assessments/attempts/'.$attempt)->assertOk()
            ->assertSee('data-listen-left="2"', false)->assertDontSeeText('Lời thoại bí mật');
        $this->actingAs($this->student)->postJson($play.$audio, [], self::AJAX)->assertOk()->assertJson(['left' => 1]);
        $this->actingAs($this->student)->postJson($play.$audio, [], self::AJAX)->assertOk()->assertJson(['left' => 0]);
        $this->actingAs($this->student)->postJson($play.$audio, [], self::AJAX)->assertUnprocessable();
        $this->actingAs($this->student)->postJson($play.'999999', [], self::AJAX)->assertNotFound();
        $this->assertSame(2, (int) DB::table('core_assessment_attempt_media_plays')->where('attempt_id', $attempt)->value('play_count'));

        $this->actingAs($this->student)->post(self::SITE.'/assessments/attempts/'.$attempt.'/submit', ['answers' => []])->assertRedirect();
        // An exam being given: the transcript waits, with the answers, until the assignment has closed (ADR-0036 D4.8).
        $this->actingAs($this->student)->get(self::SITE.'/assessments/attempts/'.$attempt.'/result')->assertOk()->assertDontSeeText('Lời thoại bí mật');
        $this->travelTo(now()->addDays(31));
        $this->actingAs($this->student)->get(self::SITE.'/assessments/attempts/'.$attempt.'/result')->assertOk()->assertSeeText('Lời thoại bí mật');
    }

    public function test_essay_length_and_recording_limit_reach_the_paper_and_the_grader(): void
    {
        $essay = $this->question(['question_type' => 'essay', 'prompt' => 'Viết', 'answer_length_unit' => 'words',
            'answer_min_length' => '3', 'answer_max_length' => '5']);
        $speaking = $this->question(['question_type' => 'speaking', 'prompt' => 'Nói', 'recording_max_seconds' => '90']);
        $this->postQuestion(['question_type' => 'essay', 'prompt' => 'Sai thứ tự', 'answer_length_unit' => 'words',
            'answer_min_length' => '9', 'answer_max_length' => '5'])->assertUnprocessable();
        $row = DB::table('core_assessment_questions')->find($essay);
        $this->assertSame(['words', 3, 5], [$row->answer_length_unit, (int) $row->answer_min_length, (int) $row->answer_max_length]);
        $this->assertSame(90, (int) DB::table('core_assessment_questions')->where('id', $speaking)->value('recording_max_seconds'));

        $quiz = $this->quiz([$essay, $speaking]);
        $snapshots = DB::table('core_assessment_quiz_version_questions')->orderBy('sort_order')->pluck('question_snapshot')->map(fn ($s) => json_decode($s, true));
        $this->assertSame(['unit' => 'words', 'min' => 3, 'max' => 5], $snapshots[0]['answer_length']);
        $this->assertSame(90, $snapshots[1]['recording_max_seconds']);

        $attempt = $this->startAsStudent($this->register($quiz));
        $this->actingAs($this->student)->get(self::SITE.'/assessments/attempts/'.$attempt)->assertOk()
            ->assertSee('data-length-min="3"', false)->assertSee('data-record-max="90"', false);
        $this->actingAs($this->student)->post(self::SITE.'/assessments/attempts/'.$attempt.'/submit', ['answers' => [
            $this->versionQuestions($quiz)['essay'] => ['present' => '1', 'text' => 'Quá ngắn'],
        ]])->assertRedirect();
        $this->actingAs($this->admin)->get(self::ADMIN.'/results/'.$attempt)->assertOk()
            ->assertSeeText(__('lf.LF_assessment_learner_length_words', ['count' => 2]))->assertSee('ui-result-length is-off', false);

        // Counting matches the page: runs between white space; characters without the outer spaces.
        $this->assertSame([3, 5, 0], [AnswerLength::count(" Xin  chào\nbạn ", 'words'), AnswerLength::count(' a b c ', 'characters'), AnswerLength::count('  ', 'words')]);
        $this->assertSame(['short', 'long', null], [
            AnswerLength::problem('a b', ['unit' => 'words', 'min' => 3]),
            AnswerLength::problem('a b c d', ['unit' => 'words', 'max' => 3]),
            AnswerLength::problem('a b c', ['unit' => 'words', 'min' => 3, 'max' => 3]),
        ]);
    }

    public function test_templates_make_sections_with_quotas_and_the_quiz_page_follows_them(): void
    {
        // The chooser of Tổng quát offers every template, Đề trống first.
        $chooser = $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/create', self::AJAX)->assertOk();
        $chooser->assertSeeTextInOrder([__('lf.LF_assessment_quiz_template_blank'), __('lf.LF_assessment_quiz_template_topik_1'), __('lf.LF_assessment_quiz_template_thpt_math')]);
        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/create?template=thpt_math', self::AJAX)->assertOk()
            ->assertSee('name="template" value="thpt_math"', false)->assertSee('value="'.__('lf.LF_assessment_quiz_template_thpt_math').'"', false);

        $this->adminJson(self::ADMIN.'/quizzes', $this->quizPayload(['assessment_type' => 'exam', 'duration_minutes' => '90', 'template' => 'thpt_math']))->assertCreated();
        $quiz = (int) DB::table('core_assessment_quizzes')->max('id');
        $sections = DB::table('core_assessment_quiz_sections')->where('quiz_id', $quiz)->orderBy('sort_order')->get();
        $this->assertSame([[12, 'single_choice', '0.25', null], [4, 'true_false', '1.00', 'thpt_true_false'], [6, 'short_answer', '0.50', null]],
            $sections->map(fn ($s) => [(int) $s->quota_question_count, $s->quota_question_type, number_format((float) $s->quota_points, 2, '.', ''), $s->quota_scoring_method])->all());
        $this->adminJson(self::ADMIN.'/quizzes', $this->quizPayload(['template' => 'nope']))->assertUnprocessable();

        // A question added to a section with a quota takes its points; the page counts and marks what is off plan.
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/quizzes/'.$quiz.'/questions', [
            'quiz_section_id' => $sections[0]->id, 'question_ids' => [$this->choiceQuestion(), $this->question(['question_type' => 'essay', 'prompt' => 'Lạc phần'])],
        ], self::AJAX)->assertCreated();
        $this->assertSame(['0.25', '0.25'], DB::table('core_assessment_quiz_questions')->where('quiz_id', $quiz)->orderBy('sort_order')->pluck('points')
            ->map(fn ($p) => number_format((float) $p, 2, '.', ''))->all());
        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/'.$quiz)->assertOk()
            ->assertSeeText(__('lf.LF_assessment_quiz_quota_progress', ['count' => 2, 'wanted' => 12]))
            ->assertSeeText(__('lf.LF_assessment_quiz_quota_off'));

        // A quota needs its count.
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/quizzes/'.$quiz.'/sections', ['title' => 'Thêm', 'quota_question_type' => 'essay'], self::AJAX)
            ->assertUnprocessable()->assertJsonValidationErrors('quota_question_count');

        // Every template is complete: its sections have titles and known types.
        foreach (array_keys(QuizTemplates::all()) as $key) {
            $template = QuizTemplates::forQuiz($key);
            $this->assertNotEmpty($template['sections'], $key);
            $this->assertSame($template['assessment_type'] === 'exam', $template['duration_minutes'] !== null, $key);
            // A Tốt nghiệp THPT paper filled to its quotas is worth 10 points.
            if (str_starts_with($key, 'thpt_')) {
                $total = array_sum(array_map(fn (array $section) => (int) $section['quota_question_count'] * (float) $section['quota_points'], $template['sections']));
                $this->assertEqualsWithDelta(10.0, $total, 0.0001, $key);
            }
        }
    }

    public function test_duplicating_copies_the_structure_and_optionally_the_questions(): void
    {
        $kept = $this->choiceQuestion();
        $archived = $this->choiceQuestion();
        $quiz = $this->quiz([$kept, $archived], ['listen_limit' => '3']);
        DB::table('core_assessment_quiz_sections')->where('quiz_id', $quiz)->update(['quota_question_count' => 10]);
        DB::table('core_assessment_questions')->where('id', $archived)->update(['status' => 'archived']);

        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/'.$quiz.'/duplicate', self::AJAX)->assertOk()
            ->assertSeeText(__('lf.LF_assessment_quiz_duplicate_structure'));
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/quizzes/'.$quiz.'/duplicate', ['content' => 'with_questions'], self::AJAX)
            ->assertCreated()->assertJson(['message' => trans_choice('lf.LF_assessment_quiz_duplicated_skipped', 1, ['count' => 1])]);
        $copy = DB::table('core_assessment_quizzes')->orderByDesc('id')->first();
        $source = DB::table('core_assessment_quizzes')->find($quiz);
        $this->assertSame([__('lf.LF_assessment_quiz_copy_title', ['title' => $source->title]), 'draft', 0, null, 3],
            [$copy->title, $copy->status, (int) $copy->registration_open, $copy->current_version_id, (int) $copy->listen_limit]);
        $this->assertSame(10, (int) DB::table('core_assessment_quiz_sections')->where('quiz_id', $copy->id)->value('quota_question_count'));
        $this->assertSame([$kept], DB::table('core_assessment_quiz_questions')->where('quiz_id', $copy->id)->pluck('question_id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame(0, DB::table('core_assessment_quiz_versions')->where('quiz_id', $copy->id)->count());

        $this->actingAs($this->admin)->postJson(self::ADMIN.'/quizzes/'.$quiz.'/duplicate', ['content' => 'structure'], self::AJAX)
            ->assertCreated()->assertJson(['message' => __('lf.LF_assessment_quiz_duplicated')]);
        $bare = (int) DB::table('core_assessment_quizzes')->max('id');
        $this->assertSame([1, 0], [DB::table('core_assessment_quiz_sections')->where('quiz_id', $bare)->count(), DB::table('core_assessment_quiz_questions')->where('quiz_id', $bare)->count()]);

        // A teacher cannot reach another author's quiz.
        $this->actingAs($this->teacher)->postJson(self::TEACHER.'/quizzes/'.$quiz.'/duplicate', ['content' => 'structure'], self::AJAX)->assertNotFound();
    }

    public function test_first_visit_setup_and_the_framework_switcher_shape_lists_and_forms(): void
    {
        // An admin's first visit asks; a teacher never sees it.
        $this->actingAs($this->admin)->get(self::ADMIN.'/questions')->assertOk()->assertSeeText(__('lf.LF_assessment_framework_setup_title'));
        $this->actingAs($this->teacher)->get(self::TEACHER.'/questions')->assertOk()->assertDontSeeText(__('lf.LF_assessment_framework_setup_title'));
        $this->actingAs($this->teacher)->post(self::ADMIN.'/framework/setup', ['frameworks' => ['language']])->assertForbidden();

        $this->actingAs($this->admin)->post(self::ADMIN.'/framework/setup', ['frameworks' => ['upper_secondary', 'language']])->assertRedirect();
        $roots = DB::table('core_assessment_categories')->whereNull('parent_id')->orderBy('id')->get();
        $this->assertSame([['language', Frameworks::label('language')], ['upper_secondary', Frameworks::label('upper_secondary')]],
            $roots->map(fn ($r) => [$r->framework, $r->name])->all());
        $language = (int) $roots[0]->id;
        $thpt = (int) $roots[1]->id;

        // A child has no framework of its own; a root must have one.
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/categories', ['name' => 'Nghe', 'parent_id' => $language, 'status' => 'active', 'framework' => 'primary'], self::AJAX)->assertCreated();
        $child = (int) DB::table('core_assessment_categories')->max('id');
        $this->assertNull(DB::table('core_assessment_categories')->where('id', $child)->value('framework'));
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/categories', ['name' => 'Gốc', 'status' => 'active'], self::AJAX)
            ->assertUnprocessable()->assertJsonValidationErrors('framework');

        $topik = $this->question(['question_type' => 'single_choice', 'prompt' => 'Câu TOPIK', 'category_id' => $child,
            'options' => [['text' => 'A', 'correct' => 1], ['text' => 'B', 'correct' => 0]]]);
        $this->question(['question_type' => 'single_choice', 'prompt' => 'Câu THPT', 'category_id' => $thpt,
            'options' => [['text' => 'A', 'correct' => 1], ['text' => 'B', 'correct' => 0]]]);
        $this->question(['question_type' => 'single_choice', 'prompt' => 'Câu chung', 'options' => [['text' => 'A', 'correct' => 1], ['text' => 'B', 'correct' => 0]]]);

        // The first enabled framework until one is chosen; the list shows its rows and those without a category.
        $this->actingAs($this->admin)->get(self::ADMIN.'/questions')->assertOk()
            ->assertDontSeeText(__('lf.LF_assessment_framework_setup_title'))->assertSeeText(__('lf.LF_assessment_framework_current'))
            ->assertSeeText('Câu TOPIK')->assertSeeText('Câu chung')->assertDontSeeText('Câu THPT');
        $this->actingAs($this->admin)->post(self::ADMIN.'/framework', ['framework' => 'upper_secondary'])->assertRedirect();
        $this->actingAs($this->admin)->get(self::ADMIN.'/questions')->assertOk()
            ->assertSeeText('Câu THPT')->assertSeeText('Câu chung')->assertDontSeeText('Câu TOPIK');
        $this->actingAs($this->admin)->post(self::ADMIN.'/framework', ['framework' => 'primary'])->assertSessionHasErrors('framework');
        $this->assertSame('upper_secondary', DB::table('core_assessment_user_preferences')->where('user_id', $this->admin->id)->value('current_framework'));

        // A new THPT question: its types first, Thang THPT for Đúng / Sai, Kỹ năng hidden but still sent.
        $form = $this->actingAs($this->admin)->get(self::ADMIN.'/questions/create', self::AJAX)->assertOk();
        $form->assertSee('scoring: \'thpt_true_false\'', false)->assertSeeText(__('lf.LF_assessment_framework_all_types'));
        $form->assertSeeInOrder(['value="single_choice"', 'value="true_false"', 'value="short_answer"', 'value="essay"', 'value="multiple_choice"'], false);
        $this->assertMatchesRegularExpression('/<div class="ui-field"\s+hidden\s*>\s*<label class="ui-field__label" for="assessment-question-form-skill">/', $form->getContent());
        $form->assertDontSee('>Câu TOPIK', false);

        // The question of the other framework opens with its own framework.
        $this->actingAs($this->admin)->get(self::ADMIN.'/questions/'.$topik.'/edit', self::AJAX)->assertOk()
            ->assertSeeInOrder(['value="single_choice"', 'value="fill_blank"', 'value="speaking"', 'value="essay"'], false);

        // The quiz form leaves Số lần nghe off outside the listening frameworks.
        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/create?template=blank', self::AJAX)->assertOk()
            ->assertSee('name="listen_limit" disabled', false);

        // One framework left: no switcher, nothing filtered.
        DB::table('core_assessment_categories')->where('id', $language)->update(['status' => 'archived']);
        $this->actingAs($this->admin)->get(self::ADMIN.'/questions')->assertOk()
            ->assertDontSeeText(__('lf.LF_assessment_framework_current'))->assertSeeText('Câu TOPIK')->assertSeeText('Câu THPT');
    }

    public function test_skipping_the_setup_keeps_everything_general(): void
    {
        $this->actingAs($this->admin)->post(self::ADMIN.'/framework/setup', ['frameworks' => ['language'], 'skip' => 'yes'])->assertRedirect()
            ->assertSessionHas('success', __('lf.LF_assessment_framework_setup_skipped'));
        $this->assertSame(0, DB::table('core_assessment_categories')->count());
        $this->assertSame('general', DB::table('core_assessment_user_preferences')->where('user_id', $this->admin->id)->value('current_framework'));
        $this->actingAs($this->admin)->get(self::ADMIN.'/questions')->assertOk()->assertDontSeeText(__('lf.LF_assessment_framework_setup_title'));
    }

    // ---- fixtures ----

    private function adminJson(string $uri, array $data = [])
    {
        return $this->actingAs($this->admin)->postJson($uri, $data, self::AJAX);
    }

    private function quizPayload(array $overrides = []): array
    {
        return $overrides + ['title' => 'Đề đợt 3 '.uniqid(), 'assessment_type' => 'exam', 'duration_minutes' => '60', 'max_attempts' => '1',
            'show_result_mode' => 'after_grading'];
    }

    private function postQuestion(array $payload, bool $multipart = false)
    {
        $payload += ['status' => 'published', 'default_points' => '1', 'scoring_method' => 'all_or_nothing'];

        return $multipart
            ? $this->actingAs($this->admin)->post(self::ADMIN.'/questions', $payload, self::AJAX)
            : $this->adminJson(self::ADMIN.'/questions', $payload);
    }

    private function question(array $payload, bool $multipart = false): int
    {
        $this->postQuestion($payload, $multipart)->assertCreated();

        return (int) DB::table('core_assessment_questions')->max('id');
    }

    private function choiceQuestion(): int
    {
        return $this->question(['question_type' => 'single_choice', 'prompt' => 'Chọn '.uniqid(),
            'options' => [['text' => 'Sai', 'correct' => 0], ['text' => 'Đúng', 'correct' => 1]]]);
    }

    /** @param  list<int>  $questionIds */
    private function quiz(array $questionIds, array $settings = []): int
    {
        $this->adminJson(self::ADMIN.'/quizzes', $this->quizPayload($settings))->assertCreated();
        $quiz = (int) DB::table('core_assessment_quizzes')->max('id');
        $section = (int) DB::table('core_assessment_quiz_sections')->where('quiz_id', $quiz)->value('id');
        $this->adminJson(self::ADMIN.'/quizzes/'.$quiz.'/questions', ['quiz_section_id' => $section, 'question_ids' => $questionIds])->assertCreated();
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$quiz.'/publish')->assertSessionHasNoErrors();

        return $quiz;
    }

    private function register(int $quizId): int
    {
        $this->adminJson(self::ADMIN.'/assignments', $this->closingFor($quizId) + ['quiz_id' => $quizId, 'target_type' => 'students', 'student_ids' => [$this->student->id]])->assertCreated();

        return (int) DB::table('core_assessment_quiz_registrations')->max('id');
    }

    private function startAsStudent(int $registrationId): int
    {
        $this->actingAs($this->student)->post(self::SITE.'/assessments/registrations/'.$registrationId.'/start')->assertRedirect();

        return (int) DB::table('core_assessment_attempts')->where('quiz_registration_id', $registrationId)->max('id');
    }

    /** @return array<string, int> question type => version question id (the first of each type) */
    private function versionQuestions(int $quizId): array
    {
        $version = (int) DB::table('core_assessment_quizzes')->where('id', $quizId)->value('current_version_id');

        return DB::table('core_assessment_quiz_version_questions')->where('quiz_version_id', $version)->orderByDesc('sort_order')
            ->pluck('id', 'question_type')->map(fn ($id) => (int) $id)->all();
    }

    private function createUser(string $role): User
    {
        return User::forceCreate([
            'customer_id' => $this->customerId, 'name' => ucfirst($role).' '.uniqid(), 'email' => $role.'-'.uniqid().'@example.test',
            'password' => Hash::make('password123'), 'role' => $role, 'status' => 'active', 'email_verified_at' => now(),
        ]);
    }
}
