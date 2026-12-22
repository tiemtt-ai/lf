<?php

namespace App\Http\Controllers\Assessment;

use App\Http\Controllers\Controller;
use App\Services\Assessment\AssessmentAssignmentNotifier as Notifier;
use App\Services\Assessment\AssessmentAssignmentSeriesService as Series;
use App\Services\Assessment\AssessmentAssignmentService as Assignments;
use App\Services\Assessment\AssessmentCompositeAttemptService as CompositeAttempts;
use App\Services\Assessment\AssessmentQuizService as Quizzes;
use App\Services\Assessment\AssessmentRegistrationService as Registrations;
use App\Support\TenantContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Lượt giao (ADR-0036 D4), admin and teacher side: the list next to Ghi danh, giving a quiz to a class or to picked
 * students, changing its times, adding students, cancelling, and the students' progress. Admins reach the tenant,
 * teachers the assignments of their own quizzes (the service scopes each query).
 */
final class AssessmentAssignmentController extends Controller
{
    private const STATUSES = ['active', 'cancelled'];

    public function __construct(
        private readonly Assignments $assignments,
        private readonly Series $series,
        private readonly Notifier $notifier,
        private readonly Registrations $registrations,
        private readonly Quizzes $quizzes,
    ) {}

    public function index(Request $request): View
    {
        $customerId = $this->customerId();
        $user = $request->user();
        $validated = $request->validate([
            'keyword' => ['nullable', 'string', 'max:255'],
            'quiz_id' => ['nullable', 'integer'],
            'status' => ['nullable', 'string'],
        ]);
        $filters = [
            'keyword' => trim($validated['keyword'] ?? ''),
            'quiz_id' => isset($validated['quiz_id']) ? (int) $validated['quiz_id'] : null,
            'status' => in_array($validated['status'] ?? null, self::STATUSES, true) ? $validated['status'] : null,
        ];

        $assignments = $this->assignments->scoped($customerId, $user)
            ->join(Quizzes::VERSIONS_TABLE.' as v', function ($join): void {
                $join->on('v.id', '=', 'qa.quiz_version_id')->on('v.customer_id', '=', 'qa.customer_id');
            })
            ->leftJoin('core_course_cohorts as c', function ($join): void {
                $join->on('c.id', '=', 'qa.cohort_id')->on('c.customer_id', '=', 'qa.customer_id');
            })
            ->leftJoin('users as g', 'g.id', '=', 'qa.assigned_by')
            ->when($filters['keyword'] !== '', fn ($query) => $query->where(fn ($query) => $query
                ->where('v.title', 'like', '%'.$filters['keyword'].'%')->orWhere('c.name', 'like', '%'.$filters['keyword'].'%')))
            ->when($filters['quiz_id'], fn ($query, $id) => $query->where('qa.quiz_id', $id))
            ->when($filters['status'], fn ($query, $status) => $query->where('qa.status', $status))
            ->select('qa.*', 'v.title as quiz_title', 'v.version_no', 'v.assessment_type', 'c.name as cohort_name', 'g.name as assigner_name')
            ->selectSub(fn ($query) => $query->from(Registrations::TABLE.' as r')->selectRaw('COUNT(*)')
                ->whereColumn('r.assignment_id', 'qa.id')->whereColumn('r.customer_id', 'qa.customer_id')->where('r.status', '!=', 'cancelled'), 'student_count')
            ->selectSub(fn ($query) => $query->from(Registrations::TABLE.' as r')->selectRaw('COUNT(*)')
                ->whereColumn('r.assignment_id', 'qa.id')->whereColumn('r.customer_id', 'qa.customer_id')
                ->whereExists(fn ($query) => $query->selectRaw('1')->from('core_assessment_attempts as a')
                    ->whereColumn('a.quiz_registration_id', 'r.id')->whereColumn('a.customer_id', 'r.customer_id')->where('a.status', '!=', 'in_progress')),
                'submitted_count')
            // Bài đang làm a cancellation would stop (ADR-0036 Amendment 1.13, D4.15).
            ->selectSub(fn ($query) => $query->from('core_assessment_attempts as oa')->selectRaw('COUNT(*)')
                ->join(Registrations::TABLE.' as orr', function ($join): void {
                    $join->on('orr.id', '=', 'oa.quiz_registration_id')->on('orr.customer_id', '=', 'oa.customer_id');
                })
                ->whereColumn('orr.assignment_id', 'qa.id')->whereColumn('orr.customer_id', 'qa.customer_id')
                ->where('orr.status', 'active')->where('oa.status', 'in_progress'), 'open_count')
            ->selectSub(fn ($query) => $this->waitingInterviews($query)
                ->whereColumn('wr.assignment_id', 'qa.id')->whereColumn('wr.customer_id', 'qa.customer_id'), 'interview_count')
            ->orderByDesc('qa.created_at')
            ->orderByDesc('qa.id')
            ->paginate(10)
            ->withQueryString();

        return view('assessments.assignments.index', [
            'assignments' => $assignments,
            // Giao lặp lại (D4.7): the weekly series, active first.
            'series' => $this->series->list($customerId, $user),
            'filters' => $filters,
            'quizzes' => $this->quizzes->assignable($customerId, $user)->whereNotNull('current_version_id')->orderBy('title')->get(['id', 'title']),
            'routePrefix' => $this->routePrefix($request),
            'quizRoute' => $this->area($request).'.assessments.quizzes',
            'registrationRoute' => $this->area($request).'.assessments.registrations',
        ]);
    }

