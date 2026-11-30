<?php

namespace App\Services\Assessment;

use App\Models\User;
use App\Services\Notifications\NotificationService;
use App\Support\Notifications\NotificationTypes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Nhắc Lượt giao (ADR-0037 D4, đợt 3C-2 of ADR-0036): "Bài đã mở" at the opening time, "Sắp hết hạn" 24 hours before
 * the due time, and "Giáo viên nhắc" when a teacher presses it. Recipients are the students who can take the
 * assignment at that moment; sending creates no registration. `open_notified_at` / `due_notified_at` mark an
 * assignment as handled, sent or skipped, so the scheduled task does not scan it again.
 */
final class AssessmentAssignmentNotifier
{
    public const DUE_SOON_HOURS = 24;

    /** A missed "Bài đã mở" without a due time is still sent within this many hours of its opening (D4.5). */
    public const CATCH_UP_HOURS = 24;

    /** One "Nhắc" per assignment within this many hours (D4.3). */
    public const REMIND_EVERY_HOURS = 12;

    private const TABLE = AssessmentAssignmentService::TABLE;

    public function __construct(
        private readonly AssessmentAssignmentService $assignments,
        private readonly AssessmentRegistrationService $registrations,
        private readonly NotificationService $notifications,
    ) {}

    /** Sends every "Bài đã mở" and "Sắp hết hạn" whose time has come, of every tenant. Returns how many rows were sent. */
    public function run(?Carbon $now = null): int
    {
        $now ??= now();
        $sent = 0;
        $opened = DB::table(self::TABLE)->where('status', 'active')->whereNull('open_notified_at')->where('opens_at', '<=', $now)
            ->orderBy('opens_at')->pluck('id');
        foreach ($opened as $id) {
            $sent += $this->safely((int) $id, fn () => $this->notifyOpened((int) $id, $now));
        }
        $dueSoon = DB::table(self::TABLE)->where('status', 'active')->whereNull('due_notified_at')->whereNotNull('due_at')
            ->where('due_at', '<=', $now->copy()->addHours(self::DUE_SOON_HOURS))->orderBy('due_at')->pluck('id');
        foreach ($dueSoon as $id) {
            $sent += $this->safely((int) $id, fn () => $this->notifyDueSoon((int) $id, $now));
        }

        return $sent;
    }

    /**
     * What the "Nhắc học viên chưa nộp" button shows: who would get it, when it was last pressed, and why it is off.
     *
     * @return array{pending: int, last_at: Carbon|null, last_by: string|null, issue: string|null, next_at: Carbon|null}
     */
    public function reminderState(int $customerId, object $assignment): array
    {
        $last = $this->lastReminder($customerId, (int) $assignment->id);
        $pending = $assignment->status === 'active' ? count($this->recipients($customerId, $assignment, true)) : 0;
        $issue = $this->remindIssue($assignment, $last, $pending);

        return [
            'pending' => $pending,
            'last_at' => $last?->at,
            'last_by' => $last?->actor,
            'issue' => $issue,
            'next_at' => $issue === 'too_soon' ? $last->at->copy()->addHours(self::REMIND_EVERY_HOURS) : null,
        ];
    }

    /** Giáo viên nhắc (D4.3): the students who have not submitted, at most once per REMIND_EVERY_HOURS. Returns how many. */
    public function remind(int $customerId, User $user, int $id): int
    {
        return DB::transaction(function () use ($customerId, $user, $id): int {
            $assignment = $this->assignments->find($customerId, $user, $id, true);
            $recipients = $assignment->status === 'active' ? $this->recipients($customerId, $assignment, true) : [];
            $last = $this->lastReminder($customerId, $id);
            $issue = $this->remindIssue($assignment, $last, count($recipients));
            if ($issue !== null) {
                throw ValidationException::withMessages(['remind' => __('lf.LF_assessment_assignment_remind_issue_'.$issue, [
                    'time' => $last?->at->copy()->addHours(self::REMIND_EVERY_HOURS)->format('H:i d/m/Y'),
                ])]);
            }

            $this->notifications->send($customerId, NotificationTypes::ASSIGNMENT_REMINDER, $recipients,
                $this->data($customerId, $assignment) + ['actor' => $user->name],
                NotificationTypes::SUBJECT_ASSIGNMENT, $id, (int) $user->id);

            return count($recipients);
        });
    }

    private function notifyOpened(int $id, Carbon $now): int
    {
        return DB::transaction(function () use ($id, $now): int {
            $assignment = DB::table(self::TABLE)->where('id', $id)->where('status', 'active')->whereNull('open_notified_at')->lockForUpdate()->first();
            if (! $assignment) {
                return 0;
            }
            $customerId = (int) $assignment->customer_id;
            $opensAt = Carbon::parse($assignment->opens_at);
            $dueAt = $assignment->due_at ? Carbon::parse($assignment->due_at) : null;
            if ($opensAt->gt($now)) {
                return 0;
            }
            $missed = $dueAt !== null ? $dueAt->lte($now) : $opensAt->copy()->addHours(self::CATCH_UP_HOURS)->lte($now);
            $sent = $missed ? 0 : $this->notifications->send($customerId, NotificationTypes::ASSIGNMENT_OPENED,
                $this->recipients($customerId, $assignment, false), $this->data($customerId, $assignment),
                NotificationTypes::SUBJECT_ASSIGNMENT, $id, null, 'asm_open:'.$id.':'.$opensAt->format('Y-m-d H:i'));
            DB::table(self::TABLE)->where('id', $id)->update(['open_notified_at' => $now]);

            return $sent;
        });
    }

