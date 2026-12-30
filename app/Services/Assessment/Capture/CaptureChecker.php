<?php

namespace App\Services\Assessment\Capture;

use App\Services\Assessment\QuestionTypes\Numbers;
use App\Services\Assessment\QuestionTypes\ShortAnswer;
use App\Support\Ai\QuestionCaptureContract;

/**
 * The second pass (ADR-0046, step 4): what it is asked, without any answer, and how its answers are compared with the
 * first pass. A difference only flags the question; the author decides.
 */
final class CaptureChecker
{
    /**
     * @param  list<object{id: int, content: array<string, mixed>, figures: list<array<string, mixed>>, flags: list<array{code: string, note: string}>, passage: string|null}>  $items
     * @return list<array<string, mixed>>
     */
    public static function questions(array $items): array
    {
        return array_values(array_map(fn (object $item) => array_filter([
            'id' => $item->id,
            'type' => $item->content['question_type'],
            'passage' => $item->passage,
            'prompt' => $item->content['prompt'],
            'options' => array_map(fn (array $option, int $i) => chr(65 + $i).'. '.$option['text'], $item->content['options'], array_keys($item->content['options'])),
            'statements' => array_column($item->content['statements'], 'text'),
            'blanks' => array_map(fn (array $blank) => ['no' => $blank['no'], 'choices' => array_column($blank['choices'], 'text')], $item->content['blanks']),
            'figure_pages' => array_values(array_unique(array_column($item->figures, 'page'))),
        ], fn ($value) => $value !== null && $value !== []), array_filter($items, self::checkable(...))));
    }

    /** A question with an answer the second pass can compare. */
    public static function checkable(object $item): bool
    {
        return in_array($item->content['question_type'], QuestionCaptureContract::CHECKED_TYPES, true)
            && array_intersect(array_column($item->flags, 'code'), ['no_answer', 'incomplete', 'missing_audio']) === [];
    }

    /**
     * The flag the answers of the second pass put on a question, or null when they agree.
     *
     * @param  array{answers?: mixed, other_correct?: mixed}|null  $result
     * @return array{code: string, note: string}|null
     */
    public static function flag(array $content, string $answerSource, ?array $result): ?array
    {
        $answers = array_values(array_filter(array_map(fn ($answer) => is_scalar($answer) ? trim((string) $answer) : '',
            is_array($result['answers'] ?? null) ? $result['answers'] : []), fn (string $answer) => $answer !== ''));
        $other = is_string($result['other_correct'] ?? null) ? mb_substr(trim($result['other_correct']), 0, 500) : '';
        if ($answers === []) {
            // An answer printed in the document needs no second opinion.
            return $other !== '' ? ['code' => 'check_answer', 'note' => $other]
                : ($answerSource === 'ai' ? ['code' => 'unverified', 'note' => ''] : null);
        }
        if (! self::agrees($content, $answers)) {
            return ['code' => 'check_answer', 'note' => trim(__('lf.LF_assessment_capture_flag_second_answer', ['answer' => mb_substr(implode('; ', $answers), 0, 300)]).' '.$other)];
        }

        return $other !== '' ? ['code' => 'check_answer', 'note' => $other] : null;
    }

    /** @param  list<string>  $answers */
    private static function agrees(array $content, array $answers): bool
    {
        $same = fn (string $given, array $accepted): bool => collect($accepted)->contains(fn (string $text) => ShortAnswer::comparableText(self::bare($text)) === ShortAnswer::comparableText(self::bare($given))
            || (Numbers::normalize($text) !== null && Numbers::normalize($text) === Numbers::normalize(self::bare($given))));

        switch ($content['question_type']) {
            case 'single_choice':
            case 'multiple_choice':
                $right = array_keys(array_filter(array_column($content['options'], 'correct')));
                $given = array_unique(array_map(fn (string $answer) => ord(strtoupper(substr(ltrim($answer, '( '), 0, 1))) - 65, $answers));
                sort($given);

                return $right === array_values($given);
            case 'true_false':
                return array_column($content['statements'], 'answer') === array_map('strtolower', $answers);
            case 'short_answer':
                return $same($answers[0], $content['accepted_answers']);
            default:
                return count($answers) === count($content['blanks']) && collect($content['blanks'])->values()->every(fn (array $blank, int $i) => $same($answers[$i],
                    $blank['kind'] === 'select' ? array_column(array_filter($blank['choices'], fn (array $choice) => $choice['correct']), 'text') : $blank['accepted']));
        }
    }

    private static function bare(string $text): string
    {
        return trim(str_replace(['\\(', '\\)'], '', $text));
    }
}
