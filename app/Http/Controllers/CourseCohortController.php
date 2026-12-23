<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\AuthorizesCourseCohortAdmin;
use App\Http\Controllers\Concerns\ReturnsRefusedCohortWrites;
use App\Services\CourseCohortContentOrder;
use App\Services\CourseCohortContentTree;
use App\Services\CourseCohortLifecycleService;
use App\Services\CourseCohortMembershipHistory;
use App\Services\CourseCohortMutationPolicy;
use App\Services\CourseCohortSessionWindow;
use App\Services\CourseCohortVersionResolver;
use App\Services\LiveClassAttendancePolicies;
use App\Services\LiveClassAttendanceRecorder;
use App\Services\LiveClassCohortScheduleReadModel;
use App\Services\LiveClassCohortSessionReadModel;
use App\Services\LiveClassSelfStudySession;
use App\Services\LiveClassSessionPolicy;
use App\Services\LiveClassSessionTime;
use App\Support\CourseType;
use App\Support\EnrolledStudentSearch;
use App\Support\LikePattern;
use App\Support\SequentialCodeGenerator;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator as ValidatorInstance;
use Illuminate\View\View;

class CourseCohortController extends Controller
{
    use AuthorizesCourseCohortAdmin, ReturnsRefusedCohortWrites;

    public const MAX_CAPACITY = 10000;

    public const MAX_NOTES = 5000;

    private const MAX_PERIOD_YEARS = 5;

    private const STATUSES = [
        'draft',
        'active',
        'completed',
        'archived',
    ];

    public function __construct(
        private readonly CourseCohortVersionResolver $versionResolver,
        private readonly CourseCohortLifecycleService $lifecycleService,
        private readonly LiveClassSessionPolicy $sessionPolicy,
        private readonly LiveClassCohortSessionReadModel $sessionReadModel,
        private readonly LiveClassCohortScheduleReadModel $scheduleReadModel,
        private readonly CourseCohortContentTree $contentTree,
        private readonly CourseCohortContentOrder $contentOrder,
        private readonly LiveClassAttendanceRecorder $attendanceRecorder,
    ) {}

    public function index(Request $request): View
    {
        $this->authorizeAdmin($request);

        $customerId = $this->customerId();
        $keyword = trim((string) $request->query('keyword', ''));
        $status = $request->query('status');

        if (! in_array($status, self::STATUSES, true)) {
            $status = null;
        }

        $cohorts = DB::table('core_course_cohorts as cohorts')
            ->leftJoin('core_course_products as products', function ($join) use ($customerId): void {
                $join->on('products.id', '=', 'cohorts.product_id')
                    ->where('products.customer_id', '=', $customerId);
            })
            ->leftJoin('core_course_template_versions as versions', function ($join) use ($customerId): void {
                $join->on('versions.id', '=', 'cohorts.version_id')
                    ->where('versions.customer_id', '=', $customerId);
            })
            ->where('cohorts.customer_id', $customerId)
            ->when($keyword !== '', function ($query) use ($keyword): void {
                $query->where(function ($query) use ($keyword): void {
                    $like = LikePattern::contains($keyword);
                    $query->where('cohorts.name', 'like', $like)
                        ->orWhere('cohorts.code', 'like', $like)
                        ->orWhere('products.title', 'like', $like)
                        ->orWhere('products.product_code', 'like', $like)
                        ->orWhere('versions.version_code', 'like', $like)
                        ->orWhereExists(fn ($teachers) => $teachers->selectRaw('1')
                            ->from('core_course_cohort_teachers as assignments')
                            ->join('users as teachers', fn ($join) => $join->on('teachers.id', '=', 'assignments.teacher_id')
                                ->on('teachers.customer_id', '=', 'assignments.customer_id'))
                            ->whereColumn('assignments.cohort_id', 'cohorts.id')
                            ->whereColumn('assignments.customer_id', 'cohorts.customer_id')
                            ->where('assignments.status', 'active')
                            ->where('teachers.name', 'like', $like));
                });
            })
            ->when($status, function ($query) use ($status): void {
                $query->where('cohorts.status', $status);
            })
            ->orderByDesc('cohorts.created_at')
            ->orderByDesc('cohorts.id')
            ->select(
                'cohorts.*',
                'products.title as product_title',
                'products.product_code',
                'products.registration_starts_at as product_registration_starts_at',
                'products.registration_ends_at as product_registration_ends_at',
                'versions.title_snapshot as version_title',
                'versions.version_number',
                'versions.version_code'
            )
            ->paginate(10)
            ->withQueryString();
        $cohorts->getCollection()->each(CourseCohortMutationPolicy::decorate(...));
        $cohortIdsWithRecords = $this->lifecycleService->cohortIdsWithRecords(
            $customerId,
            $cohorts->getCollection()->pluck('id')->map(fn ($id) => (int) $id)->all()
        );
        $cohortIds = $cohorts->getCollection()->pluck('id');
        $studentCounts = DB::table('core_course_cohort_students')->where('customer_id', $customerId)
            ->whereIn('cohort_id', $cohortIds)->where('status', 'active')
            ->groupBy('cohort_id')->selectRaw('cohort_id, COUNT(*) as total')->pluck('total', 'cohort_id');
        $primaryTeachers = DB::table('core_course_cohort_teachers as assignments')
            ->join('users as teachers', fn ($join) => $join->on('teachers.id', '=', 'assignments.teacher_id')
                ->where('teachers.customer_id', $customerId))
            ->where('assignments.customer_id', $customerId)->whereIn('assignments.cohort_id', $cohortIds)
            ->where('assignments.role', 'primary_teacher')->where('assignments.status', 'active')
            ->pluck('teachers.name', 'assignments.cohort_id');
        $cohorts->getCollection()->each(function (object $cohort) use ($cohortIdsWithRecords, $studentCounts, $primaryTeachers): void {
            $cohort->student_count = (int) ($studentCounts[$cohort->id] ?? 0);
            $cohort->primary_teacher_name = $primaryTeachers[$cohort->id] ?? null;
            $cohort->delete_blocker = match (true) {
                $cohort->status !== 'draft' => __('lf.LF_course_cohort_delete_blocked_status'),
                in_array((int) $cohort->id, $cohortIdsWithRecords, true) => __('lf.LF_course_cohort_delete_blocked_records'),
                default => null,
            };
        });

        return view('course-cohorts.index', [
            'cohorts' => $cohorts,
            'keyword' => $keyword,
            'status' => $status,
            'routePrefix' => $this->cohortArea(),
        ]);
    }

    public function create(Request $request): View
    {
        $this->authorizeCohortCreator($request);

        $customerId = $this->customerId();

        return view('course-cohorts.create', [
            'products' => $this->versionResolver->eligibleProducts($customerId),
            'cohortTabs' => $this->cohortTabs(null, $this->cohortArea(), 'overview'),
            'routePrefix' => $this->cohortArea(),
            ...$this->areaViewData(),
        ]);
    }

