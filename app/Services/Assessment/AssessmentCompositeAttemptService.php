<?php

namespace App\Services\Assessment;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Taking a Bài thi tổ hợp (ADR-0036 D5, core_assessment_attempt_stages). The composite attempt is an ordinary attempt
 * of the composite version (registration, attempts used, the whole time as its deadline); each stage has its own clock
 * and child attempts of the component quizzes, which are taken, submitted and graded like any attempt.
 *
 * The clock runs on (D5.2, D5.3): a stage starts when the one before ends, early or at its deadline, plus the break
 * set after it (D5.9, Amendment 1.5), whether the student is there or not; "Vào chặng sau" ends a break early. Nothing runs in the background for it: sync() catches the stages up whenever the student
 * comes back or assessment:close-overdue passes, under a lock on the composite attempt. Locks are always taken composite
 * first, then child, so no two of these ever wait on each other.
 *
 * A chặng Nói hẹn giờ (ADR-0038) is outside that clock: it waits `pending` with its own `interview_due_at` until an
 * examiner starts it at a booked ca (startInterview), records it (closeInterview: examiner / absent) or the due time
 * passes unbooked (timeout). The exam ends with its timed stages and is graded once the interview is in too.
 */
final class AssessmentCompositeAttemptService
{
    public const STAGES_TABLE = 'core_assessment_attempt_stages';

    public function __construct(
        private readonly AssessmentAttemptService $attempts,
        private readonly AssessmentCompositeService $composites,
    ) {}

    /**
     * Start (or resume) from a registration, as AssessmentAttemptService::start; a new attempt of a composite version gets
     * its stages, the first one running.
     */
    public function start(int $customerId, int $registrationId): object
    {
        return DB::transaction(fn (): object => $this->withStages($customerId, $this->attempts->start($customerId, $registrationId)));
    }

    /**
     * Start (or resume) a Quiz Activity of a course, as AssessmentAttemptService::startForActivity (ADR-0032 D2); a Bài
     * thi tổ hợp gets its stages, the first one running (ADR-0032 Amendment 1.3). Only the composite attempt carries the
     * course; its stages' attempts do not, so they never count as attempts of the Activity.
     */
    public function startForActivity(int $customerId, int $studentId, int $enrollmentId, int $versionActivityId): object
    {
        return DB::transaction(fn (): object => $this->withStages($customerId,
            $this->attempts->startForActivity($customerId, $studentId, $enrollmentId, $versionActivityId)));
    }

