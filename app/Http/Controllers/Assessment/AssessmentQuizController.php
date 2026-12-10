<?php

namespace App\Http\Controllers\Assessment;

use App\Http\Controllers\Controller;
use App\Services\Assessment\AssessmentCategoryService;
use App\Services\Assessment\AssessmentCompositeService;
use App\Services\Assessment\AssessmentGraderService;
use App\Services\Assessment\AssessmentQuestionService;
use App\Services\Assessment\AssessmentQuizService as Quizzes;
use App\Services\Assessment\CompositeScoring;
use App\Services\Assessment\GradeScale;
use App\Services\Assessment\QuestionTypes\QuestionTypes;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Đề / Bài tập of the Kiểm tra module: the list and the settings form of a quiz draft. Admins see the tenant, teachers
 * their own quizzes. The quiz page (sections, questions, publishing) is AssessmentQuizBuilderController.
 */
final class AssessmentQuizController extends Controller
{
    public function __construct(
        private readonly Quizzes $quizzes,
        private readonly AssessmentGraderService $graders,
        private readonly AssessmentCategoryService $categories,
    ) {}

    public function index(Request $request): View
    {
        $customerId = $this->customerId();
        $user = $request->user();
        $validated = $request->validate([
            'keyword' => ['nullable', 'string', 'max:255'],
            'category_id' => ['nullable', 'integer'],
            'assessment_type' => ['nullable', 'string'],
            'status' => ['nullable', 'string'],
            'question_type' => ['nullable', 'string'],
            'source' => ['nullable', 'string'],
        ]);
        $questionType = $validated['question_type'] ?? null;
        $filters = [
            'keyword' => trim($validated['keyword'] ?? ''),
            'category_id' => isset($validated['category_id']) ? (int) $validated['category_id'] : null,
            // `composite`: Bài thi tổ hợp (ADR-0036 D5); a mode lists single quizzes of that mode.
            'assessment_type' => in_array($validated['assessment_type'] ?? null, [...Quizzes::TYPES, 'composite'], true) ? $validated['assessment_type'] : null,
            'status' => in_array($validated['status'] ?? null, Quizzes::STATUSES, true) ? $validated['status'] : null,
            // A question type in the draft, or "manual": something to grade by hand (draft or a published version).
            'question_type' => $questionType === 'manual' || QuestionTypes::exists($questionType) ? $questionType : null,
            // Đề chung (ADR-0040 D5.2): a teacher lists the admins' published quizzes, to try or copy them.
            'source' => $user->role !== 'customer_admin' && ($validated['source'] ?? null) === 'common' ? 'common' : null,
        ];
        $count = fn (string $table) => fn ($query) => $query->from($table)->selectRaw('count(*)')
            ->whereColumn($table.'.quiz_id', 'z.id')->where($table.'.customer_id', $customerId);

        $quizzes = ($filters['source'] === 'common'
            // A Bài thi tổ hợp is neither tried nor copied here, so it is not listed (it is still given from Giao bài).
            ? $this->quizzes->assignable($customerId, $user, 'z')->where('z.created_by', '<>', $user->id)->where('z.quiz_kind', 'single')
            : $this->quizzes->scoped($customerId, $user, 'z'))
            ->leftJoin(AssessmentCategoryService::TABLE.' as cat', function ($join): void {
                $join->on('cat.id', '=', 'z.category_id')->on('cat.customer_id', '=', 'z.customer_id');
            })
            ->leftJoin('users as author', 'author.id', '=', 'z.created_by')
            ->when($filters['keyword'] !== '', fn ($query) => $query->where('z.title', 'like', '%'.$filters['keyword'].'%'))
            ->when($filters['category_id'], fn ($query, $id) => $query->where('z.category_id', $id))
            ->when($filters['assessment_type'] === 'composite', fn ($query) => $query->where('z.quiz_kind', 'composite'))
            ->when($filters['assessment_type'] && $filters['assessment_type'] !== 'composite', fn ($query) => $query
                ->where('z.quiz_kind', 'single')->where('z.assessment_type', $filters['assessment_type']))
            ->when($filters['status'], fn ($query, $status) => $query->where('z.status', $status))
            ->when($filters['question_type'] === 'manual', fn ($query) => $this->graders->whereNeedsGrading($query, $customerId, 'z.id'))
            ->when($filters['question_type'] && $filters['question_type'] !== 'manual', fn ($query) => $query->whereExists(fn ($exists) => $exists
                ->selectRaw('1')->from(Quizzes::QUESTIONS_TABLE.' as fq')
                ->join(AssessmentQuestionService::TABLE.' as fqq', function ($join): void {
                    $join->on('fqq.id', '=', 'fq.question_id')->on('fqq.customer_id', '=', 'fq.customer_id');
                })
                ->whereColumn('fq.quiz_id', 'z.id')->where('fq.customer_id', $customerId)->where('fqq.question_type', $filters['question_type'])))
            ->select('z.*', 'cat.name as category_name', 'author.name as author_name')
            ->selectSub($count(Quizzes::QUESTIONS_TABLE), 'question_count')
            ->selectSub($count(Quizzes::VERSIONS_TABLE), 'version_count')
            ->selectSub($count(AssessmentGraderService::SCOPES_TABLE), 'grader_count')
            ->selectSub($count(AssessmentCompositeService::STAGES_TABLE), 'stage_count')
            ->orderByDesc('z.created_at')
            ->orderByDesc('z.id')
            ->paginate(10)
            ->withQueryString();

        return view('assessments.quizzes.index', [
            'quizzes' => $quizzes,
            'gradable' => $this->graders->gradableQuizIds($customerId, collect($quizzes->items())->pluck('id')->map(fn ($id) => (int) $id)->all()),
            'filters' => $filters,
            'categories' => $this->categories->options($customerId),
            'routePrefix' => $this->routePrefix($request),
            'showAuthor' => $user->role === 'customer_admin' || $filters['source'] === 'common',
            'isTeacher' => $user->role !== 'customer_admin',
        ]);
    }

