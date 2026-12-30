<?php

namespace Tests\Unit\Assessment;

use App\Exceptions\QuestionCaptureFailure;
use App\Services\Ai\OpenAiQuestionCaptureProvider;
use App\Services\Assessment\Capture\CaptureChecker;
use App\Services\Assessment\Capture\CaptureNormalizer;
use App\Support\Ai\CapturePage;
use App\Support\Ai\QuestionCaptureContract;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\FakeQuestionCaptureProvider as Fake;
use Tests\TestCase;

/** What a provider reads, turned into question data and flags, and the OpenAI call itself (ADR-0046 D1, D3, D6). */
class QuestionCaptureTest extends TestCase
{
    /** @return array<string, array{0: array<string, mixed>, 1: list<string>, 2?: array<string, mixed>}> */
    public static function readings(): array
    {
        return [
            'one right choice' => [['options' => Fake::options('B', 'a', 'b')], []],
            'two right choices on a one-answer question' => [['options' => Fake::options('AB', 'a', 'b')], ['incomplete']],
            'no answer printed' => [['options' => Fake::options('A', 'a', 'b'), 'answer_source' => 'none'], ['no_answer']],
            'one option only' => [['options' => Fake::options('A', 'a')], ['incomplete']],
            'several right choices' => [['type' => 'multiple_choice', 'options' => Fake::options('AC', 'a', 'b', 'c')], []],
            'a statement left open' => [['type' => 'true_false', 'statements' => [['text' => 'x', 'answer' => 'true'], ['text' => 'y', 'answer' => 'unknown']]], ['no_answer']],
            'a number typed as a formula' => [['type' => 'short_answer', 'accepted_answers' => ['\(2,5\)']], [], ['answer_kind' => 'number', 'accepted_answers' => ['2.5']]],
            'a text answer' => [['type' => 'short_answer', 'accepted_answers' => ['Hà Nội']], [], ['answer_kind' => 'text']],
            'one text answer in two cases' => [['type' => 'short_answer', 'accepted_answers' => ['cạnh huyền', 'Cạnh  huyền', 'huyền']], [], ['accepted_answers' => ['cạnh huyền', 'huyền']]],
            'blanks' => [['type' => 'fill_blank', 'prompt' => 'A [[1]] b', 'blanks' => [['no' => 1, 'accepted' => ['is'], 'choices' => []]]], []],
            'a blank the text does not have' => [['type' => 'fill_blank', 'prompt' => 'A b', 'blanks' => [['no' => 1, 'accepted' => ['is'], 'choices' => []]]], ['incomplete']],
            'matching worked out by the AI' => [['type' => 'matching', 'answer_source' => 'ai', 'pairs' => [['left' => 'a', 'right' => '1'], ['left' => 'b', 'right' => '2']]], ['unverified']],
            'an essay without a model answer' => [['type' => 'essay', 'answer_source' => 'ai'], []],
            'listening, hard to read, misprinted' => [['options' => Fake::options('A', 'a', 'b'), 'needs_audio' => true, 'unsure' => 'mờ', 'print_error' => 'trùng'], ['unsure', 'print_error', 'missing_audio']],
            'a type LF does not know' => [['type' => 'crossword'], [], ['question_type' => 'essay']],
        ];
    }

    #[DataProvider('readings')]
    public function test_a_reading_gets_the_right_flags(array $question, array $flags, array $content = []): void
    {
        $item = $this->items([Fake::question($question)])[0];
        $this->assertSame($flags, array_column($item['flags'], 'code'));
        $this->assertSame($content, array_intersect_key($item['content'], $content));
    }

    public function test_pictures_are_numbered_in_reading_order_and_kept_on_the_page(): void
    {
        $box = fn (int $page, int $x) => ['page' => $page, 'x' => $x, 'y' => 0, 'width' => 200, 'height' => 100];
        $item = $this->items([Fake::question(['prompt' => 'Xem [[image:2]] rồi [[image:9]] xong', 'options' => Fake::options('A', 'a', 'b'),
            'figures' => [$box(1, 100), $box(1, 900), $box(7, 0)]])], 1)[0];

        // Frame 9 does not exist and frame 3 is on a page that does not; frame 1 had no mark.
        $this->assertSame("Xem\n[[image:1]]\nrồi\nxong\n[[image:2]]", $item['content']['prompt']);
        $this->assertSame([['page' => 1, 'x' => 0.9, 'y' => 0.0, 'w' => 0.1, 'h' => 0.1], ['page' => 1, 'x' => 0.1, 'y' => 0.0, 'w' => 0.2, 'h' => 0.1]], $item['figures']);
    }