    /** A new attempt of a composite version gets its stages and starts the first; any other attempt is returned as it is. */
    private function withStages(int $customerId, object $attempt): object
    {
        if (! $this->isComposite($customerId, $attempt) || DB::table(self::STAGES_TABLE)->where('customer_id', $customerId)
            ->where('attempt_id', $attempt->id)->exists()) {
            return $attempt;
        }

        $now = Carbon::parse((string) $attempt->started_at);
        foreach ($this->composites->versionStages($customerId, (int) $attempt->quiz_version_id) as $stage) {
            DB::table(self::STAGES_TABLE)->insert([
                'customer_id' => $customerId,
                'attempt_id' => $attempt->id,
                'version_stage_id' => $stage->id,
                'stage_no' => $stage->stage_no,
                'status' => 'pending',
                // Hạn thi Nói (ADR-0038 D3.2): days from the start of the exam.
                'interview_due_at' => $stage->stage_mode === 'interview' ? $now->copy()->addDays((int) $stage->interview_due_days) : null,
                'max_score' => $stage->max_points,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        $this->sync($customerId, (int) $attempt->id, $now);

        return DB::table(AssessmentAttemptService::TABLE)->find($attempt->id);
    }

    /**
     * The Enrollment of a course attempt (ADR-0032 Amendment 1.3), or the registration of any other one (ADR-0036
     * Amendment 1.13, D4.15: `registration_cancelled`), was cancelled: the stages are caught up, then the one running
     * ends now with its open quizzes and the ones not started end unstarted, worth 0; so does the exam. A booked ca is
     * let go as `enrollment_cancelled` (ADR-0038 D5.4). Returns whether it was still open.
     */
    public function closeCancelled(int $customerId, int $attemptId, string $reason = 'enrollment_cancelled'): bool
    {
        return DB::transaction(function () use ($customerId, $attemptId, $reason): bool {
            $attempt = $this->lockComposite($customerId, $attemptId);
            if ($attempt->status === 'in_progress') {
                $this->advance($customerId, $attempt);
                $attempt = DB::table(AssessmentAttemptService::TABLE)->find($attemptId);
            }
            $open = DB::table(self::STAGES_TABLE)->where('customer_id', $customerId)->where('attempt_id', $attemptId)
                ->where('status', '<>', 'submitted')->orderBy('stage_no')->lockForUpdate()->get();
            if ($open->isEmpty()) {
                return false;
            }
            $now = now();
            $last = null;
            foreach ($open as $stage) {
                $last = $this->closeStage($customerId, $this->begun($stage, $now), $reason, $now);
                // Its booked ca is let go (ADR-0038 D5.4).
                if ($stage->interview_due_at !== null) {
                    app(AssessmentInterviewService::class)->releaseBooking($customerId, (int) $stage->id, 'enrollment_cancelled');
                }
            }
            // The timed stages had not ended: the exam ends now; otherwise only its interview was left.
            $attempt->status === 'in_progress' ? $this->finish($customerId, $attempt, $last) : $this->refresh($customerId, $attemptId);

            return true;
        });
    }

    /** A composite attempt: one of a composite version, whatever its state. */
    public function isComposite(int $customerId, object $attempt): bool
    {
        return DB::table(AssessmentQuizService::TABLE)->where('customer_id', $customerId)->where('id', $attempt->quiz_id)
            ->value('quiz_kind') === 'composite';
    }

    /**
     * Catches the stages up to now: a pending stage starts when the one before ended; a stage past its deadline and grace
     * ends at its deadline (time out, with its open child attempts); when the last one ends, so does the composite
     * attempt. A fixed stage gets its child attempt as it starts. `$startAt` starts the first stage (a new attempt).
     */
    public function sync(int $customerId, int $attemptId, ?CarbonInterface $startAt = null): object
    {
        return DB::transaction(function () use ($customerId, $attemptId, $startAt): object {
            $attempt = $this->lockComposite($customerId, $attemptId);
            if ($attempt->status === 'in_progress') {
                $this->advance($customerId, $attempt, $startAt);
            }

            return DB::table(AssessmentAttemptService::TABLE)->find($attemptId);
        });
    }

    /**
     * "Nộp chặng": ends the running stage now (its open child attempts are submitted) and starts the next one. An
     * elective stage may be ended without a choice; it is worth 0.
     */
    public function submitStage(int $customerId, int $attemptId, int $stageId): object
    {
        return DB::transaction(function () use ($customerId, $attemptId, $stageId): object {
            $attempt = $this->lockComposite($customerId, $attemptId);
            if ($attempt->status === 'in_progress') {
                $this->advance($customerId, $attempt);
            }
            $stage = $this->running($customerId, $attemptId);
            if (! $stage || (int) $stage->id !== $stageId) {
                throw ValidationException::withMessages(['stage' => __('lf.LF_assessment_composite_error_stage_closed')]);
            }
            $this->closeStage($customerId, $stage, 'student', now());
            $this->advance($customerId, DB::table(AssessmentAttemptService::TABLE)->find($attemptId));

            return DB::table(AssessmentAttemptService::TABLE)->find($attemptId);
        });
    }

    /**
     * "Vào chặng sau" (D5.9.3): during the break after a stage, the next one starts now; the rest of the break is gone.
     */
    public function enterNext(int $customerId, int $attemptId, int $stageId): object
    {
        return DB::transaction(function () use ($customerId, $attemptId, $stageId): object {
            $attempt = $this->lockComposite($customerId, $attemptId);
            if ($attempt->status === 'in_progress') {
                $this->advance($customerId, $attempt);
                $attempt = DB::table(AssessmentAttemptService::TABLE)->find($attemptId);
            }
            $break = $attempt->status === 'in_progress' ? $this->breakOf($customerId, $attempt) : null;
            if (! $break || (int) $break->stage->id !== $stageId) {
                throw ValidationException::withMessages(['stage' => __('lf.LF_assessment_composite_error_break_over')]);
            }
            $this->startStage($customerId, $attempt, $break->stage, now());
            $this->refresh($customerId, $attemptId);

            return DB::table(AssessmentAttemptService::TABLE)->find($attemptId);
        });
    }

    /**
     * The break the student is in (D5.9): the next stage, still pending, and when it starts by itself; null when a stage
     * is running or the exam has ended. Read after sync().
     *
     * @return object{stage: object, ends_at: Carbon}|null
     */
    public function breakOf(int $customerId, object $attempt): ?object
    {
        if ($attempt->status !== 'in_progress') {
            return null;
        }
        // The chặng Nói hẹn giờ is not part of the sitting (ADR-0038 D1.4).
        $stages = DB::table(self::STAGES_TABLE)->where('customer_id', $customerId)->where('attempt_id', $attempt->id)
            ->whereNull('interview_due_at')->orderBy('stage_no')->get();
        if ($stages->contains('status', 'in_progress')) {
            return null;
        }
        $next = $stages->firstWhere('status', 'pending');
        $previous = $next ? $stages->where('stage_no', '<', $next->stage_no)->last() : null;
        if (! $previous || $previous->status !== 'submitted') {
            return null;
        }
        $minutes = (int) DB::table(AssessmentCompositeService::VERSION_STAGES_TABLE)->where('customer_id', $customerId)
            ->where('id', $previous->version_stage_id)->value('break_minutes');

        return (object) ['stage' => $next, 'ends_at' => Carbon::parse((string) $previous->submitted_at)->addMinutes($minutes)];
    }

    /**
     * The choice of an elective stage (D5.4): K of its quizzes, once. Each gets a child attempt with the time left of the
     * stage; the choice cannot be changed.
     *
     * @param  list<int>  $componentQuizIds
     */
    public function choose(int $customerId, int $attemptId, int $stageId, array $componentQuizIds): object
    {
        return DB::transaction(function () use ($customerId, $attemptId, $stageId, $componentQuizIds): object {
            $attempt = $this->lockComposite($customerId, $attemptId);
            if ($attempt->status === 'in_progress') {
                $this->advance($customerId, $attempt);
            }
            $stage = $this->running($customerId, $attemptId);
            if (! $stage || (int) $stage->id !== $stageId) {
                throw ValidationException::withMessages(['stage' => __('lf.LF_assessment_composite_error_stage_closed')]);
            }
            $versionStage = $this->versionStage($customerId, (int) $stage->version_stage_id);
            abort_if($versionStage->choose_count === null, 404);
            if ($this->children($customerId, [(int) $stage->id])->isNotEmpty()) {
                throw ValidationException::withMessages(['quiz_ids' => __('lf.LF_assessment_composite_error_chosen')]);
            }
            $picked = $versionStage->items->whereIn('component_quiz_id', $componentQuizIds);
            if (count(array_unique($componentQuizIds)) !== (int) $versionStage->choose_count || $picked->count() !== (int) $versionStage->choose_count) {
                throw ValidationException::withMessages(['quiz_ids' => __('lf.LF_assessment_composite_error_choose_count', ['count' => $versionStage->choose_count])]);
            }
            // The chosen quizzes start now, not when the stage did: the time spent reading the list is not theirs
            // (rà logic 2026-12-07); the deadline stays the stage's.
            $now = now();
            foreach ($picked as $item) {
                $this->createChild($customerId, $attempt, $stage, $item, $now);
            }

            return $stage;
        });
    }

    /**
     * The student hands in a child attempt: submitted as any attempt; once every child of the stage is in, the stage
     * ends and the next one starts. Returns the composite attempt.
     */
    public function submitChild(int $customerId, int $childId, string $reason): object
    {
        $stageId = (int) DB::table(AssessmentAttemptService::TABLE)->where('customer_id', $customerId)->where('id', $childId)->value('attempt_stage_id');
        abort_if($stageId === 0, 404);
        $compositeId = (int) DB::table(self::STAGES_TABLE)->where('customer_id', $customerId)->where('id', $stageId)->value('attempt_id');

        return DB::transaction(function () use ($customerId, $childId, $stageId, $compositeId, $reason): object {
            $attempt = $this->lockComposite($customerId, $compositeId);
            if ($attempt->status === 'in_progress') {
                $this->advance($customerId, $attempt);
            }
            $stage = DB::table(self::STAGES_TABLE)->where('customer_id', $customerId)->where('id', $stageId)->first();
            // The speaking quiz of a chặng Nói hẹn giờ is the examiner's to finish (ADR-0038 D4.4): a student handing it
            // in would close the stage under the examiner and leave the booking with nothing to record.
            if ($stage->interview_due_at !== null) {
                throw ValidationException::withMessages(['attempt' => __('lf.LF_assessment_attempt_error_closed')]);
            }
            if ($stage->status === 'in_progress') {
                $this->attempts->submit($customerId, $childId, $reason);
                $open = $this->children($customerId, [$stageId])->where('status', 'in_progress');
                $versionStage = $this->versionStage($customerId, (int) $stage->version_stage_id);
                $chosen = $versionStage->choose_count === null || $this->children($customerId, [$stageId])->isNotEmpty();
                if ($open->isEmpty() && $chosen) {
                    $this->closeStage($customerId, $stage, 'student', now());
                    $this->advance($customerId, DB::table(AssessmentAttemptService::TABLE)->find($compositeId));
                }
            }

            return DB::table(AssessmentAttemptService::TABLE)->find($compositeId);
        });
    }

    /**
     * Brings composite attempts with a stage past its deadline up to date (assessment:close-overdue), one failing not
     * stopping the rest.
     *
     * @return int composite attempts caught up
     */
    public function closeOverdue(?int $customerId = null, int $limit = 500): int
    {
        $cutoff = now()->subSeconds((int) config('assessment.deadline_grace_seconds', 30));
        $done = 0;
        $ids = DB::table(self::STAGES_TABLE.' as s')
            ->join(AssessmentAttemptService::TABLE.' as a', function ($join): void {
                $join->on('a.id', '=', 's.attempt_id')->on('a.customer_id', '=', 's.customer_id');
            })
            ->where('a.status', 'in_progress')->where('s.status', 'in_progress')->where('s.deadline_at', '<', $cutoff)
            ->whereNull('s.interview_due_at')
            ->when($customerId !== null, fn ($query) => $query->where('s.customer_id', $customerId))
            ->orderBy('a.id')->limit($limit)->get(['a.id', 'a.customer_id']);
        // On a break (D5.9): no stage running, one waiting; the next stage starts once the break is over.
        $ids = $ids->concat(DB::table(AssessmentAttemptService::TABLE.' as a')->where('a.status', 'in_progress')
            ->whereExists(fn ($query) => $query->selectRaw('1')->from(self::STAGES_TABLE.' as p')
                ->whereColumn('p.attempt_id', 'a.id')->whereColumn('p.customer_id', 'a.customer_id')->where('p.status', 'pending')
                ->whereNull('p.interview_due_at'))
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from(self::STAGES_TABLE.' as r')
                ->whereColumn('r.attempt_id', 'a.id')->whereColumn('r.customer_id', 'a.customer_id')->where('r.status', 'in_progress'))
            ->when($customerId !== null, fn ($query) => $query->where('a.customer_id', $customerId))
            ->orderBy('a.id')->limit($limit)->get(['a.id', 'a.customer_id']))->unique('id');
        foreach ($ids as $row) {
            try {
                $this->sync((int) $row->customer_id, (int) $row->id);
                $done++;
            } catch (Throwable $e) {
                report($e);
            }
        }
        // Hạn thi Nói passed with no booked ca (ADR-0038 D5.2): the stage ends, worth 0. A booked one waits for its examiner.
        $due = DB::table(self::STAGES_TABLE.' as s')->where('s.status', 'pending')->whereNotNull('s.interview_due_at')
            ->where('s.interview_due_at', '<', now())
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from(AssessmentInterviewService::BOOKINGS_TABLE.' as b')
                ->whereColumn('b.attempt_stage_id', 's.id')->whereColumn('b.customer_id', 's.customer_id')->where('b.status', 'booked'))
            ->when($customerId !== null, fn ($query) => $query->where('s.customer_id', $customerId))
            ->orderBy('s.id')->limit($limit)->get(['s.id', 's.customer_id']);
        foreach ($due as $row) {
            try {
                $done += (int) $this->closeInterview((int) $row->customer_id, (int) $row->id, 'timeout', true);
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $done;
    }

    /**
     * "Bắt đầu hỏi" (ADR-0038 D4.2): the pending chặng Nói hẹn giờ starts now with the attempt of its speaking quiz, which
     * the examiner then scores. Returns that child attempt.
     */
    public function startInterview(int $customerId, int $stageId): object
    {
        return DB::transaction(function () use ($customerId, $stageId): object {
            [$attempt, $stage] = $this->lockInterview($customerId, $stageId);
            if ($stage->status === 'in_progress') {
                return $this->children($customerId, [$stageId])->first();
            }
            if ($stage->status !== 'pending') {
                throw ValidationException::withMessages(['stage' => __('lf.LF_assessment_composite_error_stage_closed')]);
            }
            $versionStage = $this->versionStage($customerId, (int) $stage->version_stage_id);
            $now = now();
            DB::table(self::STAGES_TABLE)->where('id', $stageId)->update([
                'status' => 'in_progress',
                'started_at' => $now,
                'deadline_at' => $now->copy()->addMinutes((int) $versionStage->duration_minutes),
                'updated_at' => $now,
            ]);
            $this->createChild($customerId, $attempt, DB::table(self::STAGES_TABLE)->find($stageId), $versionStage->items->first());

            return $this->children($customerId, [$stageId])->first();
        });
    }

    /**
     * Ends a chặng Nói hẹn giờ: `examiner` once the scores are in (its child attempt is already handed in), `absent`
     * (only before the interview started) or `timeout` (due time passed unbooked); the last two are worth 0. With
     * `$quiet` a stage no longer pending is skipped; otherwise that is an error. Returns whether it ended.
     */
    public function closeInterview(int $customerId, int $stageId, string $reason, bool $quiet = false): bool
    {
        return DB::transaction(function () use ($customerId, $stageId, $reason, $quiet): bool {
            [$attempt, $stage] = $this->lockInterview($customerId, $stageId);
            $allowed = $reason === 'examiner' ? 'in_progress' : 'pending';
            if ($stage->status !== $allowed) {
                if ($quiet) {
                    return false;
                }
                throw ValidationException::withMessages(['stage' => __('lf.LF_assessment_interview_error_state')]);
            }
            $now = now();
            $this->closeStage($customerId, $this->begun($stage, $now), $reason, $now);
            // An exam still in its timed stages ends with them; refresh() only counts the stage here.
            $this->refresh($customerId, (int) $attempt->id);

            return true;
        });
    }

    /**
     * Huỷ ghi danh / huỷ Lượt giao (ADR-0038 D5.4): the chặng Nói hẹn giờ not finished of the exams taken on these
     * registrations ends `registration_cancelled` (ADR-0036 Amendment 1.13), worth 0, and its booked ca is let go. An
     * exam still in its timed stages is closed whole first (AssessmentAttemptService::closeForCancelledRegistrations).
     *
     * Call after the cancellation has committed: every stage change locks the composite before the registration
     * (finish() exhausts it), so doing this under the registration's lock could deadlock. One that fails is reported;
     * the stage cannot be booked any more (AssessmentInterviewService::book) and ends at its due time.
     *
     * @param  list<int>  $registrationIds
     */
    public function closeInterviewsOfCancelled(int $customerId, array $registrationIds): void
    {
        if ($registrationIds === []) {
            return;
        }
        $stageIds = DB::table(self::STAGES_TABLE.' as s')
            ->join(AssessmentAttemptService::TABLE.' as a', function ($join): void {
                $join->on('a.id', '=', 's.attempt_id')->on('a.customer_id', '=', 's.customer_id');
            })
            ->where('s.customer_id', $customerId)->whereIn('a.quiz_registration_id', $registrationIds)
            ->whereNotNull('s.interview_due_at')->where('s.status', '<>', 'submitted')
            ->orderBy('s.id')->pluck('s.id');
        foreach ($stageIds as $stageId) {
            try {
                DB::transaction(function () use ($customerId, $stageId): void {
                    [$attempt, $stage] = $this->lockInterview($customerId, (int) $stageId);
                    if ($stage->status === 'submitted') {
                        return;
                    }
                    $now = now();
                    // An interview under way ends too: its paper is handed in with what the examiner had (closeStage).
                    $this->closeStage($customerId, $this->begun($stage, $now), 'registration_cancelled', $now);
                    app(AssessmentInterviewService::class)->releaseBooking($customerId, (int) $stageId, 'enrollment_cancelled');
                    $this->refresh($customerId, (int) $attempt->id);
                });
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    /**
     * "Hẹn lại" (ADR-0038 D5.3): a chặng Nói hẹn giờ that ended absent or past its due time waits again, with a new due
     * time; the exam goes back to waiting for it.
     */
    public function reopenInterview(int $customerId, int $stageId): void
    {
        DB::transaction(function () use ($customerId, $stageId): void {
            [$attempt, $stage] = $this->lockInterview($customerId, $stageId);
            if ($stage->status !== 'submitted' || ! in_array($stage->submit_reason, ['absent', 'timeout'], true)) {
                throw ValidationException::withMessages(['stage' => __('lf.LF_assessment_interview_error_reopen')]);
            }
            // Only while the student may still sit it: the Enrollment or registration is not cancelled (D5.3).
            if (self::cancelledFor($customerId, $attempt)) {
                throw ValidationException::withMessages(['stage' => __('lf.LF_assessment_interview_error_reopen')]);
            }
            $days = (int) DB::table(AssessmentCompositeService::VERSION_STAGES_TABLE)->where('id', $stage->version_stage_id)->value('interview_due_days');
            $now = now();
            DB::table(self::STAGES_TABLE)->where('id', $stageId)->update([
                'status' => 'pending', 'started_at' => null, 'deadline_at' => null, 'submitted_at' => null, 'submit_reason' => null,
                'interview_due_at' => $now->copy()->addDays($days), 'updated_at' => $now,
            ]);
            $this->refresh($customerId, (int) $attempt->id);
        });
    }

    /**
     * The attempt's Enrollment, registration or Lượt giao was cancelled: its chặng Nói hẹn giờ is neither booked nor
     * reopened. A cancelled Lượt giao leaves a registration whose attempts were used up as it was (D4.15), so it counts.
     */
    public static function cancelledFor(int $customerId, object $attempt): bool
    {
        if ($attempt->enrollment_id && DB::table('core_course_enrollments')->where('customer_id', $customerId)
            ->where('id', $attempt->enrollment_id)->value('status') === 'cancelled') {
            return true;
        }
        $registration = $attempt->quiz_registration_id ? DB::table(AssessmentRegistrationService::TABLE.' as r')
            ->leftJoin(AssessmentAssignmentService::TABLE.' as qa', function ($join): void {
                $join->on('qa.id', '=', 'r.assignment_id')->on('qa.customer_id', '=', 'r.customer_id');
            })
            ->where('r.customer_id', $customerId)->where('r.id', $attempt->quiz_registration_id)
            ->first(['r.status', 'qa.status as assignment_status']) : null;

        return $registration !== null && ($registration->status === 'cancelled' || $registration->assignment_status === 'cancelled');
    }

    /**
     * The composite attempt and chặng Nói hẹn giờ of a stage id, both locked (composite first), or 404.
     *
     * @return array{0: object, 1: object}
     */
    private function lockInterview(int $customerId, int $stageId): array
    {
        $compositeId = (int) DB::table(self::STAGES_TABLE)->where('customer_id', $customerId)->where('id', $stageId)
            ->whereNotNull('interview_due_at')->value('attempt_id');
        abort_if($compositeId === 0, 404);
        $attempt = $this->lockComposite($customerId, $compositeId);
        $stage = DB::table(self::STAGES_TABLE)->where('id', $stageId)->lockForUpdate()->first();

        return [$attempt, $stage];
    }

    /** A pending stage ending without being taken starts and ends at the same moment (chk_asm_ats_started, _deadline). */
    private function begun(object $stage, CarbonInterface $at): object
    {
        if ($stage->status !== 'pending') {
            return $stage;
        }
        DB::table(self::STAGES_TABLE)->where('id', $stage->id)->update(['status' => 'in_progress', 'started_at' => $at,
            'deadline_at' => $at, 'updated_at' => now()]);

        return DB::table(self::STAGES_TABLE)->find($stage->id);
    }

    /**
     * Stage scores and the composite total from its child attempts (D5.5), and the composite's state once it has ended:
     * graded when every child is, otherwise waiting on the grading. Call inside a transaction holding the composite.
     */
    public function refresh(int $customerId, int $attemptId): void
    {
        $attempt = DB::table(AssessmentAttemptService::TABLE)->where('customer_id', $customerId)->where('id', $attemptId)->first();
        $stages = DB::table(self::STAGES_TABLE)->where('customer_id', $customerId)->where('attempt_id', $attemptId)->orderBy('stage_no')->get();
        $children = $this->children($customerId, $stages->pluck('id')->map(fn ($id) => (int) $id)->all())->groupBy('attempt_stage_id');
        $versionStages = DB::table(AssessmentCompositeService::VERSION_STAGES_TABLE)->where('customer_id', $customerId)
            ->whereIn('id', $stages->pluck('version_stage_id'))->get()->keyBy('id');
        $now = now();
        $pending = false;
        $manual = false;

        foreach ($stages as $stage) {
            $mine = $children->get($stage->id, collect());
            $graded = $stage->status === 'submitted' && $mine->every(fn (object $child) => $child->status === 'graded');
            $pending = $pending || $stage->status !== 'submitted' || ! $graded;
            $manual = $manual || $mine->contains('grading_status', 'completed');
            $values = ['raw_score' => null, 'raw_max_score' => null, 'score' => null, 'is_eliminated' => null];
            $versionStage = $versionStages->get($stage->version_stage_id);
            if ($graded) {
                $raw = (float) $mine->sum(fn (object $child) => (float) $child->score);
                $rawMax = (float) $mine->sum(fn (object $child) => (float) $child->max_score);
                // By the stage's own method (Amendment 1.20, D5.11); a stage passed with no quiz taken gives 0 (D5.3).
                $score = $mine->isEmpty() ? 0.0 : CompositeScoring::stageScore($versionStage, $raw, $rawMax, (float) $stage->max_score);
                $values = [
                    'raw_score' => number_format($raw, 2, '.', ''),
                    'raw_max_score' => number_format($rawMax, 2, '.', ''),
                    'score' => number_format($score, 2, '.', ''),
                    // Điểm liệt (D5.13): at or below it the stage fails the exam.
                    'is_eliminated' => $versionStage?->eliminatory_score === null ? null
                        : (int) (round($score, 2) <= (float) $versionStage->eliminatory_score),
                ];
            }
            DB::table(self::STAGES_TABLE)->where('id', $stage->id)->update($values + ['updated_at' => $now]);
            $stage->score = $values['score'];
            $stage->is_eliminated = $values['is_eliminated'];
        }

        $version = DB::table(AssessmentQuizService::VERSIONS_TABLE)->where('id', $attempt->quiz_version_id)
            ->first(['pass_score_percentage', 'total_method', 'total_rounding', 'grade_scale']);
        // Added or averaged, then rounded (D5.12); a stage not graded yet counts 0 until it is.
        $score = CompositeScoring::total($stages->map(fn (object $stage) => (float) $stage->score)->all(), $version?->total_method, $version?->total_rounding);
        $max = (float) $attempt->max_score;
        $percentage = $max > 0 ? round(min(100, $score / $max * 100), 2) : 0.0;
        $ended = $attempt->status !== 'in_progress';
        $values = [
            'score' => number_format($score, 2, '.', ''),
            'score_percentage' => number_format($percentage, 2, '.', ''),
            'updated_at' => $now,
        ];
        if ($ended) {
            $status = $pending ? 'submitted' : 'graded';
            $pass = $version?->pass_score_percentage;
            // With a failing mark on any stage the exam is always judged: no stage failed, and the pass mark if any (D5.13.2).
            $judged = $pass !== null || $versionStages->contains(fn (object $versionStage) => $versionStage->eliminatory_score !== null);
            $values += [
                'status' => $status,
                'grading_status' => $pending ? 'pending' : ($manual ? 'completed' : 'not_required'),
                'graded_at' => $pending ? null : ($attempt->graded_at ?? $now),
                'passed' => $status === 'graded' && $judged
                    ? ! $stages->contains(fn (object $stage) => (int) $stage->is_eliminated === 1) && ($pass === null || $percentage >= (float) $pass)
                    : null,
                // Xếp loại by the rounded total (ADR-0036 Amendment 1.22, D9.8.3); a failed stage keeps it (D9.8.8).
                'grade_label' => $status === 'graded' ? GradeScale::label($version?->grade_scale, $score) : null,
            ];
        }
        DB::table(AssessmentAttemptService::TABLE)->where('id', $attemptId)->update($values);
        if ($ended) {
            // A course attempt moves its Activity Progress when it ends and when it is graded (ADR-0032 Amendment 1.3).
            $this->attempts->courseProgress($attempt);
        }
    }

    /**
     * The composite attempts among these with a stage at or below its failing mark (ADR-0036 Amendment 1.20, D5.13):
     * they do not pass, in a course either, whatever their percentage.
     *
     * @param  iterable<int|string>  $attemptIds
     * @return array<int, true> keyed by attempt id
     */
    public static function eliminatedIds(int $customerId, iterable $attemptIds): array
    {
        $ids = collect($attemptIds)->map(fn ($id) => (int) $id)->filter()->values()->all();
        if ($ids === []) {
            return [];
        }

        return DB::table(self::STAGES_TABLE)->where('customer_id', $customerId)->whereIn('attempt_id', $ids)
            ->where('is_eliminated', 1)->distinct()->pluck('attempt_id')->mapWithKeys(fn ($id) => [(int) $id => true])->all();
    }

    /** A child attempt was graded again: its stage and composite are counted again, under the composite's lock. */
    public function childChanged(int $customerId, int $stageId): void
    {
        $compositeId = (int) DB::table(self::STAGES_TABLE)->where('customer_id', $customerId)->where('id', $stageId)->value('attempt_id');
        if ($compositeId === 0) {
            return;
        }
        DB::transaction(function () use ($customerId, $compositeId): void {
            $this->lockComposite($customerId, $compositeId);
            $this->refresh($customerId, $compositeId);
        });
    }

    /**
     * The stages of a composite attempt for its pages: the version stage (title, time, choice, points), its frozen
     * quizzes and the child attempts.
     *
     * @return Collection<int, object>
     */
    public function stages(int $customerId, object $attempt): Collection
    {
        $stages = DB::table(self::STAGES_TABLE)->where('customer_id', $customerId)->where('attempt_id', $attempt->id)->orderBy('stage_no')->get();
        $versionStages = $this->composites->versionStages($customerId, (int) $attempt->quiz_version_id)->keyBy('id');
        $children = $this->children($customerId, $stages->pluck('id')->map(fn ($id) => (int) $id)->all())->groupBy('attempt_stage_id');

        return $stages->each(function (object $stage) use ($versionStages, $children): void {
            $stage->version = $versionStages->get($stage->version_stage_id);
            $stage->children = $children->get($stage->id, collect())->values();
        });
    }

    /** The composite attempt and stage a child attempt belongs to, or null for any other attempt. */
    public function parentOf(int $customerId, object $child): ?object
    {
        if (! $child->attempt_stage_id) {
            return null;
        }
        $stage = DB::table(self::STAGES_TABLE.' as s')
            ->join(AssessmentCompositeService::VERSION_STAGES_TABLE.' as vs', function ($join): void {
                $join->on('vs.id', '=', 's.version_stage_id')->on('vs.customer_id', '=', 's.customer_id');
            })
            ->where('s.customer_id', $customerId)->where('s.id', $child->attempt_stage_id)
            ->first(['s.*', 'vs.title', 'vs.choose_count']);
        $composite = DB::table(AssessmentAttemptService::TABLE)->where('customer_id', $customerId)->where('id', $stage->attempt_id)->first();

        return (object) ['stage' => $stage, 'attempt' => $composite,
            'version' => DB::table(AssessmentQuizService::VERSIONS_TABLE)->where('id', $composite->quiz_version_id)->first()];
    }

    /** Walks the stages from the first not ended; see sync(). */
    private function advance(int $customerId, object $attempt, ?CarbonInterface $startAt = null): void
    {
        $grace = (int) config('assessment.deadline_grace_seconds', 30);
        $stages = DB::table(self::STAGES_TABLE)->where('customer_id', $customerId)->where('attempt_id', $attempt->id)
            ->orderBy('stage_no')->lockForUpdate()->get();
        $breaks = DB::table(AssessmentCompositeService::VERSION_STAGES_TABLE)->where('customer_id', $customerId)
            ->whereIn('id', $stages->pluck('version_stage_id'))->pluck('break_minutes', 'id');
        // The chặng Nói hẹn giờ is outside the clock (ADR-0038 D1.4): the walk goes through the timed stages only.
        $stages = $stages->whereNull('interview_due_at')->values();
        $previousEnd = $startAt ?? Carbon::parse((string) $attempt->started_at);
        $break = 0;
        $last = null;

        foreach ($stages as $stage) {
            if ($stage->status === 'submitted') {
                $previousEnd = Carbon::parse((string) $stage->submitted_at);
                $break = (int) ($breaks[$stage->version_stage_id] ?? 0);
                $last = $stage;

                continue;
            }
            if ($stage->status === 'pending') {
                // The break after the stage before (D5.9): the next stage waits until it is over.
                $startsAt = $previousEnd->copy()->addMinutes($break);
                if (now()->lt($startsAt)) {
                    $this->refresh($customerId, (int) $attempt->id);

                    return;
                }
                $stage = $this->startStage($customerId, $attempt, $stage, $startsAt);
            }
            if (now()->getTimestamp() <= strtotime((string) $stage->deadline_at) + $grace) {
                // The running stage.
                $this->refresh($customerId, (int) $attempt->id);

                return;
            }
            $end = Carbon::parse((string) $stage->deadline_at);
            $stage = $this->closeStage($customerId, $stage, 'timeout', $end);
            $previousEnd = $end;
            $break = (int) ($breaks[$stage->version_stage_id] ?? 0);
            $last = $stage;
        }

        $this->finish($customerId, $attempt, $last);
    }

    /** The last stage has ended: so does the composite attempt, at the same moment and for the same reason. */
    private function finish(int $customerId, object $attempt, ?object $last): void
    {
        if ($last !== null) {
            $submittedAt = Carbon::parse((string) $last->submitted_at);
            DB::table(AssessmentAttemptService::TABLE)->where('id', $attempt->id)->update([
                'status' => 'submitted',
                'grading_status' => 'pending',
                'submit_reason' => $last->submit_reason,
                'submitted_at' => $submittedAt,
                'time_spent_seconds' => max(0, $submittedAt->getTimestamp() - strtotime((string) $attempt->started_at)),
                'updated_at' => now(),
            ]);
            $this->refresh($customerId, (int) $attempt->id);
            if ($attempt->quiz_registration_id) {
                $this->attempts->exhaustIfUsedUp($customerId, (int) $attempt->quiz_registration_id);
            }
        }
    }

    private function startStage(int $customerId, object $attempt, object $stage, CarbonInterface $at): object
    {
        $versionStage = $this->versionStage($customerId, (int) $stage->version_stage_id);
        DB::table(self::STAGES_TABLE)->where('id', $stage->id)->update([
            'status' => 'in_progress',
            'started_at' => $at,
            'deadline_at' => $at->copy()->addMinutes((int) $versionStage->duration_minutes),
            'updated_at' => now(),
        ]);
        $stage = DB::table(self::STAGES_TABLE)->find($stage->id);
        // A fixed stage starts its quiz with it, so a stage that passes while the student is away is a blank paper.
        if ($versionStage->choose_count === null && $versionStage->items->isNotEmpty()) {
            $this->createChild($customerId, $attempt, $stage, $versionStage->items->first());
        }

        return $stage;
    }

    /** Ends a stage at `$at`: its open child attempts are submitted with the same reason. */
    private function closeStage(int $customerId, object $stage, string $reason, CarbonInterface $at): object
    {
        foreach ($this->children($customerId, [(int) $stage->id])->where('status', 'in_progress') as $child) {
            $this->attempts->submit($customerId, (int) $child->id, $reason);
        }
        DB::table(self::STAGES_TABLE)->where('id', $stage->id)->update([
            'status' => 'submitted',
            'submitted_at' => $at,
            'submit_reason' => $reason,
            'updated_at' => now(),
        ]);

        return DB::table(self::STAGES_TABLE)->find($stage->id);
    }

    /** A child attempt of the stage; it starts with the stage unless `$startedAt` says when (an elective choice). */
    private function createChild(int $customerId, object $attempt, object $stage, object $item, ?CarbonInterface $startedAt = null): void
    {
        $version = DB::table(AssessmentQuizService::VERSIONS_TABLE)->where('customer_id', $customerId)->where('id', $item->component_version_id)->first();
        $now = now();
        DB::table(AssessmentAttemptService::TABLE)->insert([
            'customer_id' => $customerId,
            'quiz_id' => $item->component_quiz_id,
            'quiz_version_id' => $item->component_version_id,
            'attempt_stage_id' => $stage->id,
            'user_id' => $attempt->user_id,
            'attempt_no' => 1,
            'status' => 'in_progress',
            'grading_status' => 'not_required',
            'started_at' => $startedAt ?? $stage->started_at,
            'deadline_at' => $stage->deadline_at,
            'max_score' => $version->total_points,
            // Each component keeps the shuffle settings of its frozen version (ADR-0036 D10.6.1), with its originals
            // (ADR-0042 D6.3).
            'paper_order' => $this->attempts->drawPaperOrder($customerId, $version, null, false),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function lockComposite(int $customerId, int $attemptId): object
    {
        $attempt = DB::table(AssessmentAttemptService::TABLE)->where('customer_id', $customerId)->where('id', $attemptId)->lockForUpdate()->first();
        abort_if(! $attempt, 404);

        return $attempt;
    }

    /**
     * The stage the student is sitting now. A chặng Nói hẹn giờ is never that stage (ADR-0038 D4.4): it is the
     * examiner's, and may be in progress while a timed stage runs, so the student neither ends it nor chooses in it.
     */
    private function running(int $customerId, int $attemptId): ?object
    {
        return DB::table(self::STAGES_TABLE)->where('customer_id', $customerId)->where('attempt_id', $attemptId)
            ->where('status', 'in_progress')->whereNull('interview_due_at')->first();
    }

    private function versionStage(int $customerId, int $versionStageId): object
    {
        $stage = DB::table(AssessmentCompositeService::VERSION_STAGES_TABLE)->where('customer_id', $customerId)->where('id', $versionStageId)->first();
        $stage->items = DB::table(AssessmentCompositeService::VERSION_STAGE_ITEMS_TABLE)->where('customer_id', $customerId)
            ->where('version_stage_id', $versionStageId)->orderBy('sort_order')->get();

        return $stage;
    }

    /**
     * @param  list<int>  $stageIds
     * @return Collection<int, object>
     */
    private function children(int $customerId, array $stageIds): Collection
    {
        return $stageIds === [] ? collect() : DB::table(AssessmentAttemptService::TABLE)->where('customer_id', $customerId)
            ->whereIn('attempt_stage_id', $stageIds)->orderBy('id')->get();
    }
}
