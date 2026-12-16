<?php

namespace App\Services\Assessment\QuestionTypes;

use App\Services\Assessment\AssessmentMarkup;
use Closure;
use Illuminate\Support\Collection;

/**
 * Điền chỗ trống (ADR-0036 D8.3): the prompt holds blanks `[[1]]`, `[[2]]`…; each blank is either typed (accepted
 * answers, compared like Đáp án ngắn kiểu chữ) or picked from a list (2–10 choices, one correct). Rows carry the blank
 * number in `group_no`. A part is a blank.
 */
final class FillBlank extends StructuredType
{
    public const MAX_BLANKS = 20;

    public const KIND_INPUT = 'input';

    public const KIND_SELECT = 'select';

    public function key(): string
    {
        return 'fill_blank';
    }

    public function scoringMethods(): array
    {
        return [Scoring::PER_PART, Scoring::ALL_OR_NOTHING];
    }

    public function allowsScoreOverride(): bool
    {
        return true;
    }

    public function drawsPrompt(): bool
    {
        return true;
    }

    /** Editor data: `blanks` [{no, kind: input|select, accepted: [text], choices: [{text, correct}]}]. */
    public function optionsFrom(array $data): array
    {
        $options = [];
        foreach (array_values($data['blanks'] ?? []) as $blank) {
            $no = (int) ($blank['no'] ?? 0);
            if (($blank['kind'] ?? self::KIND_INPUT) === self::KIND_SELECT) {
                foreach (array_values($blank['choices'] ?? []) as $choice) {
                    $text = trim((string) ($choice['text'] ?? ''));
                    if ($text !== '') {
                        $options[] = ['text' => $text, 'correct' => (bool) ($choice['correct'] ?? false), 'role' => 'blank_choice', 'group' => $no];
                    }
                }
            } else {
                foreach (array_values($blank['accepted'] ?? []) as $text) {
                    $text = trim((string) $text);
                    if ($text !== '') {
                        $options[] = ['text' => $text, 'correct' => true, 'role' => 'blank_accepted', 'group' => $no];
                    }
                }
            }
        }

        return $options;
    }

    /** @return array<int, list<array<string, mixed>>> rows by blank number */
    private static function byBlank(array $options): array
    {
        $groups = [];
        foreach ($options as $option) {
            $groups[(int) ($option['group'] ?? 0)][] = $option;
        }
        ksort($groups);

        return $groups;
    }

    public function draftProblem(array $options, array $question = []): ?string
    {
        $groups = self::byBlank($options);
        $prompt = AssessmentMarkup::blanks($question['prompt'] ?? '', $question['content_format'] ?? AssessmentMarkup::MARKUP);
        if (count($prompt) > self::MAX_BLANKS || collect(array_keys($groups))->contains(fn (int $no) => $no < 1 || $no > self::MAX_BLANKS)) {
            return 'fill_blank';
        }
        foreach ($groups as $rows) {
            $roles = array_unique(array_column($rows, 'role'));
            if (count($roles) > 1 || ($roles === ['blank_choice'] && (count($rows) > 10 || $this->correct($rows) > 1))) {
                return 'fill_blank_select';
            }
        }

        return null;
    }

    public function answerProblem(array $options, array $question = []): ?string
    {
        if (($problem = $this->draftProblem($options, $question)) !== null) {
            return $problem;
        }
        $groups = self::byBlank($options);
        $marks = AssessmentMarkup::blankMarks($question['prompt'] ?? '', $question['content_format'] ?? AssessmentMarkup::MARKUP);
        // One field per number: a number used twice would draw two fields of one answer, the later one winning.
        if (count($marks) !== count(array_unique($marks))) {
            return 'fill_blank_repeat';
        }
        $numbers = array_values(array_unique($marks));
        sort($numbers);
        if ($numbers === [] || $numbers !== range(1, count($numbers)) || array_keys($groups) !== $numbers) {
            return 'fill_blank';
        }
        foreach ($groups as $rows) {
            if ($rows[0]['role'] === 'blank_choice' && (count($rows) < 2 || $this->correct($rows) !== 1)) {
                return 'fill_blank_select';
            }
        }
        // Two choices of one list alike (as typed answers compare) look the same to the learner: refused, a draft keeps
        // them (rà Kiểm tra 2026-12-05), as for Trắc nghiệm.
        foreach ($groups as $rows) {
            $texts = array_map(fn (array $row) => ShortAnswer::comparableText((string) $row['text']), $rows);
            if ($rows[0]['role'] === 'blank_choice' && count($texts) !== count(array_unique($texts))) {
                return 'fill_blank_choice_repeat';
            }
        }

        return null;
    }

