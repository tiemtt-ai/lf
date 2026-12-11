<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use App\Services\Assessment\AssessmentAssignmentSeriesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * ADR-0036 Amendment 1.12: a teacher of a class sees and grades what was given to it (D4.12), gives the admins' đề chung
 * (D4.13), and only the one who gave a Lượt giao or an admin changes it (D4.14).
 */
class AssessmentClassTeachersTest extends TestCase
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

        config(['app.url' => 'https://localhost', 'app.base_domain' => 'localhost', 'app.tenant_scheme' => 'https']);
        $this->customerId = DB::table('saas_customers')->insertGetId([
            'name' => 'tenant-a', 'slug' => 'tenant-a', 'subdomain' => 'tenant-a', 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->admin = $this->createUser('customer_admin');
        $this->teacher = $this->createUser('teacher');
        $this->student = $this->createUser('student', 'Học viên An');
        Carbon::setTestNow('2026-12-01 08:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_a_teacher_of_the_class_sees_grades_and_reminds_but_does_not_change_what_an_admin_gave(): void
    {
        $shared = $this->quiz($this->admin, ['assessment_type' => 'exercise', 'duration_minutes' => '', 'show_result_mode' => 'after_grading'], 'essay');
        $class = $this->teachingCohort($this->teacher, [$this->student]);
        $assistant = $this->createUser('teacher');
        DB::table('core_course_cohort_teachers')->insert(['customer_id' => $this->customerId, 'cohort_id' => $class, 'teacher_id' => $assistant->id,
            'role' => 'assistant', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/assignments', ['quiz_id' => $shared, 'target_type' => 'cohort', 'cohort_id' => $class], self::AJAX)->assertCreated();
        $assignment = (int) DB::table('core_assessment_quiz_assignments')->max('id');

        // The teacher of the class reminds those who have not handed in (D4.14.2).
        $this->actingAs($this->teacher)->postJson(self::TEACHER.'/assignments/'.$assignment.'/remind', [], self::AJAX)->assertOk();

        // The student answers and hands in; the essay waits for grading.
        $registration = (int) DB::table('core_assessment_quiz_registrations')->where('assignment_id', $assignment)->value('id');
        $this->actingAs($this->student)->post(self::SITE.'/assessments/registrations/'.$registration.'/start')->assertRedirect();
        $attempt = (int) DB::table('core_assessment_attempts')->where('quiz_registration_id', $registration)->value('id');
        $question = (int) DB::table('core_assessment_quiz_version_questions')->where('quiz_version_id',
            DB::table('core_assessment_quizzes')->where('id', $shared)->value('current_version_id'))->value('id');
        $this->actingAs($this->student)->post(self::SITE.'/assessments/attempts/'.$attempt.'/submit', ['answers' => [$question => ['text' => 'Bài làm', 'present' => 1]]])->assertRedirect();
        $this->assertSame('submitted', DB::table('core_assessment_attempts')->where('id', $attempt)->value('status'));

        // The teacher of the class: the Lượt giao, its attempt, its statistics, and grading it.
        $this->actingAs($this->teacher)->get(self::TEACHER.'/assignments')->assertOk()->assertSee(self::TEACHER.'/assignments/'.$assignment.'"', false);
        $this->actingAs($this->teacher)->get(self::TEACHER.'/assignments/'.$assignment)->assertOk()
            ->assertSeeText(__('lf.LF_assessment_assignment_remind'))
            ->assertDontSee('data-url="'.self::TEACHER.'/assignments/'.$assignment.'/cancel"', false)
            ->assertDontSee('data-url="'.self::TEACHER.'/assignments/'.$assignment.'/edit"', false)
            ->assertSee('href="'.self::TEACHER.'/quizzes/'.$shared.'/preview"', false);
        $this->actingAs($this->teacher)->get(self::TEACHER.'/results')->assertOk()->assertSee(self::TEACHER.'/results/'.$attempt, false);
        $this->actingAs($this->teacher)->get(self::TEACHER.'/results/statistics?quiz_id='.$shared)->assertOk()
            ->assertSeeText(DB::table('core_assessment_quizzes')->where('id', $shared)->value('title'));
        $answer = (int) DB::table('core_assessment_answers')->where('attempt_id', $attempt)->value('id');
        $this->actingAs($this->teacher)->post(self::TEACHER.'/results/'.$attempt.'/answers/'.$answer.'/grade', ['score' => '1'])->assertSessionHasNoErrors();
        $this->assertSame('graded', DB::table('core_assessment_attempts')->where('id', $attempt)->value('status'));

        // Change no (D4.14).
        $this->actingAs($this->teacher)->postJson(self::TEACHER.'/assignments/'.$assignment.'/cancel', [], self::AJAX)->assertForbidden();
        $this->actingAs($this->teacher)->get(self::TEACHER.'/assignments/'.$assignment.'/edit', self::AJAX)->assertForbidden();
        $this->actingAs($this->teacher)->putJson(self::TEACHER.'/assignments/'.$assignment, ['opens_at' => '2026-12-01T08:00'], self::AJAX)->assertForbidden();

        // An assistant is not a teacher of the class; leaving the class ends it for the teacher too.
        $this->actingAs($assistant)->get(self::TEACHER.'/assignments/'.$assignment)->assertNotFound();
        $this->actingAs($assistant)->get(self::TEACHER.'/results/'.$attempt)->assertNotFound();
        DB::table('core_course_cohort_teachers')->where('cohort_id', $class)->where('teacher_id', $this->teacher->id)->update(['status' => 'inactive']);
        $this->actingAs($this->teacher)->get(self::TEACHER.'/assignments/'.$assignment)->assertNotFound();
        // The attempt they graded stays theirs to read, as any grader's (D4.12.4).
        $this->actingAs($this->teacher)->get(self::TEACHER.'/results/'.$attempt)->assertOk();
    }

    public function test_a_teacher_gives_a_published_shared_quiz_and_keeps_the_lead_of_that_lượt_giao(): void
    {
        $shared = $this->quiz($this->admin);
        $draft = $this->quiz($this->admin, [], 'single_choice', false);
        $class = $this->teachingCohort($this->teacher, [$this->student]);

        // Offered in the dialog as a đề chung; given to the class the teacher teaches.
        $this->actingAs($this->teacher)->get(self::TEACHER.'/assignments/create', self::AJAX)->assertOk()
            ->assertSeeText(__('lf.LF_assessment_quiz_shared'))
            ->assertDontSee('<option value="'.$draft.'"', false);
        $this->actingAs($this->teacher)->postJson(self::TEACHER.'/assignments', $this->closingFor($shared) + ['quiz_id' => $shared, 'target_type' => 'cohort', 'cohort_id' => $class], self::AJAX)
            ->assertCreated();
        $assignment = (int) DB::table('core_assessment_quiz_assignments')->max('id');
        $this->assertSame($this->teacher->id, (int) DB::table('core_assessment_quiz_assignments')->where('id', $assignment)->value('assigned_by'));
        $this->actingAs($this->teacher)->postJson(self::TEACHER.'/assignments', ['quiz_id' => $draft, 'target_type' => 'cohort', 'cohort_id' => $class], self::AJAX)
            ->assertNotFound();

        // Tried as it is given, never edited (D4.13.2): the admin's later draft stays the admin's.
        $question = DB::table('core_assessment_question_contents')->where('question_id', DB::table('core_assessment_quiz_questions')->where('quiz_id', $shared)->value('question_id'));
        $published = $question->value('prompt');
        $question->update(['prompt' => 'Bản nháp chưa xuất bản']);
        $this->actingAs($this->teacher)->get(self::TEACHER.'/quizzes/'.$shared.'/preview')->assertOk()->assertSee('data-exam-preview', false)
            ->assertSeeText($published)->assertDontSeeText('Bản nháp chưa xuất bản')->assertSeeText(__('lf.LF_assessment_preview_note_published'));
        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/'.$shared.'/preview')->assertOk()->assertSeeText('Bản nháp chưa xuất bản')
            ->assertSeeText(__('lf.LF_assessment_preview_note'));
        $this->actingAs($this->teacher)->get(self::TEACHER.'/quizzes/'.$shared)->assertNotFound();
        $this->actingAs($this->teacher)->get(self::TEACHER.'/quizzes')->assertOk()
            ->assertDontSeeText(DB::table('core_assessment_quizzes')->where('id', $shared)->value('title'));

        // The one who gave it changes it.
        $this->actingAs($this->teacher)->postJson(self::TEACHER.'/assignments/'.$assignment.'/cancel', [], self::AJAX)->assertOk();
        $this->assertSame('cancelled', DB::table('core_assessment_quiz_assignments')->where('id', $assignment)->value('status'));

        // A weekly series of a đề chung runs as its teacher.
        $this->actingAs($this->teacher)->postJson(self::TEACHER.'/assignments', [
            'repeat' => 1, 'quiz_id' => $shared, 'target_type' => 'cohort', 'cohort_id' => $class, 'weekdays' => [2, 4],
            'open_time' => '19:00', 'due_days' => '1', 'due_hours' => '', 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-14',
        ], self::AJAX)->assertCreated();
        Carbon::setTestNow('2026-12-01 19:00:00');
        $this->assertSame(1, app(AssessmentAssignmentSeriesService::class)->run());
        $this->assertSame($this->teacher->id, (int) DB::table('core_assessment_quiz_assignments')->orderByDesc('id')->value('assigned_by'));
    }

    public function test_a_teacher_is_told_to_ask_an_admin_when_a_shared_exam_is_open_for_registration(): void
    {
        // Thử trình duyệt 2026-12-04: the teacher cannot reach the quiz page of a đề chung to close its registration.
        $shared = $this->quiz($this->admin);
        $mine = $this->quiz($this->teacher);
        DB::table('core_assessment_quizzes')->whereIn('id', [$shared, $mine])->update(['registration_open' => true]);
        $class = $this->teachingCohort($this->teacher, [$this->student]);

        $this->actingAs($this->teacher)->get(self::TEACHER.'/assignments/create?quiz_id='.$shared, self::AJAX)->assertOk()
            ->assertSee('<p class="ui-caption ui-caption--warning" x-show="openShared.includes(quiz)" >', false)
            ->assertSeeText(__('lf.LF_assessment_assignment_quiz_open_warning_shared'));
        $this->actingAs($this->teacher)->postJson(self::TEACHER.'/assignments', $this->closingFor($shared) + ['quiz_id' => $shared, 'target_type' => 'cohort', 'cohort_id' => $class], self::AJAX)
            ->assertUnprocessable()->assertJsonValidationErrors(['quiz_id' => __('lf.LF_assessment_assignment_error_exam_open_shared')]);
        $this->actingAs($this->teacher)->postJson(self::TEACHER.'/assignments', [
            'repeat' => 1, 'quiz_id' => $shared, 'target_type' => 'cohort', 'cohort_id' => $class, 'weekdays' => [2],
            'open_time' => '19:00', 'due_days' => '1', 'due_hours' => '', 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-14',
        ], self::AJAX)->assertUnprocessable()->assertJsonValidationErrors(['quiz_id' => __('lf.LF_assessment_assignment_error_exam_open_shared')]);

        // Their own quiz and the admin keep the message that sends them to the quiz page.
        $this->actingAs($this->teacher)->postJson(self::TEACHER.'/assignments', $this->closingFor($mine) + ['quiz_id' => $mine, 'target_type' => 'cohort', 'cohort_id' => $class], self::AJAX)
            ->assertUnprocessable()->assertJsonValidationErrors(['quiz_id' => __('lf.LF_assessment_assignment_error_exam_open')]);
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/assignments', $this->closingFor($shared) + ['quiz_id' => $shared, 'target_type' => 'students', 'student_ids' => [$this->student->id]], self::AJAX)
            ->assertUnprocessable()->assertJsonValidationErrors(['quiz_id' => __('lf.LF_assessment_assignment_error_exam_open')]);
    }

    public function test_the_author_of_a_quiz_an_admin_gave_sees_and_reminds_only(): void
    {
        $mine = $this->quiz($this->teacher);
        $outsider = $this->createUser('student');
        $this->assignQuiz($this->admin, $mine, [$outsider])->assertCreated();
        $assignment = (int) DB::table('core_assessment_quiz_assignments')->max('id');

        $this->actingAs($this->teacher)->get(self::TEACHER.'/assignments/'.$assignment)->assertOk();
        $this->actingAs($this->teacher)->postJson(self::TEACHER.'/assignments/'.$assignment.'/remind', [], self::AJAX)->assertOk();
        $this->actingAs($this->teacher)->postJson(self::TEACHER.'/assignments/'.$assignment.'/cancel', [], self::AJAX)->assertForbidden();
        $this->actingAs($this->teacher)->get(self::TEACHER.'/assignments/'.$assignment.'/students', self::AJAX)->assertForbidden();
    }

    // ---- fixtures ----

    /** A quiz with one question (Đề thi, 60 minutes, one attempt unless told otherwise), published unless told not to. */
    private function quiz(User $user, array $settings = [], string $type = 'single_choice', bool $publish = true): int
    {
        $base = $user->role === 'customer_admin' ? self::ADMIN : self::TEACHER;
        $question = $type === 'essay'
            ? ['question_type' => 'essay', 'prompt' => 'Viết '.uniqid(), 'status' => 'published', 'default_points' => '2']
            : ['question_type' => 'single_choice', 'prompt' => 'Chọn '.uniqid(), 'status' => 'published', 'default_points' => '1',
                'scoring_method' => 'all_or_nothing', 'options' => [['text' => 'Sai', 'correct' => 0], ['text' => 'Đúng', 'correct' => 1]]];
        $this->actingAs($user)->postJson($base.'/questions', $question, self::AJAX)->assertCreated();
        $questionId = (int) DB::table('core_assessment_questions')->max('id');
        $this->actingAs($user)->postJson($base.'/quizzes', $settings + [
            'title' => 'Đề '.uniqid(), 'assessment_type' => 'exam', 'duration_minutes' => '60', 'max_attempts' => '1', 'show_result_mode' => 'after_grading',
        ], self::AJAX)->assertCreated();
        $quiz = (int) DB::table('core_assessment_quizzes')->max('id');
        $section = (int) DB::table('core_assessment_quiz_sections')->where('quiz_id', $quiz)->value('id');
        $this->actingAs($user)->postJson($base.'/quizzes/'.$quiz.'/questions', ['quiz_section_id' => $section, 'question_ids' => [$questionId]], self::AJAX)->assertCreated();
        if ($publish) {
            $this->actingAs($user)->post($base.'/quizzes/'.$quiz.'/publish')->assertSessionHasNoErrors();
        }
        // An admin's quiz here is a đề chung: shared with every teacher (ADR-0041 D9).
        if ($user->role === 'customer_admin') {
            $this->actingAs($user)->putJson($base.'/quizzes/share', ['scope' => 'selected', 'ids' => [$quiz], 'share_scope' => 'all_teachers'], self::AJAX)->assertOk();
        }

        return $quiz;
    }

    private function createUser(string $role, ?string $name = null): User
    {
        return User::forceCreate([
            'customer_id' => $this->customerId, 'name' => $name ?? ucfirst($role).' '.uniqid(), 'email' => $role.'-'.uniqid().'@example.test',
            'password' => Hash::make('password123'), 'role' => $role, 'status' => 'active', 'email_verified_at' => now(),
        ]);
    }
}