    public function test_a_formula_command_gets_its_lost_backslash_back(): void
    {
        $prompt = fn (string $text) => $this->items([Fake::question(['prompt' => $text, 'options' => Fake::options('A', 'a', 'b')])])[0]['content']['prompt'];
        $this->assertSame('Góc \(43^\circ\), \(\dfrac{1}{2}+\sqrt{2}\), \(\widehat{A}=5^\circ\)', $prompt('Góc \(43^circ\), \(dfrac{1}{2}+sqrt{2}\), \(\widehat{A}=5^\circ\)'));
        $this->assertSame('frac, circ và \(a\circb+x\)', $prompt('frac, circ và \(a\circb+x\)'));
    }

    public function test_a_passage_comes_once_before_its_questions(): void
    {
        $passage = fn (string $key) => ['key' => $key, 'title' => '', 'text' => 'Nội dung '.$key, 'page' => 1, 'figures' => []];
        $items = (new CaptureNormalizer)->items(['passages' => [$passage('p1'), $passage('p1'), $passage('p2')], 'questions' => [
            Fake::question(['prompt' => 'một', 'passage_key' => 'p1', 'section' => 'I']), Fake::question(['prompt' => 'lẻ', 'passage_key' => 'px']),
            Fake::question(['prompt' => 'hai', 'passage_key' => 'p1']), Fake::question(['prompt' => ' ']),
        ]], 1);

        $this->assertSame([['passage', 'Nội dung p1', null], ['question', 'một', 'p1'], ['question', 'hai', 'p1'], ['question', 'lẻ', null]],
            array_map(fn (array $item) => [$item['kind'], $item['content']['content'] ?? $item['content']['prompt'], $item['parent_key']], $items));
        $this->assertSame('I', $items[0]['section']);
    }

    /** @return array<string, array{0: array<string, mixed>, 1: list<string>, 2: bool}> */
    public static function secondAnswers(): array
    {
        return [
            'same choice' => [['options' => Fake::options('B', 'a', 'b')], ['b'], true],
            'other choice' => [['options' => Fake::options('B', 'a', 'b')], ['A'], false],
            'choices in any order' => [['type' => 'multiple_choice', 'options' => Fake::options('AC', 'a', 'b', 'c')], ['C', 'A'], true],
            'statements' => [['type' => 'true_false', 'statements' => [['text' => 'x', 'answer' => 'true'], ['text' => 'y', 'answer' => 'false']]], ['True', 'true'], false],
            'the same number' => [['type' => 'short_answer', 'accepted_answers' => ['2,5']], ['2.50'], true],
            'text in another case' => [['type' => 'short_answer', 'accepted_answers' => ['Hà Nội']], ['hà  nội'], true],
            'one blank missing' => [['type' => 'fill_blank', 'prompt' => '[[1]] [[2]]', 'blanks' => [['no' => 1, 'accepted' => ['a'], 'choices' => []], ['no' => 2, 'accepted' => ['b'], 'choices' => []]]], ['a'], false],
        ];
    }

    #[DataProvider('secondAnswers')]
    public function test_the_second_pass_flags_only_a_difference(array $question, array $answers, bool $same): void
    {
        $content = $this->items([Fake::question($question)])[0]['content'];
        $flag = CaptureChecker::flag($content, 'ai', ['answers' => $answers, 'other_correct' => '']);
        $this->assertSame($same ? null : 'check_answer', $flag['code'] ?? null);
        $this->assertSame('unverified', CaptureChecker::flag($content, 'ai', null)['code']);
        $this->assertNull(CaptureChecker::flag($content, 'document', null));
    }

