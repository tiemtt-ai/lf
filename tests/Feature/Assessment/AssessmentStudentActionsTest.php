<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use App\Services\Assessment\AssessmentAttemptService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Cộng giờ and Cho làm lại for one student of a Lượt giao (ADR-0036 Amendment 1.15, D4.16).
 */
class AssessmentStudentActionsTest extends TestCase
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

    public function test_add_time_moves_the_deadline_of_the_open_attempt_and_the_page_goes_on(): void
    {
        $exam = $this->quiz($this->admin);
        $this->assignQuiz($this->admin, $exam, [$this->student], ['due_at' => '2026-12-01T10:00'])->assertCreated();
        $assignment = (int) DB::table('core_assessment_quiz_assignments')->value('id');
        $this->start((int) DB::table('core_assessment_quiz_registrations')->value('id'))->assertSessionHasNoErrors();
        $attempt = DB::table('core_assessment_attempts')->first();
        $this->assertSame('2026-12-01 09:00:00', (string) $attempt->deadline_at);
        $url = self::ADMIN.'/assignments/'.$assignment.'/students/'.$this->student->id;

        // The page offers it while the student is at work, and says since when.
        $this->actingAs($this->admin)->get(self::ADMIN.'/assignments/'.$assignment)->assertOk()
            ->assertSee($url.'/extend', false)->assertDontSee($url.'/retake', false)
            ->assertSeeText(__('lf.LF_assessment_assignment_in_progress_since', ['time' => '01/12/2026 08:00']));
        $this->actingAs($this->admin)->get($url.'/extend', self::AJAX)->assertOk()
            ->assertSeeText(__('lf.LF_assessment_assignment_extend_minutes'))->assertSeeText('01/12/2026 09:00');
        $this->actingAs($this->admin)->postJson($url.'/extend', ['minutes' => 7], self::AJAX)->assertUnprocessable()->assertJsonValidationErrors('minutes');

        Carbon::setTestNow('2026-12-01 08:40:00');
        $this->actingAs($this->admin)->postJson($url.'/extend', ['minutes' => 15], self::AJAX)->assertOk()
            ->assertJson(['message' => __('lf.LF_assessment_assignment_extended', ['time' => '01/12/2026 09:15'])]);
        $this->assertSame('2026-12-01 09:15:00', (string) DB::table('core_assessment_attempts')->value('deadline_at'));

        // Saving tells the page the time now left.
        $question = (int) DB::table('core_assessment_quiz_version_questions')->value('id');
        $this->actingAs($this->student)->postJson(self::SITE.'/assessments/attempts/'.$attempt->id.'/answers', ['question' => $question], self::AJAX)
            ->assertOk()->assertJson(['remaining' => 35 * 60]);

        // A page whose clock ran out on the old deadline does not hand the attempt in.
        Carbon::setTestNow('2026-12-01 09:00:05');
        $this->actingAs($this->student)->post(self::SITE.'/assessments/attempts/'.$attempt->id.'/submit', ['answers' => [], 'time_up' => 1])
            ->assertRedirect(self::SITE.'/assessments/attempts/'.$attempt->id)->assertSessionHas('success', __('lf.LF_assessment_learner_time_extended'));
        $this->assertSame('in_progress', DB::table('core_assessment_attempts')->value('status'));

        // Once the new deadline has gone by, it ends as usual; there is nothing left to extend.
        Carbon::setTestNow('2026-12-01 09:16:00');
        $this->actingAs($this->student)->post(self::SITE.'/assessments/attempts/'.$attempt->id.'/submit', ['answers' => [], 'time_up' => 1])
            ->assertRedirect(self::SITE.'/assessments/attempts/'.$attempt->id.'/result');
        $this->assertSame(['timeout', '2026-12-01 09:15:00'], [DB::table('core_assessment_attempts')->value('submit_reason'), (string) DB::table('core_assessment_attempts')->value('submitted_at')]);
        $this->actingAs($this->admin)->postJson($url.'/extend', ['minutes' => 15], self::AJAX)->assertUnprocessable()->assertJsonValidationErrors('minutes');
    }

    /** The sweep picks the attempts to close, then locks each: time added in between keeps the attempt open. */
    public function test_time_added_while_the_overdue_attempts_are_being_closed_wins(): void
    {
        $exam = $this->quiz($this->admin);
        $this->assignQuiz($this->admin, $exam, [$this->student], ['due_at' => '2026-12-01T12:00'])->assertCreated();
        $this->start((int) DB::table('core_assessment_quiz_registrations')->value('id'))->assertSessionHasNoErrors();
        $attempt = DB::table('core_assessment_attempts');
        Carbon::setTestNow('2026-12-01 09:01:00');
        $added = false;
        DB::listen(function ($query) use (&$added, $attempt): void {
            if (! $added && preg_match('/deadline_at\W+ < /', $query->sql)) {
                $added = true;
                (clone $attempt)->update(['deadline_at' => '2026-12-01 09:16:00']);
            }
        });
        $this->assertSame(0, app(AssessmentAttemptService::class)->closeOverdue($this->customerId));
        $this->assertTrue($added);
        $this->assertSame('in_progress', (clone $attempt)->value('status'));

        // Its new deadline and grace over, it closes as usual.
        Carbon::setTestNow('2026-12-01 09:16:31');
        $this->assertSame(1, app(AssessmentAttemptService::class)->closeOverdue($this->customerId));
        $this->assertSame('timeout', (clone $attempt)->value('submit_reason'));
    }

    public function test_added_time_survives_an_edit_of_the_assignment_and_holds_the_answers(): void
    {
        $exam = $this->quiz($this->admin, ['show_result_mode' => 'immediately']);
        $other = $this->createUser('student', 'Học viên Bình');
        $this->assignQuiz($this->admin, $exam, [$this->student, $other], ['due_at' => '2026-12-01T08:10'])->assertCreated();
        $assignment = (int) DB::table('core_assessment_quiz_assignments')->value('id');
        $this->start((int) DB::table('core_assessment_quiz_registrations')->where('student_id', $this->student->id)->value('id'))->assertSessionHasNoErrors();
        $attempt = (int) DB::table('core_assessment_attempts')->where('user_id', $this->student->id)->value('id');
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/assignments/'.$assignment.'/students/'.$this->student->id.'/extend', ['minutes' => 30], self::AJAX)->assertOk();

        // Editing the assignment (here its note) keeps the 30 minutes on top of the hour.
        Carbon::setTestNow('2026-12-01 08:05:00');
        $this->actingAs($this->admin)->putJson(self::ADMIN.'/assignments/'.$assignment, [
            'opens_at' => '2026-12-01T08:00', 'due_at' => '2026-12-01T08:10', 'note' => 'Phòng 2',
        ], self::AJAX)->assertOk();
        $this->assertSame('2026-12-01 09:30:00', (string) DB::table('core_assessment_attempts')->where('id', $attempt)->value('deadline_at'));

        // Bình, done early, waits for the answers until An's added time is over too, not just the closing time + the hour.
        $mine = (int) DB::table('core_assessment_quiz_registrations')->where('student_id', $other->id)->value('id');
        $this->actingAs($other)->post(self::SITE.'/assessments/registrations/'.$mine.'/start')->assertSessionHasNoErrors();
        $done = (int) DB::table('core_assessment_attempts')->where('user_id', $other->id)->value('id');
        $this->actingAs($other)->post(self::SITE.'/assessments/attempts/'.$done.'/submit', ['answers' => []])->assertRedirect();
        Carbon::setTestNow('2026-12-01 09:15:00');
        $this->actingAs($other)->get(self::SITE.'/assessments/attempts/'.$done.'/result')->assertOk()->assertDontSee('lf-exam-review', false)
            ->assertSeeText(__('lf.LF_assessment_learner_answers_at', ['time' => '01/12/2026 09:30']));

        // Once An has handed in, nobody is sitting it any more: the answers show.
        $this->actingAs($this->student)->post(self::SITE.'/assessments/attempts/'.$attempt.'/submit', ['answers' => []])->assertRedirect();
        $this->actingAs($other)->get(self::SITE.'/assessments/attempts/'.$done.'/result')->assertOk()->assertSee('lf-exam-review', false);
    }

    public function test_a_retake_gives_one_more_attempt_until_a_time_of_the_students_own(): void
    {
        $exam = $this->quiz($this->admin, ['show_result_mode' => 'immediately']);
        $other = $this->createUser('student', 'Học viên Bình');
        $this->assignQuiz($this->admin, $exam, [$this->student, $other], ['due_at' => '2026-12-01T10:00'])->assertCreated();
        $assignment = (int) DB::table('core_assessment_quiz_assignments')->value('id');
        $registration = (int) DB::table('core_assessment_quiz_registrations')->where('student_id', $this->student->id)->value('id');
        $this->start($registration)->assertSessionHasNoErrors();
        $first = (int) DB::table('core_assessment_attempts')->value('id');
        $this->actingAs($this->student)->post(self::SITE.'/assessments/attempts/'.$first.'/submit', ['answers' => []])->assertRedirect();
        $url = self::ADMIN.'/assignments/'.$assignment.'/students/'.$this->student->id;

        // No attempt left: offered at once. Bình, still able to sit, is not offered one.
        $page = $this->actingAs($this->admin)->get(self::ADMIN.'/assignments/'.$assignment)->assertOk()->assertSee($url.'/retake', false)
            ->assertDontSee(self::ADMIN.'/assignments/'.$assignment.'/students/'.$other->id.'/retake', false);

        Carbon::setTestNow('2026-12-01 11:00:00');
        $this->start($registration)->assertSessionHasErrors('attempt');
        $this->actingAs($this->admin)->get($url.'/retake', self::AJAX)->assertOk()->assertSee('value="2026-12-02T11:00"', false);
        $this->actingAs($this->admin)->postJson($url.'/retake', ['until' => '2026-12-01T10:30'], self::AJAX)->assertUnprocessable()->assertJsonValidationErrors('until');
        $this->actingAs($this->admin)->postJson($url.'/retake', ['until' => '2026-12-02T10:00'], self::AJAX)->assertOk()
            ->assertJson(['message' => __('lf.LF_assessment_assignment_retake_allowed', ['name' => 'Học viên An'])]);
        $row = DB::table('core_assessment_quiz_registrations')->find($registration);
        $this->assertSame(['active', 1, 1, '2026-12-02 10:00:00'], [$row->status, (int) $row->attempts_used, (int) $row->extra_attempts, (string) $row->personal_due_at]);
        $this->actingAs($this->admin)->get(self::ADMIN.'/assignments/'.$assignment)->assertOk()->assertSeeText('1 / 2')
            ->assertSeeText(__('lf.LF_assessment_assignment_personal_due', ['time' => '02/12/2026 10:00']))->assertDontSee($url.'/retake', false);

        // The answers of an exam wait for the last student it is open to: her own time, the hour, and grace.
        $this->actingAs($this->student)->get(self::SITE.'/assessments/attempts/'.$first.'/result')->assertOk()
            ->assertSeeText(__('lf.LF_assessment_learner_answers_at', ['time' => '02/12/2026 11:00']));

        // She may start once more; Bình, who missed it, may not.
        $this->actingAs($this->student)->get(self::SITE.'/my-courses?tab=exams')->assertOk()
            ->assertSeeText(__('lf.LF_assessment_learner_closes_at', ['time' => '02/12/2026 10:00']));
        $this->start($registration)->assertSessionHasNoErrors();
        $this->assertSame(2, (int) DB::table('core_assessment_attempts')->max('attempt_no'));
        $this->actingAs($other)->post(self::SITE.'/assessments/registrations/'.DB::table('core_assessment_quiz_registrations')->where('student_id', $other->id)->value('id').'/start')
            ->assertSessionHasErrors('attempt');
        $this->actingAs($this->admin)->postJson($url.'/retake', ['until' => '2026-12-03T10:00'], self::AJAX)->assertUnprocessable()->assertJsonValidationErrors('until');
    }

    /** Amendment 1.18: a student's own time is never earlier than the assignment's, which would change nothing. */
    public function test_a_retake_given_before_the_due_time_runs_to_it_at_least(): void
    {
        Carbon::setTestNow('2026-12-01 10:00:00');
        $exam = $this->quiz($this->admin);
        $this->assignQuiz($this->admin, $exam, [$this->student], ['due_at' => '2026-12-05T17:00'])->assertCreated();
        $assignment = (int) DB::table('core_assessment_quiz_assignments')->value('id');
        $registration = (int) DB::table('core_assessment_quiz_registrations')->value('id');
        $this->start($registration)->assertSessionHasNoErrors();
        $this->actingAs($this->student)->post(self::SITE.'/assessments/attempts/'.DB::table('core_assessment_attempts')->value('id').'/submit', ['answers' => []])->assertRedirect();
        $url = self::ADMIN.'/assignments/'.$assignment.'/students/'.$this->student->id.'/retake';

        $this->actingAs($this->admin)->get($url, self::AJAX)->assertOk()
            ->assertSee('value="2026-12-05T17:00"', false)->assertSee('min="2026-12-05T17:00"', false);
        $this->actingAs($this->admin)->postJson($url, ['until' => '2026-12-04T17:00'], self::AJAX)->assertUnprocessable()
            ->assertJsonValidationErrors(['until' => __('lf.LF_assessment_assignment_retake_error_until')]);
        $this->actingAs($this->admin)->postJson($url, ['until' => '2026-12-05T17:00'], self::AJAX)->assertOk();
        $this->assertSame(1, (int) DB::table('core_assessment_quiz_registrations')->value('extra_attempts'));
        // The same as everyone's: not shown as a time of her own.
        $this->actingAs($this->admin)->get(self::ADMIN.'/assignments/'.$assignment)->assertOk()->assertSeeText('1 / 2')
            ->assertDontSeeText(__('lf.LF_assessment_assignment_personal_due', ['time' => '05/12/2026 17:00']));
    }

    /** Amendment 1.19: who used up the assignment is not added to it again (one more attempt is Cho làm lại). */
    public function test_adding_students_leaves_out_who_used_the_assignment_up_but_not_who_was_taken_off(): void
    {
        $exam = $this->quiz($this->admin);
        $chi = $this->createUser('student', 'Học viên Chi');
        $this->assignQuiz($this->admin, $exam, [$this->student], ['due_at' => '2026-12-31T10:00'])->assertCreated();
        $assignment = (int) DB::table('core_assessment_quiz_assignments')->value('id');
        $this->start((int) DB::table('core_assessment_quiz_registrations')->value('id'))->assertSessionHasNoErrors();
        $this->actingAs($this->student)->post(self::SITE.'/assessments/attempts/'.DB::table('core_assessment_attempts')->value('id').'/submit', ['answers' => []])->assertRedirect();
        $this->assertSame('exhausted', DB::table('core_assessment_quiz_registrations')->value('status'));
        $url = self::ADMIN.'/assignments/'.$assignment.'/students';

        $this->actingAs($this->admin)->get($url, self::AJAX)->assertOk()->assertSeeText('Học viên Chi')->assertDontSeeText('Học viên An');
        $this->actingAs($this->admin)->postJson($url, ['student_ids' => [$this->student->id, $chi->id]], self::AJAX)->assertCreated()
            ->assertJson(['message' => trans_choice('lf.LF_assessment_assignment_students_added', 1, ['count' => 1]).' '
                .trans_choice('lf.LF_assessment_registration_skipped', 1, ['count' => 1])]);
        $this->assertSame(1, DB::table('core_assessment_quiz_registrations')->where('student_id', $this->student->id)->count());

        // Taken off the assignment: added again with a registration of their own.
        $chiRegistration = (int) DB::table('core_assessment_quiz_registrations')->where('student_id', $chi->id)->value('id');
        $this->actingAs($this->admin)->deleteJson(self::ADMIN.'/registrations', ['ids' => [$chiRegistration]], self::AJAX)->assertOk();
        $this->actingAs($this->admin)->get($url, self::AJAX)->assertOk()->assertSeeText('Học viên Chi');
        $this->actingAs($this->admin)->postJson($url, ['student_ids' => [$chi->id]], self::AJAX)->assertCreated();
        $this->assertSame(['cancelled', 'active'], DB::table('core_assessment_quiz_registrations')->where('student_id', $chi->id)
            ->orderBy('id')->pluck('status')->all());
    }

    /** Taken off and added again, a student has two registrations: Cộng giờ and Cho làm lại act on the live one. */
    public function test_a_student_added_back_is_given_time_and_a_retake_on_the_live_registration(): void
    {
        $exam = $this->quiz($this->admin);
        $this->assignQuiz($this->admin, $exam, [$this->student], ['due_at' => '2026-12-31T10:00'])->assertCreated();
        $assignment = (int) DB::table('core_assessment_quiz_assignments')->value('id');
        $first = (int) DB::table('core_assessment_quiz_registrations')->value('id');
        $this->actingAs($this->admin)->deleteJson(self::ADMIN.'/registrations', ['ids' => [$first]], self::AJAX)->assertOk();
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/assignments/'.$assignment.'/students', ['student_ids' => [$this->student->id]], self::AJAX)->assertCreated();
        $live = (int) DB::table('core_assessment_quiz_registrations')->where('status', 'active')->value('id');
        $this->assertNotSame($first, $live);
        $url = self::ADMIN.'/assignments/'.$assignment.'/students/'.$this->student->id;

        $this->start($live)->assertSessionHasNoErrors();
        $attempt = (int) DB::table('core_assessment_attempts')->value('id');
        $this->actingAs($this->admin)->get($url.'/extend', self::AJAX)->assertOk();
        $this->actingAs($this->admin)->postJson($url.'/extend', ['minutes' => 15], self::AJAX)->assertOk();
        $this->assertSame('2026-12-01 09:15:00', (string) DB::table('core_assessment_attempts')->where('id', $attempt)->value('deadline_at'));

        $this->actingAs($this->student)->post(self::SITE.'/assessments/attempts/'.$attempt.'/submit', ['answers' => []])->assertRedirect();
        $this->actingAs($this->admin)->get($url.'/retake', self::AJAX)->assertOk();
        $this->actingAs($this->admin)->postJson($url.'/retake', ['until' => '2026-12-31T10:00'], self::AJAX)->assertOk();
        $this->assertSame([0, 1], DB::table('core_assessment_quiz_registrations')->orderBy('id')->pluck('extra_attempts')->map(fn ($n) => (int) $n)->all());
    }

    /** D4.10: an exam open for registration is never given at the same time, nor the other way round. */
    public function test_an_exam_open_for_registration_is_not_given_again_and_a_retake_keeps_it_closed(): void
    {
        $exam = $this->quiz($this->admin);
        $this->assignQuiz($this->admin, $exam, [$this->student], ['due_at' => '2026-12-01T10:00'])->assertCreated();
        $assignment = (int) DB::table('core_assessment_quiz_assignments')->value('id');
        $registration = (int) DB::table('core_assessment_quiz_registrations')->value('id');
        $this->start($registration)->assertSessionHasNoErrors();
        $attempt = (int) DB::table('core_assessment_attempts')->value('id');
        $this->actingAs($this->student)->post(self::SITE.'/assessments/attempts/'.$attempt.'/submit', ['answers' => []])->assertRedirect();
        $url = self::ADMIN.'/assignments/'.$assignment.'/students/'.$this->student->id;

        // Closed, then opened for registration.
        Carbon::setTestNow('2026-12-01 11:00:00');
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$exam.'/registration', ['open' => '1'])->assertSessionHasNoErrors();

        // Neither a later closing time nor a retake gives it again meanwhile.
        $this->actingAs($this->admin)->putJson(self::ADMIN.'/assignments/'.$assignment, [
            'opens_at' => '2026-12-01T08:00', 'due_at' => '2026-12-01T12:00', 'note' => null,
        ], self::AJAX)->assertUnprocessable()->assertJsonValidationErrors(['due_at' => __('lf.LF_assessment_assignment_error_exam_open')]);
        $this->actingAs($this->admin)->putJson(self::ADMIN.'/assignments/'.$assignment, [
            'opens_at' => '2026-12-01T08:00', 'due_at' => '2026-12-01T10:00', 'note' => 'Phòng 2',
        ], self::AJAX)->assertOk();
        $this->actingAs($this->admin)->postJson($url.'/retake', ['until' => '2026-12-02T10:00'], self::AJAX)
            ->assertUnprocessable()->assertJsonValidationErrors(['until' => __('lf.LF_assessment_assignment_error_exam_open')]);

        // Registration closed: the retake is given; while it runs, registration does not open.
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$exam.'/registration', ['open' => '0'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->postJson($url.'/retake', ['until' => '2026-12-02T10:00'], self::AJAX)->assertOk();
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$exam.'/registration', ['open' => '1'])
            ->assertSessionHasErrors(['status' => __('lf.LF_assessment_quiz_error_exam_given')]);
        Carbon::setTestNow('2026-12-02 10:01:00');
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$exam.'/registration', ['open' => '1'])->assertSessionHasNoErrors();
    }

    public function test_registration_follows_the_mode_of_the_version_given_not_the_current_one(): void
    {
        // ADR-0036 Amendment 1.17. An exam given, then re-published as a Bài tập, still does not open.
        $exam = $this->quiz($this->admin);
        $this->assignQuiz($this->admin, $exam, [$this->student], ['due_at' => '2026-12-01T10:00'])->assertCreated();
        $this->republishAs($exam, 'exercise');
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$exam.'/registration', ['open' => '1'])
            ->assertSessionHasErrors(['status' => __('lf.LF_assessment_quiz_error_exam_given')]);
        Carbon::setTestNow('2026-12-01 10:01:00');
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$exam.'/registration', ['open' => '1'])->assertSessionHasNoErrors();

        // A Bài tập given without a due time does not keep the quiz, re-published as an exam, closed for good.
        $exercise = $this->quiz($this->admin, ['assessment_type' => 'exercise', 'duration_minutes' => '']);
        $this->assignQuiz($this->admin, $exercise, [$this->student])->assertCreated();
        $this->assertNull(DB::table('core_assessment_quiz_assignments')->where('quiz_id', $exercise)->value('due_at'));
        $this->republishAs($exercise, 'exam');
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$exercise.'/registration', ['open' => '1'])->assertSessionHasNoErrors();
    }

    public function test_a_class_member_who_never_opened_it_gets_a_retake_and_only_who_manages_it_gives_one(): void
    {
        $exercise = $this->quiz($this->admin, ['assessment_type' => 'exercise', 'duration_minutes' => '', 'max_attempts' => '2']);
        $cohort = $this->teachingCohort($this->teacher, [$this->student]);
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/assignments', [
            'quiz_id' => $exercise, 'target_type' => 'cohort', 'cohort_id' => $cohort, 'due_at' => '2026-12-01T09:00', 'lock_after_due' => 1,
        ], self::AJAX)->assertCreated();
        $assignment = (int) DB::table('core_assessment_quiz_assignments')->value('id');
        // A class member with no registration yet (joined, never opened the page).
        $late = $this->createUser('student', 'Học viên Chi');
        $this->seatInCohort($cohort, $late);
        $path = '/assignments/'.$assignment.'/students/'.$late->id.'/retake';

        Carbon::setTestNow('2026-12-01 10:00:00');
        // The class teacher sees the assignment (D4.12) but does not change it (D4.14).
        $this->actingAs($this->teacher)->get(self::TEACHER.'/assignments/'.$assignment)->assertOk()->assertDontSee(self::TEACHER.$path, false);
        $this->actingAs($this->teacher)->postJson(self::TEACHER.$path, ['until' => '2026-12-02T09:00'], self::AJAX)->assertForbidden();
        $this->actingAs($this->admin)->get(self::ADMIN.'/assignments/'.$assignment)->assertOk()->assertSee(self::ADMIN.$path, false);

        $this->actingAs($this->admin)->postJson(self::ADMIN.$path, ['until' => '2026-12-02T09:00'], self::AJAX)->assertOk();
        $registration = DB::table('core_assessment_quiz_registrations')->where('student_id', $late->id)->first();
        $this->assertSame(['assigned', 'active', 0, '2026-12-02 09:00:00'],
            [$registration->source, $registration->status, (int) $registration->extra_attempts, (string) $registration->personal_due_at]);

        // Locked at the due time: hers is her own; handed in before it, not late.
        $this->actingAs($late)->post(self::SITE.'/assessments/registrations/'.$registration->id.'/start')->assertSessionHasNoErrors();
        $attempt = DB::table('core_assessment_attempts')->where('user_id', $late->id)->first();
        $this->assertSame('2026-12-02 09:00:00', (string) $attempt->deadline_at);
        $this->actingAs($late)->post(self::SITE.'/assessments/attempts/'.$attempt->id.'/submit', ['answers' => []])->assertRedirect();
        $this->actingAs($this->admin)->get(self::ADMIN.'/assignments/'.$assignment)->assertOk()->assertDontSeeText(__('lf.LF_assessment_assignment_late'));

        // Someone out of the class gets nothing.
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/assignments/'.$assignment.'/students/'.$this->teacher->id.'/retake', ['until' => '2026-12-02T09:00'], self::AJAX)->assertNotFound();
    }

    // ---- fixtures ----

    /** The draft switched to another mode, then published as a new version. */
    private function republishAs(int $quizId, string $type): void
    {
        DB::table('core_assessment_quizzes')->where('id', $quizId)->update(['assessment_type' => $type, 'duration_minutes' => 60]);
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$quizId.'/publish')->assertSessionHasNoErrors();
        $this->assertSame($type, DB::table('core_assessment_quizzes as z')->join('core_assessment_quiz_versions as v', 'v.id', '=', 'z.current_version_id')
            ->where('z.id', $quizId)->value('v.assessment_type'));
    }

    private function start(int $registrationId)
    {
        return $this->actingAs($this->student)->post(self::SITE.'/assessments/registrations/'.$registrationId.'/start');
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
