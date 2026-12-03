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
 *
 * Cho làm lại (ADR-0036 Amendment 1.15, D4.16.5): a student given a retake who has not used it yet counts as not
 * submitted until their own due time, gets "Sắp hết hạn" before it, and keeps "Nhắc" on after the shared one.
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
        // A personal due time later than the shared one: its own "Sắp hết hạn", once per student and due time.
        $personal = DB::table(AssessmentRegistrationService::TABLE.' as r')
            ->join(self::TABLE.' as qa', function ($join): void {
                $join->on('qa.id', '=', 'r.assignment_id')->on('qa.customer_id', '=', 'r.customer_id');
            })
            ->where('qa.status', 'active')->where('r.status', 'active')->whereNotNull('qa.due_at')
            ->whereColumn('r.personal_due_at', '>', 'qa.due_at')->where('r.personal_due_at', '>', $now)
            ->where('r.personal_due_at', '<=', $now->copy()->addHours(self::DUE_SOON_HOURS))
            ->distinct()->orderBy('qa.id')->pluck('qa.id');
        foreach ($personal as $id) {
            $sent += $this->safely((int) $id, fn () => $this->notifyPersonalDueSoon((int) $id, $now));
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
                    'time' => $last?->at->copy()->addHours(self::REMIND_EVERY_HOURS)->format('d/m/Y H:i'),
                ])]);
            }

            // Each student reads their own due time: a retake's when it is later than the shared one.
            $data = $this->data($customerId, $assignment) + ['actor' => $user->name];
            $later = $this->laterRetakes($customerId, $assignment);
            $this->notifications->send($customerId, NotificationTypes::ASSIGNMENT_REMINDER, array_values(array_diff($recipients, array_keys($later))),
                $data, NotificationTypes::SUBJECT_ASSIGNMENT, $id, (int) $user->id);
            foreach (array_intersect_key($later, array_flip($recipients)) as $studentId => $dueAt) {
                $this->notifications->send($customerId, NotificationTypes::ASSIGNMENT_REMINDER, [$studentId],
                    ['due_at' => Carbon::parse($dueAt)->toIso8601String()] + $data, NotificationTypes::SUBJECT_ASSIGNMENT, $id, (int) $user->id);
            }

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
            // A retake due later than the shared time gets its own "Sắp hết hạn" (notifyPersonalDueSoon()).
            $recipients = array_values(array_diff($this->recipients($customerId, $assignment, true), array_keys($this->laterRetakes($customerId, $assignment))));
            $sent = $skip ? 0 : $this->notifications->send($customerId, NotificationTypes::ASSIGNMENT_DUE_SOON,
                $recipients, $this->data($customerId, $assignment),
                NotificationTypes::SUBJECT_ASSIGNMENT, $id, null, 'asm_due:'.$id.':'.$dueAt->format('Y-m-d H:i'));
            DB::table(self::TABLE)->where('id', $id)->update(['due_notified_at' => $now]);

            return $sent;
        });
    }

    private function notifyPersonalDueSoon(int $id, Carbon $now): int
    {
        return DB::transaction(function () use ($id, $now): int {
            $assignment = DB::table(self::TABLE)->where('id', $id)->where('status', 'active')->whereNotNull('due_at')->lockForUpdate()->first();
            if (! $assignment) {
                return 0;
            }
            $customerId = (int) $assignment->customer_id;
            $sent = 0;
            foreach ($this->laterRetakes($customerId, $assignment, $now) as $studentId => $dueAt) {
                $due = Carbon::parse($dueAt);
                if ($due->copy()->subHours(self::DUE_SOON_HOURS)->gt($now)) {
                    continue;
                }
                $sent += $this->notifications->send($customerId, NotificationTypes::ASSIGNMENT_DUE_SOON, [$studentId],
                    ['due_at' => $due->toIso8601String()] + $this->data($customerId, $assignment),
                    NotificationTypes::SUBJECT_ASSIGNMENT, $id, null, 'asm_due:'.$id.':'.$due->format('Y-m-d H:i'));
            }

            return $sent;
        });
    }

    /** @return array<int, string> the unused retakes whose own due time is later than the shared one */
    private function laterRetakes(int $customerId, object $assignment, ?Carbon $now = null): array
    {
        return array_filter($this->retakes($customerId, $assignment, $now ?? now()),
            fn (string $dueAt) => strtotime($dueAt) > strtotime((string) $assignment->due_at));
    }

    /**
     * The students of the assignment given a retake they have not used yet (D4.16.3), with their own due time when it
     * is still ahead: working on it, or able to start it without having submitted an attempt since.
     *
     * @return array<int, string> student id => personal due time
     */
    private function retakes(int $customerId, object $assignment, Carbon $now): array
    {
        if ($assignment->due_at === null) {
            return [];
        }
        $max = $this->assignments->version($customerId, $assignment)->max_attempts;
        $rows = DB::table(AssessmentRegistrationService::TABLE)->where('customer_id', $customerId)->where('assignment_id', $assignment->id)
            ->where('status', 'active')->whereNotNull('personal_due_at')->where('personal_due_at', '>', $now)
            ->get(['id', 'student_id', 'attempts_used', 'extra_attempts', 'personal_due_at']);
        $retakes = [];
        foreach ($rows as $row) {
            $attempts = DB::table(AssessmentAttemptService::TABLE)->where('customer_id', $customerId)->where('quiz_registration_id', $row->id);
            $working = (clone $attempts)->where('status', 'in_progress')->exists();
            // With no attempt limit a retake is only given once the assignment closed: one submitted after that used it.
            $used = $max === null
                ? (clone $attempts)->where('submitted_at', '>', $assignment->due_at)->exists()
                : ! AssessmentQuizService::attemptsLeft($max, (int) $row->attempts_used, (int) $row->extra_attempts);
            if ($working || ! $used) {
                $retakes[(int) $row->student_id] = (string) $row->personal_due_at;
            }
        }

        return $retakes;
    }

    /**
     * The students who can take the assignment now (D4): a class's active members who are active students, less those
     * whose registration of it was cancelled one by one (they cannot start it, and syncStudent() never gives it back),
     * or the active registrations of a hand-picked one; with $pendingOnly, those without a submitted attempt of it and
     * those with an unused retake (D4.16.5). Once the assignment has closed, only those with a retake ahead are left.
     *
     * @return list<int>
     */
    private function recipients(int $customerId, object $assignment, bool $pendingOnly): array
    {
        $ids = $assignment->target_type === 'cohort'
            ? array_values(array_diff($this->assignments->members($customerId, (int) $assignment->cohort_id),
                DB::table(AssessmentRegistrationService::TABLE)->where('customer_id', $customerId)->where('assignment_id', $assignment->id)
                    ->where('status', 'cancelled')->pluck('student_id')->map(fn ($id) => (int) $id)->all()))
            : $this->registrations->students($customerId)
                ->whereIn('id', fn ($query) => $query->select('student_id')->from(AssessmentRegistrationService::TABLE)
                    ->where('customer_id', $customerId)->where('assignment_id', $assignment->id)->where('status', 'active'))
                ->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
        if (! $pendingOnly || $ids === []) {
            return $ids;
        }
        $retakes = array_keys($this->retakes($customerId, $assignment, now()));
        if ($this->closed($assignment)) {
            return array_values(array_intersect($ids, $retakes));
        }
        $submitted = DB::table(AssessmentRegistrationService::TABLE.' as r')
            ->join(AssessmentAttemptService::TABLE.' as a', function ($join): void {
                $join->on('a.quiz_registration_id', '=', 'r.id')->on('a.customer_id', '=', 'r.customer_id');
            })
            ->where('r.customer_id', $customerId)->where('r.assignment_id', $assignment->id)->whereNotNull('a.submitted_at')
            ->distinct()->pluck('r.student_id')->map(fn ($id) => (int) $id)->all();

        return array_values(array_diff($ids, array_diff($submitted, $retakes)));
    }

    /** Past its due time for everyone but a retake: an exam, or an exercise locked when due (D4.2, D4.3). */
    private function closed(object $assignment): bool
    {
        $dueAt = $assignment->due_at ? Carbon::parse($assignment->due_at) : null;

        return $dueAt !== null && now()->gte($dueAt) && ($assignment->lock_after_due
            || $this->assignments->version((int) $assignment->customer_id, $assignment)->assessment_type === 'exam');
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

    /** Why "Nhắc" is off now, or null: cancelled, not open yet, closed (no retake left), pressed within 12 hours, nobody left. */
    private function remindIssue(object $assignment, ?object $last, int $pending): ?string
    {
        $now = now();

        return match (true) {
            $assignment->status !== 'active' => 'cancelled',
            $now->lt(Carbon::parse($assignment->opens_at)) => 'not_open',
            // Closed for all: still on while a student given a retake has not used it (D4.16.5).
            $pending === 0 && $this->closed($assignment) => 'closed',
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
