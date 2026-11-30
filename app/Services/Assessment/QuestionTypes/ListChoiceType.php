<?php

namespace App\Services\Assessment\QuestionTypes;

use Closure;
use Illuminate\Support\Collection;

/** Choices the author writes (2–20 in the editor, A–F in Excel), some marked correct. */
abstract class ListChoiceType extends ChoiceType
{
    public function optionsFrom(array $data): array
    {
        return array_map(fn (array $option) => $option + ['role' => 'choice'], array_values($data['options'] ?? []));
    }

    public function editorState(Collection $options, ?object $question = null): array
    {
        // A form always starts with two empty choices to type into. A choice may show an image (ADR-0036 D7).
        return ['choiceOptions' => $options->map(fn ($option) => [
            'text' => $option->option_text,
            'correct' => (bool) $option->is_correct,
            'media_id' => isset($option->media_file_id) ? (int) $option->media_file_id : null,
        ])->values()->pad(2, ['text' => '', 'correct' => false, 'media_id' => null])];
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