    public function store(Request $request)
    {
        $this->authorizeCohortCreator($request);

        $customerId = $this->customerId();
        $validated = $this->validatedCreateData($request, $customerId);
        // A teacher creating a class becomes its primary teacher (ADR-0033 D7), for the whole operating period.
        $primaryTeacherId = $this->inTeacherCohortArea() ? (int) $request->user()->id : null;

        $cohortId = DB::transaction(function () use ($customerId, $validated, $primaryTeacherId): int {
            // Serialises Cohort creation per tenant. SequentialCodeGenerator
            // derives the next code by reading the current maximum and has no
            // lock of its own, so without this two concurrent creates would
            // generate the same code and collide on uk_ccco_customer_code with
            // a raw driver exception instead of a controlled result.
            DB::table('saas_customers')->where('id', $customerId)->lockForUpdate()->first();
            $version = $this->versionResolver->resolve($customerId, (int) $validated['product_id'], true);
            abort_if(! $version, 422, __('lf.LF_course_cohort_validation_active_item'));
            abort_unless(in_array($version->course_type, CourseType::COHORT_VALUES, true), 422, __('lf.LF_course_type_cohort_product_not_allowed'));
            $now = now();

            $cohortId = DB::table('core_course_cohorts')->insertGetId(
                $this->cohortValues(array_merge($validated, [
                    'description' => null,
                    'status' => 'draft',
                ]), [
                    'customer_id' => $customerId,
                    'version_id' => $version->version_id,
                    'teacher_id' => null,
                    'code' => SequentialCodeGenerator::next($customerId, 'core_course_cohorts', 'code', 'COH'),
                    'created_at' => $now,
                    'updated_at' => $now,
                ])
            );
            if ($primaryTeacherId !== null) {
                DB::table('core_course_cohort_teachers')->insert([
                    'customer_id' => $customerId,
                    'cohort_id' => $cohortId,
                    'teacher_id' => $primaryTeacherId,
                    'role' => 'primary_teacher',
                    'assigned_from' => $validated['start_date'],
                    'assigned_to' => $validated['end_date'],
                    'status' => 'active',
                    'created_by' => $primaryTeacherId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            return $cohortId;
        }, 3);

        return redirect()
            ->route($this->cohortArea().'.show', $cohortId)
            ->with('success', __($primaryTeacherId === null ? 'lf.LF_course_cohort_common_created' : 'lf.LF_course_cohort_common_created_teacher'));
    }

    public function show(Request $request, int $id): View
    {
        $this->authorizeCohortManager($request, $id);
        $customerId = $this->customerId();
        $cohort = $this->findCohort($customerId, $id);
        $requestedTab = in_array($request->query('tab'), [
            'students', 'teachers', 'schedules', 'sessions', 'attendance', 'recordings',
        ], true) ? $request->query('tab') : 'overview';

        $activeMembershipCount = (int) DB::table('core_course_cohort_students')
            ->where('customer_id', $customerId)->where('cohort_id', $id)
            ->where('status', 'active')->count();
        $cohortSessions = $this->sessionReadModel->forCohort($customerId, $id);
        $eligibleAttendanceSessions = $cohortSessions
            ->filter(fn (object $session): bool => $this->sessionPolicy->takesAttendance($session, now()))
            ->values();
        $recordingCount = (int) DB::table('core_liveclass_recordings as recordings')
            ->join('core_liveclass_sessions as sessions', 'sessions.id', '=', 'recordings.session_id')
            ->where('recordings.customer_id', $customerId)->where('sessions.cohort_id', $id)->count();
        $scheduleCount = (int) DB::table('core_liveclass_schedules')
            ->where('customer_id', $customerId)->where('cohort_id', $id)->count();

        $tabs = $this->cohortTabs($cohort, $routePrefix = $this->cohortArea(), $requestedTab, [
            'students' => $activeMembershipCount,
            'schedules' => $scheduleCount,
            'sessions' => $cohortSessions->count(),
            'attendance_eligible' => $eligibleAttendanceSessions->count(),
            'recordings' => $recordingCount,
        ]);
        $activeTab = (collect($tabs)->firstWhere('key', $requestedTab)['accessible'] ?? false) ? $requestedTab : 'overview';
        // The Session popup leads to that Session on the Attendance tab, where the tab opens and the Session takes attendance.
        $attendanceTabOpen = (bool) (collect($tabs)->firstWhere('key', 'attendance')['accessible'] ?? false);
        $attendanceSessionIds = $eligibleAttendanceSessions->pluck('id')->map(fn ($sessionId): int => (int) $sessionId)->flip();
        $cohortSessions->each(function (object $session) use ($attendanceTabOpen, $attendanceSessionIds, $routePrefix, $id): void {
            $session->attendance_url = $attendanceTabOpen && $attendanceSessionIds->has((int) $session->id)
                ? route($routePrefix.'.show', ['id' => $id, 'tab' => 'attendance', 'session_id' => $session->id])
                : null;
        });

        $tabData = match ($activeTab) {
            'students' => $this->studentTabData($request, $customerId, $id, $cohort),
            'teachers' => $this->teacherTabData($customerId, $id),
            'schedules' => $this->scheduleTabData($request, $customerId, $id, $cohort),
            'sessions' => $this->sessionTabData($customerId, $cohort, $cohortSessions) + $this->appliedLessons($request, $cohortSessions),
            'attendance' => $this->attendanceTabData($request, $customerId, $id, $eligibleAttendanceSessions),
            'recordings' => $this->recordingTabData($customerId, $id, $cohortSessions),
            default => [],
        };

        return view('course-cohorts.show', array_merge([
            'completionWarnings' => $cohort->status === 'active'
                ? $this->lifecycleService->completionWarnings($customerId, $cohort, $activeMembershipCount)
                : [],
            'studentKeyword' => '',
            'students' => collect(),
            'membershipCohorts' => collect(),
            'selectedEnrollments' => collect(),
            'cancelledSeatCount' => 0,
            'acceptsNewStudents' => true,
            'rosterSnapshot' => '',
            'retainedEnrollmentIds' => null,
            'retainedNewEnrollments' => collect(),
            'teachers' => collect(),
            'availableTeachers' => collect(),
            'schedules' => collect(),
            'versionLessons' => collect(),
            'versionActivities' => collect(),
            'sessions' => collect(),
            'sessionWindow' => null,
            'selectedSessionId' => null,
            'attendance' => collect(),
            'attendanceHistory' => collect(),
            'attendanceTool' => 'board',
            'recordings' => collect(),
        ], $tabData, [
            'cohort' => $cohort,
            'attendancePolicies' => DB::table(LiveClassAttendancePolicies::TABLE)->where('customer_id', $customerId)
                ->orderByRaw('is_default is null')->orderBy('name')
                ->get(['id', 'name', 'is_default', 'opens_before_minutes', 'late_after_minutes', 'absent_after_minutes']),
            'activeMembershipCount' => $activeMembershipCount,
            'activeTab' => $activeTab,
            'activationIssues' => $cohort->status === 'draft'
                ? $this->lifecycleService->activationIssues($customerId, $id)
                : [],
            'cohortTabs' => $tabs,
            'routePrefix' => $routePrefix,
            ...$this->areaViewData(),
        ]));
    }

    private function availableTeachersQuery(int $customerId)
    {
        return DB::table('users')->where('customer_id', $customerId)
            ->where('role', 'teacher')->where('status', 'active')
            ->orderBy('name')->get(['id', 'name', 'email']);
    }

    private function studentTabData(Request $request, int $customerId, int $id, object $cohort): array
    {
        $studentKeyword = trim((string) $request->query('student_keyword', ''));
        $selectedEnrollments = DB::table('core_course_cohort_students as memberships')
            ->join('users as students', function ($join) use ($customerId): void {
                $join->on('students.id', '=', 'memberships.student_id')
                    ->where('students.customer_id', $customerId);
            })
            ->join('core_course_enrollments as enrollments', function ($join) use ($customerId): void {
                $join->on('enrollments.id', '=', 'memberships.enrollment_id')
                    ->where('enrollments.customer_id', $customerId);
            })
            ->where('memberships.customer_id', $customerId)
            ->where('memberships.cohort_id', $id)
            ->where('memberships.status', 'active')
            ->orderBy('students.name')
            ->get([
                'enrollments.id', 'enrollments.status', 'enrollments.access_ends_at',
                'students.name as student_name', 'students.email as student_email',
                'students.status as student_status',
            ]);
        $students = DB::table('core_course_cohort_students as memberships')
            ->join('users as students', function ($join) use ($customerId): void {
                $join->on('students.id', '=', 'memberships.student_id')
                    ->where('students.customer_id', $customerId);
            })
            ->join('core_course_enrollments as enrollments', function ($join) use ($customerId): void {
                $join->on('enrollments.id', '=', 'memberships.enrollment_id')
                    ->where('enrollments.customer_id', $customerId);
            })
            ->where('memberships.customer_id', $customerId)
            ->where('memberships.cohort_id', $id)
            ->where('memberships.status', 'active')
            ->when($studentKeyword !== '', function ($query) use ($studentKeyword): void {
                EnrolledStudentSearch::apply($query, $studentKeyword);
            })
            ->orderByDesc('memberships.joined_at')
            ->orderByDesc('memberships.id')
            ->select(
                'memberships.id as membership_id',
                'memberships.joined_at',
                'memberships.transfer_reason',
                'memberships.note',
                'enrollments.id as enrollment_id',
                'enrollments.status as enrollment_status',
                'enrollments.source as enrollment_source',
                'enrollments.enrolled_at',
                'enrollments.access_starts_at',
                'enrollments.access_ends_at',
                'enrollments.review_starts_at',
                'enrollments.review_ends_at',
                'students.name as student_name',
                'students.email as student_email'
            )
            ->paginate(10, ['*'], 'student_page')
            ->withQueryString();

        // Attendance results of the learners on this page, in this class's Sessions only.
        $studentAttendanceCounts = DB::table('core_liveclass_attendances as attendances')
            ->join('core_liveclass_sessions as sessions', function ($join) use ($customerId): void {
                $join->on('sessions.id', '=', 'attendances.session_id')->where('sessions.customer_id', $customerId);
            })
            ->where('attendances.customer_id', $customerId)->where('sessions.cohort_id', $id)
            ->whereIn('attendances.enrollment_id', collect($students->items())->pluck('enrollment_id'))
            ->whereIn('attendances.status', LiveClassAttendanceRecorder::MANUAL_STATUSES)
            ->groupBy('attendances.enrollment_id', 'attendances.status')
            ->get(['attendances.enrollment_id', 'attendances.status', DB::raw('COUNT(*) as total')])
            ->groupBy('enrollment_id')
            ->map(fn ($rows): array => $rows->pluck('total', 'status')->map(fn ($total): int => (int) $total)->all());

        return [
            'students' => $students,
            'studentAttendanceCounts' => $studentAttendanceCounts,
            // ADR-0034: the history shown beside each join date.
            'membershipHistory' => CourseCohortMembershipHistory::forMemberships($customerId,
                collect($students->items())->pluck('membership_id')->map(fn ($id): int => (int) $id)->all()),
            'studentKeyword' => $studentKeyword,
            // The classes a learner can be moved to from the edit popup: same Product, still open to changes.
            'membershipCohorts' => DB::table('core_course_cohorts')->where('customer_id', $customerId)
                ->where('product_id', $cohort->product_id)->whereIn('status', ['draft', 'active'])
                ->orderBy('name')->get(['id', 'name', 'code']),
            'selectedEnrollments' => $selectedEnrollments,
            'cancelledSeatCount' => $selectedEnrollments->where('status', 'cancelled')->count(),
            'acceptsNewStudents' => $this->versionResolver->runsInClass($customerId, $cohort->version_id ? (int) $cohort->version_id : null),
            'rosterSnapshot' => $selectedEnrollments->pluck('id')->map(fn ($enrollmentId) => (int) $enrollmentId)->sort()->implode(','),
            ...$this->retainedStudentSelection($request, $customerId, $id, $selectedEnrollments->pluck('id')->all()),
        ];
    }

    /**
     * Picks that failed validation come back to the manage popup instead of being lost.
     * A roster conflict starts over from the fresh roster: the old picks were made
     * against a list that no longer exists, and would remove what was just added.
     *
     * @param  list<int>  $currentIds
     */
    private function retainedStudentSelection(Request $request, int $customerId, int $id, array $currentIds): array
    {
        $oldIds = $request->old('enrollment_ids');

        if (! is_array($oldIds) || session('errors')?->has('roster_snapshot')) {
            return ['retainedEnrollmentIds' => null, 'retainedNewEnrollments' => collect()];
        }

        $oldIds = array_values(array_unique(array_map('intval', array_filter($oldIds, 'is_numeric'))));
        $newEnrollments = DB::table('core_course_enrollments as enrollments')
            ->join('users as students', function ($join) use ($customerId): void {
                $join->on('students.id', '=', 'enrollments.student_id')
                    ->where('students.customer_id', $customerId)
                    ->where('students.role', 'student')
                    ->where('students.status', 'active');
            })
            ->join('core_course_cohorts as cohorts', function ($join) use ($customerId, $id): void {
                $join->on('cohorts.product_id', '=', 'enrollments.product_id')
                    ->on('cohorts.version_id', '=', 'enrollments.version_id')
                    ->where('cohorts.customer_id', $customerId)
                    ->where('cohorts.id', $id);
            })
            ->where('enrollments.customer_id', $customerId)
            ->where('enrollments.status', 'active')
            ->whereIn('enrollments.id', array_values(array_diff($oldIds, $currentIds)))
            ->whereNotExists(function ($query) use ($customerId): void {
                $query->selectRaw('1')->from('core_course_cohort_students as memberships')
                    ->whereColumn('memberships.enrollment_id', 'enrollments.id')
                    ->where('memberships.customer_id', $customerId)
                    ->where('memberships.status', 'active');
            })
            ->orderBy('students.name')
            ->get([
                'enrollments.id', 'enrollments.status', 'enrollments.access_ends_at',
                'students.name as student_name', 'students.email as student_email',
                'students.status as student_status',
            ]);

        return ['retainedEnrollmentIds' => $oldIds, 'retainedNewEnrollments' => $newEnrollments];
    }

    private function teacherTabData(int $customerId, int $id): array
    {
        $teachers = DB::table('core_course_cohort_teachers as assignments')
            ->join('users as teachers', 'teachers.id', '=', 'assignments.teacher_id')
            ->where('assignments.customer_id', $customerId)
            ->where('assignments.cohort_id', $id)
            ->where('assignments.status', 'active')
            ->select('assignments.*', 'teachers.name as teacher_name', 'teachers.email as teacher_email')
            ->orderByRaw("CASE assignments.role WHEN 'primary_teacher' THEN 0 WHEN 'teacher' THEN 1 ELSE 2 END")
            ->orderBy('teachers.name')->get();

        // Completed Sessions each Teacher was on, from the Session team plus the legacy primary_teacher_id.
        $completed = fn () => DB::table('core_liveclass_sessions as sessions')
            ->where('sessions.customer_id', $customerId)
            ->where('sessions.cohort_id', $id)
            ->where('sessions.status', 'completed')
            // Nobody teaches a self-study session, even one an older team fill reached.
            ->where('sessions.session_type', '!=', LiveClassSelfStudySession::TYPE);
        $teamPairs = $completed()
            ->join('core_liveclass_session_teachers as team', function ($join): void {
                $join->on('team.session_id', '=', 'sessions.id')->on('team.customer_id', '=', 'sessions.customer_id');
            })
            ->get(['sessions.id as session_id', 'team.teacher_id']);
        $legacyPairs = $completed()->whereNotNull('sessions.primary_teacher_id')
            ->get(['sessions.id as session_id', 'sessions.primary_teacher_id as teacher_id']);
        $teacherSessionCounts = $teamPairs->concat($legacyPairs)
            ->unique(fn (object $pair): string => $pair->teacher_id.'|'.$pair->session_id)
            ->countBy('teacher_id');

        return [
            'teachers' => $teachers,
            'teacherSessionCounts' => $teacherSessionCounts->all(),
            'availableTeachers' => $this->availableTeachersQuery($customerId)
                ->reject(fn (object $teacher): bool => $teachers->contains('teacher_id', $teacher->id))
                ->values(),
        ];
    }

    private function scheduleTabData(Request $request, int $customerId, int $cohortId, object $cohort): array
    {
        $formMode = in_array($request->query('schedule_form'), ['create', 'view', 'edit'], true)
            ? $request->query('schedule_form')
            : null;

        return array_merge([
            'schedules' => $this->scheduleReadModel->paginate($customerId, $cohortId),
            'scheduleFormMode' => $formMode,
            'scheduleAcceptsNew' => ! $cohort->version_id || $this->versionResolver->runsInClass($customerId, (int) $cohort->version_id),
            'scheduleTimezones' => timezone_identifiers_list(),
        ], $this->scheduleReadModel->formState(
            $customerId, $cohortId, $formMode, $request->integer('schedule_id')
        ));
    }

    /**
     * The lessons of the Sessions a Schedule just created (?applied=, from the popup after saving it).
     * Only this Cohort's Sessions count, whatever the link says.
     */
    private function appliedLessons(Request $request, Collection $sessions): array
    {
        $ids = array_map('intval', explode(',', (string) $request->query('applied')));
        $applied = $sessions->whereIn('id', $ids)->whereNotNull('version_lesson_id')->sortBy('scheduled_start_at')->values();

        return [
            'appliedLessonIds' => $applied->pluck('version_lesson_id')->map(fn ($id): int => (int) $id)->unique()->values()->all(),
            'firstAppliedLessonId' => $applied->isEmpty() ? null : (int) $applied->first()->version_lesson_id,
        ];
    }

    private function sessionTabData(int $customerId, object $cohort, Collection $sessions): array
    {
        $versionLessons = collect();
        $versionActivities = collect();
        if ($cohort->version_id) {
            $versionLessons = DB::table('core_course_template_version_lessons')
                ->where('customer_id', $customerId)->where('template_version_id', $cohort->version_id)
                ->get([
                    'id', 'title_snapshot', 'sort_order', 'short_description_snapshot', 'description_snapshot',
                    'lesson_type', 'is_preview', 'unlock_rule_snapshot', 'unlock_at_snapshot',
                ]);
            $lessonTitles = $versionLessons->pluck('title_snapshot', 'id');
            $prerequisiteTitles = DB::table('core_course_template_version_lesson_prerequisites')
                ->where('customer_id', $customerId)->where('template_version_id', $cohort->version_id)
                ->orderBy('sort_order')
                ->get(['version_lesson_id', 'prerequisite_version_lesson_id'])
                ->groupBy('version_lesson_id')
                ->map(fn (Collection $rows): array => $rows->map(fn (object $row): ?string => $lessonTitles->get($row->prerequisite_version_lesson_id))->filter()->values()->all());
            $versionLessons->each(function (object $lesson) use ($prerequisiteTitles): void {
                $lesson->prerequisite_titles = $prerequisiteTitles->get($lesson->id, []);
            });
            $versionActivities = DB::table('core_course_template_version_activities')
                ->where('customer_id', $customerId)->where('template_version_id', $cohort->version_id)
                ->where('activity_type', 'live_class')
                ->get([
                    'id', 'version_lesson_id', 'title_snapshot', 'live_class_url_snapshot', 'sort_order',
                    'description_snapshot', 'estimated_duration_seconds_snapshot', 'completion_rule', 'is_preview', 'is_required',
                    'unlock_rule_snapshot', 'unlock_after_version_activity_id',
                    'available_anytime', 'available_before_session', 'available_during_session', 'available_after_session',
                ]);
            // Pickers follow the class's own order, as the programme above them does (ADR-0023 §6).
            $versionLessons = $this->contentOrder->lessons($customerId, (int) $cohort->id, $versionLessons);
            $versionActivities = $this->contentOrder->activities($customerId, (int) $cohort->id, $versionActivities);
        }

        $availableTeachers = DB::table('core_course_cohort_teachers as assignments')
            ->join('users as teachers', function ($join) use ($customerId): void {
                $join->on('teachers.id', '=', 'assignments.teacher_id')
                    ->where('teachers.customer_id', $customerId)
                    ->where('teachers.role', 'teacher')
                    ->where('teachers.status', 'active');
            })
            ->where('assignments.customer_id', $customerId)
            ->where('assignments.cohort_id', $cohort->id)
            ->where('assignments.status', 'active')
            ->orderByRaw("CASE assignments.role WHEN 'primary_teacher' THEN 0 WHEN 'teacher' THEN 1 ELSE 2 END")
            ->orderBy('teachers.name')
            ->get([
                'teachers.id', 'teachers.name', 'teachers.email', 'teachers.phone',
                'assignments.role', 'assignments.assigned_from', 'assignments.assigned_to',
            ]);

        $plannedOccurrences = $this->sessionReadModel->plannedOccurrences($customerId, (int) $cohort->id);

        return [
            'versionLessons' => $versionLessons,
            'versionActivities' => $versionActivities,
            'availableTeachers' => $availableTeachers,
            'sessions' => $sessions,
            'contentTree' => $this->contentTree->build(
                $customerId,
                (int) $cohort->id,
                $cohort->version_id ? (int) $cohort->version_id : null,
                $sessions,
                $cohort->is_mutable ? $plannedOccurrences : collect(),
                $availableTeachers
            ),
            'sessionWindow' => CourseCohortSessionWindow::for($cohort),
            'sessionAcceptsNew' => ! $cohort->version_id || $this->versionResolver->runsInClass($customerId, (int) $cohort->version_id),
            'plannedOccurrences' => $plannedOccurrences,
        ];
    }

    private function attendanceTabData(Request $request, int $customerId, int $id, $sessions): array
    {
        // Opens on the latest Session that has begun, the one being recorded now; before any has, on the first (Owner 2026-11-18).
        $now = now();
        $default = $sessions->filter(fn (object $session): bool => LiveClassSessionTime::utc((string) $session->scheduled_start_at, $session->timezone ?? null)->lte($now))
            ->sortBy(fn (object $session): string => (string) $session->scheduled_start_at)->last() ?? $sessions->first();
        $selectedSessionId = $request->integer('session_id') ?: $default?->id;
        if ($selectedSessionId && ! $sessions->contains('id', $selectedSessionId)) {
            $selectedSessionId = $default?->id;
        }
        $selected = $selectedSessionId ? $sessions->firstWhere('id', $selectedSessionId) : null;

        return [
            'sessions' => $sessions,
            'selectedSessionId' => $selectedSessionId,
            'attendance' => $selectedSessionId ? $this->attendanceRecorder->roster($customerId, $id, (int) $selectedSessionId) : collect(),
            'attendanceHistory' => $selectedSessionId ? $this->attendanceRecorder->history($customerId, (int) $selectedSessionId) : collect(),
            'attendanceTool' => $selected ? LiveClassAttendanceRecorder::tool($selected) : 'board',
        ];
    }

    private function recordingTabData(int $customerId, int $id, Collection $sessions): array
    {
        $recordings = DB::table('core_liveclass_recordings as recordings')
            ->join('core_liveclass_sessions as sessions', 'sessions.id', '=', 'recordings.session_id')
            ->where('recordings.customer_id', $customerId)->where('sessions.cohort_id', $id)
            ->orderByDesc('recordings.id')
            ->select('recordings.*', 'sessions.title as session_title', 'sessions.session_no')
            ->get();

        $sessions = $sessions
            ->filter(fn (object $session): bool => $this->sessionPolicy->canCreateRecording($session, now()))
            ->values();

        return ['sessions' => $sessions, 'recordings' => $recordings];
    }

    public function edit(Request $request, int $id): RedirectResponse
    {
        $this->authorizeCohortManager($request, $id);

        $customerId = $this->customerId();
        $cohort = $this->findCohort($customerId, $id);
        if ($request->query('tab') === 'students' && ! $this->inTeacherCohortArea()) {
            return redirect()->route($this->cohortArea().'.show', [
                'id' => $cohort->id,
                'tab' => 'students',
                'manage' => 1,
            ]);
        }

        return redirect()->route($this->cohortArea().'.show', [
            'id' => $cohort->id,
            'edit' => 1,
        ]);
    }

    public function update(Request $request, int $id)
    {
        $this->authorizeCohortManager($request, $id);

        $customerId = $this->customerId();
        $cohort = $this->findCohort($customerId, $id);
        abort_if($cohort->status === 'archived' || $cohort->status === 'completed', 422);
        $validated = $this->validatedUpdateData($request, $customerId, $cohort);

        DB::transaction(function () use ($customerId, $id, $validated): void {
            $locked = DB::table('core_course_cohorts')->where('customer_id', $customerId)
                ->where('id', $id)->lockForUpdate()->first();
            abort_if(! $locked, 404);
            $activeCount = DB::table('core_course_cohort_students')->where('customer_id', $customerId)
                ->where('cohort_id', $id)->where('status', 'active')->count();
            if ($validated['capacity'] !== null && (int) $validated['capacity'] < $activeCount) {
                throw ValidationException::withMessages([
                    'capacity' => __('lf.LF_course_cohort_validation_capacity_below_membership'),
                ]);
            }

            // Authoritative re-check, now that the Cohort row is locked.
            // validatedUpdateData() already ran the same check for early UX
            // feedback, but that pass had no lock and cannot be trusted: a
            // Schedule may have been created in between. This is the copy that
            // actually protects the invariant.
            $scheduleWindowErrors = $this->scheduleWindowErrors(
                $customerId,
                $id,
                $validated['start_date'] ?? null,
                $validated['end_date'] ?? null
            );
            if ($scheduleWindowErrors !== []) {
                throw ValidationException::withMessages(['start_date' => $scheduleWindowErrors]);
            }
            $sessionWindowError = $this->sessionWindowError(
                $customerId,
                $id,
                $validated['start_date'] ?? null,
                $validated['end_date'] ?? null
            );
            if ($sessionWindowError !== null) {
                throw ValidationException::withMessages(['start_date' => $sessionWindowError]);
            }

            $values = [
                'name' => $validated['name'],
                'capacity' => $validated['capacity'] ?? null,
                'start_date' => $validated['start_date'] ?? null,
                'end_date' => $validated['end_date'] ?? null,
                'notes' => $validated['notes'] ?? null,
                'default_meeting_url' => filled($validated['default_meeting_url'] ?? null) ? trim($validated['default_meeting_url']) : null,
                'updated_at' => now(),
            ];
            // A form without the field (an older page, an API caller) leaves the Cohort's policy as it is.
            if (array_key_exists('attendance_policy_id', $validated)) {
                $policyId = filled($validated['attendance_policy_id']) ? (int) $validated['attendance_policy_id'] : null;
                $values['attendance_policy_id'] = $policyId !== null && DB::table(LiveClassAttendancePolicies::TABLE)
                    ->where('customer_id', $customerId)->where('id', $policyId)->where('is_default', 1)->exists() ? null : $policyId;
            }

            if ($locked->product_id && ! $locked->version_id) {
                $version = $this->versionResolver->resolve($customerId, (int) $locked->product_id, true);
                abort_if(! $version, 422, __('lf.LF_course_cohort_validation_active_item'));
                $values['version_id'] = $version->version_id;
            }

            DB::table('core_course_cohorts')->where('customer_id', $customerId)->where('id', $id)->update($values);

            DB::table('core_course_cohort_teachers')
                ->where('customer_id', $customerId)
                ->where('cohort_id', $id)
                ->where('role', 'primary_teacher')
                ->where('status', 'active')
                ->update([
                    'assigned_from' => $values['start_date'],
                    'assigned_to' => $values['end_date'],
                    'updated_at' => now(),
                ]);
            if ($values['start_date'] && $values['end_date']) {
                $this->fitTeacherPeriods($customerId, $id, Carbon::parse($values['start_date'])->toDateString(), Carbon::parse($values['end_date'])->toDateString());
            }
        }, 3);

        return redirect()
            ->route($this->cohortArea().'.show', $id)
            ->with('success', __('lf.LF_course_cohort_common_updated'));
    }

    public function activate(Request $request, int $id)
    {
        $this->authorizeCohortManager($request, $id);
        $this->lifecycleService->activate($this->customerId(), $id);

        return redirect()->route($this->cohortArea().'.show', $id)
            ->with('success', __('lf.LF_course_cohort_lifecycle_activated'));
    }

    public function complete(Request $request, int $id)
    {
        $this->authorizeAdmin($request);
        $this->lifecycleService->complete($this->customerId(), $id);

        return redirect()->route($this->cohortArea().'.show', $id)
            ->with('success', __('lf.LF_course_cohort_lifecycle_completed'));
    }

    public function archive(Request $request, int $id)
    {
        $this->authorizeAdmin($request);

        $this->lifecycleService->archive($this->customerId(), $id);

        return redirect()
            ->route($this->cohortArea().'.show', $id)
            ->with('success', __('lf.LF_course_cohort_lifecycle_archived'));
    }

    public function bulkDestroy(Request $request)
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['required', 'integer', 'distinct'],
        ]);
        $ids = array_map('intval', $validated['ids']);
        foreach ($ids as $id) {
            $this->authorizeCohortManager($request, $id, 'class.delete');
        }
        // The teacher's own primary assignment does not keep their empty draft alive (ADR-0033 D7).
        $ownPrimaryTeacherId = $this->inTeacherCohortArea() ? (int) $request->user()->id : null;

        try {
            $this->lifecycleService->destroyEmptyDrafts($this->customerId(), $ids, $ownPrimaryTeacherId);
        } catch (ValidationException $exception) {
            $blocked = $exception->errors()['lifecycle'][0];

            return $request->expectsJson()
                ? response()->json(['message' => $blocked], 409)
                : back()->withErrors(['lifecycle' => $blocked]);
        }

        $message = trans_choice('lf.LF_course_cohort_bulk_deleted', count($ids), ['count' => count($ids)]);

        return $request->expectsJson()
            ? response()->json(['message' => $message])
            : redirect($this->areaViewData()['cohortIndexUrl'])->with('success', $message);
    }

