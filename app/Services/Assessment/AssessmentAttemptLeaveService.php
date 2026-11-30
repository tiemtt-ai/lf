<?php

namespace App\Services\Assessment;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Rời trang khi đang làm Đề thi (ADR-0036 Amendment 1.2, D10.7): when an exam's take page is hidden or loses focus,
 * and when the student is back. Server times only; at most one open leave and MAX_LEAVES leaves per attempt; a leave
 * under MIN_SECONDS does not count. A sign for the teacher, never a block: nothing is submitted.
 */
class AssessmentAttemptLeaveService
{
    public const TABLE = 'core_assessment_attempt_leaves';

    public const MAX_LEAVES = 100;

    public const MIN_SECONDS = 2;

    /** Records that the take page was left. Ignored for a closed attempt, a mode other than Đề thi, or past the cap. */
    public function leave(int $customerId, int $attemptId): void
    {
        DB::transaction(function () use ($customerId, $attemptId): void {
            $attempt = $this->lockExam($customerId, $attemptId);
            if (! $attempt) {
                return;
            }
            $rows = DB::table(self::TABLE)->where('customer_id', $customerId)->where('attempt_id', $attemptId);
            if ((clone $rows)->whereNull('returned_at')->exists() || (clone $rows)->count() >= self::MAX_LEAVES) {
                return;
            }
            $now = now();
            DB::table(self::TABLE)->insert([
                'customer_id' => $customerId,
                'attempt_id' => $attemptId,
                'left_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        });
    }

    /**
     * Ends the open leave, if any: the page is shown again, or opened again after it was closed. Returns how many
     * leaves the attempt now has when this call ended one, so the page reminds the student; null otherwise.
     */
    public function back(int $customerId, int $attemptId): ?int
    {
        return DB::transaction(function () use ($customerId, $attemptId): ?int {
            if (! $this->lockExam($customerId, $attemptId)) {
                return null;
            }
            $open = DB::table(self::TABLE)->where('customer_id', $customerId)->where('attempt_id', $attemptId)->whereNull('returned_at')->first();
            if (! $open) {
                return null;
            }
            $now = now();
            if ($now->getTimestamp() - strtotime((string) $open->left_at) < self::MIN_SECONDS) {
                DB::table(self::TABLE)->where('id', $open->id)->delete();

                return null;
            }
            DB::table(self::TABLE)->where('id', $open->id)->update(['returned_at' => $now, 'updated_at' => $now]);

            return DB::table(self::TABLE)->where('customer_id', $customerId)->where('attempt_id', $attemptId)->count();
        });
    }

    /** An attempt ending while the student is away ends the leave too (never before it began). Inside the submit transaction. */
    public function closeOpen(int $customerId, int $attemptId, Carbon $at): void
    {
        $open = DB::table(self::TABLE)->where('customer_id', $customerId)->where('attempt_id', $attemptId)->whereNull('returned_at')->first();
        if (! $open) {
            return;
        }
        $returned = $at->copy()->setTimestamp(max($at->getTimestamp(), strtotime((string) $open->left_at)));
        DB::table(self::TABLE)->where('id', $open->id)->update(['returned_at' => $returned, 'updated_at' => now()]);
    }

    /**
     * The leaves of the given attempts, for the grading page: count, total seconds and each leave (an open one runs to
     * now), keyed by attempt id; attempts without any are left out.
     *
     * @param  iterable<int>  $attemptIds
     * @return Collection<int, object{count: int, seconds: int, leaves: Collection<int, object>}>
     */
    public function summaries(int $customerId, iterable $attemptIds): Collection
    {
        $now = now()->getTimestamp();

        return DB::table(self::TABLE)->where('customer_id', $customerId)->whereIn('attempt_id', collect($attemptIds)->all())
            ->orderBy('left_at')->orderBy('id')->get(['attempt_id', 'left_at', 'returned_at'])
            ->map(function (object $row) use ($now): object {
                $row->seconds = max(0, ($row->returned_at ? strtotime((string) $row->returned_at) : $now) - strtotime((string) $row->left_at));

                return $row;
            })
            ->groupBy('attempt_id')
            ->map(fn (Collection $leaves) => (object) ['count' => $leaves->count(), 'seconds' => (int) $leaves->sum('seconds'), 'leaves' => $leaves->values()]);
    }

    /** The open attempt of a Đề thi paper, locked; null when the attempt is closed, of another mode or a composite. */
    private function lockExam(int $customerId, int $attemptId): ?object
    {
        // Only the attempt row is locked: the version is shared by every student of the exam.
        $attempt = DB::table(AssessmentAttemptService::TABLE)->where('customer_id', $customerId)->where('id', $attemptId)
            ->lockForUpdate()->first(['id', 'status', 'quiz_version_id']);
        if (! $attempt || $attempt->status !== 'in_progress') {
            return null;
        }
        $version = DB::table(AssessmentQuizService::VERSIONS_TABLE)->where('customer_id', $customerId)->where('id', $attempt->quiz_version_id)
            ->first(['assessment_type', 'question_count']);

        // A Bài thi tổ hợp has no paper of its own (no questions): its stage attempts are watched instead.
        return $version && $version->assessment_type === 'exam' && (int) $version->question_count > 0 ? $attempt : null;
    }

    public static function isWatched(object $version): bool
    {
        return $version->assessment_type === 'exam';
    }
}
