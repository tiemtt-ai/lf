<?php

namespace App\Http\Controllers\Assessment;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Assessment\AssessmentDrawService;
use App\Services\Assessment\AssessmentAssignmentService as Assignments;
use App\Services\Assessment\AssessmentAttemptLeaveService;
use App\Services\Assessment\AssessmentAttemptService as Attempts;
use App\Services\Assessment\AssessmentCompositeAttemptService as Composites;
use App\Services\Assessment\AssessmentGraderService as Graders;
use App\Services\Assessment\AssessmentGradingService as Grading;
use App\Services\Assessment\AssessmentInterviewService;
use App\Services\Assessment\AssessmentQuizPublishService;
use App\Services\Assessment\AssessmentQuizService as Quizzes;
use App\Services\Assessment\AssessmentRegistrationService as Registrations;
use App\Services\Assessment\AssessmentStatisticsService;
use App\Services\Assessment\GradeScale;
use App\Services\MediaService;
use App\Services\TeacherPermissions;
use App\Support\TenantContext;
use App\Support\XlsxDownload;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Kết quả & Chấm bài of the Kiểm tra module: the attempts list (with the "Chờ chấm" view), one attempt read from its
 * frozen version, grading of essay / speaking answers, and who holds an attempt (Giao chấm / Nhận chấm / Trả lại,
 * ADR-0027). Which attempts each user reaches is AssessmentGradingService::scoped.
 */
final class AssessmentResultController extends Controller
{
    /** What the Trạng thái column shows, and the status filter's values: Đang làm, Chờ thi Nói, Chờ chấm, Đã chấm, Chấm tự động. */
    public const STATES = ['in_progress', 'interview', 'pending', 'completed', 'not_required'];

    public function __construct(
        private readonly Grading $grading,
        private readonly Attempts $attempts,
        private readonly MediaService $media,
        private readonly AssessmentStatisticsService $statistics,
        private readonly Graders $graders,
    ) {}

    public function index(Request $request): View
    {
        $customerId = $this->customerId();
        $user = $request->user();
        $filters = $this->listFilters($request);
        // A holder who can no longer grade would keep their attempts out of everyone else's Chờ chấm.
        $this->graders->releaseStaleHolders($customerId);

        $attempts = $this->listQuery($customerId, $user, $filters)
            ->paginate(10)
            ->withQueryString();

        return view('assessments.results.index', [
            'attempts' => $attempts,
            'filters' => $filters,
            'pendingCount' => $this->pendingCount($customerId, $user),
            'gradeOptions' => $filters['quiz_id'] !== null ? $this->gradeOptions($customerId, $user, $filters['quiz_id']) : [],
            // Quizzes the user can reach attempts of (their own, and those they grade), for the quiz filter.
            'quizzes' => $this->grading->scoped($customerId, $user)->whereNotNull('z.current_version_id')
                ->groupBy('z.id', 'z.title')->orderBy('z.title')->get(['z.id', 'z.title']),
            'teachers' => $user->role === 'customer_admin' ? $this->graders->teachers($customerId)->orderBy('name')->get(['id', 'name']) : collect(),
            // Nhận chấm needs `assessment.grading` (ADR-0033 D3), as on the attempt page.
            'mayGrade' => app(TeacherPermissions::class)->may($user, 'assessment.grading'),
            'routePrefix' => $this->routePrefix($request),
        ]);
    }

