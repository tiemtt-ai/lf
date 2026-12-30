<?php

namespace App\Support;

use App\Services\Assessment\Capture\CaptureFiles;
use App\Services\TenantLogoService;
use App\Services\UserAvatarService;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Media managed on a page of its own: a profile photo (ADR-0044 D4.2), a tenant logo (ADR-0045 D2.4), the pages of a
 * question capture (ADR-0046 D2.3). Such a file is never in the Media library, its counts or pickers, is not shared, and may not be attached anywhere else.
 */
final class ManagedMedia
{
    public const OWNER_TYPES = [UserAvatarService::OWNER_TYPE, TenantLogoService::OWNER_TYPE, CaptureFiles::OWNER_TYPE];

    /** Keeps these files out of a media_files query. `$column` is the media_files id column of that query. */
    public static function excludeFrom(Builder $query, int $customerId, string $column = 'media_files.id'): Builder
    {
        return $query->whereNotExists(fn (Builder $managed) => $managed->selectRaw('1')->from('media_file_usages as managed_usage')
            ->whereColumn('managed_usage.media_file_id', $column)
            ->where('managed_usage.customer_id', $customerId)
            ->whereIn('managed_usage.owner_type', self::OWNER_TYPES));
    }

    public static function owns(int $customerId, int $mediaFileId): bool
    {
        return DB::table('media_file_usages')->where('customer_id', $customerId)->where('media_file_id', $mediaFileId)
            ->whereIn('owner_type', self::OWNER_TYPES)->exists();
    }
}
