<?php

namespace App\Services\Assessment\QuestionTypes;

use Closure;
use Illuminate\Support\Collection;

/**
 * Sắp xếp (ADR-0036 D8.4): 2–10 `order_item` rows whose `sort_order` is the right order. The version shuffles them
 * once (until the shown order differs from the right one) and keys them by the shown order. A part is a position.
 * In Excel the answer cell holds the items one per line, in the right order (Amendment 1.23, D7.12).
 */
final class Ordering extends StructuredType
{
    public const MAX_ITEMS = 10;

    public function key(): string
    {
        return 'ordering';
    }

    public function scoringMethods(): array
    {
        return [Scoring::PER_PART, Scoring::ALL_OR_NOTHING];
    }

    /** Editor data: `order_items` [text] in the right order; empty items are left out. */
    public function optionsFrom(array $data): array
    {
        return array_values(array_map(fn (string $text) => ['text' => $text, 'correct' => false, 'role' => 'order_item'],
            array_filter(array_map(fn ($text) => trim((string) $text), $data['order_items'] ?? []), fn (string $text) => $text !== '')));
    }

    public function draftProblem(array $options, array $question = []): ?string
    {
        return count($options) > self::MAX_ITEMS ? 'ordering' : null;
    }

    public function answerProblem(array $options, array $question = []): ?string
    {
        return count($options) < 2 ? 'ordering' : $this->draftProblem($options, $question);
    }

    public function editorState(Collection $options, ?object $question = null): array
    {
        return ['orderItems' => $options->pluck('option_text')->map(fn ($text) => (string) $text)->values()->pad(2, '')];
    }

    public function snapshot(Collection $rows, object $question): array
    {
        $items = $rows->values()->map(fn (object $row, int $n) => ['right' => $n, 'text' => (string) $row->option_text])->all();
        $shown = $items;
        if (count($items) > 1 && count(array_unique(array_column($items, 'text'))) > 1) {
            do {
                shuffle($shown);
            } while (array_column($shown, 'text') === array_column($items, 'text'));
        }
        $order = [];
        $options = [];
        foreach ($shown as $i => $item) {
            $order[$item['right']] = $i + 1;
            $options[] = ['key' => $i + 1, 'text' => $item['text']];
        }
        ksort($order);

        return ['options' => $options, 'correct' => ['order' => array_values($order)]];
    }

    /** The keys in the learner's order; only a complete order is kept (nothing moved means not answered). */
    public function answerValues(object $versionQuestion, array $answer): array
    {
        $keys = collect(self::decode($versionQuestion->options_snapshot))->pluck('key')->map(fn ($k) => (int) $k)->sort()->values()->all();
        $given = array_map(fn ($k) => filter_var($k, FILTER_VALIDATE_INT), array_values((array) ($answer['response'] ?? [])));
        $sorted = $given;
        sort($sorted);

        return self::response($given !== [] && $sorted === $keys ? $given : null);
    }

    public function ratio(object $versionQuestion, ?object $answer): float
    {
        $order = array_map('intval', self::decode($versionQuestion->correct_answer_snapshot)['order'] ?? []);
        $given = array_map('intval', self::given($answer));
        $same = self::sameItem($versionQuestion);
        $right = count(array_filter($order, fn (int $key, int $i) => $same($given[$i] ?? null, $key), ARRAY_FILTER_USE_BOTH));

        return Scoring::ratio($versionQuestion->scoring_method ?? null, $right, count($order));
    }

    /**
     * Whether the item the learner put at a position is the one that belongs there. Items with the same text are one
     * item to the learner ("the / cat / saw / the / dog"), so either of them is right at the other's position.
     *
     * @return Closure(?int, int): bool
     */
    private static function sameItem(object $versionQuestion): Closure
    {
        $texts = collect(self::decode($versionQuestion->options_snapshot))->mapWithKeys(fn (array $item) => [(int) $item['key'] => (string) $item['text']]);

        return fn (?int $given, int $key): bool => $given !== null
            && ($given === $key || ($texts->has($given) && $texts->has($key) && $texts[$given] === $texts[$key]));
    }

    public function review(object $versionQuestion, ?object $answer, bool $reveal): ?array
    {
        $items = collect(self::decode($versionQuestion->options_snapshot))->keyBy('key');
        $order = array_map('intval', self::decode($versionQuestion->correct_answer_snapshot)['order'] ?? []);
        $given = array_map('intval', self::given($answer));
        $text = fn (?int $key) => $key === null || ! $items->has($key) ? null : self::plainText($versionQuestion, (string) $items[$key]['text']);
        $same = self::sameItem($versionQuestion);

        return array_map(fn (int $key, int $i) => [
            'label' => (string) ($i + 1),
            'text' => null,
            'given' => $text($given[$i] ?? null),
            'expected' => $reveal ? $text($key) : null,
            'right' => $same($given[$i] ?? null, $key),
        ], $order, array_keys($order));
    }

    public function exportCells(Collection $options, object $question): ?array
    {
        return ['choices' => [], 'answer' => $options->pluck('option_text')->map(fn ($text) => (string) $text)->implode("\n")];
    }

    public function importFields(array $item, Closure $fail): array
    {
        $items = array_values(array_filter(array_map('trim', preg_split('/\R/u', $item['answer']) ?: []), fn (string $text) => $text !== ''));
        if (collect($items)->contains(fn (string $text) => mb_strlen($text) > 2000)) {
            $fail('too_long');
        }

        return ['order_items' => $items];
    }

    public function takeView(?object $versionQuestion = null): string
    {
        return 'tenant.assessments.answers.ordering';
    }
}
