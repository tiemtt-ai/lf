<?php

namespace App\Support;

/** A search box keyword as a SQL LIKE pattern: a typed `%` or `_` is searched as itself, not as a wildcard. */
final class LikePattern
{
    public static function contains(string $keyword): string
    {
        return '%'.addcslashes($keyword, '%_\\').'%';
    }
}
