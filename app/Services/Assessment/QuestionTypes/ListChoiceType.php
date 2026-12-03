<?php

namespace App\Services\Assessment\QuestionTypes;

use Closure;
use Illuminate\Support\Collection;

/** Choices the author writes (2–20 in the editor, A–F in Excel), some marked correct. */
abstract class ListChoiceType extends ChoiceType
{
    /** Đánh số of the choices (rà UI 2026-12-03): A, B, C (the default, kept as no label) or 1, 2, 3. */
    public const NUMBERINGS = ['letter', 'number'];

    /** The label choice $index gets under a numbering: null for letters, which ChoiceType::snapshot() derives. */
    public static function label(string $numbering, int $index): ?string
    {
        return $numbering === 'number' ? (string) ($index + 1) : null;
    }

    /** The numbering a question's saved labels show. */
    public static function numberingOf(Collection $options): string
    {
        return (string) ($options->first()?->option_label ?? '') === '1' ? 'number' : 'letter';
    }

    public function optionsFrom(array $data): array
    {
        $numbering = in_array($data['option_numbering'] ?? null, self::NUMBERINGS, true) ? $data['option_numbering'] : 'letter';

        return array_map(fn (array $option, int $i) => $option + ['role' => 'choice', 'label' => self::label($numbering, $i)],
            array_values($data['options'] ?? []), array_keys(array_values($data['options'] ?? [])));
    }

    public function editorState(Collection $options, ?object $question = null): array
    {
        // A form always starts with two empty choices to type into. A choice may show an image (ADR-0036 D7).
        return ['choiceOptions' => $options->map(fn ($option) => [
            'text' => $option->option_text,
            'correct' => (bool) $option->is_correct,
            'media_id' => isset($option->media_file_id) ? (int) $option->media_file_id : null,
        ])->values()->pad(2, ['text' => '', 'correct' => false, 'media_id' => null]), 'choiceNumbering' => self::numberingOf($options)];
    }

    public function exportCells(Collection $options, object $question): ?array
    {
        $own = $options->values()->take(count(self::OPTION_LETTERS));

        return [
            'choices' => $own->map(fn (object $option) => (string) $option->option_text)->all(),
            'answer' => $own->filter(fn ($option) => (bool) $option->is_correct)->keys()->map(fn ($i) => self::OPTION_LETTERS[$i])->implode(','),
        ];
    }

    public function importFields(array $item, Closure $fail): array
    {
        $choices = [];
        foreach (self::OPTION_LETTERS as $letter) {
            $text = $item['option_'.strtolower($letter)];
            if ($text !== '') {
                if (mb_strlen($text) > 2000) {
                    $fail('too_long');
                }
                $choices[$letter] = $text;
            }
        }
        $letters = array_values(array_filter(array_map(fn ($part) => strtoupper(trim($part)), preg_split('/[,;\s]+/', $item['answer']) ?: [])));
        foreach ($letters as $letter) {
            if (! isset($choices[$letter])) {
                $fail('answer_letter', ['value' => $letter]);
            }
        }
        if (! $this->multipleAnswers() && count(array_unique($letters)) > 1) {
            $fail('answer_single');
        }

        $options = [];
        foreach ($choices as $letter => $text) {
            $options[] = ['text' => $text, 'correct' => in_array($letter, $letters, true)];
        }

        return ['options' => $options];
    }
}
