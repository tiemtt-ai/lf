<?php

namespace App\Services\Assessment;

use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The learner side of Kiểm tra on the tenant website (ADR-0025 D2, D7, D9, D12): the public list of quizzes open for
 * registration, free self-registration, "Bài kiểm tra của tôi", and what a student may see of their own attempts. Public data
 * comes from the published version only (never questions or answers); every attempt read is bound to its student.
 */
final class AssessmentLearnerService
{
    public function __construct(
        private readonly AssessmentAttemptService $attempts,
        private readonly AssessmentAssignmentService $assignments,
        private readonly AssessmentCompositeAttemptService $composites,
    ) {}

    /** Quizzes open for registration, introduced by their current version. */
    public function catalog(int $customerId, string $keyword = '', ?int $categoryId = null): Builder
    {
        return DB::table(AssessmentQuizService::TABLE.' as z')
            ->join(AssessmentQuizService::VERSIONS_TABLE.' as v', function ($join): void {
                $join->on('v.id', '=', 'z.current_version_id')->on('v.customer_id', '=', 'z.customer_id');
            })
            ->leftJoin(AssessmentCategoryService::TABLE.' as c', function ($join): void {
                $join->on('c.id', '=', 'z.category_id')->on('c.customer_id', '=', 'z.customer_id');
            })
            ->where('z.customer_id', $customerId)
            ->where('z.status', 'published')
            ->where('z.registration_open', true)
            ->when($keyword !== '', fn ($query) => $query->where('v.title', 'like', '%'.$keyword.'%'))
            ->when($categoryId, fn ($query, $id) => $query->where('z.category_id', $id))
            ->select('z.id', 'z.quiz_kind', 'v.title', 'v.description', 'v.assessment_type', 'v.duration_minutes', 'v.max_attempts',
                'v.question_count', 'v.total_points', 'v.pass_score_percentage', 'v.draw_rules', 'c.name as category_name')
            ->selectSub($this->stageCount(), 'stage_count')
            ->selectSub($this->hasVariants(), 'has_variants')
            ->orderBy('v.title');
    }

    /** The stages of the version `v` (Bài thi tổ hợp, ADR-0036 D5); 0 for a single quiz. */
    /** Câu tương đương (ADR-0042 D10): whether the version `v` changes questions from one attempt to the next. */
    private function hasVariants(): \Closure
    {
        return fn ($query) => $query->from(AssessmentQuizPublishService::VERSION_QUESTIONS_TABLE.' as vv')->selectRaw('count(*) > 0')
            ->whereColumn('vv.quiz_version_id', 'v.id')->whereColumn('vv.customer_id', 'v.customer_id')
            ->whereNotNull('vv.variant_slot')->whereColumn('vv.variant_slot', '<>', 'vv.sort_order');
    }

    private function stageCount(): \Closure
    {
        return fn ($query) => $query->from(AssessmentCompositeService::VERSION_STAGES_TABLE.' as vs')->selectRaw('count(*)')
            ->whereColumn('vs.quiz_version_id', 'v.id')->whereColumn('vs.customer_id', 'v.customer_id');
    }

    /** Categories that have at least one open quiz, for the catalog filter. */
    public function catalogCategories(int $customerId): Collection
    {
        return DB::table(AssessmentCategoryService::TABLE.' as c')
            ->where('c.customer_id', $customerId)
            ->whereExists(fn ($query) => $query->from(AssessmentQuizService::TABLE.' as z')
                ->whereColumn('z.category_id', 'c.id')->whereColumn('z.customer_id', 'c.customer_id')
                ->where('z.status', 'published')->where('z.registration_open', true))
            ->orderBy('c.name')
            ->get(['c.id', 'c.name']);
    }

    /**
     * The student's active registrations outside a Lượt giao (self-registered, or granted before ADR-0036 D4), keyed by
     * quiz id: what the catalogue's register button stands for.
     *
     * @return Collection<int, object>
     */
    public function activeRegistrations(int $customerId, int $studentId): Collection
    {
        return DB::table(AssessmentRegistrationService::TABLE)
            ->where('customer_id', $customerId)->where('student_id', $studentId)->where('status', 'active')->whereNull('assignment_id')
            ->get(['id', 'quiz_id'])->keyBy('quiz_id');
    }