    /** The list as .xlsx: the tab and filters on screen, every page, only the attempts this user may see. */
    public function export(Request $request): Response
    {
        $this->routePrefix($request);
        $attempts = $this->listQuery($this->customerId(), $request->user(), $this->listFilters($request))
            ->limit(XlsxDownload::MAX_ROWS)
            ->get();
        // Tính điểm (ADR-0036 Amendment 1.14, D9.7.6): each student's điểm chính thức in each quiz, read from every
        // attempt this user may see, whatever the list filters; an attempt of a stage has none.
        $official = $attempts->isEmpty() ? collect() : $this->grading->scoped($this->customerId(), $request->user())
            ->whereIn('a.user_id', $attempts->pluck('user_id')->unique())->whereIn('a.quiz_id', $attempts->pluck('quiz_id')->unique())
            ->whereNull('a.attempt_stage_id')->where('a.status', 'graded')
            // Luyện tập has no điểm chính thức (D9.7).
            ->whereExists(fn ($version) => $version->selectRaw('1')->from(Quizzes::VERSIONS_TABLE.' as ov')
                ->whereColumn('ov.id', 'a.quiz_version_id')->whereColumn('ov.customer_id', 'a.customer_id')->where('ov.assessment_type', '<>', 'practice'))
            ->get(['a.id', 'a.user_id', 'a.quiz_id', 'a.status', 'a.score_percentage', 'a.submitted_at'])
            ->groupBy(fn (object $attempt) => $attempt->user_id.'-'.$attempt->quiz_id)
            ->map(fn ($mine) => (int) Attempts::official($mine)?->id)->flip();

        return XlsxDownload::response(
            [
                __('lf.table_no'), __('lf.LF_assessment_registration_student'), __('lf.LF_common_label_email'),
                __('lf.LF_assessment_registration_quiz'), __('lf.LF_export_col_version'), __('lf.LF_export_col_attempt_no'),
                __('lf.LF_assessment_result_started_at'), __('lf.LF_assessment_result_submitted_at'),
                __('lf.LF_assessment_result_score'), __('lf.LF_export_col_max_score'), __('lf.LF_export_col_score_percentage'),
                __('lf.LF_export_col_result'), __('lf.LF_assessment_grade_label'), __('lf.LF_assessment_category_status'), __('lf.LF_export_col_counts'),
            ],
            $attempts->values()->map(fn (object $attempt, int $index) => [
                $index + 1, $attempt->student_name, $attempt->student_email, $attempt->quiz_title, $attempt->version_no,
                $attempt->attempt_no, XlsxDownload::dateTime($attempt->started_at), XlsxDownload::dateTime($attempt->submitted_at),
                // A Bài thi tổ hợp not graded yet has no score, as on screen (rà Kết quả 2026-12-09): blank, not its running total.
                ...($attempt->quiz_kind === 'composite' && $attempt->grading_status === 'pending'
                    ? ['', XlsxDownload::number($attempt->max_score), '']
                    : [XlsxDownload::number($attempt->score), XlsxDownload::number($attempt->max_score),
                        $attempt->score_percentage === null ? '' : XlsxDownload::number($attempt->score_percentage).'%']),
                $attempt->passed === null ? '' : __($attempt->passed ? 'lf.LF_assessment_result_passed' : 'lf.LF_assessment_result_failed'),
                (string) ($attempt->grade_label ?? ''),
                // The word of the Trạng thái column, Chờ thi Nói included.
                __('lf.LF_assessment_result_state_'.match (true) {
                    $attempt->status === 'in_progress' => 'in_progress',
                    (int) $attempt->interview_waiting > 0 => 'interview',
                    default => $attempt->grading_status,
                }),
                $official->has((int) $attempt->id) ? __('lf.LF_export_counts_yes') : '',
            ]),
            __('lf.LF_export_file_results'),
            __('lf.LF_navigation_menu_assessment_results'),
        );
    }

