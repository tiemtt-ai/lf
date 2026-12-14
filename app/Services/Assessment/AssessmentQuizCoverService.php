<?php

namespace App\Services\Assessment;

use App\Models\User;
use App\Services\MediaService;
use App\Services\MediaShareService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Ảnh bìa của đề (ADR-0036 Amendment 1.24, D3.1): at most one image per quiz, held by a media_file_usages row
 * `assessment_quiz` / `cover_image`. Presentation only, like the category: not frozen into a version, so a change shows
 * to learners at once and leaves nothing to publish. Media Domain owns the file; removing the cover or the quiz only
 * detaches the usage.
 */
final class AssessmentQuizCoverService
{
    public const OWNER_TYPE = 'assessment_quiz';

    public const USAGE_TYPE = 'cover_image';

    public function __construct(
        private readonly MediaService $media,
        private readonly MediaShareService $shares,
        private readonly AssessmentPromptMediaService $promptMedia,
    ) {}

    /** The quiz's cover: its media_files row, whatever its status, or null. */
    public function current(int $customerId, int $quizId): ?object
    {
        return $this->query($customerId, [$quizId])->first();
    }

    /**
     * Signed addresses of the ready covers of these quizzes, for learner cards: a cover still processing or failed has
     * no address and the card keeps its icon.
     *
     * @param  list<int>  $quizIds
     * @return array<int, string> quiz id => url
     */
    public function urls(int $customerId, array $quizIds): array
    {
        if ($quizIds === []) {
            return [];
        }
        $urls = [];
        foreach ($this->query($customerId, $quizIds)->where('mf.status', 'ready')->get() as $media) {
            $urls[(int) $media->quiz_id] = $this->media->generateSignedUrl((int) $media->id);
        }

        return $urls;
    }

    /**
     * A Media picked from the library, checked before the quiz is saved so a bad pick saves nothing: a ready image of the
     * tenant the user may use. An uploaded file in the same form wins over the pick.
     */
    public function libraryChoice(int $customerId, User $user, mixed $picked, ?UploadedFile $file): ?int
    {
        $mediaId = (int) $picked;
        if ($mediaId <= 0 || $file) {
            return null;
        }
        if (! $this->promptMedia->usable($customerId, $user, $mediaId, 'image')) {
            throw ValidationException::withMessages(['cover_image_file' => __('lf.LF_assessment_media_pick_invalid')]);
        }

        return $mediaId;
    }

    /**
     * Applies the form after the quiz is saved (storage writes cannot be rolled back with the database). A new file is
     * uploaded and checked before the current cover is detached, so a rejected file keeps it.
     */
    public function sync(int $customerId, User $user, int $quizId, ?UploadedFile $file, ?int $libraryId, bool $remove, string $title): void
    {
        if (! $file && ! $libraryId) {
            if ($remove) {
                $this->detach($customerId, $quizId);
            }

            return;
        }

        $mediaFileId = $libraryId ?? (int) $this->media->upload($file, [
            'file_type' => 'image',
            'module' => 'assessment',
            'entity_type' => 'quizzes',
            'entity_id' => $quizId,
            'purpose' => self::USAGE_TYPE,
            'display_name' => $title.' — '.__('lf.LF_assessment_quiz_cover'),
        ], (int) $user->id)->id;

        DB::transaction(function () use ($customerId, $user, $quizId, $mediaFileId, $libraryId): void {
            if ($libraryId) {
                // Checked before saving; again under the share lock so a revocation committed meanwhile is seen (ADR-0041).
                $locked = $this->shares->lockForAttach($customerId, $mediaFileId, $user);
                if (! $locked || $locked->file_type !== 'image' || $locked->status !== 'ready') {
                    throw ValidationException::withMessages(['cover_image_file' => __('lf.LF_assessment_media_pick_invalid')]);
                }
            }
            $this->detach($customerId, $quizId, $mediaFileId);
            $this->media->attachUsage($mediaFileId, self::OWNER_TYPE, $quizId, self::USAGE_TYPE);
        });
    }

    /** Releases the quiz's cover (all of it, or every file but $keep). The file stays in the Media library. */
    public function detach(int $customerId, int $quizId, ?int $keep = null): void
    {
        $ids = DB::table('media_file_usages')->where('customer_id', $customerId)->where('owner_type', self::OWNER_TYPE)
            ->where('owner_id', $quizId)->where('usage_type', self::USAGE_TYPE)->where('status', 'active')
            ->when($keep !== null, fn ($query) => $query->where('media_file_id', '<>', $keep))
            ->pluck('media_file_id');
        foreach ($ids as $mediaFileId) {
            $this->media->detachUsage((int) $mediaFileId, self::OWNER_TYPE, $quizId, self::USAGE_TYPE);
        }
    }

    /** Nhân bản đề (D3.1 point 5): the copy shows the same cover when the copier may use that Media; otherwise none. */
    public function copy(int $customerId, User $user, int $fromQuizId, int $toQuizId): void
    {
        $cover = $this->current($customerId, $fromQuizId);
        if ($cover !== null && $this->promptMedia->usable($customerId, $user, (int) $cover->id, 'image')) {
            $this->media->attachUsage((int) $cover->id, self::OWNER_TYPE, $toQuizId, self::USAGE_TYPE);
        }
    }

    /** @param  list<int>  $quizIds */
    private function query(int $customerId, array $quizIds)
    {
        return DB::table('media_file_usages as u')
            ->join('media_files as mf', function ($join): void {
                $join->on('mf.id', '=', 'u.media_file_id')->on('mf.customer_id', '=', 'u.customer_id');
            })
            ->where('u.customer_id', $customerId)
            ->where('u.owner_type', self::OWNER_TYPE)
            ->whereIn('u.owner_id', $quizIds)
            ->where('u.usage_type', self::USAGE_TYPE)
            ->where('u.status', 'active')
            ->orderByDesc('u.updated_at')
            ->select(['mf.*', 'u.owner_id as quiz_id']);
    }
}
