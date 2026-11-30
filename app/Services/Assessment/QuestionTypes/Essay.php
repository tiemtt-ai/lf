<?php

namespace App\Services\Assessment\QuestionTypes;

use Closure;

/** Tự luận: graded by a teacher; may allow files (ADR-0027 D5), and is then answered by text, files or both. */
final class Essay extends QuestionType
{
    public function key(): string
    {
        return 'essay';
    }

    public function answerType(?object $versionQuestion = null): string
    {
        return 'text';
    }

    public function gradedByHand(): bool
    {
        return true;
    }

    public function allowsFileAnswer(): bool
    {
        return true;
    }

    public function answered(?object $answer, Closure $hasFile): bool
    {
        return $answer !== null && (filled($answer->answer_text) || $hasFile());
    }

    public function takeView(?object $versionQuestion = null): string
    {
        return 'tenant.assessments.answers.essay';
    }
}
