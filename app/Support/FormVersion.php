<?php

namespace App\Support;

/**
 * A fingerprint of what an edit form was opened with, sent back as `form_version`. When the stored values no longer match
 * it, somebody else saved in between and this save would silently undo their change.
 */
final class FormVersion
{
    public const FIELD = 'form_version';

    /** @param  array<array-key, mixed>  $values */
    public static function of(array $values): string
    {
        $plain = array_map(fn (mixed $value): mixed => $value === null || is_array($value) ? $value : (string) $value, $values);

        return substr(hash('sha256', json_encode($plain, JSON_THROW_ON_ERROR)), 0, 32);
    }

    /**
     * A request without a version (not sent by one of the forms) is not checked.
     *
     * @param  array<array-key, mixed>  $current
     */
    public static function isStale(mixed $sent, array $current): bool
    {
        return is_string($sent) && $sent !== '' && ! hash_equals(self::of($current), $sent);
    }
}
