<?php

namespace App\Services\Assessment\QuestionTypes;

/**
 * Numbers of Đáp án số (ADR-0036 D8.2). "0,5" and "0.5" are one value. Values are compared exactly, as integers of
 * millionths, never as floats: up to 12 digits before the decimal mark and 6 after.
 */
final class Numbers
{
    private const SCALE = 6;

    private const PATTERN = '/^([+-]?)(\d{1,12})(?:[.,](\d+))?$/';

    /**
     * The stored form of a value the author typed: a dot as decimal mark, no leading or trailing zeros, at most six
     * decimals. Null when it is not such a number.
     */
    public static function normalize(?string $text, bool $round = false): ?string
    {
        // Full-width digits and marks of Asian keyboards (`１２，５`) are the ASCII ones (Amendment 1.17).
        $text = str_replace([' ', "\u{00A0}", "\u{202F}"], '', trim(TypedText::halfWidth((string) $text)));
        // The minus sign of math keyboards and copied text (U+2212) is the hyphen-minus people type.
        $text = str_replace("\u{2212}", '-', $text);
        if (! preg_match(self::PATTERN, $text, $m)) {
            return null;
        }
        $fraction = $m[3] ?? '';
        if (strlen($fraction) > self::SCALE && ! $round) {
            return null;
        }

        $micro = self::toMicro($m[1], $m[2], $fraction);

        // Rounding 999999999999.9999995 up gives 13 whole digits: not a number of this kind.
        return abs($micro) < 10 ** (12 + self::SCALE) ? self::format($micro) : null;
    }

    /** Whether what a learner typed equals `$accepted` within `$tolerance` (both stored forms). */
    public static function matches(?string $given, string $accepted, ?string $tolerance): bool
    {
        $value = self::normalize($given, true);
        $target = self::normalize($accepted);
        if ($value === null || $target === null) {
            return false;
        }
        $limit = $tolerance === null ? 0 : self::micro((string) self::normalize($tolerance, true));

        return abs(self::micro($value) - self::micro($target)) <= $limit;
    }

    /** A stored value as people write it in Vietnamese: decimal comma. */
    public static function display(?string $value): string
    {
        return str_replace('.', ',', (string) $value);
    }

    private static function micro(string $normalized): int
    {
        if (! preg_match(self::PATTERN, $normalized, $m)) {
            return 0;
        }

        return self::toMicro($m[1], $m[2], $m[3] ?? '');
    }

    /** Rounds half up to six decimals. */
    private static function toMicro(string $sign, string $whole, string $fraction): int
    {
        $digits = str_pad(substr($fraction, 0, self::SCALE), self::SCALE, '0');
        $value = (int) $whole * 10 ** self::SCALE + (int) $digits;
        if (strlen($fraction) > self::SCALE && (int) $fraction[self::SCALE] >= 5) {
            $value++;
        }

        return $sign === '-' ? -$value : $value;
    }

    private static function format(int $micro): string
    {
        $sign = $micro < 0 ? '-' : '';
        $micro = abs($micro);
        $whole = intdiv($micro, 10 ** self::SCALE);
        $fraction = rtrim(str_pad((string) ($micro % 10 ** self::SCALE), self::SCALE, '0', STR_PAD_LEFT), '0');

        return ($micro === 0 ? '' : $sign).$whole.($fraction === '' ? '' : '.'.$fraction);
    }
}