    /**
     * `grader`: all, mine, unassigned, mine_unassigned, or a teacher id (admins). A teacher opening Chờ chấm starts on
     * "mine + unassigned" (ADR-0027 D4); `all` shows everything they may see.
     *
     * @return array{keyword: string, quiz_id: ?int, status: ?string, tab: string, grader: string, grade: ?string}
     */
    private function listFilters(Request $request): array
    {
        $validated = $request->validate([
            'keyword' => ['nullable', 'string', 'max:255'],
            'quiz_id' => ['nullable', 'integer'],
            'status' => ['nullable', 'string'],
            'tab' => ['nullable', 'string'],
            'grader' => ['nullable', 'string', 'max:20'],
            'grade' => ['nullable', 'string', 'max:50'],
        ]);
        $tab = ($validated['tab'] ?? null) === 'pending' ? 'pending' : 'all';
        $isAdmin = $request->user()->role === 'customer_admin';
        $grader = (string) ($validated['grader'] ?? '');
        $allowed = $isAdmin ? ['all', 'unassigned'] : ['all', 'mine', 'unassigned', 'mine_unassigned'];
        if (! in_array($grader, $allowed, true) && ! ($isAdmin && ctype_digit($grader))) {
            $grader = ! $isAdmin && $tab === 'pending' ? 'mine_unassigned' : 'all';
        }

        return [
            'keyword' => trim($validated['keyword'] ?? ''),
            'quiz_id' => isset($validated['quiz_id']) ? (int) $validated['quiz_id'] : null,
            // Chờ chấm holds submitted attempts only (an attempt turns pending on submit), so it has no status filter (rà Kết quả 2026-12-06).
            // The filter's values are the states the Trạng thái column shows (rà Kết quả 2026-12-09).
            'status' => $tab !== 'pending' && in_array($validated['status'] ?? null, self::STATES, true) ? $validated['status'] : null,
            'tab' => $tab,
            'grader' => $grader,
            // Xếp loại (ADR-0036 Amendment 1.22, D9.8.10): only with one quiz chosen, one of its labels.
            'grade' => isset($validated['quiz_id']) && in_array($validated['grade'] ?? null,
                $this->gradeOptions($this->customerId(), $request->user(), (int) $validated['quiz_id']), true) ? $validated['grade'] : null,
        ];
    }

    /**
     * The labels of a quiz's grade scales, the newest version's order first, then labels only older versions had: the
     * choices of the Xếp loại filter (ADR-0036 Amendment 1.22, D9.8.10). None for a quiz the user sees no attempt of.
     *
     * @return list<string>
     */
    private function gradeOptions(int $customerId, User $user, int $quizId): array
    {
        if ($user->role !== 'customer_admin' && ! $this->grading->scoped($customerId, $user)->where('a.quiz_id', $quizId)->exists()) {
            return [];
        }

        return DB::table(Quizzes::VERSIONS_TABLE)->where('customer_id', $customerId)->where('quiz_id', $quizId)
            ->whereNotNull('grade_scale')->orderByDesc('version_no')->pluck('grade_scale')
            ->flatMap(fn ($scale) => array_column(GradeScale::decode($scale), 'label'))->unique()->values()->all();
    }

    /** Chờ chấm count on the tab: for a teacher, what is theirs to grade (held by them or by nobody). Lịch hỏi thi shows it too. */
    public function pendingCount(int $customerId, User $user): int
    {
        return $this->withHolder($this->notComposite($this->grading->scoped($customerId, $user)->where('a.grading_status', 'pending')))
            ->when($user->role !== 'customer_admin', fn ($query) => $this->graderFilter($query, $user, 'mine_unassigned'))
            ->count();
    }

    /** Joins `ga` / `gu`: the teacher who holds the attempt, or the last one who held it to completion. */
    private function withHolder($query)
    {
        return $query
            ->leftJoin(Graders::ASSIGNMENTS_TABLE.' as ga', fn ($join) => $join->on('ga.attempt_id', '=', 'a.id')
                ->on('ga.customer_id', '=', 'a.customer_id')
                ->whereRaw('ga.id = (select max(gx.id) from '.Graders::ASSIGNMENTS_TABLE." gx where gx.attempt_id = a.id and gx.status in ('active', 'completed'))"))
            ->leftJoin('users as gu', 'gu.id', '=', 'ga.assigned_to_user_id');
    }

    /**
     * A Bài thi tổ hợp attempt is graded through the quizzes of its stages (ADR-0036 D5): it is never itself in Chờ chấm.
     */
    private function notComposite($query)
    {
        return $query->whereNotExists(fn ($exists) => $exists->selectRaw('1')->from(Composites::STAGES_TABLE.' as cst')
            ->whereColumn('cst.attempt_id', 'a.id')->whereColumn('cst.customer_id', 'a.customer_id'));
    }

    private function graderFilter($query, User $user, string $grader)
    {
        return match (true) {
            $grader === 'mine' => $query->where('ga.assigned_to_user_id', $user->id),
            $grader === 'unassigned' => $query->whereNull('ga.id'),
            $grader === 'mine_unassigned' => $query->where(fn ($query) => $query->whereNull('ga.id')->orWhere('ga.assigned_to_user_id', $user->id)),
            ctype_digit($grader) => $query->where('ga.assigned_to_user_id', (int) $grader),
            default => $query,
        };
    }

