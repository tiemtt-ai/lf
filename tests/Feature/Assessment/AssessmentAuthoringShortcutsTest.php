<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * ADR-0036 Amendment 1.11 (D12): gọn module cho người mới. Bài thi tổ hợp from the template list and Lịch hỏi thi only
 * once used (D12.2), the student's wording (D12.3), Xem thử of a draft (D12.4) and Tạo câu mới from the quiz (D12.5).
 */
class AssessmentAuthoringShortcutsTest extends TestCase
{
    use RefreshDatabase;

    private const ADMIN = 'https://tenant-a.localhost/admin/assessments';

    private const TEACHER = 'https://tenant-a.localhost/teacher/assessments';

    private const SITE = 'https://tenant-a.localhost';

    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];

    private int $customerId;

    private User $admin;

    private User $teacher;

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
    }

    public function test_composite_has_its_button_beside_tao_de_and_the_interview_tab_waits_for_use(): void
    {
        // No Mẫu đề (ADR-0036 Amendment 1.16 D13.2): Tạo bài thi tổ hợp sits beside Tạo đề again.
        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes')->assertOk()
            ->assertSeeInOrder(['data-url="'.self::ADMIN.'/quizzes/create"', 'data-url="'.self::ADMIN.'/quizzes/create?kind=composite"'], false);
        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/create?kind=composite', self::AJAX)->assertOk()
            ->assertSee('name="quiz_kind" value="composite"', false);

        // Lịch hỏi thi, a tab of Kết quả & Chấm bài (Amendment 1.21), waits until the centre uses chặng Nói hẹn giờ.
        $menu = fn () => $this->actingAs($this->admin)->get(self::ADMIN.'/results')->assertOk()->getContent();
        $this->assertStringNotContainsString('/admin/assessments/interviews"', $menu());

        // A composite with a chặng Nói hẹn giờ, even a draft, brings the tab.
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/quizzes', ['quiz_kind' => 'composite', 'title' => 'Thi Nói', 'assessment_type' => 'exam',
            'max_attempts' => '1', 'show_result_mode' => 'after_grading'], self::AJAX)->assertCreated();
        $composite = (int) DB::table('core_assessment_quizzes')->max('id');
        DB::table('core_assessment_quiz_stages')->insert([
            'customer_id' => $this->customerId, 'quiz_id' => $composite, 'title' => 'Nói', 'duration_minutes' => 10, 'break_minutes' => 0,
            'stage_mode' => 'interview', 'interview_due_days' => 14, 'sort_order' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->assertStringContainsString('/admin/assessments/interviews"', $menu());
    }

    public function test_the_quiz_list_says_what_each_format_is_for(): void
    {
        // Dùng cho việc gì? (Owner 2026-12-08): a link after the list's description opens the three tables, for admin and
        // teacher alike; the mode tip and the composite popup carry one line of uses each.
        foreach ([self::ADMIN, self::TEACHER] as $base) {
            $user = $base === self::ADMIN ? $this->admin : $this->teacher;
            $this->actingAs($user)->get($base.'/quizzes')->assertOk()
                ->assertSeeInOrder(['ui-page-head__text', 'Dùng cho việc gì?', 'id="assessment-quiz-uses"'], false)
                ->assertSeeInOrder(['Hình thức', 'Đối tượng', 'Kỳ thi'])
                ->assertSeeText('Quiz trong khoá học')
                ->assertSeeText('Thi thử tốt nghiệp THPT (từ 2025)')
                ->assertSeeText('Người soạn tự dán bảng quy đổi. Chưa xếp bậc (A1–C2).')
                ->assertSeeText('không có camera, không khoá trình duyệt');
        }
        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/create', self::AJAX)->assertOk()
            ->assertSee('Dùng cho bài về nhà, bài sau buổi học.', false);
        // Rà Kiểm tra 2026-12-09: the note of a new Bài thi tổ hợp is short and sits on a light card above the fields.
        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/create?kind=composite', self::AJAX)->assertOk()
            ->assertSee('<p class="ui-note-card__text">'.e(__('lf.LF_assessment_composite_create_help')), false)
            ->assertSeeText('thi thử THPT nhiều môn, HSA, TSA');
    }

    public function test_the_old_student_page_leads_to_bai_thi_cua_toi(): void
    {
        // "Bài kiểm tra của tôi" joined "Bài thi của tôi" (rà UI 2026-12-15): its address leads there.
        $student = $this->createUser('student');
        $this->actingAs($student)->get(self::SITE.'/assessments/my')->assertRedirect(route('student.courses.index', ['tab' => 'exams']));
        $this->actingAs($student)->get(self::SITE.'/my-courses?tab=exams')->assertOk()
            ->assertSeeText('Bài thi của tôi')->assertDontSeeText('Đề thi của tôi');
        $this->assertSame('Được giao (trước Lượt giao)', __('lf.LF_assessment_registration_source_granted'));
    }

    public function test_a_new_question_from_the_quiz_is_ready_and_lands_in_the_chosen_section(): void
    {
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/categories', ['name' => 'Toán', 'status' => 'active'], self::AJAX)->assertCreated();
        $category = (int) DB::table('core_assessment_categories')->max('id');
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/quizzes', $this->quizPayload(['category_id' => $category]), self::AJAX)->assertCreated();
        $quiz = (int) DB::table('core_assessment_quizzes')->max('id');
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/quizzes/'.$quiz.'/sections', ['title' => 'Phần II'], self::AJAX)->assertCreated();
        [$first, $second] = DB::table('core_assessment_quiz_sections')->where('quiz_id', $quiz)->orderBy('sort_order')->pluck('id')->map(fn ($id) => (int) $id)->all();

        // The quiz page and the Thêm câu box both offer it; the form opens in the quiz's category, with its sections.
        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/'.$quiz)->assertOk()
            ->assertSee('data-url="'.self::ADMIN.'/questions/create?quiz_id='.$quiz.'"', false);
        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/'.$quiz.'/questions/pick', self::AJAX)->assertOk()
            ->assertSeeText(__('lf.LF_assessment_quiz_create_question'));
        $this->actingAs($this->admin)->get(self::ADMIN.'/questions/create?quiz_id='.$quiz.'&section_id='.$second, self::AJAX)->assertOk()
            ->assertSee('name="target_quiz_id" value="'.$quiz.'"', false)
            ->assertSee('<option value="'.$second.'" selected', false)
            ->assertSee('<option value="'.$category.'" selected', false)
            ->assertDontSee('id="assessment-question-form-status"', false);

        // Saved Sẵn sàng whatever the request says, then added to Phần II with its points.
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/questions', $this->choice() + ['status' => 'draft', 'category_id' => $category,
            'target_quiz_id' => $quiz, 'target_section_id' => $second], self::AJAX)
            ->assertCreated()->assertJson(['message' => __('lf.LF_assessment_question_created_in_quiz')]);
        $question = DB::table('core_assessment_questions')->orderByDesc('id')->first();
        $this->assertSame(['published', $category], [$question->status, (int) $question->category_id]);
        $this->assertSame([$second, '2'], [
            (int) DB::table('core_assessment_quiz_questions')->where('question_id', $question->id)->value('quiz_section_id'),
            rtrim(rtrim((string) DB::table('core_assessment_quiz_questions')->where('question_id', $question->id)->value('points'), '0'), '.'),
        ]);

        // A question that is not ready is refused and nothing is kept; another author's quiz is out of reach.
        $before = DB::table('core_assessment_questions')->count();
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/questions', ['question_type' => 'single_choice', 'prompt' => 'Thiếu đáp án',
            'default_points' => '1', 'scoring_method' => 'all_or_nothing', 'options' => [['text' => 'A', 'correct' => 0], ['text' => 'B', 'correct' => 0]],
            'target_quiz_id' => $quiz, 'target_section_id' => $first], self::AJAX)->assertUnprocessable();
        $this->assertSame($before, DB::table('core_assessment_questions')->count());
        $this->actingAs($this->teacher)->get(self::TEACHER.'/questions/create?quiz_id='.$quiz, self::AJAX)->assertNotFound();
        $this->actingAs($this->teacher)->postJson(self::TEACHER.'/questions', $this->choice() + ['target_quiz_id' => $quiz, 'target_section_id' => $first], self::AJAX)
            ->assertNotFound();
        $this->assertSame($before, DB::table('core_assessment_questions')->count());
    }

    public function test_a_new_question_from_the_quiz_goes_in_with_the_points_its_form_shows(): void
    {
        // rà UI 2026-12-03: the form starts at the section's chỉ tiêu points; what it shows is what the quiz gets.
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/quizzes', $this->quizPayload(), self::AJAX)->assertCreated();
        $quiz = (int) DB::table('core_assessment_quizzes')->max('id');
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/quizzes/'.$quiz.'/sections', ['title' => 'Phần II', 'quota_question_count' => 5, 'quota_points' => '0.25'], self::AJAX)->assertCreated();
        [$first, $second] = DB::table('core_assessment_quiz_sections')->where('quiz_id', $quiz)->orderBy('sort_order')->pluck('id')->map(fn ($id) => (int) $id)->all();

        $this->actingAs($this->admin)->get(self::ADMIN.'/questions/create?quiz_id='.$quiz.'&section_id='.$second, self::AJAX)->assertOk()
            ->assertSee('name="default_points" value="0.25"', false);
        $this->actingAs($this->admin)->get(self::ADMIN.'/questions/create?quiz_id='.$quiz.'&section_id='.$first, self::AJAX)->assertOk()
            ->assertSee('name="default_points" value="1"', false);

        $this->actingAs($this->admin)->postJson(self::ADMIN.'/questions', ['default_points' => '3'] + $this->choice()
            + ['target_quiz_id' => $quiz, 'target_section_id' => $second], self::AJAX)->assertCreated();
        $question = (int) DB::table('core_assessment_questions')->max('id');
        $this->assertSame('3', rtrim(rtrim((string) DB::table('core_assessment_quiz_questions')->where('question_id', $question)->value('points'), '0'), '.'));

        // A question picked from the bank still takes the chỉ tiêu points.
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/questions', ['status' => 'published'] + $this->choice(), self::AJAX)->assertCreated();
        $picked = (int) DB::table('core_assessment_questions')->max('id');
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/quizzes/'.$quiz.'/questions', ['quiz_section_id' => $second, 'question_ids' => [$picked]], self::AJAX)->assertSuccessful();
        $this->assertSame('0.25', rtrim(rtrim((string) DB::table('core_assessment_quiz_questions')->where('question_id', $picked)->value('points'), '0'), '.'));
    }

    public function test_preview_shows_the_draft_without_saving_anything(): void
    {
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/quizzes', $this->quizPayload(), self::AJAX)->assertCreated();
        $quiz = (int) DB::table('core_assessment_quizzes')->max('id');
        $section = (int) DB::table('core_assessment_quiz_sections')->where('quiz_id', $quiz)->value('id');
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/questions', ['prompt' => 'Câu xem thử', 'explanation' => 'Vì B đúng',
            'target_quiz_id' => $quiz, 'target_section_id' => $section] + $this->choice(), self::AJAX)->assertCreated();

        // Never published, a draft is previewed as it would be frozen: the page of the student, nothing to send to.
        $counts = fn () => [DB::table('core_assessment_attempts')->count(), DB::table('core_assessment_quiz_versions')->count()];
        $before = $counts();
        $page = $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/'.$quiz.'/preview')->assertOk()
            ->assertSee('data-exam-preview', false)->assertSeeText('Câu xem thử')->assertSeeText(__('lf.LF_assessment_preview_note'))
            ->assertSeeText(__('lf.LF_assessment_preview_show_answers'))->assertSeeText('Vì B đúng')
            ->assertDontSee('data-save-url', false)->assertDontSee('data-exam-submit', false)->assertDontSee('data-exam-timer', false);
        $this->assertStringContainsString('lf-exam-preview__answer', $page->getContent());
        $this->assertSame($before, $counts());
        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/'.$quiz)->assertOk()
            ->assertSee('href="'.self::ADMIN.'/quizzes/'.$quiz.'/preview"', false);

        // Another author's quiz, a composite and a student are kept out.
        $this->actingAs($this->teacher)->get(self::TEACHER.'/quizzes/'.$quiz.'/preview')->assertNotFound();
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/quizzes', ['quiz_kind' => 'composite', 'title' => 'Tổ hợp', 'assessment_type' => 'exam',
            'max_attempts' => '1', 'show_result_mode' => 'after_grading'], self::AJAX)->assertCreated();
        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/'.DB::table('core_assessment_quizzes')->max('id').'/preview')->assertNotFound();
        $this->actingAs($this->createUser('student'))->get(self::ADMIN.'/quizzes/'.$quiz.'/preview')->assertForbidden();
    }

    // ---- fixtures ----

    /** @return array<string, mixed> a ready single choice question */
    private function choice(): array
    {
        return ['question_type' => 'single_choice', 'prompt' => 'Chọn '.uniqid(), 'default_points' => '2', 'scoring_method' => 'all_or_nothing',
            'options' => [['text' => 'A', 'correct' => 0], ['text' => 'B', 'correct' => 1]]];
    }

    /** @return array<string, mixed> */
    private function quizPayload(array $overrides = []): array
    {
        return $overrides + ['title' => 'Đề '.uniqid(), 'assessment_type' => 'exercise', 'max_attempts' => '1', 'show_result_mode' => 'after_grading'];
    }

    private function createUser(string $role): User
    {
        return User::forceCreate([
            'customer_id' => $this->customerId, 'name' => ucfirst($role).' '.uniqid(), 'email' => $role.'-'.uniqid().'@example.test',
            'password' => Hash::make('password123'), 'role' => $role, 'status' => 'active', 'email_verified_at' => now(),
        ]);
    }
}
