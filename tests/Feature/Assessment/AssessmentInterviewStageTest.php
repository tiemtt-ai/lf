<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use App\Services\Assessment\AssessmentAttemptService;
use App\Services\Assessment\AssessmentCompositeAttemptService;
use App\Services\Assessment\AssessmentStatisticsService;
use App\Support\Notifications\NotificationTypes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Chặng Nói hẹn giờ của Bài thi tổ hợp (ADR-0038): soạn chặng (đứng cuối, chỉ câu Nói, ngoài đồng hồ), ca hỏi thi,
 * thí sinh đặt / đổi / huỷ lịch (mốc 2 giờ, số chỗ), nhắc 24 giờ, giám khảo hỏi và chấm, vắng, quá hạn, hẹn lại.
 */
class AssessmentInterviewStageTest extends TestCase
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
        $this->student = $this->createUser('student');
        Carbon::setTestNow(Carbon::parse('2026-12-01 08:00:00', config('app.timezone')));
    }

    public function test_the_interview_stage_is_last_speaking_only_and_outside_the_clock(): void
    {
        $exam = $this->composite();
        $timed = $this->stage($exam, ['title' => 'Trắc nghiệm', 'duration_minutes' => '10', 'break_minutes' => '5']);
        $interview = $this->stage($exam, ['title' => 'Nói', 'duration_minutes' => '15', 'stage_type' => 'interview', 'interview_due_days' => '14']);
        $this->ajax(self::ADMIN.'/quizzes/'.$exam.'/stages', ['title' => 'Nói 2', 'duration_minutes' => '15', 'stage_type' => 'interview', 'interview_due_days' => '7'])
            ->assertUnprocessable();
        // A timed stage added later still goes before the interview.
        $later = $this->stage($exam, ['title' => 'Đọc', 'duration_minutes' => '20', 'break_minutes' => '5']);
        $this->assertSame([$timed, $later, $interview], DB::table('core_assessment_quiz_stages')->where('quiz_id', $exam)->orderBy('sort_order')->pluck('id')->map(fn ($id) => (int) $id)->all());

        $choice = $this->quiz([$this->choiceQuestion()]);
        $mixed = $this->quiz([$this->speakingQuestion(), $this->choiceQuestion()]);
        $speaking = $this->quiz([$this->speakingQuestion(), $this->speakingQuestion()]);
        $add = fn (int $stage, int $quiz) => $this->ajax(self::ADMIN.'/quizzes/'.$exam.'/stages/'.$stage.'/quizzes', ['quiz_ids' => [$quiz]]);
        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/'.$exam.'/stages/'.$interview.'/quizzes/pick', self::AJAX)->assertOk()
            ->assertSeeText(DB::table('core_assessment_quizzes')->where('id', $speaking)->value('title'))
            ->assertDontSeeText(DB::table('core_assessment_quizzes')->where('id', $mixed)->value('title'));
        $add($interview, $mixed)->assertUnprocessable();
        $add($interview, $speaking)->assertCreated();
        $add($timed, $choice)->assertCreated();
        $add($later, $this->quiz([$this->choiceQuestion()]))->assertCreated();
        // The interview stage never moves.
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$exam.'/stages/'.$interview.'/move', ['direction' => 'up'])->assertRedirect();
        $this->assertSame($interview, (int) DB::table('core_assessment_quiz_stages')->where('quiz_id', $exam)->orderByDesc('sort_order')->value('id'));

        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$exam.'/publish')->assertSessionHasNoErrors();
        $version = DB::table('core_assessment_quiz_versions')->where('quiz_id', $exam)->first();
        // The sitting: 10 + 5 (break) + 20; the break after the last timed stage and the interview are outside it.
        $this->assertSame(35, (int) $version->duration_minutes);
        $stages = DB::table('core_assessment_quiz_version_stages')->where('quiz_version_id', $version->id)->orderBy('stage_no')->get();
        $this->assertSame(['timed', 'timed', 'interview'], $stages->pluck('stage_mode')->all());
        $this->assertSame([0, 0], [(int) $stages[1]->break_minutes, (int) $stages[2]->break_minutes]);
        $this->assertSame(14, (int) $stages[2]->interview_due_days);
        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/'.$exam.'?tab=interviews')->assertOk()->assertSee('assessment-quiz-tab-interviews', false);
    }

    public function test_students_book_a_ca_and_the_examiner_interviews_and_scores_them(): void
    {
        [$exam, $questions] = $this->examWithInterview();
        // 09:00–10:00 tomorrow, 15 minutes each: four ca.
        $this->openSlots($exam, ['date' => '2026-12-02', 'from' => '09:00', 'to' => '10:00'])->assertCreated();
        $this->assertSame(4, DB::table('core_assessment_interview_slots')->where('quiz_id', $exam)->count());
        $this->openSlots($exam, ['date' => '2026-12-02', 'from' => '09:30'])->assertUnprocessable()->assertJsonValidationErrors('examiner_id');
        $this->openSlots($exam, ['date' => '2026-11-30', 'from' => '09:00'])->assertUnprocessable()->assertJsonValidationErrors('from');
        $slots = DB::table('core_assessment_interview_slots')->where('quiz_id', $exam)->orderBy('starts_at')->pluck('id')->map(fn ($id) => (int) $id)->all();

        $attempt = $this->start($exam);
        $stage = $this->interviewStage($attempt);
        $this->assertSame('2026-12-15 08:00:00', Carbon::parse($stage->interview_due_at)->format('Y-m-d H:i:s'));
        $this->actingAs($this->student)->get(self::SITE.'/assessments/attempts/'.$attempt)->assertOk()
            ->assertSeeText(__('lf.LF_assessment_interview_learner_book'))->assertSeeText('09:15–09:30');

        $this->book($attempt, $slots[0])->assertSessionHasNoErrors();
        $other = $this->createUser('student');
        $otherAttempt = $this->start($exam, $other);
        $this->book($otherAttempt, $slots[0], $other)->assertSessionHasErrors('slot_id');
        $this->book($attempt, $slots[1])->assertSessionHasNoErrors();
        $this->assertSame([['cancelled', 'student', (int) $slots[0]], ['booked', null, (int) $slots[1]]], DB::table('core_assessment_interview_bookings')
            ->where('attempt_stage_id', $stage->id)->orderBy('id')->get()->map(fn ($b) => [$b->status, $b->cancel_reason, (int) $b->slot_id])->all());
        $this->book($otherAttempt, $slots[0], $other)->assertSessionHasNoErrors();

        // 24 hours before the ca: one reminder, once.
        $this->travelTo(Carbon::parse('2026-12-01 09:20:00', config('app.timezone')));
        $this->artisan('assessment:notify-interviews')->assertSuccessful();
        $this->artisan('assessment:notify-interviews')->assertSuccessful();
        $this->assertSame(2, DB::table('notification_inbox')->where('type', NotificationTypes::INTERVIEW_REMINDER)->count());
        $row = DB::table('notification_inbox')->where('user_id', $this->student->id)->first();
        $this->assertStringContainsString('09:15 02/12/2026', NotificationTypes::present($row)['text']);
        $this->assertStringEndsWith('/assessments/attempts/'.$attempt, NotificationTypes::url($row));

        // The timed part ends; the exam waits for the interview.
        $timed = DB::table('core_assessment_attempt_stages')->where('attempt_id', $attempt)->whereNull('interview_due_at')->first();
        $this->actingAs($this->student)->post(self::SITE.'/assessments/attempts/'.$attempt.'/stages/'.$timed->id.'/submit')->assertRedirect();
        $this->assertSame(['submitted', 'pending'], $this->stateOf($attempt));
        $this->actingAs($this->student)->get(self::SITE.'/assessments/attempts/'.$attempt.'/result')->assertOk()
            ->assertSeeText(__('lf.LF_assessment_interview_learner_waiting'))->assertSeeText(__('lf.LF_assessment_interview_learner_your_slot'));
        // Within 2 hours of the ca the booking is locked for the student.
        $this->travelTo(Carbon::parse('2026-12-02 08:00:00', config('app.timezone')));
        $this->actingAs($this->student)->delete(self::SITE.'/assessments/attempts/'.$attempt.'/interview')->assertSessionHasErrors('slot_id');

        $booking = (int) DB::table('core_assessment_interview_bookings')->where('attempt_stage_id', $stage->id)->where('status', 'booked')->value('id');
        $this->actingAs($this->teacher)->get(self::TEACHER.'/interviews?view=today')->assertOk()->assertSeeText($this->student->name);
        $this->actingAs($this->teacher)->post(self::TEACHER.'/interviews/'.$booking.'/start')->assertSessionHasErrors('booking');
        $this->travelTo(Carbon::parse('2026-12-02 09:16:00', config('app.timezone')));
        $this->actingAs($this->teacher)->post(self::TEACHER.'/interviews/'.$booking.'/start')->assertRedirect(self::TEACHER.'/interviews/'.$booking);
        $child = DB::table('core_assessment_attempts')->where('attempt_stage_id', $stage->id)->first();
        $this->assertSame('in_progress', $child->status);
        // The student never answers the speaking quiz of the interview.
        $this->actingAs($this->student)->get(self::SITE.'/assessments/attempts/'.$child->id)->assertRedirect(self::SITE.'/assessments/attempts/'.$attempt);
        // Nor hands it in, nor ends the stage: both are the examiner's, and would leave the booking with nothing to record.
        $this->actingAs($this->student)->post(self::SITE.'/assessments/attempts/'.$child->id.'/submit');
        $this->actingAs($this->student)->post(self::SITE.'/assessments/attempts/'.$attempt.'/stages/'.$stage->id.'/submit');
        $this->assertSame('in_progress', DB::table('core_assessment_attempts')->where('id', $child->id)->value('status'));
        $this->assertSame(['in_progress', null], [DB::table('core_assessment_attempt_stages')->where('id', $stage->id)->value('status'),
            DB::table('core_assessment_attempt_stages')->where('id', $stage->id)->value('submit_reason')]);
        $versionQuestions = DB::table('core_assessment_quiz_version_questions')->where('quiz_version_id', $child->quiz_version_id)->orderBy('sort_order')->pluck('id')->all();
        $this->actingAs($this->teacher)->get(self::TEACHER.'/interviews/'.$booking)->assertOk()->assertSee('name="scores['.$versionQuestions[0].'][score]"', false);

        $this->actingAs($this->teacher)->post(self::TEACHER.'/interviews/'.$booking.'/complete', ['scores' => [
            $versionQuestions[0] => ['score' => '5', 'feedback' => ''],
            $versionQuestions[1] => ['score' => '1'],
        ]])->assertSessionHasErrors();
        $this->actingAs($this->teacher)->post(self::TEACHER.'/interviews/'.$booking.'/complete', ['scores' => [
            $versionQuestions[0] => ['score' => '1', 'feedback' => 'Phát âm tốt'],
            $versionQuestions[1] => ['score' => '0.5'],
        ]])->assertRedirect()->assertSessionHasNoErrors();

        $child = DB::table('core_assessment_attempts')->find($child->id);
        $this->assertSame(['graded', '1.50'], [$child->status, number_format((float) $child->score, 2)]);
        $stage = DB::table('core_assessment_attempt_stages')->find($stage->id);
        $this->assertSame(['submitted', 'examiner'], [$stage->status, $stage->submit_reason]);
        $this->assertSame(['graded', 'completed'], $this->stateOf($attempt));
        $this->assertSame('2.50', number_format((float) DB::table('core_assessment_attempts')->where('id', $attempt)->value('score'), 2));
        $this->assertSame('done', DB::table('core_assessment_interview_bookings')->where('id', $booking)->value('status'));
        // The examiner reads and may regrade the speaking quiz they asked.
        $this->actingAs($this->teacher)->get(self::TEACHER.'/results/'.$child->id)->assertOk()->assertSeeText('Phát âm tốt');
        $this->assertSame(2, DB::table('core_assessment_answers')->where('attempt_id', $child->id)->where('grading_status', 'graded')->count());
        // Thống kê: the interview counts as a stage taken, with its score (D7).
        $stats = app(AssessmentStatisticsService::class)->forComposite($this->customerId, $this->admin, $exam)['stages'][1];
        $this->assertSame([0, 1.5], [$stats['skipped'], $stats['highest']]);
    }

    public function test_cancelled_and_changed_ca_absent_timeout_and_reopen(): void
    {
        [$exam] = $this->examWithInterview();
        $this->openSlots($exam, ['date' => '2026-12-02', 'from' => '09:00', 'to' => '09:30'])->assertCreated();
        $slots = DB::table('core_assessment_interview_slots')->where('quiz_id', $exam)->orderBy('starts_at')->pluck('id')->map(fn ($id) => (int) $id)->all();
        $attempt = $this->start($exam);
        $stage = $this->interviewStage($attempt);
        $this->book($attempt, $slots[0])->assertSessionHasNoErrors();

        // A booked ca keeps its time and cannot be deleted; changing its place tells the student; cancelling frees them.
        $edit = ['date' => '2026-12-02', 'from' => '09:00', 'length' => '15', 'examiner_id' => $this->teacher->id, 'capacity' => '1',
            'place_type' => 'center', 'place' => 'Phòng 101'];
        $this->actingAs($this->admin)->putJson(self::ADMIN.'/quizzes/'.$exam.'/interview-slots/'.$slots[0], ['from' => '10:00'] + $edit, self::AJAX)
            ->assertUnprocessable()->assertJsonValidationErrors('from');
        $this->actingAs($this->admin)->putJson(self::ADMIN.'/quizzes/'.$exam.'/interview-slots/'.$slots[0], $edit, self::AJAX)->assertOk();
        $this->assertSame(1, DB::table('notification_inbox')->where('type', NotificationTypes::INTERVIEW_CHANGED)->where('user_id', $this->student->id)->count());
        $this->actingAs($this->admin)->deleteJson(self::ADMIN.'/quizzes/'.$exam.'/interview-slots/'.$slots[0], [], self::AJAX)->assertStatus(409);
        $this->actingAs($this->admin)->deleteJson(self::ADMIN.'/quizzes/'.$exam.'/interview-slots/'.$slots[1], [], self::AJAX)->assertOk();
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/quizzes/'.$exam.'/interview-slots/'.$slots[0].'/cancel', [], self::AJAX)->assertOk();
        $released = DB::table('core_assessment_interview_bookings')->where('attempt_stage_id', $stage->id)->first();
        $this->assertSame(['cancelled', 'slot_cancelled'], [$released->status, $released->cancel_reason]);
        $this->assertSame(1, DB::table('notification_inbox')->where('type', NotificationTypes::INTERVIEW_CANCELLED)->where('user_id', $this->student->id)->count());

        // The admin books for the student past the 2-hour mark; the student is told.
        $this->openSlots($exam, ['date' => '2026-12-01', 'from' => '09:00'])->assertCreated();
        $soon = (int) DB::table('core_assessment_interview_slots')->where('quiz_id', $exam)->where('status', 'open')->orderBy('starts_at')->value('id');
        $this->book($attempt, $soon)->assertSessionHasErrors('slot_id');
        $this->actingAs($this->admin)->post(self::ADMIN.'/results/'.$attempt.'/interview', ['slot_id' => $soon])->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('notification_inbox')->where('type', NotificationTypes::INTERVIEW_CHANGED)->where('user_id', $this->student->id)->count());
        $this->actingAs($this->admin)->get(self::ADMIN.'/results/'.$attempt)->assertOk()->assertSeeText(__('lf.LF_assessment_interview_cancel_for'));

        // Vắng: 0 for the stage, the exam ends; Hẹn lại brings the stage back with a new due time.
        $this->travelTo(Carbon::parse('2026-12-01 09:05:00', config('app.timezone')));
        $timed = DB::table('core_assessment_attempt_stages')->where('attempt_id', $attempt)->whereNull('interview_due_at')->first();
        $this->actingAs($this->student)->post(self::SITE.'/assessments/attempts/'.$attempt.'/stages/'.$timed->id.'/submit')->assertRedirect();
        $booking = (int) DB::table('core_assessment_interview_bookings')->where('attempt_stage_id', $stage->id)->where('status', 'booked')->value('id');
        $this->actingAs($this->teacher)->postJson(self::TEACHER.'/interviews/'.$booking.'/absent', [], self::AJAX)->assertOk()->assertJsonStructure(['redirect']);
        $stage = DB::table('core_assessment_attempt_stages')->find($stage->id);
        $this->assertSame(['submitted', 'absent', '0.00'], [$stage->status, $stage->submit_reason, number_format((float) $stage->score, 2)]);
        $this->assertSame(['graded', 'not_required'], $this->stateOf($attempt));
        $this->actingAs($this->student)->get(self::SITE.'/assessments/attempts/'.$attempt.'/result')->assertOk()
            ->assertSeeText(__('lf.LF_assessment_interview_learner_ended_absent'));

        $this->actingAs($this->teacher)->post(self::TEACHER.'/results/'.$attempt.'/interview/reopen')->assertNotFound();
        $this->actingAs($this->admin)->post(self::ADMIN.'/results/'.$attempt.'/interview/reopen')->assertSessionHasNoErrors();
        $stage = DB::table('core_assessment_attempt_stages')->find($stage->id);
        $this->assertSame(['pending', null, '2026-12-15 09:05'], [$stage->status, $stage->score, Carbon::parse($stage->interview_due_at)->format('Y-m-d H:i')]);
        $this->assertSame(['submitted', 'pending'], $this->stateOf($attempt));

        // Past the due time: with a booking the stage waits for the examiner; without one it ends at 0.
        $this->openSlots($exam, ['date' => '2026-12-10', 'from' => '09:00'])->assertCreated();
        $this->book($attempt, (int) DB::table('core_assessment_interview_slots')->where('quiz_id', $exam)->max('id'))->assertSessionHasNoErrors();
        $other = $this->createUser('student');
        $otherAttempt = $this->start($exam, $other);
        $this->travelTo(Carbon::parse('2026-12-16 10:00:00', config('app.timezone')));
        $this->artisan('assessment:close-overdue')->assertSuccessful();
        $this->assertSame('pending', $this->interviewStage($attempt)->status);
        $closed = $this->interviewStage($otherAttempt);
        $this->assertSame(['submitted', 'timeout'], [$closed->status, $closed->submit_reason]);
        $this->assertSame('graded', $this->stateOf($otherAttempt)[0]);
        $this->actingAs($this->teacher)->get(self::TEACHER.'/interviews?view=unrecorded')->assertOk()->assertSeeText($this->student->name);
    }

    public function test_a_cancelled_enrollment_closes_the_interview_stage_and_frees_its_ca(): void
    {
        [$exam] = $this->examWithInterview();
        $this->openSlots($exam, ['date' => '2026-12-02', 'from' => '09:00'])->assertCreated();
        $attempt = $this->start($exam);
        $this->book($attempt, (int) DB::table('core_assessment_interview_slots')->where('quiz_id', $exam)->value('id'))->assertSessionHasNoErrors();
        $timed = DB::table('core_assessment_attempt_stages')->where('attempt_id', $attempt)->whereNull('interview_due_at')->first();
        $this->actingAs($this->student)->post(self::SITE.'/assessments/attempts/'.$attempt.'/stages/'.$timed->id.'/submit')->assertRedirect();

        // The course's cancellation reaches the exam through closeCancelled (CourseEnrollmentLifecycleService).
        $this->assertTrue(app(AssessmentCompositeAttemptService::class)->closeCancelled($this->customerId, $attempt));
        $stage = $this->interviewStage($attempt);
        $this->assertSame(['submitted', 'enrollment_cancelled'], [$stage->status, $stage->submit_reason]);
        $this->assertSame(['cancelled', 'enrollment_cancelled'], array_values((array) DB::table('core_assessment_interview_bookings')
            ->where('attempt_stage_id', $stage->id)->first(['status', 'cancel_reason'])));
        $this->assertSame('graded', $this->stateOf($attempt)[0]);
    }

    /** @return array{0: int, 1: list<int>} the published exam and its speaking questions */
    private function examWithInterview(): array
    {
        $exam = $this->composite();
        $questions = [$this->speakingQuestion(), $this->speakingQuestion()];
        $timed = $this->stage($exam, ['title' => 'Trắc nghiệm', 'duration_minutes' => '10']);
        $interview = $this->stage($exam, ['title' => 'Nói', 'duration_minutes' => '15', 'stage_type' => 'interview', 'interview_due_days' => '14']);
        $this->ajax(self::ADMIN.'/quizzes/'.$exam.'/stages/'.$timed.'/quizzes', ['quiz_ids' => [$this->quiz([$this->choiceQuestion()])]])->assertCreated();
        $this->ajax(self::ADMIN.'/quizzes/'.$exam.'/stages/'.$interview.'/quizzes', ['quiz_ids' => [$this->quiz($questions)]])->assertCreated();
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$exam.'/publish')->assertSessionHasNoErrors();

        return [$exam, $questions];
    }

    private function openSlots(int $exam, array $data)
    {
        return $this->actingAs($this->admin)->postJson(self::ADMIN.'/quizzes/'.$exam.'/interview-slots', $data + [
            'length' => '15', 'examiner_id' => $this->teacher->id, 'capacity' => '1', 'place_type' => 'center', 'place' => 'Phòng 203',
        ], self::AJAX);
    }

    /** Starts the exam as the student and answers its timed stage. */
    private function start(int $exam, ?User $student = null): int
    {
        $student ??= $this->student;
        $this->ajax(self::ADMIN.'/assignments', $this->closingFor($exam) + ['quiz_id' => $exam, 'target_type' => 'students', 'student_ids' => [$student->id]])->assertCreated();
        $registration = (int) DB::table('core_assessment_quiz_registrations')->max('id');
        $this->actingAs($student)->post(self::SITE.'/assessments/registrations/'.$registration.'/start')->assertRedirect();
        $attempt = (int) DB::table(AssessmentAttemptService::TABLE)->where('quiz_registration_id', $registration)->max('id');
        $child = DB::table(AssessmentAttemptService::TABLE)->where('user_id', $student->id)->whereNotNull('attempt_stage_id')->where('status', 'in_progress')->first();
        $question = (int) DB::table('core_assessment_quiz_version_questions')->where('quiz_version_id', $child->quiz_version_id)->value('id');
        $this->actingAs($student)->post(self::SITE.'/assessments/attempts/'.$child->id.'/answers', ['question' => $question, 'option_keys' => [2]], self::AJAX)->assertOk();

        return $attempt;
    }

    private function book(int $attempt, int $slot, ?User $student = null)
    {
        return $this->actingAs($student ?? $this->student)->from(self::SITE.'/assessments/attempts/'.$attempt)
            ->post(self::SITE.'/assessments/attempts/'.$attempt.'/interview', ['slot_id' => $slot]);
    }

    private function interviewStage(int $attempt): object
    {
        return DB::table(AssessmentCompositeAttemptService::STAGES_TABLE)->where('attempt_id', $attempt)->whereNotNull('interview_due_at')->first();
    }

    /** @return array{0: string, 1: string} */
    private function stateOf(int $attempt): array
    {
        $row = DB::table(AssessmentAttemptService::TABLE)->find($attempt);

        return [$row->status, $row->grading_status];
    }

    private function composite(): int
    {
        $this->ajax(self::ADMIN.'/quizzes', ['title' => 'Bài thi tổ hợp '.uniqid(), 'assessment_type' => 'exam', 'quiz_kind' => 'composite',
            'max_attempts' => '1', 'show_result_mode' => 'after_grading'])->assertCreated();

        return (int) DB::table('core_assessment_quizzes')->max('id');
    }

    private function stage(int $exam, array $data): int
    {
        $this->ajax(self::ADMIN.'/quizzes/'.$exam.'/stages', $data + ['stage_type' => 'fixed'])->assertCreated();

        return (int) DB::table('core_assessment_quiz_stages')->max('id');
    }

    private function ajax(string $uri, array $data = [])
    {
        return $this->actingAs($this->admin)->postJson($uri, $data, self::AJAX);
    }

    private function question(array $payload): int
    {
        $this->ajax(self::ADMIN.'/questions', $payload + ['status' => 'published', 'default_points' => '1', 'scoring_method' => 'all_or_nothing'])->assertCreated();

        return (int) DB::table('core_assessment_questions')->max('id');
    }

    private function choiceQuestion(): int
    {
        return $this->question(['question_type' => 'single_choice', 'prompt' => 'Chọn '.uniqid(),
            'options' => [['text' => 'Sai', 'correct' => 0], ['text' => 'Đúng', 'correct' => 1]]]);
    }

    private function speakingQuestion(): int
    {
        return $this->question(['question_type' => 'speaking', 'prompt' => 'Giới thiệu '.uniqid()]);
    }

    /** @param  list<int>  $questionIds */
    private function quiz(array $questionIds): int
    {
        $this->ajax(self::ADMIN.'/quizzes', ['title' => 'Đề '.uniqid(), 'assessment_type' => 'exam', 'duration_minutes' => '60',
            'max_attempts' => '1', 'show_result_mode' => 'after_grading'])->assertCreated();
        $quiz = (int) DB::table('core_assessment_quizzes')->max('id');
        $section = (int) DB::table('core_assessment_quiz_sections')->where('quiz_id', $quiz)->value('id');
        $this->ajax(self::ADMIN.'/quizzes/'.$quiz.'/questions', ['quiz_section_id' => $section, 'question_ids' => $questionIds])->assertCreated();
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$quiz.'/publish')->assertSessionHasNoErrors();

        return $quiz;
    }

    private function createUser(string $role): User
    {
        return User::forceCreate([
            'customer_id' => $this->customerId, 'name' => ucfirst($role).' '.uniqid(), 'email' => $role.'-'.uniqid().'@example.test',
            'password' => Hash::make('password123'), 'role' => $role, 'status' => 'active', 'email_verified_at' => now(),
        ]);
    }
}
