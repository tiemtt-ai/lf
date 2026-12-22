<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use App\Services\Assessment\AssessmentAttemptService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Kiểm tra on the tenant website (ADR-0025 D2, D7, D8, D10, D12): the public list of open quizzes, self-registration,
 * "Đề thi của tôi", taking an attempt (autosave, timer, recordings, submit) and what the result page reveals.
 */
class AssessmentLearnerTest extends TestCase
{
    use AssignsQuizzes, RefreshDatabase;

    private const SITE = 'https://tenant-a.localhost';

    private const ADMIN = 'https://tenant-a.localhost/admin/assessments';

    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];

    private int $customerId;

    private User $admin;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'https://localhost', 'app.base_domain' => 'localhost', 'app.tenant_scheme' => 'https', 'media.disk' => 'media_local']);
        Storage::fake('media_local');

        $this->customerId = $this->createTenant('tenant-a');
        $this->admin = $this->createUser($this->customerId, 'customer_admin');
        $this->student = $this->createUser($this->customerId, 'student', 'Học viên Lan');
    }

    public function test_guests_see_only_open_quizzes_and_no_questions(): void
    {
        [$open] = $this->quiz(['title' => 'Đề mở đăng ký']);
        $this->quiz(['title' => 'Đề không mở'], open: false);
        $otherTenant = $this->createTenant('tenant-b');
        DB::table('core_assessment_quizzes')->insert([
            'customer_id' => $otherTenant, 'created_by' => $this->createUser($otherTenant, 'customer_admin')->id, 'title' => 'Đề của tenant khác', 'assessment_type' => 'exam', 'max_attempts' => 1,
            'show_result_mode' => 'immediately', 'status' => 'draft', 'registration_open' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->app['auth']->forgetGuards();
        $this->get(self::SITE.'/assessments')->assertOk()
            ->assertSeeText('Đề mở đăng ký')->assertDontSeeText('Đề không mở')->assertDontSeeText('Đề của tenant khác')
            ->assertSeeText(__('lf.LF_assessment_learner_fact_questions', ['count' => 6]))
            ->assertSeeText(__('lf.LF_assessment_learner_login_to_register'))
            ->assertDontSeeText('Chọn đáp án đúng')->assertDontSee('/register', false);
        $this->get(self::SITE.'/assessments?keyword=kh%C3%B4ng')->assertOk()->assertDontSeeText('Đề mở đăng ký');

        // Student pages need a student login.
        $this->get(self::SITE.'/my-courses?tab=exams')->assertRedirect();
        $this->post(self::SITE.'/assessments/'.$open.'/register')->assertRedirect();
        $this->actingAs($this->admin)->get(self::SITE.'/assessments')->assertOk()->assertSeeText(__('lf.LF_assessment_learner_students_only'));
        $this->actingAs($this->admin)->post(self::SITE.'/assessments/'.$open.'/register')->assertForbidden();
    }

    public function test_students_register_once_and_find_the_quiz_in_their_list(): void
    {
        [$open] = $this->quiz(['title' => 'Đề mở đăng ký']);
        [$closed] = $this->quiz(['title' => 'Đề đóng'], open: false);

        $this->actingAs($this->student)->post(self::SITE.'/assessments/'.$open.'/register')
            ->assertRedirect(self::SITE.'/my-courses?tab=exams')->assertSessionHas('success');
        $this->actingAs($this->student)->post(self::SITE.'/assessments/'.$open.'/register')->assertRedirect(self::SITE.'/my-courses?tab=exams');
        $this->assertSame(1, DB::table('core_assessment_quiz_registrations')->where('quiz_id', $open)->count());
        $this->assertSame(['self_registered', null], [
            DB::table('core_assessment_quiz_registrations')->value('source'), DB::table('core_assessment_quiz_registrations')->value('granted_by'),
        ]);

        $this->actingAs($this->student)->from(self::SITE.'/assessments')->post(self::SITE.'/assessments/'.$closed.'/register')
            ->assertRedirect(self::SITE.'/assessments')->assertSessionHasErrors('quiz');

        $this->actingAs($this->student)->get(self::SITE.'/assessments')->assertOk()
            ->assertSeeText(__('lf.LF_assessment_learner_registered_badge'))->assertSeeText(__('lf.LF_assessment_learner_tab_mine'));
        $registered = (int) DB::table('core_assessment_quiz_registrations')->where('student_id', $this->student->id)->value('id');
        $this->actingAs($this->student)->get(self::SITE.'/my-courses?tab=exams')->assertOk()->assertSeeText('Đề mở đăng ký');
        $this->actingAs($this->student)->get(self::SITE.'/assessments/registrations/'.$registered.'/history')->assertOk()
            ->assertSeeText('Đề mở đăng ký')->assertSeeText(__('lf.LF_assessment_learner_start'))
            ->assertSeeText(__('lf.LF_assessment_learner_attempts_used', ['used' => 0, 'max' => 1]));
    }

    public function test_taking_an_attempt_hides_answers_saves_progress_and_submits(): void
    {
        [$quiz, $q] = $this->quiz(['title' => 'Đề làm thử', 'show_result_mode' => 'immediately']);
        $registration = $this->register($quiz);

        $start = $this->actingAs($this->student)->post(self::SITE.'/assessments/registrations/'.$registration.'/start');
        $attempt = (int) DB::table('core_assessment_attempts')->value('id');
        $start->assertRedirect(self::SITE.'/assessments/attempts/'.$attempt);
        $vq = DB::table('core_assessment_quiz_version_questions')->get()->keyBy('question_id');

        $page = $this->actingAs($this->student)->get(self::SITE.'/assessments/attempts/'.$attempt)->assertOk()
            ->assertSee('data-exam-attempt', false)->assertSeeText('Chọn đáp án đúng')->assertSeeText('Đúng')
            ->assertDontSeeText('Giải thích bí mật')->assertDontSeeText('Seoul / 서울')->assertDontSeeText('Đáp án mẫu bí mật');
        $page->assertSee('name="answers['.$vq[$q['single']]->id.'][option_keys][]"', false);
        // The page script reads how each question is answered from data-answer (question type registry).
        $page->assertSee('data-question="'.$vq[$q['single']]->id.'" data-type="single_choice" data-answer="option"', false);

        // Autosave; answers of another student's attempt are out of reach.
        $save = self::SITE.'/assessments/attempts/'.$attempt.'/answers';
        $this->actingAs($this->student)->postJson($save, ['question' => $vq[$q['single']]->id, 'option_keys' => [2]], self::AJAX)
            ->assertOk()->assertJsonStructure(['saved_at']);
        $other = $this->createUser($this->customerId, 'student');
        $this->actingAs($other)->postJson($save, ['question' => $vq[$q['single']]->id, 'option_keys' => [1]], self::AJAX)->assertNotFound();
        $this->actingAs($other)->get(self::SITE.'/assessments/attempts/'.$attempt)->assertNotFound();

        // A recording for the speaking question.
        $this->actingAs($this->student)->post(self::SITE.'/assessments/attempts/'.$attempt.'/recordings/'.$vq[$q['speaking']]->id, [
            'recording' => UploadedFile::fake()->create('recording.webm', 20, 'audio/webm'),
        ], self::AJAX)->assertOk();
        $file = DB::table('core_assessment_answer_files')->first();
        $this->assertSame('speaking_recording', $file->file_role);
        $this->assertTrue(DB::table('media_file_usages')->where('owner_type', 'assessment_answer')->where('owner_id', $file->answer_id)
            ->where('usage_type', 'recording')->exists());
        // Browsers record audio-only WebM, which file detection reports as video/webm; it replaces the first recording.
        $this->actingAs($this->student)->post(self::SITE.'/assessments/attempts/'.$attempt.'/recordings/'.$vq[$q['speaking']]->id, [
            'recording' => UploadedFile::fake()->create('recording.webm', 20, 'video/webm'),
        ], self::AJAX)->assertOk();
        $replaced = DB::table('core_assessment_answer_files')->sole();
        $this->assertNotSame((int) $file->media_file_id, (int) $replaced->media_file_id);
        $this->assertSame(['audio', 'deleted'], [
            DB::table('media_files')->where('id', $replaced->media_file_id)->value('file_type'),
            DB::table('media_files')->where('id', $file->media_file_id)->value('status'),
        ]);
        // In the Media library the recording names its student, quiz and question, and opens the attempt for grading.
        $this->actingAs($this->admin)->get(self::SITE.'/admin/media')->assertOk()
            // The usage popup receives a JSON string inside @js, so its unicode escapes are escaped once more.
            ->assertSee(str_replace('\\', '\\\\', trim(json_encode(__('lf.LF_media_usage_owner_assessment_answer', [
                'student' => 'Học viên Lan', 'quiz' => 'Đề làm thử', 'number' => $vq[$q['speaking']]->sort_order,
            ])), '"')), false)
            ->assertSee(str_replace('/', '\\\\\\/', self::ADMIN.'/results/'.$attempt.'\u0022'), false);
        $this->actingAs($this->student)->post(self::SITE.'/assessments/attempts/'.$attempt.'/recordings/'.$vq[$q['single']]->id, [
            'recording' => UploadedFile::fake()->create('recording.webm', 20, 'audio/webm'),
        ], self::AJAX)->assertNotFound();

        // Submit carries the form: the short answer typed but never autosaved still counts.
        $this->actingAs($this->student)->post(self::SITE.'/assessments/attempts/'.$attempt.'/submit', ['answers' => [
            $vq[$q['short']]->id => ['present' => '1', 'text' => ' seoul '],
            $vq[$q['multiple']]->id => ['present' => '1', 'option_keys' => ['1', '2']],
            $vq[$q['essay']]->id => ['present' => '1', 'text' => 'Bài viết'],
        ]])->assertRedirect(self::SITE.'/assessments/attempts/'.$attempt.'/result');
        $row = DB::table('core_assessment_attempts')->find($attempt);
        $this->assertSame(['submitted', 'pending', 'student'], [$row->status, $row->grading_status, $row->submit_reason]);
        // single 2 + multiple 1 + short 1 = 4 of 10 so far.
        $this->assertSame('4.00', number_format((float) $row->score, 2, '.', ''));

        // Immediately: score and answers, explanation, but never the reference answer.
        $pendingResult = $this->actingAs($this->student)->get(self::SITE.'/assessments/attempts/'.$attempt.'/result')->assertOk();
        // Rà UI 2026-12-16: the big "Chờ chấm" is the only one; no badge repeats it in the head.
        $this->assertDoesNotMatchRegularExpression('#lf-exam-result__head.*?lf-exam-state.*?lf-exam-score#s', $pendingResult->getContent());
        $pendingResult
            // Rà học viên 2026-12-06: the mark stays "— / 10" until graded; the 4 points so far are told as such
            // (the essay and the recorded speaking answer wait for the teacher).
            ->assertSee('data-exam-score-pending', false)->assertDontSeeText('4 / 10')
            ->assertSeeText(__('lf.LF_assessment_learner_score_provisional_count', ['score' => '4', 'count' => 2]))
            ->assertSeeText('Giải thích bí mật')->assertSeeText('Seoul / 서울')->assertDontSeeText('Đáp án mẫu bí mật')
            ->assertSeeText(__('lf.LF_assessment_learner_review_help'));
        $this->actingAs($this->student)->get(self::SITE.'/assessments/attempts/'.$attempt)
            ->assertRedirect(self::SITE.'/assessments/attempts/'.$attempt.'/result');
        $this->actingAs($this->student)->postJson($save, ['question' => $vq[$q['single']]->id, 'option_keys' => [1]], self::AJAX)->assertStatus(409);
        $registration = (int) DB::table('core_assessment_attempts')->where('id', $attempt)->value('quiz_registration_id');
        $this->actingAs($this->student)->get(self::SITE.'/assessments/registrations/'.$registration.'/history')->assertOk()
            ->assertSeeText(__('lf.LF_assessment_learner_pending_score', ['max' => '10']))
            ->assertSeeText(__('lf.LF_assessment_registration_status_exhausted'))->assertSeeText(__('lf.LF_assessment_learner_attempts_used_up'))
            ->assertDontSee('/assessments/'.$quiz.'/register', false);
        // The catalogue offers no second registration either (ADR-0036 D4.9).
        $this->actingAs($this->student)->get(self::SITE.'/assessments')->assertOk()
            ->assertSeeText(__('lf.LF_assessment_learner_attempts_used_up'))->assertDontSee('/assessments/'.$quiz.'/register', false);
    }

    public function test_result_modes_decide_what_the_student_sees(): void
    {
        [$quiz] = $this->quiz(['title' => 'Đề sau khi chấm', 'show_result_mode' => 'after_grading']);
        $attempt = $this->finishedAttempt($this->register($quiz));
        $result = self::SITE.'/assessments/attempts/'.$attempt.'/result';
        $this->actingAs($this->student)->get($result)->assertOk()
            ->assertSeeText(__('lf.LF_assessment_learner_result_after_grading'))->assertDontSeeText('Giải thích bí mật');

        foreach (DB::table('core_assessment_answers')->where('grading_status', 'pending')->pluck('id') as $answerId) {
            $this->actingAs($this->admin)->post(self::ADMIN.'/results/'.$attempt.'/answers/'.$answerId.'/grade', ['score' => '1', 'feedback' => 'Cố gắng thêm']);
        }
        $this->actingAs($this->student)->get($result)->assertOk()
            // single 2 + essay 1; the speaking answer was left blank, so the system gave it 0.
            ->assertSeeText('3 / 10')->assertSeeText('Giải thích bí mật')->assertSeeText('Cố gắng thêm')->assertSeeText(__('lf.LF_assessment_result_failed'));

        [$hidden] = $this->quiz(['title' => 'Đề ẩn điểm', 'show_result_mode' => 'hidden']);
        $hiddenAttempt = $this->finishedAttempt($this->register($hidden));
        $this->actingAs($this->student)->get(self::SITE.'/assessments/attempts/'.$hiddenAttempt.'/result')->assertOk()
            ->assertSeeText(__('lf.LF_assessment_learner_result_hidden'))->assertDontSeeText('Giải thích bí mật');
    }

    /** "Chỉ điểm" keeps the answers and the points of each question back, never what the teacher wrote (guide 7.2). */
    public function test_score_only_shows_the_teachers_comments_but_no_answers_or_question_points(): void
    {
        [$quiz] = $this->quiz(['title' => 'Bài tập chỉ hiện điểm', 'assessment_type' => 'exercise', 'show_result_mode' => 'score_only']);
        $attempt = $this->finishedAttempt($this->register($quiz));
        $result = self::SITE.'/assessments/attempts/'.$attempt.'/result';
        $this->actingAs($this->student)->get($result)->assertOk()->assertDontSee('data-result-comments', false);

        $essay = (int) DB::table('core_assessment_answers')->where('attempt_id', $attempt)->where('grading_status', 'pending')->value('id');
        $grade = self::ADMIN.'/results/'.$attempt.'/answers/'.$essay.'/grade';
        $this->actingAs($this->admin)->post($grade, ['score' => '1', 'feedback' => 'Cần thêm <b>từ nối</b>'])->assertSessionHasNoErrors();
        $this->assertSame('graded', DB::table('core_assessment_attempts')->where('id', $attempt)->value('status'));

        $this->actingAs($this->student)->get($result)->assertOk()->assertSee('data-result-comments', false)
            ->assertSeeText('3 / 10')
            ->assertSeeText([__('lf.LF_assessment_learner_teacher_feedback'), 'Viết đoạn văn', 'Cần thêm <b>từ nối</b>'])
            // Only the question commented on, without its points; no answer, explanation or model answer.
            ->assertDontSeeText('Chọn đáp án đúng')->assertDontSeeText('Giải thích bí mật')->assertDontSeeText('Đáp án mẫu bí mật')
            ->assertDontSeeText(__('lf.LF_assessment_result_points', ['score' => '1', 'max' => '4']))
            ->assertDontSee('data-result-summary', false);

        // Graded again without a comment: nothing to show.
        $this->actingAs($this->admin)->post($grade, ['score' => '2', 'feedback' => ''])->assertSessionHasNoErrors();
        $this->actingAs($this->student)->get($result)->assertOk()->assertSeeText('4 / 10')->assertDontSee('data-result-comments', false);
    }

    public function test_an_overdue_attempt_is_closed_as_timed_out(): void
    {
        [$quiz, $q] = $this->quiz(['title' => 'Đề 10 phút', 'duration_minutes' => '10', 'max_attempts' => '2']);
        $registration = $this->register($quiz);
        $this->actingAs($this->student)->post(self::SITE.'/assessments/registrations/'.$registration.'/start');
        $attempt = (int) DB::table('core_assessment_attempts')->value('id');
        $vq = DB::table('core_assessment_quiz_version_questions')->get()->keyBy('question_id');
        $this->actingAs($this->student)->get(self::SITE.'/assessments/attempts/'.$attempt)->assertOk()->assertSee('data-remaining="600"', false)->assertSee('data-total="', false);

        $this->travel(11)->minutes();
        $this->actingAs($this->student)->postJson(self::SITE.'/assessments/attempts/'.$attempt.'/answers',
            ['question' => $vq[$q['single']]->id, 'option_keys' => [2]], self::AJAX)->assertStatus(409);
        // Essay and speaking were left blank, so the system graded them 0 and nothing waits for a teacher.
        $this->assertSame(['graded', 'timeout'], [
            DB::table('core_assessment_attempts')->value('status'), DB::table('core_assessment_attempts')->value('submit_reason'),
        ]);
        $this->actingAs($this->student)->get(self::SITE.'/my-courses?tab=exams')->assertOk()->assertSeeText(__('lf.LF_assessment_learner_retry'));
    }

    public function test_overdue_attempts_are_closed_by_the_scheduled_task_at_their_deadline(): void
    {
        [$quiz] = $this->quiz(['title' => 'Đề bỏ dở', 'duration_minutes' => '10']);
        $registration = $this->register($quiz);
        $this->actingAs($this->student)->post(self::SITE.'/assessments/registrations/'.$registration.'/start');
        $attempt = DB::table('core_assessment_attempts')->sole();

        // Within the deadline and its grace nothing is touched.
        $this->travel(10)->minutes();
        $this->artisan('assessment:close-overdue')->expectsOutput('Timed out 0 attempt(s).')->assertSuccessful();
        $this->assertSame('in_progress', DB::table('core_assessment_attempts')->value('status'));

        // The student never comes back; days later the task closes it, dated at its deadline.
        $this->travel(3)->days();
        $this->artisan('assessment:close-overdue')->expectsOutput('Timed out 1 attempt(s).')->assertSuccessful();
        $closed = DB::table('core_assessment_attempts')->sole();
        $this->assertSame(['graded', 'timeout', 600], [$closed->status, $closed->submit_reason, (int) $closed->time_spent_seconds]);
        $this->assertSame(strtotime((string) $attempt->deadline_at), strtotime((string) $closed->submitted_at));
        $this->assertSame('exhausted', DB::table('core_assessment_quiz_registrations')->where('id', $registration)->value('status'));
        $this->artisan('assessment:close-overdue')->expectsOutput('Timed out 0 attempt(s).')->assertSuccessful();
    }

    public function test_republishing_with_fewer_attempts_exhausts_registrations_that_used_them_all(): void
    {
        [$quiz] = $this->quiz(['title' => 'Đề hai lượt', 'max_attempts' => '2']);
        $used = $this->register($quiz);
        $this->finishedAttempt($used);
        $busy = $this->createUser($this->customerId, 'student', 'Học viên đang làm');
        $this->actingAs($busy)->post(self::SITE.'/assessments/'.$quiz.'/register');
        $busyRegistration = (int) DB::table('core_assessment_quiz_registrations')->where('student_id', $busy->id)->value('id');
        $this->actingAs($busy)->post(self::SITE.'/assessments/registrations/'.$busyRegistration.'/start');
        $fresh = $this->createUser($this->customerId, 'student', 'Học viên chưa làm');
        $this->actingAs($fresh)->post(self::SITE.'/assessments/'.$quiz.'/register');

        $this->actingAs($this->admin)->putJson(self::ADMIN.'/quizzes/'.$quiz, [
            'title' => 'Đề hai lượt', 'assessment_type' => 'exam', 'duration_minutes' => '60', 'max_attempts' => '1', 'pass_score_percentage' => '60', 'show_result_mode' => 'immediately',
        ], self::AJAX)->assertSuccessful();
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$quiz.'/publish')->assertSessionHasNoErrors();

        $status = fn (int $studentId) => DB::table('core_assessment_quiz_registrations')->where('student_id', $studentId)->orderBy('id')->pluck('status')->all();
        $this->assertSame(['exhausted'], $status($this->student->id));
        // An open attempt finishes first; its submit exhausts the registration as before.
        $this->assertSame(['active'], $status($busy->id));
        $this->assertSame(['active'], $status($fresh->id));

        // A quiz is registered for once (ADR-0036 D4.9): the number of attempts is a limit, not a counter that a new
        // registration resets. More attempts come from a teacher giving the quiz.
        $this->actingAs($this->student)->post(self::SITE.'/assessments/'.$quiz.'/register')->assertSessionHasErrors();
        $this->assertSame(['exhausted'], $status($this->student->id));
        // An exam is either open for registration or given, never both (D4.10).
        $this->assignQuiz($this->admin, $quiz, [$this->student])->assertUnprocessable()->assertJsonValidationErrors('quiz_id');
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$quiz.'/registration', ['open' => '0'])->assertSessionHasNoErrors();
        $this->assignQuiz($this->admin, $quiz, [$this->student])->assertCreated();
        $this->assertSame(['exhausted', 'active'], $status($this->student->id));
        $this->assertSame('assigned', DB::table('core_assessment_quiz_registrations')->where('student_id', $this->student->id)->orderByDesc('id')->value('source'));
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$quiz.'/registration', ['open' => '1'])->assertSessionHasErrors('status');
        $this->assertFalse((bool) DB::table('core_assessment_quizzes')->where('id', $quiz)->value('registration_open'));
    }

    public function test_an_archived_quiz_shows_as_discontinued_and_keeps_the_registration(): void
    {
        [$quiz] = $this->quiz(['title' => 'Đề sẽ ngừng']);
        $registration = $this->register($quiz);
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$quiz.'/archive')->assertSessionHasNoErrors();

        $this->assertSame('active', DB::table('core_assessment_quiz_registrations')->where('id', $registration)->value('status'));
        $this->actingAs($this->student)->get(self::SITE.'/my-courses?tab=exams')->assertOk()->assertSeeText(__('lf.LF_my_learning_exam_quiz_archived'));
        $this->actingAs($this->student)->get(self::SITE.'/my-courses?tab=exams')->assertOk()->assertSeeText(__('lf.LF_my_learning_exam_quiz_archived'));
    }

    /** A textarea posts line breaks as CRLF where maxlength counted one each; Làm lại shows only while start() allows it. */
    public function test_a_full_length_essay_with_line_breaks_submits_and_retry_follows_what_start_allows(): void
    {
        [$quiz, $q] = $this->quiz(['title' => 'Đề hai lượt', 'max_attempts' => '2']);
        $registration = $this->register($quiz);
        $this->actingAs($this->student)->post(self::SITE.'/assessments/registrations/'.$registration.'/start');
        $attempt = (int) DB::table('core_assessment_attempts')->value('id');
        $essay = (int) DB::table('core_assessment_quiz_version_questions')->where('question_id', $q['essay'])->value('id');
        $typed = str_repeat('a', 9995).str_repeat("\n", 10).str_repeat('a', 9995);

        $this->actingAs($this->student)->post(self::SITE.'/assessments/attempts/'.$attempt.'/submit', ['answers' => [
            $essay => ['present' => '1', 'text' => str_replace("\n", "\r\n", $typed)],
        ]])->assertSessionHasNoErrors()->assertRedirect(self::SITE.'/assessments/attempts/'.$attempt.'/result');
        $this->assertSame($typed, DB::table('core_assessment_answers')->where('quiz_version_question_id', $essay)->value('answer_text'));
        $this->assertSame('submitted', DB::table('core_assessment_attempts')->where('id', $attempt)->value('status'));

        $result = self::SITE.'/assessments/attempts/'.$attempt.'/result';
        $this->actingAs($this->student)->get($result)->assertOk()->assertSeeText(__('lf.LF_assessment_learner_retry'));
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$quiz.'/archive')->assertSessionHasNoErrors();
        $this->actingAs($this->student)->get($result)->assertOk()->assertDontSeeText(__('lf.LF_assessment_learner_retry'));
    }

    /** A tab left open since before answers were given elsewhere submits only what it changed itself. */
    public function test_submitting_from_an_older_tab_keeps_answers_given_in_another_tab(): void
    {
        [$quiz, $q] = $this->quiz(['title' => 'Đề hai tab']);
        $registration = $this->register($quiz);
        $this->actingAs($this->student)->post(self::SITE.'/assessments/registrations/'.$registration.'/start');
        $attempt = (int) DB::table('core_assessment_attempts')->value('id');
        $vq = DB::table('core_assessment_quiz_version_questions')->get()->keyBy('question_id');
        [$single, $short, $essay] = [$vq[$q['single']]->id, $vq[$q['short']]->id, $vq[$q['essay']]->id];

        // The older tab: the page as loaded before anything was answered.
        $page = $this->actingAs($this->student)->get(self::SITE.'/assessments/attempts/'.$attempt)->assertOk()->getContent();
        $saved = fn (int $id) => preg_match('/name="answers\['.$id.'\]\[saved\]" value="([^"]+)"/', $page, $m) ? $m[1] : $this->fail('no saved field');

        // The newer tab answers two questions.
        $save = self::SITE.'/assessments/attempts/'.$attempt.'/answers';
        $this->actingAs($this->student)->postJson($save, ['question' => $single, 'option_keys' => [2]], self::AJAX)
            ->assertOk()->assertJsonStructure(['saved_at', 'fingerprint']);
        $this->actingAs($this->student)->postJson($save, ['question' => $short, 'text' => 'seoul'], self::AJAX)->assertOk();

        // The older tab submits its stale form, with one answer it did change.
        $this->actingAs($this->student)->post(self::SITE.'/assessments/attempts/'.$attempt.'/submit', ['answers' => [
            $single => ['present' => '1', 'saved' => $saved($single)],
            $short => ['present' => '1', 'text' => '', 'saved' => $saved($short)],
            $essay => ['present' => '1', 'text' => 'Bài viết ở tab cũ', 'saved' => $saved($essay)],
        ]])->assertRedirect(self::SITE.'/assessments/attempts/'.$attempt.'/result');

        $answers = DB::table('core_assessment_answers')->get()->keyBy('quiz_version_question_id');
        $this->assertSame('[2]', $answers[$single]->selected_option_keys);
        $this->assertSame('seoul', $answers[$short]->answer_text);
        $this->assertSame('Bài viết ở tab cũ', $answers[$essay]->answer_text);
        $this->assertSame([true, true], [(bool) $answers[$single]->is_correct, (bool) $answers[$short]->is_correct]);
    }

    public function test_short_answers_match_whatever_the_keyboard_sends_for_spaces_and_accents(): void
    {
        $question = (object) ['question_type' => 'short_answer', 'correct_answer_snapshot' => json_encode(['accepted' => ['Việt Nam', 'x²']])];
        $correct = fn (string $typed) => app(AssessmentAttemptService::class)
            ->ratio($question, (object) ['answer_text' => $typed]) === 1.0;

        // Combining marks (as some keyboards send them), a no-break space and full-width IME spaces.
        $this->assertTrue($correct("Vie\u{0302}\u{0323}t Nam"));
        $this->assertTrue($correct("\u{3000}việt\u{00A0}\u{00A0}NAM\u{3000}"));
        $this->assertTrue($correct('x²'));
        $this->assertFalse($correct('x2'));
        $this->assertFalse($correct('Viet Nam'));
        $this->assertFalse($correct("\u{3000}"));
    }

    public function test_short_answers_take_full_width_characters_and_either_tone_placement(): void
    {
        // ADR-0036 Amendment 1.17.
        $text = (object) ['question_type' => 'short_answer', 'correct_answer_snapshot' => json_encode(['accepted' => ['hòa bình', 'thuỷ', 'ABC 12', 'của']])];
        $number = (object) ['question_type' => 'short_answer', 'correct_answer_snapshot' => json_encode(['numbers' => ['12.5'], 'tolerance' => null])];
        $correct = fn (object $question, string $typed) => app(AssessmentAttemptService::class)
            ->ratio($question, (object) ['answer_text' => $typed]) === 1.0;

        // The other tone placement of oa, oe, uy at the end of a word, and full-width letters and digits.
        $this->assertTrue($correct($text, 'Hoà bình'));
        $this->assertTrue($correct($text, 'thủy'));
        $this->assertTrue($correct($text, 'ＡＢＣ　１２'));
        $this->assertTrue($correct($number, '１２，５'));
        // Not other vowel pairs: "cuả" is a typo of "của", not another spelling.
        $this->assertFalse($correct($text, 'cuả'));
        $this->assertFalse($correct($text, 'hoa bình'));
    }

    public function test_media_links_of_a_timed_attempt_last_until_its_deadline_and_can_be_renewed(): void
    {
        [$quiz] = $this->quiz(['title' => 'Đề Nghe 60 phút', 'duration_minutes' => '60']);
        $this->actingAs($this->admin)->post(self::ADMIN.'/questions', [
            'question_type' => 'single_choice', 'status' => 'published', 'default_points' => '1', 'prompt' => 'Nhìn hình',
            'options' => [['text' => 'A', 'correct' => 1], ['text' => 'B', 'correct' => 0]],
            'prompt_image_file' => UploadedFile::fake()->image('hinh.png', 40, 30),
        ], self::AJAX)->assertCreated();
        $question = (int) DB::table('core_assessment_questions')->max('id');
        $media = (int) DB::table('core_assessment_question_media')->where('question_id', $question)->value('media_file_id');
        $this->assertSame('ready', DB::table('media_files')->where('id', $media)->value('status'));
        $section = (int) DB::table('core_assessment_quiz_sections')->where('quiz_id', $quiz)->value('id');
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/quizzes/'.$quiz.'/questions', ['quiz_section_id' => $section, 'question_ids' => [$question]], self::AJAX)->assertCreated();
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$quiz.'/publish')->assertSessionHasNoErrors();

        $registration = $this->register($quiz);
        $this->actingAs($this->student)->post(self::SITE.'/assessments/registrations/'.$registration.'/start');
        $attempt = DB::table('core_assessment_attempts')->sole();
        $deadline = strtotime((string) $attempt->deadline_at) + 30;

        $page = $this->actingAs($this->student)->get(self::SITE.'/assessments/attempts/'.$attempt->id)->assertOk()
            ->assertSee('data-exam-media="'.$media.'"', false)->getContent();
        $this->assertMatchesRegularExpression('/data-exam-media="'.$media.'" src="[^"]*expires='.$deadline.'/', html_entity_decode($page));

        $renew = self::SITE.'/assessments/attempts/'.$attempt->id.'/media';
        $urls = $this->actingAs($this->student)->getJson($renew, self::AJAX)->assertOk()->json('urls');
        $this->assertSame([(string) $media], array_map('strval', array_keys($urls)));
        $this->assertStringContainsString('expires='.$deadline, $urls[$media]);
        $other = $this->createUser($this->customerId, 'student');
        $this->actingAs($other)->getJson($renew, self::AJAX)->assertNotFound();

        $this->actingAs($this->student)->post(self::SITE.'/assessments/attempts/'.$attempt->id.'/submit', ['answers' => []]);
        $this->actingAs($this->student)->getJson($renew, self::AJAX)->assertStatus(409);
    }

    public function test_learning_results_never_show_a_score_the_student_may_not_see_yet(): void
    {
        // Shown at once (2 / 10 while the essay waits), and hidden until graded.
        [$shown] = $this->quiz(['title' => 'Đề công bố ngay', 'show_result_mode' => 'immediately']);
        [$hidden] = $this->quiz(['title' => 'Đề chờ chấm', 'show_result_mode' => 'after_grading']);
        $shownAttempt = $this->finishedAttempt($this->register($shown));
        $hiddenAttempt = $this->finishedAttempt($this->register($hidden));
        $this->assertSame(['submitted', 'submitted'], DB::table('core_assessment_attempts')->orderBy('id')->pluck('status')->all());

        $page = $this->actingAs($this->student)->get(self::SITE.'/my-courses?tab=results&view=exams')->assertOk()
            ->assertSee('data-results-summary="exams"', false)->getContent();
        $this->assertMatchesRegularExpression('#'.preg_quote(__('lf.LF_my_learning_results_exams_submitted')).'</dt>\s*<dd><strong>2/2</strong>#', $page);
        // The average takes each quiz's điểm chính thức (ADR-0036 Amendment 1.14, D9.7): a graded attempt only, so none yet.
        $this->assertMatchesRegularExpression('#'.preg_quote(__('lf.LF_my_learning_results_average_latest')).'</dt>\s*<dd><strong>—</strong>#', $page);
        $this->assertStringContainsString('/assessments/attempts/'.$shownAttempt.'/result">2 / 10 (20%)</a>', $page);
        $this->assertMatchesRegularExpression('#/assessments/attempts/'.$hiddenAttempt.'/result" class="student-results__note">'
            .preg_quote(__('lf.LF_my_learning_results_not_published'), '#').'#', $page);
        // The latest of the shown test, no điểm chính thức while its essay waits; the hidden test's row carries no score.
        $this->assertSame(1, substr_count($page, '2 / 10 (20%)'));
        $hiddenRegistration = (int) DB::table('core_assessment_quiz_registrations')->where('quiz_id', $hidden)->value('id');
        $this->assertMatchesRegularExpression('#data-results-row="'.$hiddenRegistration.'">((?!</tr>).)*</tr>#s', $page);
        preg_match('#data-results-row="'.$hiddenRegistration.'">((?!</tr>).)*</tr>#s', $page, $row);
        $this->assertStringNotContainsString('/ 10', $row[0]);
        $this->assertStringNotContainsString('%', $row[0]);
    }

    public function test_my_courses_lists_the_learners_tests_with_start_and_result(): void
    {
        [$quiz] = $this->quiz(['title' => 'Đề trong khóa của tôi']);
        $registration = $this->register($quiz);

        $current = $this->actingAs($this->student)->get(self::SITE.'/my-courses?tab=exams')->assertOk()->getContent();
        $this->assertStringContainsString('data-learn-exam="'.$registration.'"', $current);
        $this->assertStringContainsString('Đề trong khóa của tôi', $current);
        $this->assertStringContainsString(route('student.assessments.start', $registration), $current);
        // No label for a test that can just be taken (Owner 2026-12-17).
        $this->assertStringNotContainsString('data-learn-exam-in-progress', $current);
        // An attempt in progress: "Đang làm dở" after the attempts, no state box over the buttons.
        $this->actingAs($this->student)->post(self::SITE.'/assessments/registrations/'.$registration.'/start');
        $open = $this->actingAs($this->student)->get(self::SITE.'/my-courses?tab=exams')->assertOk()->getContent();
        $this->assertStringContainsString('data-learn-exam-in-progress>'.__('lf.LF_my_learning_exam_in_progress').'<', $open);
        $this->assertStringNotContainsString('data-learn-exam-state', $open);
        // Neither title nor cover leads elsewhere (Owner 2026-12-15): the card's buttons are its actions.
        $this->assertStringNotContainsString('href="'.route('student.assessments.history', $registration).'"', $current);

        $attempt = $this->finishedAttempt($registration);
        // One attempt allowed: the registration is used up and moves to the second view, with its result.
        $this->actingAs($this->student)->get(self::SITE.'/my-courses?tab=exams')->assertOk()
            ->assertDontSee('data-learn-exam="'.$registration.'"', false);
        $ended = $this->actingAs($this->student)->get(self::SITE.'/my-courses?tab=exams&view=ended')->assertOk()->getContent();
        $this->assertStringContainsString('data-learn-exam="'.$registration.'"', $ended);
        $this->assertStringContainsString('/assessments/attempts/'.$attempt.'/result', $ended);
        $this->assertStringNotContainsString('data-learn-exam-start', $ended);
        $this->assertStringContainsString('data-learn-exam-result', $ended);
        // Used up: a grey label after the attempts, as "Đang làm dở", not a box over the buttons (Owner 2026-12-17).
        $this->assertMatchesRegularExpression('#data-learn-exam-ended>[^<]+<#', $ended);
        $this->assertStringNotContainsString('data-learn-exam-state', $ended);

        $other = $this->createUser($this->customerId, 'student');
        $this->actingAs($other)->get(self::SITE.'/my-courses?tab=exams&view=ended')->assertOk()
            ->assertDontSee('data-learn-exam="'.$registration.'"', false);
    }

    public function test_ended_tests_leave_out_cancelled_copies_of_a_test_shown_elsewhere(): void
    {
        [$quiz] = $this->quiz(['title' => 'Đề giao lại']);
        $registration = $this->register($quiz);
        // Two cancelled copies never taken, as an assignment cancelled and given again leaves them.
        $row = (array) DB::table('core_assessment_quiz_registrations')->find($registration);
        $copy = function (array $changes) use ($row): int {
            unset($row['id'], $row['active_flag'], $row['assignment_key']);

            return (int) DB::table('core_assessment_quiz_registrations')->insertGetId(array_merge($row, ['status' => 'cancelled'], $changes));
        };
        $older = $copy(['registered_at' => now()->subDays(2)]);
        $newer = $copy(['registered_at' => now()->subDay()]);
        $ended = fn () => $this->actingAs($this->student)->get(self::SITE.'/my-courses?tab=exams&view=ended')->assertOk()->getContent();

        // The test is still open: no cancelled copy of it in Đã kết thúc (rà UI 2026-12-17).
        $page = $ended();
        $this->assertStringNotContainsString('data-learn-exam="'.$older.'"', $page);
        $this->assertStringNotContainsString('data-learn-exam="'.$newer.'"', $page);

        // Every registration cancelled: the newest blank one stays, so the learner sees it was cancelled.
        DB::table('core_assessment_quiz_registrations')->where('id', $registration)->update(['status' => 'cancelled', 'registered_at' => now()->subDays(3)]);
        $page = $ended();
        $this->assertSame(1, substr_count($page, 'data-learn-exam="'));
        $this->assertStringContainsString('data-learn-exam="'.$newer.'"', $page);

        // A cancelled one that was taken keeps its results and stands for the test: the blank copy goes.
        DB::table('core_assessment_quiz_registrations')->where('id', $older)->update(['attempts_used' => 1]);
        $page = $ended();
        $this->assertStringContainsString('data-learn-exam="'.$older.'"', $page);
        $this->assertStringNotContainsString('data-learn-exam="'.$newer.'"', $page);
    }

    public function test_the_exams_filter_offers_the_categories_of_the_tests_shown(): void
    {
        $category = fn (string $name): int => DB::table('core_assessment_categories')->insertGetId([
            'customer_id' => $this->customerId, 'name' => $name, 'slug' => Str::slug($name), 'sort_order' => 1,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        [$math] = $this->quiz(['title' => 'Đề Toán']);
        [$english] = $this->quiz(['title' => 'Đề Tiếng Anh']);
        [$loose] = $this->quiz(['title' => 'Đề chưa xếp danh mục']);
        DB::table('core_assessment_quizzes')->where('id', $math)->update(['category_id' => $category('Toán 7')]);
        DB::table('core_assessment_quizzes')->where('id', $english)->update(['category_id' => $category('Tiếng Anh 7')]);
        $category('Danh mục không có đề');
        $mathRegistration = $this->register($math);
        $this->register($english);
        $this->register($loose);

        $html = $this->actingAs($this->student)->get(self::SITE.'/my-courses?tab=exams')->assertOk()->getContent();
        preg_match('#<select id="learn-filter-category".*?</select>#s', $html, $select);
        preg_match_all('#<option value="([^"]*)"#', $select[0] ?? '', $options);
        $this->assertSame(['', 'Tiếng Anh 7', 'Toán 7'], $options[1]);
        // Each card names its Danh mục; a test without one shows none.
        preg_match_all('#data-learn-exam-category title="([^"]*)"#', $html, $chips);
        $this->assertEqualsCanonicalizing(['Toán 7', 'Tiếng Anh 7'], $chips[1]);

        $html = $this->actingAs($this->student)->get(self::SITE.'/my-courses?tab=exams&category='.rawurlencode('Toán 7'))->assertOk()->getContent();
        preg_match_all('#data-learn-exam="(\d+)"#', $html, $cards);
        $this->assertSame([(string) $mathRegistration], array_values(array_unique($cards[1])));
    }

    // ---- fixtures ----

    /** @return array{0: int, 1: array<string, int>} a published quiz with one question of each type (10 points) */
    private function quiz(array $settings, bool $open = true): array
    {
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/quizzes', $settings + [
            'assessment_type' => 'exam', 'duration_minutes' => '60', 'max_attempts' => '1', 'pass_score_percentage' => '60', 'show_result_mode' => 'immediately',
        ], self::AJAX)->assertCreated();
        $quiz = (int) DB::table('core_assessment_quizzes')->max('id');
        $make = function (array $payload): int {
            $this->actingAs($this->admin)->postJson(self::ADMIN.'/questions', $payload + ['status' => 'published', 'default_points' => '1'], self::AJAX)->assertCreated();

            return (int) DB::table('core_assessment_questions')->max('id');
        };
        $q = [
            'single' => $make(['question_type' => 'single_choice', 'default_points' => '2', 'prompt' => 'Chọn đáp án đúng',
                'explanation' => 'Giải thích bí mật', 'options' => [['text' => 'Sai', 'correct' => 0], ['text' => 'Đúng', 'correct' => 1]]]),
            'multiple' => $make(['question_type' => 'multiple_choice', 'prompt' => 'Chọn các đáp án đúng',
                'options' => [['text' => 'A', 'correct' => 1], ['text' => 'B', 'correct' => 1], ['text' => 'C', 'correct' => 0]]]),
            'true_false' => $make(['question_type' => 'true_false', 'prompt' => 'Seoul là thủ đô', 'true_false_answer' => 'true']),
            'short' => $make(['question_type' => 'short_answer', 'prompt' => 'Thủ đô Hàn Quốc', 'accepted_answers' => ['Seoul', '서울']]),
            'essay' => $make(['question_type' => 'essay', 'default_points' => '4', 'prompt' => 'Viết đoạn văn', 'reference_answer' => 'Đáp án mẫu bí mật']),
            'speaking' => $make(['question_type' => 'speaking', 'prompt' => 'Giới thiệu bản thân']),
        ];
        $section = (int) DB::table('core_assessment_quiz_sections')->where('quiz_id', $quiz)->value('id');
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/quizzes/'.$quiz.'/questions', ['quiz_section_id' => $section, 'question_ids' => array_values($q)], self::AJAX)->assertCreated();
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$quiz.'/publish')->assertSessionHasNoErrors();
        if ($open) {
            $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$quiz.'/registration', ['open' => '1'])->assertSessionHasNoErrors();
        }

        return [$quiz, $q];
    }

    private function register(int $quizId): int
    {
        $this->actingAs($this->student)->post(self::SITE.'/assessments/'.$quizId.'/register')->assertSessionHasNoErrors();

        return (int) DB::table('core_assessment_quiz_registrations')->where('quiz_id', $quizId)->where('status', 'active')->value('id');
    }

    /** Starts and submits an attempt with the single-choice question answered right (2 points). */
    private function finishedAttempt(int $registrationId): int
    {
        $this->actingAs($this->student)->post(self::SITE.'/assessments/registrations/'.$registrationId.'/start');
        $attempt = (int) DB::table('core_assessment_attempts')->where('quiz_registration_id', $registrationId)->value('id');
        $single = DB::table('core_assessment_quiz_version_questions as vq')
            ->join('core_assessment_attempts as a', 'a.quiz_version_id', '=', 'vq.quiz_version_id')
            ->where('a.id', $attempt)->where('vq.question_type', 'single_choice')->value('vq.id');
        $essay = DB::table('core_assessment_quiz_version_questions as vq')
            ->join('core_assessment_attempts as a', 'a.quiz_version_id', '=', 'vq.quiz_version_id')
            ->where('a.id', $attempt)->where('vq.question_type', 'essay')->value('vq.id');
        $this->actingAs($this->student)->post(self::SITE.'/assessments/attempts/'.$attempt.'/submit', ['answers' => [
            $single => ['present' => '1', 'option_keys' => ['2']],
            $essay => ['present' => '1', 'text' => 'Bài viết'],
        ]]);

        return $attempt;
    }

    private function createTenant(string $slug): int
    {
        return DB::table('saas_customers')->insertGetId([
            'name' => $slug, 'slug' => $slug, 'subdomain' => $slug, 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function createUser(int $customerId, string $role, ?string $name = null): User
    {
        return User::forceCreate([
            'customer_id' => $customerId,
            'name' => $name ?? ucfirst(str_replace('_', ' ', $role)).' '.uniqid(),
            'email' => $role.'-'.$customerId.'-'.uniqid().'@example.test',
            'password' => Hash::make('password123'),
            'role' => $role,
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
    }
}