    /** @param  array{keyword: string, quiz_id: ?int, status: ?string, tab: string, grader: string}  $filters */
    private function listQuery(int $customerId, User $user, array $filters)
    {
        return $this->withHolder($this->grading->scoped($customerId, $user))
            ->leftJoin(Quizzes::VERSIONS_TABLE.' as v', 'v.id', '=', 'a.quiz_version_id')
            // A course attempt shows its course (ADR-0032 D5).
            ->leftJoin('core_course_products as cp', fn ($join) => $join->on('cp.id', '=', 'a.product_id')->on('cp.customer_id', '=', 'a.customer_id'))
            // "Nộp muộn" of a Lượt giao (ADR-0036 D4.2) is read from its due time.
            ->leftJoin(Assignments::TABLE.' as qa', fn ($join) => $join->on('qa.id', '=', 'reg.assignment_id')->on('qa.customer_id', '=', 'reg.customer_id'))
            // Kết quả lists one row per Bài thi tổ hợp; the quizzes of its stages are graded from Chờ chấm (ADR-0036 D5).
            ->when($filters['tab'] === 'pending', fn ($query) => $this->notComposite($query->where('a.grading_status', 'pending')),
                fn ($query) => $query->whereNull('a.attempt_stage_id'))
            ->leftJoin(Composites::STAGES_TABLE.' as ast', fn ($join) => $join->on('ast.id', '=', 'a.attempt_stage_id')->on('ast.customer_id', '=', 'a.customer_id'))
            ->leftJoin(Attempts::TABLE.' as ca', fn ($join) => $join->on('ca.id', '=', 'ast.attempt_id')->on('ca.customer_id', '=', 'ast.customer_id'))
            ->leftJoin(Quizzes::VERSIONS_TABLE.' as cv', 'cv.id', '=', 'ca.quiz_version_id')
            // A stage attempt of a course exam shows that course (ADR-0032 Amendment 1.3).
            ->leftJoin('core_course_products as ccp', fn ($join) => $join->on('ccp.id', '=', 'ca.product_id')->on('ccp.customer_id', '=', 'ca.customer_id'))
            ->tap(fn ($query) => $this->graderFilter($query, $user, $filters['grader']))
            ->when($filters['keyword'] !== '', fn ($query) => $query->where(fn ($query) => $query
                ->where('s.name', 'like', '%'.$filters['keyword'].'%')
                ->orWhere('s.email', 'like', '%'.$filters['keyword'].'%')))
            ->when($filters['quiz_id'], fn ($query, $id) => $query->where('a.quiz_id', $id))
            ->when($filters['grade'] ?? null, fn ($query, $grade) => $query->where('a.grade_label', $grade))
            ->when($filters['status'], fn ($query, $status) => match ($status) {
                'in_progress' => $query->where('a.status', 'in_progress'),
                'interview' => $query->whereExists(fn ($exists) => $this->waitingInterview($exists)),
                'pending' => $query->where('a.status', '!=', 'in_progress')->where('a.grading_status', 'pending')
                    ->whereNotExists(fn ($exists) => $this->waitingInterview($exists)),
                default => $query->where('a.status', '!=', 'in_progress')->where('a.grading_status', $status),
            })
            ->select('a.*', 'z.title as quiz_title', 'z.created_by as quiz_created_by', 's.name as student_name', 's.email as student_email',
                'v.version_no', 'v.pass_score_percentage', 'v.assessment_type', 'qa.due_at as assignment_due_at', 'reg.personal_due_at', DB::raw('COALESCE(cp.title, ccp.title) as course_title'), 'ca.enrollment_id as composite_enrollment_id', 'cv.title as composite_title', 'ast.stage_no as composite_stage_no', 'z.quiz_kind', 'ga.assigned_to_user_id as holder_id', 'ga.status as holder_status', 'gu.name as holder_name')
            // Chờ chấm, a work list, as each attempt was handed in, the first first; Tất cả, the register, the newest first
            // (rà Kết quả 2026-12-09).
            ->addSelect(['interview_waiting' => fn ($exists) => $this->waitingInterview($exists->selectRaw('count(*)'))])
            // A Bài thi tổ hợp in Tất cả says how many of its stages' quizzes wait in Chờ chấm (rà Kết quả 2026-12-09).
            ->addSelect(['stage_pending' => fn ($count) => $count->selectRaw('count(*)')->from(Attempts::TABLE.' as pa')
                ->join(Composites::STAGES_TABLE.' as pst', fn ($join) => $join->on('pst.id', '=', 'pa.attempt_stage_id')->on('pst.customer_id', '=', 'pa.customer_id'))
                ->whereColumn('pst.attempt_id', 'a.id')->whereColumn('pa.customer_id', 'a.customer_id')
                ->where('pa.grading_status', 'pending')->where('pa.status', '!=', 'in_progress')])
            ->when($filters['tab'] === 'pending',
                fn ($query) => $query->orderBy('a.submitted_at')->orderBy('a.id'),
                fn ($query) => $query->orderByRaw('a.submitted_at is null')->orderByDesc('a.submitted_at')->orderByDesc('a.id'));
    }

