<?php

namespace App\Support;

/** The Enrollment code people read on screen (ENR-000059) and the forms of it they type in a search box. */
final class EnrollmentCode
{
    public static function format(int|string $id): string
    {
        return 'ENR-'.str_pad((string) $id, 6, '0', STR_PAD_LEFT);
    }

    /** `ENR-000059`, `enr59`, `#59` or `59` as the Enrollment id; null for any other text. */
    public static function parse(string $keyword): ?int
    {
        return preg_match('/^(?:enr[-\s]*|#\s*)?0*(\d{1,18})$/i', trim($keyword), $match) ? (int) $match[1] : null;
    }
}
