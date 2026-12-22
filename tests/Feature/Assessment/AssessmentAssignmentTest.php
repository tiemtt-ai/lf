<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use App\Services\Assessment\AssessmentAttemptService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Lượt giao (ADR-0036 D4, core_assessment_quiz_assignments): giving a quiz version to a class or picked students, with
 * its opening time and deadline / closing time; late joiners, who may assign, cancelling, and "Nộp muộn".
 */
class AssessmentAssignmentTest extends TestCase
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

    public function test_a_class_assignment_reaches_members_now_and_late_joiners_when_they_open_their_page(): void
    {
        $quiz = $this->quiz($this->admin, ['assessment_type' => 'exercise', 'duration_minutes' => '', 'max_attempts' => '2']);
        $cohort = $this->teachingCohort($this->teacher, [$this->student]);
        $left = $this->createUser('student', 'Đã rời lớp');
        $seat = $this->seatInCohort($cohort, $left);
        DB::table('core_course_cohort_students')->where('id', $seat)->update(['status' => 'withdrawn', 'left_at' => now()]);

        $this->actingAs($this->admin)->postJson(self::ADMIN.'/assignments', [
            'quiz_id' => $quiz, 'target_type' => 'cohort', 'cohort_id' => $cohort, 'due_at' => '2026-12-08T17:00', 'note' => 'Tuần 1',
        ], self::AJAX)->assertCreated()->assertJson(['message' => trans_choice('lf.LF_assessment_assignment_created', 1, ['count' => 1])]);
        $assignment = DB::table('core_assessment_quiz_assignments')->first();
        $this->assertSame(['cohort', $cohort, '2026-12-01 08:00:00', '2026-12-08 17:00:00', 0, 'active'],
            [$assignment->target_type, (int) $assignment->cohort_id, (string) $assignment->opens_at, (string) $assignment->due_at, (int) $assignment->lock_after_due, $assignment->status]);
        $this->assertSame([$this->student->id], DB::table('core_assessment_quiz_registrations')->pluck('student_id')->map(fn ($id) => (int) $id)->all());

        // Someone who joins afterwards gets the registration when opening "Đề thi của tôi" — once.
        $late = $this->createUser('student', 'Vào lớp sau');
        $this->seatInCohort($cohort, $late);
        $this->actingAs($this->admin)->get(self::ADMIN.'/assignments/'.$assignment->id)->assertOk()
            ->assertSeeText('Vào lớp sau')->assertSeeText(__('lf.LF_assessment_assignment_state_waiting'))->assertDontSeeText('Đã rời lớp');
        $this->actingAs($late)->get(self::SITE.'/my-courses?tab=exams')->assertOk()
            ->assertSeeText(__('lf.LF_assessment_learner_due_at', ['time' => '08/12/2026 17:00']));
        $this->actingAs($late)->get(self::SITE.'/my-courses?tab=exams')->assertOk();
        $this->assertSame(1, DB::table('core_assessment_quiz_registrations')->where('student_id', $late->id)->where('source', 'assigned')->count());

        // After the deadline too, as the class may still hand it in late; not once it is locked at its deadline.
        $later = $this->createUser('student', 'Vào lớp quá hạn');
        $this->seatInCohort($cohort, $later);
        Carbon::setTestNow('2026-12-09 08:00:00');
        $this->actingAs($later)->get(self::SITE.'/my-courses?tab=exams')->assertOk();
        $this->assertSame(1, DB::table('core_assessment_quiz_registrations')->where('student_id', $later->id)->count());
        $this->start((int) DB::table('core_assessment_quiz_registrations')->where('student_id', $later->id)->value('id'), $later)->assertSessionHasNoErrors();
        DB::table('core_assessment_quiz_assignments')->where('id', $assignment->id)->update(['lock_after_due' => true]);
        $last = $this->createUser('student', 'Vào lớp khi đã khoá');
        $this->seatInCohort($cohort, $last);
        $this->actingAs($last)->get(self::SITE.'/my-courses?tab=exams')->assertOk();
        $this->assertSame(0, DB::table('core_assessment_quiz_registrations')->where('student_id', $last->id)->count());

        // The list shows it under Lượt giao, next to Ghi danh.
        $this->actingAs($this->admin)->get(self::ADMIN.'/assignments')->assertOk()
            ->assertSee('course-template-tab', false)->assertSeeText(__('lf.LF_assessment_assignment_tab_registrations'))
            ->assertSeeText('08/12/2026 17:00')->assertSeeText('0 / 3');
    }

    public function test_times_follow_the_mode_of_the_version(): void
    {
        $exam = $this->quiz($this->admin);
        $practice = $this->quiz($this->admin, ['assessment_type' => 'practice', 'max_attempts' => '', 'duration_minutes' => '', 'show_result_mode' => 'immediately']);
        $exercise = $this->quiz($this->admin, ['assessment_type' => 'exercise', 'duration_minutes' => '']);

        $this->assignQuiz($this->admin, $exam, [$this->student], ['due_at' => '2026-12-01T07:00'])->assertUnprocessable()->assertJsonValidationErrors('due_at');
        $this->assignQuiz($this->admin, $exam, [$this->student], ['due_at' => '2026-12-02T08:00', 'lock_after_due' => 1])->assertUnprocessable()->assertJsonValidationErrors('lock_after_due');
        $this->assignQuiz($this->admin, $practice, [$this->student], ['due_at' => '2026-12-02T08:00'])->assertUnprocessable()->assertJsonValidationErrors('due_at');
        $this->assignQuiz($this->admin, $exercise, [$this->student], ['lock_after_due' => 1])->assertUnprocessable()->assertJsonValidationErrors('lock_after_due');
        $this->assertSame(0, DB::table('core_assessment_quiz_assignments')->count());

        $this->assignQuiz($this->admin, $practice, [$this->student])->assertCreated();
        $this->assertNull(DB::table('core_assessment_quiz_assignments')->value('due_at'));
    }

    /** Nothing is given already closed, nor on a date the TIMESTAMP columns cannot hold. */
    public function test_a_time_already_past_or_past_2038_is_refused(): void
    {
        [$exam, $exercise] = [$this->quiz($this->admin), $this->quiz($this->admin, ['assessment_type' => 'exercise', 'duration_minutes' => ''])];
        foreach ([$exam, $exercise] as $quiz) {
            $this->assignQuiz($this->admin, $quiz, [$this->student], ['opens_at' => '2026-11-20T08:00', 'due_at' => '2026-11-21T08:00'])
                ->assertUnprocessable()->assertJsonPath('errors.due_at.0', __('lf.LF_assessment_assignment_error_past'));
            $this->assignQuiz($this->admin, $quiz, [$this->student], ['due_at' => '2040-01-01T08:00'])
                ->assertUnprocessable()->assertJsonPath('errors.due_at.0', __('lf.LF_assessment_assignment_error_year'));
        }
        $this->assertSame(0, DB::table('core_assessment_quiz_assignments')->count());

        // Given in time, it may still be closed early by an edit.
        $this->assignQuiz($this->admin, $exam, [$this->student], ['due_at' => '2026-12-05T08:00'])->assertCreated();
        $id = (int) DB::table('core_assessment_quiz_assignments')->value('id');
        $this->actingAs($this->admin)->putJson(self::ADMIN.'/assignments/'.$id, ['opens_at' => '2026-11-20T08:00', 'due_at' => '2026-11-21T08:00'], self::AJAX)->assertSuccessful();
    }

    /** Làm lại on the result page is there only when start() would let it through. */
    public function test_the_result_page_offers_another_attempt_only_while_the_assignment_is_open(): void
    {
        $exercise = $this->quiz($this->admin, ['assessment_type' => 'exercise', 'duration_minutes' => '', 'max_attempts' => '3']);
        $this->assignQuiz($this->admin, $exercise, [$this->student], ['due_at' => '2026-12-02T08:00', 'lock_after_due' => 1])->assertCreated();
        $registration = (int) DB::table('core_assessment_quiz_registrations')->value('id');
        $this->start($registration)->assertSessionHasNoErrors();
        $attempt = (int) DB::table('core_assessment_attempts')->value('id');
        $this->actingAs($this->student)->post(self::SITE.'/assessments/attempts/'.$attempt.'/submit', ['answers' => []])->assertRedirect();
        $result = fn () => $this->actingAs($this->student)->get(self::SITE.'/assessments/attempts/'.$attempt.'/result')->assertOk();
        $action = '/assessments/registrations/'.$registration.'/start"';

        $result()->assertSee($action, false);
        Carbon::setTestNow('2026-12-02 09:00:00');
        $result()->assertDontSee($action, false);
        $this->start($registration)->assertSessionHasErrors('attempt');
    }

    public function test_an_exam_starts_only_inside_its_window_and_keeps_its_full_time(): void
    {
        $exam = $this->quiz($this->admin, ['duration_minutes' => '60']);
        $this->assignQuiz($this->admin, $exam, [$this->student], ['opens_at' => '2026-12-01T09:00', 'due_at' => '2026-12-01T10:00'])->assertCreated();
        $registration = (int) DB::table('core_assessment_quiz_registrations')->value('id');

        $this->actingAs($this->student)->get(self::SITE.'/my-courses?tab=exams')->assertOk()
            ->assertSeeText(__('lf.LF_assessment_assignment_issue_not_open', ['time' => '01/12/2026 09:00']));
        $this->start($registration)->assertSessionHasErrors('attempt');

        Carbon::setTestNow('2026-12-01 09:50:00');
        $this->start($registration)->assertSessionHasNoErrors();
        // Started before closing: the whole hour, past the closing time.
        $this->assertSame('2026-12-01 10:50:00', (string) DB::table('core_assessment_attempts')->value('deadline_at'));

        $other = $this->createUser('student');
        $this->assignQuiz($this->admin, $exam, [$other], ['opens_at' => '2026-12-01T09:00', 'due_at' => '2026-12-01T10:00'])->assertCreated();
        Carbon::setTestNow('2026-12-01 10:00:00');
        $this->actingAs($other)->post(self::SITE.'/assessments/registrations/'.DB::table('core_assessment_quiz_registrations')->max('id').'/start')
            ->assertSessionHasErrors('attempt');
    }

    public function test_an_exam_is_given_with_a_closing_time_and_keeps_its_answers_until_it_has_closed(): void
    {
        $exam = $this->quiz($this->admin, ['show_result_mode' => 'immediately']);
        $exercise = $this->quiz($this->admin, ['assessment_type' => 'exercise', 'duration_minutes' => '', 'show_result_mode' => 'immediately']);
        $result = fn (int $attempt) => $this->actingAs($this->student)->get(self::SITE.'/assessments/attempts/'.$attempt.'/result')->assertOk();
        $sit = function (int $quiz, array $times) {
            $this->assignQuiz($this->admin, $quiz, [$this->student], $times)->assertCreated();
            $this->start((int) DB::table('core_assessment_quiz_registrations')->max('id'))->assertSessionHasNoErrors();
            $attempt = (int) DB::table('core_assessment_attempts')->max('id');
            $this->actingAs($this->student)->post(self::SITE.'/assessments/attempts/'.$attempt.'/submit', ['answers' => []])->assertRedirect();

            return $attempt;
        };

        // An exam is not given without a closing time (D4.8); asked bare, as assignQuiz() would add one.
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/assignments', ['quiz_id' => $exam, 'target_type' => 'students', 'student_ids' => [$this->student->id]], self::AJAX)
            ->assertUnprocessable()->assertJsonValidationErrors('due_at');
        $this->assertSame(0, DB::table('core_assessment_quiz_assignments')->count());

        // 60 minutes, closing at 10:00: the last student may sit until 11:00, so the answers come at 11:00 (and grace).
        $attempt = $sit($exam, ['due_at' => '2026-12-01T10:00']);
        $assignment = (int) DB::table('core_assessment_quiz_assignments')->max('id');
        $this->assertSame('graded', DB::table('core_assessment_attempts')->where('id', $attempt)->value('status'));
        $result($attempt)->assertSeeText('0 / 1')->assertDontSee('lf-exam-review', false)
            ->assertSeeText(__('lf.LF_assessment_learner_answers_at', ['time' => '01/12/2026 11:00']));
        Carbon::setTestNow('2026-12-01 11:00:00');
        $result($attempt)->assertDontSee('lf-exam-review', false)->assertSee('data-answers-at', false);
        Carbon::setTestNow('2026-12-01 11:00:31');
        $result($attempt)->assertSee('lf-exam-review', false)->assertDontSee('data-answers-at', false);

        // The moment follows the assignment: a later closing time holds the answers again.
        $edit = fn (array $times) => $this->actingAs($this->admin)->putJson(self::ADMIN.'/assignments/'.$assignment, $times + ['opens_at' => '2026-12-01T08:00'], self::AJAX);
        $edit(['due_at' => '2026-12-02T10:00'])->assertSuccessful();
        $result($attempt)->assertDontSee('lf-exam-review', false)->assertSeeText(__('lf.LF_assessment_learner_answers_at', ['time' => '02/12/2026 11:00']));
        // A closing time is not taken away again; an assignment made before the rule keeps having none and holds nothing.
        $edit(['due_at' => ''])->assertUnprocessable()->assertJsonValidationErrors('due_at');
        DB::table('core_assessment_quiz_assignments')->where('id', $assignment)->update(['due_at' => null]);
        $edit(['due_at' => ''])->assertSuccessful();
        $result($attempt)->assertSee('lf-exam-review', false);

        // An exercise answers at once, due time or not.
        $result($sit($exercise, ['due_at' => '2026-12-05T10:00']))->assertSee('lf-exam-review', false)->assertDontSee('data-answers-at', false);

        // Given again: the page of the new assignment says who sat this quiz before (D4.11); the first one has nobody.
        $this->assignQuiz($this->admin, $exam, [$this->student], ['due_at' => '2026-12-03T10:00'])->assertCreated();
        $this->actingAs($this->admin)->get(self::ADMIN.'/assignments/'.DB::table('core_assessment_quiz_assignments')->max('id'))->assertOk()
            ->assertSeeText(trans_choice('lf.LF_assessment_assignment_earlier_attempts', 1, ['count' => 1]));
        $this->actingAs($this->admin)->get(self::ADMIN.'/assignments/'.$assignment)->assertOk()->assertDontSee('data-earlier-attempts', false);
    }

    public function test_an_exercise_counts_late_submissions_and_a_locked_one_closes_at_its_deadline(): void
    {
        $exercise = $this->quiz($this->admin, ['assessment_type' => 'exercise', 'duration_minutes' => '', 'max_attempts' => '3']);
        $this->assignQuiz($this->admin, $exercise, [$this->student], ['due_at' => '2026-12-01T09:00'])->assertCreated();
        $open = (int) DB::table('core_assessment_quiz_registrations')->max('id');

        Carbon::setTestNow('2026-12-01 10:00:00');
        $this->start($open)->assertSessionHasNoErrors();
        $attempt = (int) DB::table('core_assessment_attempts')->max('id');
        TenantContext::set(DB::table('saas_customers')->find($this->customerId));
        app(AssessmentAttemptService::class)->submit($this->customerId, $attempt);
        // Lịch sử làm bài marks the attempt handed in late (rà UI 2026-12-15).
        $this->actingAs($this->student)->get(self::SITE.'/assessments/registrations/'.$open.'/history')->assertOk()->assertSeeText(__('lf.LF_assessment_assignment_late'));
        $this->actingAs($this->admin)->get(self::ADMIN.'/results')->assertOk()->assertSeeText(__('lf.LF_assessment_assignment_late'));
        $this->actingAs($this->admin)->get(self::ADMIN.'/results/'.$attempt)->assertOk()->assertSeeText(__('lf.LF_assessment_assignment_late'));

        // Locked after the deadline: an attempt started before it ends at it, and none starts after it.
        Carbon::setTestNow('2026-12-02 08:00:00');
        $this->assignQuiz($this->admin, $exercise, [$this->student], ['due_at' => '2026-12-02T08:30', 'lock_after_due' => 1])->assertCreated();
        $locked = (int) DB::table('core_assessment_quiz_registrations')->max('id');
        $assignment = (int) DB::table('core_assessment_quiz_assignments')->max('id');
        $this->start($locked)->assertSessionHasNoErrors();
        $lockedAttempt = DB::table('core_assessment_attempts')->where('quiz_registration_id', $locked)->first();
        $this->assertSame('2026-12-02 08:30:00', (string) $lockedAttempt->deadline_at);

        // Moving the deadline moves the open attempt with it.
        $this->actingAs($this->admin)->putJson(self::ADMIN.'/assignments/'.$assignment, [
            'opens_at' => '2026-12-02T08:00', 'due_at' => '2026-12-02T08:45', 'lock_after_due' => 1,
        ], self::AJAX)->assertOk();
        $this->assertSame('2026-12-02 08:45:00', (string) DB::table('core_assessment_attempts')->where('id', $lockedAttempt->id)->value('deadline_at'));

        Carbon::setTestNow('2026-12-02 09:00:00');
        $this->actingAs($this->student)->get(self::SITE.'/my-courses?tab=exams')->assertOk();
        $closed = DB::table('core_assessment_attempts')->where('id', $lockedAttempt->id)->first();
        $this->assertNotSame('in_progress', $closed->status);
        $this->assertSame(['timeout', '2026-12-02 08:45:00'], [$closed->submit_reason, (string) $closed->submitted_at]);
        $this->start($locked)->assertSessionHasErrors('attempt');
    }

    public function test_the_version_stays_and_publishing_again_does_not_use_up_an_assignment(): void
    {
        $exam = $this->quiz($this->admin, ['max_attempts' => '1']);
        $first = (int) DB::table('core_assessment_quizzes')->where('id', $exam)->value('current_version_id');
        $this->assignQuiz($this->admin, $exam, [$this->student])->assertCreated();
        $registration = (int) DB::table('core_assessment_quiz_registrations')->value('id');

        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$exam.'/publish')->assertSessionHasNoErrors();
        $this->assertNotSame($first, (int) DB::table('core_assessment_quizzes')->where('id', $exam)->value('current_version_id'));
        $this->assertSame('active', DB::table('core_assessment_quiz_registrations')->where('id', $registration)->value('status'));

        $this->start($registration)->assertSessionHasNoErrors();
        $this->assertSame($first, (int) DB::table('core_assessment_attempts')->value('quiz_version_id'));

        // A second assignment of the same quiz is how a student takes it again; a self registration stays apart.
        $this->assignQuiz($this->admin, $exam, [$this->student])->assertCreated();
        $this->assertSame(2, DB::table('core_assessment_quiz_registrations')->where('student_id', $this->student->id)->where('status', '!=', 'cancelled')->count());
    }

    public function test_teachers_assign_their_own_quizzes_to_classes_they_teach(): void
    {
        $mine = $this->quiz($this->teacher);
        $theirs = $this->quiz($this->admin);
        $taught = $this->teachingCohort($this->teacher, [$this->student]);
        $outsider = $this->createUser('student', 'Ngoài lớp');
        $helper = $this->createUser('teacher');
        $assisted = $this->teachingCohort($helper, [$outsider], 'assistant');
        $finished = $this->teachingCohort($this->teacher, [$outsider], 'teacher', 'completed');

        $dialog = $this->actingAs($this->teacher)->get(self::TEACHER.'/assignments/create', self::AJAX)->assertOk();
        $name = fn (int $cohort) => DB::table('core_course_cohorts')->where('id', $cohort)->value('name');
        $dialog->assertSeeText($name($taught))->assertDontSeeText($name($finished))->assertDontSeeText($name($assisted))->assertDontSeeText('Ngoài lớp');

        $this->post(self::TEACHER.'/assignments', $this->closingFor($mine) + ['quiz_id' => $mine, 'target_type' => 'cohort', 'cohort_id' => $finished], self::AJAX)
            ->assertUnprocessable()->assertJsonValidationErrors('cohort_id');
        $this->assignQuiz($this->teacher, $mine, [$outsider], [], false)->assertUnprocessable()->assertJsonValidationErrors('student_ids');
        // Another teacher's quiz stays out of reach (an admin's đề chung is not: AssessmentClassTeachersTest).
        $this->assignQuiz($this->teacher, $this->quiz($this->createUser('teacher')), [$this->student], [], false)->assertNotFound();
        $this->assignQuiz($helper, $this->quiz($helper), [], ['target_type' => 'cohort', 'cohort_id' => $assisted], false)
            ->assertUnprocessable()->assertJsonValidationErrors('cohort_id');

        $this->actingAs($this->teacher)->postJson(self::TEACHER.'/assignments', $this->closingFor($mine) + ['quiz_id' => $mine, 'target_type' => 'cohort', 'cohort_id' => $taught], self::AJAX)
            ->assertCreated();
        $this->assignQuiz($this->admin, $theirs, [$outsider])->assertCreated();
        $adminAssignment = (int) DB::table('core_assessment_quiz_assignments')->max('id');
        // Given by an admin to students outside the teacher's classes: not theirs to see (ADR-0036 Amendment 1.12, D4.12).
        $this->actingAs($this->teacher)->get(self::TEACHER.'/assignments')->assertOk()->assertSeeText(DB::table('core_assessment_quizzes')->where('id', $mine)->value('title'))
            ->assertDontSee(self::TEACHER.'/assignments/'.$adminAssignment.'"', false);
        $this->actingAs($this->teacher)->get(self::TEACHER.'/assignments/'.$adminAssignment)->assertNotFound();
        $this->actingAs($this->teacher)->postJson(self::TEACHER.'/assignments/'.$adminAssignment.'/cancel', [], self::AJAX)->assertNotFound();
    }

    public function test_cancelling_closes_its_registrations_and_a_left_student_cannot_start(): void
    {
        $exercise = $this->quiz($this->admin, ['assessment_type' => 'exercise', 'duration_minutes' => '', 'max_attempts' => '2']);
        $cohort = $this->teachingCohort($this->teacher, [$this->student]);
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/assignments', ['quiz_id' => $exercise, 'target_type' => 'cohort', 'cohort_id' => $cohort], self::AJAX)->assertCreated();
        $assignment = (int) DB::table('core_assessment_quiz_assignments')->value('id');
        $registration = (int) DB::table('core_assessment_quiz_registrations')->value('id');

        DB::table('core_course_cohort_students')->where('cohort_id', $cohort)->update(['status' => 'withdrawn', 'left_at' => now()]);
        $this->actingAs($this->student)->get(self::SITE.'/my-courses?tab=exams')->assertOk()->assertSeeText(__('lf.LF_assessment_assignment_issue_left_class'));
        $this->start($registration)->assertSessionHasErrors('attempt');
        DB::table('core_course_cohort_students')->where('cohort_id', $cohort)->update(['status' => 'active', 'left_at' => null]);

        // Students can be added only to a hand-picked assignment.
        $this->actingAs($this->admin)->get(self::ADMIN.'/assignments/'.$assignment.'/students', self::AJAX)->assertNotFound();

        $this->actingAs($this->admin)->postJson(self::ADMIN.'/assignments/'.$assignment.'/cancel', [], self::AJAX)->assertOk()
            ->assertJson(['message' => __('lf.LF_assessment_assignment_cancelled')]);
        $this->assertSame(['cancelled', 'cancelled'], [
            DB::table('core_assessment_quiz_assignments')->value('status'), DB::table('core_assessment_quiz_registrations')->value('status'),
        ]);
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/assignments/'.$assignment.'/cancel', [], self::AJAX)->assertUnprocessable();
        $this->actingAs($this->admin)->get(self::ADMIN.'/assignments/'.$assignment.'/edit', self::AJAX)->assertNotFound();
        $this->start($registration)->assertSessionHasErrors();
    }

    public function test_cancelling_stops_attempts_in_progress_and_keeps_what_was_handed_in(): void
    {
        // ADR-0036 Amendment 1.13 (D4.15): two students, one has handed in, one is half-way.
        $exercise = $this->quiz($this->admin, ['assessment_type' => 'exercise', 'duration_minutes' => '', 'max_attempts' => '2', 'show_result_mode' => 'immediately']);
        $done = $this->createUser('student', 'Đã nộp');
        $cohort = $this->teachingCohort($this->teacher, [$this->student, $done]);
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/assignments', ['quiz_id' => $exercise, 'target_type' => 'cohort', 'cohort_id' => $cohort], self::AJAX)->assertCreated();
        $assignment = (int) DB::table('core_assessment_quiz_assignments')->max('id');
        $registrationOf = fn (User $student) => (int) DB::table('core_assessment_quiz_registrations')->where('student_id', $student->id)->value('id');
        $this->actingAs($done)->post(self::SITE.'/assessments/registrations/'.$registrationOf($done).'/start')->assertRedirect();
        $handedIn = (int) DB::table('core_assessment_attempts')->max('id');
        $this->actingAs($done)->post(self::SITE.'/assessments/attempts/'.$handedIn.'/submit')->assertRedirect();
        $this->start($registrationOf($this->student))->assertRedirect();
        $open = (int) DB::table('core_assessment_attempts')->max('id');
        $question = (int) DB::table('core_assessment_quiz_version_questions')->where('quiz_version_id', DB::table('core_assessment_attempts')->where('id', $open)->value('quiz_version_id'))->value('id');
        $right = collect(json_decode((string) DB::table('core_assessment_quiz_version_questions')->where('id', $question)->value('correct_answer_snapshot'), true)['option_keys'] ?? [])->all();
        $this->actingAs($this->student)->postJson(self::SITE.'/assessments/attempts/'.$open.'/answers', ['question' => $question, 'option_keys' => $right], self::AJAX)->assertOk();

        // The confirmation says how many will stop.
        $this->actingAs($this->admin)->get(self::ADMIN.'/assignments/'.$assignment)->assertOk()
            ->assertSee(e(trans_choice('lf.LF_assessment_assignment_cancel_open', 1, ['count' => 1])), false);

        $this->actingAs($this->admin)->postJson(self::ADMIN.'/assignments/'.$assignment.'/cancel', [], self::AJAX)->assertOk();
        $stopped = DB::table('core_assessment_attempts')->where('id', $open)->first(['status', 'submit_reason', 'score']);
        // Graded from what was saved (SQLite drops the decimals of a DECIMAL).
        $this->assertSame(['graded', 'registration_cancelled', '1.00'], [$stopped->status, $stopped->submit_reason, number_format((float) $stopped->score, 2, '.', '')]);
        $this->assertSame('student', DB::table('core_assessment_attempts')->where('id', $handedIn)->value('submit_reason'));

        // Kept and counted, with its label; nothing more is taken.
        $this->actingAs($this->student)->get(self::SITE.'/assessments/attempts/'.$open.'/result')->assertOk()
            ->assertSeeText(__('lf.LF_assessment_result_reason_registration_cancelled'))->assertSeeText(__('lf.LF_assessment_assignment_cancelled_label'));
        $this->actingAs($this->admin)->get(self::ADMIN.'/results/'.$open)->assertOk()->assertSeeText(__('lf.LF_assessment_assignment_cancelled_label'));
        // The Lượt giao page shows each student's điểm chính thức (ADR-0036 Amendment 1.14, D9.7.4).
        $this->actingAs($this->admin)->get(self::ADMIN.'/assignments/'.$assignment)->assertOk()->assertSeeText('1 / 1')->assertSeeText('0 / 1');
        $this->actingAs($this->student)->postJson(self::SITE.'/assessments/attempts/'.$open.'/answers', ['question' => $question, 'option_keys' => []], self::AJAX)
            ->assertStatus(409);
    }

    public function test_cancelling_one_registration_stops_its_attempt_and_a_failed_close_is_caught_up(): void
    {
        $exercise = $this->quiz($this->admin, ['assessment_type' => 'exercise', 'duration_minutes' => '', 'max_attempts' => '2']);
        $this->assignQuiz($this->admin, $exercise, [$this->student])->assertCreated();
        $registration = (int) DB::table('core_assessment_quiz_registrations')->max('id');
        $this->start($registration)->assertRedirect();
        $attempt = (int) DB::table('core_assessment_attempts')->max('id');

        $this->actingAs($this->admin)->get(self::ADMIN.'/registrations')->assertOk()->assertSee(e(__('lf.LF_assessment_registration_cancel_confirm', ['count' => ':count'])), false);
        $this->actingAs($this->admin)->deleteJson(self::ADMIN.'/registrations', ['ids' => [$registration]], self::AJAX)->assertOk();
        $this->assertSame(['submitted', 'registration_cancelled'], [
            DB::table('core_assessment_attempts')->where('id', $attempt)->value('status') === 'in_progress' ? 'in_progress' : 'submitted',
            DB::table('core_assessment_attempts')->where('id', $attempt)->value('submit_reason'),
        ]);

        // A registration cancelled under the hood with its attempt left open: no answer is taken, nothing is handed in
        // by the student, and assessment:close-overdue ends it.
        $this->assignQuiz($this->admin, $exercise, [$this->student])->assertCreated();
        $second = (int) DB::table('core_assessment_quiz_registrations')->max('id');
        $this->start($second)->assertRedirect();
        $left = (int) DB::table('core_assessment_attempts')->max('id');
        DB::table('core_assessment_quiz_registrations')->where('id', $second)->update(['status' => 'cancelled', 'cancelled_at' => now()]);
        $this->assertThrows(fn () => app(AssessmentAttemptService::class)->saveAnswer($this->customerId, $left, 1, ['option_keys' => []]),
            ValidationException::class);
        $this->artisan('assessment:close-overdue')->assertSuccessful();
        $this->assertSame('registration_cancelled', DB::table('core_assessment_attempts')->where('id', $left)->value('submit_reason'));
    }

    public function test_my_exams_put_the_nearest_due_first_with_the_official_score_and_a_cancelled_assignment(): void
    {
        // Rà học viên 2026-12-06: what can be taken comes first, nearest due time first, none last; ten a page.
        $exercise = $this->quiz($this->admin, ['assessment_type' => 'exercise', 'duration_minutes' => '', 'max_attempts' => '2', 'show_result_mode' => 'immediately']);
        $registrationAfter = function (array $extra) use ($exercise): int {
            $this->assignQuiz($this->admin, $exercise, [$this->student], $extra)->assertCreated();

            return (int) DB::table('core_assessment_quiz_registrations')->max('id');
        };
        $later = $registrationAfter(['due_at' => '2026-12-05T17:00']);
        $none = $registrationAfter([]);
        $sooner = $registrationAfter(['due_at' => '2026-12-03T17:00']);
        // "Bài thi của tôi" keeps this order since "Bài kiểm tra của tôi" joined it (rà UI 2026-12-15).
        $card = fn (int $id) => 'data-learn-exam="'.$id.'"';
        $this->actingAs($this->student)->get(self::SITE.'/my-courses?tab=exams')->assertOk()
            ->assertSeeInOrder([$card($sooner), $card($later), $card($none)], false);

        // Two attempts: the better one is the điểm chính thức (ADR-0036 Amendment 1.14, D9.7).
        $question = (int) DB::table('core_assessment_quiz_version_questions')->value('id');
        $right = json_decode((string) DB::table('core_assessment_quiz_version_questions')->where('id', $question)->value('correct_answer_snapshot'), true)['option_keys'];
        foreach ([$right, []] as $keys) {
            $this->start($sooner)->assertRedirect();
            $attempt = (int) DB::table('core_assessment_attempts')->max('id');
            $this->actingAs($this->student)->post(self::SITE.'/assessments/attempts/'.$attempt.'/submit', ['answers' => [$question => ['present' => '1', 'option_keys' => $keys]]])->assertRedirect();
        }
        $history = $this->actingAs($this->student)->get(self::SITE.'/assessments/registrations/'.$sooner.'/history')->assertOk()->getContent();
        $this->assertSame(1, substr_count($history, 'data-history-best'));
        $this->assertStringContainsString(__('lf.LF_my_learning_exam_score'), $history);
        $page = $this->actingAs($this->student)->get(self::SITE.'/my-courses?tab=exams&view=ended')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/'.preg_quote(__('lf.LF_my_learning_exam_score'), '/').': <strong>1 \/ 1<\/strong>/u', $page);

        // Used up, then its Lượt giao cancelled: the card says so, not "ask the teacher for another attempt".
        $assignment = (int) DB::table('core_assessment_quiz_registrations')->where('id', $sooner)->value('assignment_id');
        $this->assertSame('exhausted', DB::table('core_assessment_quiz_registrations')->where('id', $sooner)->value('status'));
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/assignments/'.$assignment.'/cancel', [], self::AJAX)->assertOk();
        $this->actingAs($this->student)->get(self::SITE.'/my-courses?tab=exams&view=ended')->assertOk()
            ->assertSeeText(__('lf.LF_assessment_assignment_cancelled_label'));
        $this->actingAs($this->student)->get(self::SITE.'/assessments/registrations/'.$sooner.'/history')->assertOk()
            ->assertSeeText(__('lf.LF_assessment_assignment_cancelled_label'))->assertSeeText(__('lf.LF_assessment_assignment_issue_cancelled'))
            ->assertDontSeeText(__('lf.LF_assessment_learner_attempts_used_up'));

        // A reminder's link opens the card of its assignment: the old address leads there too (ADR-0037 D4.4).
        $noneAssignment = (int) DB::table('core_assessment_quiz_registrations')->where('id', $none)->value('assignment_id');
        $this->actingAs($this->student)->get(self::SITE.'/assessments/my?assignment='.$noneAssignment)
            ->assertRedirect(route('student.courses.index', ['tab' => 'exams', 'assignment' => $noneAssignment]).'#assignment-'.$noneAssignment);
        $this->actingAs($this->student)->get(self::SITE.'/my-courses?tab=exams&assignment='.$noneAssignment)->assertOk()
            ->assertSee('id="assignment-'.$noneAssignment.'"', false);
    }

    public function test_the_form_shows_what_the_quiz_sets_and_marks_an_exam_open_for_registration(): void
    {
        // Rà UI 2026-12-03: the settings of the đề under its name, and an exam open for registration named as such.
        $exam = $this->quiz($this->admin);
        $open = $this->quiz($this->admin);
        DB::table('core_assessment_quizzes')->where('id', $open)->update(['registration_open' => true]);
        $summary = __('lf.LF_assessment_quiz_type_exam').' · '.__('lf.LF_assessment_quiz_minutes', ['count' => 60]).' · '
            .trans_choice('lf.LF_assessment_quiz_attempts_count', 1, ['count' => 1]).' · '.__('lf.LF_assessment_quiz_result_after_grading');

        $this->actingAs($this->admin)->get(self::ADMIN.'/assignments/create?quiz_id='.$exam, self::AJAX)->assertOk()
            ->assertSeeText($summary)
            ->assertSee('· '.__('lf.LF_assessment_quiz_registration_open'))
            ->assertSeeText(__('lf.LF_assessment_assignment_quiz_open_warning'))
            ->assertSeeText(__('lf.LF_assessment_assignment_target_pick'));

        $this->actingAs($this->admin)->postJson(self::ADMIN.'/assignments', [
            'quiz_id' => $exam, 'target_type' => 'students', 'student_ids' => [$this->student->id], 'due_at' => '2026-12-05T10:00',
        ], self::AJAX)->assertCreated();
        $this->actingAs($this->admin)->get(self::ADMIN.'/assignments/'.DB::table('core_assessment_quiz_assignments')->max('id').'/edit', self::AJAX)
            ->assertOk()->assertSeeText($summary);
    }

    // ---- fixtures ----

    private function start(int $registrationId, ?User $student = null)
    {
        return $this->actingAs($student ?? $this->student)->post(self::SITE.'/assessments/registrations/'.$registrationId.'/start');
    }

    /** A published quiz with one choice question (Đề thi, 60 minutes, one attempt unless told otherwise). */
    private function quiz(User $user, array $settings = []): int
    {
        $base = $user->role === 'customer_admin' ? self::ADMIN : self::TEACHER;
        $this->actingAs($user)->postJson($base.'/questions', [
            'question_type' => 'single_choice', 'prompt' => 'Chọn '.uniqid(), 'status' => 'published', 'default_points' => '1',
            'scoring_method' => 'all_or_nothing', 'options' => [['text' => 'Sai', 'correct' => 0], ['text' => 'Đúng', 'correct' => 1]],
        ], self::AJAX)->assertCreated();
        $question = (int) DB::table('core_assessment_questions')->max('id');
        $this->actingAs($user)->postJson($base.'/quizzes', $settings + [
            'title' => 'Đề '.uniqid(), 'assessment_type' => 'exam', 'duration_minutes' => '60', 'max_attempts' => '1', 'show_result_mode' => 'after_grading',
        ], self::AJAX)->assertCreated();
        $quiz = (int) DB::table('core_assessment_quizzes')->max('id');
        $section = (int) DB::table('core_assessment_quiz_sections')->where('quiz_id', $quiz)->value('id');
        $this->actingAs($user)->postJson($base.'/quizzes/'.$quiz.'/questions', ['quiz_section_id' => $section, 'question_ids' => [$question]], self::AJAX)->assertCreated();
        $this->actingAs($user)->post($base.'/quizzes/'.$quiz.'/publish')->assertSessionHasNoErrors();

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