    /**
     * Chờ thi Nói (ADR-0038 D7): a Bài thi tổ hợp whose timed stages are done and whose chặng Nói hẹn giờ is not, as the
     * student's page says. For a whereExists / select sub on `a`.
     */
    private function waitingInterview($query)
    {
        return $query->from(Composites::STAGES_TABLE.' as wst')->whereColumn('wst.attempt_id', 'a.id')->whereColumn('wst.customer_id', 'a.customer_id')
            ->whereNotNull('wst.interview_due_at')->where('wst.status', '!=', 'submitted')->where('a.status', '!=', 'in_progress');
    }

    /** Thống kê of one quiz: totals and per-question correct rates of the attempts this user may see. */
    public function statistics(Request $request): View
    {
        $customerId = $this->customerId();
        $user = $request->user();
        $validated = $request->validate(['quiz_id' => ['nullable', 'integer']]);

        // Quizzes that have at least one submitted attempt this user may see; the newest submission comes first.
        // The quizzes of a stage run on the stage's clock, not their own: their statistics leave them out (ADR-0036 D5).
        $quizzes = $this->grading->scoped($customerId, $user)->whereIn('a.status', ['submitted', 'graded'])->whereNull('a.attempt_stage_id')
            ->groupBy('z.id', 'z.title')->orderByRaw('max(a.submitted_at) desc')->get(['z.id', 'z.title']);
        $quizId = isset($validated['quiz_id']) && $quizzes->contains('id', (int) $validated['quiz_id'])
            ? (int) $validated['quiz_id']
            : (int) ($quizzes->first()->id ?? 0);

        $composite = $quizId > 0 && DB::table(Quizzes::TABLE)->where('customer_id', $customerId)->where('id', $quizId)->value('quiz_kind') === 'composite';
        // Bài thi tổ hợp (ADR-0036 D5.10): its stages and their quizzes instead of questions.
        $stats = match (true) {
            $quizId === 0 => null,
            $composite => $this->statistics->forComposite($customerId, $user, $quizId),
            default => $this->statistics->forQuiz($customerId, $user, $quizId),
        };

        return view('assessments.results.statistics', [
            'quizzes' => $quizzes,
            'quizId' => $quizId,
            'composite' => $composite,
            'stats' => $stats,
            // Theo dòng luật (ADR-0039 D5.3) names each line's category by its path.
            'drawNames' => ($stats['draw'] ?? null) !== null ? app(AssessmentDrawService::class)->categoryNames($customerId) : [],
            'pendingCount' => $this->pendingCount($customerId, $user),
            // Sửa đáp án (ADR-0036 Amendment 1.8, D9.6.1): an admin, or the quiz's author.
            'mayCorrect' => $quizId > 0 && ($user->role === 'customer_admin'
                || (int) DB::table(Quizzes::TABLE)->where('customer_id', $customerId)->where('id', $quizId)->value('created_by') === (int) $user->id),
            // Xem thang (ADR-0036 Amendment 1.22, D9.8.12): the newest version's scale, the one Phân bố xếp loại lists first.
            'gradeScale' => $quizId > 0 ? DB::table(Quizzes::VERSIONS_TABLE)->where('customer_id', $customerId)->where('quiz_id', $quizId)
                ->whereNotNull('grade_scale')->orderByDesc('version_no')->first(['version_no', 'grade_scale', 'total_points']) : null,
            'gradeEditUrl' => $quizId > 0 ? $this->gradeEditUrl($request, $quizId, DB::table(Quizzes::TABLE)->where('customer_id', $customerId)->where('id', $quizId)->value('created_by')) : null,
            'routePrefix' => $this->routePrefix($request),
        ]);
    }