    public function test_the_openai_call_sends_pages_and_nothing_about_the_centre(): void
    {
        config(['services.openai.key' => 'test-key']);
        Http::preventStrayRequests();
        Http::fake(['api.openai.com/*' => Http::response(['status' => 'completed', 'usage' => ['input_tokens' => 11, 'output_tokens' => 7],
            'output' => [['type' => 'reasoning'], ['type' => 'message', 'content' => [['type' => 'output_text', 'text' => '{"results":[]}']]]]])]);
        $path = tempnam(sys_get_temp_dir(), 'cap');
        file_put_contents($path, 'jpeg');
        try {
            $answer = (new OpenAiQuestionCaptureProvider)->answer('a-model', 'Đọc', [new CapturePage(1, $path, 'image/jpeg', 'Lớp chữ')], 'exam_answers', QuestionCaptureContract::checkSchema());
        } finally {
            unlink($path);
        }

        $this->assertSame(['data' => ['results' => []], 'input_tokens' => 11, 'output_tokens' => 7], $answer);
        Http::assertSent(function (Request $request): bool {
            $this->assertSame(['model', 'store', 'reasoning', 'max_output_tokens', 'input', 'text'], array_keys($request->data()));
            $this->assertFalse($request['store']);
            $this->assertSame([true, 'json_schema'], [$request['text']['format']['strict'], $request['text']['format']['type']]);
            $this->assertSame('data:image/jpeg;base64,'.base64_encode('jpeg'), $request['input'][0]['content'][2]['image_url']);
            $this->assertStringContainsString('Lớp chữ', $request['input'][0]['content'][1]['text']);

            return $request->hasHeader('Authorization', 'Bearer test-key');
        });
    }

    /** @return array<string, array{0: int, 1: array<string, mixed>, 2: string}> */
    public static function openAiFailures(): array
    {
        return [
            'too many requests' => [429, [], 'provider_busy'],
            'server error' => [503, [], 'provider_busy'],
            'bad key' => [401, ['error' => ['code' => 'invalid_api_key', 'message' => 'secret']], 'provider_failed'],
            'cut off' => [200, ['status' => 'incomplete', 'incomplete_details' => ['reason' => 'max_output_tokens']], 'output_too_long'],
            'refused' => [200, ['status' => 'completed', 'output' => [['content' => [['type' => 'refusal', 'refusal' => 'no']]]]], 'refused'],
            'not JSON' => [200, ['status' => 'completed', 'output' => [['content' => [['type' => 'output_text', 'text' => 'hello']]]]], 'provider_failed'],
        ];
    }

    #[DataProvider('openAiFailures')]
    public function test_an_openai_failure_becomes_a_safe_code(int $status, array $body, string $code): void
    {
        config(['services.openai.key' => 'test-key']);
        Http::fake(['*' => Http::response($body, $status)]);
        try {
            (new OpenAiQuestionCaptureProvider)->answer('a-model', 'Đọc', [], 'exam_answers', QuestionCaptureContract::checkSchema());
            $this->fail('It answered.');
        } catch (QuestionCaptureFailure $failure) {
            $this->assertSame([$code, $code], [$failure->errorCode, $failure->getMessage()]);
        }
    }

    public function test_every_error_flag_and_status_has_words_in_both_languages(): void
    {
        foreach (['vi', 'en'] as $locale) {
            foreach (QuestionCaptureFailure::CODES as $code) {
                $this->assertTrue(trans()->has('lf.LF_assessment_capture_error_'.$code, $locale, false), $locale.' '.$code);
            }
            foreach (['check_answer', 'unverified', 'no_answer', 'unsure', 'print_error', 'missing_audio', 'incomplete'] as $flag) {
                $this->assertTrue(trans()->has('lf.LF_assessment_capture_flag_'.$flag, $locale, false), $locale.' '.$flag);
            }
        }
        foreach (['LF_assessment_capture_', 'LF_assessment_similar_'] as $prefix) {
            $keys = fn (string $locale) => array_values(array_filter(array_keys(require base_path("resources/lang/{$locale}/lf.php")), fn ($key) => str_starts_with($key, $prefix)));
            $this->assertSame($keys('vi'), $keys('en'));
        }
    }

