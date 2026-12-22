<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use App\Services\Assessment\AssessmentAttemptService;
use App\Services\Assessment\AssessmentCompositeAttemptService;
use App\Services\Assessment\AssessmentStatisticsService;
use App\Services\TeacherPermissions;
use App\Support\Notifications\NotificationTypes;
use App\Support\SimpleXlsx;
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
        $this->assertStringContainsString('02/12/2026 09:15', NotificationTypes::present($row)['text']);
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
        // In a group without any Kiểm tra permission they still read it, from Lịch hỏi thi, but nothing else and no grading.
        app(TeacherPermissions::class)->defaultGroup($this->customerId);
        $group = DB::table(TeacherPermissions::GROUPS_TABLE)->insertGetId(['customer_id' => $this->customerId, 'name' => 'Không Kiểm tra', 'created_at' => now(), 'updated_at' => now()]);
        $stranger = $this->createUser('teacher');
        DB::table('users')->whereIn('id', [$this->teacher->id, $stranger->id])->update(['teacher_permission_group_id' => $group]);
        $examiner = $this->teacher->fresh();
        $this->actingAs($examiner)->get(self::TEACHER.'/results/'.$child->id)->assertOk()->assertSeeText('Phát âm tốt')
            ->assertSee(self::TEACHER.'/interviews"', false)->assertDontSee(self::TEACHER.'/results/'.$attempt.'"', false)
            ->assertDontSee('/grade"', false);
        $this->actingAs($examiner)->get(self::TEACHER.'/results/'.$attempt)->assertForbidden();
        $this->actingAs($examiner)->get(self::TEACHER.'/results')->assertForbidden();
        $this->actingAs($stranger->fresh())->get(self::TEACHER.'/results/'.$child->id)->assertForbidden();
        // Thống kê: the interview counts as a stage taken, with its score (D7).
        $stats = app(AssessmentStatisticsService::class)->forComposite($this->customerId, $this->admin, $exam)['stages'][1];
        $this->assertSame([0, 1.5], [$stats['skipped'], $stats['highest']]);
    }

    public function test_the_results_list_shows_an_exam_waiting_for_its_interview_as_such(): void
    {
        // Rà Kết quả 2026-12-09: the row says Chờ thi Nói as the student's page does, no "0 / 100" before the stages are
        // scored, and each stage's quiz has its own grader; the status filter uses the column's words.
        [$exam] = $this->examWithInterview();
        $attempt = $this->start($exam);
        $timed = DB::table('core_assessment_attempt_stages')->where('attempt_id', $attempt)->whereNull('interview_due_at')->first();
        $this->actingAs($this->student)->post(self::SITE.'/assessments/attempts/'.$attempt.'/stages/'.$timed->id.'/submit')->assertRedirect();
        $badge = '">'.__('lf.LF_assessment_result_state_interview').'</span>';

        $this->actingAs($this->admin)->get(self::ADMIN.'/results')->assertOk()
            ->assertSee($badge, false)->assertSeeText(__('lf.LF_assessment_grader_by_stage'))
            ->assertDontSee('<strong class="ui-result-score">0 / ', false)
            ->assertSee('<option value="interview"', false);
        $this->actingAs($this->admin)->get(self::ADMIN.'/results?status=interview')->assertOk()->assertSee($badge, false);
        // Its stage quiz with a question to grade waits in Chờ chấm, one row; the composite row says so and links there.
        $this->actingAs($this->admin)->get(self::ADMIN.'/results')->assertOk()->assertDontSee('data-result-stage-pending', false);
        DB::table('core_assessment_attempts')->where('attempt_stage_id', $timed->id)->update(['grading_status' => 'pending']);
        $child = DB::table('core_assessment_attempts')->where('attempt_stage_id', $timed->id)->value('id');
        $this->actingAs($this->admin)->get(self::ADMIN.'/results')->assertOk()
            ->assertSeeText(__('lf.LF_assessment_result_stage_pending', ['count' => 1]))
            ->assertSee('href="'.self::ADMIN.'/results/'.$attempt.'#assessment-composite-result-stages"', false);
        $this->actingAs($this->admin)->get(self::ADMIN.'/results?tab=pending')->assertOk()->assertDontSee('data-result-stage-pending', false);
        // Lịch hỏi thi, a tab of the same page, counts Chờ chấm alike.
        $this->actingAs($this->admin)->get(self::ADMIN.'/interviews')->assertOk()->assertSee('<span class="ui-tab-count">1</span>', false);
        // The exam's page offers Chấm on that quiz.
        $this->actingAs($this->admin)->get(self::ADMIN.'/results/'.$attempt)->assertOk()->assertSee('id="assessment-composite-result-stages"', false)
            ->assertSee('href="'.self::ADMIN.'/results/'.$child.'"', false)->assertSee('aria-label="'.e(__('lf.LF_assessment_result_grade')).'"', false);
        $this->actingAs($this->admin)->get(self::ADMIN.'/results?status=pending')->assertOk()->assertDontSee($badge, false);

        // The Excel file says the same: no score, no percentage, the total out of which, Chờ thi Nói.
        $path = tempnam(sys_get_temp_dir(), 'exp');
        file_put_contents($path, $this->actingAs($this->admin)->get(self::ADMIN.'/results/export')->assertOk()->getContent());
        $row = SimpleXlsx::read($path)[1];
        unlink($path);
        $this->assertSame(['', '', __('lf.LF_assessment_result_state_interview')], [$row[8], $row[10], $row[13]]);
        $this->assertNotSame('', $row[9]);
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
        // A first ca is "đã đặt"; "đã thay đổi" is for one the student had.
        $told = DB::table('notification_inbox')->where('type', NotificationTypes::INTERVIEW_BOOKED)->where('user_id', $this->student->id)->sole();
        $this->assertStringStartsWith(__('lf.LF_notification_interview_booked', ['quiz' => json_decode($told->data, true)['quiz'], 'time' => '01/12/2026 09:00']), NotificationTypes::present($told)['text']);
        $this->assertStringEndsWith('/assessments/attempts/'.$attempt, NotificationTypes::url($told));
        $this->assertSame(1, DB::table('notification_inbox')->where('type', NotificationTypes::INTERVIEW_CHANGED)->where('user_id', $this->student->id)->count());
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

    public function test_a_cancelled_registration_or_assignment_ends_the_exam_and_frees_its_ca(): void
    {
        [$exam] = $this->examWithInterview();
        $this->openSlots($exam, ['date' => '2026-12-02', 'from' => '09:00', 'to' => '09:30'])->assertCreated();
        $slots = DB::table('core_assessment_interview_slots')->where('quiz_id', $exam)->orderBy('starts_at')->pluck('id')->map(fn ($id) => (int) $id)->all();
        $attempt = $this->start($exam);
        $this->book($attempt, $slots[0])->assertSessionHasNoErrors();
        $registration = (int) DB::table(AssessmentAttemptService::TABLE)->where('id', $attempt)->value('quiz_registration_id');
        $timed = DB::table('core_assessment_attempt_stages')->where('attempt_id', $attempt)->whereNull('interview_due_at')->first();

        // Huỷ ghi danh while the timed stage runs (ADR-0036 Amendment 1.13 D4.15, ADR-0038 D5.4): the exam ends at once,
        // the running stage with what was saved, and the interview frees its ca.
        $this->actingAs($this->admin)->deleteJson(self::ADMIN.'/registrations', ['ids' => [$registration]], self::AJAX)->assertOk();
        $stage = $this->interviewStage($attempt);
        $this->assertSame(['submitted', 'registration_cancelled'], [$stage->status, $stage->submit_reason]);
        $this->assertSame(['cancelled', 'enrollment_cancelled'], array_values((array) DB::table('core_assessment_interview_bookings')
            ->where('attempt_stage_id', $stage->id)->first(['status', 'cancel_reason'])));
        $this->assertSame(['submitted', 'registration_cancelled'], array_values((array) DB::table('core_assessment_attempt_stages')
            ->where('id', $timed->id)->first(['status', 'submit_reason'])));
        $this->assertNotSame('in_progress', $this->stateOf($attempt)[0]);
        $this->assertSame('registration_cancelled', DB::table(AssessmentAttemptService::TABLE)->where('id', $attempt)->value('submit_reason'));
        $this->assertSame(0, DB::table(AssessmentAttemptService::TABLE)->where('attempt_stage_id', $timed->id)->where('status', 'in_progress')->count());
        $this->actingAs($this->admin)->post(self::ADMIN.'/results/'.$attempt.'/interview', ['slot_id' => $slots[1]])->assertSessionHasErrors('slot_id');

        // Huỷ Lượt giao does the same for each of its registrations.
        $other = $this->createUser('student');
        $otherAttempt = $this->start($exam, $other);
        $assignment = (int) DB::table('core_assessment_quiz_registrations')->where('student_id', $other->id)->value('assignment_id');
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/assignments/'.$assignment.'/cancel', [], self::AJAX)->assertOk();
        $this->assertSame(['submitted', 'registration_cancelled'], [$this->interviewStage($otherAttempt)->status, $this->interviewStage($otherAttempt)->submit_reason]);
        $this->assertSame('registration_cancelled', DB::table(AssessmentAttemptService::TABLE)->where('id', $otherAttempt)->value('submit_reason'));

        // Should that close have failed, the cancelled registration takes no ca, and the exam ends when it is next opened.
        $third = $this->createUser('student');
        $thirdAttempt = $this->start($exam, $third);
        $thirdRegistration = (int) DB::table(AssessmentAttemptService::TABLE)->where('id', $thirdAttempt)->value('quiz_registration_id');
        DB::table('core_assessment_quiz_registrations')->where('id', $thirdRegistration)->update(['status' => 'cancelled', 'cancelled_at' => now()]);
        $this->book($thirdAttempt, $slots[1], $third)->assertSessionHasErrors('slot_id');
        $this->assertSame(0, DB::table('core_assessment_interview_bookings')->where('attempt_stage_id', $this->interviewStage($thirdAttempt)->id)->count());
        $this->actingAs($third)->get(self::SITE.'/assessments/attempts/'.$thirdAttempt)->assertRedirect();
        $this->assertSame('registration_cancelled', DB::table(AssessmentAttemptService::TABLE)->where('id', $thirdAttempt)->value('submit_reason'));
        $this->assertSame('registration_cancelled', $this->interviewStage($thirdAttempt)->submit_reason);
        $this->actingAs($this->admin)->post(self::ADMIN.'/results/'.$thirdAttempt.'/interview/reopen')->assertSessionHasErrors('stage');
    }

    public function test_cancelling_after_the_timed_part_closes_the_interview_and_a_ca_under_way_is_not_cancelled(): void
    {
        [$exam] = $this->examWithInterview();
        $this->openSlots($exam, ['date' => '2026-12-02', 'from' => '09:00', 'to' => '09:30'])->assertCreated();
        $slots = DB::table('core_assessment_interview_slots')->where('quiz_id', $exam)->orderBy('starts_at')->pluck('id')->map(fn ($id) => (int) $id)->all();
        $finishTimed = function (int $attempt, User $student): void {
            $timed = DB::table('core_assessment_attempt_stages')->where('attempt_id', $attempt)->whereNull('interview_due_at')->value('id');
            $this->actingAs($student)->post(self::SITE.'/assessments/attempts/'.$attempt.'/stages/'.$timed.'/submit')->assertRedirect();
        };
        $attempt = $this->start($exam);
        $this->book($attempt, $slots[0])->assertSessionHasNoErrors();
        $finishTimed($attempt, $this->student);
        $other = $this->createUser('student');
        $otherAttempt = $this->start($exam, $other);
        $this->book($otherAttempt, $slots[1], $other)->assertSessionHasNoErrors();
        $finishTimed($otherAttempt, $other);
        $registration = DB::table('core_assessment_quiz_registrations')->where('student_id', $other->id)->first();
        $this->assertSame('exhausted', $registration->status);

        // The timed part done, the registration is used up; cancelling the assignment still closes the chặng Nói and
        // frees the ca (ADR-0038 D5.4). The registration and the work handed in stay. The confirmation counts those exams.
        $waiting = DB::table('core_assessment_quiz_registrations')->where('assignment_id', $registration->assignment_id)->count();
        $message = e(trans_choice('lf.LF_assessment_assignment_cancel_interviews', $waiting, ['count' => $waiting]));
        $this->actingAs($this->admin)->get(self::ADMIN.'/assignments/'.$registration->assignment_id)->assertOk()->assertSee($message, false)
            ->assertSee(e(trans_choice('lf.LF_assessment_assignment_cancel_open', 0)), false);
        $this->actingAs($this->admin)->get(self::ADMIN.'/assignments')->assertOk()->assertSee($message, false);
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/assignments/'.$registration->assignment_id.'/cancel', [], self::AJAX)->assertOk();
        $stage = $this->interviewStage($otherAttempt);
        $this->assertSame(['submitted', 'registration_cancelled'], [$stage->status, $stage->submit_reason]);
        $this->assertSame('cancelled', DB::table('core_assessment_interview_bookings')->where('attempt_stage_id', $stage->id)->value('status'));
        $this->assertSame('exhausted', DB::table('core_assessment_quiz_registrations')->where('id', $registration->id)->value('status'));
        $this->assertSame('pending', $this->interviewStage($attempt)->status);

        // A ca with an interview under way is not cancelled: its examiner could no longer record it (D4.2).
        $this->travelTo(Carbon::parse('2026-12-02 09:01:00', config('app.timezone')));
        $booking = (int) DB::table('core_assessment_interview_bookings')->where('attempt_stage_id', $this->interviewStage($attempt)->id)->value('id');
        $this->actingAs($this->teacher)->post(self::TEACHER.'/interviews/'.$booking.'/start')->assertRedirect(self::TEACHER.'/interviews/'.$booking);
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/quizzes/'.$exam.'/interview-slots/'.$slots[0].'/cancel', [], self::AJAX)
            ->assertStatus(409)->assertJson(['message' => __('lf.LF_assessment_interview_error_cancel_running')]);
        $this->assertSame(['open', 'booked'], [DB::table('core_assessment_interview_slots')->where('id', $slots[0])->value('status'),
            DB::table('core_assessment_interview_bookings')->where('id', $booking)->value('status')]);
    }

    public function test_a_heard_ca_keeps_its_time_and_examiner_and_a_cancelled_assignment_is_not_reopened(): void
    {
        [$exam] = $this->examWithInterview();
        $this->openSlots($exam, ['date' => '2026-12-02', 'from' => '09:00', 'to' => '09:30'])->assertCreated();
        $slots = DB::table('core_assessment_interview_slots')->where('quiz_id', $exam)->orderBy('starts_at')->pluck('id')->map(fn ($id) => (int) $id)->all();
        $finishTimed = function (int $attempt, User $student): void {
            $timed = DB::table('core_assessment_attempt_stages')->where('attempt_id', $attempt)->whereNull('interview_due_at')->value('id');
            $this->actingAs($student)->post(self::SITE.'/assessments/attempts/'.$attempt.'/stages/'.$timed.'/submit')->assertRedirect();
        };
        $attempt = $this->start($exam);
        $this->book($attempt, $slots[0])->assertSessionHasNoErrors();
        $finishTimed($attempt, $this->student);
        $other = $this->createUser('student');
        $otherAttempt = $this->start($exam, $other);
        $this->book($otherAttempt, $slots[1], $other)->assertSessionHasNoErrors();
        $finishTimed($otherAttempt, $other);
        $edit = fn (int $slot, array $data) => $this->actingAs($this->admin)->putJson(self::ADMIN.'/quizzes/'.$exam.'/interview-slots/'.$slot, $data + [
            'date' => '2026-12-02', 'length' => '15', 'examiner_id' => $this->teacher->id, 'capacity' => '1', 'place_type' => 'center', 'place' => 'Phòng 203',
        ], self::AJAX);

        // An interview under way keeps its examiner: they are the one who records it (D4.2).
        $this->travelTo(Carbon::parse('2026-12-02 09:01:00', config('app.timezone')));
        $booking = (int) DB::table('core_assessment_interview_bookings')->where('slot_id', $slots[0])->value('id');
        $this->actingAs($this->teacher)->post(self::TEACHER.'/interviews/'.$booking.'/start')->assertRedirect(self::TEACHER.'/interviews/'.$booking);
        $edit($slots[0], ['from' => '09:00', 'examiner_id' => $this->admin->id])->assertUnprocessable()
            ->assertJsonValidationErrors(['examiner_id' => __('lf.LF_assessment_interview_error_examiner_running')]);
        $edit($slots[0], ['from' => '09:00', 'place' => 'Phòng 204'])->assertOk();

        // A ca already heard (Vắng here) keeps its time, its booking no longer standing.
        $this->travelTo(Carbon::parse('2026-12-02 09:16:00', config('app.timezone')));
        $absent = (int) DB::table('core_assessment_interview_bookings')->where('slot_id', $slots[1])->value('id');
        $this->actingAs($this->teacher)->postJson(self::TEACHER.'/interviews/'.$absent.'/absent', [], self::AJAX)->assertOk();
        $edit($slots[1], ['date' => '2026-12-03', 'from' => '10:00'])->assertUnprocessable()
            ->assertJsonValidationErrors(['from' => __('lf.LF_assessment_interview_error_time_booked')]);

        // Its Lượt giao cancelled, the used-up registration stays as it was; Hẹn lại is refused all the same (D5.3).
        $registration = DB::table('core_assessment_quiz_registrations')->where('student_id', $other->id)->first();
        $this->assertSame('exhausted', $registration->status);
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/assignments/'.$registration->assignment_id.'/cancel', [], self::AJAX)->assertOk();
        $this->assertSame('exhausted', DB::table('core_assessment_quiz_registrations')->where('id', $registration->id)->value('status'));
        $this->actingAs($this->admin)->post(self::ADMIN.'/results/'.$otherAttempt.'/interview/reopen')->assertSessionHasErrors('stage');
        $this->assertSame(['submitted', 'absent'], [$this->interviewStage($otherAttempt)->status, $this->interviewStage($otherAttempt)->submit_reason]);
    }

    public function test_published_again_without_the_interview_its_waiting_students_still_get_ca(): void
    {
        [$exam] = $this->examWithInterview();
        $attempt = $this->start($exam);
        $draftInterview = (int) DB::table('core_assessment_quiz_stages')->where('quiz_id', $exam)->where('stage_mode', 'interview')->value('id');
        $this->actingAs($this->admin)->deleteJson(self::ADMIN.'/quizzes/'.$exam.'/stages/'.$draftInterview, [], self::AJAX)->assertOk();
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$exam.'/publish')->assertSessionHasNoErrors();
        $this->assertSame(2, (int) DB::table('core_assessment_quiz_versions')->where('quiz_id', $exam)->count());

        // The new version has no chặng Nói; the student of the old one still waits for theirs: the tab and the ca stay.
        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/'.$exam.'?tab=interviews')->assertOk()->assertSee('assessment-quiz-tab-interviews', false);
        $this->openSlots($exam, ['date' => '2026-12-02', 'from' => '09:00'])->assertCreated();
        $this->book($attempt, (int) DB::table('core_assessment_interview_slots')->where('quiz_id', $exam)->value('id'))->assertSessionHasNoErrors();

        // Once nobody waits, there is nothing to open a ca for.
        DB::table(AssessmentCompositeAttemptService::STAGES_TABLE)->where('id', $this->interviewStage($attempt)->id)
            ->update(['status' => 'submitted', 'started_at' => now(), 'deadline_at' => now(), 'submitted_at' => now(), 'submit_reason' => 'absent']);
        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/'.$exam.'?tab=interviews')->assertOk()->assertDontSee('assessment-quiz-tab-interviews', false);
        $this->openSlots($exam, ['date' => '2026-12-03', 'from' => '09:00'])->assertNotFound();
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