    public function show(Request $request, int $id): View
    {
        $customerId = $this->customerId();
        $user = $request->user();
        // Without a Kiểm tra permission a teacher opens only the speaking quiz they examined (ADR-0038 D4.3), read only.
        $mayRead = app(TeacherPermissions::class)->may($user, 'assessment.authoring', 'assessment.grading');
        abort_unless($mayRead || app(AssessmentInterviewService::class)->examined($customerId, (int) $user->id, $id), 403, __('lf.LF_teacher_permission_denied'));
        $attempt = $this->grading->find($customerId, $user, $id);
        $composites = app(Composites::class);
        if ($composites->isComposite($customerId, $attempt)) {
            return view('assessments.results.composite', [
                'attempt' => $attempt,
                'version' => DB::table(Quizzes::VERSIONS_TABLE)->where('customer_id', $customerId)->where('id', $attempt->quiz_version_id)->first(),
                'stages' => $stages = $composites->stages($customerId, $attempt),
                'leaves' => $this->compositeLeaves($customerId, $stages),
                'reachable' => $this->grading->scoped($customerId, $user)->whereNotNull('a.attempt_stage_id')
                    ->whereIn('a.attempt_stage_id', DB::table(Composites::STAGES_TABLE)->where('customer_id', $customerId)->where('attempt_id', $id)->pluck('id'))
                    ->pluck('a.id')->map(fn ($childId) => (int) $childId)->all(),
                // Chặng Nói hẹn giờ (ADR-0038 D3.6, D5.3): admins and the exam's author book, cancel and reopen for the student.
                'interview' => app(AssessmentInterviewService::class)->forAttempt($customerId, $attempt, true),
                'managesInterview' => $user->role === 'customer_admin' || (int) $attempt->quiz_created_by === (int) $user->id,
                'gradeEditUrl' => $this->gradeEditUrl($request, (int) $attempt->quiz_id, $attempt->quiz_created_by),
                'routePrefix' => $this->routePrefix($request),
            ]);
        }
        $this->graders->releaseStaleHolders($customerId, $id);
        [$canGrade, $holder] = $this->grading->gradeRight($customerId, $user, $attempt);
        // A teacher without `assessment.grading` reads the attempt only (ADR-0033 D3).
        $mayGrade = app(TeacherPermissions::class)->may($user, 'assessment.grading');
        $canGrade = $canGrade && $mayGrade;
        $version = DB::table(Quizzes::VERSIONS_TABLE)->where('customer_id', $customerId)->where('id', $attempt->quiz_version_id)->first();
        $answers = DB::table(Attempts::ANSWERS_TABLE)->where('customer_id', $customerId)->where('attempt_id', $id)
            ->get()->keyBy('quiz_version_question_id');
        $history = DB::table(Attempts::GRADINGS_TABLE.' as g')->leftJoin('users as u', 'u.id', '=', 'g.grader_user_id')
            ->where('g.customer_id', $customerId)->where('g.attempt_id', $id)->orderByDesc('g.id')
            ->get(['g.answer_id', 'g.score', 'g.feedback', 'g.rubric_result', 'g.is_current', 'g.graded_at', 'g.grading_type', 'u.name as grader_name'])->groupBy('answer_id');
        // Speaking recordings that are ready to play.
        $files = DB::table(Attempts::FILES_TABLE.' as f')->join('media_files as m', 'm.id', '=', 'f.media_file_id')
            ->where('f.customer_id', $customerId)->whereIn('f.answer_id', $answers->pluck('id'))
            ->where('f.file_role', 'speaking_recording')->where('m.status', 'ready')
            ->get(['f.answer_id', 'f.media_file_id'])->keyBy('answer_id');
        // Essay files (ADR-0027 D5): read under the right to view the attempt, through short-lived signed URLs.
        $attachments = $this->attempts->attachments($customerId, $answers->pluck('id'))
            ->map(fn ($files) => $files->map(fn (object $file) => [
                'id' => (int) $file->media_file_id,
                'name' => (string) ($file->display_name ?: $file->original_name),
                'kind' => Attempts::attachmentKind($file),
                'url' => $file->status === 'ready' ? $this->media->generateSignedUrl((int) $file->media_file_id) : null,
            ])->values());

        $given = DB::table(Assignments::TABLE.' as qa')
            ->join(Registrations::TABLE.' as r', fn ($join) => $join->on('r.assignment_id', '=', 'qa.id')->on('r.customer_id', '=', 'qa.customer_id'))
            ->where('qa.customer_id', $customerId)->where('r.id', $attempt->quiz_registration_id)->first(['qa.due_at', 'qa.status', 'r.personal_due_at']);
        // Hạn riêng of a Cho làm lại (ADR-0036 Amendment 1.15, D4.16) moves "Nộp muộn" for that student.
        $dueAt = Assignments::dueFor($given?->due_at, $given?->personal_due_at);

        return view('assessments.results.show', [
            'attempt' => $attempt,
            'composite' => $composites->parentOf($customerId, $attempt),
            'mayRead' => $mayRead,
            'late' => Assignments::isLate($version->assessment_type, $dueAt, $attempt->submitted_at),
            // "Lượt giao đã huỷ" (ADR-0036 Amendment 1.13, D4.15.5): kept and counted, said on the page.
            'assignmentCancelled' => $given?->status === 'cancelled',
            'version' => $version,
            'sections' => collect(json_decode((string) $version->sections_snapshot, true) ?: [])->keyBy('key'),
            'passages' => collect(json_decode((string) $version->passages_snapshot, true) ?: []),
            'leaves' => app(AssessmentAttemptLeaveService::class)->summaries($customerId, [$id])->get($id),
            // In the order the student saw (ADR-0036 D10.6), numbered so.
            'questions' => $this->attempts->paperQuestions($customerId, $attempt),
            'answers' => $answers,
            'history' => $history,
            'mediaUrls' => $this->mediaUrls($version),
            'fileUrls' => $files->map(fn (object $file) => $this->media->generateSignedUrl((int) $file->media_file_id)),
            'attachments' => $attachments,
            'canGrade' => $canGrade,
            // Sửa đáp án (ADR-0036 Amendment 1.8, D9.6.1): an admin, or the quiz's author.
            'mayCorrect' => $user->role === 'customer_admin' || (int) $attempt->quiz_created_by === (int) $user->id,
            'holder' => $this->graders->holders($customerId, [$id])->get($id),
            'activeHolder' => $holder,
            'canClaim' => $user->role === 'teacher' && $mayGrade && ! $holder && $attempt->grading_status === 'pending' && $attempt->status !== 'in_progress',
            'canRelease' => $holder && ((int) $holder->user_id === (int) $user->id
                || $this->graders->managesQuiz($user, (object) ['created_by' => $attempt->quiz_created_by])),
            // Bài tiếp theo chờ chấm (rà UI 2026-12-03): once this one needs nothing, the next of the user's Chờ chấm.
            'nextPending' => $mayGrade && $attempt->grading_status !== 'pending' ? $this->nextPending($customerId, $user, $id) : null,
            'gradeEditUrl' => $this->gradeEditUrl($request, (int) $attempt->quiz_id, $attempt->quiz_created_by),
            'routePrefix' => $this->routePrefix($request),
        ]);
    }

