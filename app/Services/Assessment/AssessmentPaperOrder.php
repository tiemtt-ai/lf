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
            // Without an order a version with câu tương đương shows its originals (ADR-0042 D6.4).
            return self::roots($questions)->values();
        }

        $position = array_flip(array_map('intval', $paper['questions'] ?? []));
        // The version's own order of sections, read before the paper's rows are picked: câu tương đương come after every
        // position (ADR-0042 D5.3), so a section met only through them would fall behind the others.
        $sections = $questions->pluck('section_key')->map(fn ($key) => (int) $key)->unique()->values()->flip();
        if ($questions->contains(fn (object $question) => ($question->draw_line ?? null) !== null || self::isVariant($question))) {
            $questions = $questions->filter(fn (object $question) => isset($position[(int) $question->id]))->values();
        }
        $missing = count($position);
        $ordered = $questions->sortBy(fn (object $question, int $i) => [
            $sections[(int) $question->section_key],
            $position[(int) $question->id] ?? $missing + $i,
        ])->values();

        $options = $paper['options'] ?? [];

        return $ordered->map(function (object $question, int $i) use ($options): object {
            $copy = clone $question;
            // Câu tương đương của vị trí N (ADR-0042 D7.3), told before the number becomes the one on the paper.
            $copy->variant_of_position = self::isVariant($question) ? (int) $question->variant_slot : null;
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

    /**
     * Câu tương đương (ADR-0042 D6): the version rows one attempt meets, one per position. A position with equivalents
     * takes one the learner has not met, at random, or else the one met longest ago; the questions of a passage go
     * together, one passage for all its positions. `$lastSeen` gives, for each bank question, when the learner last met it.
     *
     * @param  Collection<int, object>  $questions  the version questions, in version order
     * @param  array<int, string|true>  $lastSeen  bank question id => the start of the last attempt that met it
     * @return Collection<int, object> the chosen rows, in the positions' order
     */
    public static function pickVariants(Collection $questions, array $lastSeen = []): Collection
    {
        $roots = self::roots($questions)->values();
        $bySortOrder = $roots->keyBy(fn (object $question) => (int) $question->sort_order);
        // A unit is one position of a lone question or every position of one passage; a candidate is the original or an
        // equivalent (question, or passage with its children).
        $unitOf = fn (object $root) => $root->passage_id === null ? 'q'.$root->sort_order : 'p'.$root->passage_id;
        $candidates = [];
        foreach ($questions as $question) {
            $root = self::isVariant($question) ? $bySortOrder->get((int) $question->variant_slot) : $question;
            if ($root === null || ($question->variant_slot ?? null) === null) {
                continue;
            }
            $key = $question->passage_id === null ? 'q'.$question->id : 'p'.$question->passage_id;
            $candidates[$unitOf($root)][$key][(int) $root->sort_order] = $question;
        }

        $chosen = [];
        foreach ($candidates as $unit => $options) {
            $when = collect($options)->map(fn (array $rows) => collect($rows)->map(fn (object $row) => $lastSeen[(int) $row->question_id] ?? null)
                ->filter()->map(fn ($at) => $at === true ? '' : (string) $at)->max());
            $fresh = $when->filter(fn ($at) => $at === null)->keys();
            $pick = $fresh->isNotEmpty() ? $fresh->random() : $when->sort()->keys()->first();
            foreach ($options[$pick] as $sortOrder => $row) {
                $chosen[$sortOrder] = $row;
            }
        }

        return $roots->map(fn (object $root) => $chosen[(int) $root->sort_order] ?? $root)->values();
    }

    /** The originals of a version: every row but the câu tương đương frozen after the positions (ADR-0042 D5.3). */
    public static function roots(Collection $questions): Collection
    {
        return $questions->reject(fn (object $question) => self::isVariant($question));
    }

    /** Whether the version has câu tương đương for some position (ADR-0042 D5). */
    public static function hasVariants(Collection $questions): bool
    {
        return $questions->contains(fn (object $question) => self::isVariant($question));
    }

    public static function isVariant(object $versionQuestion): bool
    {
        return ($versionQuestion->variant_slot ?? null) !== null && (int) $versionQuestion->variant_slot !== (int) $versionQuestion->sort_order;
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
