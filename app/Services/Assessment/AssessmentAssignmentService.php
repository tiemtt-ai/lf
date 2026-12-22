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
 * Admins assign any quiz to any active class and student; teachers assign the quizzes they made, and the published
 * ones an admin made (đề chung, ADR-0036 Amendment 1.12 D4.13), to the classes they teach (primary_teacher or teacher)
 * and their students. A teacher sees the assignments of their quizzes, the ones they made and the ones given to a
 * class they teach (D4.12); only the one who made it and the admins change or cancel it (D4.14). A student who joins a class later gets the registration when
 * they open their pages (syncStudent()), so Course never calls into Assessment.
 */
final class AssessmentAssignmentService
{
    public const TABLE = 'core_assessment_quiz_assignments';

    /** Times are TIMESTAMP columns, which end on 19/01/2038: the forms take dates before this one. */
    public const DATES_BEFORE = '2038-01-01';

    public const TARGETS = ['cohort', 'students'];

    /** Teacher roles of a class that may assign to it (Owner 2026-11-27: không gồm trợ giảng). */
    private const TEACHING_ROLES = ['primary_teacher', 'teacher'];

    public function __construct(
        private readonly AssessmentQuizService $quizzes,
        private readonly AssessmentRegistrationService $registrations,
    ) {}

    /**
     * Assignments this user may see, joined to their quiz as `z`: admins the tenant; a teacher those of their quizzes,
     * those they made and those given to a class they teach (D4.12, D4.14.2).
     */
    public function scoped(int $customerId, User $user, string $alias = 'qa'): Builder
    {
        return DB::table(self::TABLE.' as '.$alias)
            ->join(AssessmentQuizService::TABLE.' as z', function ($join) use ($alias): void {
                $join->on('z.id', '=', $alias.'.quiz_id')->on('z.customer_id', '=', $alias.'.customer_id');
            })
            ->where($alias.'.customer_id', $customerId)
            ->when($user->role !== 'customer_admin', fn ($query) => $query->where(fn ($query) => $query
                ->where('z.created_by', $user->id)
                ->orWhere($alias.'.assigned_by', $user->id)
                ->orWhereIn($alias.'.cohort_id', self::taughtCohorts($customerId, (int) $user->id))));
    }

    /**
     * The classes a teacher teaches now (primary_teacher or teacher, active), as a subquery of ids: who sees a class's
     * assignments and their attempts (ADR-0036 Amendment 1.12, D4.12).
     */
    public static function taughtCohorts(int $customerId, int $teacherId): Builder
    {
        return DB::table('core_course_cohort_teachers')->select('cohort_id')->where('customer_id', $customerId)
            ->where('teacher_id', $teacherId)->where('status', 'active')->whereIn('role', self::TEACHING_ROLES);
    }