    /** The first other attempt of the user's Chờ chấm tab, in its order (longest waiting first); null when none. */
    private function nextPending(int $customerId, User $user, int $exceptId): ?int
    {
        $id = $this->withHolder($this->notComposite($this->grading->scoped($customerId, $user)->where('a.grading_status', 'pending')))
            ->where('a.status', '<>', 'in_progress')->where('a.id', '<>', $exceptId)
            ->when($user->role !== 'customer_admin', fn ($query) => $this->graderFilter($query, $user, 'mine_unassigned'))
            ->orderBy('a.submitted_at')->orderBy('a.id')
            ->value('a.id');

        return $id === null ? null : (int) $id;
    }

    /** The leaves of a Bài thi tổ hợp: every stage attempt's, added up (ADR-0036 D10.7.5); null when none. */
    private function compositeLeaves(int $customerId, $stages): ?object
    {
        $childIds = collect($stages)->flatMap(fn (object $stage) => collect($stage->children)->pluck('id'))->all();
        $all = app(AssessmentAttemptLeaveService::class)->summaries($customerId, $childIds);
        if ($all->isEmpty()) {
            return null;
        }

        return (object) [
            'count' => (int) $all->sum('count'),
            'seconds' => (int) $all->sum('seconds'),
            'leaves' => $all->flatMap(fn (object $summary) => $summary->leaves)->sortBy('left_at')->values(),
        ];
    }