    public function show(Request $request, int $id): View
    {
        $customerId = $this->customerId();
        $assignment = $this->assignments->find($customerId, $request->user(), $id);
        $version = $this->assignments->version($customerId, $assignment);

        return view('assessments.assignments.show', [
            'assignment' => $assignment,
            'version' => $version,
            'cohort' => $assignment->cohort_id ? DB::table('core_course_cohorts')->where('customer_id', $customerId)->where('id', $assignment->cohort_id)->value('name') : null,
            'assigner' => DB::table('users')->where('id', $assignment->assigned_by)->value('name'),
            'students' => $this->assignments->progress($customerId, $assignment),
            // Bài đang làm a cancellation would stop (ADR-0036 Amendment 1.13, D4.15).
            'openCount' => DB::table('core_assessment_attempts as oa')->join(Registrations::TABLE.' as orr', function ($join): void {
                $join->on('orr.id', '=', 'oa.quiz_registration_id')->on('orr.customer_id', '=', 'oa.customer_id');
            })->where('orr.customer_id', $customerId)->where('orr.assignment_id', $assignment->id)->where('orr.status', 'active')
                ->where('oa.status', 'in_progress')->count(),
            'interviewCount' => $this->waitingInterviews(DB::query())->where('wr.customer_id', $customerId)
                ->where('wr.assignment_id', $assignment->id)->count(),
            // "Nhắc học viên chưa nộp" (ADR-0037 D4.3).
            'reminder' => $this->notifier->reminderState($customerId, $assignment),
            // Xem thử (ADR-0036 D12.4) for whoever may give the quiz: its author, an admin, a teacher for a đề chung (D4.13).
            'previewUrl' => $this->quizzes->assignable($customerId, $request->user())->where('id', $assignment->quiz_id)->where('quiz_kind', 'single')->exists()
                ? route($this->area($request).'.assessments.quizzes.preview', $assignment->quiz_id) : null,
            // Xem thang (ADR-0036 Amendment 1.22, D9.8.12): the quiz's settings on its scale, for who may edit the quiz.
            'gradeEditUrl' => $this->quizzes->scoped($customerId, $request->user())->where('id', $assignment->quiz_id)->exists()
                ? route($this->area($request).'.assessments.quizzes.show', ['id' => $assignment->quiz_id, 'tab' => 'info']).'#grade_scale' : null,
            'routePrefix' => $this->routePrefix($request),
            'resultRoute' => $this->area($request).'.assessments.results',
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless($request->ajax(), 404);
        $customerId = $this->customerId();
        $user = $request->user();

        return view('assessments.assignments.dialog', [
            'assignment' => null,
            // The mode of each quiz's current version sets which times the form offers (D4.2, D4.3, D3).
            // A teacher's own quizzes, then the đề chung of the admins (ADR-0036 Amendment 1.12, D4.13).
            'quizzes' => $this->quizzes->assignable($customerId, $user, 'z')->where('z.status', 'published')
                ->join(Quizzes::VERSIONS_TABLE.' as v', function ($join): void {
                    $join->on('v.id', '=', 'z.current_version_id')->on('v.customer_id', '=', 'z.customer_id');
                })
                ->orderByRaw('CASE WHEN z.created_by = ? THEN 0 ELSE 1 END', [$user->id])
                ->orderBy('z.title')
                ->get(['z.id', 'z.title', 'z.created_by', 'z.quiz_kind', 'z.registration_open', 'v.assessment_type', 'v.duration_minutes', 'v.max_attempts', 'v.show_result_mode'])
                ->each(function (object $quiz) use ($user): void {
                    $quiz->shared = $user->role !== 'customer_admin' && (int) $quiz->created_by !== (int) $user->id;
                }),
            'quizId' => (int) $request->query('quiz_id'),
            'cohorts' => $this->assignments->cohorts($customerId, $user),
            'students' => $this->assignments->students($customerId, $user)->orderBy('name')->limit(2000)->get(['id', 'name', 'email']),
            'routePrefix' => $this->routePrefix($request),
        ]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        if ($request->boolean('repeat')) {
            return $this->storeSeries($request);
        }
        $validated = $request->validate([
            'quiz_id' => ['required', 'integer'],
            'target_type' => ['required', 'string', Rule::in(Assignments::TARGETS)],
            'cohort_id' => ['nullable', 'required_if:target_type,cohort', 'integer'],
            'student_ids' => ['nullable', 'required_if:target_type,students', 'array', 'max:500'],
            'student_ids.*' => ['integer', 'distinct'],
            ...$this->timeRules(),
        ], $this->messages(), $this->fields());
        $result = $this->assignments->create($this->customerId(), $request->user(), [
            'quiz_id' => (int) $validated['quiz_id'],
            'target_type' => $validated['target_type'],
            'cohort_id' => isset($validated['cohort_id']) ? (int) $validated['cohort_id'] : null,
            'student_ids' => array_map('intval', $validated['student_ids'] ?? []),
            ...$this->times($validated, true),
        ]);
        $message = trans_choice('lf.LF_assessment_assignment_created', $result['assigned'], ['count' => $result['assigned']]);

        return $request->expectsJson()
            ? response()->json(['message' => $message, 'id' => $result['id']], 201)
            : back()->with('success', $message);
    }

    public function edit(Request $request, int $id): View
    {
        abort_unless($request->ajax(), 404);
        $customerId = $this->customerId();
        $assignment = $this->assignments->find($customerId, $request->user(), $id);
        abort_if($assignment->status !== 'active', 404);
        abort_unless(Assignments::manages($request->user(), $assignment), 403);
        $version = $this->assignments->version($customerId, $assignment);
        $assignment->assessment_type = $version->assessment_type;
        $assignment->version_no = $version->version_no;
        $assignment->quiz_title = $version->title;
        // The settings of the version given, shown under its name (rà UI 2026-12-03).
        // Read from the quiz itself: sharing taken back later leaves the assignment as it was (ADR-0041 D5.2).
        $assignment->quiz_kind = DB::table(Quizzes::TABLE)->where('customer_id', $customerId)->where('id', $assignment->quiz_id)->value('quiz_kind');
        $assignment->duration_minutes = $version->duration_minutes;
        $assignment->max_attempts = $version->max_attempts;
        $assignment->show_result_mode = $version->show_result_mode;

        return view('assessments.assignments.dialog', [
            'assignment' => $assignment,
            'routePrefix' => $this->routePrefix($request),
        ]);
    }

    public function update(Request $request, int $id): JsonResponse|RedirectResponse
    {
        $validated = $request->validate($this->timeRules(), $this->messages(), $this->fields());
        $times = $this->times($validated, false);
        $this->assignments->update($this->customerId(), $request->user(), $id, $times);
        $message = __('lf.LF_assessment_assignment_updated');

        return $request->expectsJson()
            ? response()->json(['message' => $message])
            : back()->with('success', $message);
    }

    public function studentsDialog(Request $request, int $id): View
    {
        abort_unless($request->ajax(), 404);
        $customerId = $this->customerId();
        $assignment = $this->assignments->find($customerId, $request->user(), $id);
        abort_if($assignment->status !== 'active' || $assignment->target_type !== 'students', 404);
        abort_unless(Assignments::manages($request->user(), $assignment), 403);
        $holding = $this->assignments->holding($customerId, $id);

        return view('assessments.assignments.students-dialog', [
            'assignment' => $assignment,
            'students' => $this->assignments->students($customerId, $request->user())->whereNotIn('id', $holding ?: [0])
                ->orderBy('name')->limit(2000)->get(['id', 'name', 'email']),
            'routePrefix' => $this->routePrefix($request),
        ]);
    }

    public function addStudents(Request $request, int $id): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'student_ids' => ['required', 'array', 'min:1', 'max:500'],
            'student_ids.*' => ['integer', 'distinct'],
        ], $this->messages(), $this->fields());
        $result = $this->assignments->addStudents($this->customerId(), $request->user(), $id, array_map('intval', $validated['student_ids']));
        $message = trans_choice('lf.LF_assessment_assignment_students_added', $result['assigned'], ['count' => $result['assigned']]);
        if ($result['skipped'] > 0) {
            $message .= ' '.trans_choice('lf.LF_assessment_registration_skipped', $result['skipped'], ['count' => $result['skipped']]);
        }

        return $request->expectsJson()
            ? response()->json(['message' => $message], 201)
            : back()->with('success', $message);
    }

