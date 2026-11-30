<?php

namespace App\Services\Assessment\QuestionTypes;

use Closure;

/** Nói: answered by a recording, graded by a teacher. */
final class Speaking extends QuestionType
{
    public function key(): string
    {
        return 'speaking';
    }

    public function answerType(?object $versionQuestion = null): string
    {
        return 'audio';
    }

    public function gradedByHand(): bool
    {
        return true;
    }

    public function answered(?object $answer, Closure $hasFile): bool
    {
        return $answer !== null && $hasFile();
    }

    public function takeView(?object $versionQuestion = null): string
    {
        return 'tenant.assessments.answers.speaking';
    }
}
