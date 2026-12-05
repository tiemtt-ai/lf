<?php

namespace App\Services\Assessment\QuestionTypes;

/**
 * Trắc nghiệm nhiều đáp án: at least two choices, at least one correct. All or nothing: right only when exactly the
 * correct ones are chosen. Chia đều (D9): r = max(0, đ/C − s/W), so choosing every option earns nothing.
 */
final class MultipleChoice extends ListChoiceType
{
    public function key(): string
    {
        return 'multiple_choice';
    }

    public function multipleAnswers(): bool
    {
        return true;
    }

    public function scoringMethods(): array
    {
        return [Scoring::PER_PART, Scoring::ALL_OR_NOTHING];
    }

    public function answerProblem(array $options, array $question = []): ?string
    {
        if (count($options) < 2 || $this->correctCount($options) < 1) {
            return 'multiple';
        }

        return $this->repeatsChoice($options) ? 'choice_repeat' : null;
    }

    public function ratio(object $versionQuestion, ?object $answer): float
    {
        if (($versionQuestion->scoring_method ?? Scoring::ALL_OR_NOTHING) !== Scoring::PER_PART) {
            return parent::ratio($versionQuestion, $answer);
        }
        $all = collect(self::decode($versionQuestion->options_snapshot))->pluck('key')->map(fn ($k) => (int) $k);
        $correct = collect(self::decode($versionQuestion->correct_answer_snapshot)['option_keys'] ?? [])->map(fn ($k) => (int) $k)->unique();
        $chosen = self::chosen($answer);
        $wrongOptions = $all->diff($correct)->count();
        if ($correct->isEmpty()) {
            return 0.0;
        }
        $right = $chosen->intersect($correct)->count() / $correct->count();
        $wrong = $wrongOptions > 0 ? $chosen->diff($correct)->count() / $wrongOptions : 0.0;

        return max(0.0, $right - $wrong);
    }
}
