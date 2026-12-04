<?php

namespace App\Services\Assessment\QuestionTypes;

use Normalizer;

/**
 * What learners type that is the same answer written another way (ADR-0036 Amendment 1.17): full-width letters and
 * digits of Asian keyboards (`１２`, `ＡＢＣ`) are the ASCII ones, and the two ways of placing the tone mark on the
 * Vietnamese vowel pairs oa, oe, uy at the end of a word (`hòa` / `hoà`, `khỏe` / `khoẻ`, `thủy` / `thuỷ`) are one.
 *
 * Only these: NFKC would also turn `x²` into `x2` and `½` into `1⁄2`, which an answer key may tell apart.
 */
final class TypedText
{
    /** Tone marks as NFD writes them: grave, acute, tilde, hook above, dot below. */
    private const TONES = '\x{0300}\x{0301}\x{0303}\x{0309}\x{0323}';

    /** Full-width ASCII (U+FF01–U+FF5E) as ASCII, and the ideographic space as a space. */
    public static function halfWidth(string $text): string
    {
        return (string) preg_replace_callback('/[\x{FF01}-\x{FF5E}\x{3000}]/u',
            fn (array $m) => $m[0] === "\u{3000}" ? ' ' : mb_chr(mb_ord($m[0]) - 0xFEE0), $text);
    }

    /**
     * The tone mark of a word-final oa, oe, uy on its second vowel (`hòa` → `hoà`), NFC. With a final consonant
     * (`hoàng`) both ways already agree, and a vowel with its own mark (`ơ`, `ê`) is not one of these pairs.
     */
    public static function toneOnSecondVowel(string $text): string
    {
        if (! class_exists(Normalizer::class)) {
            return $text;
        }
        $decomposed = Normalizer::normalize($text, Normalizer::FORM_D) ?: $text;
        $moved = (string) preg_replace('/(?:([oO])(['.self::TONES.'])([aAeE])|([uU])(['.self::TONES.'])([yY]))(?![\p{L}\p{M}])/u', '$1$4$3$6$2$5', $decomposed);

        return Normalizer::normalize($moved, Normalizer::FORM_C) ?: $moved;
    }
}
