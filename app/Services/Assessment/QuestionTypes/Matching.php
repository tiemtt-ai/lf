<?php

namespace App\Services\Assessment\QuestionTypes;

use Closure;
use Illuminate\Support\Collection;

/**
 * Nối cặp (ADR-0036 D8.4): 2–10 pairs (`match_left` and `match_right` rows sharing `group_no`) and up to 5 right-hand
 * items that match nothing (`match_right`, no group). The version shuffles the right-hand items once and keys them by
 * that order, so neither order nor key gives the answer away. A part is a left-hand item. In Excel the answer cell holds
 * one `left = right` line per pair and `= right` per extra item (Amendment 1.23, D7.12).
 */
final class Matching extends StructuredType
{
    public const MAX_PAIRS = 10;

    public const MAX_DISTRACTORS = 5;

    public function key(): string
    {
        return 'matching';
    }

    public function scoringMethods(): array
    {
        return [Scoring::PER_PART, Scoring::ALL_OR_NOTHING];
    }

    /** Editor data: `pairs` [{left, right}] and `distractors` [text]; empty pairs and items are left out. */
    public function optionsFrom(array $data): array
    {
        $options = [];
        $no = 0;
        foreach (array_values($data['pairs'] ?? []) as $pair) {
            [$left, $right] = [trim((string) ($pair['left'] ?? '')), trim((string) ($pair['right'] ?? ''))];
            if ($left === '' && $right === '') {
                continue;
            }
            $no++;
            $options[] = ['text' => $left, 'correct' => false, 'role' => 'match_left', 'group' => $no];
            $options[] = ['text' => $right, 'correct' => false, 'role' => 'match_right', 'group' => $no];
        }
        foreach (array_values($data['distractors'] ?? []) as $text) {
            if (($text = trim((string) $text)) !== '') {
                $options[] = ['text' => $text, 'correct' => false, 'role' => 'match_right', 'group' => null];
            }
        }

        return $options;
    }

    /** @return array{0: array<int, array{left: string|null, right: string|null}>, 1: list<string>} pairs by number, distractors */
    private static function parts(array $options): array
    {
        $pairs = [];
        $distractors = [];
        foreach ($options as $option) {
            if ($option['role'] === 'match_right' && $option['group'] === null) {
                $distractors[] = $option['text'];
            } else {
                $pairs[(int) $option['group']][$option['role'] === 'match_left' ? 'left' : 'right'] = $option['text'];
            }
        }
        ksort($pairs);

        return [$pairs, $distractors];
    }

    public function draftProblem(array $options, array $question = []): ?string
    {
        [$pairs, $distractors] = self::parts($options);

        return count($pairs) > self::MAX_PAIRS || count($distractors) > self::MAX_DISTRACTORS ? 'matching' : null;
    }

    public function answerProblem(array $options, array $question = []): ?string
    {
        [$pairs] = self::parts($options);
        $incomplete = collect($pairs)->contains(fn (array $pair) => trim((string) ($pair['left'] ?? '')) === '' || trim((string) ($pair['right'] ?? '')) === '');

        if (count($pairs) < 2 || $incomplete) {
            return 'matching';
        }
        // Two left-hand items alike (as typed answers compare) cannot be told apart by the learner, yet each is marked
        // against its own pair: refused, a draft keeps it (rà Kiểm tra 2026-12-05). Alike right-hand items are one item.
        $lefts = array_map(fn (array $pair) => ShortAnswer::comparableText((string) $pair['left']), $pairs);
        if (count($lefts) !== count(array_unique($lefts))) {
            return 'matching_left_repeat';
        }

        return $this->draftProblem($options, $question);
    }

    public function editorState(Collection $options, ?object $question = null): array
    {
        [$pairs, $distractors] = self::parts(self::optionArrays($options));

        return [
            'matchPairs' => collect($pairs)->map(fn (array $pair) => ['left' => $pair['left'] ?? '', 'right' => $pair['right'] ?? ''])->values()->pad(2, ['left' => '', 'right' => '']),
            'matchDistractors' => collect($distractors)->values(),
        ];
    }

    public function snapshot(Collection $rows, object $question): array
    {
        [$pairs, $distractors] = self::parts(self::optionArrays($rows));
        $left = [];
        $right = [];
        $n = 0;
        foreach ($pairs as $pair) {
            $n++;
            $left[] = ['key' => $n, 'text' => (string) ($pair['left'] ?? '')];
            $right[] = ['pair' => $n, 'text' => (string) ($pair['right'] ?? '')];
        }
        foreach ($distractors as $text) {
            $right[] = ['pair' => null, 'text' => $text];
        }
        shuffle($right);
        $correct = [];
        foreach ($right as $i => $item) {
            if ($item['pair'] !== null) {
                $correct[(string) $item['pair']] = $i + 1;
            }
            $right[$i] = ['key' => $i + 1, 'label' => chr(65 + $i), 'text' => $item['text']];
        }
        ksort($correct, SORT_NUMERIC);

        return ['options' => ['left' => $left, 'right' => $right], 'correct' => ['pairs' => (object) $correct]];
    }

