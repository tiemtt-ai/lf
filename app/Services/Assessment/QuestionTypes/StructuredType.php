<?php

namespace App\Services\Assessment\QuestionTypes;

use Closure;

/**
 * Types answered part by part (ADR-0036 D8): the answer is `response_data` with `answer_type = structured`
 * (core_assessment_answers Amendment D8–D9). Parts left unanswered are not in the response.
 */
abstract class StructuredType extends QuestionType
{
    public function answerType(?object $versionQuestion = null): string
    {
        return 'structured';
    }

    /** @param  array<mixed>|object|null  $response */
    protected static function response(array|object|null $response): array
    {
        return ['response_data' => $response === null ? null : json_encode($response, JSON_UNESCAPED_UNICODE)];
    }

    /** The stored response, keys as strings for maps. */
    protected static function given(?object $answer): array
    {
        return self::decode($answer?->response_data ?? null);
    }

    public function answerContent(?object $answer, object $versionQuestion): string
    {
        return 's:'.json_encode(self::given($answer), JSON_UNESCAPED_UNICODE);
    }

    public function answered(?object $answer, Closure $hasFile): bool
    {
        return $answer !== null && self::given($answer) !== [];
    }
}
