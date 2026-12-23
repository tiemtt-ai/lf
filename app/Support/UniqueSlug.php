<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The URL slug the server gives a record from its name. The admin never types it, so a taken slug gets a number
 * (`topik`, `topik-2`) instead of an error, and a name without Latin letters falls back to a fixed word.
 */
final class UniqueSlug
{
    public static function make(int $customerId, string $table, string $source, string $fallback, ?int $ignoreId = null): string
    {
        $base = rtrim(Str::limit(Str::slug($source), 240, ''), '-');
        $base = $base !== '' ? $base : $fallback;

        $taken = DB::table($table)
            ->where('customer_id', $customerId)
            ->when($ignoreId !== null, fn ($query) => $query->where('id', '!=', $ignoreId))
            ->where(fn ($query) => $query->where('slug', $base)->orWhere('slug', 'like', $base.'-%'))
            ->pluck('slug')
            ->map(fn ($slug): string => mb_strtolower((string) $slug))
            ->flip();

        if (! $taken->has($base)) {
            return $base;
        }

        for ($number = 2; ; $number++) {
            if (! $taken->has($base.'-'.$number)) {
                return $base.'-'.$number;
            }
        }
    }
}
