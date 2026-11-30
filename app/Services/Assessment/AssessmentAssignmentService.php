<?php

namespace App\Services\Assessment;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Lượt giao (ADR-0036 D4, core_assessment_quiz_assignments): one quiz version given to a class or to students picked
 * by hand, with a start time and a due / closing time. Every student of an assignment holds a registration with
 * `source = assigned`; taking, grading and statistics go through that registration as before.
 *
 * Admins assign any quiz to any active class and student; teachers assign the quizzes they made to the classes they
 * teach (primary_teacher or teacher) and their students. A student who joins a class later gets the registration when
 * they open their pages (syncStudent()), so Course never calls into Assessment.
 */
final class AssessmentAssignmentService
{
    public const TABLE = 'core_assessment_quiz_assignments';

    public const TARGETS = ['cohort', 'students'];

    /** Teacher roles of a class that may assign to it (Owner 2026-11-27: không gồm trợ giảng). */
    private const TEACHING_ROLES = ['primary_teacher', 'teacher'];

    public function __construct(
        private readonly AssessmentQuizService $quizzes,
        private readonly AssessmentRegistrationService $registrations,
    ) {}

    /** Assignments this user may see, joined to their quiz as `z`: admins the tenant, teachers their own quizzes'. */
    public function scoped(int $customerId, User $user, string $alias = 'qa'): Builder
    {
        return DB::table(self::TABLE.' as '.$alias)
            ->join(AssessmentQuizService::TABLE.' as z', function ($join) use ($alias): void {
                $join->on('z.id', '=', $alias.'.quiz_id')->on('z.customer_id', '=', $alias.'.customer_id');
            })
            ->where($alias.'.customer_id', $customerId)
            ->when($user->role !== 'customer_admin', fn ($query) => $query->where('z.created_by', $user->id));
    }

    public function find(int $customerId, User $user, int $id, bool $lock = false): object
    {
        $assignment = $this->scoped($customerId, $user)->where('qa.id', $id)
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->first(['qa.*', 'z.title as quiz_title']);
        abort_if(! $assignment, 404);

        return $assignment;
    }

    /** Active classes this user may assign to, by name. */
    public function cohorts(int $customerId, User $user): Collection
    {
        return DB::table('core_course_cohorts as c')
            ->where('c.customer_id', $customerId)->where('c.status', 'active')
            ->when($user->role !== 'customer_admin', fn ($query) => $query->whereExists(fn ($query) => $query->selectRaw('1')
                ->from('core_course_cohort_teachers as ct')->whereColumn('ct.cohort_id', 'c.id')->whereColumn('ct.customer_id', 'c.customer_id')
                ->where('ct.teacher_id', $user->id)->where('ct.status', 'active')->whereIn('ct.role', self::TEACHING_ROLES)))
            ->orderBy('c.name')
            ->get(['c.id', 'c.name', 'c.code']);
    }

    /** Students this user may pick by hand: admins every active student, teachers the members of their classes. */
    public function students(int $customerId, User $user): Builder
    {
        $students = $this->registrations->students($customerId);
        if ($user->role === 'customer_admin') {
            return $students;
        }

        $cohortIds = $this->cohorts($customerId, $user)->pluck('id')->all();

        return $students->whereIn('id', fn ($query) => $this->memberQuery($query, $customerId, $cohortIds ?: [0]));
    }

