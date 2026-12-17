<?php

namespace App\Services\Assessment;

use App\Models\User;
use App\Services\MediaService;
use App\Services\MediaShareService;
use App\Services\UserAvatarService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Prompt media of a question or a passage (core_assessment_question_media, ADR-0025 D4). Media Domain owns the file;
 * this keeps one row per slot and the matching media_file_usages row (owner `assessment_question` or
 * `assessment_passage`). A slot is a role at a position: a question has five prompt image slots shown in order under
 * the prompt (ADR-0036 D7) and one prompt audio; a passage five images (Amendment 1.6), one audio and one video. Each slot is uploaded
 * in the form or picked from the Media library (ADR-0021: a teacher only their own or shared Media).
 *
 * A question can show one file in several places (two slots, a slot and a choice image). Its usage is one row per
 * file and usage type, so it is released only when no place of the owner shows the file any more.
 */
final class AssessmentPromptMediaService
{
    public const TABLE = 'core_assessment_question_media';

    /** Prompt images of a question (D7.5). */
    public const QUESTION_IMAGES = 5;

    /**
     * kind => owner column, media owner type, upload entity, slot => [media_role, sort_order, file_type, usage_type].
     * A slot key is also the form field prefix (`prompt_image_2_file`, `remove_prompt_image_2`, …).
     */
    private const KINDS = [
        'question' => [
            'column' => 'question_id',
            'owner_type' => 'assessment_question',
            'entity' => 'questions',
            'slots' => [
                'prompt_image' => ['prompt_image', 1, 'image', 'image'],
                'prompt_image_2' => ['prompt_image', 2, 'image', 'image'],
                'prompt_image_3' => ['prompt_image', 3, 'image', 'image'],
                'prompt_image_4' => ['prompt_image', 4, 'image', 'image'],
                'prompt_image_5' => ['prompt_image', 5, 'image', 'image'],
                'prompt_audio' => ['prompt_audio', 1, 'audio', 'audio'],
            ],
        ],
        'passage' => [
            'column' => 'passage_id',
            'owner_type' => 'assessment_passage',
            'entity' => 'passages',
            'slots' => [
                'prompt_image' => ['prompt_image', 1, 'image', 'image'],
                'prompt_image_2' => ['prompt_image', 2, 'image', 'image'],
                'prompt_image_3' => ['prompt_image', 3, 'image', 'image'],
                'prompt_image_4' => ['prompt_image', 4, 'image', 'image'],
                'prompt_image_5' => ['prompt_image', 5, 'image', 'image'],
                'prompt_audio' => ['prompt_audio', 1, 'audio', 'audio'],
                'prompt_video' => ['prompt_video', 1, 'video', 'video'],
            ],
        ],
    ];

    public function __construct(
        private readonly MediaService $media,
        private readonly MediaShareService $shares,
    ) {}

    /** @return list<string> slot keys, in the order the form shows them */
    public static function roles(string $kind): array
    {
        return array_keys(self::KINDS[$kind]['slots']);
    }

    /**
     * The numbers ([[image:n]], D7.11) of the image slots that hold a saved image: image n is the n-th image slot.
     *
     * @param  array<string, mixed>  $saved  slot => saved media or null
     * @return list<int>
     */
    public static function filledImageNumbers(string $kind, array $saved): array
    {
        $images = array_values(array_filter(self::roles($kind), fn (string $slot): bool => self::fileType($kind, $slot) === 'image'));

        return array_values(array_map(fn (int $i): int => $i + 1,
            array_keys(array_filter($images, fn (string $slot): bool => ($saved[$slot] ?? null) !== null))));
    }

    /** The file type a slot takes: image, audio or video. */
    public static function fileType(string $kind, string $slot): string
    {
        return self::KINDS[$kind]['slots'][$slot][2];
    }

    /**
     * Media picked from the library, checked before anything is saved: a ready Media of the tenant with the role's file
     * type that the user may use (an admin: any; a teacher: their own or one shared with them). A role that also has an
     * uploaded file ignores the pick.
     *
     * @param  array<string, mixed>  $picked  slot => media_file_id from the form
     * @param  array<string, UploadedFile|null>  $files  slot => uploaded file
     * @return array<string, int> slot => media_file_id
     */
    public function libraryChoices(string $kind, int $customerId, User $user, array $picked, array $files = []): array
    {
        $choices = [];

        foreach (self::KINDS[$kind]['slots'] as $role => [, , $fileType]) {
            $mediaId = (int) ($picked[$role] ?? 0);

            if ($mediaId <= 0 || ($files[$role] ?? null)) {
                continue;
            }

            if (! $this->usable($customerId, $user, $mediaId, $fileType)) {
                throw ValidationException::withMessages([$role.'_file' => __('lf.LF_assessment_media_pick_invalid')]);
            }

            $choices[$role] = $mediaId;
        }

        return $choices;
    }