    /** D4.14.1: changing the times, adding students and cancelling are the one who made it and the admins'. */
    public static function manages(User $user, object $assignment): bool
    {
        return $user->role === 'customer_admin' || (int) $assignment->assigned_by === (int) $user->id;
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
            // Their own quizzes, and the đề chung of an admin for a teacher (D4.13).
            $quiz = $this->quizzes->findAssignable($customerId, $user, $data['quiz_id'], true);
            if ($quiz->status !== 'published' || $quiz->current_version_id === null) {
                throw ValidationException::withMessages(['quiz_id' => __('lf.LF_assessment_registration_error_quiz_not_published')]);
            }
            $version = DB::table(AssessmentQuizService::VERSIONS_TABLE)->where('customer_id', $customerId)
                ->where('id', $quiz->current_version_id)->first();
            // D4.10 (Amendment 1.7): an exam is either open for anyone to register or given, never both at once, so
            // nobody sits the given exam after trying the same paper on their own.
            if ($version->assessment_type === 'exam' && $quiz->registration_open) {
                throw ValidationException::withMessages(['quiz_id' => self::examOpenMessage($user, $quiz)]);
            }
            $now = now();
            $opensAt = $data['opens_at'] ?? $now;
            $this->assertWindow($version->assessment_type, $opensAt, $data['due_at'], $data['lock_after_due']);
            // Given already closed, nobody could start it (or everyone would be late): a wrong day picked. Editing may still
            // close one early.
            if ($data['due_at'] !== null && $data['due_at']->lte($now)) {
                throw ValidationException::withMessages(['due_at' => __('lf.LF_assessment_assignment_error_past')]);
            }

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
            $holding = $this->holding($customerId, $id, $allowed);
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
            // Given again (open, or reopened by a later due time) while open for registration: D4.10.
            if ($data['due_at'] === null || $data['due_at']->gt(now())) {
                $this->assertExamNotOpen($customerId, $user, $assignment, $version, 'due_at');
            }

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

            $before = clone $assignment;
            $assignment->due_at = $data['due_at'];
            $assignment->lock_after_due = $data['lock_after_due'];
            DB::table(AssessmentAttemptService::TABLE.' as a')
                ->join(AssessmentRegistrationService::TABLE.' as r', function ($join): void {
                    $join->on('r.id', '=', 'a.quiz_registration_id')->on('r.customer_id', '=', 'a.customer_id');
                })
                ->where('a.customer_id', $customerId)->where('r.assignment_id', $id)->where('a.status', 'in_progress')
                ->lockForUpdate()->get(['a.id', 'a.started_at', 'a.deadline_at', 'r.personal_due_at'])
                ->each(function (object $attempt) use ($assignment, $before, $version, $now): void {
                    $startedAt = Carbon::parse($attempt->started_at);
                    $deadline = $this->deadline($assignment, $version, $startedAt, $attempt->personal_due_at);
                    // Cộng giờ (D4.16.1) lives only in deadline_at: what it holds beyond the old rule stays on top of the new one.
                    $old = $this->deadline($before, $version, $startedAt, $attempt->personal_due_at);
                    $added = $old !== null && $attempt->deadline_at !== null ? max(0, Carbon::parse($attempt->deadline_at)->getTimestamp() - $old->getTimestamp()) : 0;
                    DB::table(AssessmentAttemptService::TABLE)->where('id', $attempt->id)->update([
                        'deadline_at' => $deadline?->copy()->addSeconds($added),
                        'updated_at' => $now,
                    ]);
                });
        });
    }

    /**
     * Cancels the assignment and its active registrations; attempts handed in stay as they are, open ones end at once
     * and a chặng Nói hẹn giờ still waiting closes (ADR-0036 Amendment 1.13 D4.15, ADR-0038 D5.4).
     */
    public function cancel(int $customerId, User $user, int $id): void
    {
        $cancelled = DB::transaction(function () use ($customerId, $user, $id): array {
            $this->lockActive($customerId, $user, $id);
            $now = now();
            DB::table(self::TABLE)->where('customer_id', $customerId)->where('id', $id)->update([
                'status' => 'cancelled', 'cancelled_at' => $now, 'cancelled_by' => $user->id, 'updated_at' => $now,
            ]);
            $registrations = DB::table(AssessmentRegistrationService::TABLE)->where('customer_id', $customerId)->where('assignment_id', $id)
                ->where('status', 'active');
            $ids = (clone $registrations)->lockForUpdate()->pluck('id')->map(fn ($registrationId) => (int) $registrationId)->all();
            $registrations->update([
                'status' => 'cancelled', 'cancelled_at' => $now, 'cancelled_by' => $user->id, 'updated_at' => $now,
            ]);
            // A Bài thi tổ hợp whose timed stages are done has its registration exhausted, yet its chặng Nói may still
            // wait: that closes too (ADR-0038 D5.4); the registration and the work handed in stay as they are.
            $finished = DB::table(AssessmentRegistrationService::TABLE)->where('customer_id', $customerId)->where('assignment_id', $id)
                ->where('status', 'exhausted')->pluck('id')->map(fn ($registrationId) => (int) $registrationId)->all();

            return [...$ids, ...$finished];
        });
        // After the commit, as AssessmentRegistrationService::cancel().
        app(AssessmentAttemptService::class)->closeForCancelledRegistrations($customerId, $cancelled);
    }

    /**
     * Cộng giờ (ADR-0036 Amendment 1.15, D4.16.1): the open, timed attempt of one student gets more minutes, counted
     * from its deadline or from now when that has just passed. Not for a Bài thi tổ hợp. Returns the new deadline.
     */
    public function extendTime(int $customerId, User $user, int $id, int $studentId, int $minutes): Carbon
    {
        return DB::transaction(function () use ($customerId, $user, $id, $studentId, $minutes): Carbon {
            $assignment = $this->lockActive($customerId, $user, $id);
            abort_if(DB::table(AssessmentQuizService::TABLE)->where('customer_id', $customerId)->where('id', $assignment->quiz_id)
                ->value('quiz_kind') === 'composite', 404);
            $registrationId = DB::table(AssessmentRegistrationService::TABLE)->where('customer_id', $customerId)
                ->where('assignment_id', $id)->where('student_id', $studentId)->where('status', '!=', 'cancelled')->value('id');
            $attempt = $registrationId ? DB::table(AssessmentAttemptService::TABLE)->where('customer_id', $customerId)
                ->where('quiz_registration_id', $registrationId)->where('status', 'in_progress')->lockForUpdate()->first() : null;
            if (! $attempt || $attempt->deadline_at === null) {
                throw ValidationException::withMessages(['minutes' => __('lf.LF_assessment_assignment_extend_error_closed')]);
            }
            $now = now();
            $deadline = Carbon::parse($attempt->deadline_at);
            $deadline = ($deadline->lt($now) ? $now->copy() : $deadline)->addMinutes($minutes)->startOfSecond();
            DB::table(AssessmentAttemptService::TABLE)->where('id', $attempt->id)->update(['deadline_at' => $deadline, 'updated_at' => $now]);

            return $deadline;
        });
    }

    /**
     * Cho làm lại (D4.16.3): one student who has no attempt left, or for whom the assignment has closed, may start one
     * more attempt, until `$until` (not before the assignment's own due time, Amendment 1.18) when the assignment has a due / closing time. A class member who never opened their
     * pages gets their registration now. Earlier attempts stay; the best graded one is the official score (D9.7).
     */
    public function allowRetake(int $customerId, User $user, int $id, int $studentId, ?Carbon $until): void
    {
        DB::transaction(function () use ($customerId, $user, $id, $studentId, $until): void {
            $assignment = $this->lockActive($customerId, $user, $id);
            // A personal due time earlier than the assignment's own would change nothing (dueFor() takes the later one).
            if ($assignment->due_at !== null && ($until === null || $until->lte(now()) || $until->lt(Carbon::parse($assignment->due_at)))) {
                throw ValidationException::withMessages(['until' => __('lf.LF_assessment_assignment_retake_error_until')]);
            }
            $this->assertExamNotOpen($customerId, $user, $assignment, $this->version($customerId, $assignment), 'until');
            $find = fn () => DB::table(AssessmentRegistrationService::TABLE)->where('customer_id', $customerId)
                ->where('assignment_id', $id)->where('student_id', $studentId)->orderByDesc('id')->lockForUpdate()->first();
            $registration = $find();
            if ($assignment->target_type === 'cohort' && ! $this->isMember($customerId, (int) $assignment->cohort_id, $studentId)) {
                abort_if(! $registration, 404);
                throw ValidationException::withMessages(['until' => __('lf.LF_assessment_assignment_retake_error_left_class')]);
            }
            if (! $registration) {
                abort_unless($assignment->target_type === 'cohort', 404);
                $this->register($customerId, $id, (int) $assignment->quiz_id, [$studentId], now());
                $registration = $find();
            }
            if ($registration->status === 'cancelled') {
                throw ValidationException::withMessages(['until' => __('lf.LF_assessment_assignment_retake_error_cancelled')]);
            }
            if (DB::table(AssessmentAttemptService::TABLE)->where('customer_id', $customerId)
                ->where('quiz_registration_id', $registration->id)->where('status', 'in_progress')->exists()) {
                throw ValidationException::withMessages(['until' => __('lf.LF_assessment_assignment_retake_error_open')]);
            }
            $max = $this->version($customerId, $assignment)->max_attempts;
            // Exactly one attempt left: more only when none is.
            $extra = $max === null ? (int) $registration->extra_attempts
                : max((int) $registration->extra_attempts, (int) $registration->attempts_used - (int) $max + 1);
            DB::table(AssessmentRegistrationService::TABLE)->where('id', $registration->id)->update([
                'status' => 'active',
                'extra_attempts' => $extra,
                'personal_due_at' => $assignment->due_at !== null ? $until : null,
                'updated_at' => now(),
            ]);
        });
    }

    /**
     * D4.10 (Amendment 1.7): an exam open for anyone to register is not given at the same time, so a lượt giao of it is
     * neither reopened nor given one more attempt meanwhile. The quiz row is locked as setRegistration() locks it.
     */
    private function assertExamNotOpen(int $customerId, User $user, object $assignment, object $version, string $field): void
    {
        if ($version->assessment_type !== 'exam') {
            return;
        }
        $quiz = DB::table(AssessmentQuizService::TABLE)->where('customer_id', $customerId)->where('id', $assignment->quiz_id)
            ->lockForUpdate()->first(['created_by', 'registration_open']);
        if ((bool) $quiz->registration_open) {
            throw ValidationException::withMessages([$field => self::examOpenMessage($user, $quiz)]);
        }
    }

    /**
     * Why an exam open for registration is not given (D4.10). The author or an admin closes registration on the quiz
     * page; a teacher giving an admin's đề chung cannot open that page (D4.13), so they ask an admin.
     *
     * @param  object{created_by: int|null}  $quiz
     */
    public static function examOpenMessage(User $user, object $quiz): string
    {
        return $user->role !== 'customer_admin' && (int) $quiz->created_by !== (int) $user->id
            ? __('lf.LF_assessment_assignment_error_exam_open_shared')
            : __('lf.LF_assessment_assignment_error_exam_open');
    }

    /**
     * D4.1: a student who joined a class after it was given a quiz receives it while the assignment is active and not
     * closed: before its due time, or after it for a Bài tập not locked at its due time, which the class may still hand
     * in late (D4.3) and which counts and reminds them as it does the class. Runs when the student opens their pages;
     * the unique key keeps two requests from doubling it.
     */
    public function syncStudent(int $customerId, int $studentId): void
    {
        $now = now();
        $missing = DB::table(self::TABLE.' as qa')
            ->join(AssessmentQuizService::VERSIONS_TABLE.' as v', function ($join): void {
                $join->on('v.id', '=', 'qa.quiz_version_id')->on('v.customer_id', '=', 'qa.customer_id');
            })
            ->where('qa.customer_id', $customerId)->where('qa.status', 'active')->where('qa.target_type', 'cohort')
            ->where(fn ($query) => $query->whereNull('qa.due_at')->orWhere('qa.due_at', '>', $now)
                ->orWhere(fn ($query) => $query->where('qa.lock_after_due', false)->where('v.assessment_type', '<>', 'exam')))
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
    public function startIssue(int $customerId, object $assignment, string $assessmentType, int $studentId, ?string $personalDueAt = null): ?array
    {
        $now = now();
        $dueAt = ($due = self::dueFor($assignment->due_at, $personalDueAt)) ? Carbon::parse($due) : null;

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
    public function deadline(object $assignment, object $version, Carbon $startedAt, ?string $personalDueAt = null): ?Carbon
    {
        $deadline = $version->duration_minutes ? $startedAt->copy()->addMinutes((int) $version->duration_minutes) : null;
        if ($version->assessment_type !== 'exercise' || ! $assignment->lock_after_due || ! $assignment->due_at) {
            return $deadline;
        }
        $dueAt = Carbon::parse(self::dueFor($assignment->due_at, $personalDueAt));

        return $deadline === null || $dueAt->lt($deadline) ? $dueAt : $deadline;
    }

    /**
     * "Nộp muộn" (D4.2): a Bài tập attempt of an assigned registration submitted after the assignment's due time. An
     * Đề thi may run past its closing time (D4.3), so it is never late.
     */
    /**
     * The due / closing time of an assignment for one student (ADR-0036 Amendment 1.15, D4.16): the later of the
     * assignment's and the student's own hạn riêng; none when the assignment has none.
     */
    public static function dueFor(?string $dueAt, ?string $personalDueAt): ?string
    {
        if ($dueAt === null || $personalDueAt === null) {
            return $dueAt;
        }

        return strtotime($personalDueAt) > strtotime($dueAt) ? $personalDueAt : $dueAt;
    }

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
            ->get(['r.id as registration_id', 'r.status as registration_status', 'r.attempts_used', 'r.extra_attempts', 'r.personal_due_at',
                's.id as student_id', 's.name', 's.email']);
        $attempts = DB::table(AssessmentAttemptService::TABLE)->where('customer_id', $customerId)
            ->whereIn('quiz_registration_id', $rows->pluck('registration_id'))->orderBy('attempt_no')
            ->get(['id', 'quiz_registration_id', 'status', 'grading_status', 'score', 'max_score', 'score_percentage', 'grade_label', 'started_at', 'deadline_at', 'submitted_at'])
            ->groupBy('quiz_registration_id');
        $version = $this->version($customerId, $assignment);
        $type = $version->assessment_type;
        // Cộng giờ / Cho làm lại (ADR-0036 Amendment 1.15, D4.16): Cộng giờ is not for a Bài thi tổ hợp (its stages keep
        // their own times).
        $single = DB::table(AssessmentQuizService::TABLE)->where('customer_id', $customerId)->where('id', $assignment->quiz_id)
            ->value('quiz_kind') !== 'composite';
        $now = now();
        $closedFor = fn (?string $personalDueAt): bool => ($due = self::dueFor($assignment->due_at, $personalDueAt)) !== null
            && $now->gte(Carbon::parse($due)) && ($type === 'exam' || $assignment->lock_after_due);
        $rows->each(function (object $row) use ($attempts, $assignment, $type, $version, $single, $closedFor): void {
            $row->attempts = $attempts->get($row->registration_id, collect())->values();
            $last = $row->attempts->last();
            $row->last = $last;
            // Điểm chính thức of the student in this assignment (ADR-0036 Amendment 1.14, D9.7.4).
            $row->official = AssessmentAttemptService::official($row->attempts);
            $row->late = $last !== null && self::isLate($type, self::dueFor($assignment->due_at, $row->personal_due_at), $last->submitted_at);
            $open = $last !== null && $last->status === 'in_progress';
            $row->can_extend = $assignment->status === 'active' && $single && $open && $last->deadline_at !== null;
            $row->can_retake = $assignment->status === 'active' && ! $open && $row->registration_status !== 'cancelled'
                && ($closedFor($row->personal_due_at)
                    || ! AssessmentQuizService::attemptsLeft($version->max_attempts, (int) $row->attempts_used, (int) $row->extra_attempts));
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
                        $row->extra_attempts = 0;
                        $row->personal_due_at = null;
                        $row->can_extend = false;
                        $row->attempts = collect();
                        $row->last = null;
                        $row->official = null;
                        $row->late = false;
                    }));
                // Never opened their pages: Cho làm lại once the assignment has closed for them.
                $rows->whereNull('registration_id')->each(fn (object $row) => $row->can_retake = $assignment->status === 'active' && $closedFor(null));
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
        abort_unless(self::manages($user, $assignment), 403);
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
    /**
     * Who already has this assignment: a registration still to use, or used up (Amendment 1.19; one more attempt is
     * Cho làm lại, D4.16). Only who was taken off it (`cancelled`) may be added again.
     *
     * @param  list<int>|null  $studentIds
     * @return list<int>
     */
    public function holding(int $customerId, int $id, ?array $studentIds = null): array
    {
        return DB::table(AssessmentRegistrationService::TABLE)->where('customer_id', $customerId)->where('assignment_id', $id)
            ->whereIn('status', ['active', 'exhausted'])->when($studentIds !== null, fn ($query) => $query->whereIn('student_id', $studentIds))
            ->distinct()->pluck('student_id')->map(fn ($studentId) => (int) $studentId)->all();
    }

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
