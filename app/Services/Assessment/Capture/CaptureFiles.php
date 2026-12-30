<?php

namespace App\Services\Assessment\Capture;

use App\Services\MediaService;
use App\Support\CleanImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The files of a capture (ADR-0046 D2.3, D7): what the author sent and the page images made from it. Media Domain owns
 * them; App\Support\ManagedMedia keeps them out of the library, and they are never reused elsewhere, so deleting them
 * after 7 days touches nothing else.
 */
final class CaptureFiles
{
    public const OWNER_TYPE = 'assessment_capture';

    public const ENTITY = 'assessment_captures';

    public const SOURCE = 'source_material';

    public const PAGE = 'image';

    /** The longest side of a page image: small print stays readable, and it is what the provider scales to anyway. */
    public const PAGE_PIXELS = 2400;

    public const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'heic', 'heif'];

    public const DOCUMENT_EXTENSIONS = ['pdf', 'docx'];

    private const TEMP_ROOT = 'app/tmp/assessment-captures';

    public function __construct(private readonly MediaService $media) {}

    /** An upright photo without its metadata (where it was taken), in a temporary file the caller deletes. */
    public static function clean(UploadedFile $photo): UploadedFile
    {
        return CleanImage::from($photo, strtolower($photo->getClientOriginalExtension()), [self::PAGE_PIXELS, self::PAGE_PIXELS]);
    }

    /** Stores a file for a capture. Inside a transaction: a rollback also removes the stored object. */
    public function store(UploadedFile $file, int $captureId, string $usage, string $name, int $userId): int
    {
        $media = $this->media->upload($file, [
            'file_type' => str_starts_with((string) $file->getMimeType(), 'image/') ? 'image' : 'document',
            'module' => 'assessment',
            'entity_type' => self::ENTITY,
            'entity_id' => $captureId,
            'purpose' => $usage,
            'display_name' => mb_substr($name, 0, 255),
        ], $userId);
        $this->media->attachUsage((int) $media->id, self::OWNER_TYPE, $captureId, $usage);

        return (int) $media->id;
    }

    /**
     * @param  list<int>  $mediaIds
     * @return array<int, string> media id => status; a missing one is left out
     */
    public function statuses(int $customerId, array $mediaIds): array
    {
        return DB::table('media_files')->where('customer_id', $customerId)->whereIn('id', $mediaIds)->pluck('status', 'id')->all();
    }

    public function copy(int $mediaId, int $captureId, string $path): void
    {
        $this->media->copyToLocal($mediaId, self::OWNER_TYPE, $captureId, $path);
    }

    /** A short-lived link to a page image, or null while it is still being scanned. */
    public function url(int $mediaId): ?string
    {
        try {
            return $this->media->generateSignedUrl($mediaId, now()->addHours(2));
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Lets go of the files of a capture and deletes them. Never inside a transaction: storage cannot roll back.
     *
     * @param  list<int>|null  $only  these files; null = every file
     */
    public function release(int $customerId, int $captureId, ?array $only = null): void
    {
        $usages = DB::table('media_file_usages')->where('customer_id', $customerId)->where('owner_type', self::OWNER_TYPE)
            ->where('owner_id', $captureId)->where('status', 'active')
            ->when($only !== null, fn ($query) => $query->whereIn('media_file_id', $only))
            ->get(['media_file_id', 'usage_type']);
        foreach ($usages as $usage) {
            $this->media->detachUsage((int) $usage->media_file_id, self::OWNER_TYPE, $captureId, $usage->usage_type);
        }
        // Asked of every file it ever held: one whose deletion failed before is tried again.
        $ids = DB::table('media_file_usages as u')->join('media_files as f', fn ($join) => $join->on('f.id', '=', 'u.media_file_id')->on('f.customer_id', '=', 'u.customer_id'))
            ->where('u.customer_id', $customerId)->where('u.owner_type', self::OWNER_TYPE)->where('u.owner_id', $captureId)
            ->where('u.status', 'detached')->where('f.status', '<>', 'deleted')->distinct()->pluck('f.id');
        foreach ($ids as $id) {
            $this->media->deleteMediaIfUnused((int) $id);
        }
    }

    /** A private working folder; the caller removes it with forget(). */
    public static function workspace(): string
    {
        $path = storage_path(self::TEMP_ROOT.'/'.bin2hex(random_bytes(12)));
        File::ensureDirectoryExists($path, 0700);

        return $path;
    }

    public static function forget(string $workspace): void
    {
        File::deleteDirectory($workspace);
    }

    /** Folders a killed worker left behind. */
    public static function sweepWorkspaces(): int
    {
        $root = storage_path(self::TEMP_ROOT);
        $deleted = 0;
        foreach (File::isDirectory($root) ? File::directories($root) : [] as $folder) {
            if (File::lastModified($folder) < now()->subHours(3)->getTimestamp()) {
                File::deleteDirectory($folder) ? $deleted++ : Log::warning('Capture workspace cleanup failed.');
            }
        }

        return $deleted;
    }
}
