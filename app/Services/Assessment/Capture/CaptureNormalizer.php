<?php

namespace App\Services\Assessment\Capture;

use App\Services\Assessment\AssessmentMarkup;
use App\Services\Assessment\AssessmentPromptMediaService;
use App\Services\Assessment\AssessmentQuestionService;
use App\Services\Assessment\QuestionTypes\Numbers;
use App\Services\Assessment\QuestionTypes\QuestionTypes;
use App\Services\Assessment\QuestionTypes\ShortAnswer;
use App\Support\Ai\QuestionCaptureContract;
use Illuminate\Support\Collection;

/**
 * Turns what a provider read (QuestionCaptureContract) into the rows an author reviews: question data in the shape the
 * question form saves, checked with the same type rules, plus the flags that need a look (ADR-0046 D1, D6). Whatever it
 * returns can be saved at least as Nháp.
 */
final class CaptureNormalizer
{
    private const MAX_PROMPT = 20000;

    private const MAX_LINE = 2000;

    private const MAX_QUESTIONS = 300;

    /**
     * @param  array<string, mixed>  $data  an answer that passed QuestionCaptureContract::assertRead()
     * @return list<array{kind: string, key: string|null, parent_key: string|null, page: int, section: string|null,
     *     content: array<string, mixed>, figures: list<array<string, mixed>>, answer_source: string|null, flags: list<array{code: string, note: string}>}>
     */
    public function items(array $data, int $pageCount): array
    {
        $questions = array_slice(array_values(array_filter($data['questions'], fn ($question) => is_array($question)
            && ($this->text($question['prompt'] ?? '') !== '' || $this->text($question['instruction'] ?? '') !== ''))), 0, self::MAX_QUESTIONS);
        $used = array_filter(array_map(fn (array $question) => $this->text($question['passage_key'] ?? ''), $questions));

        $passages = [];
        foreach ($data['passages'] as $passage) {
            $key = is_array($passage) ? $this->text($passage['key'] ?? '') : '';
            // A passage no question points to is a stray lead-in; one is kept once.
            if ($key !== '' && ! isset($passages[$key]) && in_array($key, $used, true)) {
                $item = $this->passage($passage, $key, $pageCount);
                if ($item['content']['content'] !== '') {
                    $passages[$key] = $item;
                }
            }
        }

        $items = [];
        $placed = [];
        foreach ($questions as $question) {
            $key = $this->text($question['passage_key'] ?? '');
            $key = isset($passages[$key]) ? $key : null;
            // The questions of a passage stay together after it: LF orders them inside the passage.
            if ($key !== null && ! isset($placed[$key])) {
                $placed[$key] = [];
                $items[] = ['passage' => $key];
            }
            $item = $this->question($question, $key, $pageCount);
            $key === null ? $items[] = ['item' => $item] : $placed[$key][] = $item;
        }

        return collect($items)->flatMap(fn (array $entry) => isset($entry['item']) ? [$entry['item']]
            : [['section' => $placed[$entry['passage']][0]['section']] + $passages[$entry['passage']], ...$placed[$entry['passage']]])->values()->all();
    }

    /**
     * Soạn câu mới (ADR-0046 D8): the rows of the types and levels asked for, no more than each level's count.
     *
     * @param  array{levels: array<string, int>, types: list<string>}  $options
     * @return list<array<string, mixed>> as items()
     */
    public function composed(array $data, int $pageCount, array $options): array
    {
        $left = $options['levels'];
        $data['questions'] = array_values(array_map(fn (array $question) => ['answer_source' => 'ai'] + $question, array_filter($data['questions'],
            function ($question) use (&$left, $options): bool {
                $level = is_array($question) && is_string($question['cognitive_level'] ?? null) ? $question['cognitive_level'] : '';

                return ($left[$level] ?? 0) > 0 && in_array($question['type'] ?? null, $options['types'], true) && $left[$level]-- > 0;
            })));

        $number = 0;

        return array_map(function (array $item) use (&$number): array {
            return $item['kind'] === 'question' ? ['content' => ['number' => (string) ++$number] + $item['content']] + $item : $item;
        }, $this->items($data, $pageCount));
    }

