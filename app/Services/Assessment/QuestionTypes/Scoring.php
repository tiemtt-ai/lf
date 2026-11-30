<?php

namespace App\Services\Assessment\QuestionTypes;

/**
 * Cách tính điểm of a question (ADR-0036 D9, core_assessment_answers Amendment D8–D9). A question earns a share `r`
 * (0…1) of its points; the score is `round(r × points, 2)` and it is correct only when `r = 1`.
 */
final class Scoring
{
    public const ALL_OR_NOTHING = 'all_or_nothing';

    public const PER_PART = 'per_part';

    public const THPT_TRUE_FALSE = 'thpt_true_false';

    public const METHODS = [self::ALL_OR_NOTHING, self::PER_PART, self::THPT_TRUE_FALSE];

    /** Đúng / Sai 4 ý of the THPT exam: 1, 2, 3, 4 statements right give 10%, 25%, 50%, 100%. */
    private const THPT_SHARES = [0.0, 0.1, 0.25, 0.5, 1.0];

    /** The share earned with `$right` of `$parts` parts right. */
    public static function ratio(?string $method, int $right, int $parts): float
    {
        if ($parts <= 0) {
            return 0.0;
        }
        $right = max(0, min($right, $parts));

        return match ($method) {
            self::PER_PART => $right / $parts,
            self::THPT_TRUE_FALSE => $parts === 4 ? self::THPT_SHARES[$right] : (float) ($right === $parts),
            default => (float) ($right === $parts),
        };
    }

    /** Points earned, two decimals, never above the question's points. */
    public static function score(float $ratio, mixed $points): string
    {
        return number_format(round(max(0.0, min(1.0, $ratio)) * (float) $points, 2), 2, '.', '');
    }
}