    private function correct(array $rows): int
    {
        return count(array_filter($rows, fn (array $row) => (bool) $row['correct']));
    }

    public function editorState(Collection $options, ?object $question = null): array
    {
        return ['fillBlanks' => collect(self::byBlank(self::optionArrays($options)))->map(fn (array $rows, int $no) => $rows[0]['role'] === 'blank_choice'
            ? ['no' => $no, 'kind' => self::KIND_SELECT, 'accepted' => [''], 'choices' => array_map(fn (array $row) => ['text' => $row['text'], 'correct' => $row['correct']], $rows)]
            : ['no' => $no, 'kind' => self::KIND_INPUT, 'accepted' => array_column($rows, 'text'), 'choices' => [['text' => '', 'correct' => true], ['text' => '', 'correct' => false]]],
        )->values()];
    }

    public function snapshot(Collection $rows, object $question): array
    {
        $blanks = [];
        $correct = [];
        foreach (self::byBlank(self::optionArrays($rows)) as $no => $options) {
            if ($options[0]['role'] === 'blank_choice') {
                $choices = array_map(fn (array $option, int $n) => ['key' => $n + 1, 'text' => $option['text']], $options, array_keys($options));
                $blanks[] = ['no' => $no, 'kind' => self::KIND_SELECT, 'choices' => $choices];
                $right = array_search(true, array_column($options, 'correct'), true);
                $correct[(string) $no] = ['key' => $right === false ? null : $right + 1];
            } else {
                $blanks[] = ['no' => $no, 'kind' => self::KIND_INPUT];
                $correct[(string) $no] = ['accepted' => array_column($options, 'text')];
            }
        }

        return ['options' => ['blanks' => $blanks], 'correct' => ['blanks' => (object) $correct]];
    }

    /** @return array<string, array<string, mixed>> blank number → its frozen blank */
    private static function frozenBlanks(object $versionQuestion): array
    {
        $blanks = [];
        foreach (self::decode($versionQuestion->options_snapshot)['blanks'] ?? [] as $blank) {
            $blanks[(string) $blank['no']] = $blank;
        }

        return $blanks;
    }

    /** Typed text is kept trimmed (at most 500 characters), a choice by its key; unknown blanks are dropped. */
    public function answerValues(object $versionQuestion, array $answer): array
    {
        $blanks = self::frozenBlanks($versionQuestion);
        $response = [];
        foreach ((array) ($answer['response'] ?? []) as $no => $value) {
            $blank = $blanks[(string) $no] ?? null;
            if ($blank === null || is_array($value)) {
                continue;
            }
            if ($blank['kind'] === self::KIND_SELECT) {
                $key = filter_var($value, FILTER_VALIDATE_INT);
                if ($key !== false && collect($blank['choices'])->contains('key', $key)) {
                    $response[(string) $no] = $key;
                }
            } elseif (($text = mb_substr(trim((string) $value), 0, 500)) !== '') {
                $response[(string) $no] = $text;
            }
        }
        ksort($response, SORT_NUMERIC);

        return self::response($response === [] ? null : (object) $response);
    }

    /** @return array<string, bool> blank number → right */
    private static function marks(object $versionQuestion, ?object $answer): array
    {
        $correct = (array) (self::decode($versionQuestion->correct_answer_snapshot)['blanks'] ?? []);
        $given = self::given($answer);
        $marks = [];
        foreach ($correct as $no => $expected) {
            $value = $given[(string) $no] ?? null;
            $marks[(string) $no] = $value !== null && (array_key_exists('key', $expected)
                ? (int) $value === (int) $expected['key'] && ! is_string($value)
                : collect($expected['accepted'] ?? [])->contains(fn ($text) => ShortAnswer::comparableText((string) $text) === ShortAnswer::comparableText((string) $value)));
        }

        return $marks;
    }

    public function keyCorrectionView(object $versionQuestion): ?string
    {
        return 'assessments.results.corrections.fill_blank';
    }

    /**
     * `blanks`: per blank number, `key` (the right choice of a select blank) or `extra` (more accepted answers of a
     * typed blank, one per line, added to those in force). A blank left alone keeps its answer.
     */
    public function correctedKey(object $versionQuestion, array $input): ?array
    {
        $correct = (array) (self::decode($versionQuestion->correct_answer_snapshot)['blanks'] ?? []);
        $asked = (array) ($input['blanks'] ?? []);
        $blanks = [];
        foreach (self::frozenBlanks($versionQuestion) as $no => $blank) {
            $current = (array) ($correct[$no] ?? []);
            $mine = (array) ($asked[$no] ?? []);
            if ($blank['kind'] === self::KIND_SELECT) {
                $key = filter_var($mine['key'] ?? ($current['key'] ?? null), FILTER_VALIDATE_INT);
                if ($key === false || ! collect($blank['choices'] ?? [])->contains('key', $key)) {
                    return null;
                }
                $blanks[(string) $no] = ['key' => $key];

                continue;
            }
            $accepted = array_values($current['accepted'] ?? []);
            if (trim((string) ($mine['extra'] ?? '')) !== '') {
                $accepted = ShortAnswer::extraAnswers($mine['extra'], false, $accepted) ?? $accepted;
            }
            $blanks[(string) $no] = ['accepted' => $accepted];
        }

        return $blanks === [] ? null : ['blanks' => (object) $blanks];
    }