    /**
     * Câu tương tự (ADR-0046 D9): the candidates of each original that can be used as they are and repeat nothing of its
     * group, in the order of the originals.
     *
     * @param  Collection<int, object>  $originals  CaptureOriginals::load(), by question id
     * @return array{rows: list<array<string, mixed>>, dropped: int}
     */
    public function variants(array $data, Collection $originals, int $per): array
    {
        $rows = [];
        $seen = $originals->map(fn (object $original) => [self::fingerprint($original->content), ...$original->variants]);
        foreach ($data['questions'] as $raw) {
            $id = is_array($raw) && is_scalar($raw['original_id'] ?? null) ? (int) $raw['original_id'] : 0;
            $original = $originals->get($id);
            if ($original === null || count($rows[$id] ?? []) >= $per || $this->text($raw['prompt'] ?? '') === '') {
                continue;
            }
            $item = $this->question(['type' => $original->content['question_type'], 'answer_source' => 'ai'] + array_diff_key($raw, ['figures' => true]), null, 1);
            $print = self::fingerprint($item['content']);
            $handGraded = QuestionTypes::get($original->content['question_type'])->gradedByHand();
            if (array_intersect(array_column($item['flags'], 'code'), ['incomplete', 'no_answer']) !== []
                || ($handGraded && $item['content']['reference_answer'] === null) || in_array($print, $seen[$id], true)) {
                continue;
            }
            $seen[$id] = [...$seen[$id], $print];
            $item['content'] = ['number' => (string) (count($rows[$id] ?? []) + 1), 'default_points' => $original->content['default_points']] + $item['content'];
            $rows[$id][] = ['page' => null, 'source_question_id' => $id] + $item;
        }
        $kept = $originals->keys()->flatMap(fn (int $id) => $rows[$id] ?? [])->all();

        return ['rows' => $kept, 'dropped' => count($data['questions']) - count($kept)];
    }

    /** What makes two questions the same: the text and every answer, whatever their order, spacing and case. */
    public static function fingerprint(array $content): string
    {
        $parts = [];
        array_walk_recursive($content, function ($value, $key) use (&$parts): void {
            if (in_array($key, ['text', 'left', 'right'], true) || (is_int($key) && is_string($value))) {
                $parts[] = ShortAnswer::comparableText($value);
            }
        });
        sort($parts);

        return md5(ShortAnswer::comparableText(AssessmentMarkup::plain($content['prompt'], AssessmentMarkup::MARKUP, true))."\n".implode("\n", array_filter($parts, fn (string $part) => $part !== '')));
    }

    /** The answer problem of saved item content, or null when the question can be Sẵn sàng. */
    public static function problem(array $content): ?string
    {
        $type = QuestionTypes::get($content['question_type']);

        return $type->answerProblem($type->optionsFrom($content), self::context($content));
    }

    private function passage(array $passage, string $key, int $pageCount): array
    {
        [$text, $figures] = $this->withFigures($this->block($passage['text'] ?? ''), $passage['figures'] ?? [], $pageCount, 'passage');
        $title = $this->line($passage['title'] ?? '', 200);

        return [
            'kind' => 'passage', 'key' => $key, 'parent_key' => null, 'page' => $this->page($passage['page'] ?? 1, $pageCount), 'section' => null,
            'content' => ['title' => $title !== '' ? $title : AssessmentMarkup::excerpt($text, AssessmentMarkup::MARKUP, false, 80), 'content' => $text],
            'figures' => $figures, 'answer_source' => null, 'flags' => [],
        ];
    }