    /** Minutes Cộng giờ offers (ADR-0036 Amendment 1.15, D4.16.1). */
    public const EXTEND_MINUTES = [5, 10, 15, 20, 30, 45, 60, 90, 120];

    /** Cộng giờ (D4.16.1): the student's open, timed attempt. */
    public function extendDialog(Request $request, int $id, int $studentId): View
    {
        abort_unless($request->ajax(), 404);
        [$assignment, $student] = $this->studentRow($request, $id, $studentId);
        abort_unless($student->can_extend, 404);

        return view('assessments.assignments.student-action-dialog', [
            'action' => 'extend',
            'assignment' => $assignment,
            'student' => $student,
            'minutes' => self::EXTEND_MINUTES,
            'routePrefix' => $this->routePrefix($request),
        ]);
    }

    public function extend(Request $request, int $id, int $studentId): JsonResponse|RedirectResponse
    {
        $validated = $request->validate(['minutes' => ['required', 'integer', Rule::in(self::EXTEND_MINUTES)]]);
        $deadline = $this->assignments->extendTime($this->customerId(), $request->user(), $id, $studentId, (int) $validated['minutes']);
        $message = __('lf.LF_assessment_assignment_extended', ['time' => $deadline->format('d/m/Y H:i')]);

        return $request->expectsJson()
            ? response()->json(['message' => $message])
            : back()->with('success', $message);
    }

