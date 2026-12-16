<?php

namespace App\Services\Assessment;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Ngữ liệu tương đương (ADR-0042 D2, D3): a passage may have equivalent passages, the whole passage with its child
 * questions being what changes from one attempt to the next. An equivalent matches its original when their ready
 * children have the same number and the same types in passage order (D2.3); that is worked out, never stored.
 *
 * Equivalent questions of lone questions live in AssessmentQuestionService; this one needs both services, which is
 * why it stands apart.
 */
final class AssessmentPassageVariantService
{
    public function __construct(
        private readonly AssessmentPassageService $passages,
        private readonly AssessmentQuestionService $questions,
        private readonly AssessmentPromptMediaService $media,
    ) {}

    /** Tạo ngữ liệu tương đương (D3.1): a Nháp copy of the passage, its media and every child question, in its group. */
    public function create(int $customerId, User $user, int $originalId): int
    {
        return DB::transaction(function () use ($customerId, $user, $originalId): int {
            $original = $this->lockOriginal($customerId, $user, $originalId);
            if ($this->count($customerId, $originalId) + 1 >= AssessmentPassageService::VARIANT_GROUP_MAX) {
                throw ValidationException::withMessages(['variant' => __('lf.LF_assessment_variant_error_full', ['max' => AssessmentPassageService::VARIANT_GROUP_MAX])]);
            }
            $now = now();
            $copyId = DB::table(AssessmentPassageService::TABLE)->insertGetId(array_merge(array_diff_key((array) $original, ['id' => true]), [
                'status' => 'draft', 'variant_of_id' => $originalId,
                'is_shared' => false, 'shared_by' => null, 'shared_at' => null,
                'created_by' => $user->id, 'updated_by' => $user->id, 'created_at' => $now, 'updated_at' => $now,
            ]));
            $rows = DB::table(AssessmentPromptMediaService::TABLE)->where('customer_id', $customerId)->where('passage_id', $originalId)->orderBy('id')->get();
            foreach ($rows as $row) {
                DB::table(AssessmentPromptMediaService::TABLE)->insert(array_merge(array_diff_key((array) $row, ['id' => true]),
                    ['passage_id' => $copyId, 'created_at' => $now, 'updated_at' => $now]));
            }
            // The copy holds its own place on each file it shows (ADR-0021), as Nhân bản câu does.
            $rows->unique(fn (object $row) => $row->media_file_id.':'.$row->media_role)
                ->each(fn (object $row) => $this->media->attachMediaUsage((int) $row->media_file_id, 'passage', $copyId, AssessmentPromptMediaService::usageTypeOf($row->media_role)));

            $children = DB::table(AssessmentQuestionService::TABLE)->where('customer_id', $customerId)->where('passage_id', $originalId)
                ->orderBy('passage_sort_order')->get();
            foreach ($children as $child) {
                $this->questions->duplicate($customerId, $user, $child, ['passage_id' => $copyId, 'passage_sort_order' => $child->passage_sort_order,
                    'status' => $child->status === 'archived' ? 'draft' : $child->status]);
            }

            return $copyId;
        });
    }

    /**
     * Gắn ngữ liệu có sẵn (D3.2): passages the user may change, with no group of their own and no child in a quiz draft,
     * join the original's group; their own sharing goes (D4.1).
     *
     * @param  list<int>  $ids
     */
    public function attach(int $customerId, User $user, int $originalId, array $ids): int
    {
        return DB::transaction(function () use ($customerId, $user, $originalId, $ids): int {
            $this->lockOriginal($customerId, $user, $originalId);
            $ids = array_values(array_diff(array_unique(array_map('intval', $ids)), [$originalId]));
            abort_if($ids === [], 404);
            $rows = $this->passages->scoped($customerId, $user)->whereIn('id', $ids)->lockForUpdate()->get(['id', 'variant_of_id']);
            abort_if($rows->count() !== count($ids), 404);
            foreach ($rows as $row) {
                $problem = match (true) {
                    $row->variant_of_id !== null, $this->count($customerId, (int) $row->id) > 0 => 'grouped',
                    $this->passages->usageCounts($customerId, (int) $row->id)['quizzes'] > 0 => 'in_quiz',
                    default => null,
                };
                if ($problem !== null) {
                    throw ValidationException::withMessages(['ids' => __('lf.LF_assessment_variant_error_attach_'.$problem, ['id' => $row->id])]);
                }
            }
            if ($this->count($customerId, $originalId) + count($ids) >= AssessmentPassageService::VARIANT_GROUP_MAX) {
                throw ValidationException::withMessages(['ids' => __('lf.LF_assessment_variant_error_full', ['max' => AssessmentPassageService::VARIANT_GROUP_MAX])]);
            }

            DB::table(AssessmentSharing::TABLE)->where('customer_id', $customerId)->whereIn('passage_id', $ids)->delete();
            DB::table(AssessmentPassageService::TABLE)->where('customer_id', $customerId)->whereIn('id', $ids)->update([
                'variant_of_id' => $originalId, 'is_shared' => false, 'shared_by' => null, 'shared_at' => null,
                'updated_by' => $user->id, 'updated_at' => now(),
            ]);

            return count($ids);
        });
    }

