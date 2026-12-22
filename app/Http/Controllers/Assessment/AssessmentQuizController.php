<?php

namespace App\Http\Controllers\Assessment;

use App\Http\Controllers\Controller;
use App\Services\Assessment\AssessmentCategoryService;
use App\Services\Assessment\AssessmentCompositeService;
use App\Services\Assessment\AssessmentDrawRules;
use App\Services\Assessment\AssessmentGraderService;
use App\Services\Assessment\AssessmentQuestionService;
use App\Services\Assessment\AssessmentQuizCoverService;
use App\Services\Assessment\AssessmentQuizDraftService;
use App\Services\Assessment\AssessmentQuizPublishService;
use App\Services\Assessment\AssessmentQuizService as Quizzes;
use App\Services\Assessment\AssessmentSharing;
use App\Services\Assessment\CompositeScoring;
use App\Services\Assessment\GradeScale;
use App\Services\Assessment\QuestionTypes\QuestionTypes;
use App\Services\MediaService;
use App\Services\MediaThumbnailPresenter;
use App\Support\TenantContext;
use App\Support\UploadLimit;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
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
        private readonly AssessmentQuizDraftService $drafts,
        private readonly AssessmentGraderService $graders,
        private readonly AssessmentCategoryService $categories,
        private readonly AssessmentQuizCoverService $covers,
        private readonly MediaThumbnailPresenter $thumbnails,
    ) {}

    public function index(Request $request): View
    {
        $customerId = $this->customerId();
        $user = $request->user();
        $filters = $this->filters($request);
        $count = fn (string $table) => fn ($query) => $query->from($table)->selectRaw('count(*)')
            ->whereColumn($table.'.quiz_id', 'z.id')->where($table.'.customer_id', $customerId);

        $quizzes = $this->filtered($this->listed($customerId, $user, $filters['source']), $filters, $customerId, $user)
            ->leftJoin(AssessmentCategoryService::TABLE.' as cat', function ($join): void {
                $join->on('cat.id', '=', 'z.category_id')->on('cat.customer_id', '=', 'z.customer_id');
            })
            ->leftJoin('users as author', 'author.id', '=', 'z.created_by')
            ->select('z.*', 'cat.name as category_name', 'author.name as author_name')
            ->selectSub($count(Quizzes::QUESTIONS_TABLE), 'question_count')
            ->selectSub($count(Quizzes::VERSIONS_TABLE), 'version_count')
            ->selectSub($count(AssessmentGraderService::SCOPES_TABLE), 'grader_count')
            ->selectSub($count(AssessmentCompositeService::STAGES_TABLE), 'stage_count')
            ->selectSub(AssessmentSharing::peopleCount($customerId, 'quiz_id', 'z.id'), 'share_people')
            ->orderByDesc('z.created_at')
            ->orderByDesc('z.id')
            ->paginate(10)
            ->withQueryString();
        // Each row says whether the user may change it, and its level (ADR-0041 D6.4); a quiz shared with a teacher is
        // only tried, given and copied by them (D4).
        // Câu tương đương (ADR-0042 D10): only where an attempt draws from them, so not an exam, a Bài thi tổ hợp or a quiz
        // that draws by rules.
        $variants = $this->drafts->variantPositions($customerId, $quizzes->getCollection()
            ->filter(fn (object $quiz) => $quiz->quiz_kind !== 'composite' && $quiz->assessment_type !== 'exam' && ($quiz->draw_rules ?? null) === null)
            ->map(fn (object $quiz) => (int) $quiz->id)->values()->all());
        $quizzes->getCollection()->each(function (object $quiz) use ($user, $variants): void {
            $quiz->variant_positions = $variants[(int) $quiz->id] ?? 0;
            $quiz->mine = $user->role === 'customer_admin' || (int) $quiz->created_by === (int) $user->id;
            $quiz->share_badge = AssessmentSharing::badge((bool) $quiz->is_shared, (int) $quiz->share_people, $quiz->mine);
        });
        $this->asPublished($customerId, $quizzes->getCollection()->where('mine', false));

        return view('assessments.quizzes.index', [
            'quizzes' => $quizzes,
            'gradable' => $this->graders->gradableQuizIds($customerId, collect($quizzes->items())->pluck('id')->map(fn ($id) => (int) $id)->all()),
            'filters' => $filters,
            'categories' => $this->categories->options($customerId),
            'routePrefix' => $this->routePrefix($request),
            'showAuthor' => $user->role === 'customer_admin' || $filters['source'] !== null,
            'isTeacher' => $user->role !== 'customer_admin',
        ]);
    }

    /** @return array{keyword: string, category_id: int|null, assessment_type: string|null, status: string|null, question_type: string|null, source: string|null, variants: string|null} */
    private function filters(Request $request): array
    {
        $validated = $request->validate([
            'keyword' => ['nullable', 'string', 'max:255'],
            'category_id' => ['nullable', 'integer'],
            'assessment_type' => ['nullable', 'string'],
            'status' => ['nullable', 'string'],
            'question_type' => ['nullable', 'string'],
            'source' => ['nullable', 'string'],
            'variants' => ['nullable', 'string'],
        ]);
        $questionType = $validated['question_type'] ?? null;
        // Nguồn (ADR-0041 D6.4): a teacher's own quizzes (the default), the ones shared with them, or both; an admin's
        // Đang chia sẻ. "common" is the old Đề chung link.
        $source = ($validated['source'] ?? null) === 'common' ? 'shared' : ($validated['source'] ?? null);
        $sources = $request->user()->role === 'customer_admin' ? ['shared'] : ['shared', 'all'];

        return [
            'keyword' => trim($validated['keyword'] ?? ''),
            'category_id' => isset($validated['category_id']) ? (int) $validated['category_id'] : null,
            // `composite`: Bài thi tổ hợp (ADR-0036 D5); a mode lists single quizzes of that mode.
            'assessment_type' => in_array($validated['assessment_type'] ?? null, [...Quizzes::TYPES, 'composite'], true) ? $validated['assessment_type'] : null,
            'status' => in_array($validated['status'] ?? null, Quizzes::STATUSES, true) ? $validated['status'] : null,
            // A question type in the draft, or "manual": something to grade by hand (draft or a published version).
            'question_type' => $questionType === 'manual' || QuestionTypes::exists($questionType) ? $questionType : null,
            'source' => in_array($source, $sources, true) ? $source : null,
            'variants' => in_array($validated['variants'] ?? null, AssessmentQuestionService::VARIANT_FILTERS, true) ? $validated['variants'] : null,
        ];
    }

    /**
     * The quizzes a list starts from. A teacher: their own, the published quizzes shared with them (a single one is tried,
     * copied and given; a Bài thi tổ hợp is given from Giao bài), or both. An admin: every quiz, or the ones that reach a
     * teacher.
     */
    private function listed(int $customerId, $user, ?string $source): Builder
    {
        if ($user->role === 'customer_admin') {
            return $source === 'shared'
                ? AssessmentSharing::whereShared($this->quizzes->scoped($customerId, $user, 'z'), 'z', 'quiz_id', $customerId)
                : $this->quizzes->scoped($customerId, $user, 'z');
        }

        return match ($source) {
            'shared' => $this->quizzes->assignable($customerId, $user, 'z')->where('z.created_by', '<>', $user->id),
            'all' => $this->quizzes->assignable($customerId, $user, 'z'),
            default => $this->quizzes->scoped($customerId, $user, 'z'),
        };
    }

    /**
     * The list's filters. A quiz shared with a teacher is matched as they receive it, by its published version; the
     * draft its author may be changing is not theirs to see (ADR-0041 D9).
     *
     * @param  array<string, mixed>  $filters
     */
    private function filtered(Builder $query, array $filters, int $customerId, $user): Builder
    {
        $query->when($filters['category_id'], fn ($query, $id) => $query->where('z.category_id', $id))
            ->when($filters['status'], fn ($query, $status) => $query->where('z.status', $status));
        if ($user->role === 'customer_admin' || $filters['source'] === null) {
            return $this->matchingDraft($query, $filters, $customerId);
        }

        return $query->where(fn ($either) => $either
            ->where(fn ($own) => $this->matchingDraft($own->where('z.created_by', $user->id), $filters, $customerId))
            ->orWhere(fn ($shared) => $this->matchingVersion($shared->where('z.created_by', '<>', $user->id), $filters, $customerId)));
    }

    /** @param  array<string, mixed>  $filters */
    private function matchingDraft(Builder $query, array $filters, int $customerId): Builder
    {
        return $query
            ->when($filters['keyword'] !== '', fn ($query) => $query->where('z.title', 'like', '%'.$filters['keyword'].'%'))
            ->when($filters['assessment_type'] === 'composite', fn ($query) => $query->where('z.quiz_kind', 'composite'))
            ->when($filters['assessment_type'] && $filters['assessment_type'] !== 'composite', fn ($query) => $query
                ->where('z.quiz_kind', 'single')->where('z.assessment_type', $filters['assessment_type']))
            ->when($filters['variants'], fn ($query, $variants) => $this->drafts->whereVariants($query, $customerId, $variants === 'with'))
            ->when($filters['question_type'] === 'manual', fn ($query) => $this->graders->whereNeedsGrading($query, $customerId, 'z.id'))
            ->when($filters['question_type'] && $filters['question_type'] !== 'manual', fn ($query) => $query->whereExists(fn ($exists) => $exists
                ->selectRaw('1')->from(Quizzes::QUESTIONS_TABLE.' as fq')
                ->join(AssessmentQuestionService::TABLE.' as fqq', function ($join): void {
                    $join->on('fqq.id', '=', 'fq.question_id')->on('fqq.customer_id', '=', 'fq.customer_id');
                })
                ->whereColumn('fq.quiz_id', 'z.id')->where('fq.customer_id', $customerId)->where('fqq.question_type', $filters['question_type'])));
    }

    /** @param  array<string, mixed>  $filters */
    private function matchingVersion(Builder $query, array $filters, int $customerId): Builder
    {
        $questions = fn (Builder $exists) => $exists->selectRaw('1')->from(AssessmentQuizPublishService::VERSION_QUESTIONS_TABLE.' as vq')
            ->whereColumn('vq.quiz_version_id', 'cv.id')->where('vq.customer_id', $customerId);

        return $query
            ->when($filters['assessment_type'], fn ($query, $type) => $query->where('z.quiz_kind', $type === 'composite' ? 'composite' : 'single'))
            ->when($filters['variants'], fn ($query) => $query->where('z.quiz_kind', 'single'))
            ->whereExists(fn ($version) => $version->selectRaw('1')->from(Quizzes::VERSIONS_TABLE.' as cv')
                ->whereColumn('cv.id', 'z.current_version_id')->where('cv.customer_id', $customerId)
                ->when($filters['keyword'] !== '', fn ($query) => $query->where('cv.title', 'like', '%'.$filters['keyword'].'%'))
                ->when($filters['assessment_type'] && $filters['assessment_type'] !== 'composite', fn ($query) => $query->where('cv.assessment_type', $filters['assessment_type']))
                ->when($filters['variants'], fn ($query, $variants) => $query->where('cv.assessment_type', '<>', 'exam')->whereNull('cv.draw_rules')
                    ->whereExists(fn ($exists) => $questions($exists)->whereColumn('vq.variant_slot', '<>', 'vq.sort_order'), 'and', $variants === 'without'))
                ->when($filters['question_type'], fn ($query, $type) => $query->whereExists(fn ($exists) => $type === 'manual'
                    ? $questions($exists)->where('vq.requires_manual_grading', true)
                    : $questions($exists)->where('vq.question_type', $type))));
    }

    /**
     * What the list shows of quizzes shared with this teacher, from their current version (ADR-0041 D9): the paper Xem thử,
     * Giao bài and Nhân bản give.
     *
     * @param  Collection<int, object>  $quizzes
     */
    private function asPublished(int $customerId, Collection $quizzes): void
    {
        $ids = $quizzes->pluck('current_version_id')->filter()->all();
        if ($ids === []) {
            return;
        }
        $versions = DB::table(Quizzes::VERSIONS_TABLE)->where('customer_id', $customerId)->whereIn('id', $ids)
            ->get(['id', 'title', 'assessment_type', 'duration_minutes', 'max_attempts', 'question_count', 'draw_rules'])->keyBy('id');
        $stages = DB::table(AssessmentCompositeService::VERSION_STAGES_TABLE)->where('customer_id', $customerId)->whereIn('quiz_version_id', $ids)
            ->groupBy('quiz_version_id')->selectRaw('quiz_version_id, COUNT(*) as stages')->pluck('stages', 'quiz_version_id');
        $variants = DB::table(AssessmentQuizPublishService::VERSION_QUESTIONS_TABLE)->where('customer_id', $customerId)->whereIn('quiz_version_id', $ids)
            ->whereColumn('variant_slot', '<>', 'sort_order')->groupBy('quiz_version_id')
            ->selectRaw('quiz_version_id, COUNT(DISTINCT variant_slot) as positions')->pluck('positions', 'quiz_version_id');
        foreach ($quizzes as $quiz) {
            if ($version = $versions->get($quiz->current_version_id)) {
                foreach (['title', 'assessment_type', 'duration_minutes', 'max_attempts', 'question_count', 'draw_rules'] as $field) {
                    $quiz->{$field} = $version->{$field};
                }
                $quiz->stage_count = (int) ($stages[$version->id] ?? 0);
                $quiz->variant_positions = (int) ($variants[$version->id] ?? 0);
            }
        }
    }

    /**
     * Hộp Chia sẻ (ADR-0041 D6.2, D9): the level of the quizzes checked that the user may change, or of every such quiz of
     * the list's filters.
     */
    public function shareDialog(Request $request): View
    {
        abort_unless($request->ajax(), 404);
        $customerId = $this->customerId();
        $filters = $this->filters($request);
        $rows = $this->shareable($request, $filters, 'selected', $this->ids($request->query('ids', [])))->get(['z.id', 'z.is_shared', 'z.status']);

        return view('assessments.partials.share-dialog', [
            'kind' => 'quiz',
            'action' => route($this->routePrefix($request).'.share.store'),
            'ids' => $rows->pluck('id')->map(fn ($id) => (int) $id)->all(),
            'state' => $rows->count() === 1 ? AssessmentSharing::states($customerId, 'quiz_id', $rows)[(int) $rows->first()->id] : null,
            'recipients' => AssessmentSharing::recipients($customerId, $request->user()),
            'filters' => array_filter($filters, fn ($value) => $value !== null && $value !== ''),
            'filterCount' => $this->shareable($request, $filters, 'filter', [])->count(),
            // Recipients see a shared quiz only once it is published: the popup counts those not yet (rà UI 2026-12-12).
            'unpublishedCounts' => [
                'selected' => $rows->where('status', '!=', 'published')->count(),
                'filter' => $this->shareable($request, $filters, 'filter', [])->where('z.status', '!=', 'published')->count(),
            ],
        ]);
    }

    public function share(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'scope' => ['required', Rule::in(['selected', 'filter'])],
            'share_scope' => ['required', Rule::in(AssessmentSharing::SCOPES)],
            'share_user_ids' => ['nullable', 'array', 'max:'.AssessmentSharing::MAX_PEOPLE],
            'ids' => ['nullable', 'array', 'max:100'],
            'ids.*' => ['integer', 'distinct'],
        ]);
        $customerId = $this->customerId();
        $people = AssessmentSharing::chosen($customerId, $validated['share_scope'], $validated['share_user_ids'] ?? []);
        $rows = $this->shareable($request, $this->filters($request), $validated['scope'], $this->ids($validated['ids'] ?? []));
        $result = AssessmentSharing::apply($rows, 'quiz', $customerId, $validated['share_scope'], $people, $request->user());
        $message = trans_choice('lf.LF_assessment_share_done_quiz', $result['changed'], ['count' => $result['changed']]);

        return $request->expectsJson() ? response()->json(['message' => $message]) : back()->with('success', $message);
    }

    /** @param  list<int>  $ids */
    private function shareable(Request $request, array $filters, string $scope, array $ids): Builder
    {
        $customerId = $this->customerId();
        $user = $request->user();
        // Every kind (ADR-0041 Amendment 1.2); a teacher changes only their own quizzes.
        $query = $this->quizzes->scoped($customerId, $user, 'z');
        if ($scope !== 'filter') {
            return $query->whereIn('z.id', $ids);
        }
        if ($filters['source'] === 'shared') {
            // A teacher's Được chia sẻ với tôi lists others' quizzes only: none of them is theirs to share.
            $user->role === 'customer_admin'
                ? AssessmentSharing::whereShared($query, 'z', 'quiz_id', $customerId)
                : $query->where('z.created_by', '<>', $user->id);
        }

        return $this->filtered($query, $filters, $customerId, $user);
    }

    /** @return list<int> */
    private function ids(mixed $ids): array
    {
        return collect(is_array($ids) ? $ids : [])->filter(fn ($id) => is_numeric($id))->map(fn ($id) => (int) $id)->unique()->take(100)->values()->all();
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
        $data = $this->validated($request);
        $library = $this->coverChoice($request);
        $id = $this->quizzes->save($this->customerId(), $request->user(), null,
            ['quiz_kind' => $request->input('quiz_kind', 'single')] + $data);
        $this->syncCover($request, $id, $data['title'], $library);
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
        $data = $this->validated($request);
        $library = $this->coverChoice($request);
        $this->quizzes->save($this->customerId(), $request->user(), $id, $data);
        $this->syncCover($request, $id, $data['title'], $library);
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
            'cover' => $quiz === null ? null : $this->coverSlot($customerId, (int) $quiz->id),
        ]);
    }

    /** Ảnh bìa (ADR-0036 Amendment 1.24, D3.1): the saved cover as the media slot shows it, or null. */
    private function coverSlot(int $customerId, int $quizId): ?array
    {
        $media = $this->covers->current($customerId, $quizId);
        if ($media === null) {
            return null;
        }
        $media->signed_url = $media->status === 'ready' ? app(MediaService::class)->generateSignedUrl((int) $media->id) : null;

        return ['presentation' => $this->thumbnails->image($media), 'name' => (string) $media->display_name, 'url' => $media->signed_url];
    }

    /** A cover picked from the library, checked before the quiz is saved so a bad pick saves nothing. */
    private function coverChoice(Request $request): ?int
    {
        return $this->covers->libraryChoice($this->customerId(), $request->user(), $request->input('cover_image_library_id'), $request->file('cover_image_file'));
    }

    /** The cover file is stored after the quiz is saved: storage writes cannot be rolled back with the database. */
    private function syncCover(Request $request, int $quizId, string $title, ?int $library): void
    {
        $this->covers->sync($this->customerId(), $request->user(), $quizId, $request->file('cover_image_file'), $library,
            $request->boolean('remove_cover_image'), $title);
    }

    /** What the quiz's next version would be worth: its questions, or its stages added or averaged (D5.12). */
    private function draftMax(int $customerId, object $quiz): ?float
    {
        if ($quiz->quiz_kind !== 'composite') {
            // A draw quiz has no fixed questions: its rules say what an attempt is worth (ADR-0039).
            $rules = AssessmentDrawRules::decode($quiz->draw_rules ?? null);
            $points = $rules !== null ? AssessmentDrawRules::points($rules) : $this->quizzes->draftPoints($customerId, (int) $quiz->id);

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
            // Ảnh bìa (ADR-0036 Amendment 1.24, D3.1).
            'cover_image_file' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,gif,webp', 'max:'.UploadLimit::effectiveKilobytes()],
            'cover_image_library_id' => ['nullable', 'integer', 'min:1'],
            'remove_cover_image' => ['nullable', 'boolean'],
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
            'cover_image_file' => __('lf.LF_assessment_quiz_cover'),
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