    private function question(array $raw, ?string $passageKey, int $pageCount): array
    {
        $type = in_array($raw['type'] ?? null, QuestionCaptureContract::TYPES, true) ? $raw['type'] : 'essay';
        $instruction = $this->block($raw['instruction'] ?? '');
        $prompt = $this->block($raw['prompt'] ?? '');
        // The shared lead of a group of questions opens each of them, as LF shows one question at a time.
        if ($instruction !== '' && ! str_contains($prompt, $instruction)) {
            $prompt = trim('***'.trim($instruction, "* \n")."***\n".$prompt);
        }
        [$prompt, $figures] = $this->withFigures($prompt, $raw['figures'] ?? [], $pageCount, 'question');

        $source = in_array($raw['answer_source'] ?? null, ['document', 'ai', 'none'], true) ? $raw['answer_source'] : 'none';
        $points = is_numeric($raw['points'] ?? null) ? min(1000, max(0, round((float) $raw['points'], 2))) : 0;
        $content = [
            'number' => $this->line($raw['number'] ?? '', 20),
            'question_type' => $type,
            'prompt' => $prompt,
            'explanation' => $this->block($raw['explanation'] ?? '') ?: null,
            'reference_answer' => $this->block($raw['reference_answer'] ?? '') ?: null,
            'default_points' => number_format($points > 0 ? $points : 1, 2, '.', ''),
            'answer_kind' => ShortAnswer::KIND_TEXT,
            'options' => [], 'statements' => [], 'accepted_answers' => [], 'blanks' => [], 'pairs' => [], 'distractors' => [], 'order_items' => [],
        ];
        // Only a question made by the AI has these (D8): the level it was asked for, and what on the page it rests on.
        if (in_array($raw['cognitive_level'] ?? null, AssessmentQuestionService::COGNITIVE_LEVELS, true)) {
            $content['cognitive_level'] = $raw['cognitive_level'];
        }
        if (($evidence = $this->line($raw['evidence'] ?? '', 500)) !== '') {
            $content['evidence'] = $evidence;
        }
        $content = $this->answers($content, $raw, $source === 'none');

        $flags = [];
        $flag = function (string $code, string $note = '') use (&$flags): void {
            $flags[$code] ??= ['code' => $code, 'note' => $note];
        };
        if (($note = $this->line($raw['unsure'] ?? '', 500)) !== '') {
            $flag('unsure', $note);
        }
        if (($note = $this->line($raw['print_error'] ?? '', 500)) !== '') {
            $flag('print_error', $note);
        }
        if (($raw['needs_audio'] ?? false) === true) {
            $flag('missing_audio');
        }

        // Đúng / Sai cannot be saved with an unanswered statement: it is set to Sai and says so.
        if ($type === 'true_false' && array_filter($content['statements'], fn (array $statement) => $statement['answer'] === '') !== []) {
            $content['statements'] = array_map(fn (array $statement) => ['answer' => $statement['answer'] ?: 'false'] + $statement, $content['statements']);
            $source = 'none';
        }
        $rules = QuestionTypes::get($type);
        if ($rules->gradedByHand()) {
            $source = $content['reference_answer'] === null ? 'none' : $source;
        } elseif ($rules->draftProblem($rules->optionsFrom($content), self::context($content)) !== null) {
            // Not even a draft: the answers are dropped, the text stays, and the author writes them.
            $content = ['options' => [], 'statements' => [], 'accepted_answers' => [], 'blanks' => [], 'pairs' => [], 'distractors' => [], 'order_items' => []] + $content;
            $flag('incomplete');
        } elseif ($source === 'none') {
            $flag('no_answer');
        } elseif (self::problem($content) !== null) {
            $flag('incomplete');
        }
        if ($source === 'ai' && ! $rules->gradedByHand() && ! in_array($type, QuestionCaptureContract::CHECKED_TYPES, true)) {
            $flag('unverified');
        }

        return [
            'kind' => 'question', 'key' => null, 'parent_key' => $passageKey, 'page' => $this->page($raw['page'] ?? 1, $pageCount),
            'section' => $this->line($raw['section'] ?? '', 255) ?: null, 'content' => $content, 'figures' => $figures,
            'answer_source' => $source, 'flags' => array_values($flags),
        ];
    }