    /**
     * A ready Media of the tenant with this file type that the user may use (an admin: any; a teacher: their own or one
     * shared with them).
     */
    public function usable(int $customerId, User $user, int $mediaId, string $fileType): bool
    {
        return DB::table('media_files')->where('customer_id', $customerId)->where('id', $mediaId)
            ->where('file_type', $fileType)->where('status', 'ready')->exists()
            && ! UserAvatarService::isAvatar($customerId, $mediaId)
            && ($user->role !== 'teacher'
                || $this->shares->visibleToTeacher($customerId, (int) $user->id)->where('media_files.id', $mediaId)->exists());
    }

    /**
     * Before saving: every image the text places (`[[image:n]]`, ADR-0036 D7.11) must be there once the form is applied
     * — saved and not removed, or uploaded or picked now (Amendment 1.6, point 2).
     *
     * @param  array<string, UploadedFile|null>  $files  slot => uploaded file
     * @param  array<string, bool>  $remove  slot => remove the saved one
     * @param  array<string, int>  $library  slot => media_file_id checked by libraryChoices()
     */
    public function assertPlacedImages(string $kind, int $customerId, ?int $ownerId, string $field, ?string $text, string $format, array $files, array $remove, array $library): void
    {
        $placed = AssessmentMarkup::placed($text, $format);
        if ($placed === []) {
            return;
        }
        $saved = $ownerId === null ? collect() : $this->forOwner($kind, $customerId, $ownerId);
        $present = [];
        foreach (self::KINDS[$kind]['slots'] as $slot => [$mediaRole, $sortOrder]) {
            if ($mediaRole === 'prompt_image' && (($files[$slot] ?? null) || ($library[$slot] ?? null) || ($saved->has($slot) && ! ($remove[$slot] ?? false)))) {
                $present[] = $sortOrder;
            }
        }
        $missing = array_values(array_diff($placed, $present));
        if ($missing !== []) {
            throw ValidationException::withMessages([$field => __('lf.LF_assessment_markup_image_missing', ['number' => implode(', ', $missing)])]);
        }
    }

