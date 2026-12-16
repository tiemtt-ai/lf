<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use App\Services\Assessment\AssessmentAssignmentNotifier;
use App\Services\Notifications\NotificationService;
use App\Support\Notifications\NotificationTypes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Thông báo trong web và nhắc Lượt giao (ADR-0037): "Bài đã mở", "Sắp hết hạn", "Giáo viên nhắc", the bell of the
 * student site, and pruning.
 */
class AssessmentAssignmentNotificationTest extends TestCase
{
    use AssignsQuizzes, RefreshDatabase;

    private const ADMIN = 'https://tenant-a.localhost/admin/assessments';

    private const TEACHER = 'https://tenant-a.localhost/teacher/assessments';

    private const SITE = 'https://tenant-a.localhost';

    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];

    private const INBOX = 'notification_inbox';

    private const ASSIGNMENTS = 'core_assessment_quiz_assignments';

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
        $this->teacher = $this->createUser('teacher', 'Cô Lan');
        $this->student = $this->createUser('student', 'Học viên An');
        Carbon::setTestNow('2026-12-01 08:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_the_class_hears_when_a_quiz_opens_once_and_the_bell_leads_to_it(): void
    {
        $quiz = $this->quiz($this->admin, ['assessment_type' => 'exercise', 'duration_minutes' => '', 'max_attempts' => '2']);
        $cohort = $this->teachingCohort($this->teacher, [$this->student]);
        $left = $this->createUser('student', 'Đã rời lớp');
        $seat = $this->seatInCohort($cohort, $left);
        DB::table('core_course_cohort_students')->where('id', $seat)->update(['status' => 'withdrawn', 'left_at' => now()]);
        $this->give($quiz, $cohort, ['due_at' => '2026-12-05T17:00'])->assertCreated();
        $assignment = (int) DB::table(self::ASSIGNMENTS)->max('id');
        // Joined after it was given and has not opened a page yet (no registration): still told.
        $late = $this->createUser('student', 'Vào lớp sau');
        $this->seatInCohort($cohort, $late);

        $this->assertSame(2, $this->runNotifier());
        $this->assertEqualsCanonicalizing([$this->student->id, $late->id], DB::table(self::INBOX)->pluck('user_id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame(0, DB::table('core_assessment_quiz_registrations')->where('student_id', $late->id)->count());
        $this->assertNotNull(DB::table(self::ASSIGNMENTS)->value('open_notified_at'));
        $this->assertSame(0, $this->runNotifier());

        // The bell: count in the page, the sentence, opening it marks it read and leads to the card.
        $title = DB::table('core_assessment_quiz_versions')->where('quiz_id', $quiz)->value('title');
        $this->actingAs($this->student)->get(self::SITE.'/my-courses?tab=exams')->assertOk()
            ->assertSee('data-notification-bell', false)->assertSee('id="assignment-'.$assignment.'"', false)
            ->assertSee(__('lf.LF_notification_unread', ['count' => 1]));
        $list = $this->actingAs($this->student)->getJson(self::SITE.'/notifications', self::AJAX)->assertOk()
            ->assertJson(['unread' => 1, 'items' => [['text' => __('lf.LF_notification_assignment_opened_due', ['quiz' => $title, 'time' => '05/12/2026 17:00']), 'icon' => 'open', 'read' => false]]]);
        $id = $list->json('items.0.id');
        $this->actingAs($this->student)->postJson(self::SITE.'/notifications/'.$id.'/open', [], self::AJAX)->assertOk()
            ->assertJson(['url' => route('student.courses.index', ['tab' => 'exams', 'assignment' => $assignment]).'#assignment-'.$assignment, 'unread' => 0]);
        $this->actingAs($this->student)->getJson(self::SITE.'/notifications/count', self::AJAX)->assertExactJson(['unread' => 0]);

        // Nobody opens another person's row.
        $this->actingAs($late)->postJson(self::SITE.'/notifications/'.$id.'/open', [], self::AJAX)->assertNotFound();
        $this->actingAs($late)->postJson(self::SITE.'/notifications/read-all', [], self::AJAX)->assertOk();
        $this->assertSame(0, DB::table(self::INBOX)->whereNull('read_at')->count());
        // The bell is the students'.
        $this->actingAs($this->teacher)->getJson(self::SITE.'/notifications', self::AJAX)->assertForbidden();
    }

    public function test_a_later_opening_is_announced_then_and_again_when_it_moves(): void
    {
        $exam = $this->quiz($this->admin);
        $cohort = $this->teachingCohort($this->teacher, [$this->student]);
        $this->give($exam, $cohort, ['opens_at' => '2026-12-02T09:00', 'due_at' => '2026-12-02T11:00'])->assertCreated();
        $assignment = (int) DB::table(self::ASSIGNMENTS)->max('id');

        $this->assertSame(0, $this->runNotifier());
        Carbon::setTestNow('2026-12-02 09:00:00');
        $this->assertSame(1, $this->runNotifier());

        // Moved to the next day: told again with the new time, once.
        $this->actingAs($this->admin)->putJson(self::ADMIN.'/assignments/'.$assignment, [
            'opens_at' => '2026-12-03T09:00', 'due_at' => '2026-12-03T11:00',
        ], self::AJAX)->assertOk();
        $this->assertNull(DB::table(self::ASSIGNMENTS)->value('open_notified_at'));
        $this->assertSame(0, $this->runNotifier());
        Carbon::setTestNow('2026-12-03 09:01:00');
        $this->assertSame(1, $this->runNotifier());
        $this->assertSame(['asm_open:'.$assignment.':2026-12-02 09:00', 'asm_open:'.$assignment.':2026-12-03 09:00'],
            DB::table(self::INBOX)->orderBy('id')->pluck('dedupe_key')->all());
        $this->assertSame(__('lf.LF_notification_assignment_opened_closes', [
            'quiz' => DB::table('core_assessment_quiz_versions')->where('quiz_id', $exam)->value('title'), 'time' => '03/12/2026 11:00',
        ]), $this->actingAs($this->student)->getJson(self::SITE.'/notifications', self::AJAX)->json('items.0.text'));
        // Due within 24 hours of opening: "Bài đã mở" already said it, no "Sắp hết hạn".
        $this->assertNotNull(DB::table(self::ASSIGNMENTS)->value('due_notified_at'));
        $this->assertSame(0, DB::table(self::INBOX)->where('type', NotificationTypes::ASSIGNMENT_DUE_SOON)->count());
    }

    public function test_due_soon_goes_to_those_who_have_not_submitted_and_missed_ones_are_dropped(): void
    {
        $exercise = $this->quiz($this->admin, ['assessment_type' => 'exercise', 'duration_minutes' => '', 'max_attempts' => '2']);
        $done = $this->createUser('student', 'Đã nộp');
        $cohort = $this->teachingCohort($this->teacher, [$this->student, $done]);
        $this->give($exercise, $cohort, ['due_at' => '2026-12-05T17:00'])->assertCreated();
        $registration = (int) DB::table('core_assessment_quiz_registrations')->where('student_id', $done->id)->value('id');
        $this->actingAs($done)->post(self::SITE.'/assessments/registrations/'.$registration.'/start')->assertSessionHasNoErrors();
        $attempt = (int) DB::table('core_assessment_attempts')->value('id');
        $this->actingAs($done)->post(self::SITE.'/assessments/attempts/'.$attempt.'/submit')->assertSessionHasNoErrors();
        $this->assertNotNull(DB::table('core_assessment_attempts')->value('submitted_at'));

        Carbon::setTestNow('2026-12-04 16:59:00');
        $this->runNotifier();
        $this->assertSame(0, DB::table(self::INBOX)->where('type', NotificationTypes::ASSIGNMENT_DUE_SOON)->count());
        Carbon::setTestNow('2026-12-04 17:00:00');
        $this->assertSame(1, $this->runNotifier());
        $this->assertSame([$this->student->id], DB::table(self::INBOX)->where('type', NotificationTypes::ASSIGNMENT_DUE_SOON)->pluck('user_id')->map(fn ($id) => (int) $id)->all());

        // Not run until after the times: nothing late is sent, both are marked.
        $practice = $this->quiz($this->admin, ['assessment_type' => 'practice', 'max_attempts' => '', 'duration_minutes' => '', 'show_result_mode' => 'immediately']);
        $other = $this->quiz($this->admin, ['assessment_type' => 'exercise', 'duration_minutes' => '']);
        $this->give($practice, $cohort)->assertCreated();
        $this->give($other, $cohort, ['due_at' => '2026-12-06T09:00'])->assertCreated();
        $before = DB::table(self::INBOX)->count();
        Carbon::setTestNow('2026-12-06 10:00:00');
        $this->runNotifier();
        $this->assertSame($before, DB::table(self::INBOX)->count());
        $this->assertSame(0, DB::table(self::ASSIGNMENTS)->where('status', 'active')->whereNull('open_notified_at')->count());
        $this->assertSame(0, DB::table(self::ASSIGNMENTS)->whereNotNull('due_at')->whereNull('due_notified_at')->count());
    }

    public function test_a_teacher_reminds_those_who_have_not_submitted_once_in_twelve_hours(): void
    {
        $mine = $this->quiz($this->teacher, ['assessment_type' => 'exercise', 'duration_minutes' => '']);
        $cohort = $this->teachingCohort($this->teacher, [$this->student]);
        $this->actingAs($this->teacher)->postJson(self::TEACHER.'/assignments', [
            'quiz_id' => $mine, 'target_type' => 'cohort', 'cohort_id' => $cohort, 'due_at' => '2026-12-03T17:00',
        ], self::AJAX)->assertCreated();
        $assignment = (int) DB::table(self::ASSIGNMENTS)->max('id');
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/assignments', [
            'quiz_id' => $mine, 'target_type' => 'cohort', 'cohort_id' => $cohort, 'opens_at' => '2026-12-02T08:00',
        ], self::AJAX)->assertCreated();
        $later = (int) DB::table(self::ASSIGNMENTS)->max('id');

        $this->actingAs($this->teacher)->get(self::TEACHER.'/assignments/'.$assignment)->assertOk()
            ->assertSeeText(__('lf.LF_assessment_assignment_remind'))->assertSeeText(__('lf.LF_assessment_assignment_remind_never'))
            ->assertSeeText(trans_choice('lf.LF_assessment_assignment_remind_pending', 1, ['count' => 1]));
        $this->actingAs($this->teacher)->postJson(self::TEACHER.'/assignments/'.$assignment.'/remind', [], self::AJAX)->assertOk()
            ->assertJson(['message' => trans_choice('lf.LF_assessment_assignment_reminded', 1, ['count' => 1])]);
        $row = DB::table(self::INBOX)->where('type', NotificationTypes::ASSIGNMENT_REMINDER)->first();
        $this->assertSame([$this->student->id, $this->teacher->id, null], [(int) $row->user_id, (int) $row->actor_id, $row->dedupe_key]);
        $title = DB::table('core_assessment_quiz_versions')->where('quiz_id', $mine)->value('title');
        $this->assertSame(__('lf.LF_notification_assignment_reminder', ['actor' => 'Cô Lan', 'quiz' => $title]).' '.__('lf.LF_notification_due_at', ['time' => '03/12/2026 17:00']),
            $this->actingAs($this->student)->getJson(self::SITE.'/notifications', self::AJAX)->json('items.0.text'));

        $this->actingAs($this->teacher)->postJson(self::TEACHER.'/assignments/'.$assignment.'/remind', [], self::AJAX)
            ->assertUnprocessable()->assertJsonValidationErrors(['remind' => __('lf.LF_assessment_assignment_remind_issue_too_soon', ['time' => '01/12/2026 20:00'])]);
        $this->actingAs($this->teacher)->get(self::TEACHER.'/assignments/'.$assignment)->assertOk()
            ->assertSeeText(__('lf.LF_assessment_assignment_remind_last', ['time' => '01/12/2026 08:00', 'name' => 'Cô Lan']));
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/assignments/'.$later.'/remind', [], self::AJAX)
            ->assertUnprocessable()->assertJsonValidationErrors(['remind' => __('lf.LF_assessment_assignment_remind_issue_not_open')]);

        Carbon::setTestNow('2026-12-01 20:00:00');
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/assignments/'.$assignment.'/remind', [], self::AJAX)->assertOk();
        $this->assertSame(2, DB::table(self::INBOX)->where('type', NotificationTypes::ASSIGNMENT_REMINDER)->count());

        // Another teacher's quiz is not theirs to remind about.
        $other = $this->createUser('teacher');
        $this->actingAs($other)->postJson(self::TEACHER.'/assignments/'.$assignment.'/remind', [], self::AJAX)->assertNotFound();
    }

    public function test_a_class_member_taken_off_the_assignment_is_not_told_about_it(): void
    {
        // Cancelled one by one on the Ghi danh page: still in the class, but cannot start it, so no notice and not
        // counted by Nhắc.
        $exercise = $this->quiz($this->admin, ['assessment_type' => 'exercise', 'duration_minutes' => '', 'max_attempts' => '2']);
        $removed = $this->createUser('student', 'Đã gỡ');
        $cohort = $this->teachingCohort($this->teacher, [$this->student, $removed]);
        $this->give($exercise, $cohort, ['opens_at' => '2026-12-01T09:00', 'due_at' => '2026-12-05T17:00'])->assertCreated();
        $assignment = (int) DB::table(self::ASSIGNMENTS)->max('id');
        $registration = (int) DB::table('core_assessment_quiz_registrations')->where('student_id', $removed->id)->value('id');
        $this->actingAs($this->admin)->deleteJson(self::ADMIN.'/registrations', ['ids' => [$registration]], self::AJAX)->assertOk();

        Carbon::setTestNow('2026-12-01 09:00:00');
        $this->assertSame(1, $this->runNotifier());
        Carbon::setTestNow('2026-12-04 17:00:00');
        $this->assertSame(1, $this->runNotifier());
        $this->actingAs($this->admin)->get(self::ADMIN.'/assignments/'.$assignment)->assertOk()
            ->assertSeeText(trans_choice('lf.LF_assessment_assignment_remind_pending', 1, ['count' => 1]));
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/assignments/'.$assignment.'/remind', [], self::AJAX)->assertOk()
            ->assertJson(['message' => trans_choice('lf.LF_assessment_assignment_reminded', 1, ['count' => 1])]);
        $this->assertSame([$this->student->id], DB::table(self::INBOX)->distinct()->pluck('user_id')->map(fn ($id) => (int) $id)->all());
    }

    public function test_a_retake_keeps_its_student_reminded_until_their_own_time(): void
    {
        // ADR-0036 Amendment 1.15, D4.16.5: after the shared closing time, Nhắc stays on for a student given a retake
        // they have not used, both read their own time, and "Sắp hết hạn" comes 24 hours before it.
        $exam = $this->quiz($this->admin);
        $other = $this->createUser('student', 'Học viên Bình');
        $cohort = $this->teachingCohort($this->teacher, [$this->student, $other]);
        $this->give($exam, $cohort, ['opens_at' => '2026-12-01T08:00', 'due_at' => '2026-12-01T12:00'])->assertCreated();
        $assignment = (int) DB::table(self::ASSIGNMENTS)->max('id');
        $this->assertSame(2, $this->runNotifier());
        $this->actingAs($this->student)->get(self::SITE.'/my-courses?tab=exams')->assertOk();
        $registration = (int) DB::table('core_assessment_quiz_registrations')->where('student_id', $this->student->id)->value('id');
        $start = fn () => $this->actingAs($this->student)->post(self::SITE.'/assessments/registrations/'.$registration.'/start')->assertSessionHasNoErrors();
        $submit = function () use ($registration): void {
            $attempt = (int) DB::table('core_assessment_attempts')->where('quiz_registration_id', $registration)->max('id');
            $this->actingAs($this->student)->post(self::SITE.'/assessments/attempts/'.$attempt.'/submit', ['answers' => []])->assertRedirect();
        };
        Carbon::setTestNow('2026-12-01 09:00:00');
        $start();
        $submit();

        // Closed for everyone: Nhắc is off.
        Carbon::setTestNow('2026-12-01 13:00:00');
        $remind = fn () => $this->actingAs($this->admin)->postJson(self::ADMIN.'/assignments/'.$assignment.'/remind', [], self::AJAX);
        $remind()->assertUnprocessable()->assertJsonValidationErrors(['remind' => __('lf.LF_assessment_assignment_remind_issue_closed')]);

        // A retake until 12:00 on the 3rd: An only, with her own time.
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/assignments/'.$assignment.'/students/'.$this->student->id.'/retake',
            ['until' => '2026-12-03T12:00'], self::AJAX)->assertOk();
        $this->actingAs($this->admin)->get(self::ADMIN.'/assignments/'.$assignment)->assertOk()
            ->assertSeeText(trans_choice('lf.LF_assessment_assignment_remind_pending', 1, ['count' => 1]));
        $remind()->assertOk()->assertJson(['message' => trans_choice('lf.LF_assessment_assignment_reminded', 1, ['count' => 1])]);
        $title = DB::table('core_assessment_quiz_versions')->where('quiz_id', $exam)->value('title');
        $this->assertSame(__('lf.LF_notification_assignment_reminder', ['actor' => $this->admin->name, 'quiz' => $title]).' '
            .__('lf.LF_notification_closes_at', ['time' => '03/12/2026 12:00']),
            $this->actingAs($this->student)->getJson(self::SITE.'/notifications', self::AJAX)->json('items.0.text'));
        $this->assertSame(0, DB::table(self::INBOX)->where('user_id', $other->id)->where('type', NotificationTypes::ASSIGNMENT_REMINDER)->count());

        // Her own "Sắp hết hạn": not yet a day before, then once.
        Carbon::setTestNow('2026-12-02 11:00:00');
        $this->assertSame(0, $this->runNotifier());
        Carbon::setTestNow('2026-12-02 12:30:00');
        $this->assertSame(1, $this->runNotifier());
        $this->assertSame(0, $this->runNotifier());
        $this->assertSame(__('lf.LF_notification_assignment_due_soon_closes', ['quiz' => $title, 'time' => '03/12/2026 12:00']),
            $this->actingAs($this->student)->getJson(self::SITE.'/notifications', self::AJAX)->json('items.0.text'));

        // Used: closed again for everyone.
        $start();
        $submit();
        Carbon::setTestNow('2026-12-02 22:00:00');
        $remind()->assertUnprocessable()->assertJsonValidationErrors(['remind' => __('lf.LF_assessment_assignment_remind_issue_closed')]);
    }

    public function test_old_notifications_are_pruned_after_ninety_days(): void
    {
        $send = fn (string $at) => DB::table(self::INBOX)->insert([
            'customer_id' => $this->customerId, 'user_id' => $this->student->id, 'type' => 'assessment.assignment_opened',
            'data' => json_encode(['quiz' => 'Đề']), 'created_at' => $at,
        ]);
        $send('2026-09-01 07:59:00');
        $send('2026-09-02 08:00:00');
        $this->artisan('notifications:prune')->assertSuccessful();
        $this->assertSame(['2026-09-02 08:00:00'], DB::table(self::INBOX)->pluck('created_at')->map(fn ($at) => (string) $at)->all());

        // A type no longer known reads as a plain notification without a link.
        DB::table(self::INBOX)->update(['type' => 'gone.type']);
        $this->actingAs($this->student)->getJson(self::SITE.'/notifications', self::AJAX)
            ->assertJson(['items' => [['text' => __('lf.LF_notification_generic')]]]);
        $this->actingAs($this->student)->postJson(self::SITE.'/notifications/'.DB::table(self::INBOX)->value('id').'/open', [], self::AJAX)
            ->assertJson(['url' => null]);
        $this->assertSame(NotificationService::KEEP_DAYS, 90);
    }

    // ---- fixtures ----

    private function runNotifier(): int
    {
        return app(AssessmentAssignmentNotifier::class)->run();
    }

    private function give(int $quizId, int $cohortId, array $extra = [])
    {
        return $this->actingAs($this->admin)->postJson(self::ADMIN.'/assignments', $extra + [
            'quiz_id' => $quizId, 'target_type' => 'cohort', 'cohort_id' => $cohortId,
        ], self::AJAX);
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
