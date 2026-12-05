<?php

namespace App\Services\Assessment;

/**
 * Giới hạn độ dài of an essay answer (ADR-0036 D10.3): words are runs of characters between white space (Vietnamese
 * counts syllables, as people count "số chữ"); characters count spaces too, without the white space at either end.
 * The take page counts the same way in the browser. A warning only: nothing is refused for its length.
 *
 * A limit is the `answer_length` of a version question snapshot: {"unit":"words","min":150,"max":300}.
 */
final class AnswerLength
{
    public const UNITS = ['words', 'characters'];

    /**
     * The most a limit may ask for (rà Kiểm tra 2026-12-05): the answer box takes 20,000 characters, about 5,000
     * Vietnamese words, so a bound above that could never be met.
     */
    public const CEILINGS = ['words' => 5000, 'characters' => 20000];

    public static function ceiling(?string $unit): int
    {
        return self::CEILINGS[$unit] ?? self::CEILINGS['characters'];
    }

    public static function count(?string $text, string $unit): int
    {
        $text = trim((string) $text);
        if ($text === '') {
            return 0;
        }

        return $unit === 'words'
            ? count(preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [])
            : mb_strlen($text);
    }

    /** @param  array{unit: string, min?: int|null, max?: int|null}  $limit  'short', 'long' or null */
    public static function problem(?string $text, array $limit): ?string
    {
        $count = self::count($text, $limit['unit']);

        return match (true) {
            isset($limit['min']) && $count < (int) $limit['min'] => 'short',
            isset($limit['max']) && $count > (int) $limit['max'] => 'long',
            default => null,
        };
    }

    /** "150–300 từ", "Tối thiểu 150 từ", "Tối đa 500 ký tự". */
    public static function describe(array $limit): string
    {
        $unit = __('lf.LF_assessment_question_length_unit_'.$limit['unit']);
        $min = $limit['min'] ?? null;
        $max = $limit['max'] ?? null;

        return match (true) {
            $min !== null && $max !== null => __('lf.LF_assessment_question_length_range', ['min' => $min, 'max' => $max, 'unit' => $unit]),
            $min !== null => __('lf.LF_assessment_question_length_min', ['min' => $min, 'unit' => $unit]),
            default => __('lf.LF_assessment_question_length_max', ['max' => $max, 'unit' => $unit]),
        };
    }

    /** The snapshot value of a question row (null when it has no limit). */
    public static function fromQuestion(object $question): ?array
    {
        if (($question->answer_length_unit ?? null) === null) {
            return null;
        }

        return [
            'unit' => $question->answer_length_unit,
            'min' => $question->answer_min_length !== null ? (int) $question->answer_min_length : null,
            'max' => $question->answer_max_length !== null ? (int) $question->answer_max_length : null,
        ];
    }
}