    /**
     * Applies the form: a new file or a Media picked from the library replaces the slot's current media (the new file is
     * uploaded first, so a rejected one leaves the current media in place), a removal mark only detaches it.
     *
     * @param  array<string, UploadedFile|null>  $files  slot => uploaded file
     * @param  array<string, bool>  $remove  slot => remove the saved one
     * @param  array<string, int>  $library  slot => media_file_id checked by libraryChoices()
     */
    public function sync(string $kind, int $customerId, int $userId, int $ownerId, array $files, array $remove, string $displayName, array $library = []): void
    {
        $config = self::KINDS[$kind];

        foreach ($config['slots'] as $role => [$mediaRole, $sortOrder, $fileType, $usageType]) {
            $file = $files[$role] ?? null;
            $libraryId = $file ? null : ($library[$role] ?? null);

            if (! $file && ! $libraryId && ! ($remove[$role] ?? false)) {
                continue;
            }

            if (! $file && ! $libraryId) {
                $this->detachRole($kind, $customerId, $ownerId, $role);

                continue;
            }

            // Upload (and validate) the new file before the current one is detached: a rejected file keeps the saved media.
            $mediaFileId = $libraryId ?? (int) $this->media->upload($file, [
                'file_type' => $fileType,
                'module' => 'assessment',
                'entity_type' => $config['entity'],
                'entity_id' => $ownerId,
                'purpose' => $mediaRole,
                // Images are told apart by their number in the text ("… — Ảnh 2"), as choice images by their letter.
                'display_name' => $fileType === 'image' ? $displayName.' — '.__('lf.LF_assessment_markup_image_alt', ['number' => $sortOrder]) : $displayName,
            ], $userId)->id;

            DB::transaction(function () use ($kind, $config, $customerId, $userId, $ownerId, $role, $mediaRole, $sortOrder, $fileType, $usageType, $mediaFileId, $libraryId): void {
                if ($libraryId) {
                    // The pick was checked before saving; check it again under the share lock so a revocation committed
                    // meanwhile is seen and the new use cannot slip past it (ADR-0021 D7).
                    $actor = User::query()->where('customer_id', $customerId)->find($userId);
                    $locked = $actor ? $this->shares->lockForAttach($customerId, (int) $mediaFileId, $actor) : null;
                    if (! $locked || $locked->file_type !== $fileType || $locked->status !== 'ready') {
                        throw ValidationException::withMessages([$role.'_file' => __('lf.LF_assessment_media_pick_invalid')]);
                    }
                }
                // One file shows once per role: the same picture in two image slots would only repeat itself.
                $elsewhere = DB::table(self::TABLE)->where('customer_id', $customerId)->where($config['column'], $ownerId)
                    ->where('media_role', $mediaRole)->where('sort_order', '<>', $sortOrder)->where('media_file_id', $mediaFileId)->exists();
                if ($elsewhere) {
                    throw ValidationException::withMessages([$role.'_file' => __('lf.LF_assessment_media_duplicate')]);
                }
                $this->detachRole($kind, $customerId, $ownerId, $role);
                $this->media->attachUsage($mediaFileId, $config['owner_type'], $ownerId, $usageType);
                DB::table(self::TABLE)->insert([
                    'customer_id' => $customerId,
                    $config['column'] => $ownerId,
                    'media_file_id' => $mediaFileId,
                    'media_role' => $mediaRole,
                    'sort_order' => $sortOrder,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            });
        }
    }

    /**
     * Before an owner is deleted: its media rows and choice images cascade, but every usage must be released
     * explicitly.
     */
    public function detachAll(string $kind, int $customerId, int $ownerId): void
    {
        $config = self::KINDS[$kind];
        $usages = DB::table(self::TABLE)->where('customer_id', $customerId)->where($config['column'], $ownerId)
            ->get(['media_file_id', 'media_role'])
            ->map(fn (object $row) => [(int) $row->media_file_id, self::usageTypeOf($row->media_role)]);
        if ($kind === 'question') {
            $usages = $usages->merge(DB::table('core_assessment_question_options')->where('customer_id', $customerId)
                ->where('question_id', $ownerId)->whereNotNull('media_file_id')->pluck('media_file_id')
                ->map(fn ($id) => [(int) $id, 'image']));
        }

        DB::table(self::TABLE)->where('customer_id', $customerId)->where($config['column'], $ownerId)->delete();
        foreach ($usages->unique(fn (array $usage) => $usage[0].':'.$usage[1]) as [$mediaId, $usageType]) {
            $this->media->detachUsage($mediaId, $config['owner_type'], $ownerId, $usageType);
        }
    }

    /** Holds an extra place of the owner on a file (a choice image of a question). */
    public function attachMediaUsage(int $mediaFileId, string $kind, int $ownerId, string $usageType): void
    {
        $this->media->attachUsage($mediaFileId, self::KINDS[$kind]['owner_type'], $ownerId, $usageType);
    }

    /** Releases the owner's usage of a file once no slot and no choice of the owner shows it any more. */
    public function releaseMediaUsage(int $customerId, string $kind, int $ownerId, int $mediaFileId, string $usageType): void
    {
        $config = self::KINDS[$kind];
        $roles = collect($config['slots'])->filter(fn (array $slot) => $slot[3] === $usageType)->map(fn (array $slot) => $slot[0])->unique();
        $stillShown = DB::table(self::TABLE)->where('customer_id', $customerId)->where($config['column'], $ownerId)
            ->whereIn('media_role', $roles)->where('media_file_id', $mediaFileId)->exists()
            || ($kind === 'question' && $usageType === 'image' && DB::table('core_assessment_question_options')
                ->where('customer_id', $customerId)->where('question_id', $ownerId)->where('media_file_id', $mediaFileId)->exists());

        if (! $stillShown) {
            $this->media->detachUsage($mediaFileId, $config['owner_type'], $ownerId, $usageType);
        }
    }

    /** @return Collection<string, object> slot => media_files row (with media_role and sort_order) */
    public function forOwner(string $kind, int $customerId, int $ownerId): Collection
    {
        $slots = collect(self::KINDS[$kind]['slots'])->mapWithKeys(fn (array $slot, string $key) => [$slot[0].':'.$slot[1] => $key]);

        return DB::table(self::TABLE.' as qm')
            ->join('media_files as mf', function ($join): void {
                $join->on('mf.id', '=', 'qm.media_file_id')->on('mf.customer_id', '=', 'qm.customer_id');
            })
            ->where('qm.customer_id', $customerId)
            ->where('qm.'.self::KINDS[$kind]['column'], $ownerId)
            ->get(['mf.*', 'qm.media_role', 'qm.sort_order'])
            ->filter(fn (object $row) => $slots->has($row->media_role.':'.$row->sort_order))
            ->keyBy(fn (object $row) => $slots->get($row->media_role.':'.$row->sort_order));
    }

    public static function usageTypeOf(string $mediaRole): string
    {
        return match ($mediaRole) {
            'prompt_image' => 'image',
            'prompt_audio' => 'audio',
            'prompt_video' => 'video',
            default => 'attachment',
        };
    }

    private function detachRole(string $kind, int $customerId, int $ownerId, string $slot): void
    {
        $config = self::KINDS[$kind];
        [$mediaRole, $sortOrder, , $usageType] = $config['slots'][$slot];
        $rows = DB::table(self::TABLE)->where('customer_id', $customerId)->where($config['column'], $ownerId)
            ->where('media_role', $mediaRole)->where('sort_order', $sortOrder)->get(['id', 'media_file_id']);

        foreach ($rows as $row) {
            DB::transaction(function () use ($kind, $customerId, $ownerId, $usageType, $row): void {
                DB::table(self::TABLE)->where('customer_id', $customerId)->where('id', $row->id)->delete();
                $this->releaseMediaUsage($customerId, $kind, $ownerId, (int) $row->media_file_id, $usageType);
            });
        }
    }
}