    public function ratio(object $versionQuestion, ?object $answer): float
    {
        $marks = self::marks($versionQuestion, $answer);

        return Scoring::ratio($versionQuestion->scoring_method ?? null, count(array_filter($marks)), count($marks));
    }

    public function review(object $versionQuestion, ?object $answer, bool $reveal): ?array
    {
        $correct = (array) (self::decode($versionQuestion->correct_answer_snapshot)['blanks'] ?? []);
        $given = self::given($answer);
        $marks = self::marks($versionQuestion, $answer);
        $rows = [];
        // Several accepted spellings read "1 600 (hoặc 1600, 1.600)", not the raw "1 600 | 1600 | 1.600" (rà UI 2026-12-15).
        $accepted = function (array $answers): string {
            $answers = array_values($answers);

            return count($answers) < 2 ? (string) ($answers[0] ?? '')
                : __('lf.LF_assessment_result_part_expected_or', ['first' => $answers[0], 'others' => implode(', ', array_slice($answers, 1))]);
        };
        foreach (self::frozenBlanks($versionQuestion) as $no => $blank) {
            $value = $given[$no] ?? null;
            $choice = fn ($key) => collect($blank['choices'] ?? [])->firstWhere('key', (int) $key)['text'] ?? null;
            $expected = $correct[$no] ?? [];
            $rows[] = [
                'label' => '('.$no.')',
                'text' => null,
                'given' => $value === null ? null : ($blank['kind'] === self::KIND_SELECT ? $choice($value) : (string) $value),
                'expected' => ! $reveal ? null : ($blank['kind'] === self::KIND_SELECT ? $choice($expected['key'] ?? null) : $accepted((array) ($expected['accepted'] ?? []))),
                'right' => $marks[$no] ?? false,
            ];
        }

        return $rows;
    }

    /**
     * One line per blank: `[1] Hà Nội | Ha Noi` (typed) or `[2] mèo | *chó | gà` (`*` marks the correct choice). A
     * select blank of a draft with no choice marked yet is written `[2]* mèo | chó`, so it comes back as a select blank.
     */
    public function exportCells(Collection $options, object $question): ?array
    {
        $lines = [];
        foreach (self::byBlank(self::optionArrays($options)) as $no => $rows) {
            $unmarked = $rows[0]['role'] === 'blank_choice' && $this->correct($rows) === 0;
            $lines[] = '['.$no.']'.($unmarked ? '*' : '').' '.implode(' | ', array_map(fn (array $row) => ($row['role'] === 'blank_choice' && $row['correct'] ? '*' : '').$row['text'], $rows));
        }

        return ['choices' => [], 'answer' => implode("\n", $lines)];
    }

    public function importFields(array $item, Closure $fail): array
    {
        $blanks = [];
        foreach (preg_split('/\R/u', $item['answer']) ?: [] as $line) {
            if (($line = trim($line)) === '') {
                continue;
            }
            if (! preg_match('/^\[(\d{1,2})\]((?:\*(?=\s))?)\s*(.+)$/u', $line, $m)) {
                $fail('answer_blank', ['value' => $line]);
            }
            $parts = array_values(array_filter(array_map('trim', explode('|', $m[3])), fn ($text) => $text !== ''));
            if (collect($parts)->contains(fn ($text) => mb_strlen($text) > 500)) {
                $fail('too_long');
            }
            $select = $m[2] === '*' || collect($parts)->contains(fn ($text) => str_starts_with($text, '*'));
            $blanks[] = $select
                ? ['no' => (int) $m[1], 'kind' => self::KIND_SELECT, 'choices' => array_map(fn ($text) => ['text' => ltrim(substr($text, str_starts_with($text, '*') ? 1 : 0)), 'correct' => str_starts_with($text, '*')], $parts)]
                : ['no' => (int) $m[1], 'kind' => self::KIND_INPUT, 'accepted' => $parts];
        }

        return ['blanks' => $blanks];
    }

    public function takeView(?object $versionQuestion = null): string
    {
        return 'tenant.assessments.answers.fill_blank';
    }
}