    /** The answer fields of the question's own type. */
    private function answers(array $content, array $raw, bool $none): array
    {
        $rows = fn (string $key): array => array_values(array_filter(is_array($raw[$key] ?? null) ? $raw[$key] : [], 'is_array'));
        $texts = fn (mixed $list, int $limit = self::MAX_LINE): array => array_values(array_unique(array_filter(
            array_map(fn ($text) => $this->line($text, $limit), is_array($list) ? $list : []), fn (string $text) => $text !== '')));

        switch ($content['question_type']) {
            case 'single_choice':
            case 'multiple_choice':
                $options = array_slice(array_values(array_filter(array_map(fn (array $option) => [
                    'text' => $this->line($option['text'] ?? '', self::MAX_LINE), 'correct' => ! $none && ($option['correct'] ?? false) === true,
                ], $rows('options')), fn (array $option) => $option['text'] !== '')), 0, 20);
                // One right choice at most: two marks on a one-answer question leave it to the author.
                if ($content['question_type'] === 'single_choice' && count(array_filter(array_column($options, 'correct'))) > 1) {
                    $options = array_map(fn (array $option) => ['correct' => false] + $option, $options);
                }
                $content['options'] = $options;
                break;
            case 'true_false':
                $content['statements'] = array_map(fn (array $statement) => [
                    'text' => $this->line($statement['text'] ?? '', self::MAX_LINE),
                    'answer' => ! $none && in_array($statement['answer'] ?? null, ['true', 'false'], true) ? $statement['answer'] : '',
                ], $rows('statements'));
                break;
            case 'short_answer':
                $accepted = $none ? [] : array_slice($texts(array_map(fn ($text) => is_string($text) ? $this->typed($text) : '', (array) ($raw['accepted_answers'] ?? [])), 500), 0, 20);
                // "Hà Nội", "hà nội": one answer when it is marked.
                $content['accepted_answers'] = collect($accepted)->unique(fn (string $text) => ShortAnswer::comparableText($text))->values()->all();
                if ($accepted !== [] && ! in_array(null, array_map(fn (string $text) => Numbers::normalize($text), $accepted), true)) {
                    $content['answer_kind'] = ShortAnswer::KIND_NUMBER;
                    $content['accepted_answers'] = array_values(array_unique(array_map(fn (string $text) => (string) Numbers::normalize($text), $accepted)));
                }
                break;
            case 'fill_blank':
                $content['blanks'] = array_map(function (array $blank) use ($none, $texts): array {
                    $choices = array_values(array_filter(array_map(fn ($choice) => is_array($choice) ? [
                        'text' => $this->line($choice['text'] ?? '', 500), 'correct' => ! $none && ($choice['correct'] ?? false) === true,
                    ] : ['text' => ''], is_array($blank['choices'] ?? null) ? $blank['choices'] : []), fn (array $choice) => $choice['text'] !== ''));

                    return ['no' => (int) ($blank['no'] ?? 0), 'kind' => $choices === [] ? 'input' : 'select',
                        'accepted' => $choices === [] && ! $none ? array_map($this->typed(...), $texts($blank['accepted'] ?? [], 500)) : [], 'choices' => $choices];
                }, array_slice($rows('blanks'), 0, 20));
                break;
            case 'matching':
                $content['pairs'] = $none ? [] : array_map(fn (array $pair) => ['left' => $this->line($pair['left'] ?? '', self::MAX_LINE),
                    'right' => $this->line($pair['right'] ?? '', self::MAX_LINE)], $rows('pairs'));
                $content['distractors'] = $texts($raw['distractors'] ?? []);
                break;
            case 'ordering':
                $content['order_items'] = $none ? [] : $texts($raw['order_items'] ?? []);
                break;
        }

        return $content;
    }

