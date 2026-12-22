<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use App\Services\Assessment\AssessmentAttemptService;
use App\Services\Assessment\AssessmentStatisticsService;
use App\Services\CourseEnrollmentLifecycleService;
use App\Services\LiveClassAttendanceContent;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Bài thi tổ hợp (ADR-0036 D5): chặng cố định và tự chọn, xuất bản chốt phiên bản đề thành phần, đồng hồ liên tục
 * theo chặng (hết giờ thì tự chuyển chặng), điểm quy đổi, chấm tay bài của chặng và phạm vi Kết quả / Thống kê.
 */
class AssessmentCompositeExamTest extends TestCase
{
    use AssignsQuizzes;
    use RefreshDatabase;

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
    }

    public function test_authoring_keeps_the_stage_rules_and_publishing_freezes_the_component_versions(): void
    {
        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/create?kind=composite', self::AJAX)->assertOk()
            ->assertSee('name="quiz_kind" value="composite"', false)->assertDontSee('name="duration_minutes"', false);
        $exam = $this->composite();
        $row = DB::table('core_assessment_quizzes')->find($exam);
        $this->assertSame(['composite', 'exam', null, null], [$row->quiz_kind, $row->assessment_type, $row->duration_minutes, $row->listen_limit]);
        $this->assertSame(0, DB::table('core_assessment_quiz_sections')->where('quiz_id', $exam)->count());

        $first = $this->quiz([$this->choiceQuestion(), $this->choiceQuestion()], ['title' => 'Đề Toán']);
        $second = $this->quiz([$this->choiceQuestion()], ['title' => 'Đề Lý']);
        $third = $this->quiz([$this->choiceQuestion()], ['title' => 'Đề Hóa']);
        $practice = $this->quiz([$this->choiceQuestion()], ['title' => 'Đề luyện', 'assessment_type' => 'practice', 'max_attempts' => '']);

        // An elective stage needs converted points (Quy đổi tỉ lệ, or a table since Amendment 1.20); a fixed stage takes one quiz.
        $this->ajax(self::ADMIN.'/quizzes/'.$exam.'/stages', ['title' => 'Tự chọn', 'duration_minutes' => '20', 'stage_type' => 'elective', 'choose_count' => '1'])
            ->assertUnprocessable()->assertJsonValidationErrors('converted_points')
            // Rà UI 2026-12-03: said with the form's words.
            ->assertJsonPath('errors.converted_points.0', __('lf.LF_assessment_composite_stage_error_needs', [
                'field' => __('lf.LF_assessment_composite_stage_points'), 'type' => __('lf.LF_assessment_composite_score_method_proportional'),
            ]));
        // … and cannot be scored by raw points.
        $this->ajax(self::ADMIN.'/quizzes/'.$exam.'/stages', ['title' => 'Tự chọn', 'duration_minutes' => '20', 'stage_type' => 'elective', 'choose_count' => '1', 'score_method' => 'raw'])
            ->assertUnprocessable()->assertJsonPath('errors.score_method.0', __('lf.LF_assessment_composite_error_elective_points'));
        $this->ajax(self::ADMIN.'/quizzes/'.$exam.'/stages', ['title' => '', 'duration_minutes' => '0', 'stage_type' => 'fixed'])->assertUnprocessable()
            ->assertJsonPath('errors.title.0', __('validation.required', ['attribute' => __('lf.LF_assessment_composite_stage_title')]))
            ->assertJsonPath('errors.duration_minutes.0', __('validation.min.numeric', ['attribute' => __('lf.LF_assessment_composite_stage_duration'), 'min' => 1]));
        $fixed = $this->stage($exam, ['title' => 'Toán', 'duration_minutes' => '10']);
        $elective = $this->stage($exam, ['title' => 'Khoa học', 'duration_minutes' => '20', 'stage_type' => 'elective', 'choose_count' => '1', 'converted_points' => '10']);

        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/'.$exam.'/stages/'.$fixed.'/quizzes/pick', self::AJAX)->assertOk()
            ->assertSeeText('Đề Toán')->assertDontSeeText('Đề luyện');
        $add = fn (int $stage, array $ids) => $this->ajax(self::ADMIN.'/quizzes/'.$exam.'/stages/'.$stage.'/quizzes', ['quiz_ids' => $ids]);
        $add($fixed, [$practice])->assertUnprocessable();
        $add($fixed, [$exam])->assertUnprocessable();
        $add($fixed, [$first, $second])->assertUnprocessable();
        $add($fixed, [$first])->assertCreated();
        $add($elective, [$first])->assertUnprocessable();
        // Rà UI 2026-12-07: the stage that publishing would refuse says so on its row; each fact explains itself.
        $page = $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/'.$exam.'?tab=stages')->assertOk()
            ->assertSeeText(__('lf.LF_assessment_composite_stage_missing'))
            ->assertSee('data-tooltip="'.__('lf.LF_assessment_composite_tip_missing_elective', ['min' => 2]).'"', false)
            ->assertSee('data-tooltip="'.__('lf.LF_assessment_composite_tip_converted', ['points' => 10]).'"', false)
            ->assertSee('data-tooltip="'.__('lf.LF_assessment_composite_stage_type_fixed_help').'"', false)
            ->getContent();
        $this->assertSame(1, substr_count($page, '>'.__('lf.LF_assessment_composite_stage_missing').'<'), 'the fixed stage has its one quiz');

        // Not publishable yet: the elective stage has no quiz.
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$exam.'/publish')->assertSessionHasErrors();
        $this->assertNull(DB::table('core_assessment_quizzes')->where('id', $exam)->value('current_version_id'));
        $add($elective, [$second, $third])->assertCreated();
        // The rule of a stage may not be changed against its quizzes.
        $this->actingAs($this->admin)->putJson(self::ADMIN.'/quizzes/'.$exam.'/stages/'.$elective, ['title' => 'Khoa học', 'duration_minutes' => '20',
            'stage_type' => 'fixed'], self::AJAX)->assertUnprocessable()->assertJsonValidationErrors('choose_count');

        // A composite has no sections, no questions and no copy.
        $this->ajax(self::ADMIN.'/quizzes/'.$exam.'/sections', ['title' => 'Phần'])->assertNotFound();
        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/'.$exam.'/duplicate', self::AJAX)->assertNotFound();
        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/'.$exam)->assertOk()
            ->assertSeeTextInOrder(['Toán', 'Khoa học'])->assertSeeText('Đề Toán')->assertSeeText('Đề Hóa')
            ->assertSee('data-lf-confirm-title="'.e(__('lf.LF_assessment_quiz_publish_confirm_title', ['number' => 1])).'"', false)
            ->assertSee('data-lf-confirm="'.e(__('lf.LF_assessment_quiz_publish_confirm_first', ['summary' => trans_choice('lf.LF_assessment_composite_publish_summary', 2, ['count' => 2])])).'"', false);
        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes?assessment_type=composite')->assertOk()
            ->assertSeeText(trans_choice('lf.LF_assessment_composite_stage_count', 2, ['count' => 2]))->assertDontSeeText('Đề Lý');

        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$exam.'/publish')->assertSessionHasNoErrors();
        $version = DB::table('core_assessment_quiz_versions')->where('quiz_id', $exam)->first();
        // 2 points of the fixed quiz, 10 converted points of the elective stage; 10 + 20 minutes.
        $this->assertSame(['exam', 30, '12.00', 0], [$version->assessment_type, (int) $version->duration_minutes,
            number_format((float) $version->total_points, 2, '.', ''), (int) $version->question_count]);
        $stages = DB::table('core_assessment_quiz_version_stages')->where('quiz_version_id', $version->id)->orderBy('stage_no')->get();
        $this->assertSame([[1, 'Toán', null, '2.00'], [2, 'Khoa học', 1, '10.00']], $stages->map(fn ($s) => [(int) $s->stage_no, $s->title,
            $s->choose_count === null ? null : (int) $s->choose_count, number_format((float) $s->max_points, 2, '.', '')])->all());
        $items = DB::table('core_assessment_quiz_version_stage_items')->orderBy('id')->get();
        $this->assertSame([$first, $second, $third], $items->pluck('component_quiz_id')->map(fn ($id) => (int) $id)->all());
        foreach ($items as $item) {
            $this->assertSame((int) DB::table('core_assessment_quizzes')->where('id', $item->component_quiz_id)->value('current_version_id'), (int) $item->component_version_id);
        }

        // A component published again does not change the published exam; the page says the draft would take it.
        $section = (int) DB::table('core_assessment_quiz_sections')->where('quiz_id', $first)->value('id');
        $this->ajax(self::ADMIN.'/quizzes/'.$first.'/questions', ['quiz_section_id' => $section, 'question_ids' => [$this->choiceQuestion()]])->assertCreated();
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$first.'/publish')->assertSessionHasNoErrors();
        $this->assertNotSame((int) $items[0]->component_version_id, (int) DB::table('core_assessment_quizzes')->where('id', $first)->value('current_version_id'));
        $this->assertSame((int) $items[0]->component_version_id, (int) DB::table('core_assessment_quiz_version_stage_items')->where('id', $items[0]->id)->value('component_version_id'));
        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/'.$exam)->assertOk()->assertSeeText(__('lf.LF_assessment_quiz_unpublished_changes'));
    }

    public function test_stages_run_in_order_the_elective_choice_counts_and_manual_grading_finishes_the_exam(): void
    {
        $first = $this->quiz([$this->choiceQuestion(), $this->choiceQuestion()], ['title' => 'Đề Toán']);
        $essay = $this->question(['question_type' => 'essay', 'prompt' => 'Viết bài', 'default_points' => '4']);
        $second = $this->quiz([$essay], ['title' => 'Đề Văn']);
        $third = $this->quiz([$this->choiceQuestion()], ['title' => 'Đề Sử']);
        $exam = $this->publishedComposite([
            [['title' => 'Toán', 'duration_minutes' => '10'], [$first]],
            [['title' => 'Xã hội', 'duration_minutes' => '20', 'stage_type' => 'elective', 'choose_count' => '1', 'converted_points' => '10'], [$second, $third]],
        ], ['pass_score_percentage' => '50']);

        $attempt = $this->startAsStudent($this->register($exam));
        $stages = DB::table('core_assessment_attempt_stages')->where('attempt_id', $attempt)->orderBy('stage_no')->get();
        $this->assertSame(['in_progress', 'pending'], $stages->pluck('status')->all());
        $child = DB::table('core_assessment_attempts')->where('attempt_stage_id', $stages[0]->id)->first();
        $this->assertSame([$first, null, (string) $stages[0]->deadline_at], [(int) $child->quiz_id, $child->quiz_registration_id, (string) $child->deadline_at]);
        $this->actingAs($this->student)->get(self::SITE.'/assessments/attempts/'.$attempt)->assertOk()
            // Nothing floats over the stages, as on the take page.
            ->assertDontSee('sb2b-ai-shortcut', false)
            ->assertSee('data-exam-composite', false)->assertSeeText('Toán')->assertSeeText('Xã hội');
        $this->actingAs($this->student)->get(self::SITE.'/assessments/attempts/'.$child->id)->assertOk()
            ->assertSeeText(__('lf.LF_assessment_composite_stage_number', ['number' => 1]));

        // A stage attempt is not handed in as a whole exam, nor does the composite take answers itself.
        TenantContext::set(DB::table('saas_customers')->find($this->customerId));
        $this->assertThrows(fn () => app(AssessmentAttemptService::class)->submit($this->customerId, $attempt), ValidationException::class);

        // Handing in the only quiz of the fixed stage ends it and starts the elective one, waiting for a choice.
        $correct = DB::table('core_assessment_quiz_version_questions')->where('quiz_version_id', $child->quiz_version_id)->pluck('id');
        $this->actingAs($this->student)->post(self::SITE.'/assessments/attempts/'.$child->id.'/submit', ['answers' => [
            $correct[0] => ['present' => '1', 'option_keys' => ['2']],
            $correct[1] => ['present' => '1', 'option_keys' => ['1']],
        ]])->assertRedirect(route('student.assessments.attempts.show', $attempt));
        $stages = DB::table('core_assessment_attempt_stages')->where('attempt_id', $attempt)->orderBy('stage_no')->get();
        $this->assertSame([['submitted', 'student', '1.00'], ['in_progress', null, null]], $stages->map(fn ($s) => [$s->status, $s->submit_reason,
            $s->score === null ? null : number_format((float) $s->score, 2, '.', '')])->all());
        $this->assertSame(0, DB::table('core_assessment_attempts')->where('attempt_stage_id', $stages[1]->id)->count());

        $choose = self::SITE.'/assessments/attempts/'.$attempt.'/stages/'.$stages[1]->id.'/choose';
        $this->actingAs($this->student)->post($choose, ['quiz_ids' => [$second, $third]])->assertSessionHasErrors('quiz_ids');
        $this->actingAs($this->student)->post($choose, ['quiz_ids' => [$first]])->assertSessionHasErrors('quiz_ids');
        // Rà logic 2026-12-07: the chosen quiz starts when it is chosen, not when the stage did.
        $this->travel(3)->minutes();
        $this->actingAs($this->student)->post($choose, ['quiz_ids' => [$second]])->assertRedirect(route('student.assessments.attempts.show', $attempt));
        $this->actingAs($this->student)->post($choose, ['quiz_ids' => [$third]])->assertSessionHasErrors('quiz_ids');
        $essayAttempt = DB::table('core_assessment_attempts')->where('attempt_stage_id', $stages[1]->id)->first();
        $this->assertSame([$second, (string) $stages[1]->deadline_at], [(int) $essayAttempt->quiz_id, (string) $essayAttempt->deadline_at]);
        $this->assertSame(now()->format('Y-m-d H:i:s'), Carbon::parse($essayAttempt->started_at)->format('Y-m-d H:i:s'));
        $this->assertTrue(Carbon::parse($essayAttempt->started_at)->gt(Carbon::parse($stages[1]->started_at)));

        $essayQuestion = (int) DB::table('core_assessment_quiz_version_questions')->where('quiz_version_id', $essayAttempt->quiz_version_id)->value('id');
        $this->actingAs($this->student)->post(self::SITE.'/assessments/attempts/'.$essayAttempt->id.'/submit', ['answers' => [
            $essayQuestion => ['present' => '1', 'text' => 'Bài văn của em'],
        ]])->assertRedirect(route('student.assessments.attempts.result', $attempt));
        $row = DB::table('core_assessment_attempts')->find($attempt);
        $this->assertSame(['submitted', 'pending', 'student'], [$row->status, $row->grading_status, $row->submit_reason]);
        $this->assertSame('exhausted', DB::table('core_assessment_quiz_registrations')->where('id', $row->quiz_registration_id)->value('status'));

        // Chờ chấm lists the stage attempt with its exam, never the exam; Tất cả lists the exam, never the stage attempts.
        $this->actingAs($this->admin)->get(self::ADMIN.'/results?tab=pending')->assertOk()->assertSee('data-result-composite', false)
            ->assertSee('results/'.$essayAttempt->id.'"', false)->assertDontSee('results/'.$attempt.'"', false);
        $this->actingAs($this->admin)->get(self::ADMIN.'/results')->assertOk()
            ->assertSee('results/'.$attempt.'"', false)->assertDontSee('results/'.$essayAttempt->id.'"', false)->assertDontSee('results/'.$child->id.'"', false);
        $this->actingAs($this->admin)->get(self::ADMIN.'/results/'.$essayAttempt->id)->assertOk()
            ->assertSee(self::ADMIN.'/results/'.$attempt, false);

        $answer = (int) DB::table('core_assessment_answers')->where('attempt_id', $essayAttempt->id)->value('id');
        $this->actingAs($this->admin)->post(self::ADMIN.'/results/'.$essayAttempt->id.'/answers/'.$answer.'/grade', ['score' => '2'])->assertSessionHasNoErrors();
        // Stage 2: 2 / 4 of 10 converted points = 5; the exam 1 + 5 = 6 of 12 = 50%, the pass mark.
        $stage = DB::table('core_assessment_attempt_stages')->find($stages[1]->id);
        $this->assertSame(['2.00', '4.00', '5.00'], [number_format((float) $stage->raw_score, 2, '.', ''), number_format((float) $stage->raw_max_score, 2, '.', ''),
            number_format((float) $stage->score, 2, '.', '')]);
        $row = DB::table('core_assessment_attempts')->find($attempt);
        $this->assertSame(['graded', 'completed', '6.00', '50.00', 1], [$row->status, $row->grading_status, number_format((float) $row->score, 2, '.', ''),
            number_format((float) $row->score_percentage, 2, '.', ''), (int) $row->passed]);

        // Grading it again counts the exam again.
        $this->actingAs($this->admin)->post(self::ADMIN.'/results/'.$essayAttempt->id.'/answers/'.$answer.'/grade', ['score' => '4'])->assertSessionHasNoErrors();
        $this->assertSame('11.00', number_format((float) DB::table('core_assessment_attempts')->where('id', $attempt)->value('score'), 2, '.', ''));

        $this->actingAs($this->student)->get(self::SITE.'/assessments/attempts/'.$attempt.'/result')->assertOk()->assertSeeText('Xã hội');
        $this->actingAs($this->student)->get(self::SITE.'/assessments/attempts/'.$essayAttempt->id.'/result')->assertOk();
        $this->actingAs($this->admin)->get(self::ADMIN.'/results/'.$attempt)->assertOk()->assertSeeText('Toán')->assertSeeText('Đề Văn');

        // Statistics of a component do not count the stage attempts.
        $this->assertSame(0, app(AssessmentStatisticsService::class)->forQuiz($this->customerId, $this->admin, $second)['summary']['submitted']);
    }

    public function test_the_clock_runs_on_when_the_student_is_away(): void
    {
        $first = $this->quiz([$this->choiceQuestion()], ['title' => 'Đề một']);
        $second = $this->quiz([$this->choiceQuestion()], ['title' => 'Đề hai']);
        $exam = $this->publishedComposite([
            [['title' => 'Một', 'duration_minutes' => '10'], [$first]],
            [['title' => 'Hai', 'duration_minutes' => '10'], [$second]],
        ]);
        $other = $this->createUser('student');
        $away = $this->startAsStudent($this->register($exam));
        $back = $this->startAsStudent($this->register($exam, $other), $other);

        // Past the first stage: the command ends it at its deadline and starts the second there.
        $this->travel(11)->minutes();
        $this->artisan('assessment:close-overdue')->expectsOutputToContain('Caught up 2 composite exam(s).')->assertSuccessful();
        $stages = DB::table('core_assessment_attempt_stages')->where('attempt_id', $away)->orderBy('stage_no')->get();
        $this->assertSame([['submitted', 'timeout'], ['in_progress', null]], $stages->map(fn ($s) => [$s->status, $s->submit_reason])->all());
        $this->assertSame((string) $stages[0]->deadline_at, (string) $stages[0]->submitted_at);
        $this->assertSame((string) $stages[0]->deadline_at, (string) $stages[1]->started_at);
        $child = DB::table('core_assessment_attempts')->where('attempt_stage_id', $stages[0]->id)->first();
        $this->assertSame(['graded', 'timeout'], [$child->status, $child->submit_reason]);

        // "Nộp chặng" on the last stage ends the exam.
        $this->actingAs($other)->post(self::SITE.'/assessments/attempts/'.$back.'/stages/'.DB::table('core_assessment_attempt_stages')
            ->where('attempt_id', $back)->where('stage_no', 2)->value('id').'/submit')->assertRedirect(route('student.assessments.attempts.result', $back));
        $this->assertSame('graded', DB::table('core_assessment_attempts')->where('id', $back)->value('status'));

        // Away for both stages: opening the exam catches it up and ends it at the last deadline.
        $this->travel(15)->minutes();
        $this->actingAs($this->student)->get(self::SITE.'/assessments/attempts/'.$away)->assertRedirect(route('student.assessments.attempts.result', $away));
        $row = DB::table('core_assessment_attempts')->find($away);
        $last = DB::table('core_assessment_attempt_stages')->where('attempt_id', $away)->where('stage_no', 2)->first();
        $this->assertSame(['graded', 'timeout', (string) $last->deadline_at, 1200], [$row->status, $row->submit_reason, (string) $row->submitted_at, (int) $row->time_spent_seconds]);
        $this->assertSame(0, DB::table('core_assessment_attempts')->whereNotNull('attempt_stage_id')->where('status', 'in_progress')->count());
    }

    public function test_a_break_between_stages_waits_or_is_ended_early_and_runs_on_when_the_student_is_away(): void
    {
        $first = $this->quiz([$this->choiceQuestion()], ['title' => 'Đề một']);
        $second = $this->quiz([$this->choiceQuestion()], ['title' => 'Đề hai']);
        $exam = $this->composite();
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/quizzes/'.$exam.'/stages', ['title' => 'Quá dài', 'duration_minutes' => '10',
            'break_minutes' => '61', 'stage_type' => 'fixed'], self::AJAX)->assertUnprocessable()->assertJsonValidationErrors('break_minutes');
        foreach ([[['title' => 'Một', 'duration_minutes' => '10', 'break_minutes' => '5'], [$first]],
            [['title' => 'Hai', 'duration_minutes' => '10', 'break_minutes' => '7'], [$second]]] as [$stage, $quizzes]) {
            $this->ajax(self::ADMIN.'/quizzes/'.$exam.'/stages/'.$this->stage($exam, $stage).'/quizzes', ['quiz_ids' => $quizzes])->assertCreated();
        }
        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/'.$exam.'?tab=stages')->assertOk()
            ->assertSeeText(__('lf.LF_assessment_composite_stage_break_value', ['count' => 5]))
            ->assertDontSeeText(__('lf.LF_assessment_composite_stage_break_value', ['count' => 7]))
            ->assertSeeText(__('lf.LF_assessment_composite_totals_breaks', ['count' => 5]))
            ->assertSee('data-tooltip="'.__('lf.LF_assessment_composite_tip_break').'"', false);
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$exam.'/publish')->assertSessionHasNoErrors();

        // The last stage has no break; the sitting is the stages and the break between them (D5.9.5).
        $version = DB::table('core_assessment_quiz_versions')->where('quiz_id', $exam)->first();
        $this->assertSame(25, (int) $version->duration_minutes);
        $this->assertSame([5, 0], DB::table('core_assessment_quiz_version_stages')->where('quiz_version_id', $version->id)->orderBy('stage_no')
            ->pluck('break_minutes')->map(fn ($minutes) => (int) $minutes)->all());

        $other = $this->createUser('student');
        $here = $this->startAsStudent($this->register($exam));
        $away = $this->startAsStudent($this->register($exam, $other), $other);
        $stageOf = fn (int $attempt, int $no) => DB::table('core_assessment_attempt_stages')->where('attempt_id', $attempt)->where('stage_no', $no)->first();

        // Stage 1 handed in early: the break starts and stage 2 waits.
        $this->travel(2)->minutes();
        $this->actingAs($this->student)->post(self::SITE.'/assessments/attempts/'.$here.'/stages/'.$stageOf($here, 1)->id.'/submit')
            ->assertRedirect(route('student.assessments.attempts.show', $here))
            ->assertSessionHas('success', __('lf.LF_assessment_composite_learner_stage_submitted_break'));
        $this->assertSame('pending', $stageOf($here, 2)->status);
        $this->travel(1)->minutes();
        $this->actingAs($this->student)->get(self::SITE.'/assessments/attempts/'.$here)->assertOk()
            ->assertSeeText(__('lf.LF_assessment_composite_learner_break'))->assertSeeText(__('lf.LF_assessment_composite_learner_enter_next'))
            ->assertSee('data-remaining="240"', false)->assertSee('data-break', false);
        $this->assertSame('pending', $stageOf($here, 2)->status);

        // "Vào chặng sau" starts it now; once started, the break cannot be ended again.
        $enter = self::SITE.'/assessments/attempts/'.$here.'/stages/'.$stageOf($here, 2)->id.'/enter';
        $this->actingAs($this->student)->post($enter)->assertRedirect(route('student.assessments.attempts.show', $here))
            ->assertSessionHas('success', __('lf.LF_assessment_composite_learner_entered'));
        $running = $stageOf($here, 2);
        $this->assertSame(['in_progress', now()->format('Y-m-d H:i:s')], [$running->status, Carbon::parse($running->started_at)->format('Y-m-d H:i:s')]);
        $this->assertSame(1, DB::table('core_assessment_attempts')->where('attempt_stage_id', $running->id)->count());
        $this->actingAs($this->student)->post($enter)->assertRedirect(route('student.assessments.attempts.show', $here))->assertSessionMissing('success');

        // Away: stage 1 times out at its deadline, the break runs, stage 2 starts by itself when it ends.
        $this->travel(8)->minutes();
        $this->artisan('assessment:close-overdue')->assertSuccessful();
        $first = $stageOf($away, 1);
        $this->assertSame(['submitted', 'timeout', 'pending'], [$first->status, $first->submit_reason, $stageOf($away, 2)->status]);
        $this->travel(5)->minutes();
        $this->artisan('assessment:close-overdue')->expectsOutputToContain('composite exam(s)')->assertSuccessful();
        $second = $stageOf($away, 2);
        $this->assertSame(['in_progress', Carbon::parse($first->submitted_at)->addMinutes(5)->format('Y-m-d H:i:s')],
            [$second->status, Carbon::parse($second->started_at)->format('Y-m-d H:i:s')]);

        // Away to the end: the exam ends at the last stage's deadline, the full sitting.
        $this->travel(20)->minutes();
        $this->artisan('assessment:close-overdue')->assertSuccessful();
        $row = DB::table('core_assessment_attempts')->find($away);
        $this->assertSame(['graded', 25 * 60], [$row->status, (int) $row->time_spent_seconds]);
    }

    public function test_statistics_of_a_composite_show_the_spread_each_stage_and_the_elective_choices(): void
    {
        $math = $this->quiz([$this->choiceQuestion(), $this->choiceQuestion()], ['title' => 'Đề Toán']);
        $history = $this->quiz([$this->choiceQuestion()], ['title' => 'Đề Sử']);
        $geography = $this->quiz([$this->choiceQuestion()], ['title' => 'Đề Địa']);
        $exam = $this->publishedComposite([
            [['title' => 'Toán', 'duration_minutes' => '10'], [$math]],
            [['title' => 'Xã hội', 'duration_minutes' => '10', 'stage_type' => 'elective', 'choose_count' => '1', 'converted_points' => '8'], [$history, $geography]],
        ]);
        $other = $this->createUser('student');
        $attempt = $this->startAsStudent($this->register($exam));
        $away = $this->startAsStudent($this->register($exam, $other), $other);

        // One student: every answer right; the other is away for the whole exam.
        $child = DB::table('core_assessment_attempts')->where('attempt_stage_id', DB::table('core_assessment_attempt_stages')
            ->where('attempt_id', $attempt)->where('stage_no', 1)->value('id'))->first();
        $answers = DB::table('core_assessment_quiz_version_questions')->where('quiz_version_id', $child->quiz_version_id)->pluck('id')
            ->mapWithKeys(fn ($id) => [$id => ['present' => '1', 'option_keys' => ['2']]])->all();
        $this->actingAs($this->student)->post(self::SITE.'/assessments/attempts/'.$child->id.'/submit', ['answers' => $answers])->assertRedirect();
        $elective = (int) DB::table('core_assessment_attempt_stages')->where('attempt_id', $attempt)->where('stage_no', 2)->value('id');
        $this->actingAs($this->student)->post(self::SITE.'/assessments/attempts/'.$attempt.'/stages/'.$elective.'/choose', ['quiz_ids' => [$history]])->assertRedirect();
        $child = DB::table('core_assessment_attempts')->where('attempt_stage_id', $elective)->first();
        $question = (int) DB::table('core_assessment_quiz_version_questions')->where('quiz_version_id', $child->quiz_version_id)->value('id');
        $this->actingAs($this->student)->post(self::SITE.'/assessments/attempts/'.$child->id.'/submit', ['answers' => [
            $question => ['present' => '1', 'option_keys' => ['2']],
        ]])->assertRedirect(route('student.assessments.attempts.result', $attempt));
        $this->travel(21)->minutes();
        $this->artisan('assessment:close-overdue')->assertSuccessful();
        $this->assertSame(['graded', 'graded'], DB::table('core_assessment_attempts')->whereIn('id', [$attempt, $away])->orderBy('id')->pluck('status')->all());

        TenantContext::set(DB::table('saas_customers')->find($this->customerId));
        $stats = app(AssessmentStatisticsService::class)->forComposite($this->customerId, $this->admin, $exam);
        $this->assertSame([2, 2, 50.0, 100.0, 0.0], [$stats['summary']['submitted'], $stats['summary']['graded'], $stats['summary']['average'],
            $stats['summary']['highest'], $stats['summary']['lowest']]);
        // The same figures on the exam's own scale, the maximum its attempts share (rà UI 2026-12-17).
        $max = (float) DB::table('core_assessment_attempts')->where('id', $attempt)->value('max_score');
        $this->assertGreaterThan(0, $max);
        $this->assertSame([$max, round($max / 2, 2), $max, 0.0], [$stats['summary']['max'], $stats['summary']['average_points'],
            $stats['summary']['highest_points'], $stats['summary']['lowest_points']]);
        $this->assertSame([1, 0, 0, 0, 0, 0, 0, 0, 0, 1], $stats['distribution']);
        $this->assertSame([['Toán', 2.0, 2, 1.0, 1], ['Xã hội', 8.0, 2, 4.0, 1]], array_map(fn ($stage) => [$stage['title'], $stage['max'],
            $stage['count'], $stage['average'], $stage['skipped']], $stats['stages']));
        $this->assertNull($stats['stages'][0]['choices']);
        $this->assertSame([['title' => 'Đề Sử', 'chosen' => 1, 'average' => 100.0]], $stats['stages'][1]['choices']);

        $this->actingAs($this->admin)->get(self::ADMIN.'/results/statistics?quiz_id='.$exam)->assertOk()
            ->assertSeeText(__('lf.LF_assessment_statistics_distribution'))->assertSeeText(__('lf.LF_assessment_statistics_stages'))
            ->assertSeeText('Đề Sử')->assertDontSeeText(__('lf.LF_assessment_statistics_questions'));
        // A quiz of its own keeps its question statistics.
        $this->actingAs($this->admin)->get(self::ADMIN.'/results/statistics')->assertOk();
    }

    public function test_a_teacher_builds_from_own_quizzes_and_reads_the_stage_attempts_of_own_exam(): void
    {
        $adminQuiz = $this->quiz([$this->choiceQuestion()], ['title' => 'Đề của quản trị']);
        $mine = $this->quiz([$this->choiceQuestion()], ['title' => 'Đề của tôi'], $this->teacher);
        $exam = $this->composite($this->teacher);
        $stage = $this->stage($exam, ['title' => 'Một', 'duration_minutes' => '10'], $this->teacher);
        $add = fn (array $ids) => $this->actingAs($this->teacher)->postJson(self::TEACHER.'/quizzes/'.$exam.'/stages/'.$stage.'/quizzes', ['quiz_ids' => $ids], self::AJAX);
        $add([$adminQuiz])->assertUnprocessable();
        $add([$mine])->assertCreated();
        $this->actingAs($this->teacher)->post(self::TEACHER.'/quizzes/'.$exam.'/publish')->assertSessionHasNoErrors();

        // Another teacher's composite is out of reach.
        $this->actingAs($this->createUser('teacher'))->get(self::TEACHER.'/quizzes/'.$exam)->assertNotFound();

        $this->assignQuiz($this->teacher, $exam, [$this->student])->assertCreated();
        $attempt = $this->startAsStudent((int) DB::table('core_assessment_quiz_registrations')->where('quiz_id', $exam)->value('id'));
        $child = (int) DB::table('core_assessment_attempts')->whereNotNull('attempt_stage_id')->value('id');
        // The component changes hands: the teacher still reads the stage attempt through the exam.
        DB::table('core_assessment_quizzes')->where('id', $mine)->update(['created_by' => $this->admin->id]);
        $this->actingAs($this->teacher)->get(self::TEACHER.'/results/'.$child)->assertOk();
        $this->actingAs($this->teacher)->get(self::TEACHER.'/results/'.$attempt)->assertOk();
        $this->actingAs($this->createUser('teacher'))->get(self::TEACHER.'/results/'.$child)->assertNotFound();
    }

    /** @param  list<array{0: array<string, string>, 1: list<int>}>  $stages */
    public function test_a_course_quiz_activity_takes_a_composite_exam_and_a_cancelled_enrollment_closes_it(): void
    {
        $first = $this->quiz([$this->choiceQuestion()], ['title' => 'Đề Nghe']);
        $second = $this->quiz([$this->question(['question_type' => 'essay', 'prompt' => 'Viết đoạn văn', 'default_points' => '4'])], ['title' => 'Đề Viết']);
        $exam = $this->publishedComposite([
            [['title' => 'Nghe', 'duration_minutes' => '10', 'break_minutes' => '5'], [$first]],
            [['title' => 'Đọc', 'duration_minutes' => '20'], [$second]],
        ], ['pass_score_percentage' => '50', 'max_attempts' => '2', 'show_result_mode' => 'immediately']);
        $version = (int) DB::table('core_assessment_quizzes')->where('id', $exam)->value('current_version_id');
        [$product, $courseVersion, $lesson, $template] = $this->course();

        // The picker offers the composite as an exam of stages, with its time including the break (ADR-0032 Amendment 1.3).
        $item = collect($this->actingAs($this->admin)->getJson(self::SITE.'/admin/course-templates/'.$template.'/activities/quiz-picker')
            ->assertOk()->json('items'))->firstWhere('id', $exam);
        $this->assertSame([__('lf.LF_assessment_composite'), trans_choice('lf.LF_assessment_composite_stage_count', 2, ['count' => 2]),
            __('lf.LF_course_template_activity_quiz_minutes', ['count' => 35])], [$item['type'], $item['questions'], $item['duration']]);

        $activity = DB::table('core_course_template_version_activities')->insertGetId([
            'customer_id' => $this->customerId, 'template_version_id' => $courseVersion, 'version_lesson_id' => $lesson,
            'source_template_activity_id' => 98001, 'title_snapshot' => 'Thi cuối khóa', 'activity_type' => 'quiz',
            'assessment_quiz_id_snapshot' => $exam, 'assessment_quiz_version_id_snapshot' => $version, 'completion_rule' => 'pass',
            'completion_threshold' => 50, 'sort_order' => 1, 'is_required' => true, 'unlock_rule_snapshot' => 'none', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $enrollment = $this->enroll($this->student, $product, $courseVersion);
        $lessonUrl = self::SITE.'/my-courses/'.$enrollment.'/lessons/'.$lesson;
        $start = self::SITE.'/my-courses/'.$enrollment.'/activities/'.$activity.'/attempts';
        $this->actingAs($this->student)->get($lessonUrl)->assertOk()
            ->assertSeeText(trans_choice('lf.LF_assessment_composite_stage_count', 2, ['count' => 2]))
            ->assertSeeText(__('lf.LF_my_learning_quiz_minutes', ['minutes' => 35]));

        // Starting from the course makes the composite attempt of the Enrollment with its stages; stage attempts carry no course.
        $attempt = $this->courseStart($start);
        $row = DB::table('core_assessment_attempts')->find($attempt);
        $this->assertSame([$version, $enrollment, $activity, null, 1], [(int) $row->quiz_version_id, (int) $row->enrollment_id,
            (int) $row->version_activity_id, $row->quiz_registration_id, (int) $row->attempt_no]);
        $stages = DB::table('core_assessment_attempt_stages')->where('attempt_id', $attempt)->orderBy('stage_no')->get();
        $this->assertSame(['in_progress', 'pending'], $stages->pluck('status')->all());
        $child = DB::table('core_assessment_attempts')->where('attempt_stage_id', $stages[0]->id)->first();
        $this->assertSame([null, null], [$child->enrollment_id, $child->version_activity_id]);
        // The exam and its stages stay under "Khóa học của tôi": the "Bài đánh giá" menu is not lit.
        $menu = 'class="is-active" href="'.self::SITE.'/assessments"';
        $this->actingAs($this->student)->get(self::SITE.'/assessments/attempts/'.$attempt)->assertOk()
            ->assertSee('class="lf-exam-back" href="'.$lessonUrl.'"', false)->assertDontSee($menu, false);
        $this->actingAs($this->student)->get(self::SITE.'/assessments/attempts/'.$child->id)->assertOk()->assertDontSee($menu, false);
        $this->assertSame($attempt, $this->courseStart($start));

        // Both stages handed in, the break ended early: the essay waits in Chờ chấm with the course of its exam.
        $this->answerStage($child, ['option_keys' => ['2']]);
        $this->actingAs($this->student)->post(self::SITE.'/assessments/attempts/'.$attempt.'/stages/'.$stages[1]->id.'/enter')->assertRedirect();
        $essay = DB::table('core_assessment_attempts')->where('attempt_stage_id', $stages[1]->id)->first();
        $this->answerStage($essay, ['text' => 'Bài viết của em']);
        $progress = fn () => DB::table('core_course_activity_progress')->where('enrollment_id', $enrollment)->where('version_activity_id', $activity)->sole();
        $this->assertSame(['submitted', 'in_progress'], [DB::table('core_assessment_attempts')->where('id', $attempt)->value('status'), $progress()->status]);
        $this->actingAs($this->admin)->get(self::ADMIN.'/results?tab=pending')->assertOk()->assertSee('results/'.$essay->id.'"', false)
            ->assertSeeText(__('lf.LF_assessment_result_course_source', ['course' => 'Khóa luyện thi']));

        // Grading the stage attempt finishes the exam (1 + 2 of 5 = 60%) and the Activity passes.
        $answer = (int) DB::table('core_assessment_answers')->where('attempt_id', $essay->id)->value('id');
        $this->actingAs($this->admin)->post(self::ADMIN.'/results/'.$essay->id.'/answers/'.$answer.'/grade', ['score' => '2'])->assertSessionHasNoErrors();
        $row = DB::table('core_assessment_attempts')->find($attempt);
        $this->assertSame(['graded', '60.00', 1], [$row->status, number_format((float) $row->score_percentage, 2, '.', ''), (int) $row->passed]);
        $this->assertSame(['completed', 1], [$progress()->status, (int) $progress()->attempt_count]);
        $this->actingAs($this->student)->get(self::SITE.'/assessments/attempts/'.$attempt.'/result')->assertOk()
            ->assertSee('class="lf-exam-back" href="'.$lessonUrl.'"', false)->assertSee('data-exam-verdict="passed"', false)
            ->assertSee('action="'.$start.'"', false)->assertDontSee($menu, false);
        // Kết quả học tập lists the exam once, never its stage attempts.
        $this->actingAs($this->student)->get(self::SITE.'/my-courses?tab=results&view=exams')->assertOk()
            ->assertSee('attempts/'.$attempt.'/result', false)->assertDontSee('attempts/'.$child->id.'/result', false);

        // Cancelling an Enrollment ends its open composite: the running stage and the ones not started close, the exam is graded.
        $other = $this->createUser('student');
        $second = $this->enroll($other, $product, $courseVersion);
        $this->actingAs($other)->post(self::SITE.'/my-courses/'.$second.'/activities/'.$activity.'/attempts')->assertRedirect();
        $open = (int) DB::table('core_assessment_attempts')->where('enrollment_id', $second)->value('id');
        TenantContext::set(DB::table('saas_customers')->find($this->customerId));
        app(CourseEnrollmentLifecycleService::class)->cancel($this->customerId, $second);
        $closed = DB::table('core_assessment_attempts')->find($open);
        $this->assertSame(['graded', 'enrollment_cancelled'], [$closed->status, $closed->submit_reason]);
        $this->assertSame([['submitted', 'enrollment_cancelled'], ['submitted', 'enrollment_cancelled']], DB::table('core_assessment_attempt_stages')
            ->where('attempt_id', $open)->orderBy('stage_no')->get()->map(fn ($s) => [$s->status, $s->submit_reason])->all());
        $this->assertSame(0, DB::table('core_assessment_attempts')->whereNotNull('attempt_stage_id')->where('status', 'in_progress')->count());
    }

    public function test_a_component_counts_by_the_mode_of_its_published_version_not_of_its_draft(): void
    {
        $exam = $this->composite();
        $stage = $this->stage($exam, ['title' => 'Toán', 'duration_minutes' => '10']);
        $settings = ['max_attempts' => '1', 'show_result_mode' => 'after_grading'];
        // Published as Luyện tập, then set to Đề thi without publishing again: still a practice version.
        $practice = $this->quiz([$this->choiceQuestion()], ['title' => 'Đề luyện', 'assessment_type' => 'practice', 'max_attempts' => '']);
        $this->actingAs($this->admin)->putJson(self::ADMIN.'/quizzes/'.$practice, ['title' => 'Đề luyện', 'assessment_type' => 'exam', 'duration_minutes' => '30'] + $settings, self::AJAX)
            ->assertSuccessful();
        $this->assertSame('exam', DB::table('core_assessment_quizzes')->where('id', $practice)->value('assessment_type'));
        // The other way round: a published Đề thi whose draft became Luyện tập is still an exam version.
        $exam2 = $this->quiz([$this->choiceQuestion()], ['title' => 'Đề thi thật']);
        $this->actingAs($this->admin)->putJson(self::ADMIN.'/quizzes/'.$exam2, ['title' => 'Đề thi thật', 'assessment_type' => 'practice', 'max_attempts' => '', 'show_result_mode' => 'after_grading'], self::AJAX)
            ->assertSuccessful();

        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/'.$exam.'/stages/'.$stage.'/quizzes/pick', self::AJAX)->assertOk()
            ->assertDontSeeText('Đề luyện')->assertSeeText('Đề thi thật');
        $add = fn (array $ids) => $this->ajax(self::ADMIN.'/quizzes/'.$exam.'/stages/'.$stage.'/quizzes', ['quiz_ids' => $ids]);
        $add([$practice])->assertUnprocessable();

        // Added while its version was an exam, then published again as Luyện tập: the composite does not publish.
        $add([$exam2])->assertCreated();
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$exam2.'/publish')->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$exam.'/publish')
            ->assertSessionHasErrors(['publish' => __('lf.LF_assessment_composite_publish_error_component', ['quiz' => 'Đề thi thật'])]);
        $this->assertNull(DB::table('core_assessment_quizzes')->where('id', $exam)->value('current_version_id'));
    }

    public function test_an_ielts_style_exam_looks_up_its_bands_averages_rounds_and_fails_on_a_stage_failing_mark(): void
    {
        // ADR-0036 Amendment 1.20: Nghe and Đọc by a band table, Viết by its raw points out of 9; the average rounded to 0,5.
        $listening = $this->quiz(array_map(fn () => $this->choiceQuestion(), range(1, 4)), ['title' => 'Đề Nghe']);
        $reading = $this->quiz(array_map(fn () => $this->choiceQuestion(), range(1, 4)), ['title' => 'Đề Đọc']);
        $writing = $this->quiz([$this->question(['question_type' => 'essay', 'prompt' => 'Viết bài luận', 'default_points' => '9'])], ['title' => 'Đề Viết']);
        $bands = "0\t0\n1\t4\n2\t5,5\n3\t7\n4\t9";
        $exam = $this->publishedComposite([
            [['title' => 'Nghe', 'duration_minutes' => '30', 'score_method' => 'table', 'score_table' => $bands], [$listening]],
            [['title' => 'Đọc', 'duration_minutes' => '60', 'score_method' => 'table', 'score_table' => $bands, 'eliminatory_score' => '4'], [$reading]],
            [['title' => 'Viết', 'duration_minutes' => '60', 'score_method' => 'raw'], [$writing]],
        ], ['pass_score_percentage' => '60', 'total_method' => 'average', 'total_rounding' => '0.5', 'show_result_mode' => 'after_grading',
            // Xếp loại by the rounded total (ADR-0036 Amendment 1.22, D9.8), a VSTEP-like scale.
            'grade_scale' => "0\tChưa xét bậc\n4\tBậc 3\n6\tBậc 4\n8,5\tBậc 5"]);

        $version = DB::table('core_assessment_quiz_versions')->where('quiz_id', $exam)->sole();
        $this->assertSame(['Chưa xét bậc', 'Bậc 3', 'Bậc 4', 'Bậc 5'], array_column(json_decode($version->grade_scale, true), 'label'));
        $this->assertSame(['9.00', 'average', '0.50'], [number_format((float) $version->total_points, 2, '.', ''), $version->total_method,
            number_format((float) $version->total_rounding, 2, '.', '')]);
        $frozen = DB::table('core_assessment_quiz_version_stages')->where('quiz_version_id', $version->id)->orderBy('stage_no')->get();
        $this->assertSame(['table', 'table', 'raw'], $frozen->pluck('score_method')->all());
        $this->assertSame([null, '4.00', null], $frozen->map(fn ($stage) => $stage->eliminatory_score === null ? null : number_format((float) $stage->eliminatory_score, 2, '.', ''))->all());
        $this->assertSame(['9.00', '9.00', '9.00'], $frozen->map(fn ($stage) => number_format((float) $stage->max_points, 2, '.', ''))->all());

        $attempt = $this->startAsStudent($this->register($exam));
        $stages = fn () => DB::table('core_assessment_attempt_stages')->where('attempt_id', $attempt)->orderBy('stage_no')->get();
        // Nghe 3 of 4 → band 7; Đọc 1 of 4 → band 4, at the failing mark.
        $this->answerCorrect(DB::table('core_assessment_attempts')->where('attempt_stage_id', $stages()[0]->id)->first(), 3);
        $this->answerCorrect(DB::table('core_assessment_attempts')->where('attempt_stage_id', $stages()[1]->id)->first(), 1);
        $essay = DB::table('core_assessment_attempts')->where('attempt_stage_id', $stages()[2]->id)->first();
        $this->answerStage($essay, ['text' => 'Bài luận của em']);
        $answer = (int) DB::table('core_assessment_answers')->where('attempt_id', $essay->id)->value('id');
        $this->actingAs($this->admin)->post(self::ADMIN.'/results/'.$essay->id.'/answers/'.$answer.'/grade', ['score' => '6'])->assertSessionHasNoErrors();

        $this->assertSame([['3.00', '7.00', null], ['1.00', '4.00', 1], ['6.00', '6.00', null]], $stages()->map(fn ($stage) => [
            number_format((float) $stage->raw_score, 2, '.', ''), number_format((float) $stage->score, 2, '.', ''),
            $stage->is_eliminated === null ? null : (int) $stage->is_eliminated])->all());
        // (7 + 4 + 6) ÷ 3 = 5,67 → 5,5 of 9 = 61,11%: above the pass mark, yet Đọc fails the exam.
        $row = DB::table('core_assessment_attempts')->find($attempt);
        $this->assertSame(['graded', '5.50', '61.11', 0], [$row->status, number_format((float) $row->score, 2, '.', ''),
            number_format((float) $row->score_percentage, 2, '.', ''), (int) $row->passed]);
        // A failed stage keeps the label of the total (D9.8.8); the stages' own attempts have none (D9.8.7).
        $this->assertSame('Bậc 3', $row->grade_label);
        $this->assertSame([null], DB::table('core_assessment_attempts')->whereNotNull('attempt_stage_id')->distinct()->pluck('grade_label')->all());
        $this->actingAs($this->admin)->get(self::ADMIN.'/results/'.$attempt)->assertOk()
            ->assertSeeText(__('lf.LF_assessment_composite_stage_eliminated'))
            ->assertSeeText(__('lf.LF_assessment_composite_result_eliminated', ['stages' => '2']));
        $this->actingAs($this->student)->get(self::SITE.'/assessments/attempts/'.$attempt.'/result')->assertOk()
            ->assertSee('data-exam-verdict="failed"', false)->assertSee('data-stage-eliminated', false)
            ->assertSeeText(__('lf.LF_assessment_composite_result_eliminated', ['stages' => '2']))
            ->assertSee('data-exam-grade', false)->assertSeeText('Bậc 3')
            // The learner reads how a converted stage score came and why a stage fails (tooltips, 2026-12-08).
            ->assertSee(__('lf.LF_assessment_composite_learner_tip_table', ['score' => '3', 'max' => '4']))
            ->assertSee(__('lf.LF_assessment_composite_tip_eliminated', ['score' => '4']));
        $stats = app(AssessmentStatisticsService::class)->forComposite($this->customerId, $this->admin, $exam);
        $this->assertSame([null, 1, null], array_column($stats['stages'], 'eliminated'));
        $this->assertEquals(0.0, $stats['summary']['pass_rate']);
        $this->assertSame([0, 1, 0, 0], array_column($stats['grades'], 'count'));

        // Graded again: Viết 9 → (7 + 4 + 9) ÷ 3 = 6,67 → 6,5; still failed by Đọc.
        $this->actingAs($this->admin)->post(self::ADMIN.'/results/'.$essay->id.'/answers/'.$answer.'/grade', ['score' => '9'])->assertSessionHasNoErrors();
        $row = DB::table('core_assessment_attempts')->find($attempt);
        $this->assertSame(['6.50', 0, 'Bậc 4'], [number_format((float) $row->score, 2, '.', ''), (int) $row->passed, $row->grade_label]);
    }

    public function test_authoring_checks_the_table_the_failing_mark_and_what_publishing_needs_of_them(): void
    {
        $exam = $this->composite($this->admin, ['total_method' => 'average', 'total_rounding' => '0.25', 'pass_score_percentage' => '70']);
        $this->assertSame(['average', '0.25'], [DB::table('core_assessment_quizzes')->where('id', $exam)->value('total_method'),
            number_format((float) DB::table('core_assessment_quizzes')->where('id', $exam)->value('total_rounding'), 2, '.', '')]);
        $url = self::ADMIN.'/quizzes/'.$exam.'/stages';
        $this->ajax($url, ['title' => 'Nghe', 'duration_minutes' => '30', 'stage_type' => 'fixed', 'score_method' => 'table'])->assertUnprocessable()
            ->assertJsonPath('errors.score_table.0', __('lf.LF_assessment_composite_stage_error_needs', [
                'field' => __('lf.LF_assessment_composite_score_table'), 'type' => __('lf.LF_assessment_composite_score_method_table')]));
        $this->ajax($url, ['title' => 'Nghe', 'duration_minutes' => '30', 'stage_type' => 'fixed', 'score_method' => 'table', 'score_table' => "0\t0\n5\t9\n4\t9,5"])->assertUnprocessable()
            ->assertJsonPath('errors.score_table.0', __('lf.LF_assessment_composite_table_error_rising', ['line' => 3]));
        $this->ajax($url, ['title' => 'Nghe', 'duration_minutes' => '30', 'stage_type' => 'fixed', 'score_method' => 'table', 'score_table' => "0\t0\n5\t9", 'eliminatory_score' => '9'])
            ->assertUnprocessable()->assertJsonPath('errors.eliminatory_score.0', __('lf.LF_assessment_composite_error_eliminatory', ['max' => '9']));
        $this->ajax($url, ['title' => 'Toán', 'duration_minutes' => '30', 'stage_type' => 'fixed', 'score_method' => 'proportional', 'converted_points' => '10', 'eliminatory_score' => '10'])
            ->assertUnprocessable()->assertJsonValidationErrors('eliminatory_score');

        // An elective stage by table needs quizzes of one total, and its last row within K × that total.
        $two = $this->quiz([$this->choiceQuestion(), $this->choiceQuestion()], ['title' => 'Đề hai câu']);
        $three = $this->quiz([$this->choiceQuestion(), $this->choiceQuestion(), $this->choiceQuestion()], ['title' => 'Đề ba câu']);
        $twoMore = $this->quiz([$this->choiceQuestion(), $this->choiceQuestion()], ['title' => 'Đề hai câu nữa']);
        $elective = $this->stage($exam, ['title' => 'Tự chọn', 'duration_minutes' => '30', 'stage_type' => 'elective', 'choose_count' => '1',
            'score_method' => 'table', 'score_table' => "0\t0\n1\t5\n3\t9"]);
        $this->ajax($url.'/'.$elective.'/quizzes', ['quiz_ids' => [$two, $three]])->assertCreated();
        $raw = $this->stage($exam, ['title' => 'Điểm gốc', 'duration_minutes' => '10', 'score_method' => 'raw', 'eliminatory_score' => '5']);
        $this->ajax($url.'/'.$raw.'/quizzes', ['quiz_ids' => [$twoMore]])->assertCreated();
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$exam.'/publish')->assertSessionHasErrors('publish');
        $errors = session('errors')->get('publish');
        $this->assertContains(__('lf.LF_assessment_composite_publish_error_table_totals', ['stage' => 'Tự chọn']), $errors);
        $this->assertContains(__('lf.LF_assessment_composite_publish_error_eliminatory', ['stage' => 'Điểm gốc', 'max' => '2']), $errors);

        $item = (int) DB::table('core_assessment_quiz_stage_items')->where('stage_id', $elective)->where('component_quiz_id', $three)->value('id');
        $this->actingAs($this->admin)->deleteJson(self::ADMIN.'/quizzes/'.$exam.'/stage-items/'.$item, [], self::AJAX)->assertOk();
        $other = $this->quiz([$this->choiceQuestion(), $this->choiceQuestion()], ['title' => 'Đề hai câu khác']);
        $this->ajax($url.'/'.$elective.'/quizzes', ['quiz_ids' => [$other]])->assertCreated();
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$exam.'/publish')->assertSessionHasErrors('publish');
        $this->assertContains(__('lf.LF_assessment_composite_publish_error_table_reach', ['stage' => 'Tự chọn', 'max' => '2']), session('errors')->get('publish'));

        // The edit form gives the table back; another stage offers it to copy; the Info tab gives the pass mark in points.
        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/'.$exam.'/stages/'.$elective.'/edit', self::AJAX)->assertOk()
            ->assertSee((string) \Illuminate\Support\Js::from([['from' => '0', 'score' => '0'], ['from' => '1', 'score' => '5'], ['from' => '3', 'score' => '9']]), false)
            ->assertSee('value="table"', false);
        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/'.$exam.'/stages/create', self::AJAX)->assertOk()
            ->assertSeeText(__('lf.LF_assessment_composite_score_table_copy'))->assertSee('· Tự chọn', false);
        // A teacher is offered only the tables of the exams they may edit.
        $own = $this->composite($this->teacher);
        $this->actingAs($this->teacher)->get(self::TEACHER.'/quizzes/'.$own.'/stages/create', self::AJAX)->assertOk()
            ->assertDontSeeText(__('lf.LF_assessment_composite_score_table_copy'))->assertDontSee('· Tự chọn', false);
        $this->ajax($url.'/'.$elective, ['_method' => 'PUT', 'title' => 'Tự chọn', 'duration_minutes' => '30', 'stage_type' => 'elective', 'choose_count' => '1',
            'score_method' => 'table', 'score_table' => "0\t0\n1\t5\n2\t9"])->assertOk();
        $this->ajax($url.'/'.$raw, ['_method' => 'PUT', 'title' => 'Điểm gốc', 'duration_minutes' => '10', 'stage_type' => 'fixed', 'score_method' => 'raw', 'eliminatory_score' => '1'])->assertOk();
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$exam.'/publish')->assertSessionHasNoErrors();
        // Average of 9 and 2 = 5,5; 70% of it = 3,85 → 3,75 by the rounding of 0,25.
        $this->assertSame('5.50', number_format((float) DB::table('core_assessment_quiz_versions')->where('quiz_id', $exam)->value('total_points'), 2, '.', ''));
        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/'.$exam)->assertOk()
            ->assertSeeText(__('lf.LF_assessment_composite_pass_points', ['points' => '3,75', 'max' => '5,5']))
            ->assertSeeText(__('lf.LF_assessment_composite_total_method_average'));
    }

    public function test_in_a_course_a_composite_failing_a_stage_does_not_pass_the_activity(): void
    {
        $first = $this->quiz([$this->choiceQuestion(), $this->choiceQuestion()], ['title' => 'Đề Toán']);
        $second = $this->quiz([$this->choiceQuestion(), $this->choiceQuestion()], ['title' => 'Đề Văn']);
        // Thi thử THPT: each subject out of 10, a subject at 1,0 or below fails the exam (điểm liệt).
        $exam = $this->publishedComposite([
            [['title' => 'Toán', 'duration_minutes' => '10', 'score_method' => 'proportional', 'converted_points' => '10', 'eliminatory_score' => '1'], [$first]],
            [['title' => 'Văn', 'duration_minutes' => '10', 'score_method' => 'proportional', 'converted_points' => '10', 'eliminatory_score' => '1'], [$second]],
        ], ['max_attempts' => '1', 'show_result_mode' => 'immediately']);
        $version = (int) DB::table('core_assessment_quizzes')->where('id', $exam)->value('current_version_id');
        [$product, $courseVersion, $lesson] = $this->course();
        $activity = DB::table('core_course_template_version_activities')->insertGetId([
            'customer_id' => $this->customerId, 'template_version_id' => $courseVersion, 'version_lesson_id' => $lesson,
            'source_template_activity_id' => 98002, 'title_snapshot' => 'Thi thử', 'activity_type' => 'quiz',
            'assessment_quiz_id_snapshot' => $exam, 'assessment_quiz_version_id_snapshot' => $version, 'completion_rule' => 'pass',
            'completion_threshold' => 40, 'sort_order' => 1, 'is_required' => true, 'unlock_rule_snapshot' => 'none', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $enrollment = $this->enroll($this->student, $product, $courseVersion);
        $attempt = $this->courseStart(self::SITE.'/my-courses/'.$enrollment.'/activities/'.$activity.'/attempts');
        $stages = DB::table('core_assessment_attempt_stages')->where('attempt_id', $attempt)->orderBy('stage_no')->get();
        // Toán 2 of 2 = 10, Văn 0 of 2 = 0: 50% is above the Activity's 40%, yet Văn is at the failing mark.
        $this->answerCorrect(DB::table('core_assessment_attempts')->where('attempt_stage_id', $stages[0]->id)->first(), 2);
        $this->answerCorrect(DB::table('core_assessment_attempts')->where('attempt_stage_id', $stages[1]->id)->first(), 0);
        $row = DB::table('core_assessment_attempts')->find($attempt);
        $this->assertSame(['graded', '50.00', 0], [$row->status, number_format((float) $row->score_percentage, 2, '.', ''), (int) $row->passed]);
        $progress = DB::table('core_course_activity_progress')->where('enrollment_id', $enrollment)->where('version_activity_id', $activity)->sole();
        $this->assertSame(['in_progress', 0], [$progress->status, (int) $progress->passed]);
        // Nor does it count for attendance (Tính vào điểm danh), which reads the attempts itself.
        $content = app(LiveClassAttendanceContent::class);
        $quizActivity = DB::table('core_course_template_version_activities')->find($activity);
        $this->assertNull($content->doneAt($this->customerId, $enrollment, $quizActivity));
        DB::table('core_assessment_attempt_stages')->where('attempt_id', $attempt)->update(['is_eliminated' => 0]);
        $this->assertNotNull($content->doneAt($this->customerId, $enrollment, $quizActivity));
        DB::table('core_assessment_attempt_stages')->where('id', $stages[1]->id)->update(['is_eliminated' => 1]);
        $this->actingAs($this->student)->get(self::SITE.'/assessments/attempts/'.$attempt.'/result')->assertOk()
            ->assertSee('data-exam-verdict="failed"', false)->assertSeeText(__('lf.LF_assessment_composite_result_eliminated', ['stages' => '2']));
    }

    /** Hands in a stage attempt of choice questions, the first $correct of them right. */
    private function answerCorrect(object $child, int $correct): void
    {
        $questions = DB::table('core_assessment_quiz_version_questions')->where('quiz_version_id', $child->quiz_version_id)->orderBy('id')->pluck('id');
        $this->actingAs($this->student)->post(self::SITE.'/assessments/attempts/'.$child->id.'/submit', ['answers' => $questions->mapWithKeys(fn ($id, $i) => [
            $id => ['present' => '1', 'option_keys' => [$i < $correct ? '2' : '1']],
        ])->all()])->assertRedirect();
    }

    private function publishedComposite(array $stages, array $settings = []): int
    {
        $exam = $this->composite($this->admin, $settings);
        foreach ($stages as [$stage, $quizzes]) {
            $this->ajax(self::ADMIN.'/quizzes/'.$exam.'/stages/'.$this->stage($exam, $stage).'/quizzes', ['quiz_ids' => $quizzes])->assertCreated();
        }
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$exam.'/publish')->assertSessionHasNoErrors();

        return $exam;
    }

    private function composite(?User $user = null, array $settings = []): int
    {
        $user ??= $this->admin;
        $base = $user->role === 'teacher' ? self::TEACHER : self::ADMIN;
        $this->actingAs($user)->postJson($base.'/quizzes', $this->compositePayload($settings), self::AJAX)->assertCreated();

        return (int) DB::table('core_assessment_quizzes')->max('id');
    }

    private function compositePayload(array $overrides = []): array
    {
        return $overrides + ['title' => 'Bài thi tổ hợp '.uniqid(), 'assessment_type' => 'exam', 'quiz_kind' => 'composite', 'max_attempts' => '1',
            'show_result_mode' => 'after_grading'];
    }

    private function stage(int $exam, array $data, ?User $user = null): int
    {
        $user ??= $this->admin;
        $base = $user->role === 'teacher' ? self::TEACHER : self::ADMIN;
        $this->actingAs($user)->postJson($base.'/quizzes/'.$exam.'/stages', $data + ['stage_type' => 'fixed'], self::AJAX)->assertCreated();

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

    /** @param  list<int>  $questionIds */
    private function quiz(array $questionIds, array $settings = [], ?User $user = null): int
    {
        $user ??= $this->admin;
        $base = $user->role === 'teacher' ? self::TEACHER : self::ADMIN;
        $this->actingAs($user)->postJson($base.'/quizzes', $settings + ['title' => 'Đề '.uniqid(), 'assessment_type' => 'exam', 'duration_minutes' => '60',
            'max_attempts' => '1', 'show_result_mode' => 'after_grading'], self::AJAX)->assertCreated();
        $quiz = (int) DB::table('core_assessment_quizzes')->max('id');
        if ($user->role === 'teacher') {
            DB::table('core_assessment_questions')->whereIn('id', $questionIds)->update(['created_by' => $user->id]);
        }
        $section = (int) DB::table('core_assessment_quiz_sections')->where('quiz_id', $quiz)->value('id');
        $this->actingAs($user)->postJson($base.'/quizzes/'.$quiz.'/questions', ['quiz_section_id' => $section, 'question_ids' => $questionIds], self::AJAX)->assertCreated();
        $this->actingAs($user)->post($base.'/quizzes/'.$quiz.'/publish')->assertSessionHasNoErrors();

        return $quiz;
    }

    private function register(int $quizId, ?User $student = null): int
    {
        $this->ajax(self::ADMIN.'/assignments', $this->closingFor($quizId) + ['quiz_id' => $quizId, 'target_type' => 'students', 'student_ids' => [($student ?? $this->student)->id]])->assertCreated();

        return (int) DB::table('core_assessment_quiz_registrations')->max('id');
    }

    private function startAsStudent(int $registrationId, ?User $student = null): int
    {
        $this->actingAs($student ?? $this->student)->post(self::SITE.'/assessments/registrations/'.$registrationId.'/start')->assertRedirect();

        return (int) DB::table('core_assessment_attempts')->where('quiz_registration_id', $registrationId)->max('id');
    }

    private function courseStart(string $url): int
    {
        $response = $this->actingAs($this->student)->post($url)->assertRedirect();
        $this->assertMatchesRegularExpression('#/assessments/attempts/(\d+)$#', $response->headers->get('Location'));

        return (int) preg_replace('#^.*/assessments/attempts/(\d+)$#', '$1', $response->headers->get('Location'));
    }

    /** Hands in the only question of a stage attempt. */
    private function answerStage(object $child, array $answer): void
    {
        $question = (int) DB::table('core_assessment_quiz_version_questions')->where('quiz_version_id', $child->quiz_version_id)->value('id');
        $this->actingAs($this->student)->post(self::SITE.'/assessments/attempts/'.$child->id.'/submit', ['answers' => [
            $question => ['present' => '1'] + $answer,
        ]])->assertRedirect();
    }

    /** @return array{0: int, 1: int, 2: int, 3: int} product, template version, version lesson, template */
    private function course(): array
    {
        $product = DB::table('core_course_products')->insertGetId([
            'customer_id' => $this->customerId, 'product_code' => 'P-'.uniqid(), 'product_type' => 'single_course',
            'title' => 'Khóa luyện thi', 'slug' => 'p-'.uniqid(), 'thumbnail_type' => 'image', 'price' => 0, 'currency' => 'VND',
            'enrollment_type' => 'paid', 'enrollment_count' => 0, 'is_certificate_enabled' => false, 'is_refundable' => false,
            'show_enrollment_count' => true, 'is_featured' => false, 'sort_order' => 0, 'visibility' => 'public',
            'status' => 'active', 'published_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $template = DB::table('core_course_templates')->insertGetId([
            'course_type' => 'self_paced', 'customer_id' => $this->customerId, 'title' => 'Khóa luyện thi',
            'estimated_minutes_per_lesson' => 0, 'lesson_count' => 0, 'working_revision' => 1,
            'status' => 'active', 'created_by' => $this->admin->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $version = DB::table('core_course_template_versions')->insertGetId([
            'course_type_snapshot' => 'self_paced', 'customer_id' => $this->customerId, 'template_id' => $template,
            'version_number' => 1, 'version_code' => 'V-'.$template, 'is_current' => true,
            'title_snapshot' => 'Khóa luyện thi', 'estimated_minutes_per_lesson_snapshot' => 0, 'lesson_count_snapshot' => 1,
            'source_working_revision' => 1, 'status' => 'published', 'published_at' => now(), 'published_by' => $this->admin->id,
            'source_template_updated_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $lesson = DB::table('core_course_template_version_lessons')->insertGetId([
            'customer_id' => $this->customerId, 'template_version_id' => $version, 'source_template_lesson_id' => 90001,
            'title_snapshot' => 'Bài thi', 'sort_order' => 1, 'unlock_rule_snapshot' => 'none', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$product, $version, $lesson, $template];
    }

    private function enroll(User $student, int $product, int $version): int
    {
        return DB::table('core_course_enrollments')->insertGetId([
            'customer_id' => $this->customerId, 'product_id' => $product, 'version_id' => $version,
            'student_id' => $student->id, 'source' => 'admin', 'enrolled_at' => now(), 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function createUser(string $role): User
    {
        return User::forceCreate([
            'customer_id' => $this->customerId, 'name' => ucfirst($role).' '.uniqid(), 'email' => $role.'-'.uniqid().'@example.test',
            'password' => Hash::make('password123'), 'role' => $role, 'status' => 'active', 'email_verified_at' => now(),
        ]);
    }
}