    /**
     * What differs between the admin's and the teacher's class pages (ADR-0033 D7): the teacher's list is "Lớp của
     * tôi", and the admin-only controls (enrolment, class teachers, attendance policy, archive) are not drawn.
     */
    private function areaViewData(): array
    {
        $teacher = $this->inTeacherCohortArea();

        return [
            'cohortAdmin' => ! $teacher,
            'cohortIndexUrl' => route($teacher ? 'teacher.cohorts.index' : 'admin.course-cohorts.index'),
        ];
    }

    private function cohortFieldLabels(): array
    {
        return [
            'product_id' => __('lf.LF_course_cohort_common_product'),
            'name' => __('lf.LF_course_cohort_common_name'),
            'capacity' => __('lf.LF_course_cohort_common_capacity'),
            'start_date' => __('lf.LF_course_cohort_common_start_date'),
            'end_date' => __('lf.LF_course_cohort_common_end_date'),
            'notes' => __('lf.LF_course_cohort_common_notes'),
            'default_meeting_url' => __('lf.LF_course_cohort_default_meeting_url'),
        ];
    }

    private function validatedCreateData(Request $request, int $customerId): array
    {
        $input = array_intersect_key($request->request->all(), array_flip([
            'product_id', 'name', 'capacity', 'start_date', 'end_date', 'notes',
        ]));

        $validator = Validator::make($input, [
            'product_id' => ['required', 'integer', 'min:1'],
            'name' => ['required', 'string', 'max:255'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_CAPACITY],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'notes' => ['nullable', 'string', 'max:'.self::MAX_NOTES],
        ], [], $this->cohortFieldLabels());

        $validator->after(function ($validator) use ($request, $customerId): void {
            foreach ([
                'customer_id', 'version_id', 'teacher_id', 'student_id',
                'cohort_document_file', 'cohort_attachment_file',
            ] as $managed) {
                if ($request->has($managed) || $request->hasFile($managed)) {
                    $validator->errors()->add($managed, __('lf.LF_course_cohort_validation_managed'));
                }
            }

            $this->validatePeriodLength($validator);

            $productId = (int) $request->input('product_id');
            $resolved = $productId > 0 ? $this->versionResolver->resolve($customerId, $productId) : null;
            if ($productId > 0 && ! $resolved) {
                $validator->errors()->add('product_id', __('lf.LF_course_cohort_validation_active_item'));
            } elseif ($resolved && ! in_array($resolved->course_type, CourseType::COHORT_VALUES, true)) {
                $validator->errors()->add('product_id', __('lf.LF_course_type_cohort_product_not_allowed'));
            }
        });

        return $validator->validate();
    }