    /** @return list<int> active members of the class who are active students */
    public function members(int $customerId, int $cohortId): array
    {
        return $this->registrations->students($customerId)
            ->whereIn('id', fn ($query) => $this->memberQuery($query, $customerId, [$cohortId]))
            ->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * Gives the quiz's current version to a class or to picked students; every student gets a registration.
     *
     * @param  array{quiz_id: int, target_type: string, cohort_id: int|null, student_ids: list<int>, opens_at: Carbon|null,
     *     due_at: Carbon|null, lock_after_due: bool, note: string|null, series_id?: int, series_date?: string}  $data
     * @return array{id: int, assigned: int}
     */
    public function create(int $customerId, User $user, array $data): array
    {
        return DB::transaction(function () use ($customerId, $user, $data): array {
            $quiz = $this->quizzes->find($customerId, $user, $data['quiz_id'], true);
            if ($quiz->status !== 'published' || $quiz->current_version_id === null) {
                throw ValidationException::withMessages(['quiz_id' => __('lf.LF_assessment_registration_error_quiz_not_published')]);
            }
            $version = DB::table(AssessmentQuizService::VERSIONS_TABLE)->where('customer_id', $customerId)
                ->where('id', $quiz->current_version_id)->first();
            // D4.10 (Amendment 1.7): an exam is either open for anyone to register or given, never both at once, so
            // nobody sits the given exam after trying the same paper on their own.
            if ($version->assessment_type === 'exam' && $quiz->registration_open) {
                throw ValidationException::withMessages(['quiz_id' => __('lf.LF_assessment_assignment_error_exam_open')]);
            }
            $now = now();
            $opensAt = $data['opens_at'] ?? $now;
            $this->assertWindow($version->assessment_type, $opensAt, $data['due_at'], $data['lock_after_due']);

            if ($data['target_type'] === 'cohort') {
                $cohortId = (int) $data['cohort_id'];
                if (! $this->cohorts($customerId, $user)->contains('id', $cohortId)) {
                    throw ValidationException::withMessages(['cohort_id' => __('lf.LF_assessment_assignment_error_cohort')]);
                }
                DB::table('core_course_cohorts')->where('customer_id', $customerId)->where('id', $cohortId)->lockForUpdate()->first();
                $studentIds = $this->members($customerId, $cohortId);
            } else {
                $cohortId = null;
                $studentIds = $this->allowedStudents($customerId, $user, $data['student_ids']);
            }

            $id = DB::table(self::TABLE)->insertGetId([
                'customer_id' => $customerId,
                'quiz_id' => $quiz->id,
                'quiz_version_id' => $version->id,
                'target_type' => $data['target_type'],
                'cohort_id' => $cohortId,
                'opens_at' => $opensAt,
                'due_at' => $data['due_at'],
                'lock_after_due' => $data['lock_after_due'],
                'status' => 'active',
                'assigned_by' => $user->id,
                'note' => $data['note'],
                // One date of a chuỗi giao lặp (ADR-0036 Amendment 1.4, D4.7), made by AssessmentAssignmentSeriesService.
                'series_id' => $data['series_id'] ?? null,
                'series_date' => $data['series_date'] ?? null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $this->register($customerId, $id, (int) $quiz->id, $studentIds, $now);

            return ['id' => $id, 'assigned' => count($studentIds)];
        });
    }

    /**
     * Adds students to an assignment picked by hand. Who already holds an active registration of it is skipped.
     *
     * @param  list<int>  $studentIds
     * @return array{assigned: int, skipped: int}
     */
    public function addStudents(int $customerId, User $user, int $id, array $studentIds): array
    {
        return DB::transaction(function () use ($customerId, $user, $id, $studentIds): array {
            $assignment = $this->lockActive($customerId, $user, $id);
            if ($assignment->target_type !== 'students') {
                throw ValidationException::withMessages(['student_ids' => __('lf.LF_assessment_assignment_error_not_manual')]);
            }
            $allowed = $this->allowedStudents($customerId, $user, $studentIds);
            $holding = DB::table(AssessmentRegistrationService::TABLE)->where('customer_id', $customerId)
                ->where('assignment_id', $id)->where('status', 'active')->whereIn('student_id', $allowed)
                ->pluck('student_id')->map(fn ($studentId) => (int) $studentId)->all();
            $new = array_values(array_diff($allowed, $holding));
            $this->register($customerId, $id, (int) $assignment->quiz_id, $new, now());

            return ['assigned' => count($new), 'skipped' => count($allowed) - count($new)];
        });
    }

    /**
     * Changes the times of an active assignment. Open attempts of an assignment locked at its due time follow the new
     * due time (core_assessment_attempts Amendment D4).
     *
     * @param  array{opens_at: Carbon, due_at: Carbon|null, lock_after_due: bool, note: string|null}  $data
     */
    public function update(int $customerId, User $user, int $id, array $data): void
    {
        DB::transaction(function () use ($customerId, $user, $id, $data): void {
            $assignment = $this->lockActive($customerId, $user, $id);
            $version = $this->version($customerId, $assignment);
            $this->assertWindow($version->assessment_type, $data['opens_at'], $data['due_at'], $data['lock_after_due'], $assignment->due_at !== null);

            $now = now();
            // Nhắc (ADR-0037 D4.6): an opening moved to the future is announced again then; a changed due time is
            // reminded of again by the new one.
            $oldDue = $assignment->due_at ? Carbon::parse($assignment->due_at) : null;
            $dueChanged = ($oldDue === null) !== ($data['due_at'] === null) || ($oldDue !== null && ! $oldDue->eq($data['due_at']));
            $reopened = ! Carbon::parse($assignment->opens_at)->eq($data['opens_at']) && $data['opens_at']->gt($now);
            DB::table(self::TABLE)->where('customer_id', $customerId)->where('id', $id)->update([
                'opens_at' => $data['opens_at'],
                'due_at' => $data['due_at'],
                'lock_after_due' => $data['lock_after_due'],
                'note' => $data['note'],
                'open_notified_at' => $reopened ? null : $assignment->open_notified_at,
                'due_notified_at' => $dueChanged || $data['due_at'] === null ? null : $assignment->due_notified_at,
                'updated_at' => $now,
            ]);

            $assignment->due_at = $data['due_at'];
            $assignment->lock_after_due = $data['lock_after_due'];
            DB::table(AssessmentAttemptService::TABLE.' as a')
                ->join(AssessmentRegistrationService::TABLE.' as r', function ($join): void {
                    $join->on('r.id', '=', 'a.quiz_registration_id')->on('r.customer_id', '=', 'a.customer_id');
                })
                ->where('a.customer_id', $customerId)->where('r.assignment_id', $id)->where('a.status', 'in_progress')
                ->lockForUpdate()->get(['a.id', 'a.started_at'])
                ->each(fn (object $attempt) => DB::table(AssessmentAttemptService::TABLE)->where('id', $attempt->id)->update([
                    'deadline_at' => $this->deadline($assignment, $version, Carbon::parse($attempt->started_at)),
                    'updated_at' => $now,
                ]));
        });
    }

    /** Cancels the assignment and its active registrations; attempts already made stay as they are. */
    public function cancel(int $customerId, User $user, int $id): void
    {
        DB::transaction(function () use ($customerId, $user, $id): void {
            $this->lockActive($customerId, $user, $id);
            $now = now();
            DB::table(self::TABLE)->where('customer_id', $customerId)->where('id', $id)->update([
                'status' => 'cancelled', 'cancelled_at' => $now, 'cancelled_by' => $user->id, 'updated_at' => $now,
            ]);
            DB::table(AssessmentRegistrationService::TABLE)->where('customer_id', $customerId)->where('assignment_id', $id)
                ->where('status', 'active')->update([
                    'status' => 'cancelled', 'cancelled_at' => $now, 'cancelled_by' => $user->id, 'updated_at' => $now,
                ]);
        });
    }

    /**
     * D4.1: a student who joined a class after it was given a quiz receives it while the assignment is active and not
     * past its due time. Runs when the student opens their pages; the unique key keeps two requests from doubling it.
     */
    public function syncStudent(int $customerId, int $studentId): void
    {
        $now = now();
        $missing = DB::table(self::TABLE.' as qa')
            ->where('qa.customer_id', $customerId)->where('qa.status', 'active')->where('qa.target_type', 'cohort')
            ->where(fn ($query) => $query->whereNull('qa.due_at')->orWhere('qa.due_at', '>', $now))
            ->whereIn('qa.cohort_id', fn ($query) => $query->select('m.cohort_id')->from('core_course_cohort_students as m')
                ->where('m.customer_id', $customerId)->where('m.student_id', $studentId)->where('m.status', 'active')->whereNull('m.left_at'))
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from(AssessmentRegistrationService::TABLE.' as r')
                ->whereColumn('r.assignment_id', 'qa.id')->whereColumn('r.customer_id', 'qa.customer_id')->where('r.student_id', $studentId))
            ->get(['qa.id', 'qa.quiz_id']);

        foreach ($missing as $assignment) {
            try {
                $this->register($customerId, (int) $assignment->id, (int) $assignment->quiz_id, [$studentId], $now);
            } catch (UniqueConstraintViolationException) {
                // Another request of the same student made it first.
            }
        }
    }

    /**
     * Why the student cannot start a new attempt of an assigned registration now, or null (Amendment D4 of
     * core_assessment_quiz_registrations): not open yet, closed (Đề thi past its closing time, Bài tập locked at its
     * due time), cancelled, or the student left the class.
     *
     * @return array{reason: string, at: Carbon|null}|null
     */
    public function startIssue(int $customerId, object $assignment, string $assessmentType, int $studentId): ?array
    {
        $now = now();
        $dueAt = $assignment->due_at ? Carbon::parse($assignment->due_at) : null;

        return match (true) {
            $assignment->status !== 'active' => ['reason' => 'cancelled', 'at' => null],
            $now->lt(Carbon::parse($assignment->opens_at)) => ['reason' => 'not_open', 'at' => Carbon::parse($assignment->opens_at)],
            $dueAt !== null && $now->gte($dueAt) && ($assessmentType === 'exam' || $assignment->lock_after_due) => ['reason' => 'closed', 'at' => $dueAt],
            $assignment->target_type === 'cohort' && ! $this->isMember($customerId, (int) $assignment->cohort_id, $studentId) => ['reason' => 'left_class', 'at' => null],
            default => null,
        };
    }

    /**
     * deadline_at of a new attempt: the version's duration as always; a Bài tập locked at its due time also stops there.
     * Đề thi runs its full duration past its closing time (D4.3).
     */
    public function deadline(object $assignment, object $version, Carbon $startedAt): ?Carbon
    {
        $deadline = $version->duration_minutes ? $startedAt->copy()->addMinutes((int) $version->duration_minutes) : null;
        if ($version->assessment_type !== 'exercise' || ! $assignment->lock_after_due || ! $assignment->due_at) {
            return $deadline;
        }
        $dueAt = Carbon::parse($assignment->due_at);

        return $deadline === null || $dueAt->lt($deadline) ? $dueAt : $deadline;
    }

    /**
     * "Nộp muộn" (D4.2): a Bài tập attempt of an assigned registration submitted after the assignment's due time. An
     * Đề thi may run past its closing time (D4.3), so it is never late.
     */
    public static function isLate(?string $assessmentType, ?string $dueAt, ?string $submittedAt): bool
    {
        return $assessmentType === 'exercise' && $dueAt !== null && $submittedAt !== null && strtotime($submittedAt) > strtotime($dueAt);
    }

    public function version(int $customerId, object $assignment): object
    {
        return DB::table(AssessmentQuizService::VERSIONS_TABLE)->where('customer_id', $customerId)
            ->where('id', $assignment->quiz_version_id)->first();
    }

    /**
     * The students of an assignment with how far each has come: its registrations, and for a class the active members
     * who have not opened their pages yet (no registration).
     *
     * @return Collection<int, object>
     */
    public function progress(int $customerId, object $assignment): Collection
    {
        $rows = DB::table(AssessmentRegistrationService::TABLE.' as r')
            ->join('users as s', 's.id', '=', 'r.student_id')
            ->where('r.customer_id', $customerId)->where('r.assignment_id', $assignment->id)
            ->orderBy('s.name')
            ->get(['r.id as registration_id', 'r.status as registration_status', 'r.attempts_used', 's.id as student_id', 's.name', 's.email']);
        $attempts = DB::table(AssessmentAttemptService::TABLE)->where('customer_id', $customerId)
            ->whereIn('quiz_registration_id', $rows->pluck('registration_id'))->orderBy('attempt_no')
            ->get(['id', 'quiz_registration_id', 'status', 'grading_status', 'score', 'max_score', 'submitted_at'])
            ->groupBy('quiz_registration_id');
        $type = $this->version($customerId, $assignment)->assessment_type;
        $rows->each(function (object $row) use ($attempts, $assignment, $type): void {
            $row->attempts = $attempts->get($row->registration_id, collect())->values();
            $last = $row->attempts->last();
            $row->last = $last;
            $row->late = $last !== null && self::isLate($type, $assignment->due_at, $last->submitted_at);
        });

        if ($assignment->target_type === 'cohort') {
            $known = $rows->pluck('student_id')->map(fn ($id) => (int) $id)->all();
            $waiting = array_diff($this->members($customerId, (int) $assignment->cohort_id), $known);
            if ($waiting !== []) {
                $rows = $rows->concat(DB::table('users')->whereIn('id', $waiting)->orderBy('name')->get(['id as student_id', 'name', 'email'])
                    ->each(function (object $row): void {
                        $row->registration_id = null;
                        $row->registration_status = null;
                        $row->attempts_used = 0;
                        $row->attempts = collect();
                        $row->last = null;
                        $row->late = false;
                    }));
            }
        }

        // D4.11 (Amendment 1.7): who sat this quiz before, outside this assignment (registered for it on their own, an
        // earlier assignment, a course), so the teacher knows when a paper is used again.
        $earlier = DB::table(AssessmentAttemptService::TABLE)->where('customer_id', $customerId)->where('quiz_id', $assignment->quiz_id)
            ->whereIn('user_id', $rows->pluck('student_id'))->where('status', '!=', 'in_progress')
            ->where(fn ($query) => $query->whereNull('quiz_registration_id')
                ->orWhereNotIn('quiz_registration_id', $rows->pluck('registration_id')->filter()->values()))
            ->selectRaw('user_id, COUNT(*) as attempts')->groupBy('user_id')->pluck('attempts', 'user_id');
        $rows->each(fn (object $row) => $row->earlier_attempts = (int) ($earlier[$row->student_id] ?? 0));

        return $rows->values();
    }

    private function lockActive(int $customerId, User $user, int $id): object
    {
        $assignment = $this->find($customerId, $user, $id, true);
        if ($assignment->status !== 'active') {
            throw ValidationException::withMessages(['assignment' => __('lf.LF_assessment_assignment_error_cancelled')]);
        }

        return $assignment;
    }

    /**
     * @param  list<int>  $studentIds
     * @return list<int>
     */
    private function allowedStudents(int $customerId, User $user, array $studentIds): array
    {
        $studentIds = array_values(array_unique(array_map('intval', $studentIds)));
        $allowed = $studentIds === [] ? [] : $this->students($customerId, $user)->whereIn('id', $studentIds)
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
        if ($studentIds === [] || count($allowed) !== count($studentIds)) {
            throw ValidationException::withMessages(['student_ids' => __('lf.LF_assessment_registration_error_student')]);
        }
        sort($allowed);

        return $allowed;
    }

    /**
     * D4.2, D4.3, D3: an exam has no lock (its closing time always holds), practice has no due time, a lock needs one,
     * and the due time comes after the start. D4.8 (Amendment 1.7): an exam is given with a closing time, the moment
     * its answers wait for; `$examNeedsClose` is off only for an assignment made before that rule and still without one.
     */
    public function assertWindow(string $assessmentType, Carbon $opensAt, ?Carbon $dueAt, bool $lock, bool $examNeedsClose = true): void
    {
        $error = match (true) {
            $assessmentType === 'exam' && $dueAt === null && $examNeedsClose => ['due_at', 'exam_needs_close'],
            $dueAt !== null && $dueAt->lte($opensAt) => ['due_at', 'window'],
            $assessmentType === 'practice' && ($dueAt !== null || $lock) => ['due_at', 'practice'],
            $assessmentType === 'exam' && $lock => ['lock_after_due', 'exam_lock'],
            $lock && $dueAt === null => ['lock_after_due', 'lock_needs_due'],
            default => null,
        };
        if ($error !== null) {
            throw ValidationException::withMessages([$error[0] => __('lf.LF_assessment_assignment_error_'.$error[1])]);
        }
    }

    /** @param  list<int>  $studentIds */
    private function register(int $customerId, int $assignmentId, int $quizId, array $studentIds, mixed $now): void
    {
        if ($studentIds === []) {
            return;
        }
        DB::table(AssessmentRegistrationService::TABLE)->insert(array_map(fn (int $studentId) => [
            'customer_id' => $customerId,
            'quiz_id' => $quizId,
            'student_id' => $studentId,
            'source' => 'assigned',
            'assignment_id' => $assignmentId,
            'status' => 'active',
            'attempts_used' => 0,
            'registered_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ], $studentIds));
    }

    private function isMember(int $customerId, int $cohortId, int $studentId): bool
    {
        return DB::table('core_course_cohort_students')->where('customer_id', $customerId)->where('cohort_id', $cohortId)
            ->where('student_id', $studentId)->where('status', 'active')->whereNull('left_at')->exists();
    }

    /** @param  list<int>  $cohortIds */
    private function memberQuery(Builder $query, int $customerId, array $cohortIds): void
    {
        $query->select('m.student_id')->from('core_course_cohort_students as m')
            ->where('m.customer_id', $customerId)->whereIn('m.cohort_id', $cohortIds)
            ->where('m.status', 'active')->whereNull('m.left_at');
    }
}