    /** Tạo đề opens the quiz form straight away (ADR-0036 Amendment 1.16 D13.2); `kind=composite` the Bài thi tổ hợp one. */
    public function create(Request $request): View
    {
        abort_unless($request->ajax(), 404);

        return $this->dialog($request, null, $request->query('kind') === 'composite' ? 'composite' : 'single');
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $request->validate(['quiz_kind' => ['nullable', Rule::in(['single', 'composite'])]]);
        $id = $this->quizzes->save($this->customerId(), $request->user(), null,
            ['quiz_kind' => $request->input('quiz_kind', 'single')] + $this->validated($request));
        $message = __($request->input('quiz_kind') === 'composite' ? 'lf.LF_assessment_composite_created' : 'lf.LF_assessment_quiz_created');

        // A new quiz continues on its own page, where its questions are chosen.
        return $request->expectsJson()
            ? response()->json(['message' => $message, 'redirect' => route($this->routePrefix($request).'.show', $id)], 201)
            : redirect()->route($this->routePrefix($request).'.show', $id)->with('success', $message);
    }

    public function edit(Request $request, int $id): View
    {
        abort_unless($request->ajax(), 404);

        return $this->dialog($request, $this->quizzes->find($this->customerId(), $request->user(), $id));
    }

    public function update(Request $request, int $id): JsonResponse|RedirectResponse
    {
        $this->quizzes->save($this->customerId(), $request->user(), $id, $this->validated($request));
        $message = __('lf.LF_assessment_quiz_updated');

        return $request->expectsJson()
            ? response()->json(['message' => $message])
            : back()->with('success', $message);
    }

    public function duplicateDialog(Request $request, int $id): View
    {
        abort_unless($request->ajax(), 404);

        // Nhân bản đề chung (ADR-0040 D5.2): a teacher's copy leaves out what they may not use; the popup says how many.
        $quiz = $this->quizzes->findAssignable($this->customerId(), $request->user(), $id);
        abort_if($quiz->quiz_kind === 'composite', 404);

        return view('assessments.quizzes.duplicate-dialog', [
            'quiz' => $quiz,
            'skipped' => $this->quizzes->duplicateSkipped($this->customerId(), $request->user(), $id),
            'routePrefix' => $this->routePrefix($request),
        ]);
    }

    public function duplicate(Request $request, int $id): JsonResponse|RedirectResponse
    {
        $validated = $request->validate(['content' => ['required', 'string', Rule::in(['with_questions', 'structure'])]]);
        ['id' => $copy, 'skipped' => $skipped] = $this->quizzes->duplicate(
            $this->customerId(), $request->user(), $id, $validated['content'] === 'with_questions',
        );
        $message = $skipped > 0
            ? trans_choice('lf.LF_assessment_quiz_duplicated_skipped', $skipped, ['count' => $skipped])
            : __('lf.LF_assessment_quiz_duplicated');
        $redirect = route($this->routePrefix($request).'.show', $copy);

        return $request->expectsJson()
            ? response()->json(['message' => $message, 'redirect' => $redirect], 201)
            : redirect($redirect)->with('success', $message);
    }