    private function validatedUpdateData(Request $request, int $customerId, object $cohort): array
    {
        $input = array_intersect_key($request->request->all(), array_flip([
            'name', 'capacity', 'start_date', 'end_date', 'notes', 'default_meeting_url', 'attendance_policy_id',
        ]));

        $validator = Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_CAPACITY],
            // Only an older class still without its operating period may stay without one.
            'start_date' => [$cohort->start_date && $cohort->end_date ? 'required' : 'nullable', 'required_with:end_date', 'date'],
            'end_date' => [$cohort->start_date && $cohort->end_date ? 'required' : 'nullable', 'required_with:start_date', 'date', 'after_or_equal:start_date'],
            'notes' => ['nullable', 'string', 'max:'.self::MAX_NOTES],
            'default_meeting_url' => ['nullable', 'string', 'max:2000', 'url:http,https'],
            // Only a policy of this tenant; the tenant default is stored as NULL so the Cohort keeps following it.
            'attendance_policy_id' => ['nullable', 'integer', Rule::exists(LiveClassAttendancePolicies::TABLE, 'id')
                ->where('customer_id', $customerId)],
        ], ['attendance_policy_id.exists' => __('lf.LF_attendance_policy_cohort_invalid')], $this->cohortFieldLabels());

        $validator->after(function ($validator) use ($request, $customerId, $cohort, $input): void {
            // The attendance policy stays with admins (ADR-0033 D7).
            $managedFields = $this->inTeacherCohortArea()
                ? ['customer_id', 'version_id', 'teacher_id', 'attendance_policy_id']
                : ['customer_id', 'version_id', 'teacher_id'];
            foreach ($managedFields as $managed) {
                if ($request->has($managed)) {
                    $validator->errors()->add($managed, __('lf.LF_course_cohort_validation_managed'));
                }
            }

            foreach (['cohort_document_file', 'cohort_attachment_file'] as $managedFile) {
                if ($request->hasFile($managedFile)) {
                    $validator->errors()->add($managedFile, __('lf.LF_course_cohort_validation_managed'));
                }
            }

            if ($request->has('product_id')
                && (int) $request->input('product_id') !== (int) $cohort->product_id) {
                $validator->errors()->add('product_id', __('lf.LF_course_cohort_validation_binding_locked'));
            }

            if ((int) $cohort->customer_id !== $customerId) {
                $validator->errors()->add('customer_id', __('lf.LF_course_cohort_validation_managed'));
            }

            $hasPrimaryTeacher = DB::table('core_course_cohort_teachers')
                ->where('customer_id', $customerId)
                ->where('cohort_id', $cohort->id)
                ->where('role', 'primary_teacher')
                ->where('status', 'active')
                ->exists();
            if ($hasPrimaryTeacher && (empty($input['start_date']) || empty($input['end_date']))) {
                $validator->errors()->add('start_date', __('lf.LF_course_cohort_teacher_validation_primary_period_required'));
            }

            $data = $validator->getData();
            if (($data['start_date'] ?? null) !== $cohort->start_date || ($data['end_date'] ?? null) !== $cohort->end_date) {
                $this->validatePeriodLength($validator);
            }

            // A running class ends by itself after its end date: moving that date into the past would end it at
            // once, so a changed end date starts today at the earliest (ADR-0022 Amendment 1.4, 2026-11-19).
            $newEnd = $cohort->status === 'active' && ! $validator->errors()->has('end_date') && ! empty($input['end_date'])
                ? Carbon::parse((string) $input['end_date'])->toDateString() : null;
            if ($newEnd !== null && $newEnd !== substr((string) $cohort->end_date, 0, 10)
                && $newEnd < now(config('app.timezone'))->toDateString()) {
                $validator->errors()->add('end_date', __('lf.LF_course_cohort_validation_end_date_past'));
            }

            // UX-only pass, run before any lock. It gives the user field-level
            // feedback without waiting on the transaction below, which is the
            // one that actually enforces this rule: a Schedule can be created
            // concurrently between this check and the write, so this result is
            // never trusted for the write itself.
            if (! $validator->errors()->hasAny(['start_date', 'end_date'])) {
                foreach ($this->scheduleWindowErrors(
                    $customerId,
                    (int) $cohort->id,
                    $input['start_date'] ?? null,
                    $input['end_date'] ?? null
                ) as $message) {
                    $validator->errors()->add('start_date', $message);
                }
            }
        });

        return $validator->validate();
    }

    /** A mistyped year would make a class that never ends and a schedule preview of thousands of dates. */
    private function validatePeriodLength(ValidatorInstance $validator): void
    {
        ['start_date' => $start, 'end_date' => $end] = $validator->getData() + ['start_date' => null, 'end_date' => null];
        if ($start && $end && ! $validator->errors()->hasAny(['start_date', 'end_date'])
            && CarbonImmutable::parse((string) $end)->gt(CarbonImmutable::parse((string) $start)->addYears(self::MAX_PERIOD_YEARS))) {
            $validator->errors()->add('end_date', __('lf.LF_course_cohort_validation_period_max', ['years' => self::MAX_PERIOD_YEARS]));
        }
    }

    /**
     * The other teachers' periods stay inside the class's (core_course_cohort_teachers): a date the class no longer
     * covers moves to its new edge. A teacher left with no day at all is for the admin to change first.
     */
    private function fitTeacherPeriods(int $customerId, int $cohortId, string $startsOn, string $endsOn): void
    {
        $assignments = DB::table('core_course_cohort_teachers as assignments')
            ->join('users as teachers', fn ($join) => $join->on('teachers.id', '=', 'assignments.teacher_id')
                ->where('teachers.customer_id', $customerId))
            ->where('assignments.customer_id', $customerId)->where('assignments.cohort_id', $cohortId)
            ->where('assignments.role', '!=', 'primary_teacher')->where('assignments.status', 'active')
            ->orderBy('assignments.id')
            ->get(['assignments.id', 'assignments.assigned_from', 'assignments.assigned_to', 'teachers.name']);

        foreach ($assignments as $assignment) {
            $from = $assignment->assigned_from ? substr((string) $assignment->assigned_from, 0, 10) : null;
            $to = $assignment->assigned_to ? substr((string) $assignment->assigned_to, 0, 10) : null;
            if (($from !== null && $from > $endsOn) || ($to !== null && $to < $startsOn)) {
                $date = fn (?string $value): string => $value ? Carbon::parse($value)->format('d/m/Y') : '…';
                throw ValidationException::withMessages(['start_date' => __('lf.LF_course_cohort_validation_teacher_outside_operation', [
                    'name' => $assignment->name, 'from' => $date($from), 'to' => $date($to),
                ])]);
            }
            $fitted = [
                'assigned_from' => $from !== null ? max($from, $startsOn) : null,
                'assigned_to' => $to !== null ? min($to, $endsOn) : null,
            ];
            if ($fitted !== ['assigned_from' => $from, 'assigned_to' => $to]) {
                DB::table('core_course_cohort_teachers')->where('customer_id', $customerId)->where('id', $assignment->id)
                    ->update($fitted + ['updated_at' => now()]);
            }
        }
    }

    private function scheduleWindowErrors(
        int $customerId,
        int $cohortId,
        ?string $startsOn,
        ?string $endsOn
    ): array {
        $schedules = DB::table('core_liveclass_schedules')
            ->where('customer_id', $customerId)
            ->where('cohort_id', $cohortId)
            ->when($startsOn && $endsOn, function ($query) use ($startsOn, $endsOn): void {
                $query->where(function ($query) use ($startsOn, $endsOn): void {
                    $query->where('starts_on', '<', $startsOn)
                        ->orWhere('ends_on', '>', $endsOn);
                });
            })
            ->orderBy('starts_on')
            ->orderBy('id')
            ->get(['name', 'starts_on', 'ends_on']);

        if ($startsOn && $endsOn) {
            return $schedules->map(fn (object $schedule): string => __(
                'lf.LF_course_cohort_validation_schedule_outside_operation',
                [
                    'name' => $schedule->name,
                    'from' => Carbon::parse($schedule->starts_on)->format('d/m/Y'),
                    'to' => Carbon::parse($schedule->ends_on)->format('d/m/Y'),
                ]
            ))->all();
        }

        return $schedules->isEmpty()
            ? []
            : [__('lf.LF_course_cohort_validation_schedule_requires_operation')];
    }

    /**
     * Every Session that is not cancelled must stay inside the operating period
     * (core_liveclass_sessions.md, Cohort Schedule Boundary Amendment), so the
     * dates cannot shrink past one, nor be cleared while the class has any.
     * Session times are wall-clock in their own timezone; the period is local dates.
     */
    private function sessionWindowError(int $customerId, int $cohortId, ?string $startsOn, ?string $endsOn): ?string
    {
        $sessions = DB::table('core_liveclass_sessions')
            ->where('customer_id', $customerId)->where('cohort_id', $cohortId)
            ->where('status', '!=', 'cancelled')
            ->orderBy('scheduled_start_at')->orderBy('id')
            ->get(['title', 'scheduled_start_at', 'scheduled_end_at', 'timezone']);
        if ($sessions->isEmpty()) {
            return null;
        }
        if (! $startsOn || ! $endsOn) {
            return __('lf.LF_course_cohort_validation_session_requires_operation');
        }

        // The period is anchored in each Session's own timezone, the frame the Session was
        // admitted in (CourseCohortOperationController::validateSessionScheduleWindow), so a
        // Session accepted on the last evening is not judged outside afterwards.
        $outside = $sessions->first(function (object $session) use ($startsOn, $endsOn): bool {
            $timezone = $session->timezone ?: config('app.timezone');

            return LiveClassSessionTime::utc($session->scheduled_start_at, $timezone)->lt(CarbonImmutable::parse($startsOn, $timezone)->startOfDay())
                || LiveClassSessionTime::utc($session->scheduled_end_at, $timezone)->gt(CarbonImmutable::parse($endsOn, $timezone)->endOfDay());
        });

        return $outside ? __('lf.LF_course_cohort_validation_session_outside_operation', [
            'title' => $outside->title,
            'at' => CarbonImmutable::parse($outside->scheduled_start_at)->format('d/m/Y H:i'),
        ]) : null;
    }

    private function cohortValues(array $validated, array $extra = []): array
    {
        return array_merge([
            'product_id' => $validated['product_id'] ?? null,
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'status' => $validated['status'],
            'capacity' => $validated['capacity'] ?? null,
            'start_date' => $validated['start_date'] ?? null,
            'end_date' => $validated['end_date'] ?? null,
            'notes' => $validated['notes'] ?? null,
        ], $extra);
    }

    private function findCohort(int $customerId, int $id): object
    {
        $lessonCounts = DB::table('core_course_template_version_lessons as lesson_counts')
            ->selectRaw('COUNT(*)')
            ->whereColumn('lesson_counts.customer_id', 'cohorts.customer_id')
            ->whereColumn('lesson_counts.template_version_id', 'versions.id');
        $activityCounts = DB::table('core_course_template_version_activities as activity_counts')
            ->selectRaw('COUNT(*)')
            ->whereColumn('activity_counts.customer_id', 'cohorts.customer_id')
            ->whereColumn('activity_counts.template_version_id', 'versions.id');

        $cohort = DB::table('core_course_cohorts as cohorts')
            ->leftJoin('core_course_products as products', function ($join) use ($customerId): void {
                $join->on('products.id', '=', 'cohorts.product_id')
                    ->where('products.customer_id', '=', $customerId);
            })
            ->leftJoin('core_course_template_versions as versions', function ($join) use ($customerId): void {
                $join->on('versions.id', '=', 'cohorts.version_id')
                    ->where('versions.customer_id', '=', $customerId);
            })
            ->where('cohorts.customer_id', $customerId)
            ->where('cohorts.id', $id)
            ->select(
                'cohorts.*',
                'products.title as product_title',
                'products.product_code',
                'products.registration_starts_at as product_registration_starts_at',
                'products.registration_ends_at as product_registration_ends_at',
                'versions.title_snapshot as version_title',
                'versions.version_number',
                'versions.version_code',
                'versions.template_id as version_template_id',
                'versions.course_type_snapshot as course_type'
            )
            ->selectSub($lessonCounts, 'lesson_count')
            ->selectSub($activityCounts, 'activity_count')
            ->first();

        abort_if(! $cohort, 404);

        return CourseCohortMutationPolicy::decorate($cohort);
    }

    private function cohortTabs(?object $cohort, string $routePrefix, string $activeTab, array $counts = []): array
    {
        $exists = $cohort !== null;
        $historical = $exists && in_array($cohort->status, ['completed', 'archived'], true);
        $active = $exists && $cohort->status === 'active';
        // Attendance gating asks a different question from the Sessions badge:
        // "is any Session eligible for attendance", not "how many Sessions".
        $hasSessions = ($counts['attendance_eligible'] ?? 0) > 0;
        // Attendance and Recording are unfinished; see config/liveclass.php. The
        // flag wins over every lifecycle condition so the tab reports the real
        // reason instead of a lifecycle one it would satisfy today.
        $attendanceEnabled = (bool) config('liveclass.attendance_enabled');
        $recordingEnabled = (bool) config('liveclass.recording_enabled');

        $definitions = [
            'overview' => [true, null],
            'students' => [$exists, 'LF_course_cohort_tab_students_locked_create'],
            'teachers' => [$exists, 'LF_course_cohort_tab_teachers_locked_create'],
            'schedules' => [$exists, 'LF_course_cohort_tab_schedules_locked_create'],
            'sessions' => [$exists, 'LF_course_cohort_tab_sessions_locked_create'],
            'attendance' => [$attendanceEnabled && ($historical || ($active && $hasSessions)), match (true) {
                ! $attendanceEnabled => 'LF_course_cohort_tab_attendance_locked_development',
                ! $exists => 'LF_course_cohort_tab_attendance_locked_create',
                $active => 'LF_course_cohort_tab_attendance_locked_sessions',
                default => 'LF_course_cohort_tab_attendance_locked_active',
            }],
            'recordings' => [$recordingEnabled && ($historical || $active), match (true) {
                ! $recordingEnabled => 'LF_course_cohort_tab_recordings_locked_development',
                ! $exists => 'LF_course_cohort_tab_recordings_locked_create',
                default => 'LF_course_cohort_tab_recordings_locked_active',
            }],
        ];

        // Recordings stay with admins (ADR-0033 D7).
        if ($this->inTeacherCohortArea()) {
            unset($definitions['recordings']);
        }

        return collect($definitions)->map(function (array $state, string $key) use ($cohort, $routePrefix, $activeTab, $historical, $counts): array {
            [$accessible, $lockedReasonKey] = $state;
            $route = null;
            if ($cohort && $accessible) {
                $route = route($routePrefix.'.show', $key === 'overview'
                    ? ['id' => $cohort->id]
                    : ['id' => $cohort->id, 'tab' => $key]);
            }

            return [
                'key' => $key,
                'label' => __('lf.LF_course_cohort_tab_'.$key),
                'visible' => true,
                'accessible' => $accessible,
                'read_only' => $historical,
                'status' => $key === $activeTab ? 'active' : ($accessible ? ($historical ? 'read_only' : 'available') : 'locked'),
                'note' => __('lf.LF_course_cohort_tab_'.$key.($cohort ? '_detail_note' : '_note')),
                'locked_reason' => $accessible || ! $lockedReasonKey ? null : __('lf.'.$lockedReasonKey),
                'route' => $route,
                'badge' => $counts[$key] ?? null,
            ];
        })->values()->all();
    }
}
