<?php

namespace App\Services;

use App\Models\User;
use App\Support\CleanImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Ảnh đại diện (ADR-0044): at most one image per account, held by a media_file_usages row `avatar` / `avatar_image`
 * with owner_id = users.id. Media Domain owns the file and its delivery; this service checks that only the owner changes
 * it. Upload only (D3), private (D4): never listed in the Media library or its pickers (App\Support\ManagedMedia). Removing or replacing it deletes
 * the old file (D7.1), an intended exception to "Media is never deleted on its own", as the photo is personal.
 */
final class UserAvatarService
{
    public const OWNER_TYPE = 'avatar';

    public const USAGE_TYPE = 'avatar_image';

    /** D3.2: JPG, PNG, WEBP, HEIC (HEIF is the same container), at most 5 MB. */
    public const EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'heic', 'heif'];

    public const MAX_KILOBYTES = 5120;

    /** A signed link stays the same for this long, so the header image is not fetched again on every page. */
    private const LINK_WINDOW_SECONDS = 3 * 3600;

    /** @var array<string, ?string> */
    private array $urls = [];

    public function __construct(private readonly MediaService $media) {}

    /** The account's avatar: its media_files row, whatever its status, or null. */
    public function current(int $customerId, int $userId): ?object
    {
        return DB::table('media_file_usages as u')
            ->join('media_files as mf', function ($join): void {
                $join->on('mf.id', '=', 'u.media_file_id')->on('mf.customer_id', '=', 'u.customer_id');
            })
            ->where('u.customer_id', $customerId)
            ->where('u.owner_type', self::OWNER_TYPE)
            ->where('u.owner_id', $userId)
            ->where('u.usage_type', self::USAGE_TYPE)
            ->where('u.status', 'active')
            ->where('mf.status', '!=', 'deleted')
            ->orderByDesc('u.updated_at')
            ->select('mf.*')
            ->first();
    }

    /**
     * A signed link to the ready avatar, or null (none, still processing, failed): the page then shows the initials
     * (D5.3). The link expires at the end of a fixed window, not ten minutes after each page, so it is the same address
     * on every page of that window and the browser keeps the image (no blink in the header).
     */
    public function url(int $customerId, int $userId): ?string
    {
        $key = $customerId.':'.$userId;
        if (array_key_exists($key, $this->urls)) {
            return $this->urls[$key];
        }
        $avatar = $this->current($customerId, $userId);
        if ($avatar === null || $avatar->status !== 'ready') {
            return $this->urls[$key] = null;
        }
        $window = self::LINK_WINDOW_SECONDS;
        $expires = now()->setTimestamp((intdiv(now()->getTimestamp(), $window) + 2) * $window);

        try {
            return $this->urls[$key] = $this->media->generateSignedUrl((int) $avatar->id, $expires);
        } catch (Throwable) {
            return $this->urls[$key] = null;
        }
    }

    /**
     * Sets the owner's avatar (D3). The file is checked, turned upright and stripped of its metadata (a phone photo
     * carries where it was taken), HEIC becomes JPEG so every browser shows it, then uploaded before the old avatar is
     * let go: a refused file keeps the old one.
     */
    public function set(int $customerId, User $user, UploadedFile $file): void
    {
        $this->assertOwner($customerId, $user);
        $extension = strtolower((string) $file->getClientOriginalExtension());
        if (! in_array($extension, self::EXTENSIONS, true)) {
            throw ValidationException::withMessages(['avatar' => __('lf.LF_avatar_error_type')]);
        }
        if ((int) ceil(((int) $file->getSize()) / 1024) > self::MAX_KILOBYTES) {
            throw ValidationException::withMessages(['avatar' => __('lf.LF_avatar_error_size')]);
        }

        $clean = $this->normalized($file, $extension);
        try {
            $uploaded = $this->media->upload($clean, [
                'file_type' => 'image',
                'module' => 'user',
                'entity_type' => 'avatars',
                'entity_id' => (int) $user->id,
                'purpose' => self::USAGE_TYPE,
                'display_name' => __('lf.LF_avatar_display_name', ['name' => $user->name]),
            ], (int) $user->id);
        } finally {
            @unlink($clean->getRealPath());
        }
        $mediaFileId = (int) $uploaded->id;

        try {
            $released = DB::transaction(function () use ($customerId, $user, $mediaFileId): array {
                // One active avatar per account, even with two tabs: the account row is the lock.
                DB::table('users')->where('customer_id', $customerId)->where('id', $user->id)->lockForUpdate()->first(['id']);
                $released = $this->detach($customerId, (int) $user->id, $mediaFileId);
                $this->media->attachUsage($mediaFileId, self::OWNER_TYPE, (int) $user->id, self::USAGE_TYPE);

                return $released;
            });
        } catch (Throwable $exception) {
            $this->deleteQuietly($mediaFileId, (int) $user->id);

            throw $exception;
        }
        $this->forget($customerId, (int) $user->id);
        foreach ($released as $oldId) {
            $this->deleteQuietly($oldId, (int) $user->id);
        }
    }

    /** Gỡ ảnh (D7.1): the usage is detached and the file deleted. */
    public function remove(int $customerId, User $user): void
    {
        $this->assertOwner($customerId, $user);
        $released = DB::transaction(function () use ($customerId, $user): array {
            DB::table('users')->where('customer_id', $customerId)->where('id', $user->id)->lockForUpdate()->first(['id']);

            return $this->detach($customerId, (int) $user->id);
        });
        $this->forget($customerId, (int) $user->id);
        foreach ($released as $oldId) {
            $this->deleteQuietly($oldId, (int) $user->id);
        }
    }

    /** @return list<int> the media files let go (every one but $keep) */
    private function detach(int $customerId, int $userId, ?int $keep = null): array
    {
        $ids = DB::table('media_file_usages')->where('customer_id', $customerId)->where('owner_type', self::OWNER_TYPE)
            ->where('owner_id', $userId)->where('usage_type', self::USAGE_TYPE)->where('status', 'active')
            ->when($keep !== null, fn ($query) => $query->where('media_file_id', '<>', $keep))
            ->pluck('media_file_id')->map(fn ($id): int => (int) $id)->all();
        foreach ($ids as $mediaFileId) {
            $this->media->detachUsage($mediaFileId, self::OWNER_TYPE, $userId, self::USAGE_TYPE);
        }

        return $ids;
    }

    /**
     * Deletes the file once nothing uses it, and only the owner's own upload: an identical image the owner had in the
     * library before (Media returns that row for the same bytes) and still uses elsewhere stays.
     */
    private function deleteQuietly(int $mediaFileId, int $userId): void
    {
        try {
            $this->media->deleteMediaIfUnused($mediaFileId, $userId);
        } catch (Throwable $exception) {
            Log::warning('Avatar file cleanup failed.', ['media_file_id' => $mediaFileId, 'exception' => $exception::class]);
        }
    }

    private function assertOwner(int $customerId, User $user): void
    {
        abort_unless((int) $user->customer_id === $customerId && (int) auth()->id() === (int) $user->id, 403);
    }

    private function forget(int $customerId, int $userId): void
    {
        unset($this->urls[$customerId.':'.$userId]);
    }

    private function normalized(UploadedFile $file, string $extension): UploadedFile
    {
        try {
            return CleanImage::from($file, $extension);
        } catch (Throwable) {
            throw ValidationException::withMessages(['avatar' => __(in_array($extension, ['heic', 'heif'], true) ? 'lf.LF_avatar_error_heic' : 'lf.LF_avatar_error_unreadable')]);
        }
    }
}