    private function notifyDueSoon(int $id, Carbon $now): int
    {
        return DB::transaction(function () use ($id, $now): int {
            $assignment = DB::table(self::TABLE)->where('id', $id)->where('status', 'active')->whereNull('due_notified_at')
                ->whereNotNull('due_at')->lockForUpdate()->first();
            if (! $assignment) {
                return 0;
            }
            $customerId = (int) $assignment->customer_id;
            $opensAt = Carbon::parse($assignment->opens_at);
            $dueAt = Carbon::parse($assignment->due_at);
            if ($dueAt->copy()->subHours(self::DUE_SOON_HOURS)->gt($now)) {
                return 0;
            }
            // Past its due time, or due within 24 hours of opening ("Bài đã mở" already gave the due time): nothing.
            $skip = $dueAt->lte($now) || $opensAt->diffInMinutes($dueAt) <= self::DUE_SOON_HOURS * 60;
            $sent = $skip ? 0 : $this->notifications->send($customerId, NotificationTypes::ASSIGNMENT_DUE_SOON,
                $this->recipients($customerId, $assignment, true), $this->data($customerId, $assignment),
                NotificationTypes::SUBJECT_ASSIGNMENT, $id, null, 'asm_due:'.$id.':'.$dueAt->format('Y-m-d H:i'));
            DB::table(self::TABLE)->where('id', $id)->update(['due_notified_at' => $now]);

            return $sent;
        });
    }

    /**
     * The students who can take the assignment now (D4): a class's active members who are active students, or the
     * active registrations of a hand-picked one; with $pendingOnly, those without a submitted attempt of it.
     *
     * @return list<int>
     */
    private function recipients(int $customerId, object $assignment, bool $pendingOnly): array
    {
        $ids = $assignment->target_type === 'cohort'
            ? $this->assignments->members($customerId, (int) $assignment->cohort_id)
            : $this->registrations->students($customerId)
                ->whereIn('id', fn ($query) => $query->select('student_id')->from(AssessmentRegistrationService::TABLE)
                    ->where('customer_id', $customerId)->where('assignment_id', $assignment->id)->where('status', 'active'))
                ->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
        if (! $pendingOnly || $ids === []) {
            return $ids;
        }
        $submitted = DB::table(AssessmentRegistrationService::TABLE.' as r')
            ->join(AssessmentAttemptService::TABLE.' as a', function ($join): void {
                $join->on('a.quiz_registration_id', '=', 'r.id')->on('a.customer_id', '=', 'r.customer_id');
            })
            ->where('r.customer_id', $customerId)->where('r.assignment_id', $assignment->id)->whereNotNull('a.submitted_at')
            ->distinct()->pluck('r.student_id')->map(fn ($id) => (int) $id)->all();

        return array_values(array_diff($ids, $submitted));
    }

    /** @return array{quiz: string, mode: string, due_at: string|null} kept as they are now (D2.3) */
    private function data(int $customerId, object $assignment): array
    {
        $version = $this->assignments->version($customerId, $assignment);

        return [
            'quiz' => (string) $version->title,
            'mode' => (string) $version->assessment_type,
            'due_at' => $assignment->due_at ? Carbon::parse($assignment->due_at)->toIso8601String() : null,
        ];
    }

    /** @return object{at: Carbon, actor: string|null}|null */
    private function lastReminder(int $customerId, int $id): ?object
    {
        $row = DB::table(NotificationService::TABLE.' as n')->leftJoin('users as u', 'u.id', '=', 'n.actor_id')
            ->where('n.customer_id', $customerId)->where('n.subject_type', NotificationTypes::SUBJECT_ASSIGNMENT)
            ->where('n.subject_id', $id)->where('n.type', NotificationTypes::ASSIGNMENT_REMINDER)
            ->orderByDesc('n.created_at')->orderByDesc('n.id')->first(['n.created_at', 'u.name']);

        return $row ? (object) ['at' => Carbon::parse($row->created_at), 'actor' => $row->name] : null;
    }

    /** Why "Nhắc" is off now, or null: cancelled, not open yet, closed, pressed within 12 hours, nobody left. */
    private function remindIssue(object $assignment, ?object $last, int $pending): ?string
    {
        $now = now();
        $dueAt = $assignment->due_at ? Carbon::parse($assignment->due_at) : null;
        $closed = $dueAt !== null && $now->gte($dueAt) && ($assignment->lock_after_due
            || $this->assignments->version((int) $assignment->customer_id, $assignment)->assessment_type === 'exam');

        return match (true) {
            $assignment->status !== 'active' => 'cancelled',
            $now->lt(Carbon::parse($assignment->opens_at)) => 'not_open',
            $closed => 'closed',
            $last !== null && $last->at->copy()->addHours(self::REMIND_EVERY_HOURS)->gt($now) => 'too_soon',
            $pending === 0 => 'none',
            default => null,
        };
    }

    private function safely(int $id, callable $send): int
    {
        try {
            return $send();
        } catch (Throwable $exception) {
            // One assignment must not hold up the others; it is tried again on the next run.
            Log::warning('Assessment assignment notification failed.', ['assignment_id' => $id, 'exception' => $exception::class, 'message' => $exception->getMessage()]);

            return 0;
        }
    }
}
