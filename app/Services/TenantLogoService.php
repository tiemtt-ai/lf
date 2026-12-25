<?php

namespace App\Services;

use App\Models\User;
use App\Support\AuditLog;
use App\Support\CleanImage;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Logo của trung tâm (ADR-0045): at most one per tenant, held by a media_file_usages row `customer` / `image` with
 * owner_id = saas_customers.id. Media owns the file and its delivery. Upload only, never in the Media library; replacing
 * or removing it deletes the old file. Everyone who opens the tenant's site sees it, through a signed link.
 */
final class TenantLogoService
{
    public const OWNER_TYPE = 'customer';

    public const USAGE_TYPE = 'image';

    /** D2.2. No SVG: such a file can carry scripts. */
    public const EXTENSIONS = ['png', 'jpg', 'jpeg', 'webp'];

    public const MAX_KILOBYTES = 2048;

    /** Sharp on a dense screen wherever the logo stands. */
    private const FIT = [1000, 400];

    /** Where this service stores its files: only such a file is deleted with the logo. */
    private const MODULE = 'tenant';

    private const ENTITY_TYPE = 'logos';

    /** A signed link stays the same for this long, so the logo is not fetched again on every page. */
    private const LINK_WINDOW_SECONDS = 3 * 3600;

    /** @var array<int, array{url: string, width: ?int, height: ?int}|null> */
    private array $images = [];

    public function __construct(private readonly MediaService $media) {}

    /** The tenant's logo: its media_files row, whatever its status, or null. */
    public function current(int $customerId): ?object
    {
        return DB::table('media_file_usages as u')
            ->join('media_files as mf', function ($join): void {
                $join->on('mf.id', '=', 'u.media_file_id')->on('mf.customer_id', '=', 'u.customer_id');
            })
            ->where('u.customer_id', $customerId)
            ->where('u.owner_type', self::OWNER_TYPE)
            ->where('u.owner_id', $customerId)
            ->where('u.usage_type', self::USAGE_TYPE)
            ->where('u.status', 'active')
            ->where('mf.status', '!=', 'deleted')
            ->orderByDesc('u.updated_at')
            ->select('mf.*')
            ->first();
    }

    /**
     * The logo to show, or null (none, still being scanned, failed): the page then shows the tenant's name (D4). The link
     * ends with a fixed window, so it is the same on every page of that window and the browser keeps the image.
     *
     * @return array{url: string, width: ?int, height: ?int}|null
     */
    public function image(int $customerId): ?array
    {
        if (array_key_exists($customerId, $this->images)) {
            return $this->images[$customerId];
        }
        $logo = $this->current($customerId);
        if ($logo === null || $logo->status !== 'ready') {
            return $this->images[$customerId] = null;
        }
        $window = self::LINK_WINDOW_SECONDS;
        $expires = now()->setTimestamp((intdiv(now()->getTimestamp(), $window) + 2) * $window);

        try {
            return $this->images[$customerId] = [
                'url' => $this->media->generateSignedUrl((int) $logo->id, $expires),
                'width' => $logo->width === null ? null : (int) $logo->width,
                'height' => $logo->height === null ? null : (int) $logo->height,
            ];
        } catch (Throwable) {
            return $this->images[$customerId] = null;
        }
    }

