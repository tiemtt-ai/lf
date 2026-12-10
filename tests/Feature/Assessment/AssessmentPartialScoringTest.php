<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use App\Services\Assessment\AssessmentAttemptService;
use App\Services\Assessment\AssessmentMarkup;
use App\Services\Assessment\AssessmentStatisticsService;
use App\Services\Assessment\QuestionTypes\Numbers;
use App\Services\Assessment\QuestionTypes\QuestionTypes;
use App\Services\Assessment\QuestionTypes\Scoring;
use App\Support\SimpleXlsx;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Đợt 2 of ADR-0036 (D8, D9): Đúng / Sai nhiều ý, Đáp án số, Điền chỗ trống, Nối cặp, Sắp xếp; điểm từng phần; mức độ
 * nhận thức; giáo viên sửa điểm câu tự chấm dạng gõ chữ; thống kê và Excel (database docs Amendment D8–D9).
 */
class AssessmentPartialScoringTest extends TestCase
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
        $this->student = $this->createUser('student');
        $this->attempts = app(AssessmentAttemptService::class);
    }

    public function test_scoring_methods_numbers_and_blanks(): void
    {
        // r = d / n; Thang THPT for 4 statements; all or nothing.
        $this->assertSame([0.0, 0.25, 0.5, 0.75, 1.0], array_map(fn ($d) => Scoring::ratio(Scoring::PER_PART, $d, 4), range(0, 4)));
        $this->assertSame([0.0, 0.1, 0.25, 0.5, 1.0], array_map(fn ($d) => Scoring::ratio(Scoring::THPT_TRUE_FALSE, $d, 4), range(0, 4)));
        $this->assertSame([0.0, 0.0, 1.0], array_map(fn ($d) => Scoring::ratio(Scoring::ALL_OR_NOTHING, $d, 2), range(0, 2)));
        $this->assertSame('0.67', Scoring::score(1 / 3, '2'));

        // Đáp án số: comma or dot, exact decimals, tolerance.
        $this->assertSame(['2.5', '-12', '0.05', null, null], [Numbers::normalize('2,50'), Numbers::normalize('-012'), Numbers::normalize(' 0.050 '),
            Numbers::normalize('1.000,5'), Numbers::normalize('1/2')]);
        $this->assertTrue(Numbers::matches('2,45', '2.5', '0.05'));
        $this->assertFalse(Numbers::matches('2.449', '2.5', '0.05'));
        $this->assertTrue(Numbers::matches('0.1', '0.1', null));
        $this->assertFalse(Numbers::matches('abc', '0.1', '1'));
        // Rounding past twelve whole digits is not a number of this kind (it once failed the submit).
        $this->assertNull(Numbers::normalize('999999999999,9999999', true));
        $this->assertFalse(Numbers::matches('999999999999,9999999', '5', null));
        $this->assertSame('999999999999.999999', Numbers::normalize('999999999999,9999994', true));

        // Blanks: outside formulas only, \[ keeps the text, other types show [[n]] as text.
        $this->assertSame([1, 2], AssessmentMarkup::blanks('[[1]] và \( [[3]] \) rồi [[2]] và \[[4]]', AssessmentMarkup::MARKUP));
        $this->assertSame('A (1) ____ B', AssessmentMarkup::plain('A [[1]] B', AssessmentMarkup::MARKUP, true));
        $this->assertSame('A [[1]] B', AssessmentMarkup::plain('A [[1]] B', AssessmentMarkup::MARKUP));
    }

    public function test_the_form_saves_each_new_shape_and_publishing_checks_it(): void
    {
        // Đúng / Sai 4 ý with Thang THPT; three statements cannot use it.
        $tf = $this->question(['question_type' => 'true_false', 'prompt' => 'Xét các phát biểu', 'scoring_method' => 'thpt_true_false',
            'cognitive_level' => 'comprehension', 'statements' => $this->statements(['true', 'false', 'true', 'false'])]);
        $this->assertSame(['thpt_true_false', 'comprehension'], [$tf->scoring_method, $tf->cognitive_level]);
        $this->assertSame([['statement', 'Ý 1', 1], ['statement', 'Ý 2', 0], ['statement', 'Ý 3', 1], ['statement', 'Ý 4', 0]], $this->rows($tf->id));
        $this->saveQuestion(['question_type' => 'true_false', 'prompt' => 'Ba ý', 'scoring_method' => 'thpt_true_false',
            'statements' => $this->statements(['true', 'false', 'true'])])->assertUnprocessable()
            ->assertJsonFragment([__('lf.LF_assessment_question_error_publish_true_false_thpt')]);
        $this->saveQuestion(['question_type' => 'true_false', 'prompt' => 'Ý thiếu chữ',
            'statements' => [['text' => 'Có chữ', 'answer' => 'true'], ['text' => '', 'answer' => 'false']]])->assertUnprocessable();

        // Đáp án số: stored in normal form with its tolerance; a single choice question stays all or nothing.
        $number = $this->question(['question_type' => 'short_answer', 'prompt' => '5 : 2 = ?', 'answer_kind' => 'number',
            'accepted_answers' => ['2,50'], 'numeric_tolerance' => '0,01', 'scoring_method' => 'per_part']);
        $this->assertSame([['accepted_number', '2.5', 1]], $this->rows($number->id));
        $this->assertSame(['0.0100', 'all_or_nothing'], [$this->dec($number->numeric_tolerance, 4), $number->scoring_method]);
        $this->saveQuestion(['question_type' => 'short_answer', 'prompt' => 'x', 'answer_kind' => 'number', 'accepted_answers' => ['hai']])->assertUnprocessable();

        // Điền chỗ trống: every blank of the prompt has its rows, a select blank has one correct choice.
        $blank = $this->question(['question_type' => 'fill_blank', 'prompt' => 'Thủ đô [[1]], con [[2]]', 'blanks' => [
            ['no' => 1, 'kind' => 'input', 'accepted' => ['Hà Nội', 'Ha Noi']],
            ['no' => 2, 'kind' => 'select', 'choices' => [['text' => 'mèo', 'correct' => 0], ['text' => 'chó', 'correct' => 1]]],
        ]]);
        $this->assertSame([['blank_accepted', 'Hà Nội', 1], ['blank_accepted', 'Ha Noi', 1], ['blank_choice', 'mèo', 0], ['blank_choice', 'chó', 1]], $this->rows($blank->id));
        $this->assertSame([1, 1, 2, 2], DB::table('core_assessment_question_options')->where('question_id', $blank->id)->orderBy('sort_order')->pluck('group_no')->all());
        $this->assertSame('per_part', $blank->scoring_method);
        $this->saveQuestion(['question_type' => 'fill_blank', 'prompt' => 'Thiếu ô [[2]]', 'blanks' => [['no' => 2, 'kind' => 'input', 'accepted' => ['x']]]])
            ->assertUnprocessable()->assertJsonFragment([__('lf.LF_assessment_question_error_publish_fill_blank')]);
        // A blank placed twice would draw two fields of one answer: refused, a draft keeps it.
        $this->saveQuestion(['question_type' => 'fill_blank', 'prompt' => '[[1]] và lại [[1]]', 'blanks' => [['no' => 1, 'kind' => 'input', 'accepted' => ['x']]]])
            ->assertUnprocessable()->assertJsonFragment([__('lf.LF_assessment_question_error_publish_fill_blank_repeat')]);
        $this->saveQuestion(['question_type' => 'fill_blank', 'prompt' => '[[1]] và lại [[1]]', 'status' => 'draft', 'blanks' => [['no' => 1, 'kind' => 'input', 'accepted' => ['x']]]])
            ->assertCreated();
        // Two choices of one list alike look the same in the learner's list: refused, a draft keeps them.
        $alike = [['no' => 1, 'kind' => 'select', 'choices' => [['text' => 'Mèo', 'correct' => 1], ['text' => ' mèo ', 'correct' => 0]]]];
        $this->saveQuestion(['question_type' => 'fill_blank', 'prompt' => 'Con [[1]]', 'blanks' => $alike])
            ->assertUnprocessable()->assertJsonFragment([__('lf.LF_assessment_question_error_publish_fill_blank_choice_repeat')]);
        $this->saveQuestion(['question_type' => 'fill_blank', 'prompt' => 'Con [[1]]', 'status' => 'draft', 'blanks' => $alike])->assertCreated();

        // Nối cặp and Sắp xếp.
        $match = $this->question(['question_type' => 'matching', 'prompt' => 'Nối', 'pairs' => [['left' => 'H2O', 'right' => 'nước'], ['left' => 'NaCl', 'right' => 'muối']], 'distractors' => ['đường']]);
        $this->assertSame([['match_left', 'H2O', 0], ['match_right', 'nước', 0], ['match_left', 'NaCl', 0], ['match_right', 'muối', 0], ['match_right', 'đường', 0]], $this->rows($match->id));
        $this->saveQuestion(['question_type' => 'matching', 'prompt' => 'Một cặp', 'pairs' => [['left' => 'a', 'right' => 'b']]])->assertUnprocessable();
        // Two left items alike (case and spacing aside) cannot be told apart: refused, a draft keeps it; alike right items are fine.
        $this->saveQuestion(['question_type' => 'matching', 'prompt' => 'Trùng', 'pairs' => [['left' => 'Chó', 'right' => 'sủa'], ['left' => ' chó ', 'right' => 'gáy']]])
            ->assertUnprocessable()->assertJsonFragment([__('lf.LF_assessment_question_error_publish_matching_left_repeat')]);
        $this->saveQuestion(['question_type' => 'matching', 'prompt' => 'Trùng', 'status' => 'draft', 'pairs' => [['left' => 'Chó', 'right' => 'sủa'], ['left' => 'chó', 'right' => 'gáy']]])
            ->assertCreated();
        $this->saveQuestion(['question_type' => 'matching', 'prompt' => 'Cùng nhóm', 'pairs' => [['left' => 'chó', 'right' => 'động vật'], ['left' => 'mèo', 'right' => 'động vật']]])
            ->assertCreated();
        $order = $this->question(['question_type' => 'ordering', 'prompt' => 'Xếp', 'order_items' => ['một', 'hai', 'ba']]);
        $this->assertSame([['order_item', 'một', 0], ['order_item', 'hai', 0], ['order_item', 'ba', 0]], $this->rows($order->id));

        // The editor opens each one filled in, and the list filters by Mức độ nhận thức.
        $this->actingAs($this->admin)->get(self::ADMIN.'/questions/'.$blank->id.'/edit', self::AJAX)->assertOk()
            ->assertSee(__('lf.LF_assessment_question_blank_insert'))->assertSee('Ha Noi', false);
        $this->actingAs($this->admin)->get(self::ADMIN.'/questions/'.$match->id.'/edit', self::AJAX)->assertOk()->assertSee('NaCl', false);
        $this->actingAs($this->admin)->get(self::ADMIN.'/questions?cognitive_level=comprehension')->assertOk()
            ->assertSeeText('Xét các phát biểu')->assertDontSeeText('Thủ đô');
        // Nối cặp and Sắp xếp go to Excel too (ADR-0036 Amendment 1.23, D7.12), except a pair whose left item holds `=`.
        $this->question(['question_type' => 'matching', 'prompt' => 'Phương trình', 'pairs' => [['left' => 'x = 1', 'right' => 'một'], ['left' => 'y', 'right' => 'hai']]]);
        $this->actingAs($this->admin)->get(self::ADMIN.'/questions')->assertOk()->assertSeeText('Thủ đô (1) ____, con (2) ____')
            ->assertSeeText(__('lf.LF_assessment_question_export_skipped', ['count' => 1]));
    }

    public function test_versions_freeze_the_new_shapes_without_giving_the_answer_away(): void
    {
        $quiz = $this->quiz([
            $this->question(['question_type' => 'true_false', 'prompt' => 'TF', 'statements' => $this->statements(['true', 'false'])])->id,
            $this->question(['question_type' => 'fill_blank', 'prompt' => '[[1]] [[2]]', 'blanks' => [
                ['no' => 1, 'kind' => 'input', 'accepted' => ['a']],
                ['no' => 2, 'kind' => 'select', 'choices' => [['text' => 'x', 'correct' => 0], ['text' => 'y', 'correct' => 1]]],
            ]])->id,
            $this->question(['question_type' => 'matching', 'prompt' => 'M', 'pairs' => [['left' => 'L1', 'right' => 'R1'], ['left' => 'L2', 'right' => 'R2']]])->id,
            $this->question(['question_type' => 'ordering', 'prompt' => 'O', 'order_items' => ['i1', 'i2', 'i3']])->id,
            $this->question(['question_type' => 'short_answer', 'prompt' => 'N', 'answer_kind' => 'number', 'accepted_answers' => ['3'], 'numeric_tolerance' => '0,5'])->id,
        ]);
        $vq = DB::table('core_assessment_quiz_version_questions')->orderBy('sort_order')->get()->values();
        $json = fn ($value) => json_decode((string) $value, true);

        $this->assertSame([['key' => 1, 'label' => 'a', 'text' => 'Ý 1'], ['key' => 2, 'label' => 'b', 'text' => 'Ý 2']], $json($vq[0]->options_snapshot));
        $this->assertSame(['statements' => ['1' => true, '2' => false]], $json($vq[0]->correct_answer_snapshot));
        $this->assertSame(['per_part', 'per_part', 'per_part', 'per_part', 'all_or_nothing'], $vq->pluck('scoring_method')->all());

        $this->assertSame(['blanks' => [['no' => 1, 'kind' => 'input'], ['no' => 2, 'kind' => 'select', 'choices' => [['key' => 1, 'text' => 'x'], ['key' => 2, 'text' => 'y']]]]], $json($vq[1]->options_snapshot));
        $this->assertSame(['blanks' => ['1' => ['accepted' => ['a']], '2' => ['key' => 2]]], $json($vq[1]->correct_answer_snapshot));

        // Nối cặp: the answer is in the correct snapshot only, keyed by the shuffled right-hand order.
        $match = $json($vq[2]->options_snapshot);
        $pairs = $json($vq[2]->correct_answer_snapshot)['pairs'];
        $this->assertSame(['L1', 'L2'], array_column($match['left'], 'text'));
        $this->assertSame('R1', collect($match['right'])->firstWhere('key', $pairs['1'])['text']);
        $this->assertSame('R2', collect($match['right'])->firstWhere('key', $pairs['2'])['text']);
        $this->assertArrayNotHasKey('pair', $match['right'][0]);

        // Sắp xếp: never shown in the right order.
        $items = $json($vq[3]->options_snapshot);
        $this->assertNotSame(['i1', 'i2', 'i3'], array_column($items, 'text'));
        $byKey = collect($items)->pluck('text', 'key');
        $this->assertSame(['i1', 'i2', 'i3'], array_map(fn ($key) => $byKey[$key], $json($vq[3]->correct_answer_snapshot)['order']));

        $this->assertSame(['numbers' => ['3'], 'tolerance' => '0.5'], $json($vq[4]->correct_answer_snapshot));
        $this->assertNotNull($quiz);
    }

    public function test_answers_are_taken_part_by_part_and_scored_by_share(): void
    {
        $ids = [
            'tf' => $this->question(['question_type' => 'true_false', 'prompt' => 'TF', 'default_points' => '2', 'statements' => $this->statements(['true', 'false', 'true', 'false'])])->id,
            'thpt' => $this->question(['question_type' => 'true_false', 'prompt' => 'THPT', 'scoring_method' => 'thpt_true_false', 'statements' => $this->statements(['true', 'true', 'true', 'true'])])->id,
            'multi' => $this->question(['question_type' => 'multiple_choice', 'prompt' => 'MC', 'options' => [
                ['text' => 'A', 'correct' => 1], ['text' => 'B', 'correct' => 1], ['text' => 'C', 'correct' => 0], ['text' => 'D', 'correct' => 0]]])->id,
            'blank' => $this->question(['question_type' => 'fill_blank', 'prompt' => 'Thủ đô [[1]], con [[2]]', 'blanks' => [
                ['no' => 1, 'kind' => 'input', 'accepted' => ['Hà Nội']],
                ['no' => 2, 'kind' => 'select', 'choices' => [['text' => 'mèo', 'correct' => 0], ['text' => 'chó', 'correct' => 1]]]]])->id,
            'match' => $this->question(['question_type' => 'matching', 'prompt' => 'Nối', 'pairs' => [['left' => 'L1', 'right' => 'R1'], ['left' => 'L2', 'right' => 'R2']]])->id,
            'order' => $this->question(['question_type' => 'ordering', 'prompt' => 'Xếp', 'order_items' => ['i1', 'i2', 'i3', 'i4']])->id,
            'number' => $this->question(['question_type' => 'short_answer', 'prompt' => 'N', 'answer_kind' => 'number', 'accepted_answers' => ['2.5'], 'numeric_tolerance' => '0,05'])->id,
        ];
        $quiz = $this->quiz(array_values($ids), 'immediately');
        $attempt = $this->start($quiz);
        $vq = DB::table('core_assessment_quiz_version_questions')->where('quiz_version_id', $attempt->quiz_version_id)->get()->keyBy('question_id');
        $save = fn (string $key, array $body) => $this->actingAs($this->student)
            ->postJson(self::SITE.'/assessments/attempts/'.$attempt->id.'/answers', ['question' => $vq[$ids[$key]]->id] + $body)->assertOk();

        // A version frozen with a blank placed twice draws one field for it; the other reads "(1) ____".
        $snapshot = json_decode((string) $vq[$ids['blank']]->question_snapshot, true);
        DB::table('core_assessment_quiz_version_questions')->where('id', $vq[$ids['blank']]->id)
            ->update(['question_snapshot' => json_encode(['prompt' => $snapshot['prompt'].', lại [[1]]'] + $snapshot)]);
        $html = $this->actingAs($this->student)->get(self::SITE.'/assessments/attempts/'.$attempt->id)->assertOk()->getContent();
        $this->assertSame(2, substr_count($html, 'name="answers['.$vq[$ids['blank']]->id.'][response]['));
        $this->assertStringContainsString('lại (1) ____', $html);
        DB::table('core_assessment_quiz_version_questions')->where('id', $vq[$ids['blank']]->id)->update(['question_snapshot' => json_encode($snapshot)]);

        // The take page draws each new type.
        $page = $this->actingAs($this->student)->get(self::SITE.'/assessments/attempts/'.$attempt->id)->assertOk();
        $page->assertSee('name="answers['.$vq[$ids['blank']]->id.'][response][1]"', false)
            ->assertSee('data-answer="structured"', false)->assertSee('data-order-list', false)
            ->assertSee('name="answers['.$vq[$ids['tf']]->id.'][response][3]" value="true"', false);

        $save('tf', ['response' => ['1' => 'true', '2' => 'false', '3' => 'false', '9' => 'true']]);        // 2 of 4 (3 left wrong)
        $save('thpt', ['response' => ['1' => 'true', '2' => 'true', '3' => 'true', '4' => 'false']]);       // 3 of 4 → 50%
        $save('multi', ['option_keys' => [1, 3]]);                                                         // 1/2 − 1/2 = 0
        $save('blank', ['response' => ['1' => ' hà  nội ', '2' => '1']]);                                  // 1 of 2
        $match = json_decode((string) $vq[$ids['match']]->correct_answer_snapshot, true)['pairs'];
        $save('match', ['response' => ['1' => (string) $match['1'], '2' => (string) $match['1']]]);         // R1 used twice: the later match keeps it
        $order = json_decode((string) $vq[$ids['order']]->correct_answer_snapshot, true)['order'];
        $save('order', ['response' => [$order[0], $order[1], $order[3], $order[2]]]);                     // 2 of 4 in place
        $save('number', ['text' => '2,46']);

        $this->assertSame('{"1":true,"2":false,"3":false}', DB::table('core_assessment_answers')->where('quiz_version_question_id', $vq[$ids['tf']]->id)->value('response_data'));
        $this->assertSame('{"2":'.$match['1'].'}', DB::table('core_assessment_answers')->where('quiz_version_question_id', $vq[$ids['match']]->id)->value('response_data'));

        $this->attempts->submit($this->customerId, $attempt->id);
        $answers = DB::table('core_assessment_answers')->get()->keyBy('question_id');
        $score = fn (string $key) => [$this->dec($answers[$ids[$key]]->score), (bool) $answers[$ids[$key]]->is_correct, $answers[$ids[$key]]->answer_type];
        $this->assertSame(['1.00', false, 'structured'], $score('tf'));
        $this->assertSame(['0.50', false, 'structured'], $score('thpt'));
        $this->assertSame(['0.00', false, 'option'], $score('multi'));
        $this->assertSame(['0.50', false, 'structured'], $score('blank'));
        $this->assertSame(['0.00', false, 'structured'], $score('match'));
        $this->assertSame(['0.50', false, 'structured'], $score('order'));
        $this->assertSame(['1.00', true, 'text'], $score('number'));
        $this->assertSame('3.50', $this->dec(DB::table('core_assessment_attempts')->where('id', $attempt->id)->value('score')));

        // The result shows each part with what was given and the answer, and marks Đúng một phần (once the exam has
        // closed, ADR-0036 D4.8).
        $this->travelTo(now()->addDays(31));
        $this->actingAs($this->student)->get(self::SITE.'/assessments/attempts/'.$attempt->id.'/result')->assertOk()
            ->assertSee('lf-exam-parts', false)->assertSeeText('Thủ đô (1) ____, con (2) ____')
            ->assertSeeText(__('lf.LF_assessment_result_part_given').': hà  nội')
            ->assertSeeText(__('lf.LF_assessment_result_part_expected').': chó')
            ->assertSee('title="'.__('lf.LF_assessment_result_partial').'"', false)
            ->assertSeeText(__('lf.LF_assessment_result_accepted', ['answers' => '2,5 ± 0,05']));
        $this->actingAs($this->admin)->get(self::ADMIN.'/results/'.$attempt->id)->assertOk()
            ->assertSeeText(__('lf.LF_assessment_result_partial'));

        // Statistics: questions scored by parts count the share of the points.
        $rows = app(AssessmentStatisticsService::class)->forQuiz($this->customerId, $this->admin, $quiz)['questions']->keyBy('question_id');
        $this->assertSame([50.0, 50.0, 0.0, 100.0], [$rows[$ids['tf']]['rate'], $rows[$ids['thpt']]['rate'], $rows[$ids['multi']]['rate'], $rows[$ids['number']]['rate']]);
    }

    public function test_items_with_the_same_text_are_one_item_and_a_number_says_how_to_type_it(): void
    {
        $ids = [
            'order' => $this->question(['question_type' => 'ordering', 'prompt' => 'Xếp câu', 'scoring_method' => 'all_or_nothing', 'order_items' => ['the', 'cat', 'saw', 'the', 'dog']])->id,
            'match' => $this->question(['question_type' => 'matching', 'prompt' => 'Nối', 'scoring_method' => 'all_or_nothing', 'pairs' => [
                ['left' => 'chó', 'right' => 'động vật'], ['left' => 'mèo', 'right' => 'động vật'], ['left' => 'hoa', 'right' => 'thực vật']]])->id,
            'wrong' => $this->question(['question_type' => 'matching', 'prompt' => 'Nối sai', 'pairs' => [
                ['left' => 'chó', 'right' => 'động vật'], ['left' => 'mèo', 'right' => 'động vật'], ['left' => 'hoa', 'right' => 'thực vật']]])->id,
            'number' => $this->question(['question_type' => 'short_answer', 'prompt' => 'N', 'answer_kind' => 'number', 'accepted_answers' => ['-1200']])->id,
            'text' => $this->question(['question_type' => 'short_answer', 'prompt' => 'T', 'accepted_answers' => ['Hà Nội']])->id,
        ];
        $quiz = $this->quiz(array_values($ids), 'immediately');
        $attempt = $this->start($quiz);
        $vq = DB::table('core_assessment_quiz_version_questions')->where('quiz_version_id', $attempt->quiz_version_id)->get()->keyBy('question_id');
        $save = fn (string $key, array $body) => $this->actingAs($this->student)
            ->postJson(self::SITE.'/assessments/attempts/'.$attempt->id.'/answers', ['question' => $vq[$ids[$key]]->id] + $body)->assertOk();

        // Only the number tells how to type it; the hint gives no answer away.
        $page = $this->actingAs($this->student)->get(self::SITE.'/assessments/attempts/'.$attempt->id)->assertOk();
        $page->assertSeeText(__('lf.LF_assessment_learner_number_hint'))
            ->assertSee('aria-describedby="answer-'.$vq[$ids['number']]->id.'-hint"', false)
            ->assertDontSee('aria-describedby="answer-'.$vq[$ids['text']]->id.'-hint"', false);

        // The two "the" swapped: the same sentence.
        $items = collect(json_decode((string) $vq[$ids['order']]->options_snapshot, true))->pluck('text', 'key');
        $order = json_decode((string) $vq[$ids['order']]->correct_answer_snapshot, true)['order'];
        $this->assertSame(['the', 'cat', 'saw', 'the', 'dog'], array_map(fn ($key) => $items[$key], $order));
        $save('order', ['response' => [$order[3], $order[1], $order[2], $order[0], $order[4]]]);

        // "động vật" stands twice on the right: either one is right for chó and for mèo, never for hoa.
        $pairs = json_decode((string) $vq[$ids['match']]->correct_answer_snapshot, true)['pairs'];
        // The same "động vật" picked for both: the second takes its twin, so both stay matched.
        $save('match', ['response' => ['1' => (string) $pairs['1'], '2' => (string) $pairs['1'], '3' => (string) $pairs['3']]]);
        $this->assertEqualsCanonicalizing([$pairs['1'], $pairs['2']], array_slice(array_values(json_decode((string) DB::table('core_assessment_answers')
            ->where('question_id', $ids['match'])->value('response_data'), true)), 0, 2));
        $save('match', ['response' => ['1' => (string) $pairs['2'], '2' => (string) $pairs['1'], '3' => (string) $pairs['3']]]);
        $pairs = json_decode((string) $vq[$ids['wrong']]->correct_answer_snapshot, true)['pairs'];
        $save('wrong', ['response' => ['1' => (string) $pairs['2'], '2' => (string) $pairs['3'], '3' => (string) $pairs['1']]]);   // chó right, mèo and hoa wrong

        // The minus sign of a math keyboard is a minus.
        $save('number', ['text' => "\u{2212}1200"]);

        $this->attempts->submit($this->customerId, $attempt->id);
        $answers = DB::table('core_assessment_answers')->get()->keyBy('question_id');
        $score = fn (string $key) => [$this->dec($answers[$ids[$key]]->score), (bool) $answers[$ids[$key]]->is_correct];
        $this->assertSame(['1.00', true], $score('order'));
        $this->assertSame(['1.00', true], $score('match'));
        $this->assertSame(['0.33', false], $score('wrong'));
        $this->assertSame(['1.00', true], $score('number'));

        // The result marks the swapped parts as right.
        $review = QuestionTypes::get('ordering')->review($vq[$ids['order']], DB::table('core_assessment_answers')->where('question_id', $ids['order'])->first(), true);
        $this->assertSame([true, true, true, true, true], array_column($review, 'right'));
        $review = QuestionTypes::get('matching')->review($vq[$ids['match']], DB::table('core_assessment_answers')->where('question_id', $ids['match'])->first(), true);
        $this->assertSame([true, true, true], array_column($review, 'right'));
    }

    public function test_multiple_choice_by_parts_subtracts_wrong_choices(): void
    {
        $vq = (object) ['question_type' => 'multiple_choice', 'scoring_method' => 'per_part',
            'options_snapshot' => json_encode([['key' => 1], ['key' => 2], ['key' => 3], ['key' => 4], ['key' => 5]]),
            'correct_answer_snapshot' => json_encode(['option_keys' => [1, 2, 3]])];
        $ratio = fn (array $keys) => round($this->attempts->ratio($vq, (object) ['selected_option_keys' => json_encode($keys)]), 4);

        $this->assertSame([1.0, 0.6667, 0.1667, 0.0, 0.0], [$ratio([1, 2, 3]), $ratio([1, 2]), $ratio([1, 2, 4]), $ratio([1, 2, 3, 4, 5]), $ratio([])]);
        $vq->scoring_method = 'all_or_nothing';
        $this->assertSame([1.0, 0.0], [$ratio([1, 2, 3]), $ratio([1, 2])]);
    }

    public function test_choices_alike_are_refused_and_excel_leaves_out_what_it_cannot_carry(): void
    {
        // Two choices alike (case and spacing aside) look the same to the learner: refused, a draft keeps them.
        foreach (['single_choice', 'multiple_choice'] as $type) {
            $this->saveQuestion(['question_type' => $type, 'prompt' => 'Trùng', 'options' => [['text' => '5', 'correct' => 1], ['text' => ' 5 ', 'correct' => 0]]])
                ->assertUnprocessable()->assertJsonFragment([__('lf.LF_assessment_question_error_publish_choice_repeat')]);
            $this->saveQuestion(['question_type' => $type, 'prompt' => 'Trùng', 'status' => 'draft', 'options' => [['text' => '5', 'correct' => 1], ['text' => '5', 'correct' => 0]]])
                ->assertCreated();
        }

        // Seven choices (Excel has A–F) or a choice picture: left out of the file and counted in the list.
        $letters = ['A', 'B', 'C', 'D', 'E', 'F', 'G'];
        $this->question(['question_type' => 'single_choice', 'prompt' => 'Bảy lựa chọn', 'options' => array_map(fn ($l) => ['text' => $l, 'correct' => (int) ($l === 'G')], $letters)]);
        $picture = $this->question(['question_type' => 'single_choice', 'prompt' => 'Có ảnh', 'options' => [['text' => 'mèo', 'correct' => 1], ['text' => 'chó', 'correct' => 0]]]);
        $media = DB::table('media_files')->insertGetId([
            'customer_id' => $this->customerId, 'uploaded_by' => $this->admin->id, 'file_type' => 'image', 'mime_type' => 'image/png',
            'original_name' => 'meo.png', 'display_name' => 'meo.png', 'extension' => 'png', 'storage_disk' => 'media_local',
            'storage_bucket' => 'lf-test-media', 'storage_region' => 'ap-southeast-1', 'storage_key' => 'tenants/'.$this->customerId.'/meo.png',
            'checksum' => 'sha256:meo', 'file_size_bytes' => 32, 'visibility' => 'private', 'status' => 'ready', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('core_assessment_question_options')->where('question_id', $picture->id)->where('sort_order', 1)->update(['media_file_id' => $media]);
        $this->question(['question_type' => 'single_choice', 'prompt' => 'Sáu lựa chọn', 'options' => array_map(fn ($l) => ['text' => $l, 'correct' => (int) ($l === 'F')], array_slice($letters, 0, 6))]);

        $exported = $this->export();
        $this->assertSame(['Trùng', 'Trùng', 'Sáu lựa chọn'], array_column(array_slice($exported, 1), 1));
        $this->actingAs($this->admin)->get(self::ADMIN.'/questions')->assertOk()
            ->assertSeeText(__('lf.LF_assessment_question_export_skipped', ['count' => 2]));
    }

    public function test_a_true_false_version_frozen_before_d8_is_taken_and_graded_as_before(): void
    {
        $legacy = (object) ['question_type' => 'true_false', 'scoring_method' => 'all_or_nothing',
            'options_snapshot' => json_encode([['key' => 1, 'label' => 'A', 'text' => 'Đúng'], ['key' => 2, 'label' => 'B', 'text' => 'Sai']]),
            'correct_answer_snapshot' => json_encode(['option_keys' => [2]])];
        $type = QuestionTypes::get('true_false');

        $this->assertSame(['option', 'tenant.assessments.answers.choice'], [$type->answerType($legacy), $type->takeView($legacy)]);
        $this->assertSame(['selected_option_keys' => '[2]'], $type->answerValues($legacy, ['option_keys' => [2, 9]]));
        $this->assertSame(1.0, $type->ratio($legacy, (object) ['selected_option_keys' => '[2]']));
        $this->assertSame(0.0, $type->ratio($legacy, (object) ['selected_option_keys' => '[1]']));
        $this->assertNull($type->review($legacy, null, true));
    }

    public function test_a_teacher_changes_the_score_of_a_typed_answer_with_history(): void
    {
        $short = $this->question(['question_type' => 'short_answer', 'prompt' => 'Thủ đô', 'default_points' => '2', 'accepted_answers' => ['Hà Nội']])->id;
        $single = $this->question(['question_type' => 'single_choice', 'prompt' => 'Chọn', 'options' => [['text' => 'A', 'correct' => 1], ['text' => 'B', 'correct' => 0]]])->id;
        $quiz = $this->quiz([$short, $single]);
        $attempt = $this->start($quiz);
        $vq = DB::table('core_assessment_quiz_version_questions')->where('quiz_version_id', $attempt->quiz_version_id)->get()->keyBy('question_id');
        $this->attempts->saveAnswer($this->customerId, $attempt->id, $vq[$short]->id, ['text' => 'Ha Noi']);
        $this->attempts->submit($this->customerId, $attempt->id);
        $answer = DB::table('core_assessment_answers')->where('question_id', $short)->first();
        $choice = DB::table('core_assessment_answers')->where('question_id', $single)->first();
        $this->assertSame(['0.00', 'not_required', 'graded'], [$this->dec($answer->score), $answer->grading_status, DB::table('core_assessment_attempts')->value('status')]);

        $page = self::ADMIN.'/results/'.$attempt->id;
        $this->actingAs($this->admin)->get($page)->assertOk()
            ->assertSee('action="'.$page.'/answers/'.$answer->id.'/grade"', false)
            ->assertDontSee('action="'.$page.'/answers/'.$choice->id.'/grade"', false);
        $this->actingAs($this->admin)->post($page.'/answers/'.$answer->id.'/grade', ['score' => '2', 'feedback' => 'Không dấu vẫn đúng.'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post($page.'/answers/'.$choice->id.'/grade', ['score' => '1'])->assertSessionHasErrors('score');

        $answer = DB::table('core_assessment_answers')->where('id', $answer->id)->first();
        $this->assertSame(['2.00', 'graded', true, 'Không dấu vẫn đúng.'], [$this->dec($answer->score), $answer->grading_status, (bool) $answer->is_correct, $answer->feedback]);
        $history = DB::table('core_assessment_gradings')->where('answer_id', $answer->id)->orderBy('id')->get();
        $this->assertSame([['system_auto', '0.00', false, null], ['teacher', '2.00', true, $this->admin->id]],
            $history->map(fn ($g) => [$g->grading_type, $this->dec($g->score), (bool) $g->is_current, $g->grader_user_id === null ? null : (int) $g->grader_user_id])->all());
        $attemptRow = DB::table('core_assessment_attempts')->where('id', $attempt->id)->first();
        $this->assertSame(['graded', '2.00'], [$attemptRow->status, $this->dec($attemptRow->score)]);
        $this->assertSame(0, DB::table('core_assessment_grading_assignments')->count());

        // A second change only adds a teacher row.
        $this->actingAs($this->admin)->post($page.'/answers/'.$answer->id.'/grade', ['score' => '1.5'])->assertSessionHasNoErrors();
        $this->assertSame(3, DB::table('core_assessment_gradings')->where('answer_id', $answer->id)->count());
        $this->assertFalse((bool) DB::table('core_assessment_answers')->where('id', $answer->id)->value('is_correct'));
        $this->actingAs($this->admin)->get($page)->assertOk()->assertSeeText(__('lf.LF_assessment_result_graded_auto'));
    }

    public function test_excel_reads_and_writes_the_new_columns(): void
    {
        $header = ['Dạng câu', 'Đề bài', 'A', 'B', 'C', 'D', 'E', 'F', 'Đáp án', 'Điểm', 'Kỹ năng', 'Độ khó', 'Giải thích', 'Đáp án mẫu', 'Cho nộp tệp', 'Mức độ nhận thức', 'Cách tính điểm'];
        $rows = [$header,
            ['Đúng / Sai', 'Bốn ý', 'a', 'b', 'c', 'd', '', '', 'Đ,S,Đ,S', '1', '', '', '', '', '', 'Vận dụng', 'Lũy tiến'],
            ['Đáp án số', '5 : 2', '', '', '', '', '', '', '2,5 ± 0,01', '1', '', '', '', '', '', '', ''],
            ['Điền chỗ trống', 'Thủ đô [[1]], con [[2]]', '', '', '', '', '', '', "[1] Hà Nội | Ha Noi\n[2] mèo | *chó", '1', '', '', '', '', '', '', 'Đúng hết'],
        ];
        $this->actingAs($this->admin)->post(self::ADMIN.'/questions/import', ['file' => $this->xlsx($rows), 'status' => 'published'], self::AJAX)->assertCreated();
        $questions = DB::table('core_assessment_questions')->orderBy('id')->get();
        $this->assertSame([['true_false', 'thpt_true_false', 'application'], ['short_answer', 'all_or_nothing', null], ['fill_blank', 'all_or_nothing', null]],
            $questions->map(fn ($q) => [$q->question_type, $q->scoring_method, $q->cognitive_level])->all());
        $this->assertSame([['accepted_number', '2.5', 1]], $this->rows($questions[1]->id));
        $this->assertSame('0.0100', $this->dec($questions[1]->numeric_tolerance, 4));

        // A file written before Lũy tiến was renamed still says Thang THPT.
        $this->actingAs($this->admin)->post(self::ADMIN.'/questions/import', ['file' => $this->xlsx([$header, ['Đúng / Sai', 'Cũ', 'a', 'b', 'c', 'd', '', '', 'Đ,S,Đ,S', '1', '', '', '', '', '', '', 'Thang THPT']]), 'status' => 'draft'], self::AJAX)
            ->assertCreated();
        $this->assertSame('thpt_true_false', DB::table('core_assessment_questions')->where('id', '>', $questions->last()->id)->value('scoring_method'));
        DB::table('core_assessment_questions')->where('id', '>', $questions->last()->id)->delete();

        // Nối cặp needs `left = right` lines (Amendment 1.23, D7.12); a scoring method the type does not have is refused.
        $this->actingAs($this->admin)->post(self::ADMIN.'/questions/import', ['file' => $this->xlsx([$header, ['Nối cặp', 'x', '', '', '', '', '', '', "a = b\nc", '1']]), 'status' => 'draft'], self::AJAX)
            ->assertUnprocessable()->assertJsonFragment(['file' => [__('lf.LF_assessment_question_import_error_row', ['row' => 2,
                'message' => __('lf.LF_assessment_question_import_error_answer_matching', ['value' => 'c'])])]]);
        $this->actingAs($this->admin)->post(self::ADMIN.'/questions/import', ['file' => $this->xlsx([$header, ['Trắc nghiệm một đáp án', 'x', 'A', 'B', '', '', '', '', 'A', '1', '', '', '', '', '', '', 'Chia đều']]), 'status' => 'draft'], self::AJAX)
            ->assertUnprocessable();

        // Export writes them back the same way, Sắp xếp and Nối cặp one item per line.
        $this->question(['question_type' => 'ordering', 'prompt' => 'Xếp', 'order_items' => ['một', 'hai']]);
        $this->question(['question_type' => 'matching', 'prompt' => 'Nối', 'pairs' => [['left' => 'H2O', 'right' => 'nước'], ['left' => 'NaCl', 'right' => 'muối']], 'distractors' => ['đường']]);
        $exported = $this->export();
        $this->assertCount(6, $exported);
        $this->assertSame(array_map(fn ($row) => array_pad($row, 21, ''), array_slice($rows, 1)), array_map(fn ($row) => array_replace($row, [9 => '1']), array_slice($exported, 1, 3)));
        $this->assertSame(['Sắp xếp', "một\nhai"], [$exported[4][0], $exported[4][8]]);
        $this->assertSame(['Nối cặp', "H2O = nước\nNaCl = muối\n= đường"], [$exported[5][0], $exported[5][8]]);

        // They import back as they were.
        DB::table('core_assessment_questions')->delete();
        $this->actingAs($this->admin)->post(self::ADMIN.'/questions/import', ['file' => $this->xlsx($exported), 'status' => 'published'], self::AJAX)->assertCreated();
        $back = DB::table('core_assessment_questions')->whereIn('question_type', ['ordering', 'matching'])->orderBy('id')->pluck('id');
        $this->assertSame([['order_item', 'một', 0], ['order_item', 'hai', 0]], $this->rows($back[0]));
        $this->assertSame([['match_left', 'H2O', 0], ['match_right', 'nước', 0], ['match_left', 'NaCl', 0], ['match_right', 'muối', 0], ['match_right', 'đường', 0]], $this->rows($back[1]));
    }

    public function test_a_draft_select_blank_with_no_choice_marked_comes_back_from_excel_as_a_select_blank(): void
    {
        $this->saveQuestion(['question_type' => 'fill_blank', 'prompt' => 'Con [[1]]', 'status' => 'draft', 'blanks' => [
            ['no' => 1, 'kind' => 'select', 'choices' => [['text' => 'mèo', 'correct' => 0], ['text' => 'chó', 'correct' => 0]]],
        ]])->assertCreated();
        $exported = $this->export();
        $this->assertSame('[1]* mèo | chó', $exported[1][8]);

        DB::table('core_assessment_question_options')->delete();
        $this->actingAs($this->admin)->post(self::ADMIN.'/questions/import', ['file' => $this->xlsx($exported), 'status' => 'draft'], self::AJAX)->assertCreated();
        $id = (int) DB::table('core_assessment_questions')->max('id');
        $this->assertSame([['blank_choice', 'mèo', 0], ['blank_choice', 'chó', 0]], $this->rows($id));
    }

    // ---- fixtures ----

    private function saveQuestion(array $payload)
    {
        return $this->actingAs($this->admin)->postJson(self::ADMIN.'/questions', $payload + ['scoring_method' => QuestionTypes::get($payload['question_type'])->scoringMethods()[0], 'status' => 'published', 'default_points' => '1'], self::AJAX);
    }

    /** A DECIMAL as MariaDB returns it (SQLite drops the scale). */
    private function dec(mixed $value, int $scale = 2): string
    {
        return number_format((float) $value, $scale, '.', '');
    }

    private function question(array $payload): object
    {
        $this->saveQuestion($payload)->assertCreated();

        return DB::table('core_assessment_questions')->orderByDesc('id')->first();
    }

    /** @param  list<string>  $answers */
    private function statements(array $answers): array
    {
        return array_map(fn ($answer, $i) => ['text' => 'Ý '.($i + 1), 'answer' => $answer], $answers, array_keys($answers));
    }

    /** @return list<array{0: string, 1: string, 2: int}> role, text, correct */
    private function rows(int $questionId): array
    {
        return DB::table('core_assessment_question_options')->where('question_id', $questionId)->orderBy('sort_order')->get()
            ->map(fn ($o) => [$o->option_role, $o->option_text, (int) $o->is_correct])->all();
    }

    /** @param  list<int>  $questionIds */
    private function quiz(array $questionIds, string $showResult = 'after_grading'): int
    {
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/quizzes', [
            'title' => 'Đề đợt 2 '.uniqid(), 'assessment_type' => 'exam', 'duration_minutes' => '60', 'max_attempts' => '1', 'show_result_mode' => $showResult,
        ], self::AJAX)->assertCreated();
        $quiz = (int) DB::table('core_assessment_quizzes')->max('id');
        $section = (int) DB::table('core_assessment_quiz_sections')->where('quiz_id', $quiz)->value('id');
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/quizzes/'.$quiz.'/questions', ['quiz_section_id' => $section, 'question_ids' => $questionIds], self::AJAX)->assertCreated();
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$quiz.'/publish')->assertSessionHasNoErrors();

        return $quiz;
    }

    private function start(int $quizId): object
    {
        $this->assignQuiz($this->admin, $quizId, [$this->student])->assertCreated();
        TenantContext::set(DB::table('saas_customers')->find($this->customerId));

        return $this->attempts->start($this->customerId, (int) DB::table('core_assessment_quiz_registrations')->max('id'));
    }

    private function xlsx(array $rows): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('cau-hoi.xlsx', SimpleXlsx::write($rows));
    }

    private function export(): array
    {
        $response = $this->actingAs($this->admin)->get(self::ADMIN.'/questions/export')->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'exp');
        file_put_contents($path, $response->getContent());
        $rows = SimpleXlsx::read($path);
        unlink($path);

        return $rows;
    }

    private function createUser(string $role): User
    {
        return User::forceCreate([
            'customer_id' => $this->customerId, 'name' => ucfirst($role).' '.uniqid(), 'email' => $role.'-'.uniqid().'@example.test',
            'password' => Hash::make('password123'), 'role' => $role, 'status' => 'active', 'email_verified_at' => now(),
        ]);
    }
}