    public function test_new_questions_keep_to_the_types_and_counts_asked_for(): void
    {
        $question = fn (string $prompt, string $level, array $values = []) => array_diff_key(Fake::question(['prompt' => $prompt, 'cognitive_level' => $level, 'evidence' => 'Trang nói vậy.',
            'options' => Fake::options('A', 'a', 'b')] + $values), ['answer_source' => true, 'points' => true, 'unsure' => true, 'number' => true, 'section' => true]);
        $items = (new CaptureNormalizer)->composed(['passages' => [], 'questions' => [
            $question('một', 'recognition'), $question('sai dạng', 'recognition', ['type' => 'essay']), $question('hai', 'recognition'), $question('dư', 'recognition'),
            $question('sai mức', 'application'), $question('ba', 'comprehension'),
        ]], 1, ['levels' => ['recognition' => 2, 'comprehension' => 1], 'types' => ['single_choice']]);

        $this->assertSame([['1', 'một', 'recognition'], ['2', 'hai', 'recognition'], ['3', 'ba', 'comprehension']],
            array_map(fn (array $item) => [$item['content']['number'], $item['content']['prompt'], $item['content']['cognitive_level']], $items));
        $this->assertSame(['ai', 'Trang nói vậy.', []], [$items[0]['answer_source'], $items[0]['content']['evidence'], $items[0]['flags']]);
    }

    public function test_similar_questions_that_cannot_be_used_are_dropped(): void
    {
        $content = fn (string $prompt, string $right, array ...$options) => ['question_type' => 'single_choice', 'prompt' => $prompt, 'default_points' => '2.00',
            'options' => array_map(fn (string $text) => ['text' => $text, 'correct' => $text === $right], $options[0])];
        $original = $content('Tính 2 + 3', '5', ['5', '6']);
        $originals = collect([7 => (object) ['id' => 7, 'content' => $original, 'variants' => [CaptureNormalizer::fingerprint($content('Tính 1 + 1', '2', ['2', '3']))]]]);
        $made = fn (int $id, string $prompt, array $options) => ['original_id' => $id, 'type' => 'essay'] + array_diff_key(Fake::question(['prompt' => $prompt, 'options' => $options]), ['answer_source' => true, 'type' => true]);

        $result = (new CaptureNormalizer)->variants(['questions' => [
            $made(7, 'tính  2 + 3', Fake::options('B', '6', '5')),      // the original, its choices swapped
            $made(7, 'Tính 1 + 1', Fake::options('A', '2', '3')),       // already in the group
            $made(7, 'Tính 4 + 4', Fake::options('', '8', '9')),        // no answer
            $made(8, 'Tính 9 + 9', Fake::options('A', '18', '19')),     // no such original
            $made(7, 'Tính 4 + 5', Fake::options('A', '9', '8')),
            $made(7, 'Tính 4 + 5', Fake::options('A', '9', '8')),       // twice
            $made(7, 'Tính 3 + 3', Fake::options('A', '6', '8')),
            $made(7, 'Tính 5 + 5', Fake::options('A', '10', '8')),      // more than asked for
        ]], $originals, 2);

        $this->assertSame(6, $result['dropped']);
        $this->assertSame([['Tính 4 + 5', '1', 'single_choice', '2.00', 7, null], ['Tính 3 + 3', '2', 'single_choice', '2.00', 7, null]],
            array_map(fn (array $row) => [$row['content']['prompt'], $row['content']['number'], $row['content']['question_type'], $row['content']['default_points'], $row['source_question_id'], $row['page']], $result['rows']));
    }

    public function test_every_schema_is_strict(): void
    {
        $walk = function (array $schema) use (&$walk): void {
            if (($schema['type'] ?? null) === 'object') {
                $this->assertFalse($schema['additionalProperties']);
                $this->assertSame(array_keys($schema['properties']), $schema['required']);
                array_map($walk, $schema['properties']);
            } elseif (($schema['type'] ?? null) === 'array') {
                $walk($schema['items']);
            }
        };
        array_map($walk, [QuestionCaptureContract::readSchema(), QuestionCaptureContract::checkSchema(), QuestionCaptureContract::variantSchema(),
            $compose = QuestionCaptureContract::composeSchema(['levels' => ['recognition' => 2], 'types' => ['essay']])]);
        $question = $compose['properties']['questions']['items']['properties'];
        $this->assertSame([['recognition'], ['essay']], [$question['cognitive_level']['enum'], $question['type']['enum']]);
    }

    private function items(array $questions, int $pages = 1): array
    {
        return (new CaptureNormalizer)->items(['passages' => [], 'questions' => $questions], $pages);
    }
}
