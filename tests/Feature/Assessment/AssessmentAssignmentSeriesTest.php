<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use App\Services\Assessment\AssessmentAssignmentSeriesService;
use App\Services\TeacherPermissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Giao lặp lại (ADR-0036 Amendment 1.4, D4.7, core_assessment_assignment_series): a weekly schedule that gives a quiz
 * to a class at each opening time with the current version, catches up missed dates while still in time, stops itself
 * when a date cannot be made, and is stopped by its creator or an admin.
 */
class AssessmentAssignmentSeriesTest extends TestCase
{
    use AssignsQuizzes, RefreshDatabase;

    private const ADMIN = 'https://tenant-a.localhost/admin/assessments';

    private const TEACHER = 'https://tenant-a.localhost/teacher/assessments';

    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];

    private const SERIES = 'core_assessment_assignment_series';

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
        $this->teacher = $this->createUser('teacher');
        $this->student = $this->createUser('student', 'Học viên An');
        // A Tuesday.
        Carbon::setTestNow('2026-12-01 08:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_each_date_is_given_at_its_opening_time_with_the_current_version(): void
    {
        $quiz = $this->quiz($this->admin, ['assessment_type' => 'exercise', 'duration_minutes' => '', 'max_attempts' => '2']);
        $cohort = $this->teachingCohort($this->teacher, [$this->student]);

        $this->series($this->admin, $quiz, $cohort, ['note' => 'Bài tuần'])->assertCreated()
            ->assertJson(['message' => __('lf.LF_assessment_series_created', ['time' => '01/12/2026 19:00'])]);
        $series = DB::table(self::SERIES)->first();
        $this->assertSame([0b1010, '19:00:00', 1440, 'active', '2026-12-01 19:00:00'],
            [(int) $series->weekdays, (string) $series->open_time, (int) $series->due_after_minutes, $series->status, (string) $series->next_opens_at]);
        $this->assertSame(0, DB::table(self::ASSIGNMENTS)->count());

        Carbon::setTestNow('2026-12-01 18:59:00');
        $this->assertSame(0, $this->runSeries());

        // Published again before the date: the date takes the new version.
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$quiz.'/publish')->assertSessionHasNoErrors();
        $current = (int) DB::table('core_assessment_quizzes')->where('id', $quiz)->value('current_version_id');
        Carbon::setTestNow('2026-12-01 19:00:00');
        $this->artisan('assessment:run-assignment-series')->assertSuccessful();
        $assignment = DB::table(self::ASSIGNMENTS)->first();
        $this->assertSame([$current, 'cohort', '2026-12-01 19:00:00', '2026-12-02 19:00:00', (int) $series->id, '2026-12-01', 'Bài tuần', $this->admin->id],
            [(int) $assignment->quiz_version_id, $assignment->target_type, (string) $assignment->opens_at, (string) $assignment->due_at,
                (int) $assignment->series_id, (string) $assignment->series_date, $assignment->note, (int) $assignment->assigned_by]);
        $this->assertSame([$this->student->id], DB::table('core_assessment_quiz_registrations')->pluck('student_id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame('2026-12-03 19:00:00', (string) DB::table(self::SERIES)->value('next_opens_at'));

        // Running again makes nothing more.
        $this->assertSame(0, $this->runSeries());
        $this->assertSame(1, DB::table(self::ASSIGNMENTS)->count());

        $this->actingAs($this->admin)->get(self::ADMIN.'/assignments')->assertOk()
            ->assertSeeText(__('lf.LF_assessment_series_section'))->assertSeeText(__('lf.LF_assessment_series_label'))
            ->assertSeeText('Thứ Ba, Thứ Năm · 19:00')->assertSeeText('03/12/2026 19:00')
            ->assertSeeText(__('lf.LF_assessment_series_due_after', ['time' => __('lf.LF_assessment_series_days', ['count' => 1])]));
    }

    public function test_the_schedule_is_checked_when_it_is_made(): void
    {
        $exam = $this->quiz($this->admin);
        $cohort = $this->teachingCohort($this->teacher, [$this->student]);

        $this->series($this->admin, $exam, $cohort, ['target_type' => 'students', 'student_ids' => [$this->student->id]])
            ->assertUnprocessable()->assertJsonValidationErrors('target_type');
        $this->series($this->admin, $exam, $cohort, ['weekdays' => []])->assertUnprocessable()->assertJsonValidationErrors('weekdays');
        $this->series($this->admin, $exam, $cohort, ['weekdays' => [8]])->assertUnprocessable()->assertJsonValidationErrors('weekdays.0');
        $this->series($this->admin, $exam, $cohort, ['due_days' => '0', 'due_hours' => '0'])->assertUnprocessable()->assertJsonValidationErrors('due_days');
        $this->series($this->admin, $exam, $cohort, ['ends_on' => '2026-11-30'])->assertUnprocessable()->assertJsonValidationErrors('ends_on');
        $this->series($this->admin, $exam, $cohort, ['ends_on' => '2027-12-03'])->assertUnprocessable()->assertJsonValidationErrors('ends_on');
        // Đề thi cannot lock (D4.3).
        $this->series($this->admin, $exam, $cohort, ['lock_after_due' => 1])->assertUnprocessable()->assertJsonValidationErrors('lock_after_due');
        // Đề thi needs its closing time (D4.8); the message goes to "Đóng sau giờ mở", the field the form shows.
        $this->series($this->admin, $exam, $cohort, ['due_days' => '', 'due_hours' => ''])->assertUnprocessable()
            ->assertJsonValidationErrors(['due_days' => __('lf.LF_assessment_assignment_error_exam_needs_close')])->assertJsonMissingValidationErrors('due_at');
        // No Tuesday or Thursday from now to Wednesday.
        $this->series($this->admin, $exam, $cohort, ['starts_on' => '2026-12-02', 'ends_on' => '2026-12-02'])
            ->assertUnprocessable()->assertJsonValidationErrors('ends_on');
        $this->assertSame(0, DB::table(self::SERIES)->count());

        // Today's time has gone: the first date is Thursday's.
        Carbon::setTestNow('2026-12-01 19:30:00');
        $this->series($this->admin, $exam, $cohort, ['due_days' => '', 'due_hours' => '2'])->assertCreated();
        $this->assertSame(['2026-12-03 19:00:00', 120], [(string) DB::table(self::SERIES)->value('next_opens_at'), (int) DB::table(self::SERIES)->value('due_after_minutes')]);
    }

    public function test_missed_dates_are_made_while_still_in_time_and_the_series_finishes_after_its_last_date(): void
    {
        $practice = $this->quiz($this->admin, ['assessment_type' => 'practice', 'max_attempts' => '', 'duration_minutes' => '', 'show_result_mode' => 'immediately']);
        $exercise = $this->quiz($this->admin, ['assessment_type' => 'exercise', 'duration_minutes' => '']);
        $cohort = $this->teachingCohort($this->teacher, [$this->student]);
        $this->series($this->admin, $practice, $cohort, ['due_days' => '', 'due_hours' => '', 'ends_on' => '2026-12-08'])->assertCreated();
        $noDue = (int) DB::table(self::SERIES)->max('id');
        $this->series($this->admin, $exercise, $cohort, ['due_days' => '', 'due_hours' => '20', 'lock_after_due' => 1, 'ends_on' => '2026-12-08'])->assertCreated();
        $withDue = (int) DB::table(self::SERIES)->max('id');

        // Nothing ran for two days. Without a due time Tuesday's date is past 24 hours; with one it is past its due time.
        Carbon::setTestNow('2026-12-03 20:00:00');
        $this->assertSame(2, $this->runSeries());
        $dates = fn (int $series) => DB::table(self::ASSIGNMENTS)->where('series_id', $series)->orderBy('series_date')->pluck('series_date')->map(fn ($date) => (string) $date)->all();
        $this->assertSame(['2026-12-03'], $dates($noDue));
        $this->assertSame(['2026-12-03'], $dates($withDue));
        $this->assertSame([null, '2026-12-04 15:00:00'], DB::table(self::ASSIGNMENTS)->orderBy('id')->pluck('due_at')->map(fn ($due) => $due === null ? null : (string) $due)->all());
        $this->assertSame(1, (int) DB::table(self::ASSIGNMENTS)->where('series_id', $withDue)->value('lock_after_due'));

        // Late but in time on the last date, then nothing is left.
        Carbon::setTestNow('2026-12-09 10:00:00');
        $this->assertSame(2, $this->runSeries());
        $this->assertSame(['2026-12-03', '2026-12-08'], $dates($noDue));
        $this->assertSame(['finished', 'finished'], DB::table(self::SERIES)->orderBy('id')->pluck('status')->all());
        $this->assertSame([null, null], DB::table(self::SERIES)->orderBy('id')->pluck('next_opens_at')->all());
    }

    public function test_a_date_that_cannot_be_made_stops_the_series_with_its_reason(): void
    {
        $cohort = $this->teachingCohort($this->teacher, [$this->student]);
        $archived = $this->quiz($this->admin);
        $closedClass = $this->quiz($this->admin);
        $mine = $this->quiz($this->teacher);
        $this->series($this->admin, $archived, $cohort)->assertCreated();
        $this->series($this->admin, $closedClass, $this->teachingCohort($this->teacher, [$this->student]))->assertCreated();
        $this->series($this->teacher, $mine, $cohort, [], self::TEACHER)->assertCreated();

        DB::table('core_assessment_quizzes')->where('id', $archived)->update(['status' => 'archived']);
        DB::table('core_course_cohorts')->where('id', DB::table(self::SERIES)->where('quiz_id', $closedClass)->value('cohort_id'))->update(['status' => 'completed']);
        // The teacher no longer teaches the class.
        DB::table('core_course_cohort_teachers')->where('cohort_id', $cohort)->where('teacher_id', $this->teacher->id)->update(['status' => 'inactive']);

        Carbon::setTestNow('2026-12-01 19:05:00');
        $this->assertSame(0, $this->runSeries());
        $this->assertSame(0, DB::table(self::ASSIGNMENTS)->count());
        $this->assertSame([
            ['stopped', 'quiz_unavailable'], ['stopped', 'cohort_inactive'], ['stopped', 'no_permission'],
        ], DB::table(self::SERIES)->orderBy('id')->get()->map(fn ($row) => [$row->status, $row->stop_reason])->all());
        $this->assertSame([null, null, null], DB::table(self::SERIES)->orderBy('id')->pluck('stopped_by')->all());

        $this->actingAs($this->admin)->get(self::ADMIN.'/assignments')->assertOk()
            ->assertSeeText(__('lf.LF_assessment_series_reason_quiz_unavailable'))->assertSeeText(__('lf.LF_assessment_series_reason_cohort_inactive'));
    }

    public function test_the_creator_or_an_admin_stops_a_series_and_what_was_given_stays(): void
    {
        $mine = $this->quiz($this->teacher);
        $theirs = $this->quiz($this->admin);
        $cohort = $this->teachingCohort($this->teacher, [$this->student]);
        $this->series($this->teacher, $mine, $cohort, [], self::TEACHER)->assertCreated();
        $own = (int) DB::table(self::SERIES)->max('id');
        $this->series($this->admin, $theirs, $cohort)->assertCreated();
        $admins = (int) DB::table(self::SERIES)->max('id');
        Carbon::setTestNow('2026-12-01 19:00:00');
        $this->assertSame(2, $this->runSeries());

        // The teacher stops only their own; the admin's date given to the class they teach is theirs to see (D4.12).
        $this->actingAs($this->teacher)->get(self::TEACHER.'/assignments')->assertOk()
            ->assertSeeText(DB::table('core_assessment_quizzes')->where('id', $mine)->value('title'))
            ->assertSeeText(DB::table('core_assessment_quizzes')->where('id', $theirs)->value('title'));
        $this->actingAs($this->teacher)->postJson(self::TEACHER.'/assignments/series/'.$admins.'/stop', [], self::AJAX)->assertNotFound();
        $this->actingAs($this->teacher)->postJson(self::TEACHER.'/assignments/series/'.$own.'/stop', [], self::AJAX)->assertOk()
            ->assertJson(['message' => __('lf.LF_assessment_series_stopped')]);
        $this->actingAs($this->teacher)->postJson(self::TEACHER.'/assignments/series/'.$own.'/stop', [], self::AJAX)
            ->assertUnprocessable()->assertJsonValidationErrors('series');
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/assignments/series/'.$admins.'/stop', [], self::AJAX)->assertOk();

        $this->assertSame([
            ['stopped', 'manual', $this->teacher->id], ['stopped', 'manual', $this->admin->id],
        ], DB::table(self::SERIES)->orderBy('id')->get()->map(fn ($row) => [$row->status, $row->stop_reason, (int) $row->stopped_by])->all());
        $this->assertSame(['active', 'active'], DB::table(self::ASSIGNMENTS)->pluck('status')->all());

        Carbon::setTestNow('2026-12-03 19:00:00');
        $this->assertSame(0, $this->runSeries());
    }

    public function test_an_exam_given_by_a_running_series_does_not_open_registration(): void
    {
        // ADR-0036 D4.10: given or open to anyone, never both; a running series counts as given, so its next date is
        // not refused as if the quiz were gone.
        $exam = $this->quiz($this->admin);
        $cohort = $this->teachingCohort($this->teacher, [$this->student]);
        $this->series($this->admin, $exam, $cohort)->assertCreated();
        $series = (int) DB::table(self::SERIES)->max('id');

        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$exam.'/registration', ['open' => '1'])
            ->assertSessionHasErrors(['status' => __('lf.LF_assessment_quiz_error_exam_series')]);
        $this->assertSame(0, (int) DB::table('core_assessment_quizzes')->where('id', $exam)->value('registration_open'));
        Carbon::setTestNow('2026-12-01 19:00:00');
        $this->assertSame(1, $this->runSeries());
        $this->assertSame('active', DB::table(self::SERIES)->value('status'));

        // Once stopped, and its last assignment closed, registration opens.
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/assignments/series/'.$series.'/stop', [], self::AJAX)->assertOk();
        Carbon::setTestNow('2026-12-02 19:00:00');
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$exam.'/registration', ['open' => '1'])->assertSessionHasNoErrors();

        // An exercise may be both.
        $exercise = $this->quiz($this->admin, ['assessment_type' => 'exercise', 'duration_minutes' => '']);
        $this->series($this->admin, $exercise, $cohort, ['starts_on' => '2026-12-03', 'ends_on' => '2026-12-14'])->assertCreated();
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$exercise.'/registration', ['open' => '1'])->assertSessionHasNoErrors();

        // Its mode is kept on publishing again while it is open or scheduled; the same mode publishes as ever.
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$exercise.'/publish')->assertSessionHasNoErrors();
        DB::table('core_assessment_quizzes')->where('id', $exercise)->update(['assessment_type' => 'exam', 'duration_minutes' => 60]);
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$exercise.'/publish')
            ->assertSessionHasErrors(['publish' => __('lf.LF_assessment_quiz_publish_error_mode_open')]);
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$exercise.'/registration', ['open' => '0'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$exercise.'/publish')
            ->assertSessionHasErrors(['publish' => __('lf.LF_assessment_quiz_publish_error_mode_series')]);
        $this->assertSame(2, DB::table('core_assessment_quiz_versions')->where('quiz_id', $exercise)->count());
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/assignments/series/'.DB::table(self::SERIES)->where('quiz_id', $exercise)->value('id').'/stop', [], self::AJAX)->assertOk();
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$exercise.'/publish')->assertSessionHasNoErrors();
        $this->assertSame('exam', DB::table('core_assessment_quiz_versions')->where('quiz_id', $exercise)->orderByDesc('id')->value('assessment_type'));
    }

    // ---- fixtures ----

    public function test_a_series_stops_when_its_creator_no_longer_holds_the_authoring_permission(): void
    {
        $cohort = $this->teachingCohort($this->teacher, [$this->student]);
        $this->series($this->teacher, $this->quiz($this->teacher), $cohort, [], self::TEACHER)->assertCreated();

        // Still teaches the class and owns the quiz, but the admin took "soạn và giao đề" away (ADR-0033 D3).
        $groups = app(TeacherPermissions::class);
        $groups->defaultGroup($this->customerId);
        $group = DB::table(TeacherPermissions::GROUPS_TABLE)->insertGetId(['customer_id' => $this->customerId, 'name' => 'Chỉ chấm', 'created_at' => now(), 'updated_at' => now()]);
        DB::table(TeacherPermissions::GRANTS_TABLE)->insert(['customer_id' => $this->customerId, 'permission_group_id' => $group, 'permission_key' => 'assessment.grading', 'created_at' => now()]);
        DB::table('users')->where('id', $this->teacher->id)->update(['teacher_permission_group_id' => $group]);

        Carbon::setTestNow('2026-12-01 19:05:00');
        $this->assertSame(0, $this->runSeries());
        $this->assertSame(0, DB::table(self::ASSIGNMENTS)->count());
        $this->assertSame(['stopped', 'no_permission'], [DB::table(self::SERIES)->value('status'), DB::table(self::SERIES)->value('stop_reason')]);
    }

    private function runSeries(): int
    {
        return app(AssessmentAssignmentSeriesService::class)->run();
    }

    /** Tuesdays and Thursdays at 19:00 for two weeks, due a day after opening, unless told otherwise. */
    private function series(User $user, int $quizId, int $cohortId, array $extra = [], string $base = self::ADMIN)
    {
        return $this->actingAs($user)->postJson($base.'/assignments', $extra + [
            'repeat' => 1, 'quiz_id' => $quizId, 'target_type' => 'cohort', 'cohort_id' => $cohortId,
            'weekdays' => [2, 4], 'open_time' => '19:00', 'due_days' => '1', 'due_hours' => '',
            'starts_on' => '2026-12-01', 'ends_on' => '2026-12-14',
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
