<?php

namespace App\Services\Assessment;

use Illuminate\Support\Collection;

/**
 * Trộn thứ tự (ADR-0036 Amendment 1.2, D10.6): the order one attempt shows its version's questions and choices in,
 * drawn once when the attempt is made and kept in `core_assessment_attempts.paper_order`. Questions move only within
 * their section; a passage's questions move together and keep their order. Single and multiple choice questions
 * not set to "Không đảo thứ tự" have their choices shuffled, the labels following the positions; so do the lists of
 * Điền chỗ trống (each picked blank on its own, rà UI 2026-12-03). Answers keep option keys, so grading never reads
 * this order.
 */
final class AssessmentPaperOrder
{
    public const SHUFFLED_TYPES = ['single_choice', 'multiple_choice', 'fill_blank'];

    /**
     * A new attempt's order, or null when the version shuffles nothing (the version order is then the order). `$always`
     * (a drawn set, ADR-0039 D4) gives the order of the questions passed even when nothing is shuffled.
     *
     * @param  Collection<int, object>  $questions  the version questions, in version order (or the attempt's drawn set)
     */
    public static function draw(object $version, Collection $questions, bool $always = false): ?string
    {
        $shuffleQuestions = (bool) ($version->shuffle_questions ?? false);
        $shuffleOptions = (bool) ($version->shuffle_options ?? false);
        if (! $shuffleQuestions && ! $shuffleOptions && ! $always) {
            return null;
        }

        $order = $questions->pluck('id')->map(fn ($id) => (int) $id)->all();
        if ($shuffleQuestions) {
            $order = $questions->groupBy(fn (object $question) => (int) $question->section_key)
                ->flatMap(function (Collection $section): array {
                    // A unit is a lone question or all the questions of one passage, in their order.
                    $units = $section->groupBy(fn (object $question) => $question->passage_id === null ? 'q'.$question->id : 'p'.$question->passage_id)
                        ->map(fn (Collection $unit) => $unit->pluck('id')->map(fn ($id) => (int) $id)->all())
                        ->values()->all();
                    shuffle($units);

                    return array_merge(...$units);
                })->values()->all();
        }

        $options = [];
        if ($shuffleOptions) {
            foreach ($questions as $question) {
                if (! self::shufflesOptions($question)) {
                    continue;
                }
                $frozen = json_decode((string) $question->options_snapshot, true) ?: [];
                if ($question->question_type === 'fill_blank') {
                    // Blank number => its choice keys, for each picked blank with something to shuffle.
                    $blanks = [];
                    foreach ($frozen['blanks'] ?? [] as $blank) {
                        $keys = collect($blank['choices'] ?? [])->pluck('key')->map(fn ($key) => (int) $key)->all();
                        if (($blank['kind'] ?? null) === 'select' && count($keys) > 1) {
                            shuffle($keys);
                            $blanks[(string) $blank['no']] = $keys;
                        }
                    }
                    if ($blanks !== []) {
                        $options[(string) $question->id] = (object) $blanks;
                    }

                    continue;
                }
                $keys = collect($frozen)->pluck('key')->map(fn ($key) => (int) $key)->all();
                if (count($keys) > 1) {
                    shuffle($keys);
                    $options[(string) $question->id] = $keys;
                }
            }
        }

        return json_encode(['questions' => $order, 'options' => (object) $options]);
    }

    /**
     * The version questions as this attempt shows them: reordered, choices reordered and relabelled, `sort_order` the
     * position on the paper. Without an order, the version order. A question missing from the order comes last in its
     * section; an unknown key is left out. A version that draws (its pool questions carry `draw_line`, ADR-0039 D7.4)
     * shows only the questions in the order: the attempt's set.
     *
     * @param  Collection<int, object>  $questions  the version questions, in version order
     * @return Collection<int, object>
     */
    public static function apply(Collection $questions, ?string $paperOrder): Collection
    {
        $paper = $paperOrder === null ? null : json_decode($paperOrder, true);
        if (! is_array($paper)) {
            return $questions->values();
        }

        $position = array_flip(array_map('intval', $paper['questions'] ?? []));
        if ($questions->contains(fn (object $question) => ($question->draw_line ?? null) !== null)) {
            $questions = $questions->filter(fn (object $question) => isset($position[(int) $question->id]))->values();
        }
        $sections = $questions->pluck('section_key')->map(fn ($key) => (int) $key)->unique()->values()->flip();
        $missing = count($position);
        $ordered = $questions->sortBy(fn (object $question, int $i) => [
            $sections[(int) $question->section_key],
            $position[(int) $question->id] ?? $missing + $i,
        ])->values();

        $options = $paper['options'] ?? [];

        return $ordered->map(function (object $question, int $i) use ($options): object {
            $copy = clone $question;
            $copy->sort_order = $i + 1;
            $keys = $options[(string) $question->id] ?? null;
            if (is_array($keys) && self::shufflesOptions($question)) {
                $copy->options_snapshot = $question->question_type === 'fill_blank'
                    ? self::reorderBlankChoices((string) $question->options_snapshot, $keys)
                    : self::reorderOptions((string) $question->options_snapshot, array_map('intval', $keys));
            }

            return $copy;
        });
    }

    public static function shufflesOptions(object $versionQuestion): bool
    {
        if (! in_array($versionQuestion->question_type, self::SHUFFLED_TYPES, true)) {
            return false;
        }
        $snapshot = json_decode((string) $versionQuestion->question_snapshot, true) ?: [];

        return ! ($snapshot['keep_option_order'] ?? false);
    }

    /** Điền chỗ trống: each picked blank's choices in its key order; a choice the order does not name stays, last. */
    private static function reorderBlankChoices(string $snapshot, array $orders): string
    {
        $frozen = json_decode($snapshot, true);
        if (! is_array($frozen) || ! is_array($frozen['blanks'] ?? null)) {
            return $snapshot;
        }
        foreach ($frozen['blanks'] as $i => $blank) {
            $keys = $orders[(string) ($blank['no'] ?? '')] ?? null;
            if (! is_array($keys) || ! is_array($blank['choices'] ?? null)) {
                continue;
            }
            $byKey = collect($blank['choices'])->keyBy(fn (array $choice) => (int) $choice['key']);
            $named = collect(array_map('intval', $keys))->filter(fn (int $key) => $byKey->has($key))->unique()->values();
            $frozen['blanks'][$i]['choices'] = $named->merge($byKey->keys()->diff($named))->values()->map(fn (int $key) => $byKey[$key])->all();
        }

        return json_encode($frozen, JSON_UNESCAPED_UNICODE);
    }

    /** The frozen choices in the given key order, each taking the label of the position it now holds. */
    private static function reorderOptions(string $snapshot, array $keys): string
    {
        $frozen = json_decode($snapshot, true);
        if (! is_array($frozen) || ! array_is_list($frozen)) {
            return $snapshot;
        }
        $labels = array_column($frozen, 'label');
        $byKey = collect($frozen)->keyBy(fn (array $option) => (int) $option['key']);
        $named = collect($keys)->filter(fn (int $key) => $byKey->has($key))->unique()->values();
        // A choice the order does not name stays, after the others.
        $shown = $named->merge($byKey->keys()->diff($named))->values()
            ->map(fn (int $key, int $i) => ['label' => $labels[$i] ?? $byKey[$key]['label'] ?? null] + $byKey[$key])->all();

        return json_encode($shown, JSON_UNESCAPED_UNICODE);
    }
}