    /**
     * Each kept frame is image n of the text: marks are numbered again in reading order, one without a frame goes, and a
     * frame without a mark is placed at the end.
     *
     * @return array{0: string, 1: list<array{page: int, x: float, y: float, w: float, h: float}>}
     */
    private function withFigures(string $text, mixed $figures, int $pageCount, string $kind): array
    {
        $frames = [];
        foreach (array_values(is_array($figures) ? $figures : []) as $i => $figure) {
            $frame = is_array($figure) ? self::frame($figure['page'] ?? 0, ($figure['x'] ?? 0) / 1000, ($figure['y'] ?? 0) / 1000,
                ($figure['width'] ?? 0) / 1000, ($figure['height'] ?? 0) / 1000, $pageCount) : null;
            if ($frame !== null) {
                $frames[$i + 1] = $frame;
            }
        }
        $kept = [];
        $max = $kind === 'question' ? AssessmentPromptMediaService::QUESTION_IMAGES : 5;
        // A mark in the middle of a line would stay text: it gets a line of its own.
        $text = (string) preg_replace_callback('/[ \t]*\n?[ \t]*\[\[image:(\d+)(?:\|(?:small|wide))?\]\][ \t]*\n?/u', function (array $m) use (&$kept, $frames, $max): string {
            $n = (int) $m[1];
            if (! isset($frames[$n]) || isset($kept[$n]) || count($kept) >= $max) {
                return "\n";
            }
            $kept[$n] = $frames[$n];

            return "\n[[image:".count($kept)."]]\n";
        }, $text);
        foreach ($frames as $n => $frame) {
            if (! isset($kept[$n]) && count($kept) < $max) {
                $kept[$n] = $frame;
                $text .= "\n[[image:".count($kept).']]';
            }
        }

        return [trim((string) preg_replace("/\n{3,}/", "\n\n", $text)), array_values($kept)];
    }

    /**
     * A frame inside its page as shares of it, or null when it is off the page or too small to be a figure.
     *
     * @return array{page: int, x: float, y: float, w: float, h: float}|null
     */
    public static function frame(mixed $page, float $x, float $y, float $w, float $h, int $pageCount): ?array
    {
        $x1 = max(0.0, min(1.0, $x));
        $y1 = max(0.0, min(1.0, $y));
        $x2 = max(0.0, min(1.0, $x + $w));
        $y2 = max(0.0, min(1.0, $y + $h));
        if ((int) $page < 1 || (int) $page > $pageCount || $x2 - $x1 < 0.01 || $y2 - $y1 < 0.01) {
            return null;
        }

        return ['page' => (int) $page, 'x' => round($x1, 4), 'y' => round($y1, 4), 'w' => round($x2 - $x1, 4), 'h' => round($y2 - $y1, 4)];
    }

    /** @return array{prompt: string, content_format: string, scoring_method: string, numeric_tolerance: null} */
    private static function context(array $content): array
    {
        return ['prompt' => $content['prompt'], 'content_format' => AssessmentMarkup::MARKUP,
            'scoring_method' => QuestionTypes::get($content['question_type'])->scoringMethod(QuestionTypes::get($content['question_type'])->scoringMethods()[0]), 'numeric_tolerance' => null];
    }

    /** A typed answer is compared as text, so formula marks around it go. */
    private function typed(string $text): string
    {
        return trim((string) preg_replace('/^\\\\\((.*)\\\\\)$/su', '$1', trim($text)));
    }

    private function page(mixed $page, int $pageCount): int
    {
        return max(1, min($pageCount, (int) $page));
    }

    private function text(mixed $value): string
    {
        // Control characters and the private use area AssessmentMarkup keeps for itself never belong in content.
        $text = is_scalar($value) ? trim((string) preg_replace('/[\x{0}-\x{8}\x{B}\x{C}\x{E}-\x{1F}\x{7F}\x{E000}-\x{F8FF}]/u', '', (string) $value)) : '';

        // `43^circ`: a command of a formula that lost its backslash shows as letters.
        return (string) preg_replace_callback('/\\\\\(.*?\\\\\)/su', fn (array $formula) => preg_replace('/(?<![\\\\\p{L}])(circ|dfrac|frac|sqrt|widehat|cdot|Delta)(?!\p{L})/u', '\\\\$1', $formula[0]), $text);
    }

    private function block(mixed $value): string
    {
        return mb_substr(str_replace(["\r\n", "\r"], "\n", $this->text($value)), 0, self::MAX_PROMPT);
    }

    private function line(mixed $value, int $limit): string
    {
        return mb_substr((string) preg_replace('/\s+/u', ' ', $this->text($value)), 0, $limit);
    }
}