    /**
     * The quizzes the student registered for themselves and can no longer take that way (used up or cancelled): a quiz
     * is registered for once (ADR-0036 Amendment 1.7, D4.9), so the catalogue offers no register button for them.
     *
     * @return Collection<int, int> quiz ids
     */
    public function spentRegistrations(int $customerId, int $studentId): Collection
    {
        return DB::table(AssessmentRegistrationService::TABLE)
            ->where('customer_id', $customerId)->where('student_id', $studentId)->where('source', 'self_registered')
            ->where('status', '!=', 'active')->distinct()->pluck('quiz_id')->map(fn ($id) => (int) $id);
    }

    /**
     * Free self-registration to a quiz that is published and open (D7). Returns the registration; an existing active
     * one is returned as is, so registering twice is harmless. A student registers for a quiz once (ADR-0036
     * Amendment 1.7, D4.9): when that registration is used up or cancelled, more attempts come from a teacher giving
     * the quiz (a Lượt giao), so the number of attempts is a real limit.
     */
    public function register(int $customerId, User $student, int $quizId): int
    {
        abort_unless($student->role === 'student' && (int) $student->customer_id === $customerId, 403);

        return DB::transaction(function () use ($customerId, $student, $quizId): int {
            $quiz = DB::table(AssessmentQuizService::TABLE)->where('customer_id', $customerId)->where('id', $quizId)->lockForUpdate()->first();
            abort_if(! $quiz, 404);
            if ($quiz->status !== 'published' || ! $quiz->registration_open || $quiz->current_version_id === null) {
                throw ValidationException::withMessages(['quiz' => __('lf.LF_assessment_learner_error_closed')]);
            }

            // A Lượt giao of the same quiz is a registration of its own (ADR-0036 D4): it does not count here.
            $active = DB::table(AssessmentRegistrationService::TABLE)->where('customer_id', $customerId)
                ->where('quiz_id', $quizId)->where('student_id', $student->id)->where('status', 'active')
                ->whereNull('assignment_id')->value('id');
            if ($active) {
                return (int) $active;
            }
            if (DB::table(AssessmentRegistrationService::TABLE)->where('customer_id', $customerId)->where('quiz_id', $quizId)
                ->where('student_id', $student->id)->where('source', 'self_registered')->exists()) {
                throw ValidationException::withMessages(['quiz' => __('lf.LF_assessment_learner_error_registered_once')]);
            }

            $now = now();

            return DB::table(AssessmentRegistrationService::TABLE)->insertGetId([
                'customer_id' => $customerId,
                'quiz_id' => $quizId,
                'student_id' => $student->id,
                'source' => 'self_registered',
                'status' => 'active',
                'attempts_used' => 0,
                'registered_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        });
    }

    /**
     * "Bài kiểm tra của tôi": every registration of the student with its quiz (as currently published, or for a Lượt giao the
     * version it froze) and its attempts, active ones first. A class assignment the student has not received yet is
     * given first (ADR-0036 D4.1). `assignment_issue` says why an assigned one cannot start now (not open, closed,
     * left the class), or null.
     *
     * @return Collection<int, object>
     */
    public function myRegistrations(int $customerId, int $studentId): Collection
    {
        $this->assignments->syncStudent($customerId, $studentId);

        $registrations = DB::table(AssessmentRegistrationService::TABLE.' as r')
            ->join(AssessmentQuizService::TABLE.' as z', function ($join): void {
                $join->on('z.id', '=', 'r.quiz_id')->on('z.customer_id', '=', 'r.customer_id');
            })
            ->leftJoin(AssessmentAssignmentService::TABLE.' as qa', function ($join): void {
                $join->on('qa.id', '=', 'r.assignment_id')->on('qa.customer_id', '=', 'r.customer_id');
            })
            ->leftJoin(AssessmentQuizService::VERSIONS_TABLE.' as v', function ($join): void {
                $join->on('v.id', '=', DB::raw('COALESCE(qa.quiz_version_id, z.current_version_id)'))->on('v.customer_id', '=', 'z.customer_id');
            })
            // Its Danh mục, for "Lọc" of "Bài thi của tôi".
            ->leftJoin(AssessmentCategoryService::TABLE.' as cat', function ($join): void {
                $join->on('cat.id', '=', 'z.category_id')->on('cat.customer_id', '=', 'z.customer_id');
            })
            ->where('r.customer_id', $customerId)
            ->where('r.student_id', $studentId)
            ->selectSub($this->stageCount(), 'stage_count')
            ->selectSub($this->hasVariants(), 'has_variants')
            ->addSelect('r.*', 'cat.name as category_name', 'z.status as quiz_status', 'z.registration_open', 'z.quiz_kind', 'v.title', 'v.assessment_type',
                'v.duration_minutes', 'v.max_attempts', 'v.question_count', 'v.total_points', 'v.draw_rules',
                'qa.status as assignment_status', 'qa.target_type as assignment_target', 'qa.cohort_id as assignment_cohort_id',
                'qa.opens_at as assignment_opens_at', 'qa.due_at as assignment_due_at', 'qa.lock_after_due as assignment_lock')
            ->orderByRaw("CASE r.status WHEN 'active' THEN 0 WHEN 'exhausted' THEN 1 ELSE 2 END")
            ->orderByDesc('r.registered_at')
            ->orderByDesc('r.id')
            ->get();

        $attempts = DB::table(AssessmentAttemptService::TABLE.' as a')
            ->join(AssessmentQuizService::VERSIONS_TABLE.' as v', 'v.id', '=', 'a.quiz_version_id')
            ->where('a.customer_id', $customerId)->where('a.user_id', $studentId)
            ->whereIn('a.quiz_registration_id', $registrations->pluck('id'))->orderBy('a.attempt_no')
            // Luyện tập shows no score (ADR-0036 Amendment 1.25): its attempts compare by questions right (rà UI 2026-12-15).
            ->selectSub(DB::table(AssessmentAttemptService::ANSWERS_TABLE.' as ans')->selectRaw('count(*)')->whereColumn('ans.attempt_id', 'a.id')
                ->where('ans.is_correct', true), 'right_count')
            ->addSelect(['a.*', 'v.show_result_mode', 'v.assessment_type', 'v.question_count'])
            ->get()
            ->each(fn (object $attempt) => $attempt->visible = $this->visibility($attempt, $attempt))
            ->groupBy('quiz_registration_id');

        return $registrations->each(function (object $registration) use ($attempts, $customerId, $studentId): void {
            $registration->attempts = $attempts->get($registration->id, collect())->values();
            $registration->assignment_issue = null;
            if ($registration->assignment_id && $registration->status === 'active' && $registration->assessment_type) {
                $registration->assignment_issue = $this->assignments->startIssue($customerId, (object) [
                    'status' => $registration->assignment_status, 'opens_at' => $registration->assignment_opens_at,
                    'due_at' => $registration->assignment_due_at, 'lock_after_due' => (bool) $registration->assignment_lock,
                    'target_type' => $registration->assignment_target, 'cohort_id' => $registration->assignment_cohort_id,
                ], $registration->assessment_type, $studentId, $registration->personal_due_at);
            }
            // Hạn riêng (ADR-0036 Amendment 1.15, D4.16): the later of the assignment's due time and the student's own.
            $registration->assignment_due_at = AssessmentAssignmentService::dueFor($registration->assignment_due_at, $registration->personal_due_at);
            foreach ($registration->attempts as $attempt) {
                $attempt->late = AssessmentAssignmentService::isLate($registration->assessment_type, $registration->assignment_due_at, $attempt->submitted_at);
            }
        });
    }

    public function registration(int $customerId, int $studentId, int $registrationId): object
    {
        $registration = DB::table(AssessmentRegistrationService::TABLE)->where('customer_id', $customerId)
            ->where('student_id', $studentId)->where('id', $registrationId)->first();
        abort_if(! $registration, 404);

        return $registration;
    }

    /** One of the student's own attempts. An open attempt past its deadline is ended (time out) before it is returned. */
    public function attempt(int $customerId, int $studentId, int $attemptId): object
    {
        $attempt = DB::table(AssessmentAttemptService::TABLE)->where('customer_id', $customerId)
            ->where('user_id', $studentId)->where('id', $attemptId)->first();
        abort_if(! $attempt, 404);
        // ADR-0036 Amendment 1.13 (D4.15): an attempt whose registration was cancelled and is still open (its close
        // failed or is on the way) ends now, before anything else reads it.
        $registrationId = $attempt->quiz_registration_id ?? null;
        if (! $registrationId && $attempt->attempt_stage_id) {
            $registrationId = DB::table(AssessmentAttemptService::TABLE)->where('customer_id', $customerId)
                ->where('id', DB::table(AssessmentCompositeAttemptService::STAGES_TABLE)->where('customer_id', $customerId)
                    ->where('id', $attempt->attempt_stage_id)->value('attempt_id'))->value('quiz_registration_id');
        }
        if ($registrationId && DB::table(AssessmentRegistrationService::TABLE)->where('customer_id', $customerId)
            ->where('id', $registrationId)->value('status') === 'cancelled') {
            $this->attempts->closeForCancelledRegistrations($customerId, [(int) $registrationId]);
            $attempt = DB::table(AssessmentAttemptService::TABLE)->where('id', $attemptId)->first();
        }
        // A Bài thi tổ hợp, or an attempt of one of its stages, moves with its stages (ADR-0036 D5.3).
        $compositeId = $this->compositeOf($customerId, $attempt);
        if ($compositeId !== null) {
            $this->composites->sync($customerId, $compositeId);

            return DB::table(AssessmentAttemptService::TABLE)->where('id', $attemptId)->first();
        }

        return $this->isOverdue($attempt) ? $this->timeOut($customerId, $attempt) : $attempt;
    }

    /** The composite attempt this one is or belongs to, or null for a plain attempt. */
    private function compositeOf(int $customerId, object $attempt): ?int
    {
        if ($attempt->attempt_stage_id) {
            return (int) DB::table(AssessmentCompositeAttemptService::STAGES_TABLE)->where('customer_id', $customerId)
                ->where('id', $attempt->attempt_stage_id)->value('attempt_id');
        }

        return DB::table(AssessmentCompositeAttemptService::STAGES_TABLE)->where('customer_id', $customerId)
            ->where('attempt_id', $attempt->id)->exists() ? (int) $attempt->id : null;
    }

    /** Ends every open attempt of the student whose time is up, so lists never show a stale "in progress". */
    public function closeOverdue(int $customerId, int $studentId): void
    {
        $open = DB::table(AssessmentAttemptService::TABLE)->where('customer_id', $customerId)->where('user_id', $studentId)
            ->where('status', 'in_progress')->whereNotNull('deadline_at')->get();
        foreach ($open as $attempt) {
            $compositeId = $this->compositeOf($customerId, $attempt);
            if ($compositeId === null) {
                if ($this->isOverdue($attempt)) {
                    $this->timeOut($customerId, $attempt);
                }
            } elseif ($compositeId === (int) $attempt->id) {
                $this->composites->sync($customerId, $compositeId);
            }
        }
    }

    /** Closes an overdue attempt; a concurrent request that closed it first is not an error. */
    private function timeOut(int $customerId, object $attempt): object
    {
        try {
            return $this->attempts->submit($customerId, (int) $attempt->id, 'timeout');
        } catch (ValidationException) {
            return DB::table(AssessmentAttemptService::TABLE)->where('id', $attempt->id)->first();
        }
    }

    /** Past the deadline and its grace: saving is refused, so the attempt can only be closed. */
    public function isOverdue(object $attempt): bool
    {
        return $attempt->status === 'in_progress' && $attempt->deadline_at !== null
            && now()->getTimestamp() > strtotime((string) $attempt->deadline_at) + (int) config('assessment.deadline_grace_seconds', 30);
    }

    /**
     * What the student may see of a finished attempt (D12): `score` (their total), `answers` (correct answers,
     * explanations and per-question scores) and `feedback` (teacher comments).
     *
     * `$answersAt` (answersReleaseAt()) holds the answers and the feedback of an exam being given until its assignment
     * has closed for everyone (ADR-0036 Amendment 1.7, D4.8): the score follows the mode, and `answers_at` tells the
     * page when the rest comes. The lists that show a score only do not pass it.
     *
     * Luyện tập shows no score at all (ADR-0036 Amendment 1.25): right or wrong and the answers, never points.
     *
     * @return array{score: bool, answers: bool, feedback: bool, answers_at: CarbonInterface|null}
     */
    public function visibility(object $attempt, object $version, ?CarbonInterface $answersAt = null): array
    {
        $graded = $attempt->status === 'graded';
        $visible = match ($version->show_result_mode) {
            'immediately' => ['score' => true, 'answers' => true, 'feedback' => true],
            'after_grading' => ['score' => $graded, 'answers' => $graded, 'feedback' => $graded],
            'score_only' => ['score' => $graded, 'answers' => false, 'feedback' => $graded],
            default => ['score' => false, 'answers' => false, 'feedback' => false],
        };
        if (($version->assessment_type ?? null) === 'practice') {
            $visible['score'] = false;
        }
        // Held only while something would be shown: "Chỉ hiện điểm" and "Không hiện" promise no answers at all.
        $held = $answersAt !== null && now()->lt($answersAt) && $version->show_result_mode !== 'hidden';

        return $held
            ? ['score' => $visible['score'], 'answers' => false, 'feedback' => false, 'answers_at' => in_array($version->show_result_mode, ['immediately', 'after_grading'], true) ? $answersAt : null]
            : $visible + ['answers_at' => null];
    }

    /**
     * D4.8: the answers of an exam given through a Lượt giao with a closing time wait until nobody can still be
     * sitting it: the closing time plus the exam's duration and the grace of a late submit (an attempt started in the
     * last minute runs its full time, D4.3). Null when nothing holds the answers: an exercise or a practice quiz, an
     * exam the student registered for, a quiz of a course, or an assignment made without a closing time before D4.8.
     * Worked out from the assignment each time, so a changed closing time moves it.
     */
    public function answersReleaseAt(int $customerId, object $attempt, object $version): ?CarbonInterface
    {
        if ($version->assessment_type !== 'exam' || ($attempt->quiz_registration_id ?? null) === null) {
            return null;
        }
        $assignment = DB::table(AssessmentRegistrationService::TABLE.' as r')
            ->join(AssessmentAssignmentService::TABLE.' as qa', function ($join): void {
                $join->on('qa.id', '=', 'r.assignment_id')->on('qa.customer_id', '=', 'r.customer_id');
            })
            ->where('r.customer_id', $customerId)->where('r.id', $attempt->quiz_registration_id)->first(['qa.id', 'qa.due_at']);
        // Closed for everyone (D4.8): after the latest hạn riêng too (Amendment 1.15, D4.16).
        $dueAt = $assignment?->due_at === null ? null : AssessmentAssignmentService::dueFor($assignment->due_at, DB::table(AssessmentRegistrationService::TABLE)
            ->where('customer_id', $customerId)->where('assignment_id', $assignment->id)->max('personal_due_at'));

        if ($dueAt === null) {
            return null;
        }
        $grace = (int) config('assessment.deadline_grace_seconds', 30);
        $release = Carbon::parse($dueAt)->addMinutes((int) ($version->duration_minutes ?? 0))->addSeconds($grace);
        // Cộng giờ (D4.16.1) can keep an attempt open past that: the answers wait for it too.
        $extended = DB::table(AssessmentAttemptService::TABLE.' as a')
            ->join(AssessmentRegistrationService::TABLE.' as r', function ($join): void {
                $join->on('r.id', '=', 'a.quiz_registration_id')->on('r.customer_id', '=', 'a.customer_id');
            })
            ->where('a.customer_id', $customerId)->where('r.assignment_id', $assignment->id)
            ->where('a.status', 'in_progress')->max('a.deadline_at');
        $extended = $extended === null ? null : Carbon::parse($extended)->addSeconds($grace);

        return $extended !== null && $extended->gt($release) ? $extended : $release;
    }
}
