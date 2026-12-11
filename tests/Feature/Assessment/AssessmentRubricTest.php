<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use App\Services\Assessment\AssessmentAttemptService;
use App\Services\Assessment\AssessmentRubricService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Tiêu chí chấm (ADR-0026): rubrics owned like questions (teachers also use the admins'), chosen on essay / speaking
 * questions, frozen into the version on publish, graded per criterion and scaled to the question's points, shown to
 * the student with the feedback.
 */
class AssessmentRubricTest extends TestCase
{
    use AssignsQuizzes, RefreshDatabase;

    private const ADMIN = 'https://tenant-a.localhost/admin/assessments';

    private const TEACHER = 'https://tenant-a.localhost/teacher/assessments';

    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];

    private int $customerId;

    private User $admin;

    private User $teacher;

    private User $otherTeacher;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'https://localhost', 'app.base_domain' => 'localhost', 'app.tenant_scheme' => 'https']);

        $this->customerId = $this->createTenant('tenant-a');
        $this->admin = $this->createUser($this->customerId, 'customer_admin');
        $this->teacher = $this->createUser($this->customerId, 'teacher');
        $this->otherTeacher = $this->createUser($this->customerId, 'teacher');
        $this->student = $this->createUser($this->customerId, 'student');
    }

    public function test_rubric_form_saves_criteria_and_total_and_refuses_bad_rows(): void
    {
        $this->actingAs($this->teacher)->get(self::TEACHER.'/rubrics/create', self::AJAX)->assertOk()
            ->assertSee('items[', false)->assertDontSeeText(trans_choice('lf.LF_assessment_rubric_in_use', 1, ['count' => 1]));

        $id = $this->rubric($this->teacher, self::TEACHER, 'Viết câu 54', [
            ['title' => 'Nội dung', 'max_points' => '12', 'description' => 'Đủ ý'],
            ['title' => '', 'max_points' => '', 'description' => ''],
            ['title' => 'Bố cục', 'max_points' => '12'],
            ['title' => 'Ngôn ngữ', 'max_points' => '26'],
        ]);

        $rubric = DB::table('core_assessment_rubrics')->find($id);
        $this->assertSame(['50.00', $this->teacher->id, 'active'], [number_format((float) $rubric->total_points, 2, '.', ''), (int) $rubric->created_by, $rubric->status]);
        $this->assertSame(['Nội dung', 'Bố cục', 'Ngôn ngữ'], DB::table('core_assessment_rubric_items')->where('rubric_id', $id)->orderBy('sort_order')->pluck('title')->all());
        $this->assertSame([1, 2, 3], DB::table('core_assessment_rubric_items')->where('rubric_id', $id)->orderBy('sort_order')->pluck('sort_order')->map(fn ($v) => (int) $v)->all());

        $post = fn (array $items) => $this->actingAs($this->teacher)->postJson(self::TEACHER.'/rubrics', [
            'title' => 'Lỗi', 'status' => 'active', 'items' => $items,
        ], self::AJAX);
        $post([])->assertUnprocessable()->assertJsonValidationErrors('items');
        $post([['title' => 'Chỉ có tên', 'max_points' => '']])->assertUnprocessable()->assertJsonValidationErrors('items[0][max_points]');
        $post([['title' => '', 'max_points' => '3']])->assertUnprocessable()->assertJsonValidationErrors('items[0][title]');
        // A criterion's own error names its row and the input's own name, which the form marks (rà UI 2026-12-03).
        $post([['title' => 'Đúng', 'max_points' => '2'], ['title' => 'Điểm 0', 'max_points' => '0']])->assertUnprocessable()
            ->assertJsonValidationErrors(['items[1][max_points]' => __('lf.LF_assessment_rubric_error_item_row', [
                'row' => 2, 'message' => __('validation.gt.numeric', ['attribute' => __('lf.LF_assessment_rubric_item_points'), 'value' => 0]),
            ])])->assertJsonMissingValidationErrors('items.1.max_points');

        // Editing rewrites the criteria and the total.
        $this->actingAs($this->teacher)->putJson(self::TEACHER.'/rubrics/'.$id, [
            'title' => 'Viết câu 54', 'status' => 'active', 'items' => [['title' => 'Chung', 'max_points' => '10']],
        ], self::AJAX)->assertOk();
        $this->assertEquals(10, (float) DB::table('core_assessment_rubrics')->where('id', $id)->value('total_points'));
        $this->assertSame(1, DB::table('core_assessment_rubric_items')->where('rubric_id', $id)->count());
    }

    public function test_teachers_use_their_own_and_admin_rubrics_and_edit_only_their_own(): void
    {
        $adminRubric = $this->rubric($this->admin, self::ADMIN, 'Chuẩn trung tâm');
        $mine = $this->rubric($this->teacher, self::TEACHER, 'Của tôi');
        $other = $this->rubric($this->otherTeacher, self::TEACHER, 'Của người khác');

        $this->actingAs($this->teacher)->get(self::TEACHER.'/rubrics')->assertOk()
            ->assertSee('Chuẩn trung tâm')->assertSee('Của tôi')->assertDontSee('Của người khác')
            ->assertSee(self::TEACHER.'/rubrics/'.$mine.'/edit', false)
            ->assertDontSee(self::TEACHER.'/rubrics/'.$adminRubric.'/edit', false);
        $this->actingAs($this->admin)->get(self::ADMIN.'/rubrics')->assertOk()->assertSee('Của người khác');
        // Lọc Kỹ năng (Owner 2026-12-06): every rubric here is Viết; one set to Nói shows alone under Nói.
        DB::table('core_assessment_rubrics')->where('id', $mine)->update(['skill_type' => 'speaking']);
        $this->actingAs($this->teacher)->get(self::TEACHER.'/rubrics?skill_type=speaking')->assertOk()
            ->assertSee('Của tôi')->assertDontSee('Chuẩn trung tâm');
        $this->actingAs($this->teacher)->get(self::TEACHER.'/rubrics?skill_type=writing')->assertOk()
            // "Của tôi" is also the Nguồn filter's option (ADR-0041 D6.4), so the row is matched by its title.
            ->assertSee('Chuẩn trung tâm')->assertDontSee('title="Của tôi"', false)
            ->assertSee('name="skill_type"', false);
        DB::table('core_assessment_rubrics')->where('id', $mine)->update(['skill_type' => 'writing']);

        $this->actingAs($this->teacher)->get(self::TEACHER.'/rubrics/'.$adminRubric.'/edit', self::AJAX)->assertNotFound();
        // Xem (rà Kiểm tra 2026-12-05): the teacher reads an admin's rubric it may use, never another teacher's.
        $this->actingAs($this->teacher)->get(self::TEACHER.'/rubrics')->assertOk()
            ->assertSee(self::TEACHER.'/rubrics/'.$adminRubric.'"', false);
        $this->actingAs($this->teacher)->get(self::TEACHER.'/rubrics/'.$adminRubric, self::AJAX)->assertOk()
            ->assertSeeText('Chuẩn trung tâm')->assertDontSee('name="items[', false);
        $this->actingAs($this->teacher)->get(self::TEACHER.'/rubrics/'.$other, self::AJAX)->assertNotFound();
        $this->actingAs($this->teacher)->get(self::TEACHER.'/rubrics/'.$adminRubric)->assertNotFound();
        $this->actingAs($this->teacher)->putJson(self::TEACHER.'/rubrics/'.$adminRubric, [
            'title' => 'Đổi', 'status' => 'active', 'items' => [['title' => 'A', 'max_points' => '1']],
        ], self::AJAX)->assertNotFound();
        $this->actingAs($this->teacher)->post(self::TEACHER.'/rubrics/'.$other.'/toggle-status')->assertNotFound();
        $this->actingAs($this->teacher)->deleteJson(self::TEACHER.'/rubrics', ['ids' => [$adminRubric]], self::AJAX)->assertNotFound();

        // The question form offers exactly the usable active rubrics.
        $this->actingAs($this->teacher)->get(self::TEACHER.'/questions/create', self::AJAX)->assertOk()
            ->assertSee('name="rubric_id"', false)->assertSee('Chuẩn trung tâm')->assertSee('Của tôi')->assertDontSee('Của người khác');

        // Picking: own and admin rubrics yes, another teacher's no, an archived one no.
        $this->question($this->teacher, ['rubric_id' => $adminRubric])->assertCreated();
        $this->question($this->teacher, ['rubric_id' => $other])->assertUnprocessable()->assertJsonValidationErrors('rubric_id');
        $this->actingAs($this->teacher)->post(self::TEACHER.'/rubrics/'.$mine.'/toggle-status')->assertRedirect();
        $this->assertSame('archived', DB::table('core_assessment_rubrics')->where('id', $mine)->value('status'));
        $this->question($this->teacher, ['rubric_id' => $mine])->assertUnprocessable()->assertJsonValidationErrors('rubric_id');

        $this->actingAs($this->student)->get(self::TEACHER.'/rubrics')->assertForbidden();
    }

    public function test_the_form_keeps_a_rubric_the_teacher_may_not_choose(): void
    {
        $other = $this->rubric($this->otherTeacher, self::TEACHER, 'Của người khác');
        $this->question($this->teacher, [])->assertCreated();
        $questionId = (int) DB::table('core_assessment_questions')->max('id');

        // An admin may pick any rubric of the tenant, here another teacher's, on this teacher's question.
        $this->actingAs($this->admin)->putJson(self::ADMIN.'/questions/'.$questionId, $this->questionPayload(['rubric_id' => $other]), self::AJAX)->assertOk();

        // The owner's form still offers it, selected; saving untouched keeps it, and it stays out of new questions.
        $this->actingAs($this->teacher)->get(self::TEACHER.'/questions/'.$questionId.'/edit', self::AJAX)->assertOk()
            ->tap(fn ($response) => $this->assertMatchesRegularExpression('/<option value="'.$other.'" [^>]*selected/', $response->getContent()));
        $this->actingAs($this->teacher)->putJson(self::TEACHER.'/questions/'.$questionId, $this->questionPayload(['rubric_id' => $other]), self::AJAX)->assertOk();
        $this->assertSame($other, (int) DB::table('core_assessment_questions')->where('id', $questionId)->value('rubric_id'));
        $this->actingAs($this->teacher)->get(self::TEACHER.'/questions/create', self::AJAX)->assertOk()->assertDontSee('Của người khác');

        // Its creator no longer counts as an admin: the same holds for an admin's rubric.
        $adminRubric = $this->rubric($this->admin, self::ADMIN, 'Chuẩn cũ');
        $this->actingAs($this->teacher)->putJson(self::TEACHER.'/questions/'.$questionId, $this->questionPayload(['rubric_id' => $adminRubric]), self::AJAX)->assertOk();
        DB::table('users')->where('id', $this->admin->id)->update(['role' => 'teacher']);
        $this->actingAs($this->teacher)->get(self::TEACHER.'/questions/'.$questionId.'/edit', self::AJAX)->assertOk()
            ->tap(fn ($response) => $this->assertMatchesRegularExpression('/<option value="'.$adminRubric.'" [^>]*selected/', $response->getContent()));
    }

    public function test_question_keeps_its_rubric_only_for_essay_and_speaking_and_blocks_deleting_it(): void
    {
        $rubric = $this->rubric($this->teacher, self::TEACHER, 'Nói');

        $this->question($this->teacher, ['question_type' => 'single_choice', 'rubric_id' => $rubric,
            'options' => [['text' => 'A', 'correct' => 1], ['text' => 'B', 'correct' => 0]]])->assertCreated();
        $this->assertNull(DB::table('core_assessment_questions')->max('rubric_id'));

        $this->question($this->teacher, ['question_type' => 'speaking', 'rubric_id' => $rubric])->assertCreated();
        $questionId = (int) DB::table('core_assessment_questions')->max('id');
        $this->assertSame($rubric, (int) DB::table('core_assessment_questions')->where('id', $questionId)->value('rubric_id'));

        // Archived: the question keeps it when saved untouched.
        $this->actingAs($this->teacher)->post(self::TEACHER.'/rubrics/'.$rubric.'/toggle-status');
        $this->actingAs($this->teacher)->putJson(self::TEACHER.'/questions/'.$questionId, $this->questionPayload(['question_type' => 'speaking', 'rubric_id' => $rubric]), self::AJAX)->assertOk();
        $this->assertSame($rubric, (int) DB::table('core_assessment_questions')->where('id', $questionId)->value('rubric_id'));

        $this->actingAs($this->teacher)->deleteJson(self::TEACHER.'/rubrics', ['ids' => [$rubric]], self::AJAX)->assertStatus(409);
        // Still ticked on the list for Chia sẻ, never for Xóa (ADR-0041 Amendment 1.3).
        $this->actingAs($this->teacher)->get(self::TEACHER.'/rubrics')->assertOk()
            ->assertSee('data-ui-bulk-item data-ui-bulk-no-delete value="'.$rubric.'"', false)
            ->assertSee(e(__('lf.LF_assessment_rubric_bulk_delete_blocked')), false);
        // Its form says what saving will change (rà UI 2026-12-03).
        $this->actingAs($this->teacher)->get(self::TEACHER.'/rubrics/'.$rubric.'/edit', self::AJAX)->assertOk()
            ->assertSeeText(trans_choice('lf.LF_assessment_rubric_in_use', 1, ['count' => 1]));
        $this->assertSame(1, DB::table('core_assessment_rubrics')->count());

        // Becoming an objective question drops the rubric; then it can be deleted.
        $this->actingAs($this->teacher)->putJson(self::TEACHER.'/questions/'.$questionId, $this->questionPayload(['question_type' => 'short_answer', 'rubric_id' => $rubric, 'accepted_answers' => ['x']]), self::AJAX)->assertOk();
        $this->assertNull(DB::table('core_assessment_questions')->where('id', $questionId)->value('rubric_id'));
        $this->actingAs($this->teacher)->deleteJson(self::TEACHER.'/rubrics', ['ids' => [$rubric]], self::AJAX)->assertOk();
        $this->assertSame(0, DB::table('core_assessment_rubric_items')->count());
    }

    public function test_publish_freezes_the_rubric_and_grading_scales_criteria_to_the_question_points(): void
    {
        $rubric = $this->rubric($this->admin, self::ADMIN, 'Viết câu 54', [
            ['title' => 'Nội dung', 'max_points' => '12', 'description' => 'Đủ ý'],
            ['title' => 'Bố cục', 'max_points' => '12'],
            ['title' => 'Ngôn ngữ', 'max_points' => '26'],
        ]);
        $this->question($this->admin, ['question_type' => 'essay', 'rubric_id' => $rubric, 'default_points' => '10'], self::ADMIN)->assertCreated();
        $essay = (int) DB::table('core_assessment_questions')->max('id');
        $quiz = $this->publishQuiz($this->admin, [$essay]);

        $vq = DB::table('core_assessment_quiz_version_questions')->where('question_id', $essay)->first();
        $snapshot = json_decode((string) $vq->rubric_snapshot, true);
        $this->assertSame(['Viết câu 54', 50.0], [$snapshot['title'], (float) $snapshot['total_points']]);
        $this->assertSame([[1, 'Nội dung', 12.0], [2, 'Bố cục', 12.0], [3, 'Ngôn ngữ', 26.0]],
            array_map(fn ($item) => [$item['key'], $item['title'], (float) $item['max_points']], $snapshot['items']));

        // Editing the rubric later changes nothing in the published version.
        $this->actingAs($this->admin)->putJson(self::ADMIN.'/rubrics/'.$rubric, [
            'title' => 'Đã đổi', 'status' => 'active', 'items' => [['title' => 'Một', 'max_points' => '5']],
        ], self::AJAX)->assertOk();
        $this->assertSame($vq->rubric_snapshot, DB::table('core_assessment_quiz_version_questions')->where('id', $vq->id)->value('rubric_snapshot'));

        $this->assignQuiz($this->admin, $quiz, [$this->student])->assertCreated();
        TenantContext::set(DB::table('saas_customers')->find($this->customerId));
        $attempts = app(AssessmentAttemptService::class);
        $attempt = $attempts->start($this->customerId, (int) DB::table('core_assessment_quiz_registrations')->max('id'));
        $attempts->saveAnswer($this->customerId, $attempt->id, $vq->id, ['text' => 'Bài viết']);
        $attempts->submit($this->customerId, $attempt->id);
        $answer = DB::table('core_assessment_answers')->where('attempt_id', $attempt->id)->first();
        $grade = self::ADMIN.'/results/'.$attempt->id.'/answers/'.$answer->id.'/grade';

        $this->actingAs($this->admin)->get(self::ADMIN.'/results/'.$attempt->id)->assertOk()
            ->assertSee('name="criteria[1]"', false)->assertSee('name="criteria[3]"', false)->assertSee('Đủ ý');

        // Every criterion is required and stays within its maximum.
        $this->actingAs($this->admin)->post($grade, ['criteria' => [1 => '10', 2 => '10']])->assertSessionHasErrors('criteria.3');
        $this->actingAs($this->admin)->post($grade, ['criteria' => [1 => '13', 2 => '10', 3 => '20']])->assertSessionHasErrors('criteria.1');
        $this->assertSame(0, DB::table('core_assessment_gradings')->count());

        // 40 / 50 on a 10-point question → 8; a plain score sent alongside is ignored.
        $this->actingAs($this->admin)->post($grade, ['score' => '10', 'criteria' => [1 => '10', 2 => '10', 3 => '20'], 'feedback' => 'Khá'])
            ->assertSessionHasNoErrors();
        $grading = DB::table('core_assessment_gradings')->where('is_current', true)->first();
        $this->assertEquals(8, (float) $grading->score);
        $this->assertSame([['key' => 1, 'score' => 10], ['key' => 2, 'score' => 10], ['key' => 3, 'score' => 20]],
            array_map(fn ($row) => ['key' => $row['key'], 'score' => (int) $row['score']], json_decode((string) $grading->rubric_result, true)));
        $this->assertEquals(8, (float) DB::table('core_assessment_attempts')->where('id', $attempt->id)->value('score'));

        // The student sees each criterion with the feedback once graded and the exam has closed (ADR-0036 D4.8).
        $this->travelTo(now()->addDays(31));
        $this->actingAs($this->student)->get('https://tenant-a.localhost/assessments/attempts/'.$attempt->id.'/result')->assertOk()
            ->assertSee('Viết câu 54')->assertSee('Ngôn ngữ')->assertSee('20 / 26')->assertSee('Khá');
    }

    public function test_score_rounds_and_never_exceeds_the_question_points(): void
    {
        $snapshot = ['total_points' => 3, 'items' => [['key' => 1, 'title' => 'A', 'max_points' => 1], ['key' => 2, 'title' => 'B', 'max_points' => 2]]];

        $this->assertSame(6.67, AssessmentRubricService::score($snapshot, [1 => 1, 2 => 1], 10)['score']);
        $this->assertSame(10.0, AssessmentRubricService::score($snapshot, [1 => 1, 2 => 2], 10)['score']);
        $this->expectException(ValidationException::class);
        AssessmentRubricService::score($snapshot, [1 => '0.555', 2 => 1], 10);
    }

    public function test_a_rubric_sits_in_a_category_to_sort_and_filter_only(): void
    {
        // ADR-0026 Amendment 1.1: Danh mục and Kỹ năng are two optional labels; neither limits the questions a rubric serves.
        $math = $this->category('Toán');
        $geometry = $this->category('Hình học', $math);
        $literature = $this->category('Ngữ văn');
        $archived = $this->category('Cũ', null, 'archived');
        $payload = fn (string $title, ?int $category) => [
            'title' => $title, 'status' => 'active', 'category_id' => $category,
            'items' => [['title' => 'Lập luận', 'max_points' => '5']],
        ];

        // A teacher files a rubric under an active category; an archived one is refused for a new choice.
        $this->actingAs($this->teacher)->postJson(self::TEACHER.'/rubrics', $payload('Lời giải hình', $geometry), self::AJAX)->assertCreated();
        $geometryRubric = (int) DB::table('core_assessment_rubrics')->max('id');
        $this->actingAs($this->teacher)->postJson(self::TEACHER.'/rubrics', $payload('Sai', $archived), self::AJAX)->assertUnprocessable()->assertJsonValidationErrors('category_id');
        $this->actingAs($this->teacher)->postJson(self::TEACHER.'/rubrics', $payload('Thuyết trình chung', null), self::AJAX)->assertCreated();
        $shared = (int) DB::table('core_assessment_rubrics')->max('id');
        $this->actingAs($this->teacher)->postJson(self::TEACHER.'/rubrics', $payload('Nghị luận', $literature), self::AJAX)->assertCreated();
        $literatureRubric = (int) DB::table('core_assessment_rubrics')->max('id');
        $this->assertSame($geometry, (int) DB::table('core_assessment_rubrics')->where('id', $geometryRubric)->value('category_id'));

        // Its category, once archived, stays on an untouched save.
        DB::table('core_assessment_categories')->where('id', $geometry)->update(['status' => 'archived']);
        $this->actingAs($this->teacher)->putJson(self::TEACHER.'/rubrics/'.$geometryRubric, $payload('Lời giải hình', $geometry), self::AJAX)->assertOk();
        DB::table('core_assessment_categories')->where('id', $geometry)->update(['status' => 'active']);

        // The list filters by the category chosen only, not its children, and shows the path under the title.
        $this->actingAs($this->teacher)->get(self::TEACHER.'/rubrics?category_id='.$geometry)->assertOk()
            ->assertSeeText('Lời giải hình')->assertSeeText('Toán › Hình học')->assertDontSeeText('Nghị luận');
        $this->actingAs($this->teacher)->get(self::TEACHER.'/rubrics?category_id='.$math)->assertOk()->assertDontSeeText('Lời giải hình');

        // The question form lists the question's category first, then the shared ones, then the rest; all stay choosable.
        $this->question($this->teacher, ['category_id' => $literature])->assertCreated();
        $questionId = (int) DB::table('core_assessment_questions')->max('id');
        $html = $this->actingAs($this->teacher)->get(self::TEACHER.'/questions/'.$questionId.'/edit', self::AJAX)->assertOk()->getContent();
        $at = fn (int $id) => strpos($html, '<option value="'.$id.'" data-rubric-category');
        $this->assertTrue($at($literatureRubric) < $at($shared) && $at($shared) < $at($geometryRubric));
        $this->actingAs($this->teacher)->putJson(self::TEACHER.'/questions/'.$questionId, $this->questionPayload(['category_id' => $literature, 'rubric_id' => $geometryRubric]), self::AJAX)->assertOk();

        // A category a rubric uses cannot be deleted.
        $this->actingAs($this->admin)->deleteJson(self::ADMIN.'/categories', ['ids' => [$geometry]], self::AJAX)->assertStatus(409)
            ->assertJsonFragment(['message' => '«Hình học» — '.trans_choice('lf.LF_assessment_category_delete_blocked_rubrics', 1, ['count' => 1])]);
    }

    private function category(string $name, ?int $parent = null, string $status = 'active'): int
    {
        return DB::table('core_assessment_categories')->insertGetId([
            'customer_id' => $this->customerId, 'parent_id' => $parent, 'name' => $name, 'slug' => \Illuminate\Support\Str::slug($name).'-'.uniqid(),
            'status' => $status, 'framework' => $parent ? null : 'general', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @param  list<array<string, string>>|null  $items */
    private function rubric(User $user, string $base, string $title, ?array $items = null): int
    {
        $this->actingAs($user)->postJson($base.'/rubrics', [
            'title' => $title, 'status' => 'active', 'skill_type' => 'writing',
            'items' => $items ?? [['title' => 'Nội dung', 'max_points' => '5'], ['title' => 'Ngôn ngữ', 'max_points' => '5']],
        ], self::AJAX)->assertCreated();
        $id = (int) DB::table('core_assessment_rubrics')->max('id');
        // An admin's rubric here is the centre's standard: shared with every teacher from the list (ADR-0041 D9).
        if ($user->role === 'customer_admin') {
            $this->actingAs($user)->putJson($base.'/rubrics/share', ['scope' => 'selected', 'ids' => [$id], 'share_scope' => 'all_teachers'], self::AJAX)->assertOk();
        }

        return $id;
    }

    private function questionPayload(array $overrides): array
    {
        return $overrides + ['question_type' => 'essay', 'prompt' => 'Viết đoạn văn', 'status' => 'published', 'default_points' => '4'];
    }

    private function question(User $user, array $overrides, string $base = self::TEACHER)
    {
        return $this->actingAs($user)->postJson($base.'/questions', $this->questionPayload($overrides), self::AJAX);
    }

    /** @param  list<int>  $questionIds */
    private function publishQuiz(User $user, array $questionIds): int
    {
        $base = $user->role === 'customer_admin' ? self::ADMIN : self::TEACHER;
        $this->actingAs($user)->postJson($base.'/quizzes', [
            'title' => 'Đề viết', 'assessment_type' => 'exam', 'duration_minutes' => '60', 'max_attempts' => '1', 'show_result_mode' => 'after_grading',
        ], self::AJAX)->assertCreated();
        $quiz = (int) DB::table('core_assessment_quizzes')->max('id');
        $section = (int) DB::table('core_assessment_quiz_sections')->where('quiz_id', $quiz)->value('id');
        $this->actingAs($user)->postJson($base.'/quizzes/'.$quiz.'/questions', ['quiz_section_id' => $section, 'question_ids' => $questionIds], self::AJAX)->assertCreated();
        $this->actingAs($user)->post($base.'/quizzes/'.$quiz.'/publish')->assertSessionHasNoErrors();

        return $quiz;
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
            'customer_id' => $customerId,
            'name' => ucfirst(str_replace('_', ' ', $role)).' '.uniqid(),
            'email' => $role.'-'.$customerId.'-'.uniqid().'@example.test',
            'password' => Hash::make('password123'),
            'role' => $role,
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
    }
}