    /** Cho làm lại (D4.16.3): one more attempt, until a time of the student's own when the assignment has a due time. */
    public function retakeDialog(Request $request, int $id, int $studentId): View
    {
        abort_unless($request->ajax(), 404);
        [$assignment, $student] = $this->studentRow($request, $id, $studentId);
        abort_unless($student->can_retake, 404);
        $due = $assignment->due_at ? Carbon::parse($assignment->due_at) : null;

        return view('assessments.assignments.student-action-dialog', [
            'action' => 'retake',
            'assignment' => $assignment,
            'student' => $student,
            // The assignment's own due time while it is ahead, else a day from now.
            'until' => $due === null ? null : ($due->isFuture() ? $due : now()->addDay()->startOfHour()),
            // Not earlier than the assignment's own due time (Amendment 1.18), nor than now.
            'untilMin' => $due === null ? null : ($due->isFuture() ? $due : now()),
            'routePrefix' => $this->routePrefix($request),
        ]);
    }

    public function retake(Request $request, int $id, int $studentId): JsonResponse|RedirectResponse
    {
        $validated = $request->validate(['until' => ['nullable', 'date', 'before:'.Assignments::DATES_BEFORE]], $this->messages());
        $until = filled($validated['until'] ?? null) ? Carbon::parse($validated['until'])->startOfMinute() : null;
        $this->assignments->allowRetake($this->customerId(), $request->user(), $id, $studentId, $until);
        $message = __('lf.LF_assessment_assignment_retake_allowed', ['name' => (string) DB::table('users')->where('id', $studentId)->value('name')]);

        return $request->expectsJson()
            ? response()->json(['message' => $message])
            : back()->with('success', $message);
    }