    /**
     * Each left-hand item to one right-hand item. A right-hand item matched twice takes a free item with the same text
     * when there is one ("động vật" twice on the right is one item to the learner); otherwise the later match wins.
     */
    public function answerValues(object $versionQuestion, array $answer): array
    {
        $options = self::decode($versionQuestion->options_snapshot);
        $leftKeys = collect($options['left'] ?? [])->pluck('key')->map(fn ($k) => (string) $k);
        $texts = collect($options['right'] ?? [])->mapWithKeys(fn (array $item) => [(int) $item['key'] => (string) $item['text']]);
        $response = [];
        foreach ((array) ($answer['response'] ?? []) as $left => $right) {
            $right = filter_var($right, FILTER_VALIDATE_INT);
            if ($right === false || ! $leftKeys->contains((string) $left) || ! $texts->has($right)) {
                continue;
            }
            unset($response[(string) $left]);
            if (in_array($right, $response, true)) {
                $twin = $texts->keys()->first(fn (int $key) => $key !== $right && $texts[$key] === $texts[$right] && ! in_array($key, $response, true));
                if ($twin !== null) {
                    $right = $twin;
                } else {
                    $response = array_filter($response, fn (int $used) => $used !== $right);
                }
            }
            $response[(string) $left] = $right;
        }
        ksort($response, SORT_NUMERIC);

        return self::response($response === [] ? null : (object) $response);
    }

    public function ratio(object $versionQuestion, ?object $answer): float
    {
        $correct = (array) (self::decode($versionQuestion->correct_answer_snapshot)['pairs'] ?? []);
        $given = self::given($answer);
        $same = self::sameItem($versionQuestion);
        $right = count(array_filter($correct, fn ($key, $left) => isset($given[(string) $left]) && $same((int) $given[(string) $left], (int) $key), ARRAY_FILTER_USE_BOTH));

        return Scoring::ratio($versionQuestion->scoring_method ?? null, $right, count($correct));
    }

    /**
     * Whether the right-hand item the learner matched is the one that belongs to the left-hand item. Right-hand items
     * with the same text are one item to the learner ("chó → động vật", "mèo → động vật"), so either of them is right.
     *
     * @return Closure(int, int): bool
     */
    private static function sameItem(object $versionQuestion): Closure
    {
        $texts = collect(self::decode($versionQuestion->options_snapshot)['right'] ?? [])->mapWithKeys(fn (array $item) => [(int) $item['key'] => (string) $item['text']]);

        return fn (int $given, int $key): bool => $given === $key
            || ($texts->has($given) && $texts->has($key) && $texts[$given] === $texts[$key]);
    }

    public function review(object $versionQuestion, ?object $answer, bool $reveal): ?array
    {
        $options = self::decode($versionQuestion->options_snapshot);
        $correct = (array) (self::decode($versionQuestion->correct_answer_snapshot)['pairs'] ?? []);
        $given = self::given($answer);
        $item = function ($key) use ($options, $versionQuestion): ?string {
            $right = collect($options['right'] ?? [])->firstWhere('key', (int) $key);

            return $right === null ? null : $right['label'].'. '.self::plainText($versionQuestion, (string) $right['text']);
        };

        $same = self::sameItem($versionQuestion);

        return collect($options['left'] ?? [])->map(function (array $left) use ($correct, $given, $reveal, $item, $same) {
            $key = (string) $left['key'];
            $value = $given[$key] ?? null;

            return [
                'label' => $key,
                'text' => (string) $left['text'],
                'given' => $value === null ? null : $item($value),
                'expected' => $reveal ? $item($correct[$key] ?? null) : null,
                'right' => $value !== null && isset($correct[$key]) && $same((int) $value, (int) $correct[$key]),
            ];
        })->values()->all();
    }

    /** A pair whose left-hand item holds `=` would not read back from a cell: that question stays in the form. */
    public function exportCells(Collection $options, object $question): ?array
    {
        [$pairs, $distractors] = self::parts(self::optionArrays($options));
        $lines = [];
        foreach ($pairs as $pair) {
            if (str_contains((string) ($pair['left'] ?? ''), '=')) {
                return null;
            }
            $lines[] = trim(($pair['left'] ?? '').' = '.($pair['right'] ?? ''));
        }
        foreach ($distractors as $text) {
            $lines[] = '= '.$text;
        }

        return ['choices' => [], 'answer' => implode("\n", $lines)];
    }

    public function importFields(array $item, Closure $fail): array
    {
        $pairs = [];
        $distractors = [];
        foreach (preg_split('/\R/u', $item['answer']) ?: [] as $line) {
            if (($line = trim($line)) === '') {
                continue;
            }
            if (! str_contains($line, '=')) {
                $fail('answer_matching', ['value' => $line]);
            }
            [$left, $right] = array_map('trim', explode('=', $line, 2));
            if (mb_strlen($left) > 2000 || mb_strlen($right) > 2000) {
                $fail('too_long');
            }
            if ($left === '') {
                $distractors[] = $right;
            } else {
                $pairs[] = ['left' => $left, 'right' => $right];
            }
        }

        return ['pairs' => $pairs, 'distractors' => $distractors];
    }

    public function takeView(?object $versionQuestion = null): string
    {
        return 'tenant.assessments.answers.matching';
    }
}
