<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use App\Services\Assessment\AssessmentAttemptService;
use App\Services\Assessment\AssessmentStatisticsService;
use App\Support\Notifications\NotificationTypes;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Sửa đáp án sau khi đã thi (ADR-0036 Amendment 1.8, D9.6; core_assessment_version_question_corrections): "Đổi đáp án
 * đúng" and "Cho điểm tất cả" on a frozen question, every finished attempt graded again with its history, the version
 * left as it was.
 */
class AssessmentKeyCorrectionTest extends TestCase
{
    use AssignsQuizzes, RefreshDatabase;

    private const ADMIN = 'https://tenant-a.localhost/admin/assessments';

    private const TEACHER = 'https://tenant-a.localhost/teacher/assessments';

    private const SITE = 'https://tenant-a.localhost';

    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];

    private const CORRECTIONS = 'core_assessment_version_question_corrections';

    private int $customerId;

    private User $admin;

    private User $teacher;

    private User $an;

    private User $binh;

    private AssessmentAttemptService $attempts;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'https://localhost', 'app.base_domain' => 'localhost', 'app.tenant_scheme' => 'https']);
        $this->customerId = DB::table('saas_customers')->insertGetId([
            'name' => 'tenant-a', 'slug' => 'tenant-a', 'subdomain' => 'tenant-a', 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->admin = $this->createUser('customer_admin');
        $this->teacher = $this->createUser('teacher');
        $this->an = $this->createUser('student', 'Học viên An');
        $this->binh = $this->createUser('student', 'Học viên Bình');
        $this->attempts = app(AssessmentAttemptService::class);
    }

    public function test_changing_the_right_answer_grades_every_finished_attempt_again_and_keeps_the_version(): void
    {
        // Marked B by mistake; the right answer is A. An chose A, Bình chose B.
        $question = $this->question(['question_type' => 'single_choice', 'prompt' => 'Câu 17', 'options' => [['text' => 'A', 'correct' => 0], ['text' => 'B', 'correct' => 1]]]);
        $other = $this->question(['question_type' => 'single_choice', 'prompt' => 'Câu khác', 'options' => [['text' => 'X', 'correct' => 1], ['text' => 'Y', 'correct' => 0]]]);
        $quiz = $this->quiz([$question, $other], ['pass_score_percentage' => '100']);
        $vq = $this->versionQuestion($question);
        $answer = fn (object $attempt) => DB::table('core_assessment_answers')->where('attempt_id', $attempt->id)->where('quiz_version_question_id', $vq->id)->first();
        $an = $this->sit($quiz, $this->an, [$question => ['option_keys' => [1]], $other => ['option_keys' => [1]]]);
        $binh = $this->sit($quiz, $this->binh, [$question => ['option_keys' => [2]], $other => ['option_keys' => [1]]]);
        $this->assertSame([['1.00', false], ['2.00', true]], [$this->state($an), $this->state($binh)]);
        $frozen = $vq->correct_answer_snapshot;

        // The popup: the frozen choices, the one in force ticked.
        $this->actingAs($this->admin)->get(self::ADMIN.'/results/corrections/'.$vq->id, self::AJAX)->assertOk()
            ->assertSeeText(__('lf.LF_assessment_correction_kind_answer_key'))->assertSeeText(__('lf.LF_assessment_correction_in_force'))
            ->assertSee('name="option_keys[]" value="2"', false);
        $correct = fn (array $data) => $this->actingAs($this->admin)->postJson(self::ADMIN.'/results/corrections/'.$vq->id, $data, self::AJAX);

        // A reason is asked for; the key in force again or a choice that is not on the paper changes nothing.
        $correct(['correction_type' => 'answer_key', 'option_keys' => [1]])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $correct(['correction_type' => 'answer_key', 'option_keys' => [2], 'reason' => 'Thử lại đáp án cũ'])->assertUnprocessable()->assertJsonValidationErrors('answer');
        $correct(['correction_type' => 'answer_key', 'option_keys' => [9], 'reason' => 'Lựa chọn không có'])->assertUnprocessable()->assertJsonValidationErrors('answer');
        $correct(['correction_type' => 'answer_key', 'option_keys' => [1, 2], 'reason' => 'Hai đáp án cho câu một đáp án'])->assertUnprocessable()->assertJsonValidationErrors('answer');
        $this->assertSame(0, DB::table(self::CORRECTIONS)->count());

        $correct(['correction_type' => 'answer_key', 'option_keys' => [1], 'reason' => 'Đánh nhầm đáp án B, đáp án đúng là A'])->assertCreated()
            ->assertJson(['message' => trans_choice('lf.LF_assessment_correction_done', 2, ['count' => 2])]);

        // Both graded again: totals and đạt / không đạt follow; the old score opens the history, the new one closes it.
        $this->assertSame([['2.00', true], ['1.00', false]], [$this->state($an), $this->state($binh)]);
        $this->assertSame([true, false], [(bool) $answer($an)->is_correct, (bool) $answer($binh)->is_correct]);
        $correction = DB::table(self::CORRECTIONS)->first();
        $this->assertSame(['answer_key', '{"option_keys":[1]}', 1, 2, 0, (int) $this->admin->id],
            [$correction->correction_type, $correction->correct_answer, (int) $correction->is_current, (int) $correction->changed_count, (int) $correction->kept_count, (int) $correction->created_by]);
        $this->assertNotNull($correction->applied_at);
        $this->assertSame([['system_auto', null, null, '0.00', 0], ['key_correction', (int) $this->admin->id, (int) $correction->id, '1.00', 1]],
            DB::table('core_assessment_gradings')->where('answer_id', $answer($an)->id)->orderBy('id')->get()
                ->map(fn ($g) => [$g->grading_type, $g->grader_user_id === null ? null : (int) $g->grader_user_id, $g->correction_id === null ? null : (int) $g->correction_id, $this->dec($g->score), (int) $g->is_current])->all());
        // The version itself is as it was frozen.
        $this->assertSame($frozen, DB::table('core_assessment_quiz_version_questions')->where('id', $vq->id)->value('correct_answer_snapshot'));

        // Each student is told once; they see the new score, the corrected key and that it was corrected, not why.
        $this->assertSame(2, DB::table('notification_inbox')->where('type', NotificationTypes::SCORE_UPDATED)->count());
        $row = DB::table('notification_inbox')->where('user_id', $this->an->id)->first();
        $this->assertStringEndsWith('/assessments/attempts/'.$an->id.'/result', NotificationTypes::url($row));
        $this->actingAs($this->an)->get(self::SITE.'/assessments/attempts/'.$an->id.'/result')->assertOk()
            ->assertSeeText('2 / 2')->assertSee('data-key-corrected', false)->assertDontSeeText('Đánh nhầm đáp án B');
        // Staff see the note with its reason, on the attempt and in Thống kê.
        $this->actingAs($this->admin)->get(self::ADMIN.'/results/'.$binh->id)->assertOk()
            ->assertSee('data-key-correction="answer_key"', false)->assertSeeText('Đánh nhầm đáp án B')
            ->assertSee('/results/corrections/'.$vq->id, false)->assertSee('data-ui-dialog-form', false);
        // Both pages hold the dialog the form opens in.
        $this->actingAs($this->admin)->get(self::ADMIN.'/results/statistics?quiz_id='.$quiz)->assertOk()
            ->assertSee('data-key-corrected', false)->assertSee('/results/corrections/'.$vq->id, false)
            ->assertSee('<dialog class="ui-modal" data-columns="3" aria-labelledby="assessment-correction-title" data-ui-dialog-form', false);
        $rows = app(AssessmentStatisticsService::class)->forQuiz($this->customerId, $this->admin, $quiz)['questions']->keyBy('question_id');
        $this->assertSame([50.0, true, (int) $vq->id], [$rows[$question]['rate'], $rows[$question]['corrected'], $rows[$question]['correctable']]);

        // Grading again is safe to repeat: nothing more changes.
        DB::table(self::CORRECTIONS)->update(['applied_at' => null]);
        $this->artisan('assessment:apply-key-corrections')->assertSuccessful();
        $this->assertSame(4, DB::table('core_assessment_gradings')->count());
        $this->assertNotNull(DB::table(self::CORRECTIONS)->value('applied_at'));
        $this->assertSame(2, DB::table('notification_inbox')->where('type', NotificationTypes::SCORE_UPDATED)->count());

        // An attempt handed in afterwards is graded by the key in force at once, with no correction grading.
        $again = $this->sit($quiz, $this->an, [$question => ['option_keys' => [1]], $other => ['option_keys' => [2]]], false);
        $this->assertSame(['1.00', true], [$this->state($again)[0], (bool) $answer($again)->is_correct]);
        $this->assertSame(0, DB::table('core_assessment_gradings')->where('attempt_id', $again->id)->count());

        // Back to the frozen key: one more correction, the first one kept as history.
        $correct(['correction_type' => 'answer_key', 'option_keys' => [2], 'reason' => 'Sửa nhầm, quay về đáp án B'])->assertCreated();
        $this->assertSame([[0, 'answer_key'], [1, 'answer_key']], DB::table(self::CORRECTIONS)->orderBy('id')->get()->map(fn ($c) => [(int) $c->is_current, $c->correction_type])->all());
        $this->assertSame([['1.00', false], ['2.00', true]], [$this->state($an), $this->state($binh)]);
        $this->assertSame(3, DB::table('core_assessment_gradings')->where('answer_id', $answer($an)->id)->count());
    }

    /** Kiểm tra (D10.5) graded the answer already, and its submit keeps that score: the correction reaches it while open. */
    public function test_a_checked_answer_of_an_open_practice_attempt_follows_the_corrected_key(): void
    {
        $question = $this->question(['question_type' => 'single_choice', 'prompt' => 'Câu đã kiểm tra', 'options' => [['text' => 'A', 'correct' => 0], ['text' => 'B', 'correct' => 1]]]);
        $quiz = $this->quiz([$question], ['assessment_type' => 'practice', 'max_attempts' => '']);
        $vq = $this->versionQuestion($question);
        $this->assignQuiz($this->admin, $quiz, [$this->an, $this->binh])->assertCreated();
        TenantContext::set(DB::table('saas_customers')->find($this->customerId));
        $open = function (User $student) use ($quiz): object {
            $registration = (int) DB::table('core_assessment_quiz_registrations')->where('quiz_id', $quiz)->where('student_id', $student->id)->value('id');

            return $this->attempts->start($this->customerId, $registration);
        };
        // An checked A; Bình chose A without checking it.
        [$checked, $unchecked] = [$open($this->an), $open($this->binh)];
        $this->actingAs($this->an)->postJson(self::SITE.'/assessments/attempts/'.$checked->id.'/check', ['question' => $vq->id, 'option_keys' => [1]], self::AJAX)->assertOk();
        $this->attempts->saveAnswer($this->customerId, $unchecked->id, (int) $vq->id, ['option_keys' => [1]]);
        $answer = fn (object $attempt) => DB::table('core_assessment_answers')->where('attempt_id', $attempt->id)->first();
        $this->assertSame([0.0, false], [(float) $answer($checked)->score, (bool) $answer($checked)->is_correct]);

        $this->actingAs($this->admin)->postJson(self::ADMIN.'/results/corrections/'.$vq->id, ['correction_type' => 'answer_key', 'option_keys' => [1],
            'reason' => 'Đáp án đúng là A'], self::AJAX)->assertCreated();
        $this->assertSame([1.0, true, 'not_required'], [(float) $answer($checked)->score, (bool) $answer($checked)->is_correct, $answer($checked)->grading_status]);
        $this->assertNull($answer($unchecked)->score, 'graded at submit');
        $this->assertSame([0, 0], [DB::table('core_assessment_gradings')->count(), DB::table('notification_inbox')->where('type', NotificationTypes::SCORE_UPDATED)->count()]);

        foreach ([$checked, $unchecked] as $attempt) {
            $this->attempts->submit($this->customerId, $attempt->id);
            $this->assertSame('1.00', $this->state($attempt)[0]);
        }
    }

    public function test_everyone_gets_the_points_and_a_score_set_by_hand_is_kept(): void
    {
        $match = $this->question(['question_type' => 'matching', 'prompt' => 'Nối', 'scoring_method' => 'all_or_nothing', 'pairs' => [['left' => 'L1', 'right' => 'R1'], ['left' => 'L2', 'right' => 'R2']]]);
        $short = $this->question(['question_type' => 'short_answer', 'prompt' => 'Thủ đô', 'accepted_answers' => ['Hà Nội']]);
        $essay = $this->question(['question_type' => 'essay', 'prompt' => 'Viết']);
        $quiz = $this->quiz([$match, $short, $essay]);
        [$vqMatch, $vqShort, $vqEssay] = [$this->versionQuestion($match), $this->versionQuestion($short), $this->versionQuestion($essay)];
        // An leaves Nối cặp blank and types the name without accents; Bình too, and the teacher gave Bình half by hand.
        $an = $this->sit($quiz, $this->an, [$short => ['text' => 'Ha Noi']]);
        $binh = $this->sit($quiz, $this->binh, [$short => ['text' => 'ha noi']]);
        $binhShort = DB::table('core_assessment_answers')->where('attempt_id', $binh->id)->where('quiz_version_question_id', $vqShort->id)->value('id');
        $this->actingAs($this->admin)->post(self::ADMIN.'/results/'.$binh->id.'/answers/'.$binhShort.'/grade', ['score' => '0.5', 'feedback' => 'Thiếu dấu'])->assertSessionHasNoErrors();
        $score = fn (object $attempt, object $vq) => $this->dec(DB::table('core_assessment_answers')->where('attempt_id', $attempt->id)->where('quiz_version_question_id', $vq->id)->value('score'));

        // Nối cặp takes "Cho điểm tất cả" only; a question graded by hand takes no correction at all.
        $this->actingAs($this->admin)->get(self::ADMIN.'/results/corrections/'.$vqMatch->id, self::AJAX)->assertOk()
            ->assertSeeText(__('lf.LF_assessment_correction_full_credit_only'))->assertDontSee('value="answer_key"', false);
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/results/corrections/'.$vqMatch->id, ['correction_type' => 'answer_key', 'reason' => 'Không có form đáp án'], self::AJAX)
            ->assertUnprocessable()->assertJsonValidationErrors('answer');
        $this->actingAs($this->admin)->get(self::ADMIN.'/results/corrections/'.$vqEssay->id, self::AJAX)->assertNotFound();

        $this->actingAs($this->admin)->postJson(self::ADMIN.'/results/corrections/'.$vqMatch->id, ['correction_type' => 'full_credit', 'reason' => 'Đề thiếu dữ kiện'], self::AJAX)->assertCreated();
        $this->assertSame(['1.00', '1.00'], [$score($an, $vqMatch), $score($binh, $vqMatch)]);
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/results/corrections/'.$vqMatch->id, ['correction_type' => 'full_credit', 'reason' => 'Cho điểm lần nữa'], self::AJAX)
            ->assertUnprocessable()->assertJsonValidationErrors('correction_type');

        // More accepted answers, none taken away: An turns right; Bình keeps the half the teacher gave.
        $this->actingAs($this->admin)->get(self::ADMIN.'/results/corrections/'.$vqShort->id, self::AJAX)->assertOk()
            ->assertSeeText(__('lf.LF_assessment_correction_accepted_now', ['answers' => 'Hà Nội']))
            ->assertSeeText(trans_choice('lf.LF_assessment_correction_kept', 1, ['count' => 1]));
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/results/corrections/'.$vqShort->id, ['correction_type' => 'answer_key', 'extra_answers' => "Hà Nội\n", 'reason' => 'Không có gì mới'], self::AJAX)
            ->assertUnprocessable()->assertJsonValidationErrors('answer');
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/results/corrections/'.$vqShort->id, ['correction_type' => 'answer_key', 'extra_answers' => "Ha Noi\nHanoi", 'reason' => 'Chấp nhận viết không dấu'], self::AJAX)->assertCreated();
        $correction = DB::table(self::CORRECTIONS)->where('quiz_version_question_id', $vqShort->id)->first();
        $this->assertSame(['{"accepted":["Hà Nội","Ha Noi","Hanoi"]}', 1, 1], [$correction->correct_answer, (int) $correction->changed_count, (int) $correction->kept_count]);
        $this->assertSame(['1.00', '0.50'], [$score($an, $vqShort), $score($binh, $vqShort)]);
        $this->assertSame('teacher', DB::table('core_assessment_gradings')->where('answer_id', $binhShort)->where('is_current', true)->value('grading_type'));
        // The essay still waits: the totals are sums of what is graded.
        $this->assertSame(['2.00', '1.50'], [$this->state($an)[0], $this->state($binh)[0]]);

        // "Cho điểm tất cả" over the corrected key, then ended with that key as it is: the correction is not lost.
        // Saved, the page it was opened from loads again with the scores graded again.
        $this->actingAs($this->admin)->from(self::ADMIN.'/results/'.$an->id)
            ->postJson(self::ADMIN.'/results/corrections/'.$vqShort->id, ['correction_type' => 'full_credit', 'reason' => 'Tạm cho điểm'], self::AJAX)
            ->assertCreated()->assertJson(['redirect' => self::ADMIN.'/results/'.$an->id]);
        $this->actingAs($this->admin)->get(self::ADMIN.'/results/corrections/'.$vqShort->id, self::AJAX)->assertOk()
            ->assertSeeText(__('lf.LF_assessment_correction_accepted_now', ['answers' => 'Hà Nội / Ha Noi / Hanoi']));
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/results/corrections/'.$vqShort->id, ['correction_type' => 'answer_key', 'extra_answers' => '', 'reason' => 'Thôi cho điểm'], self::AJAX)->assertCreated();
        $this->assertSame('{"accepted":["Hà Nội","Ha Noi","Hanoi"]}', DB::table(self::CORRECTIONS)->where('quiz_version_question_id', $vqShort->id)->where('is_current', true)->value('correct_answer'));
        $this->assertSame('1.00', $score($an, $vqShort));
        // Not under "Cho điểm tất cả", the same key changes nothing.
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/results/corrections/'.$vqShort->id, ['correction_type' => 'answer_key', 'extra_answers' => '', 'reason' => 'Lần nữa'], self::AJAX)
            ->assertUnprocessable()->assertJsonValidationErrors('answer');
    }

    public function test_only_an_admin_or_the_author_corrects_and_only_in_their_tenant(): void
    {
        $question = $this->question(['question_type' => 'true_false', 'prompt' => 'Nhận định', 'statements' => [['text' => 'Ý 1', 'answer' => 'true'], ['text' => 'Ý 2', 'answer' => 'false']]]);
        $quiz = $this->quiz([$question]);
        $vq = $this->versionQuestion($question);
        $attempt = $this->sit($quiz, $this->an, [$question => ['response' => ['1' => 'true', '2' => 'true']]]);
        $data = ['correction_type' => 'answer_key', 'statements' => ['1' => 'true', '2' => 'true'], 'reason' => 'Ý 2 thật ra đúng'];

        // A teacher who did not write the quiz, a student and another tenant reach nothing.
        $this->teachingCohort($this->teacher, [$this->an]);
        $this->actingAs($this->teacher)->get(self::TEACHER.'/results/corrections/'.$vq->id, self::AJAX)->assertNotFound();
        $this->actingAs($this->teacher)->postJson(self::TEACHER.'/results/corrections/'.$vq->id, $data, self::AJAX)->assertNotFound();
        $this->actingAs($this->an)->postJson(self::ADMIN.'/results/corrections/'.$vq->id, $data, self::AJAX)->assertForbidden();
        $otherTenant = DB::table('saas_customers')->insertGetId(['name' => 'tenant-b', 'slug' => 'tenant-b', 'subdomain' => 'tenant-b', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $outsider = User::forceCreate(['customer_id' => $otherTenant, 'name' => 'Admin B', 'email' => 'admin-b@example.test', 'password' => Hash::make('password123'), 'role' => 'customer_admin', 'status' => 'active', 'email_verified_at' => now()]);
        $this->actingAs($outsider)->postJson('https://tenant-b.localhost/admin/assessments/results/corrections/'.$vq->id, $data, self::AJAX)->assertNotFound();
        $this->assertSame(0, DB::table(self::CORRECTIONS)->count());

        // Every statement needs its answer; then the half right answer is all right.
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/results/corrections/'.$vq->id, ['statements' => ['1' => 'true']] + $data, self::AJAX)
            ->assertUnprocessable()->assertJsonValidationErrors('answer');
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/results/corrections/'.$vq->id, $data, self::AJAX)->assertCreated();
        $this->assertSame(['1.00', null], $this->state($attempt));
        $this->assertSame('{"statements":{"1":true,"2":true}}', DB::table(self::CORRECTIONS)->value('correct_answer'));

        // The author of a quiz corrects it from the teacher area.
        $mine = $this->question(['question_type' => 'single_choice', 'prompt' => 'Của giáo viên', 'options' => [['text' => 'A', 'correct' => 1], ['text' => 'B', 'correct' => 0]]], $this->teacher);
        $own = $this->quiz([$mine], [], $this->teacher);
        $sat = $this->sit($own, $this->an, [$mine => ['option_keys' => [2]]], true, $this->teacher);
        $this->actingAs($this->teacher)->postJson(self::TEACHER.'/results/corrections/'.$this->versionQuestion($mine)->id,
            ['correction_type' => 'full_credit', 'reason' => 'Câu hỏi mơ hồ'], self::AJAX)->assertCreated();
        $this->assertSame(['1.00', null], $this->state($sat));
    }

    // ---- fixtures ----

    /** @return array{0: string, 1: bool|null} the attempt's score and đạt / không đạt */
    private function state(object $attempt): array
    {
        $row = DB::table('core_assessment_attempts')->find($attempt->id);

        return [$this->dec($row->score), $row->passed === null ? null : (bool) $row->passed];
    }

    /** A DECIMAL as MariaDB returns it (SQLite drops the scale). */
    private function dec(mixed $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }

    private function question(array $payload, ?User $author = null): int
    {
        $author ??= $this->admin;
        $base = $author->role === 'customer_admin' ? self::ADMIN : self::TEACHER;
        $this->actingAs($author)->postJson($base.'/questions', $payload + ['scoring_method' => 'all_or_nothing', 'status' => 'published', 'default_points' => '1'], self::AJAX)->assertCreated();

        return (int) DB::table('core_assessment_questions')->max('id');
    }

    /** A published Bài tập with three attempts that shows answers at once. */
    private function quiz(array $questionIds, array $settings = [], ?User $author = null): int
    {
        $author ??= $this->admin;
        $base = $author->role === 'customer_admin' ? self::ADMIN : self::TEACHER;
        $this->actingAs($author)->postJson($base.'/quizzes', $settings + [
            'title' => 'Đề sửa đáp án '.uniqid(), 'assessment_type' => 'exercise', 'max_attempts' => '3', 'show_result_mode' => 'immediately',
        ], self::AJAX)->assertCreated();
        $quiz = (int) DB::table('core_assessment_quizzes')->max('id');
        $section = (int) DB::table('core_assessment_quiz_sections')->where('quiz_id', $quiz)->value('id');
        $this->actingAs($author)->postJson($base.'/quizzes/'.$quiz.'/questions', ['quiz_section_id' => $section, 'question_ids' => $questionIds], self::AJAX)->assertCreated();
        $this->actingAs($author)->post($base.'/quizzes/'.$quiz.'/publish')->assertSessionHasNoErrors();

        return $quiz;
    }

    private function versionQuestion(int $questionId): object
    {
        return DB::table('core_assessment_quiz_version_questions')->where('question_id', $questionId)->orderByDesc('id')->first();
    }

    /**
     * The student takes the quiz and hands it in with these answers (source question id => answer).
     *
     * @param  array<int, array<string, mixed>>  $answers
     */
    private function sit(int $quizId, User $student, array $answers, bool $give = true, ?User $giver = null): object
    {
        if ($give) {
            $this->assignQuiz($giver ?? $this->admin, $quizId, [$student])->assertCreated();
        }
        TenantContext::set(DB::table('saas_customers')->find($this->customerId));
        $registration = (int) DB::table('core_assessment_quiz_registrations')->where('quiz_id', $quizId)->where('student_id', $student->id)->max('id');
        $attempt = $this->attempts->start($this->customerId, $registration);
        foreach ($answers as $questionId => $answer) {
            $this->attempts->saveAnswer($this->customerId, $attempt->id, (int) $this->versionQuestion($questionId)->id, $answer);
        }

        return $this->attempts->submit($this->customerId, $attempt->id);
    }

    private function createUser(string $role, ?string $name = null): User
    {
        return User::forceCreate([
            'customer_id' => $this->customerId, 'name' => $name ?? ucfirst($role).' '.uniqid(), 'email' => $role.'-'.uniqid().'@example.test',
            'password' => Hash::make('password123'), 'role' => $role, 'status' => 'active', 'email_verified_at' => now(),
        ]);
    }
}
