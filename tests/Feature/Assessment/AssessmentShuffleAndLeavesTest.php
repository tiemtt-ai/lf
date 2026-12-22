<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use App\Services\Assessment\AssessmentAttemptLeaveService;
use App\Services\Assessment\AssessmentPaperOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * ADR-0036 Amendment 1.2 (đợt 3A): trộn thứ tự câu trong từng phần và lựa chọn trắc nghiệm, chốt riêng cho mỗi lượt
 * làm (D10.6); ghi lại và nhắc khi học viên rời trang lúc làm Đề thi (D10.7).
 */
class AssessmentShuffleAndLeavesTest extends TestCase
{
    use AssignsQuizzes, RefreshDatabase;

    private const ADMIN = 'https://tenant-a.localhost/admin/assessments';

    private const SITE = 'https://tenant-a.localhost';

    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];

    private int $customerId;

    private User $admin;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'https://localhost', 'app.base_domain' => 'localhost', 'app.tenant_scheme' => 'https']);
        $this->customerId = DB::table('saas_customers')->insertGetId([
            'name' => 'tenant-a', 'slug' => 'tenant-a', 'subdomain' => 'tenant-a', 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->admin = $this->createUser('customer_admin');
        $this->student = $this->createUser('student');
    }

    public function test_the_settings_follow_the_mode_and_are_frozen_with_the_version(): void
    {
        // An exam opens with both on, an exercise with both off; the author may change them.
        $form = $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/create', self::AJAX)->assertOk()
            ->assertSee('name="shuffle_questions"', false)->assertSee('name="shuffle_options"', false);
        $this->assertStringContainsString('\\u0022exam\\u0022:{\\u0022duration_minutes\\u0022:60,\\u0022max_attempts\\u0022:1,\\u0022show_result_mode\\u0022:\\u0022after_grading\\u0022,\\u0022listen_limit\\u0022:2,\\u0022shuffle_questions\\u0022:true,\\u0022shuffle_options\\u0022:true,', $form->getContent());

        $keep = $this->choiceQuestion(['keep_option_order' => '1']);
        $plain = $this->choiceQuestion();
        $this->assertSame([1, 0], [(int) DB::table('core_assessment_questions')->where('id', $keep)->value('keep_option_order'),
            (int) DB::table('core_assessment_questions')->where('id', $plain)->value('keep_option_order')]);
        // Only a choice question keeps it.
        $essay = $this->question(['question_type' => 'essay', 'prompt' => 'Viết', 'keep_option_order' => '1', 'scoring_method' => null]);
        $this->assertSame(0, (int) DB::table('core_assessment_questions')->where('id', $essay)->value('keep_option_order'));

        $quiz = $this->quiz([$keep, $plain], ['shuffle_questions' => '1', 'shuffle_options' => '0']);
        $row = DB::table('core_assessment_quizzes')->find($quiz);
        $version = DB::table('core_assessment_quiz_versions')->find($row->current_version_id);
        $this->assertSame([1, 0, 1, 0], [(int) $row->shuffle_questions, (int) $row->shuffle_options, (int) $version->shuffle_questions, (int) $version->shuffle_options]);
        $snapshots = DB::table('core_assessment_quiz_version_questions')->where('quiz_version_id', $version->id)->pluck('question_snapshot', 'question_id');
        $this->assertTrue(json_decode($snapshots[$keep], true)['keep_option_order']);
        $this->assertArrayNotHasKey('keep_option_order', json_decode($snapshots[$plain], true));
        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/'.$quiz)->assertOk()->assertSeeText(__('lf.LF_assessment_quiz_shuffle_questions_only'));

        // Changing a setting is a draft change; saving the same settings is not.
        $settings = ['title' => $row->title, 'assessment_type' => 'exam', 'duration_minutes' => '60', 'max_attempts' => '1',
            'show_result_mode' => 'after_grading', 'shuffle_questions' => '1'];
        $this->actingAs($this->admin)->putJson(self::ADMIN.'/quizzes/'.$quiz, $settings, self::AJAX)->assertSuccessful();
        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/'.$quiz)->assertDontSeeText(__('lf.LF_assessment_quiz_unpublished_changes'));
        $this->travel(2)->seconds();
        $this->actingAs($this->admin)->putJson(self::ADMIN.'/quizzes/'.$quiz, ['shuffle_options' => '1'] + $settings, self::AJAX)->assertSuccessful();
        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/'.$quiz)->assertSeeText(__('lf.LF_assessment_quiz_unpublished_changes'));

        // A copy keeps them; a Bài thi tổ hợp never has them.
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/quizzes/'.$quiz.'/duplicate', ['content' => 'with_questions'], self::AJAX)->assertSuccessful();
        $copy = DB::table('core_assessment_quizzes')->orderByDesc('id')->first();
        $this->assertSame([1, 1], [(int) $copy->shuffle_questions, (int) $copy->shuffle_options]);
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/quizzes', ['title' => 'Tổ hợp', 'quiz_kind' => 'composite', 'assessment_type' => 'exam',
            'max_attempts' => '1', 'show_result_mode' => 'after_grading', 'shuffle_questions' => '1', 'shuffle_options' => '1'], self::AJAX)->assertCreated();
        $composite = DB::table('core_assessment_quizzes')->orderByDesc('id')->first();
        $this->assertSame(['composite', 0, 0], [$composite->quiz_kind, (int) $composite->shuffle_questions, (int) $composite->shuffle_options]);
    }

    public function test_questions_move_within_their_section_and_a_passage_moves_whole(): void
    {
        $question = fn (int $id, int $section, ?int $passage = null) => (object) ['id' => $id, 'section_key' => $section, 'passage_id' => $passage,
            'question_type' => 'single_choice', 'question_snapshot' => json_encode($id === 4 ? ['keep_option_order' => true] : []),
            'options_snapshot' => json_encode([['key' => 1, 'label' => 'A', 'text' => 'x'], ['key' => 2, 'label' => 'B', 'text' => 'y'], ['key' => 3, 'label' => 'C', 'text' => 'z']])];
        $questions = collect([$question(1, 1), $question(2, 1, 50), $question(3, 1, 50), $question(4, 1), $question(5, 2), $question(6, 2), $question(7, 2, 60)]);
        $version = (object) ['shuffle_questions' => true, 'shuffle_options' => true];

        $this->assertNull(AssessmentPaperOrder::draw((object) ['shuffle_questions' => false, 'shuffle_options' => false], $questions));
        for ($run = 0; $run < 30; $run++) {
            $paper = json_decode(AssessmentPaperOrder::draw($version, $questions), true);
            $order = $paper['questions'];
            $this->assertEqualsCanonicalizing([1, 2, 3, 4], array_slice($order, 0, 4));
            $this->assertEqualsCanonicalizing([5, 6, 7], array_slice($order, 4));
            $this->assertSame(array_search(2, $order, true) + 1, array_search(3, $order, true));
            $this->assertArrayNotHasKey('4', $paper['options']);
            $this->assertEqualsCanonicalizing([1, 2, 3], $paper['options']['1']);
        }

        // Applied: the order, the numbers and the letters follow the positions; keys stay.
        $shown = AssessmentPaperOrder::apply($questions, json_encode(['questions' => [6, 7, 5, 4, 2, 3, 1], 'options' => ['1' => [3, 1, 2], '4' => [3, 2, 1]]]));
        $this->assertSame([4, 2, 3, 1, 6, 7, 5], $shown->pluck('id')->all(), 'sections keep their order');
        $this->assertSame(range(1, 7), $shown->pluck('sort_order')->all());
        $first = json_decode($shown->firstWhere('id', 1)->options_snapshot, true);
        $this->assertSame([[3, 'A', 'z'], [1, 'B', 'x'], [2, 'C', 'y']], array_map(fn ($o) => [$o['key'], $o['label'], $o['text']], $first));
        $this->assertSame([1, 2, 3], array_column(json_decode($shown->firstWhere('id', 4)->options_snapshot, true), 'key'), 'kept order');
        // A question the order does not name comes last in its section.
        $this->assertSame([4, 1, 2, 3, 6, 5, 7], AssessmentPaperOrder::apply($questions, json_encode(['questions' => [4, 6]]))->pluck('id')->all());
        $this->assertSame([1, 2, 3, 4, 5, 6, 7], AssessmentPaperOrder::apply($questions, null)->pluck('id')->all());
    }

    public function test_the_lists_of_a_fill_blank_question_are_shuffled_blank_by_blank(): void
    {
        // Điền chỗ trống (rà UI 2026-12-03): each picked blank's list moves on its own; a typed blank has none; keys stay.
        $blanks = ['blanks' => [
            ['no' => 1, 'kind' => 'select', 'choices' => [['key' => 1, 'text' => 'Hà Nội'], ['key' => 2, 'text' => 'Huế'], ['key' => 3, 'text' => 'Đà Nẵng']]],
            ['no' => 2, 'kind' => 'input'],
            ['no' => 3, 'kind' => 'select', 'choices' => [['key' => 4, 'text' => 'mèo'], ['key' => 5, 'text' => 'chó']]],
        ]];
        $question = fn (int $id, bool $keep = false) => (object) ['id' => $id, 'section_key' => 1, 'passage_id' => null, 'question_type' => 'fill_blank',
            'question_snapshot' => json_encode($keep ? ['keep_option_order' => true] : []), 'options_snapshot' => json_encode($blanks, JSON_UNESCAPED_UNICODE)];
        $questions = collect([$question(1), $question(2, true)]);

        $paper = json_decode(AssessmentPaperOrder::draw((object) ['shuffle_questions' => false, 'shuffle_options' => true], $questions), true);
        $this->assertSame([1, 3], array_keys($paper['options']['1']));
        $this->assertEqualsCanonicalizing([1, 2, 3], $paper['options']['1']['1']);
        $this->assertEqualsCanonicalizing([4, 5], $paper['options']['1']['3']);
        $this->assertArrayNotHasKey('2', $paper['options'], 'kept order');

        $shown = AssessmentPaperOrder::apply($questions, json_encode(['questions' => [1, 2], 'options' => ['1' => ['1' => [3, 1, 2], '3' => [5, 4]], '2' => ['1' => [3, 2, 1]]]]));
        $first = json_decode($shown[0]->options_snapshot, true)['blanks'];
        $this->assertSame([[3, 'Đà Nẵng'], [1, 'Hà Nội'], [2, 'Huế']], array_map(fn ($c) => [$c['key'], $c['text']], $first[0]['choices']));
        $this->assertSame('input', $first[1]['kind']);
        $this->assertSame([5, 4], array_column($first[2]['choices'], 'key'));
        $this->assertSame([1, 2, 3], array_column(json_decode($shown[1]->options_snapshot, true)['blanks'][0]['choices'], 'key'), 'kept order');
    }

    /** On MariaDB `chk_asm_q_keep_order_type` must allow it; SQLite has no CHECK. */
    public function test_a_fill_blank_question_can_keep_the_order_of_its_lists(): void
    {
        $payload = ['question_type' => 'fill_blank', 'prompt' => 'Con [[1]]', 'status' => 'published', 'default_points' => '1', 'scoring_method' => 'all_or_nothing',
            'keep_option_order' => '1', 'blanks' => [['no' => 1, 'kind' => 'select', 'choices' => [['text' => 'mèo', 'correct' => 1], ['text' => 'chó', 'correct' => 0]]]]];
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/questions', $payload, self::AJAX)->assertCreated();
        $id = (int) DB::table('core_assessment_questions')->max('id');
        $kept = fn (): int => (int) DB::table('core_assessment_questions')->where('id', $id)->value('keep_option_order');
        $this->assertSame(1, $kept());

        $this->quiz([$id], ['shuffle_options' => '1']);
        $frozen = DB::table('core_assessment_quiz_version_questions')->where('question_id', $id)->first();
        $this->assertTrue(json_decode($frozen->question_snapshot, true)['keep_option_order']);
        $this->assertFalse(AssessmentPaperOrder::shufflesOptions($frozen));

        $this->actingAs($this->admin)->putJson(self::ADMIN.'/questions/'.$id, ['keep_option_order' => '0'] + $payload, self::AJAX)->assertSuccessful();
        $this->assertSame(0, $kept());
    }

    /** Plain content (Excel) opens in the editor with its signs escaped, the lists of its blanks too; its blanks read (1) ____. */
    public function test_a_plain_fill_blank_opens_as_it_reads(): void
    {
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/questions', ['question_type' => 'fill_blank', 'prompt' => 'Hàm [[1]] chạy đầu', 'status' => 'published',
            'default_points' => '1', 'scoring_method' => 'all_or_nothing', 'blanks' => [['no' => 1, 'kind' => 'select',
                'choices' => [['text' => 'x', 'correct' => 1], ['text' => 'y', 'correct' => 0]]]]], self::AJAX)->assertCreated();
        $id = (int) DB::table('core_assessment_questions')->max('id');
        DB::table('core_assessment_question_contents')->where('question_id', $id)->update(['content_format' => 'plain']);
        DB::table('core_assessment_question_options')->where('question_id', $id)->where('option_text', 'x')->update(['option_text' => 'a*b*c']);
        $this->actingAs($this->admin)->get(self::ADMIN.'/questions/'.$id.'/edit', self::AJAX)->assertOk()
            ->assertViewHas('fillBlanks', fn ($blanks) => str_contains(json_encode($blanks), json_encode('a\\*b\\*c')));

        $quiz = $this->quiz([$id]);
        $item = (int) DB::table('core_assessment_quiz_questions')->where('quiz_id', $quiz)->value('id');
        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/'.$quiz.'/questions/'.$item.'/edit', self::AJAX)->assertOk()
            ->assertSeeText('Hàm (1) ____ chạy đầu')->assertDontSeeText('[[1]]');
    }

    public function test_each_attempt_shows_and_grades_its_own_order(): void
    {
        $ids = [$this->choiceQuestion(['prompt' => 'Câu Một']), $this->choiceQuestion(['prompt' => 'Câu Hai']), $this->choiceQuestion(['prompt' => 'Câu Ba'])];
        $quiz = $this->quiz($ids, ['shuffle_questions' => '1', 'shuffle_options' => '1']);
        $attempt = $this->start($this->register($quiz));
        $row = DB::table('core_assessment_attempts')->find($attempt);
        $versionQuestions = DB::table('core_assessment_quiz_version_questions')->where('quiz_version_id', $row->quiz_version_id)->orderBy('sort_order')->get();
        $paper = json_decode($row->paper_order, true);
        $this->assertEqualsCanonicalizing($versionQuestions->pluck('id')->map(fn ($id) => (int) $id)->all(), $paper['questions']);
        $this->assertCount(3, (array) $paper['options']);

        // A known order: Ba, Một, Hai; the right choice ("Đúng", key 2) shown first under A.
        [$one, $two, $three] = $versionQuestions->pluck('id')->map(fn ($id) => (int) $id)->all();
        DB::table('core_assessment_attempts')->where('id', $attempt)->update(['paper_order' => json_encode([
            'questions' => [$three, $one, $two], 'options' => [(string) $one => [2, 1], (string) $two => [2, 1], (string) $three => [2, 1]],
        ])]);
        $page = $this->actingAs($this->student)->get(self::SITE.'/assessments/attempts/'.$attempt)->assertOk()
            ->assertSeeTextInOrder(['Câu Ba', 'Câu Một', 'Câu Hai'])->assertSeeTextInOrder(['A', 'Đúng', 'B', 'Sai']);
        $this->assertStringContainsString('data-leave-url', $page->getContent());

        // Answers keep option keys: "Đúng" is right wherever it is shown.
        foreach ([$one, $two] as $id) {
            $this->actingAs($this->student)->postJson(self::SITE.'/assessments/attempts/'.$attempt.'/answers', ['question' => $id, 'option_keys' => [2]], self::AJAX)->assertSuccessful();
        }
        $this->actingAs($this->student)->postJson(self::SITE.'/assessments/attempts/'.$attempt.'/answers', ['question' => $three, 'option_keys' => [1]], self::AJAX)->assertSuccessful();
        $this->actingAs($this->student)->post(self::SITE.'/assessments/attempts/'.$attempt.'/submit')->assertRedirect();
        $this->assertSame('2.00', number_format((float) DB::table('core_assessment_attempts')->where('id', $attempt)->value('score'), 2, '.', ''));
        // The chosen option is recorded with the letter the student saw.
        $chosen = json_decode(DB::table('core_assessment_answers')->where('attempt_id', $attempt)->where('quiz_version_question_id', $three)->value('selected_options_snapshot'), true);
        $this->assertSame([['key' => 1, 'label' => 'B']], array_map(fn ($o) => ['key' => $o['key'], 'label' => $o['label']], $chosen));

        // The teacher reads the paper as the student saw it.
        $this->actingAs($this->admin)->get(self::ADMIN.'/results/'.$attempt)->assertOk()
            ->assertSeeTextInOrder(['Câu Ba', 'Câu Một', 'Câu Hai'])->assertSeeText(__('lf.LF_assessment_result_leaves_none'));

        // A quiz that shuffles nothing keeps the version order and stores none.
        $plain = $this->quiz([$this->choiceQuestion()], ['assessment_type' => 'exercise', 'duration_minutes' => '']);
        $other = $this->start($this->register($plain));
        $this->assertNull(DB::table('core_assessment_attempts')->where('id', $other)->value('paper_order'));
    }

    public function test_leaving_an_exam_page_is_recorded_and_the_student_is_reminded(): void
    {
        $quiz = $this->quiz([$this->choiceQuestion(), $this->choiceQuestion()]);
        $attempt = $this->start($this->register($quiz));
        $leave = fn () => $this->actingAs($this->student)->postJson(self::SITE.'/assessments/attempts/'.$attempt.'/leaves', [], self::AJAX)->assertOk();
        $back = fn () => $this->actingAs($this->student)->postJson(self::SITE.'/assessments/attempts/'.$attempt.'/leaves/back', [], self::AJAX)->assertOk();
        $rows = fn () => DB::table('core_assessment_attempt_leaves')->where('attempt_id', $attempt);

        // A blink under 2 seconds does not count.
        $leave();
        $back()->assertJson(['count' => null]);
        $this->assertSame(0, $rows()->count());

        // One open leave at a time; back after 30 s counts it.
        $this->travelTo(now()->startOfMinute());
        $leave();
        $leave();
        $this->assertSame(1, $rows()->whereNull('returned_at')->count());
        $this->travel(30)->seconds();
        $back()->assertJson(['count' => 1]);
        $back()->assertJson(['count' => null]);

        // Closed and opened again: the page ends the leave and reminds.
        $leave();
        $this->travel(65)->seconds();
        $page = $this->actingAs($this->student)->get(self::SITE.'/assessments/attempts/'.$attempt)->assertOk();
        $this->assertStringContainsString('data-leave-count="2"', $page->getContent());
        $this->assertSame(0, $rows()->whereNull('returned_at')->count());

        // Away when the attempt ends: the leave ends with it.
        $leave();
        $this->travel(10)->seconds();
        $this->actingAs($this->student)->post(self::SITE.'/assessments/attempts/'.$attempt.'/submit')->assertRedirect();
        $last = $rows()->orderByDesc('id')->first();
        $this->assertSame((string) DB::table('core_assessment_attempts')->where('id', $attempt)->value('submitted_at'), (string) $last->returned_at);
        // Nothing more once closed.
        $leave();
        $this->assertSame(3, $rows()->count());

        // The teacher sees how often and how long: 30 s + 65 s + 10 s.
        $summary = app(AssessmentAttemptLeaveService::class)->summaries($this->customerId, [$attempt])->get($attempt);
        $this->assertSame([3, 105], [$summary->count, $summary->seconds]);
        $this->actingAs($this->admin)->get(self::ADMIN.'/results/'.$attempt)->assertOk()
            ->assertSeeText(trans_choice('lf.LF_assessment_result_leaves_summary', 3, ['count' => 3,
                'duration' => __('lf.LF_assessment_result_leave_minutes', ['minutes' => 1, 'seconds' => 45])]));

        // An exercise is not watched.
        $exercise = $this->quiz([$this->choiceQuestion()], ['assessment_type' => 'exercise', 'duration_minutes' => '']);
        $free = $this->start($this->register($exercise));
        $this->actingAs($this->student)->postJson(self::SITE.'/assessments/attempts/'.$free.'/leaves', [], self::AJAX)->assertOk();
        $this->assertSame(0, DB::table('core_assessment_attempt_leaves')->where('attempt_id', $free)->count());
        $this->assertStringNotContainsString('data-leave-url', $this->actingAs($this->student)->get(self::SITE.'/assessments/attempts/'.$free)->getContent());
        $this->actingAs($this->admin)->get(self::ADMIN.'/results/'.$free)->assertOk()->assertDontSeeText(__('lf.LF_assessment_result_leaves'));

        // Another student cannot report on this attempt.
        $this->actingAs($this->createUser('student'))->postJson(self::SITE.'/assessments/attempts/'.$attempt.'/leaves', [], self::AJAX)->assertNotFound();
    }

    public function test_leaves_stop_at_the_cap(): void
    {
        $attempt = $this->start($this->register($this->quiz([$this->choiceQuestion()])));
        $now = now();
        DB::table('core_assessment_attempt_leaves')->insert(array_map(fn (int $i) => ['customer_id' => $this->customerId, 'attempt_id' => $attempt,
            'left_at' => $now->copy()->subMinutes(200 - $i), 'returned_at' => $now->copy()->subMinutes(199 - $i), 'created_at' => $now, 'updated_at' => $now],
            range(1, AssessmentAttemptLeaveService::MAX_LEAVES)));
        $this->actingAs($this->student)->postJson(self::SITE.'/assessments/attempts/'.$attempt.'/leaves', [], self::AJAX)->assertOk();
        $this->assertSame(AssessmentAttemptLeaveService::MAX_LEAVES, DB::table('core_assessment_attempt_leaves')->where('attempt_id', $attempt)->count());
    }

    private function question(array $payload): int
    {
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/questions', $payload + ['status' => 'published', 'default_points' => '1', 'scoring_method' => 'all_or_nothing'], self::AJAX)
            ->assertCreated();

        return (int) DB::table('core_assessment_questions')->max('id');
    }

    private function choiceQuestion(array $payload = []): int
    {
        return $this->question($payload + ['question_type' => 'single_choice', 'prompt' => 'Chọn '.uniqid(),
            'options' => [['text' => 'Sai', 'correct' => 0], ['text' => 'Đúng', 'correct' => 1]]]);
    }

    private function quiz(array $questionIds, array $settings = []): int
    {
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/quizzes', $settings + ['title' => 'Đề '.uniqid(), 'assessment_type' => 'exam', 'duration_minutes' => '60',
            'max_attempts' => '1', 'show_result_mode' => 'after_grading'], self::AJAX)->assertCreated();
        $quiz = (int) DB::table('core_assessment_quizzes')->max('id');
        $section = (int) DB::table('core_assessment_quiz_sections')->where('quiz_id', $quiz)->value('id');
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/quizzes/'.$quiz.'/questions', ['quiz_section_id' => $section, 'question_ids' => $questionIds], self::AJAX)->assertCreated();
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$quiz.'/publish')->assertSessionHasNoErrors();

        return $quiz;
    }

    private function register(int $quizId): int
    {
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/assignments', $this->closingFor($quizId) + ['quiz_id' => $quizId, 'target_type' => 'students', 'student_ids' => [$this->student->id]], self::AJAX)
            ->assertCreated();

        return (int) DB::table('core_assessment_quiz_registrations')->max('id');
    }

    private function start(int $registrationId): int
    {
        $this->actingAs($this->student)->post(self::SITE.'/assessments/registrations/'.$registrationId.'/start')->assertRedirect();

        return (int) DB::table('core_assessment_attempts')->where('quiz_registration_id', $registrationId)->max('id');
    }

    private function createUser(string $role): User
    {
        return User::forceCreate([
            'customer_id' => $this->customerId, 'name' => ucfirst($role).' '.uniqid(), 'email' => $role.'-'.uniqid().'@example.test',
            'password' => Hash::make('password123'), 'role' => $role, 'status' => 'active', 'email_verified_at' => now(),
        ]);
    }
}