    /**
     * The assignment (which the user must manage, D4.14) and the student's row of its progress: the latest registration
     * when they were taken off and added again, the one extendTime() and allowRetake() act on.
     *
     * @return array{0: object, 1: object}
     */
    private function studentRow(Request $request, int $id, int $studentId): array
    {
        $customerId = $this->customerId();
        $assignment = $this->assignments->find($customerId, $request->user(), $id);
        abort_unless(Assignments::manages($request->user(), $assignment), 403);
        $student = $this->assignments->progress($customerId, $assignment)
            ->where('student_id', $studentId)->sortByDesc('registration_id')->first();
        abort_if($student === null, 404);

        return [$assignment, $student];
    }

    /**
     * Lặp lại hằng tuần (ADR-0036 Amendment 1.4, D4.7): a class only; the dates become assignments at their opening
     * times, so nothing is given now.
     */
    private function storeSeries(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'quiz_id' => ['required', 'integer'],
            'target_type' => ['required', 'string', Rule::in(['cohort'])],
            'cohort_id' => ['required', 'integer'],
            'weekdays' => ['required', 'array', 'min:1', 'max:7'],
            'weekdays.*' => ['integer', 'between:1,7', 'distinct'],
            'open_time' => ['required', 'date_format:H:i'],
            'due_days' => ['nullable', 'integer', 'min:0', 'max:30'],
            'due_hours' => ['nullable', 'integer', 'min:0', 'max:23'],
            'lock_after_due' => ['nullable', 'boolean'],
            'starts_on' => ['required', 'date', 'before:'.Assignments::DATES_BEFORE],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on', 'before:'.Assignments::DATES_BEFORE],
            'note' => ['nullable', 'string', 'max:500'],
        ], [
            'target_type.in' => __('lf.LF_assessment_series_error_cohort_only'),
            ...$this->messages(),
        ], $this->fields());
        $due = filled($validated['due_days'] ?? null) || filled($validated['due_hours'] ?? null)
            ? (int) ($validated['due_days'] ?? 0) * 1440 + (int) ($validated['due_hours'] ?? 0) * 60 : null;
        if ($due !== null && ($due < Series::MIN_DUE_MINUTES || $due > Series::MAX_DUE_MINUTES)) {
            throw ValidationException::withMessages(['due_days' => __('lf.LF_assessment_series_error_due')]);
        }
        $note = trim((string) ($validated['note'] ?? ''));
        $created = $this->series->create($this->customerId(), $request->user(), [
            'quiz_id' => (int) $validated['quiz_id'],
            'cohort_id' => (int) $validated['cohort_id'],
            'weekdays' => array_map('intval', $validated['weekdays']),
            'open_time' => $validated['open_time'],
            'due_after_minutes' => $due,
            'lock_after_due' => (bool) ($validated['lock_after_due'] ?? false),
            'starts_on' => $validated['starts_on'],
            'ends_on' => $validated['ends_on'],
            'note' => $note === '' ? null : $note,
        ]);
        $message = __('lf.LF_assessment_series_created', ['time' => $created->next_opens_at->format('d/m/Y H:i')]);

        return $request->expectsJson()
            ? response()->json(['message' => $message], 201)
            : back()->with('success', $message);
    }

    /** Giáo viên nhắc (ADR-0037 D4.3): the students of the assignment who have not submitted. */
    public function remind(Request $request, int $id): JsonResponse|RedirectResponse
    {
        $count = $this->notifier->remind($this->customerId(), $request->user(), $id);
        $message = trans_choice('lf.LF_assessment_assignment_reminded', $count, ['count' => $count]);

        return $request->expectsJson()
            ? response()->json(['message' => $message])
            : back()->with('success', $message);
    }

    public function stopSeries(Request $request, int $id): JsonResponse|RedirectResponse
    {
        $this->series->stop($this->customerId(), $request->user(), $id);
        $message = __('lf.LF_assessment_series_stopped');

        return $request->expectsJson()
            ? response()->json(['message' => $message])
            : back()->with('success', $message);
    }

    public function cancel(Request $request, int $id): JsonResponse|RedirectResponse
    {
        $this->assignments->cancel($this->customerId(), $request->user(), $id);
        $message = __('lf.LF_assessment_assignment_cancelled');

        return $request->expectsJson()
            ? response()->json(['message' => $message])
            : back()->with('success', $message);
    }

    /** @return array<string, list<mixed>> */
    /** A choice left empty reads as the field the form shows ("Học viên là bắt buộc."), not as the request's key. */
    private function messages(): array
    {
        return [
            'required_if' => __('validation.required'),
            'student_ids.min' => __('validation.required'),
            'weekdays.min' => __('validation.required'),
            'before' => __('lf.LF_assessment_assignment_error_year'),
        ];
    }

    /** The labels of the assignment forms, for the validation messages. */
    private function fields(): array
    {
        return [
            'quiz_id' => __('lf.LF_assessment_registration_quiz'),
            'cohort_id' => __('lf.LF_assessment_assignment_cohort'),
            'student_ids' => __('lf.LF_assessment_registration_students'),
            'opens_at' => __('lf.LF_assessment_assignment_opens_at'),
            'due_at' => __('lf.LF_assessment_assignment_due_at'),
            'note' => __('lf.LF_assessment_registration_note'),
            'weekdays' => __('lf.LF_assessment_series_weekdays'),
            'open_time' => __('lf.LF_assessment_series_open_time'),
            'starts_on' => __('lf.LF_assessment_series_starts_on'),
            'ends_on' => __('lf.LF_assessment_series_ends_on'),
        ];
    }

    private function timeRules(): array
    {
        return [
            'opens_at' => ['nullable', 'date', 'before:'.Assignments::DATES_BEFORE],
            'due_at' => ['nullable', 'date', 'before:'.Assignments::DATES_BEFORE],
            'lock_after_due' => ['nullable', 'boolean'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * Times as the form sends them (yyyy-mm-ddThh:mm, the tenant's clock). An empty start is "now" when creating and
     * keeps nothing when editing, where the form always sends it.
     *
     * @return array{opens_at: Carbon|null, due_at: Carbon|null, lock_after_due: bool, note: string|null}
     */
    private function times(array $validated, bool $creating): array
    {
        $note = trim((string) ($validated['note'] ?? ''));
        $opensAt = filled($validated['opens_at'] ?? null) ? Carbon::parse($validated['opens_at'])->startOfMinute() : null;
        if (! $creating && $opensAt === null) {
            throw ValidationException::withMessages(['opens_at' => __('lf.LF_assessment_assignment_error_opens_at')]);
        }

        return [
            'opens_at' => $opensAt,
            'due_at' => filled($validated['due_at'] ?? null) ? Carbon::parse($validated['due_at'])->startOfMinute() : null,
            'lock_after_due' => (bool) ($validated['lock_after_due'] ?? false),
            'note' => $note === '' ? null : $note,
        ];
    }

    /**
     * Bài thi tổ hợp done with its timed stages whose chặng Nói hẹn giờ still waits or is being asked: a cancellation
     * closes that stage and cancels its booking, the registration active or already exhausted (ADR-0038 D5.4).
     */
    private function waitingInterviews(Builder $query): Builder
    {
        return $query->from('core_assessment_attempts as wa')->selectRaw('COUNT(*)')
            ->join(Registrations::TABLE.' as wr', function ($join): void {
                $join->on('wr.id', '=', 'wa.quiz_registration_id')->on('wr.customer_id', '=', 'wa.customer_id');
            })
            ->whereIn('wr.status', ['active', 'exhausted'])->whereNull('wa.attempt_stage_id')->where('wa.status', '<>', 'in_progress')
            ->whereExists(fn ($stage) => $stage->selectRaw('1')->from(CompositeAttempts::STAGES_TABLE.' as wst')
                ->whereColumn('wst.attempt_id', 'wa.id')->whereColumn('wst.customer_id', 'wa.customer_id')
                ->whereNotNull('wst.interview_due_at')->where('wst.status', '<>', 'submitted'));
    }

    private function routePrefix(Request $request): string
    {
        return $this->area($request).'.assessments.assignments';
    }

    private function area(Request $request): string
    {
        return match ($request->user()?->role) {
            'customer_admin' => 'admin',
            'teacher' => 'teacher',
            default => abort(403),
        };
    }

    private function customerId(): int
    {
        $customerId = TenantContext::customerId();
        abort_if(! $customerId, 404);

        return $customerId;
    }
}
