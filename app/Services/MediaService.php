<?php

namespace App\Services;

use App\Events\MediaFileDeleted;
use App\Services\Assessment\Capture\CaptureFiles;
use App\Support\LiveClassBoardContext;
use App\Support\TenantContext;
use App\Support\UploadLimit;
use DateTimeInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class MediaService
{
    private ?MediaMetadataProbe $metadataProbe = null;

    public function __construct(?MediaMetadataProbe $metadataProbe = null)
    {
        $this->metadataProbe = $metadataProbe;
    }

    public function upload(
        UploadedFile $file,
        array $attributes,
        int $uploadedBy
    ): object {
        return $this->uploadMedia($file, $attributes, $uploadedBy);
    }

    /**
     * The size and content checks upload() makes, without storing anything: a caller that saves its own rows first
     * (Nhập Excel kèm .zip, ADR-0036 Amendment 1.23) refuses a bad file before saving them.
     */
    public function assertAcceptable(UploadedFile $file, string $fileType): void
    {
        Validator::make(['file' => $file], ['file' => ['required', 'file', 'max:'.UploadLimit::effectiveKilobytesForFile($file)]])->validate();
        $this->validateFileContent($fileType, (string) $file->getMimeType(), $this->normalizedExtension($file));
    }

    public function uploadMedia(
        UploadedFile $file,
        array $attributes,
        int $uploadedBy
    ): object {
        $customerId = $this->customerId();
        $this->assertUploaderBelongsToTenant($customerId, $uploadedBy);

        $attributes = $this->normalizeAttributes($attributes);
        $validated = $this->validateUploadAttributes(
            $customerId,
            $file,
            $attributes
        );

        $extension = $this->normalizedExtension($file);
        $mimeType = (string) $file->getMimeType();
        $this->validateFileContent($validated['file_type'], $mimeType, $extension);
        $fileSizeBytes = $file->getSize() ?: 0;
        $checksum = 'sha256:'.hash_file('sha256', $file->getRealPath());
        $durationSeconds = $validated['duration_seconds']
            ?? ($this->metadataProbe ?? app(MediaMetadataProbe::class))
                ->durationSeconds(
                    $file,
                    $validated['file_type']
                );

        // The files of a question capture are deleted after 7 days (ADR-0046 D7.4): never shared with another use.
        $duplicate = $validated['entity_type'] === CaptureFiles::ENTITY ? null : $this->findDuplicateMediaFile(
            $customerId,
            $checksum,
            $fileSizeBytes,
            $mimeType,
            $uploadedBy,
            $validated['file_type']
        );

        if ($duplicate) {
            if ($duplicate->duration_seconds === null
                && $durationSeconds !== null
                && in_array($validated['file_type'], ['video', 'audio'], true)) {
                DB::table('media_files')
                    ->where('customer_id', $customerId)
                    ->where('id', $duplicate->id)
                    ->whereNull('duration_seconds')
                    ->update([
                        'duration_seconds' => $durationSeconds,
                        'updated_at' => now(),
                    ]);

                $duplicate->duration_seconds = $durationSeconds;
            }

            return $duplicate;
        }

        $storageDisk = (string) config('media.disk', 'media_local');
        $storageBucket = (string) config('media.bucket');

        abort_if($storageBucket === '', 500, 'Media storage bucket is not configured.');

        $storageKey = $this->generateStorageKey(
            $customerId,
            $validated['module'],
            $validated['entity_type'],
            (int) $validated['entity_id'],
            $validated['purpose'],
            $extension
        );

        $this->storePrivateObject($storageDisk, $storageKey, $file);

        $now = now();
        $mediaFileId = null;

        try {
            $mediaFileId = DB::table('media_files')->insertGetId([
                'customer_id' => $customerId,
                'category_id' => $validated['category_id'] ?? null,
                'uploaded_by' => $uploadedBy,
                'file_type' => $validated['file_type'],
                'mime_type' => $mimeType,
                'original_name' => $file->getClientOriginalName(),
                'display_name' => $validated['display_name']
                    ?? $file->getClientOriginalName(),
                'extension' => $extension,
                'storage_disk' => $storageDisk,
                'storage_bucket' => $storageBucket,
                'storage_region' => config('media.region'),
                'storage_key' => $storageKey,
                'storage_class' => config('media.storage_class'),
                'cdn_url' => null,
                'public_url' => null,
                'checksum' => $checksum,
                'file_size_bytes' => $fileSizeBytes,
                'duration_seconds' => $durationSeconds,
                'width' => $validated['width'] ?? null,
                'height' => $validated['height'] ?? null,
                'page_count' => $validated['page_count'] ?? null,
                'language' => $validated['language'] ?? null,
                'visibility' => $validated['visibility'] ?? 'private',
                'status' => 'processing',
                'processing_locale' => null,
                'processing_error_code' => null,
                'metadata' => isset($validated['metadata'])
                    ? json_encode($validated['metadata'])
                    : null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } catch (Throwable $exception) {
            Storage::disk($storageDisk)->delete($storageKey);

            throw $exception;
        }

        // The source object is written before the Media row. When uploadMedia()
        // participates in an outer owner-Domain transaction, a later failure
        // can roll the row back after this method has already returned. Register
        // the compensating storage delete on that transaction record so a
        // failed Activity create/update cannot leave an untraceable object.
        if (DB::transactionLevel() > 0) {
            DB::afterRollBack(function () use ($storageDisk, $storageKey): void {
                try {
                    Storage::disk($storageDisk)->delete($storageKey);
                } catch (Throwable $exception) {
                    Log::error('Rolled-back Media upload storage cleanup failed.', [
                        'storage_disk' => $storageDisk,
                        'storage_key' => $storageKey,
                        'exception' => $exception::class,
                    ]);
                }
            });
        }

        DB::afterCommit(fn () => app(MediaProcessingOrchestrator::class)
            ->materializeVirusScanOnUpload($customerId, (int) $mediaFileId, $uploadedBy));

        return DB::table('media_files')
            ->where('customer_id', $customerId)
            ->where('id', $mediaFileId)
            ->first();
    }

    public function generateSignedUrl(
        int $mediaFileId,
        ?DateTimeInterface $expiresAt = null
    ): string {
        $customerId = $this->customerId();
        $mediaFile = DB::table('media_files')
            ->where('customer_id', $customerId)
            ->where('id', $mediaFileId)
            ->first();

        abort_if(! $mediaFile || $mediaFile->status !== 'ready', 404);

        return $this->signedUrlForMedia($mediaFile, $expiresAt);
    }

    /**
     * Signed URL of a derived object of a Media: `region` / `formula` (its crop), `caption` or `variant`, by that row's id.
     * A local disk signs the tenant-bound `media.derived.signed` route (absolute signature, `tenant` middleware), never
     * Laravel's `/storage/{path}` serve route, whose relative signature works on any tenant host. Object storage keeps
     * its own short-lived URL.
     */
    public function generateDerivedSignedUrl(object $mediaFile, string $kind, int $derivedId, string $storageKey, ?DateTimeInterface $expiresAt = null): string
    {
        abort_unless($mediaFile->status === 'ready', 404);
        $expiresAt ??= now()->addMinutes((int) config('media.signed_url_ttl_minutes', 10));

        if ($this->shouldUseSignedDeliveryRoute($mediaFile)) {
            return URL::temporarySignedRoute('media.derived.signed', $expiresAt, [
                'mediaFile' => $mediaFile->id,
                'kind' => $kind,
                'derived' => $derivedId,
            ]);
        }

        return Storage::disk($mediaFile->storage_disk)->temporaryUrl($storageKey, $expiresAt);
    }

    /**
     * Copies a ready file to a local path, for work that needs the file itself (ADR-0046 D2). Only for an owner that
     * holds it: the file must have an active usage of that owner in the current tenant.
     */
    public function copyToLocal(int $mediaFileId, string $ownerType, int $ownerId, string $path): void
    {
        $customerId = $this->customerId();
        $mediaFile = DB::table('media_files')->where('customer_id', $customerId)->where('id', $mediaFileId)->where('status', 'ready')
            ->whereExists(fn ($usage) => $usage->selectRaw('1')->from('media_file_usages')->whereColumn('media_file_usages.media_file_id', 'media_files.id')
                ->where('media_file_usages.customer_id', $customerId)->where('media_file_usages.owner_type', $ownerType)
                ->where('media_file_usages.owner_id', $ownerId)->where('media_file_usages.status', 'active'))
            ->first();
        abort_if($mediaFile === null, 404);

        $source = Storage::disk($mediaFile->storage_disk)->readStream($mediaFile->storage_key);
        $target = is_resource($source) ? fopen($path, 'wb') : false;
        try {
            if ($target === false || stream_copy_to_stream($source, $target) !== (int) $mediaFile->file_size_bytes) {
                throw new RuntimeException('LF_MEDIA_COPY_FAILED');
            }
        } finally {
            foreach ([$source, $target] as $stream) {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }
        }
    }

    public function storageObjectExists(object $mediaFile): bool
    {
        if (blank($mediaFile->storage_disk ?? null)
            || blank($mediaFile->storage_key ?? null)) {
            return false;
        }

        try {
            return Storage::disk($mediaFile->storage_disk)
                ->exists($mediaFile->storage_key);
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * `$callerAuthorized`: the caller already checked access to this Version through its own scope, e.g. the class
     * pages a primary teacher manages (ADR-0033 D7). Otherwise only an admin gets the links.
     */
    public function generateVersionActivitySignedUrls(int $versionId, array $activityIds, bool $callerAuthorized = false): array
    {
        abort_unless($callerAuthorized || request()->user()?->role === 'customer_admin', 403);
        $customerId = $this->customerId();

        return DB::table('core_course_template_version_activities as activities')
            ->join('core_course_template_versions as versions', fn ($join) => $join->on('versions.id', '=', 'activities.template_version_id')->where('versions.customer_id', $customerId)->where('versions.id', $versionId))
            ->join('media_file_usages as usages', fn ($join) => $join->on('usages.owner_id', '=', 'activities.id')->on('usages.media_file_id', '=', 'activities.media_file_id')->where('usages.customer_id', $customerId)->where('usages.owner_type', 'course_version_activity')->where('usages.status', 'active'))
            ->join('media_files as media', fn ($join) => $join->on('media.id', '=', 'activities.media_file_id')->where('media.customer_id', $customerId)->where('media.status', 'ready'))
            ->whereColumn('usages.usage_type', 'activities.activity_type')
            ->where('activities.customer_id', $customerId)->whereIn('activities.id', $activityIds)
            ->select('activities.id as activity_id', 'media.*')->get()
            ->mapWithKeys(fn ($media) => [$media->activity_id => $this->signedUrlForMedia($media)])
            ->all();
    }

    private function signedUrlForMedia(object $mediaFile, ?DateTimeInterface $expiresAt = null): string
    {
        $expiresAt ??= now()->addMinutes(
            (int) config('media.signed_url_ttl_minutes', 10)
        );

        if ($this->shouldUseSignedDeliveryRoute($mediaFile)) {
            return URL::temporarySignedRoute(
                'media.files.signed',
                $expiresAt,
                [
                    'mediaFile' => $mediaFile->id,
                    'expiration' => $expiresAt->getTimestamp(),
                ]
            );
        }

        try {
            return Storage::disk($mediaFile->storage_disk)->temporaryUrl(
                $mediaFile->storage_key,
                $expiresAt
            );
        } catch (Throwable) {
            return URL::temporarySignedRoute(
                'media.files.signed',
                $expiresAt,
                [
                    'mediaFile' => $mediaFile->id,
                    'expiration' => $expiresAt->getTimestamp(),
                ]
            );
        }
    }

    public function generateVersionActivitySignedUrl(
        int $versionId,
        int $versionActivityId
    ): string {
        abort_unless(request()->user()?->role === 'customer_admin', 403);
        $customerId = $this->customerId();
        $media = DB::table('core_course_template_version_activities as activities')
            ->join('core_course_template_versions as versions', function ($join) use ($customerId, $versionId): void {
                $join->on('versions.id', '=', 'activities.template_version_id')
                    ->where('versions.customer_id', $customerId)
                    ->where('versions.id', $versionId);
            })
            ->join('media_file_usages as usages', function ($join) use ($customerId): void {
                $join->on('usages.owner_id', '=', 'activities.id')
                    ->on('usages.media_file_id', '=', 'activities.media_file_id')
                    ->where('usages.customer_id', $customerId)
                    ->where('usages.owner_type', 'course_version_activity')
                    ->where('usages.status', 'active');
            })
            ->join('media_files as media', function ($join) use ($customerId): void {
                $join->on('media.id', '=', 'activities.media_file_id')
                    ->where('media.customer_id', $customerId)
                    ->where('media.status', 'ready');
            })
            ->whereColumn('usages.usage_type', 'activities.activity_type')
            ->where('activities.customer_id', $customerId)
            ->where('activities.id', $versionActivityId)
            ->value('media.id');

        abort_if(! $media, 404);

        return $this->generateSignedUrl((int) $media);
    }

    /**
     * Board material URL for a live Session's Whiteboard (LF-Media § Whiteboard
     * Rendering Exception). LiveClass has already authorized the viewer and the
     * Session; this resolves only a ready Media File in use by a Version Activity
     * of that Session's Lesson, whatever its phase (ADR-0022 Amendment 1.3).
     */
    public function generateLiveClassBoardSignedUrl(LiveClassBoardContext $context, int $versionActivityId, bool $preview = false): string
    {
        abort_unless($context->customerId === $this->customerId() && $context->versionLessonId, 404);
        $customerId = $context->customerId;

        $media = DB::table('core_course_template_version_activities as activities')
            ->join('media_file_usages as usages', function ($join) use ($customerId): void {
                $join->on('usages.owner_id', '=', 'activities.id')
                    ->on('usages.media_file_id', '=', 'activities.media_file_id')
                    ->where('usages.customer_id', $customerId)
                    ->where('usages.owner_type', 'course_version_activity')
                    ->where('usages.status', 'active');
            })
            ->join('media_files as media', function ($join) use ($customerId): void {
                $join->on('media.id', '=', 'activities.media_file_id')
                    ->where('media.customer_id', $customerId)
                    ->where('media.status', 'ready');
            })
            ->whereColumn('usages.usage_type', 'activities.activity_type')
            ->where('activities.customer_id', $customerId)
            ->where('activities.template_version_id', $context->versionId)
            ->where('activities.version_lesson_id', $context->versionLessonId)
            ->where('activities.id', $versionActivityId)
            ->first(['media.*']);

        abort_if(! $media, 404);

        // The board reads the file with fetch(), so it uses the same-origin
        // signed route even when the disk could hand out a storage URL.
        $expiresAt = now()->addMinutes((int) config('media.signed_url_ttl_minutes', 10));

        // The video's faststart copy when ready (§ Video board playback copy);
        // until then, and if it is gone, the original file as before.
        $video = $preview ? null : app(VideoBoardPreview::class)->readyVariant($customerId, $media);

        if ($preview || $video) {
            // The Office file's PDF (§ Office qua bản PDF) or the video's copy; never another file's.
            $variant = $video ?? app(DocumentBoardPreview::class)->readyVariant($customerId, $media);
            abort_if(! $variant, 404);

            return URL::temporarySignedRoute('media.variants.signed', $expiresAt, [
                'mediaFile' => $media->id,
                'variant' => $variant->id,
                'expiration' => $expiresAt->getTimestamp(),
            ]);
        }

        return URL::temporarySignedRoute('media.files.signed', $expiresAt, [
            'mediaFile' => $media->id,
            'expiration' => $expiresAt->getTimestamp(),
        ]);
    }

    /**
     * Media of a Version Activity for the learner's lesson page (ADR-0030 D2). The caller has
     * already checked the Enrollment; this re-checks the runtime access decision and resolves only
     * a ready Media File in active use by an Activity of the Enrollment's Version.
     */
    public function generateLearnerActivitySignedUrl(int $studentId, int $enrollmentId, int $versionActivityId): string
    {
        $customerId = $this->customerId();
        abort_unless(app(VersionActivityAccessService::class)->decide($studentId, $enrollmentId, $versionActivityId)->allowed, 403);
        // A locked Lesson shows none of its Activities (ADR-0030 D1), so its Media is refused too.
        $versionLessonId = DB::table('core_course_template_version_activities')
            ->where('customer_id', $customerId)->where('id', $versionActivityId)->value('version_lesson_id');
        abort_unless($versionLessonId
            && app(VersionLessonAccessService::class)->decide($studentId, $enrollmentId, (int) $versionLessonId)->allowed, 403);

        $media = DB::table('core_course_template_version_activities as activities')
            ->join('core_course_enrollments as enrollments', function ($join) use ($customerId, $studentId, $enrollmentId): void {
                $join->on('enrollments.version_id', '=', 'activities.template_version_id')
                    ->where('enrollments.customer_id', $customerId)
                    ->where('enrollments.student_id', $studentId)
                    ->where('enrollments.id', $enrollmentId);
            })
            ->join('media_file_usages as usages', function ($join) use ($customerId): void {
                $join->on('usages.owner_id', '=', 'activities.id')
                    ->on('usages.media_file_id', '=', 'activities.media_file_id')
                    ->where('usages.customer_id', $customerId)
                    ->where('usages.owner_type', 'course_version_activity')
                    ->where('usages.status', 'active');
            })
            ->join('media_files as media', function ($join) use ($customerId): void {
                $join->on('media.id', '=', 'activities.media_file_id')
                    ->where('media.customer_id', $customerId)
                    ->where('media.status', 'ready');
            })
            ->whereColumn('usages.usage_type', 'activities.activity_type')
            ->where('activities.customer_id', $customerId)
            ->where('activities.id', $versionActivityId)
            ->whereIn('activities.activity_type', ['video', 'audio', 'document'])
            ->first(['media.*', 'activities.activity_type']);

        abort_if(! $media, 404);

        $expiresAt = now()->addMinutes((int) config('media.signed_url_ttl_minutes', 10));
        // A video plays from its faststart copy when ready, like the board; otherwise the original file.
        $video = $media->activity_type === 'video' ? app(VideoBoardPreview::class)->readyVariant($customerId, $media) : null;
        if ($video) {
            return URL::temporarySignedRoute('media.variants.signed', $expiresAt, [
                'mediaFile' => $media->id,
                'variant' => $video->id,
                'expiration' => $expiresAt->getTimestamp(),
            ]);
        }

        return $this->signedUrlForMedia($media, $expiresAt);
    }

    private function shouldUseSignedDeliveryRoute(object $mediaFile): bool
    {
        $disk = config('filesystems.disks.'.$mediaFile->storage_disk);

        return ($disk['driver'] ?? null) === 'local';
    }

    public function attachUsage(
        int $mediaFileId,
        string $ownerType,
        int $ownerId,
        string $usageType,
        array $metadata = []
    ): object {
        $customerId = $this->customerId();
        $this->assertMediaFileBelongsToTenant($customerId, $mediaFileId);
        $usage = $this->validateUsageReference(
            $ownerType,
            $ownerId,
            $usageType,
            $metadata
        );
        $now = now();
        $createdBy = $this->currentTenantUserId($customerId);

        $reattach = false;
        $result = DB::transaction(function () use (
            $customerId,
            $mediaFileId,
            $usage,
            $now,
            $createdBy,
            &$reattach
        ): object {
            $lockedMedia = DB::table('media_files')->where('customer_id', $customerId)
                ->where('id', $mediaFileId)->lockForUpdate()->first();
            abort_if($lockedMedia === null || $lockedMedia->status === 'deleted', 404);
            $existing = DB::table('media_file_usages')
                ->where('customer_id', $customerId)
                ->where('media_file_id', $mediaFileId)
                ->where('owner_type', $usage['owner_type'])
                ->where('owner_id', $usage['owner_id'])
                ->where('usage_type', $usage['usage_type'])
                ->lockForUpdate()
                ->first();

            $reattach = $existing === null || $existing->status !== 'active';
            if ($existing) {
                DB::table('media_file_usages')
                    ->where('customer_id', $customerId)
                    ->where('id', $existing->id)
                    ->update([
                        'status' => 'active',
                        'metadata' => $this->encodeMetadata(
                            $usage['metadata']
                        ),
                        // A re-activated usage belongs to whoever attached it now: the share-revoke check (ADR-0021 D7)
                        // reads created_by, and the earlier owner of the row must not count as the one using it.
                        'created_by' => $existing->status === 'active'
                            ? ($existing->created_by ?? $createdBy)
                            : ($createdBy ?? $existing->created_by),
                        'updated_at' => $now,
                    ]);

                return $this->findUsage($customerId, (int) $existing->id);
            }

            $usageId = DB::table('media_file_usages')->insertGetId([
                'customer_id' => $customerId,
                'media_file_id' => $mediaFileId,
                'owner_type' => $usage['owner_type'],
                'owner_id' => $usage['owner_id'],
                'usage_type' => $usage['usage_type'],
                'status' => 'active',
                'metadata' => $this->encodeMetadata($usage['metadata']),
                'created_by' => $createdBy,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return $this->findUsage($customerId, $usageId);
        });

        if ($usage['owner_type'] === 'course_activity'
            && in_array($usage['usage_type'], ['document', 'audio', 'video'], true)
            && array_key_exists('processing_locale', $usage['metadata'])) {
            $locale = $usage['metadata']['processing_locale'] ?? null;
            $processingLocales = $usage['metadata']['processing_locales'] ?? $locale;
            $structured = (bool) ($usage['metadata']['structured_extraction'] ?? false);
            $speechToText = (bool) ($usage['metadata']['speech_to_text'] ?? true);
            DB::afterCommit(fn () => app(MediaProcessingOrchestrator::class)
                ->materializeForCourseActivity(
                    $customerId,
                    $mediaFileId,
                    is_array($processingLocales) || is_string($processingLocales) ? $processingLocales : null,
                    $createdBy,
                    $structured,
                    $speechToText,
                    $reattach,
                ));
        }

        return $result;
    }

    public function detachUsage(
        int $mediaFileId,
        string $ownerType,
        int $ownerId,
        string $usageType
    ): object {
        $customerId = $this->customerId();
        $this->assertMediaFileBelongsToTenant($customerId, $mediaFileId);
        $usage = $this->validateUsageReference(
            $ownerType,
            $ownerId,
            $usageType
        );

        return DB::transaction(function () use ($customerId, $mediaFileId, $usage): object {
            // Serialize detach with derived-processing claim.
            DB::table('media_files')->where('customer_id', $customerId)
                ->where('id', $mediaFileId)->whereIn('file_type', ['document', 'audio', 'video'])->lockForUpdate()->first();
            $existing = DB::table('media_file_usages')
                ->where('customer_id', $customerId)
                ->where('media_file_id', $mediaFileId)
                ->where('owner_type', $usage['owner_type'])
                ->where('owner_id', $usage['owner_id'])
                ->where('usage_type', $usage['usage_type'])
                ->first();

            abort_if(! $existing, 404);

            DB::table('media_file_usages')
                ->where('customer_id', $customerId)
                ->where('id', $existing->id)
                ->update([
                    'status' => 'detached',
                    'updated_at' => now(),
                ]);

            if ($usage['owner_type'] === 'course_activity' && in_array($usage['usage_type'], ['document', 'audio', 'video'], true)) {
                $hasActive = DB::table('media_file_usages')->where('customer_id', $customerId)
                    ->where('media_file_id', $mediaFileId)->where('owner_type', 'course_activity')
                    ->where('usage_type', $usage['usage_type'])->where('status', 'active')->exists();
                if (! $hasActive) {
                    $jobTypes = match ($usage['usage_type']) {
                        'audio' => ['speech_to_text'],
                        'video' => ['speech_to_text', 'caption', 'frame_ocr'],
                        default => ['ocr', 'structured_extraction', 'transcode'],
                    };
                    DB::table('media_processing_jobs')->where('customer_id', $customerId)
                        ->where('media_file_id', $mediaFileId)->whereIn('job_type', $jobTypes)
                        ->where('status', 'pending')->update([
                            'status' => 'cancelled', 'completed_at' => now(), 'updated_at' => now(),
                        ]);
                }
            }

            return $this->findUsage($customerId, (int) $existing->id);
        });
    }

    public function getUsages(int $mediaFileId): object
    {
        $customerId = $this->customerId();
        $this->assertMediaFileBelongsToTenant($customerId, $mediaFileId);

        return DB::table('media_file_usages')
            ->where('customer_id', $customerId)
            ->where('media_file_id', $mediaFileId)
            ->orderBy('id')
            ->get();
    }

    public function getOwnerMedia(
        string $ownerType,
        int $ownerId,
        ?string $usageType = null
    ): object {
        $customerId = $this->customerId();
        $usage = $this->validateUsageReference(
            $ownerType,
            $ownerId,
            $usageType ?? config('media.usage_types.0', 'attachment')
        );

        $query = DB::table('media_file_usages')
            ->join('media_files', function ($join): void {
                $join->on(
                    'media_files.id',
                    '=',
                    'media_file_usages.media_file_id'
                )->on(
                    'media_files.customer_id',
                    '=',
                    'media_file_usages.customer_id'
                );
            })
            ->where('media_file_usages.customer_id', $customerId)
            ->where('media_file_usages.owner_type', $usage['owner_type'])
            ->where('media_file_usages.owner_id', $usage['owner_id'])
            ->where('media_file_usages.status', 'active');

        if ($usageType !== null) {
            $query->where(
                'media_file_usages.usage_type',
                $usage['usage_type']
            );
        }

        return $query
            ->orderBy('media_file_usages.id')
            ->select([
                'media_files.*',
                'media_file_usages.id as usage_id',
                'media_file_usages.owner_type',
                'media_file_usages.owner_id',
                'media_file_usages.usage_type',
                'media_file_usages.status as usage_status',
                'media_file_usages.metadata as usage_metadata',
                'media_file_usages.created_by as usage_created_by',
            ])
            ->get();
    }

    public function isInUse(int $mediaFileId): bool
    {
        $customerId = $this->customerId();
        $this->assertMediaFileBelongsToTenant($customerId, $mediaFileId);

        return DB::table('media_file_usages')
            ->where('customer_id', $customerId)
            ->where('media_file_id', $mediaFileId)
            ->where('status', 'active')
            ->exists();
    }

    /**
     * Which of these Media Files of the current tenant carry the `deleted`
     * tombstone. Lets consumers outside Media reconcile deletion without
     * reading `media_files` themselves.
     *
     * @param  array<int,int>  $mediaFileIds
     * @return array<int,int>
     */
    public function deletedMediaFileIds(array $mediaFileIds): array
    {
        $ids = array_values(array_unique(array_map('intval', $mediaFileIds)));
        if ($ids === []) {
            return [];
        }

        return DB::table('media_files')
            ->where('customer_id', $this->customerId())
            ->whereIn('id', $ids)
            ->where('status', 'deleted')
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    public function deleteMedia(int $mediaFileId): object
    {
        return $this->deleteMediaInternal($mediaFileId, true);
    }

    /**
     * Delete only when the Media has no active consumer. The Media row lock is
     * shared with attachUsage(), so a concurrent attach either wins and keeps
     * the asset, or observes the tombstone and cannot resurrect deleted media.
     */
    public function deleteMediaIfUnused(int $mediaFileId, ?int $onlyUploadedBy = null): ?object
    {
        return $this->deleteMediaInternal($mediaFileId, false, $onlyUploadedBy);
    }

    private function deleteMediaInternal(int $mediaFileId, bool $failWhenInUse, ?int $onlyUploadedBy = null): ?object
    {
        $customerId = $this->customerId();
        $mediaFile = DB::transaction(function () use ($customerId, $mediaFileId, $failWhenInUse, $onlyUploadedBy): ?object {
            $mediaFile = DB::table('media_files')
                ->where('customer_id', $customerId)
                ->where('id', $mediaFileId)
                ->lockForUpdate()
                ->first();

            if ($mediaFile === null) {
                abort_if($failWhenInUse, 404);

                return null;
            }

            // A cleanup on someone's behalf only removes their own upload.
            if ($onlyUploadedBy !== null && (int) $mediaFile->uploaded_by !== $onlyUploadedBy) {
                return null;
            }

            if (DB::table('media_file_usages')
                ->where('customer_id', $customerId)
                ->where('media_file_id', $mediaFileId)
                ->where('status', 'active')
                ->exists()) {
                if (! $failWhenInUse) {
                    return null;
                }

                throw ValidationException::withMessages([
                    'media_file_id' => __('lf.LF_media_file_delete_blocked_in_use'),
                ]);
            }

            DB::table('media_files')
                ->where('customer_id', $customerId)
                ->where('id', $mediaFile->id)
                ->update([
                    'status' => 'deleted',
                    'updated_at' => now(),
                ]);

            DB::table('media_processing_jobs')
                ->where('customer_id', $customerId)
                ->where('media_file_id', $mediaFile->id)
                ->where('status', 'pending')
                ->update([
                    'status' => 'cancelled',
                    'completed_at' => now(),
                    'updated_at' => now(),
                ]);

            $this->purgeDatabaseDerivedContent($customerId, (int) $mediaFile->id);

            return $mediaFile;
        });

        if ($mediaFile === null) {
            return null;
        }

        // Object storage va DB khong co transaction chung, nen thu tu quyet dinh
        // huong hong. Danh dau `deleted` TRUOC roi moi cham storage:
        //
        // - Khong bao gio ton tai mot Media con `ready` ma thieu source hoac
        //   thieu crop. Delivery tu choi moi trang thai khac `ready`.
        // - Neu don storage that bai, object con lai la mo coi cua mot row da
        //   `deleted` — sweeper tim duoc bang chinh danh sach row do, khong can
        //   marker rieng de hong.
        //
        // Thu tu nguoc lai — xoa storage truoc — se de lai Media `ready` mat
        // crop hoac mat source khi buoc sau hong, tuc mat du lieu that.
        $this->purgeMediaStorage($mediaFile);

        // Consumers outside Media erase their own derived content. Dispatched
        // after storage purge, which never throws, so a consumer cannot stop
        // Media from finishing its own deletion.
        MediaFileDeleted::dispatch($customerId, (int) $mediaFile->id);

        return DB::table('media_files')
            ->where('customer_id', $customerId)
            ->where('id', $mediaFile->id)
            ->first();
    }

    public function deleteUnusedMedia(array $mediaFileIds): int
    {
        $customerId = $this->customerId();
        $ids = collect($mediaFileIds)
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values();

        if ($ids->isEmpty()) {
            throw ValidationException::withMessages([
                'media_ids' => __('lf.LF_media_file_bulk_selection_required'),
            ]);
        }

        $ownedIds = DB::table('media_files')
            ->where('customer_id', $customerId)
            ->whereIn('id', $ids)
            ->where('status', '!=', 'deleted')
            ->pluck('id')
            ->map(fn ($id): int => (int) $id);

        if ($ownedIds->count() !== $ids->count()) {
            throw ValidationException::withMessages([
                'media_ids' => __('lf.LF_media_file_bulk_invalid_selection'),
            ]);
        }

        $hasActiveUsage = DB::table('media_file_usages')
            ->where('customer_id', $customerId)
            ->whereIn('media_file_id', $ownedIds)
            ->where('status', 'active')
            ->exists();

        if ($hasActiveUsage) {
            throw ValidationException::withMessages([
                'media_ids' => __('lf.LF_media_file_bulk_contains_used'),
            ]);
        }

        $ownedIds->each(fn (int $id) => $this->deleteMedia($id));

        return $ownedIds->count();
    }

    /**
     * Don toan bo storage cua mot Media da duoc danh dau `deleted`.
     *
     * Khong nem: row da `deleted` va khong con phuc vu ai. Nhung cung khong bao
     * thanh cong khi that bai — that bai duoc log o muc error va `media:purge-
     * deleted-storage` chay lai duoc, vi crop/source co the chua PII cua hoc lieu.
     */
    public function purgeMediaStorage(object $mediaFile): bool
    {
        $purged = true;

        try {
            $purged = app(RegionCropStorage::class)->purgeMediaFile($mediaFile);
        } catch (Throwable $exception) {
            $purged = false;
        }

        $purged = $this->purgeStorageBackedDerivedContent($mediaFile) && $purged;
        $purged = $this->deleteStorageObject($mediaFile) && $purged;

        if (! $purged) {
            Log::error('Media storage purge incomplete; objects may still hold PII.', [
                'media_file_id' => $mediaFile->id,
                'customer_id' => $mediaFile->customer_id,
                'storage_disk' => $mediaFile->storage_disk,
                'retry_with' => 'php artisan media:purge-deleted-storage',
            ]);
        }

        return $purged;
    }

    /**
     * Purge content-bearing database output atomically with the Media tombstone.
     * Processing/audit rows remain as provenance, but may no longer expose the
     * deleted source's extracted content.
     */
    private function purgeDatabaseDerivedContent(int $customerId, int $mediaFileId): void
    {
        $tableIds = DB::table('media_extracted_tables')
            ->where('customer_id', $customerId)
            ->where('media_file_id', $mediaFileId)
            ->select('id');

        DB::table('media_table_cells')
            ->where('customer_id', $customerId)
            ->whereIn('extracted_table_id', $tableIds)
            ->delete();

        foreach (['media_extracted_tables', 'media_extracted_regions', 'media_extracted_texts', 'media_transcripts', 'media_video_frame_texts'] as $table) {
            DB::table($table)
                ->where('customer_id', $customerId)
                ->where('media_file_id', $mediaFileId)
                ->delete();
        }
    }

    /**
     * Caption/variant rows are retry markers until their object is confirmed
     * absent. A failed storage delete therefore remains visible to the manual
     * residue sweeper instead of becoming an untraceable orphan.
     */
    private function purgeStorageBackedDerivedContent(object $mediaFile): bool
    {
        $purged = true;
        $disk = Storage::disk((string) $mediaFile->storage_disk);

        foreach (['media_captions', 'media_variants'] as $table) {
            $rows = DB::table($table)
                ->where('customer_id', $mediaFile->customer_id)
                ->where('media_file_id', $mediaFile->id)
                ->get(['id', 'storage_key']);

            foreach ($rows as $row) {
                try {
                    if ($disk->exists((string) $row->storage_key)) {
                        $disk->delete((string) $row->storage_key);
                    }

                    if ($disk->exists((string) $row->storage_key)) {
                        $purged = false;

                        continue;
                    }

                    DB::table($table)
                        ->where('customer_id', $mediaFile->customer_id)
                        ->where('id', $row->id)
                        ->delete();
                } catch (Throwable $exception) {
                    $purged = false;
                    Log::warning('Media derived storage object delete failed.', [
                        'media_file_id' => $mediaFile->id,
                        'customer_id' => $mediaFile->customer_id,
                        'table' => $table,
                        'storage_key' => $row->storage_key,
                        'exception' => $exception->getMessage(),
                    ]);
                }
            }
        }

        return $purged;
    }

    /**
     * Xoa object source. Tra ve ket qua thay vi nem: khi ham nay chay thi row
     * da `deleted` roi, nem chi lam UI bao that bai cho mot viec da xong. That
     * bai duoc log va `media:purge-deleted-storage` chay lai duoc.
     */
    private function deleteStorageObject(object $mediaFile): bool
    {
        try {
            $disk = Storage::disk($mediaFile->storage_disk);
            if (! $disk->exists($mediaFile->storage_key)) {
                return true;
            }

            return $disk->delete($mediaFile->storage_key) !== false
                && ! $disk->exists($mediaFile->storage_key);
        } catch (Throwable $exception) {
            Log::warning('Media storage object delete failed.', [
                'media_file_id' => $mediaFile->id,
                'customer_id' => $mediaFile->customer_id,
                'storage_disk' => $mediaFile->storage_disk,
                'storage_key' => $mediaFile->storage_key,
                'exception' => $exception->getMessage(),
            ]);

            return false;
        }
    }

    private function validateUploadAttributes(
        int $customerId,
        UploadedFile $file,
        array $attributes
    ): array {
        $validator = Validator::make(
            array_merge($attributes, ['file' => $file]),
            [
                'file' => [
                    'required',
                    'file',
                    'max:'.UploadLimit::effectiveKilobytesForFile($file),
                ],
                'category_id' => [
                    'nullable',
                    'integer',
                    Rule::exists('media_categories', 'id')
                        ->where('customer_id', $customerId),
                ],
                'file_type' => [
                    'required',
                    Rule::in(config('media.file_types', [])),
                ],
                'module' => [
                    'required',
                    'string',
                    'max:100',
                    'regex:/^[a-z0-9_-]+$/',
                ],
                'entity_type' => [
                    'required',
                    'string',
                    'max:100',
                    'regex:/^[a-z0-9_-]+$/',
                ],
                'entity_id' => ['required', 'integer', 'min:1'],
                'purpose' => [
                    'required',
                    'string',
                    'max:100',
                    'regex:/^[a-z0-9_-]+$/',
                ],
                'display_name' => ['nullable', 'string', 'max:255'],
                'duration_seconds' => ['nullable', 'integer', 'min:0'],
                'width' => ['nullable', 'integer', 'min:0'],
                'height' => ['nullable', 'integer', 'min:0'],
                'page_count' => ['nullable', 'integer', 'min:0'],
                'language' => ['nullable', 'string', 'max:20'],
                'visibility' => [
                    'nullable',
                    Rule::in(config('media.visibility', [])),
                ],
                'metadata' => ['nullable', 'array'],
            ]
        );

        return $validator->validate();
    }

    private function validateUsageReference(
        string $ownerType,
        int $ownerId,
        string $usageType,
        array $metadata = []
    ): array {
        $validator = Validator::make(
            [
                'owner_type' => Str::lower(trim($ownerType)),
                'owner_id' => $ownerId,
                'usage_type' => Str::lower(trim($usageType)),
                'metadata' => $metadata,
            ],
            [
                'owner_type' => [
                    'required',
                    Rule::in(config('media.owner_types', [])),
                ],
                'owner_id' => ['required', 'integer', 'min:1'],
                'usage_type' => [
                    'required',
                    Rule::in(config('media.usage_types', [])),
                ],
                'metadata' => ['array'],
            ]
        );

        return $validator->validate();
    }

    public function fileContentIsAllowed(
        string $fileType,
        string $mimeType,
        ?string $extension
    ): bool {
        if ($fileType === 'other') {
            return true;
        }

        // libmagic reports every WebM as video/webm, including audio-only recordings made by browser MediaRecorder.
        if ($fileType === 'audio' && $extension === 'webm' && $mimeType === 'video/webm') {
            return true;
        }

        // Likewise an MP4-container recording (Safari MediaRecorder, saved as .m4a) can be reported as video/mp4.
        if ($fileType === 'audio' && $extension === 'm4a' && $mimeType === 'video/mp4') {
            return true;
        }

        $rules = $this->fileContentRules()[$fileType] ?? null;

        return $rules !== null
            && in_array($mimeType, $rules['mimes'], true)
            && $extension !== null
            && in_array($extension, $rules['extensions'], true);
    }

    private function validateFileContent(
        string $fileType,
        string $mimeType,
        ?string $extension
    ): void {
        $allowed = $this->fileContentRules();

        if ($this->fileContentIsAllowed($fileType, $mimeType, $extension)) {
            return;
        }

        $rules = $allowed[$fileType] ?? null;
        throw ValidationException::withMessages([
            'file' => __('validation.mimes', [
                'attribute' => 'file',
                'values' => implode(', ', $rules['extensions'] ?? []),
            ]),
        ]);
    }

    private function fileContentRules(): array
    {
        return [
            'image' => [
                'mimes' => [
                    'image/jpeg',
                    'image/png',
                    'image/gif',
                    'image/webp',
                    'image/svg+xml',
                ],
                'extensions' => ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg'],
            ],
            'audio' => [
                'mimes' => [
                    'audio/mpeg',
                    'audio/mp3',
                    'audio/wav',
                    'audio/x-wav',
                    'audio/ogg',
                    'audio/webm',
                    'audio/mp4',
                    'audio/x-m4a',
                    'audio/aac',
                    'audio/x-hx-aac-adts',
                ],
                'extensions' => ['mp3', 'wav', 'ogg', 'webm', 'm4a', 'aac'],
            ],
            'video' => [
                'mimes' => [
                    'video/mp4',
                    'video/webm',
                    'video/quicktime',
                    'video/x-msvideo',
                ],
                'extensions' => ['mp4', 'webm', 'mov', 'avi'],
            ],
            'document' => [
                'mimes' => [
                    'application/pdf',
                    'application/msword',
                    'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                    'application/vnd.ms-excel',
                    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    'application/vnd.ms-powerpoint',
                    'application/vnd.openxmlformats-officedocument.presentationml.presentation',
                    'text/plain',
                ],
                'extensions' => [
                    'pdf',
                    'doc',
                    'docx',
                    'xls',
                    'xlsx',
                    'ppt',
                    'pptx',
                    'txt',
                ],
            ],
            'subtitle' => [
                'mimes' => ['text/vtt', 'application/x-subrip', 'text/plain'],
                'extensions' => ['vtt', 'srt', 'txt'],
            ],
            'transcript' => [
                'mimes' => ['text/plain', 'application/json'],
                'extensions' => ['txt', 'json'],
            ],
            'archive' => [
                'mimes' => [
                    'application/zip',
                    'application/x-zip-compressed',
                    'application/x-tar',
                    'application/gzip',
                ],
                'extensions' => ['zip', 'tar', 'gz'],
            ],
        ];
    }

    private function normalizeAttributes(array $attributes): array
    {
        foreach (['module', 'entity_type', 'purpose', 'file_type'] as $field) {
            if (isset($attributes[$field])) {
                $attributes[$field] = Str::lower(trim((string) $attributes[$field]));
            }
        }

        return $attributes;
    }

    private function generateStorageKey(
        int $customerId,
        string $module,
        string $entityType,
        int $entityId,
        string $purpose,
        ?string $extension
    ): string {
        return sprintf(
            'tenants/%d/%s/%s/%d/%s/%s.%s',
            $customerId,
            $module,
            $entityType,
            $entityId,
            $purpose,
            (string) Str::ulid(),
            $extension ?: 'bin'
        );
    }

    private function normalizedExtension(UploadedFile $file): ?string
    {
        $extension = $file->getClientOriginalExtension()
            ?: $file->guessExtension();

        if ($extension === '') {
            return null;
        }

        return Str::lower($extension);
    }

    private function storePrivateObject(
        string $storageDisk,
        string $storageKey,
        UploadedFile $file
    ): void {
        $stream = fopen($file->getRealPath(), 'r');

        try {
            Storage::disk($storageDisk)->put($storageKey, $stream, [
                'visibility' => 'private',
            ]);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    /**
     * The same bytes uploaded again by the same person reuse their Media. Another
     * person's identical file is never handed back: the uploader owns the row
     * (ADR-0021), and a learner's cleanup must never reach staff files.
     */
    private function findDuplicateMediaFile(
        int $customerId,
        string $checksum,
        int $fileSizeBytes,
        string $mimeType,
        int $uploadedBy,
        string $fileType
    ): ?object {
        return DB::table('media_files')
            ->where('customer_id', $customerId)
            ->where('uploaded_by', $uploadedBy)
            ->where('file_type', $fileType)
            ->where('checksum', $checksum)
            ->where('file_size_bytes', $fileSizeBytes)
            ->where('mime_type', $mimeType)
            ->whereNotIn('status', ['deleted', 'failed'])
            ->whereNotExists(fn ($capture) => $capture->selectRaw('1')->from('media_file_usages as capture_usage')
                ->whereColumn('capture_usage.media_file_id', 'media_files.id')->where('capture_usage.customer_id', $customerId)
                ->where('capture_usage.owner_type', CaptureFiles::OWNER_TYPE))
            ->orderBy('id')
            ->first();
    }

    private function assertMediaFileBelongsToTenant(
        int $customerId,
        int $mediaFileId
    ): object {
        $mediaFile = DB::table('media_files')
            ->where('customer_id', $customerId)
            ->where('id', $mediaFileId)
            ->first();

        abort_if(! $mediaFile, 404);

        return $mediaFile;
    }

    private function findUsage(int $customerId, int $usageId): object
    {
        return DB::table('media_file_usages')
            ->where('customer_id', $customerId)
            ->where('id', $usageId)
            ->first();
    }

    private function encodeMetadata(array $metadata): ?string
    {
        if ($metadata === []) {
            return null;
        }

        return json_encode($metadata);
    }

    private function currentTenantUserId(int $customerId): ?int
    {
        $user = auth()->user();

        if (! $user || (int) $user->customer_id !== $customerId) {
            return null;
        }

        return (int) $user->id;
    }

    private function assertUploaderBelongsToTenant(
        int $customerId,
        int $uploadedBy
    ): void {
        $exists = DB::table('users')
            ->where('customer_id', $customerId)
            ->where('id', $uploadedBy)
            ->exists();

        abort_if(! $exists, 404);
    }

    private function customerId(): int
    {
        $customerId = TenantContext::customerId();

        abort_if(! $customerId, 404);

        return $customerId;
    }
}