    /** Sets the logo. The new file is stored before the old one is let go: a refused file keeps the old logo. */
    public function set(Request $request, int $customerId, UploadedFile $file): void
    {
        $user = $this->admin($request, $customerId);
        $extension = strtolower((string) $file->getClientOriginalExtension());
        if (! in_array($extension, self::EXTENSIONS, true)) {
            throw ValidationException::withMessages(['logo' => __('lf.LF_admin_logo_error_type')]);
        }
        if ((int) ceil(((int) $file->getSize()) / 1024) > self::MAX_KILOBYTES) {
            throw ValidationException::withMessages(['logo' => __('lf.LF_admin_logo_error_size')]);
        }
        try {
            $clean = CleanImage::from($file, $extension, self::FIT);
        } catch (Throwable) {
            throw ValidationException::withMessages(['logo' => __('lf.LF_admin_logo_error_unreadable')]);
        }

        try {
            [$width, $height] = getimagesize($clean->getRealPath()) ?: [null, null];
            $uploaded = $this->media->upload($clean, [
                'file_type' => 'image',
                'module' => self::MODULE,
                'entity_type' => self::ENTITY_TYPE,
                'entity_id' => $customerId,
                'purpose' => 'logo',
                'display_name' => 'Logo',
                'width' => $width,
                'height' => $height,
            ], (int) $user->id);
        } finally {
            @unlink($clean->getRealPath());
        }
        $mediaFileId = (int) $uploaded->id;

        try {
            $released = DB::transaction(function () use ($request, $customerId, $mediaFileId): array {
                $this->lock($customerId);
                $before = $this->current($customerId)?->id;
                $released = $this->detach($customerId, $mediaFileId);
                $this->media->attachUsage($mediaFileId, self::OWNER_TYPE, $customerId, self::USAGE_TYPE);
                if ((int) $before !== $mediaFileId) {
                    AuditLog::record($request, $customerId, 'customer.logo_updated', null,
                        ['media_file_id' => $before === null ? null : (int) $before], ['media_file_id' => $mediaFileId]);
                }

                return $released;
            });
        } catch (Throwable $exception) {
            $this->deleteQuietly($customerId, $mediaFileId);

            throw $exception;
        }
        $this->release($customerId, $released);
    }

    /** Gỡ logo: the usage is detached and the file deleted. */
    public function remove(Request $request, int $customerId): void
    {
        $this->admin($request, $customerId);
        $released = DB::transaction(function () use ($request, $customerId): array {
            $this->lock($customerId);
            $released = $this->detach($customerId);
            if ($released !== []) {
                AuditLog::record($request, $customerId, 'customer.logo_removed', null, ['media_file_id' => $released[0]], ['media_file_id' => null]);
            }

            return $released;
        });
        $this->release($customerId, $released);
    }

    private function admin(Request $request, int $customerId): User
    {
        $user = $request->user();
        abort_unless($user && (int) $user->customer_id === $customerId && $user->role === 'customer_admin', 403);

        return $user;
    }

    /** One active logo per tenant, even with two admins saving at once. */
    private function lock(int $customerId): void
    {
        DB::table('saas_customers')->where('id', $customerId)->lockForUpdate()->first(['id']);
    }

    /** @return list<int> the media files let go (every one but $keep) */
    private function detach(int $customerId, ?int $keep = null): array
    {
        $ids = DB::table('media_file_usages')->where('customer_id', $customerId)->where('owner_type', self::OWNER_TYPE)
            ->where('owner_id', $customerId)->where('usage_type', self::USAGE_TYPE)->where('status', 'active')
            ->when($keep !== null, fn ($query) => $query->where('media_file_id', '<>', $keep))
            ->pluck('media_file_id')->map(fn ($id): int => (int) $id)->all();
        foreach ($ids as $mediaFileId) {
            $this->media->detachUsage($mediaFileId, self::OWNER_TYPE, $customerId, self::USAGE_TYPE);
        }

        return $ids;
    }

    /** @param  list<int>  $mediaFileIds */
    private function release(int $customerId, array $mediaFileIds): void
    {
        unset($this->images[$customerId]);
        foreach ($mediaFileIds as $mediaFileId) {
            $this->deleteQuietly($customerId, $mediaFileId);
        }
    }

    /**
     * Deletes a logo file nothing uses any more, whichever admin uploaded it. Media returns the row it has for the same
     * bytes of the same person, so a file first uploaded for something else is left alone.
     */
    private function deleteQuietly(int $customerId, int $mediaFileId): void
    {
        try {
            $key = (string) DB::table('media_files')->where('customer_id', $customerId)->where('id', $mediaFileId)->value('storage_key');
            if (str_contains($key, '/'.self::MODULE.'/'.self::ENTITY_TYPE.'/')) {
                $this->media->deleteMediaIfUnused($mediaFileId);
            }
        } catch (Throwable $exception) {
            Log::warning('Tenant logo file cleanup failed.', ['media_file_id' => $mediaFileId, 'exception' => $exception::class]);
        }
    }
}