    public function bulkDestroy(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['required', 'integer', 'distinct'],
        ]);
        $ids = array_map('intval', $validated['ids']);
        $blocked = $this->quizzes->deleteMany($this->customerId(), $request->user(), $ids);

        if ($blocked !== null) {
            $message = '«'.$blocked['name'].'» — '.trans_choice(
                'lf.LF_assessment_quiz_delete_blocked_'.$blocked['reason'], $blocked['count'], ['count' => $blocked['count']]
            );

            return $request->expectsJson()
                ? response()->json(['message' => $message], 409)
                : back()->withErrors(['quiz' => $message]);
        }

        $message = trans_choice('lf.LF_assessment_quiz_bulk_deleted', count($ids), ['count' => count($ids)]);

        return $request->expectsJson()
            ? response()->json(['message' => $message])
            : redirect()->route($this->routePrefix($request).'.index')->with('success', $message);
    }

    // ---- Giao chấm (ADR-0027 Amendment 1.2) ----

    /**
     * The Giao chấm dialog for the chosen quizzes (`ids[]`). One quiz: its teachers are ticked and saving replaces them.
     * Several: nobody is ticked and saving adds to each quiz, unless "Thay thế" is chosen.
     */
    public function gradersDialog(Request $request): View
    {
        abort_unless($request->ajax(), 404);
        $customerId = $this->customerId();
        $ids = $this->manageableIds($customerId, $request, $request->query('ids', []));
        abort_if($ids === [], 404);
        $single = count($ids) === 1;

        return view('assessments.quizzes.graders-dialog', [
            'ids' => $ids,
            'titles' => DB::table(Quizzes::TABLE)->where('customer_id', $customerId)->whereIn('id', $ids)->orderBy('title')->limit(3)->pluck('title'),
            'teachers' => $this->graders->suggestions($customerId, $ids),
            'chosen' => $single ? $this->graders->quizGraders($customerId, $ids[0])->pluck('id')->map(fn ($v) => (int) $v)->all() : [],
            'mode' => $single ? 'replace' : 'add',
            // Opened on the quiz page: saving returns to its Người chấm tab.
            'returnTo' => $single && $request->boolean('from_quiz') ? $ids[0] : null,
            'routePrefix' => $this->routePrefix($request),
        ]);
    }

    public function saveGraders(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['integer', 'distinct'],
            'user_ids' => ['nullable', 'array', 'max:200'],
            'user_ids.*' => ['integer', 'distinct'],
            'mode' => ['required', Rule::in(['add', 'replace'])],
            'return_to' => ['nullable', 'integer'],
        ]);
        $customerId = $this->customerId();
        $ids = $this->manageableIds($customerId, $request, $validated['ids']);
        $result = $this->graders->setQuizGraders($customerId, $request->user(), $ids, $validated['user_ids'] ?? [], $validated['mode']);
        $skipped = $result['skipped'] + count(array_unique($validated['ids'])) - count($ids);

        $message = trans_choice('lf.LF_assessment_grader_quizzes_saved', $result['saved'], ['count' => $result['saved']]);
        if ($skipped > 0) {
            $message .= ' '.trans_choice('lf.LF_assessment_grader_quizzes_skipped', $skipped, ['count' => $skipped]);
        }
        $returnTo = isset($validated['return_to']) && in_array((int) $validated['return_to'], $ids, true)
            ? route($this->routePrefix($request).'.show', ['id' => (int) $validated['return_to'], 'tab' => 'graders'])
            : null;
        if ($returnTo !== null) {
            session()->flash('success', $message);
        }

        return $request->expectsJson()
            ? response()->json(array_filter(['message' => $message, 'redirect' => $returnTo]))
            : ($returnTo ? redirect()->to($returnTo) : back())->with('success', $message);
    }

    /**
     * The chosen quizzes this user sees in the list (admins: the tenant; teachers: their own) that have something to grade
     * by hand; others are dropped.
     *
     * @return list<int>
     */
    private function manageableIds(int $customerId, Request $request, mixed $ids): array
    {
        $ids = collect(is_array($ids) ? $ids : [])->filter(fn ($id) => is_numeric($id))->map(fn ($id) => (int) $id)->unique()->take(100)->values()->all();

        $mine = $ids === [] ? [] : $this->quizzes->scoped($customerId, $request->user(), 'z')->whereIn('z.id', $ids)
            ->orderBy('z.id')->pluck('z.id')->map(fn ($id) => (int) $id)->all();

        return $this->graders->gradableQuizIds($customerId, $mine);
    }

    private function dialog(Request $request, ?object $quiz, string $kind = 'single'): View
    {
        $customerId = $this->customerId();

        return view('assessments.quizzes.dialog', [
            'quiz' => $quiz,
            'kind' => $kind,
            'categories' => $this->categories->options($customerId, $quiz?->category_id),
            'routePrefix' => $this->routePrefix($request),
            // Xếp loại (ADR-0036 Amendment 1.22, D9.8): scales to copy, and the points a row's % is read against.
            'gradeScales' => $this->quizzes->gradeScales($customerId, $request->user(), $quiz?->id),
            'gradeMax' => $quiz === null ? null : $this->draftMax($customerId, $quiz),
        ]);
    }

    /** What the quiz's next version would be worth: its questions, or its stages added or averaged (D5.12). */
    private function draftMax(int $customerId, object $quiz): ?float
    {
        if ($quiz->quiz_kind !== 'composite') {
            $points = $this->quizzes->draftPoints($customerId, (int) $quiz->id);

            return $points > 0 ? $points : null;
        }
        $stages = app(AssessmentCompositeService::class)->stages($customerId, (int) $quiz->id);
        $max = CompositeScoring::totalMax($stages->map(fn (object $stage) => CompositeScoring::stageMax($stage,
            (float) ($stage->items->first()->total_points ?? 0)))->values()->all(), $quiz->total_method);

        return $max > 0 ? $max : null;
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'assessment_type' => ['required', 'string', Rule::in(Quizzes::TYPES)],
            'duration_minutes' => ['nullable', 'integer', 'min:1', 'max:1440'],
            // Blank = unlimited (ADR-0036 D3).
            'max_attempts' => ['nullable', 'integer', 'min:1', 'max:100'],
            'listen_limit' => ['nullable', 'integer', 'min:1', 'max:'.Quizzes::MAX_LISTEN_LIMIT],
            'shuffle_questions' => ['nullable', 'boolean'],
            'shuffle_options' => ['nullable', 'boolean'],
            'record_once' => ['nullable', 'boolean'],
            'pass_score_percentage' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:100'],
            'show_result_mode' => ['required', 'string', Rule::in(Quizzes::RESULT_MODES)],
            // Bài thi tổ hợp only (ADR-0036 Amendment 1.20, D5.12); a single quiz ignores them.
            'total_method' => ['nullable', 'string', Rule::in(CompositeScoring::TOTAL_METHODS)],
            'total_rounding' => ['nullable', Rule::in(['0.25', '0.5', '0.50', '1', '1.00'])],
            // Xếp loại (ADR-0036 Amendment 1.22, D9.8): the rows as text, one a line; blank = no scale.
            'grade_scale' => ['nullable', 'string', 'max:5000'],
        ], [], [
            // Errors name the fields as the form does (rà UI 2026-12-03), not by their keys.
            'title' => __('lf.LF_assessment_quiz_title'),
            'description' => __('lf.LF_assessment_quiz_description'),
            'category_id' => __('lf.LF_assessment_question_category'),
            'assessment_type' => __('lf.LF_assessment_quiz_type'),
            'duration_minutes' => __('lf.LF_assessment_quiz_duration'),
            'max_attempts' => __('lf.LF_assessment_quiz_max_attempts'),
            'listen_limit' => __('lf.LF_assessment_quiz_listen_limit'),
            'shuffle_questions' => __('lf.LF_assessment_quiz_shuffle_questions'),
            'shuffle_options' => __('lf.LF_assessment_quiz_shuffle_options'),
            'record_once' => __('lf.LF_assessment_quiz_record_once'),
            'pass_score_percentage' => __('lf.LF_assessment_quiz_pass_score'),
            'show_result_mode' => __('lf.LF_assessment_quiz_show_result'),
            'total_method' => __('lf.LF_assessment_composite_total_method'),
            'total_rounding' => __('lf.LF_assessment_composite_total_rounding'),
            'grade_scale' => __('lf.LF_assessment_grade_scale'),
        ]);
        $description = trim((string) ($validated['description'] ?? ''));

        return [
            'title' => trim($validated['title']),
            'description' => $description === '' ? null : $description,
            'category_id' => isset($validated['category_id']) ? (int) $validated['category_id'] : null,
            'assessment_type' => $validated['assessment_type'],
            'duration_minutes' => isset($validated['duration_minutes']) ? (int) $validated['duration_minutes'] : null,
            'max_attempts' => isset($validated['max_attempts']) ? (int) $validated['max_attempts'] : null,
            'listen_limit' => isset($validated['listen_limit']) ? (int) $validated['listen_limit'] : null,
            'shuffle_questions' => (bool) ($validated['shuffle_questions'] ?? false),
            'shuffle_options' => (bool) ($validated['shuffle_options'] ?? false),
            'record_once' => (bool) ($validated['record_once'] ?? false),
            'pass_score_percentage' => isset($validated['pass_score_percentage']) ? (string) $validated['pass_score_percentage'] : null,
            'show_result_mode' => $validated['show_result_mode'],
            'total_method' => $validated['total_method'] ?? null,
            'total_rounding' => isset($validated['total_rounding']) ? number_format((float) $validated['total_rounding'], 2, '.', '') : null,
            'grade_scale' => GradeScale::encode(GradeScale::parse($validated['grade_scale'] ?? null)),
        ];
    }

    private function routePrefix(Request $request): string
    {
        return match ($request->user()?->role) {
            'customer_admin' => 'admin.assessments.quizzes',
            'teacher' => 'teacher.assessments.quizzes',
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
