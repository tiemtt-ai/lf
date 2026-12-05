<?php

namespace App\Services\Assessment\QuestionTypes;

/** Trắc nghiệm một đáp án: at least two choices, exactly one correct. */
final class SingleChoice extends ListChoiceType
{
    public function key(): string
    {
        return 'single_choice';
    }

    public function draftProblem(array $options, array $question = []): ?string
    {
        return $this->correctCount($options) > 1 ? 'single' : null;
    }

    public function answerProblem(array $options, array $question = []): ?string
    {
        if (count($options) < 2 || $this->correctCount($options) !== 1) {
            return 'single';
        }

        return $this->repeatsChoice($options) ? 'choice_repeat' : null;
    }
}
