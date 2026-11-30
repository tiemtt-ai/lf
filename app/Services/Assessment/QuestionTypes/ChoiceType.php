<?php

namespace App\Services\Assessment\QuestionTypes;

use Closure;
use Illuminate\Support\Collection;

/**
 * Types answered by picking options. The version freezes the options (key = stored sort_order, label A, B, …) and the
 * correct keys; with all or nothing an answer is right when the chosen keys equal the correct keys.
 */
abstract class ChoiceType extends QuestionType
{
    public function answerType(?object $versionQuestion = null): string
    {
        return 'option';
    }

    /** More than one option may be chosen. */
    public function multipleAnswers(): bool
    {
        return false;
    }

    protected function optionsSnapshot(Collection $rows): ?array
    {
        // A choice image (ADR-0036 D7) is frozen with its choice; a choice without one has no `media` key.
        return $rows->values()->map(fn (object $option, int $n) => [
            'key' => (int) $option->sort_order,
            'label' => $option->option_label ?: chr(65 + $n),
            'text' => $option->option_text,
        ] + (isset($option->media_file_id) ? ['media' => ['media_file_id' => (int) $option->media_file_id, 'media_role' => 'option_image']] : []))->all();
    }

    protected function correctAnswerSnapshot(Collection $rows): ?array
    {
        return ['option_keys' => $rows->where('is_correct', true)->pluck('sort_order')->map(fn ($k) => (int) $k)->values()->all()];
    }

    /** Option keys that are not in the snapshot are dropped; a single-answer type keeps one. */
    public function answerValues(object $versionQuestion, array $answer): array
    {
        $valid = collect(self::decode($versionQuestion->options_snapshot))->pluck('key')->map(fn ($k) => (int) $k);
        $keys = collect($answer['option_keys'] ?? [])->map(fn ($k) => (int) $k)->filter(fn (int $k) => $valid->contains($k))->unique()->sort()->values();

        return ['selected_option_keys' => json_encode(($this->multipleAnswers() ? $keys : $keys->take(1))->all())];
    }

    public function answerContent(?object $answer, object $versionQuestion): string
    {
        return 'o:'.json_encode(self::chosen($answer)->all());
    }

    public function answered(?object $answer, Closure $hasFile): bool
    {
        return $answer !== null && self::chosen($answer)->isNotEmpty();
    }

    public function keyCorrectionView(object $versionQuestion): ?string
    {
        return 'assessments.results.corrections.choice';
    }

    /** `option_keys`: the choices that are right, among the frozen ones; exactly one for a single-answer type. */
    public function correctedKey(object $versionQuestion, array $input): ?array
    {
        $valid = collect(self::decode($versionQuestion->options_snapshot))->pluck('key')->map(fn ($k) => (int) $k);
        $asked = collect((array) ($input['option_keys'] ?? []))->map(fn ($k) => filter_var($k, FILTER_VALIDATE_INT));
        $keys = $asked->filter(fn ($k) => $k !== false && $valid->contains($k))->unique()->sort()->values();
        if ($keys->isEmpty() || $keys->count() !== $asked->count() || (! $this->multipleAnswers() && $keys->count() !== 1)) {
            return null;
        }

        return ['option_keys' => $keys->all()];
    }

    public function ratio(object $versionQuestion, ?object $answer): float
    {
        $chosen = self::chosen($answer)->all();
        $expected = collect(self::decode($versionQuestion->correct_answer_snapshot)['option_keys'] ?? [])
            ->map(fn ($k) => (int) $k)->unique()->sort()->values()->all();

        return (float) ($chosen !== [] && $chosen === $expected);
    }

    public function takeView(?object $versionQuestion = null): string
    {
        return 'tenant.assessments.answers.choice';
    }

    /** @return Collection<int, int> the chosen keys, sorted */
    protected static function chosen(?object $answer): Collection
    {
        return collect(self::decode($answer?->selected_option_keys ?? '[]'))->map(fn ($k) => (int) $k)->unique()->sort()->values();
    }

    /** @param  list<array<string, mixed>>  $options */
    protected function correctCount(array $options): int
    {
        return count(array_filter($options, fn (array $option) => $option['correct']));
    }
}