    public function claim(Request $request, int $id): RedirectResponse
    {
        $customerId = $this->customerId();
        $this->grading->find($customerId, $request->user(), $id);
        $this->graders->claim($customerId, $request->user(), $id);

        return back()->with('success', __('lf.LF_assessment_grader_claimed'));
    }

    public function release(Request $request, int $id): RedirectResponse
    {
        $customerId = $this->customerId();
        $this->grading->find($customerId, $request->user(), $id);
        $this->graders->release($customerId, $request->user(), $id);

        return back()->with('success', __('lf.LF_assessment_grader_released'));
    }

    /**
     * The page saves one question at a time without reloading (rà UI 2026-12-03), so what is typed in the others stays:
     * asked for JSON it answers with the message, and the page reads itself again for the summary and that question.
     */
    public function grade(Request $request, int $id, int $answerId): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            // A question with a rubric sends one score per criterion instead (the service decides which applies).
            'score' => ['nullable', 'numeric', 'decimal:0,2', 'min:0'],
            'criteria' => ['nullable', 'array', 'max:50'],
            'criteria.*' => ['nullable', 'numeric', 'decimal:0,2', 'min:0'],
            'feedback' => ['nullable', 'string', 'max:5000'],
        ]);
        $feedback = trim((string) ($validated['feedback'] ?? ''));
        $this->grading->grade(
            $this->customerId(), $request->user(), $id, $answerId,
            isset($validated['score']) ? (string) $validated['score'] : null,
            $feedback === '' ? null : $feedback,
            $validated['criteria'] ?? null,
        );

        if ($request->expectsJson()) {
            return response()->json(['message' => __('lf.LF_assessment_result_graded')]);
        }

        return redirect()->to(route($this->routePrefix($request).'.show', $id).'#answer-'.$answerId)
            ->with('success', __('lf.LF_assessment_result_graded'));
    }

    /** Signed URLs of every media file the version snapshot shows (question, choice and passage media), by media id. */
    private function mediaUrls(object $version): array
    {
        return app(AssessmentQuizPublishService::class)->readyMediaIds($this->customerId(), $version)
            ->mapWithKeys(fn (int $id) => [$id => $this->media->generateSignedUrl($id)])->all();
    }

    /**
     * Xem thang (ADR-0036 Amendment 1.22, D9.8.12): the quiz's settings opened on its scale, for who may edit the quiz
     * (an admin, or its author, as AssessmentQuizService::scoped); null for anyone else.
     */
    private function gradeEditUrl(Request $request, int $quizId, mixed $createdBy): ?string
    {
        $user = $request->user();
        if ($user->role !== 'customer_admin' && (int) $createdBy !== (int) $user->id) {
            return null;
        }

        return route(str_replace('results', 'quizzes', $this->routePrefix($request)).'.show', ['id' => $quizId, 'tab' => 'info']).'#grade_scale';
    }

    private function routePrefix(Request $request): string
    {
        return match ($request->user()?->role) {
            'customer_admin' => 'admin.assessments.results',
            'teacher' => 'teacher.assessments.results',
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
