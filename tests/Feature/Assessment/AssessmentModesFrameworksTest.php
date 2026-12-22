<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use App\Services\Assessment\AnswerLength;
use App\Services\Assessment\AssessmentAttemptService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Đợt 3 of ADR-0036 (D3, D10, D11): ba chế độ, kiểm tra từng câu khi Luyện tập, số lần nghe, lời thoại, giới hạn
 * độ dài và ghi âm, chỉ tiêu phần, nhân bản đề; and the forms that always show every option (Amendment 1.16).
 */
class AssessmentModesFrameworksTest extends TestCase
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

        config(['app.url' => 'https://localhost', 'app.base_domain' => 'localhost', 'app.tenant_scheme' => 'https', 'media.disk' => 'media_local']);
        Storage::fake('media_local');
        $this->customerId = DB::table('saas_customers')->insertGetId([
            'name' => 'tenant-a', 'slug' => 'tenant-a', 'subdomain' => 'tenant-a', 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->admin = $this->createUser('customer_admin');
        $this->teacher = $this->createUser('teacher');
        $this->student = $this->createUser('student');
    }

    public function test_modes_carry_their_rules_and_practice_allows_any_number_of_attempts(): void
    {
        // Đề thi always has a time limit, at saving and at publishing.
        $this->adminJson(self::ADMIN.'/quizzes', $this->quizPayload(['assessment_type' => 'exam', 'duration_minutes' => '']))
            ->assertUnprocessable()->assertJsonValidationErrors('duration_minutes');

        $quiz = $this->quiz([$this->choiceQuestion()], ['assessment_type' => 'practice', 'max_attempts' => '', 'show_result_mode' => 'immediately']);
        $row = DB::table('core_assessment_quizzes')->find($quiz);
        $version = DB::table('core_assessment_quiz_versions')->where('quiz_id', $quiz)->first();
        $this->assertSame(['practice', null, null], [$row->assessment_type, $row->max_attempts, $version->max_attempts]);

        // Unlimited: a fourth attempt starts like the first.
        $registration = $this->register($quiz);
        $attempts = app(AssessmentAttemptService::class);
        TenantContext::set(DB::table('saas_customers')->find($this->customerId));
        foreach (range(1, 4) as $i) {
            $attempt = $attempts->start($this->customerId, $registration);
            $attempts->submit($this->customerId, (int) $attempt->id);
        }
        $this->assertSame(4, DB::table('core_assessment_attempts')->where('quiz_registration_id', $registration)->count());
        $this->actingAs($this->student)->get(self::SITE.'/my-courses?tab=exams')->assertOk()->assertSeeText(__('lf.LF_assessment_quiz_type_practice'));
    }

    public function test_practice_checks_a_question_once_and_submit_keeps_that_grade(): void
    {
        $choice = $this->choiceQuestion();
        $essay = $this->question(['question_type' => 'essay', 'prompt' => 'Viết đoạn văn', 'default_points' => '4']);
        $quiz = $this->quiz([$choice, $essay], ['assessment_type' => 'practice', 'max_attempts' => '', 'show_result_mode' => 'immediately']);
        $attempt = $this->startAsStudent($this->register($quiz));
        $vq = $this->versionQuestions($quiz);
        $check = self::SITE.'/assessments/attempts/'.$attempt.'/check';

        // Nothing chosen, nothing written: refused.
        $this->actingAs($this->student)->postJson($check, ['question' => $vq['single_choice']], self::AJAX)
            ->assertUnprocessable()->assertJsonValidationErrors('question');
        $this->actingAs($this->student)->postJson($check, ['question' => $vq['essay'], 'text' => '  '], self::AJAX)
            ->assertUnprocessable()->assertJsonValidationErrors('question');

        // Luyện tập shows no points (Amendment 1.25): not on the paper, not on a checked question.
        $fourPoints = __('lf.LF_assessment_learner_fact_points', ['points' => '4']);
        // A choice is marked by its letter box (rà UI 2026-12-15).
        $this->actingAs($this->student)->get(self::SITE.'/assessments/attempts/'.$attempt)->assertOk()->assertDontSeeText($fourPoints)
            ->assertSee('class="lf-exam-option lf-exam-option--pick"', false)->assertSee('class="lf-exam-legend"', false);

        // The wrong choice, checked: graded at once, then locked; right or wrong only.
        $checked = $this->actingAs($this->student)->postJson($check, ['question' => $vq['single_choice'], 'option_keys' => [1]], self::AJAX)
            ->assertOk()->assertJsonStructure(['html'])->assertJsonPath('verdict', 'wrong')->json('html');
        // Its box in the question list says how it went (rà UI 2026-12-15); a Trắc nghiệm card names no type.
        $paper = $this->actingAs($this->student)->get(self::SITE.'/assessments/attempts/'.$attempt)->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#class="lf-exam-nav__item is-answered is-wrong" data-nav="'.$vq['single_choice'].'"#', $paper);
        $this->assertStringNotContainsString('lf-exam-question__meta">'.__('lf.LF_assessment_question_type_single_choice'), $paper);
        $this->assertStringContainsString('lf-exam-question__meta">'.__('lf.LF_assessment_question_type_essay'), $paper);
        $this->assertStringNotContainsString('data-to-top', $paper);
        $this->assertStringContainsString(__('lf.LF_assessment_learner_check_wrong'), $checked);
        $this->assertStringNotContainsString(' / ', strip_tags($checked));
        $answer = DB::table('core_assessment_answers')->where('attempt_id', $attempt)->where('quiz_version_question_id', $vq['single_choice'])->first();
        $this->assertNotNull($answer->checked_at);
        $this->assertSame([0, '0.00'], [(int) $answer->is_correct, number_format((float) $answer->score, 2, '.', '')]);
        $this->actingAs($this->student)->postJson($check, ['question' => $vq['single_choice'], 'option_keys' => [2]], self::AJAX)
            ->assertUnprocessable();
        $this->actingAs($this->student)->postJson(self::SITE.'/assessments/attempts/'.$attempt.'/answers', ['question' => $vq['single_choice'], 'option_keys' => [2]], self::AJAX)
            ->assertOk();
        $this->assertSame('[1]', DB::table('core_assessment_answers')->where('id', $answer->id)->value('selected_option_keys'));

        // Submit sends the other choice again: the checked grade stays.
        $this->actingAs($this->student)->post(self::SITE.'/assessments/attempts/'.$attempt.'/submit', ['answers' => [
            $vq['single_choice'] => ['present' => '1', 'option_keys' => ['2']],
        ]])->assertRedirect();
        $this->assertSame('[1]', DB::table('core_assessment_answers')->where('id', $answer->id)->value('selected_option_keys'));
        $this->assertSame(0, (int) DB::table('core_assessment_answers')->where('id', $answer->id)->value('is_correct'));

        // The result and the list say right or wrong, never a score.
        $this->actingAs($this->student)->get(self::SITE.'/assessments/attempts/'.$attempt.'/result')->assertOk()
            ->assertDontSee('lf-exam-score', false)->assertSeeText(__('lf.LF_assessment_learner_check_wrong'))
            ->assertDontSeeText('0 / ')->assertDontSeeText(__('lf.LF_assessment_learner_result_after_grading'));
        // Each question at a glance, a box per question to jump to it (rà UI 2026-12-15); the way back stays beside Làm lại.
        $result = $this->actingAs($this->student)->get(self::SITE.'/assessments/attempts/'.$attempt.'/result')->assertOk()->getContent();
        $this->assertStringContainsString(__('lf.LF_assessment_result_summary_wrong', ['count' => '<strong>1</strong>']), $result);
        // The essay left blank got its 0 at submit, from no teacher: "Chưa trả lời", a grey box, not Sai nor Đã chấm.
        $this->assertStringContainsString(__('lf.LF_assessment_result_summary_blank', ['count' => '<strong>1</strong>']), $result);
        $this->assertMatchesRegularExpression('#href="\#result-q-'.$vq['essay'].'" class="lf-exam-nav__item" data-result-nav="'.$vq['essay'].'" title="'.preg_quote(e(__('lf.LF_assessment_learner_nav_blank', ['number' => 2])), '#').'"#', $result);
        $this->assertMatchesRegularExpression('#id="result-q-'.$vq['essay'].'".*?<span class="lf-exam-state"\s*>\s*'.preg_quote(__('lf.LF_assessment_result_part_blank'), '#').'\s*</span>#su', $result);
        $this->assertMatchesRegularExpression('#href="\#result-q-'.$vq['single_choice'].'" class="lf-exam-nav__item is-wrong"#', $result);
        $this->assertStringContainsString('id="result-q-'.$vq['single_choice'].'"', $result);
        // Beside the review, kept in view while it scrolls (rà UI 2026-12-15).
        $this->assertStringContainsString('<div class="lf-exam-result-layout">', $result);
        $this->assertStringContainsString('<aside class="lf-exam-result-side"', $result);
        // Its buttons under the list, not in the result card too.
        $this->assertSame(1, substr_count($result, 'lf-exam-result-actions'));
        $this->assertStringContainsString('class="tenant-course-actions lf-exam-result-actions is-side"', $result);
        $this->assertStringContainsString(__('lf.LF_assessment_learner_history'), $result);
        $this->assertStringContainsString(__('lf.LF_assessment_learner_retry'), $result);
        // Back to "Bài thi của tôi", the one list of tests; Lịch sử làm bài beside Làm lại (rà UI 2026-12-15).
        $exams = route('student.courses.index', ['tab' => 'exams']);
        $registration = (int) DB::table('core_assessment_attempts')->where('id', $attempt)->value('quiz_registration_id');
        $history = route('student.assessments.history', $registration);
        $this->actingAs($this->student)->get(self::SITE.'/assessments/attempts/'.$attempt.'/result')->assertOk()
            ->assertSee('class="lf-exam-back" href="'.e($exams).'"', false)
            ->assertSee('class="student-button is-outline" href="'.e($history).'"', false);
        // Lịch sử làm bài of this test: its attempts alone, Luyện tập by questions right; the way back kept.
        $this->actingAs($this->student)->get($history)->assertOk()
            ->assertSee('class="lf-exam-back" href="'.e($exams).'"', false)
            ->assertSeeText(__('lf.LF_assessment_learner_right_count', ['right' => 0, 'total' => 2]))
            ->assertDontSeeText(__('lf.LF_assessment_learner_submitted_short'))
            ->assertSee('href="'.route('student.assessments.attempts.result', $attempt).'" data-history-attempt="'.$attempt.'"', false)
            ->assertSeeText(__('lf.LF_assessment_history_attempts', ['count' => 1]))
            // It lights "Bài thi" in the menu, as the other test pages do.
            ->assertSee('class="is-active" href="'.self::SITE.'/assessments"', false);
        // Another learner's registration is not theirs to see.
        $this->actingAs($this->createUser('student'))->get($history)->assertNotFound();
        $this->actingAs($this->student)->get(self::SITE.'/my-courses?tab=exams')->assertOk()->assertDontSeeText('0 / ');

        // Not practice: no check, and the paper gives its points.
        $exam = $this->quiz([$this->choiceQuestion()]);
        $examAttempt = $this->startAsStudent($this->register($exam));
        $examPaper = $this->actingAs($this->student)->get(self::SITE.'/assessments/attempts/'.$examAttempt)->assertOk()->getContent();
        // Its card gives the points alone: a Trắc nghiệm names no type (rà UI 2026-12-15).
        [$before, $after] = explode('#', __('lf.LF_assessment_learner_fact_points', ['points' => '#']));
        $this->assertMatchesRegularExpression('#lf-exam-question__meta">'.preg_quote($before, '#').'[\d,.]+'.preg_quote($after, '#').'</span>#u', $examPaper);
        $this->assertStringNotContainsString(__('lf.LF_assessment_question_type_single_choice').' · ', $examPaper);
        // No Kiểm tra, no colours to explain.
        $this->assertStringNotContainsString('class="lf-exam-legend"', $examPaper);
        $this->actingAs($this->student)->postJson(self::SITE.'/assessments/attempts/'.$examAttempt.'/check', [
            'question' => $this->versionQuestions($exam)['single_choice'], 'option_keys' => [2],
        ], self::AJAX)->assertNotFound();
    }

    public function test_practice_checks_an_essay_it_waits_for_its_teacher_and_shows_the_model_answer(): void
    {
        $essay = $this->question(['question_type' => 'essay', 'prompt' => 'Nêu vai trò của đê', 'default_points' => '2',
            'reference_answer' => 'Chống ngập lụt cho đồng bằng', 'allow_file_answer' => '1']);
        $quiz = $this->quiz([$essay], ['assessment_type' => 'practice', 'max_attempts' => '', 'show_result_mode' => 'immediately']);
        $attempt = $this->startAsStudent($this->register($quiz));
        $vq = $this->versionQuestions($quiz);
        $page = self::SITE.'/assessments/attempts/'.$attempt;

        // A Tự luận of Luyện tập has Kiểm tra (Amendment 1.26); its model answer waits for it.
        $this->actingAs($this->student)->get($page)->assertOk()->assertSee('data-check', false)
            ->assertDontSeeText('Chống ngập lụt cho đồng bằng');

        // Checked: locked and left Chờ chấm, the model answer shown, no grade.
        $html = $this->actingAs($this->student)->postJson($page.'/check', ['question' => $vq['essay'], 'text' => 'Đê ngăn lũ'], self::AJAX)
            ->assertOk()->json('html');
        $this->assertStringContainsString('Chống ngập lụt cho đồng bằng', $html);
        $this->assertStringContainsString('Đê ngăn lũ', $html);
        $this->assertStringContainsString(__('lf.LF_assessment_result_state_pending'), $html);
        $this->assertStringContainsString(e(__('lf.LF_assessment_learner_waiting_hint_model')), $html);
        $this->assertStringContainsString('lf-exam-details lf-exam-details--model', $html);
        $this->assertStringNotContainsString(__('lf.LF_assessment_learner_check_wrong'), $html);
        $answer = DB::table('core_assessment_answers')->where('attempt_id', $attempt)->where('quiz_version_question_id', $vq['essay'])->first();
        $this->assertNotNull($answer->checked_at);
        $this->assertSame(['pending', null], [$answer->grading_status, $answer->score]);

        // Locked: the text, the files and a second check.
        $this->actingAs($this->student)->postJson($page.'/answers', ['question' => $vq['essay'], 'text' => 'Chép đáp án mẫu'], self::AJAX)->assertOk();
        $this->assertSame('Đê ngăn lũ', DB::table('core_assessment_answers')->where('id', $answer->id)->value('answer_text'));
        $this->actingAs($this->student)->post($page.'/files/'.$vq['essay'], ['file' => UploadedFile::fake()->image('bai.jpg')], self::AJAX)
            ->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->actingAs($this->student)->postJson($page.'/check', ['question' => $vq['essay'], 'text' => 'Lại'], self::AJAX)->assertUnprocessable();

        // Submitted: the attempt waits for the teacher; the result keeps the model answer.
        $this->actingAs($this->student)->post($page.'/submit', ['answers' => [
            $vq['essay'] => ['present' => '1', 'text' => 'Chép đáp án mẫu'],
        ]])->assertRedirect();
        $this->assertSame(['submitted', 'pending'], array_values((array) DB::table('core_assessment_attempts')->where('id', $attempt)->first(['status', 'grading_status'])));
        $this->assertSame('Đê ngăn lũ', DB::table('core_assessment_answers')->where('id', $answer->id)->value('answer_text'));
        $this->actingAs($this->student)->get($page.'/result')->assertOk()->assertSeeText('Chống ngập lụt cho đồng bằng');

        // Not practice: a Tự luận has no check and no model answer for the learner.
        $exam = $this->quiz([$essay]);
        $examAttempt = $this->startAsStudent($this->register($exam));
        $this->actingAs($this->student)->postJson(self::SITE.'/assessments/attempts/'.$examAttempt.'/check', [
            'question' => $this->versionQuestions($exam)['essay'], 'text' => 'Bài',
        ], self::AJAX)->assertNotFound();
    }

    public function test_a_checked_fill_blank_keeps_its_sentence(): void
    {
        $blank = $this->question(['question_type' => 'fill_blank', 'prompt' => 'Thủ đô của Việt Nam là [[1]] đó', 'blanks' => [
            ['no' => 1, 'kind' => 'input', 'accepted' => ['Hà Nội']],
        ]]);
        $quiz = $this->quiz([$blank], ['assessment_type' => 'practice', 'max_attempts' => '', 'show_result_mode' => 'immediately']);
        $attempt = $this->startAsStudent($this->register($quiz));
        $vq = $this->versionQuestions($quiz);

        // The answer fields drew the sentence; what replaces them still has it, the blank as (1) ____.
        $html = $this->actingAs($this->student)->postJson(self::SITE.'/assessments/attempts/'.$attempt.'/check', [
            'question' => $vq['fill_blank'], 'response' => [1 => 'Hà Nội'],
        ], self::AJAX)->assertOk()->json('html');
        $this->assertStringContainsString('Thủ đô của Việt Nam là', $html);
        $this->assertStringContainsString('(1) ____', $html);
        $this->actingAs($this->student)->get(self::SITE.'/assessments/attempts/'.$attempt)->assertOk()
            ->assertSee('Thủ đô của Việt Nam là')->assertDontSee('data-answer-fields', false);
    }

    /** D8.5 after D10.5. On MariaDB `chk_asm_ans_checked` must hold the row; SQLite has no CHECK. */
    public function test_a_teacher_changes_the_score_of_a_checked_typed_answer(): void
    {
        $quiz = $this->quiz([
            $this->question(['question_type' => 'fill_blank', 'prompt' => 'Thủ đô là [[1]]', 'blanks' => [['no' => 1, 'kind' => 'input', 'accepted' => ['Hà Nội']]]]),
            $this->question(['question_type' => 'short_answer', 'prompt' => 'Thủ đô nước ta', 'accepted_answers' => ['Hà Nội']]),
        ], ['assessment_type' => 'practice', 'max_attempts' => '', 'show_result_mode' => 'immediately']);
        $attempt = $this->startAsStudent($this->register($quiz));
        $vq = $this->versionQuestions($quiz);
        $check = self::SITE.'/assessments/attempts/'.$attempt.'/check';
        $this->actingAs($this->student)->postJson($check, ['question' => $vq['fill_blank'], 'response' => [1 => 'Ha Noi']], self::AJAX)->assertOk();
        $this->actingAs($this->student)->postJson($check, ['question' => $vq['short_answer'], 'text' => 'Ha Noi'], self::AJAX)->assertOk();
        $this->actingAs($this->student)->post(self::SITE.'/assessments/attempts/'.$attempt.'/submit', ['answers' => []])->assertRedirect();

        foreach (['fill_blank', 'short_answer'] as $type) {
            $answer = DB::table('core_assessment_answers')->where('attempt_id', $attempt)->where('quiz_version_question_id', $vq[$type])->first();
            $this->assertNotNull($answer->checked_at);
            $this->adminJson(self::ADMIN.'/results/'.$attempt.'/answers/'.$answer->id.'/grade', ['score' => '1', 'feedback' => 'Chấp nhận'])->assertSuccessful();
            $row = DB::table('core_assessment_answers')->find($answer->id);
            $this->assertSame(['graded', 1.0, $answer->checked_at], [$row->grading_status, (float) $row->score, $row->checked_at], $type);
        }
        $this->assertSame(2.0, (float) DB::table('core_assessment_attempts')->where('id', $attempt)->value('score'));
    }

    public function test_listen_limit_is_counted_by_the_server_and_the_transcript_waits_for_the_answers(): void
    {
        $listening = $this->question(['question_type' => 'single_choice', 'prompt' => 'Nghe và chọn', 'transcript' => 'Lời thoại bí mật',
            'options' => [['text' => 'A', 'correct' => 1], ['text' => 'B', 'correct' => 0]],
            'prompt_audio_file' => UploadedFile::fake()->create('nghe.mp3', 32, 'audio/mpeg')], multipart: true);
        $plain = $this->question(['question_type' => 'single_choice', 'prompt' => 'Không nghe', 'transcript' => 'Lời không có audio',
            'options' => [['text' => 'A', 'correct' => 1], ['text' => 'B', 'correct' => 0]]]);
        // Lời thoại without an audio is not kept (rà UI 2026-12-03).
        $this->assertNull(DB::table('core_assessment_question_contents')->where('question_id', $plain)->value('transcript'));
        $quiz = $this->quiz([$listening, $plain], ['listen_limit' => '2', 'show_result_mode' => 'immediately']);

        // The transcript is frozen only beside an audio.
        $snapshots = DB::table('core_assessment_quiz_version_questions')->orderBy('sort_order')->pluck('question_snapshot')->map(fn ($s) => json_decode($s, true));
        $this->assertSame(['Lời thoại bí mật', null], [$snapshots[0]['transcript'] ?? null, $snapshots[1]['transcript'] ?? null]);
        $this->assertSame(2, (int) DB::table('core_assessment_quiz_versions')->where('quiz_id', $quiz)->value('listen_limit'));

        $attempt = $this->startAsStudent($this->register($quiz));
        $audio = (int) $snapshots[0]['media'][0]['media_file_id'];
        $play = self::SITE.'/assessments/attempts/'.$attempt.'/plays/';
        $this->actingAs($this->student)->get(self::SITE.'/assessments/attempts/'.$attempt)->assertOk()
            ->assertSee('data-listen-left="2"', false)->assertDontSeeText('Lời thoại bí mật');
        $this->actingAs($this->student)->postJson($play.$audio, [], self::AJAX)->assertOk()->assertJson(['left' => 1]);
        $this->actingAs($this->student)->postJson($play.$audio, [], self::AJAX)->assertOk()->assertJson(['left' => 0]);
        $this->actingAs($this->student)->postJson($play.$audio, [], self::AJAX)->assertUnprocessable();
        $this->actingAs($this->student)->postJson($play.'999999', [], self::AJAX)->assertNotFound();
        $this->assertSame(2, (int) DB::table('core_assessment_attempt_media_plays')->where('attempt_id', $attempt)->value('play_count'));

        $this->actingAs($this->student)->post(self::SITE.'/assessments/attempts/'.$attempt.'/submit', ['answers' => []])->assertRedirect();
        // An exam being given: the transcript waits, with the answers, until the assignment has closed (ADR-0036 D4.8).
        $this->actingAs($this->student)->get(self::SITE.'/assessments/attempts/'.$attempt.'/result')->assertOk()->assertDontSeeText('Lời thoại bí mật');
        $this->travelTo(now()->addDays(31));
        $this->actingAs($this->student)->get(self::SITE.'/assessments/attempts/'.$attempt.'/result')->assertOk()->assertSeeText('Lời thoại bí mật');
    }

    public function test_removing_the_audio_drops_the_transcript_and_the_form_explains_status_and_points(): void
    {
        // Rà UI 2026-12-03.
        $payload = ['question_type' => 'single_choice', 'prompt' => 'Nghe', 'transcript' => 'Xin chào',
            'options' => [['text' => 'A', 'correct' => 1], ['text' => 'B', 'correct' => 0]]];
        $id = $this->question($payload + ['prompt_audio_file' => UploadedFile::fake()->create('nghe.mp3', 32, 'audio/mpeg')], multipart: true);
        $transcript = fn () => DB::table('core_assessment_question_contents')->where('question_id', $id)->value('transcript');
        $this->assertNotNull($transcript());

        // Saved again with its audio: kept; the audio removed: gone, even though the form still sent it.
        $this->actingAs($this->admin)->post(self::ADMIN.'/questions/'.$id, $payload + ['_method' => 'PUT', 'status' => 'published', 'default_points' => '1', 'scoring_method' => 'all_or_nothing'], self::AJAX)->assertOk();
        $this->assertNotNull($transcript());
        $this->actingAs($this->admin)->post(self::ADMIN.'/questions/'.$id, $payload + ['_method' => 'PUT', 'status' => 'published', 'default_points' => '1', 'scoring_method' => 'all_or_nothing', 'remove_prompt_audio' => 1], self::AJAX)->assertOk();
        $this->assertNull($transcript());

        $this->actingAs($this->admin)->get(self::ADMIN.'/questions/'.$id.'/edit', self::AJAX)->assertOk()
            ->assertSee('<strong>'.e(__('lf.LF_assessment_question_status_published')).'</strong>: '.e(__('lf.LF_assessment_question_status_published_help')), false)
            ->assertSee(e(__('lf.LF_assessment_question_points_help')), false);
    }

    public function test_essay_length_and_recording_limit_reach_the_paper_and_the_grader(): void
    {
        $essay = $this->question(['question_type' => 'essay', 'prompt' => 'Viết', 'answer_length_unit' => 'words',
            'answer_min_length' => '3', 'answer_max_length' => '5']);
        $speaking = $this->question(['question_type' => 'speaking', 'prompt' => 'Nói', 'recording_max_seconds' => '90']);
        $this->postQuestion(['question_type' => 'essay', 'prompt' => 'Sai thứ tự', 'answer_length_unit' => 'words',
            'answer_min_length' => '9', 'answer_max_length' => '5'])->assertUnprocessable();
        // A bound the answer box (20,000 characters) could never meet is refused (rà Kiểm tra 2026-12-05).
        $this->postQuestion(['question_type' => 'essay', 'prompt' => 'Quá dài', 'answer_length_unit' => 'words', 'answer_min_length' => '5001'])
            ->assertUnprocessable()->assertJsonValidationErrors(['answer_min_length']);
        $this->postQuestion(['question_type' => 'essay', 'prompt' => 'Quá dài', 'answer_length_unit' => 'characters', 'answer_max_length' => '20001'])
            ->assertUnprocessable()->assertJsonValidationErrors(['answer_max_length']);
        // A unit with no bound is refused, not saved as no limit (rà UI 2026-12-03).
        $this->postQuestion(['question_type' => 'essay', 'prompt' => 'Chỉ có đơn vị', 'answer_length_unit' => 'words'])
            ->assertUnprocessable()->assertJsonValidationErrors(['answer_min_length' => __('lf.LF_assessment_question_length_error_empty')]);
        $row = DB::table('core_assessment_questions')->find($essay);
        $this->assertSame(['words', 3, 5], [$row->answer_length_unit, (int) $row->answer_min_length, (int) $row->answer_max_length]);
        $this->assertSame(90, (int) DB::table('core_assessment_questions')->where('id', $speaking)->value('recording_max_seconds'));

        $quiz = $this->quiz([$essay, $speaking]);
        $snapshots = DB::table('core_assessment_quiz_version_questions')->orderBy('sort_order')->pluck('question_snapshot')->map(fn ($s) => json_decode($s, true));
        $this->assertSame(['unit' => 'words', 'min' => 3, 'max' => 5], $snapshots[0]['answer_length']);
        $this->assertSame(90, $snapshots[1]['recording_max_seconds']);

        $attempt = $this->startAsStudent($this->register($quiz));
        $this->actingAs($this->student)->get(self::SITE.'/assessments/attempts/'.$attempt)->assertOk()
            ->assertSee('data-length-min="3"', false)->assertSee('data-record-max="90"', false);
        $this->actingAs($this->student)->post(self::SITE.'/assessments/attempts/'.$attempt.'/submit', ['answers' => [
            $this->versionQuestions($quiz)['essay'] => ['present' => '1', 'text' => 'Quá ngắn'],
        ]])->assertRedirect();
        $this->actingAs($this->admin)->get(self::ADMIN.'/results/'.$attempt)->assertOk()
            ->assertSeeText(__('lf.LF_assessment_learner_length_words', ['count' => 2]))->assertSee('ui-result-length is-off', false);

        // Counting matches the page: runs between white space; characters without the outer spaces.
        $this->assertSame([3, 5, 0], [AnswerLength::count(" Xin  chào\nbạn ", 'words'), AnswerLength::count(' a b c ', 'characters'), AnswerLength::count('  ', 'words')]);
        $this->assertSame(['short', 'long', null], [
            AnswerLength::problem('a b', ['unit' => 'words', 'min' => 3]),
            AnswerLength::problem('a b c d', ['unit' => 'words', 'max' => 3]),
            AnswerLength::problem('a b c', ['unit' => 'words', 'min' => 3, 'max' => 3]),
        ]);
    }

    public function test_a_section_quota_gives_its_points_and_the_quiz_page_follows_it(): void
    {
        // ADR-0036 Amendment 1.16 D13.2: no Mẫu đề, Tạo đề opens the form; a template key sent anyway is ignored.
        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/create', self::AJAX)->assertOk()
            ->assertSee('id="assessment-quiz-form-title"', false)->assertDontSee('name="template"', false)
            ->assertDontSee('ui-modal__section-title', false); // no group headings, only item labels (rà UI 2026-12-07)
        $this->adminJson(self::ADMIN.'/quizzes', $this->quizPayload(['assessment_type' => 'exam', 'duration_minutes' => '90', 'template' => 'thpt_math']))->assertCreated();
        $quiz = (int) DB::table('core_assessment_quizzes')->max('id');
        $sections = DB::table('core_assessment_quiz_sections')->where('quiz_id', $quiz)->orderBy('sort_order')->get();
        $this->assertCount(1, $sections);
        $this->assertNull($sections[0]->quota_question_count);

        // Chỉ tiêu is still set in the section form (D11.4).
        $this->actingAs($this->admin)->putJson(self::ADMIN.'/quizzes/'.$quiz.'/sections/'.$sections[0]->id,
            ['title' => 'Phần I', 'quota_question_count' => 12, 'quota_question_type' => 'single_choice', 'quota_points' => '0.25'], self::AJAX)->assertOk();

        // A question added to a section with a quota takes its points; the page counts and marks what is off plan.
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/quizzes/'.$quiz.'/questions', [
            'quiz_section_id' => $sections[0]->id, 'question_ids' => [$this->choiceQuestion(), $this->question(['question_type' => 'essay', 'prompt' => 'Lạc phần'])],
        ], self::AJAX)->assertCreated();
        $this->assertSame(['0.25', '0.25'], DB::table('core_assessment_quiz_questions')->where('quiz_id', $quiz)->orderBy('sort_order')->pluck('points')
            ->map(fn ($p) => number_format((float) $p, 2, '.', ''))->all());
        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/'.$quiz)->assertOk()
            ->assertSeeText(__('lf.LF_assessment_quiz_quota_progress', ['count' => 2, 'wanted' => 12]))
            ->assertSeeText(__('lf.LF_assessment_quiz_quota_off'));

        // A quota needs its count.
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/quizzes/'.$quiz.'/sections', ['title' => 'Thêm', 'quota_question_type' => 'essay'], self::AJAX)
            ->assertUnprocessable()->assertJsonValidationErrors('quota_question_count');
    }

    public function test_duplicating_copies_the_structure_and_optionally_the_questions(): void
    {
        $kept = $this->choiceQuestion();
        $archived = $this->choiceQuestion();
        $quiz = $this->quiz([$kept, $archived], ['listen_limit' => '3']);
        DB::table('core_assessment_quiz_sections')->where('quiz_id', $quiz)->update(['quota_question_count' => 10]);
        DB::table('core_assessment_questions')->where('id', $archived)->update(['status' => 'archived']);

        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/'.$quiz.'/duplicate', self::AJAX)->assertOk()
            ->assertSeeText(__('lf.LF_assessment_quiz_duplicate_structure'));
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/quizzes/'.$quiz.'/duplicate', ['content' => 'with_questions'], self::AJAX)
            ->assertCreated()->assertJson(['message' => trans_choice('lf.LF_assessment_quiz_duplicated_skipped', 1, ['count' => 1])]);
        $copy = DB::table('core_assessment_quizzes')->orderByDesc('id')->first();
        $source = DB::table('core_assessment_quizzes')->find($quiz);
        $this->assertSame([__('lf.LF_assessment_quiz_copy_title', ['title' => $source->title]), 'draft', 0, null, 3],
            [$copy->title, $copy->status, (int) $copy->registration_open, $copy->current_version_id, (int) $copy->listen_limit]);
        $this->assertSame(10, (int) DB::table('core_assessment_quiz_sections')->where('quiz_id', $copy->id)->value('quota_question_count'));
        $this->assertSame([$kept], DB::table('core_assessment_quiz_questions')->where('quiz_id', $copy->id)->pluck('question_id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame(0, DB::table('core_assessment_quiz_versions')->where('quiz_id', $copy->id)->count());

        $this->actingAs($this->admin)->postJson(self::ADMIN.'/quizzes/'.$quiz.'/duplicate', ['content' => 'structure'], self::AJAX)
            ->assertCreated()->assertJson(['message' => __('lf.LF_assessment_quiz_duplicated')]);
        $bare = (int) DB::table('core_assessment_quizzes')->max('id');
        $this->assertSame([1, 0], [DB::table('core_assessment_quiz_sections')->where('quiz_id', $bare)->count(), DB::table('core_assessment_quiz_questions')->where('quiz_id', $bare)->count()]);

        // A teacher cannot reach another author's draft (a published admin quiz is a đề chung, ADR-0040 D5.2).
        $this->actingAs($this->teacher)->postJson(self::TEACHER.'/quizzes/'.$bare.'/duplicate', ['content' => 'structure'], self::AJAX)->assertNotFound();
    }

    public function test_every_form_shows_every_option_whatever_the_category(): void
    {
        // ADR-0036 Amendment 1.16: no Bộ khung, no Mẫu đề, no tab of its own.
        foreach (['admin.assessments.categories.frameworks', 'admin.assessments.framework.choose', 'admin.assessments.categories.frameworks.default'] as $route) {
            $this->assertFalse(Route::has($route), $route);
        }
        $this->actingAs($this->teacher)->get(self::TEACHER.'/categories/frameworks')->assertNotFound();
        $this->actingAs($this->admin)->get(self::ADMIN.'/categories')->assertOk()->assertDontSee(self::ADMIN.'/categories/frameworks', false);

        // The category form has no Bộ khung; a root is stored 'general' for the column's CHECK, a child NULL.
        $this->actingAs($this->admin)->get(self::ADMIN.'/categories/create', self::AJAX)->assertOk()->assertDontSee('name="framework"', false);
        $create = fn (array $data) => $this->actingAs($this->admin)->postJson(self::ADMIN.'/categories', $data + ['status' => 'active'], self::AJAX);
        $create(['name' => 'THPT', 'framework' => 'upper_secondary'])->assertCreated();
        $thpt = (int) DB::table('core_assessment_categories')->max('id');
        $create(['name' => 'Toán', 'parent_id' => $thpt])->assertCreated();
        $child = (int) DB::table('core_assessment_categories')->max('id');
        $this->assertSame(['general', null], [
            DB::table('core_assessment_categories')->where('id', $thpt)->value('framework'),
            DB::table('core_assessment_categories')->where('id', $child)->value('framework'),
        ]);

        $choices = ['options' => [['text' => 'A', 'correct' => 1], ['text' => 'B', 'correct' => 0]]];
        $question = $this->question(['question_type' => 'single_choice', 'prompt' => 'Câu THPT', 'category_id' => $child] + $choices);
        $this->question(['question_type' => 'single_choice', 'prompt' => 'Câu chung'] + $choices);

        // Lists show every row and every filter, and offer every active category.
        $list = $this->actingAs($this->admin)->get(self::ADMIN.'/questions')->assertOk()
            ->assertSeeText('Câu THPT')->assertSeeText('Câu chung')
            ->assertSee('id="assessment-question-cognitive"', false)->getContent();
        foreach ([$thpt, $child] as $id) {
            $this->assertStringContainsString('value="'.$id.'"', $list);
        }
        $this->actingAs($this->teacher)->get(self::TEACHER.'/questions')->assertOk();

        // The question form, new or in a category: every type in registry order, every field, every tool, no caption.
        foreach ([self::ADMIN.'/questions/create', self::ADMIN.'/questions/'.$question.'/edit'] as $url) {
            $form = $this->actingAs($this->admin)->get($url, self::AJAX)->assertOk();
            $form->assertSeeInOrder(['value="single_choice"', 'value="multiple_choice"', 'value="true_false"'], false)
                ->assertSee('id="assessment-question-form-skill"', false)->assertSee('id="assessment-question-form-level"', false)
                ->assertSee('id="assessment-question-form-cognitive"', false)->assertSee('data-markup-tool="formula"', false)
                ->assertSee('id="prompt_audio_file"', false)
                ->assertDontSee('profile.', false)->assertDontSee('moreTools', false)->assertDontSee('x-bind:disabled="! offered', false)
                ->assertSee('<span class="lf-info-tip__para">'.e(strtok(__('lf.LF_assessment_markup_help'), "\n")).'</span>', false);
            $this->assertDoesNotMatchRegularExpression('/<div class="ui-field"[^>]*\shidden[\s>]/', $form->getContent());
        }
        // The extra options (graded by hand only) are open from the start: they hold Tự luận's and Nói's main settings (rà
        // Kiểm tra 2026-12-05); Giữ nguyên thứ tự lựa chọn is a checkbox under the choices (rà UI 2026-12-03).
        $edit = fn () => $this->actingAs($this->admin)->get(self::ADMIN.'/questions/'.$question.'/edit', self::AJAX)->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<details class="ui-field--full ui-question-more" x-show="gradedByHand" open>/', $edit());
        $this->assertDoesNotMatchRegularExpression('/id="assessment-question-form-keep-order"[^>]*checked/s', $edit());
        DB::table('core_assessment_questions')->where('id', $question)->update(['keep_option_order' => true]);
        $this->assertMatchesRegularExpression('/<details class="ui-field--full ui-question-more" x-show="gradedByHand" open>/', $edit());
        $this->assertMatchesRegularExpression('/id="assessment-question-form-keep-order"[^>]*checked/s', $edit());

        // The quiz form: Số lần nghe and Chỉ ghi âm một lần for any category.
        $this->adminJson(self::ADMIN.'/quizzes', $this->quizPayload(['category_id' => $child]))->assertCreated();
        $quiz = (int) DB::table('core_assessment_quizzes')->max('id');
        foreach ([self::ADMIN.'/quizzes/create', self::ADMIN.'/quizzes/'.$quiz.'/edit'] as $url) {
            $content = $this->actingAs($this->admin)->get($url, self::AJAX)->assertOk()
                ->assertSee('name="listen_limit"', false)->assertSee('name="record_once"', false)->getContent();
            $this->assertDoesNotMatchRegularExpression('/name="(listen_limit|record_once)"[^>]*\sdisabled(?![=\w])/', $content);
        }

        // Rà UI 2026-12-03: Luyện tập says its Kiểm tra shows the answer whatever Hiện kết quả is, and no longer
        // promises unlimited retries (Số lượt làm still limits them). Rà Kiểm tra 2026-12-09: the note opens the ⓘ of
        // Hiện kết quả for Luyện tập only, instead of a line under the field.
        $this->adminJson(self::ADMIN.'/quizzes', $this->quizPayload(['assessment_type' => 'practice', 'duration_minutes' => null, 'max_attempts' => '2']))->assertCreated();
        $practice = (int) DB::table('core_assessment_quizzes')->max('id');
        $note = __('lf.LF_assessment_quiz_result_practice_note');
        // Rà Kiểm tra 2026-12-09: each line of the tip is a paragraph, an option an item with its name bold.
        $opens = 'x-effect="paint(';
        $first = '<span class="lf-info-tip__para">'.e($note).'</span><span class="lf-info-tip__para lf-info-tip__para--item"><strong>'.e(__('lf.LF_assessment_quiz_result_immediately')).'</strong>';
        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/'.$practice.'/edit', self::AJAX)->assertOk()
            ->assertDontSee('làm lại không giới hạn')->assertDontSee('<p class="ui-caption" x-show="mode === \'practice\'"', false)
            ->assertSee($opens, false)->assertSee('>'.$first, false);
        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/'.$quiz.'/edit', self::AJAX)->assertOk()
            ->assertDontSee('>'.e($note), false)
            ->assertSee('><span class="lf-info-tip__para lf-info-tip__para--item"><strong>'.e(__('lf.LF_assessment_quiz_result_immediately')).'</strong>', false);
    }

    public function test_form_errors_name_the_fields_and_the_quota_waits_for_its_count(): void
    {
        // Rà UI 2026-12-03: server errors use the form's labels, not the keys ("duration minutes", "Tên buổi học").
        $this->adminJson(self::ADMIN.'/quizzes', $this->quizPayload(['title' => '', 'duration_minutes' => '2000', 'max_attempts' => '0', 'pass_score_percentage' => '50.555']))
            ->assertStatus(422)
            ->assertJsonPath('errors.title.0', __('validation.required', ['attribute' => __('lf.LF_assessment_quiz_title')]))
            ->assertJsonPath('errors.duration_minutes.0', __('validation.max.numeric', ['attribute' => __('lf.LF_assessment_quiz_duration'), 'max' => 1440]))
            ->assertJsonPath('errors.max_attempts.0', __('validation.min.numeric', ['attribute' => __('lf.LF_assessment_quiz_max_attempts'), 'min' => 1]));
        $this->adminJson(self::ADMIN.'/quizzes', $this->quizPayload())->assertCreated();
        $quiz = (int) DB::table('core_assessment_quizzes')->max('id');
        $this->adminJson(self::ADMIN.'/quizzes/'.$quiz.'/sections', ['title' => '', 'quota_question_count' => '0'])->assertStatus(422)
            ->assertJsonPath('errors.title.0', __('validation.required', ['attribute' => __('lf.LF_assessment_quiz_section_title')]))
            ->assertJsonPath('errors.quota_question_count.0', __('validation.min.numeric', ['attribute' => __('lf.LF_assessment_quiz_quota_count'), 'min' => 1]));
        $this->adminJson(self::ADMIN.'/questions', ['question_type' => 'single_choice', 'prompt' => '', 'default_points' => '1', 'status' => 'published'])->assertStatus(422)
            ->assertJsonPath('errors.prompt.0', __('validation.required', ['attribute' => __('lf.LF_assessment_question_prompt')]));
        $this->adminJson(self::ADMIN.'/passages', ['title' => '', 'status' => 'published'])->assertStatus(422)
            ->assertJsonPath('errors.title.0', __('validation.required', ['attribute' => __('lf.LF_assessment_passage_title')]));

        // The section form: Dạng câu, Điểm mỗi câu, Cách tính điểm wait (disabled) until Số câu is set.
        $content = $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/'.$quiz.'/sections/create', self::AJAX)->assertOk()
            ->assertSee(__('lf.LF_assessment_quiz_quota_needs_count_hint'))->getContent();
        $this->assertMatchesRegularExpression('/name="quota_points"[^>]*\sdisabled(?![=\w])/', $content);
        $this->assertMatchesRegularExpression('/name="quota_question_type"[^>]*\sdisabled(?![=\w])/', $content);
        $section = (int) DB::table('core_assessment_quiz_sections')->where('quiz_id', $quiz)->value('id');
        $this->actingAs($this->admin)->putJson(self::ADMIN.'/quizzes/'.$quiz.'/sections/'.$section,
            ['title' => 'Phần I', 'quota_question_count' => 4, 'quota_points' => '0.5'], self::AJAX)->assertOk();
        $content = $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/'.$quiz.'/sections/'.$section.'/edit', self::AJAX)->assertOk()->getContent();
        $this->assertDoesNotMatchRegularExpression('/name="quota_points"[^>]*\sdisabled(?![=\w])/', $content);
    }

    // ---- fixtures ----

    private function adminJson(string $uri, array $data = [])
    {
        return $this->actingAs($this->admin)->postJson($uri, $data, self::AJAX);
    }

    private function quizPayload(array $overrides = []): array
    {
        return $overrides + ['title' => 'Đề đợt 3 '.uniqid(), 'assessment_type' => 'exam', 'duration_minutes' => '60', 'max_attempts' => '1',
            'show_result_mode' => 'after_grading'];
    }

    private function postQuestion(array $payload, bool $multipart = false)
    {
        $payload += ['status' => 'published', 'default_points' => '1', 'scoring_method' => 'all_or_nothing'];

        return $multipart
            ? $this->actingAs($this->admin)->post(self::ADMIN.'/questions', $payload, self::AJAX)
            : $this->adminJson(self::ADMIN.'/questions', $payload);
    }

    private function question(array $payload, bool $multipart = false): int
    {
        $this->postQuestion($payload, $multipart)->assertCreated();

        return (int) DB::table('core_assessment_questions')->max('id');
    }

    private function choiceQuestion(): int
    {
        return $this->question(['question_type' => 'single_choice', 'prompt' => 'Chọn '.uniqid(),
            'options' => [['text' => 'Sai', 'correct' => 0], ['text' => 'Đúng', 'correct' => 1]]]);
    }

    /** @param  list<int>  $questionIds */
    private function quiz(array $questionIds, array $settings = []): int
    {
        $this->adminJson(self::ADMIN.'/quizzes', $this->quizPayload($settings))->assertCreated();
        $quiz = (int) DB::table('core_assessment_quizzes')->max('id');
        $section = (int) DB::table('core_assessment_quiz_sections')->where('quiz_id', $quiz)->value('id');
        $this->adminJson(self::ADMIN.'/quizzes/'.$quiz.'/questions', ['quiz_section_id' => $section, 'question_ids' => $questionIds])->assertCreated();
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$quiz.'/publish')->assertSessionHasNoErrors();

        return $quiz;
    }

    private function register(int $quizId): int
    {
        $this->adminJson(self::ADMIN.'/assignments', $this->closingFor($quizId) + ['quiz_id' => $quizId, 'target_type' => 'students', 'student_ids' => [$this->student->id]])->assertCreated();

        return (int) DB::table('core_assessment_quiz_registrations')->max('id');
    }

    private function startAsStudent(int $registrationId): int
    {
        $this->actingAs($this->student)->post(self::SITE.'/assessments/registrations/'.$registrationId.'/start')->assertRedirect();

        return (int) DB::table('core_assessment_attempts')->where('quiz_registration_id', $registrationId)->max('id');
    }

    /** @return array<string, int> question type => version question id (the first of each type) */
    private function versionQuestions(int $quizId): array
    {
        $version = (int) DB::table('core_assessment_quizzes')->where('id', $quizId)->value('current_version_id');

        return DB::table('core_assessment_quiz_version_questions')->where('quiz_version_id', $version)->orderByDesc('sort_order')
            ->pluck('id', 'question_type')->map(fn ($id) => (int) $id)->all();
    }

    private function createUser(string $role): User
    {
        return User::forceCreate([
            'customer_id' => $this->customerId, 'name' => ucfirst($role).' '.uniqid(), 'email' => $role.'-'.uniqid().'@example.test',
            'password' => Hash::make('password123'), 'role' => $role, 'status' => 'active', 'email_verified_at' => now(),
        ]);
    }
}