    /** Tách khỏi nhóm (D3.3): the equivalent becomes an ordinary passage, Chỉ mình tôi. */
    public function detach(int $customerId, User $user, int $passageId): void
    {
        DB::transaction(function () use ($customerId, $user, $passageId): void {
            $passage = $this->passages->find($customerId, $user, $passageId, true);
            abort_if($passage->variant_of_id === null, 404);
            DB::table(AssessmentPassageService::TABLE)->where('customer_id', $customerId)->where('id', $passageId)
                ->update(['variant_of_id' => null, 'updated_by' => $user->id, 'updated_at' => now()]);
        });
    }

    public function count(int $customerId, int $originalId): int
    {
        return DB::table(AssessmentPassageService::TABLE)->where('customer_id', $customerId)->where('variant_of_id', $originalId)->count();
    }

    /**
     * Khớp (D2.3): the question types of each passage's ready children in passage order.
     *
     * @param  list<int>  $passageIds
     * @return array<int, list<string>> passage id => types
     */
    public function shapes(int $customerId, array $passageIds): array
    {
        $shapes = array_fill_keys($passageIds, []);
        DB::table(AssessmentQuestionService::TABLE)->where('customer_id', $customerId)->whereIn('passage_id', $passageIds ?: [0])
            ->where('status', 'published')->orderBy('passage_sort_order')->get(['passage_id', 'question_type'])
            ->each(function (object $child) use (&$shapes): void {
                $shapes[(int) $child->passage_id][] = $child->question_type;
            });

        return $shapes;
    }

    /**
     * Why an equivalent does not match its original (D2.3), from their shapes(): the original has no ready child, the
     * counts differ, or the first child whose type differs; null when they match.
     *
     * @param  list<string>  $original
     * @param  list<string>  $equivalent
     */
    public static function mismatch(array $original, array $equivalent): ?string
    {
        if ($original === []) {
            return __('lf.LF_assessment_variant_mismatch_empty');
        }
        if (count($original) !== count($equivalent)) {
            return __('lf.LF_assessment_variant_mismatch_count', ['expected' => count($original), 'actual' => count($equivalent)]);
        }
        foreach ($original as $i => $type) {
            if ($equivalent[$i] !== $type) {
                return __('lf.LF_assessment_variant_mismatch_type', ['number' => $i + 1,
                    'actual' => __('lf.LF_assessment_question_type_'.$equivalent[$i]), 'expected' => __('lf.LF_assessment_question_type_'.$type)]);
            }
        }

        return null;
    }

    /** Whether an equivalent matches its original (D2.3). */
    public function matches(int $customerId, int $originalId, int $variantId): bool
    {
        $shapes = $this->shapes($customerId, [$originalId, $variantId]);

        return $shapes[$originalId] !== [] && $shapes[$originalId] === $shapes[$variantId];
    }

    /** The equivalents of an original, oldest first. */
    public function variants(int $customerId, int $originalId): Collection
    {
        return DB::table(AssessmentPassageService::TABLE)->where('customer_id', $customerId)->where('variant_of_id', $originalId)
            ->orderBy('id')->get();
    }

    private function lockOriginal(int $customerId, User $user, int $originalId): object
    {
        $original = $this->passages->scoped($customerId, $user)->where('id', $originalId)->whereNull('variant_of_id')->lockForUpdate()->first();
        abort_if(! $original, 404);

        return $original;
    }
}
