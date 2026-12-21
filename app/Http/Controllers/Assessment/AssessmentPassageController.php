<?php

namespace App\Http\Controllers\Assessment;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Assessment\AssessmentCategoryService;
use App\Services\Assessment\AssessmentMarkup;
use App\Services\Assessment\AssessmentPassageService as Passages;
use App\Services\Assessment\AssessmentPassageVariantService;
use App\Services\Assessment\AssessmentPromptMediaService;
use App\Services\Assessment\AssessmentQuestionImportService;
use App\Services\Assessment\AssessmentQuestionService as Questions;
use App\Services\Assessment\AssessmentSharing;
use App\Services\MediaService;
use App\Services\MediaThumbnailPresenter;
use App\Support\TenantContext;
use App\Support\UploadLimit;
use App\Support\XlsxDownload;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Ngữ liệu of the Kiểm tra module: the list and form of passages (step 1) and the passage page that manages its
 * child questions and their order (step 2). Admins see the tenant, teachers their own passages.
 */
final class AssessmentPassageController extends Controller
{
    public function __construct(
        private readonly Passages $passages,
        private readonly Questions $questions,
        private readonly AssessmentPromptMediaService $promptMedia,
        private readonly MediaService $mediaService,
        private readonly MediaThumbnailPresenter $thumbnails,
        private readonly AssessmentCategoryService $categories,
    ) {}

    public function index(Request $request): View
    {
        $customerId = $this->customerId();
        $user = $request->user();
        $filters = $this->filters($request);
        $children = fn ($query) => $query->from(Questions::TABLE.' as child')->whereColumn('child.passage_id', 'p.id')
            ->where('child.customer_id', $customerId);

        // Ngân hàng chung (ADR-0040 D3): the list shows what the user may use; each row says whether they may change it.
        // Ngữ liệu tương đương (ADR-0042 D4.3) shows on its original's page, not in the list.
        $passages = $this->filtered($this->passages->usable($customerId, $user, 'p')->whereNull('p.variant_of_id'), $filters, $user)
            ->leftJoin(AssessmentCategoryService::TABLE.' as cat', function ($join): void {
                $join->on('cat.id', '=', 'p.category_id')->on('cat.customer_id', '=', 'p.customer_id');
            })
            ->leftJoin('users as author', 'author.id', '=', 'p.created_by')
            ->select('p.*', 'cat.name as category_name', 'author.name as author_name')
            ->selectSub(fn ($query) => $children($query)->selectRaw('count(*)'), 'question_count')
            ->selectSub(fn ($query) => $query->from(AssessmentPromptMediaService::TABLE.' as pm')->selectRaw('count(*)')
                ->whereColumn('pm.passage_id', 'p.id')->where('pm.customer_id', $customerId), 'media_count')
            ->selectSub(AssessmentSharing::peopleCount($customerId, 'passage_id', 'p.id'), 'share_people')
            ->selectSub(fn ($query) => $query->from(Passages::TABLE.' as ep')->selectRaw('count(*)')
                ->whereColumn('ep.variant_of_id', 'p.id')->where('ep.customer_id', $customerId), 'variant_count')
            ->orderByDesc('p.created_at')
            ->orderByDesc('p.id')
            ->paginate(10)
            ->withQueryString();
        $passages->getCollection()->each(function (object $passage) use ($user): void {
            $passage->can_edit = $user->role === 'customer_admin' || (int) $passage->created_by === (int) $user->id;
            $passage->share_badge = AssessmentSharing::badge((bool) $passage->is_shared, (int) $passage->share_people, $passage->can_edit);
        });
        // What blocks deleting each row: a quiz draft or a published version that uses one of its questions.
        $passages->getCollection()->each(function (object $passage) use ($customerId): void {
            $passage->usage = $this->passages->usageCounts($customerId, (int) $passage->id);
        });

        return view('assessments.passages.index', [
            'passages' => $passages,
            'filters' => $filters,
            'categories' => $this->categories->options($customerId),
            'routePrefix' => $this->routePrefix($request),
        ]);
    }

    /**
     * Xuất Excel of the Ngữ liệu list (Owner 2026-12-12): the passages of the current filters that the user may change
     * (ADR-0040 D3.3, as the question export), in the list's order, each with its questions under it, in the import columns.
     */
    public function export(Request $request, AssessmentQuestionImportService $import): Response
    {
        $customerId = $this->customerId();
        $user = $request->user();
        $ids = $this->filtered($this->passages->scoped($customerId, $user, 'p')->whereNull('p.variant_of_id'), $this->filters($request), $user)
            ->orderByDesc('p.created_at')
            ->orderByDesc('p.id')
            ->limit(AssessmentQuestionImportService::EXPORT_MAX_ROWS)
            ->pluck('p.id')
            ->map(fn ($id) => (int) $id)
            ->all();
        $rows = $import->exportPassageRows($customerId, $user, $ids);

        return XlsxDownload::response(array_shift($rows), $rows, __('lf.LF_assessment_passage_export_file'), __('lf.LF_navigation_menu_assessment_passages'));
    }

    /** @return array{keyword: string, category_id: int|null, skill_type: string|null, status: string|null, source: string|null, variants: string|null} */
    private function filters(Request $request): array
    {
        $validated = $request->validate([
            'keyword' => ['nullable', 'string', 'max:255'],
            'category_id' => ['nullable', 'integer'],
            'skill_type' => ['nullable', 'string'],
            'status' => ['nullable', 'string'],
            'source' => ['nullable', 'string'],
            'variants' => ['nullable', 'string'],
        ]);

        return [
            'keyword' => trim($validated['keyword'] ?? ''),
            'category_id' => isset($validated['category_id']) ? (int) $validated['category_id'] : null,
            'skill_type' => in_array($validated['skill_type'] ?? null, Questions::SKILLS, true) ? $validated['skill_type'] : null,
            'status' => in_array($validated['status'] ?? null, Passages::STATUSES, true) ? $validated['status'] : null,
            'source' => in_array($validated['source'] ?? null, Questions::SOURCES, true) ? $validated['source'] : null,
            'variants' => in_array($validated['variants'] ?? null, Questions::VARIANT_FILTERS, true) ? $validated['variants'] : null,
        ];
    }

    /** The list's filters on passages aliased `p` (the list and Dùng chung theo bộ lọc). */
    private function filtered(Builder $query, array $filters, User $user): Builder
    {
        return $query
            ->when($filters['source'] === 'mine', fn ($query) => $query->where('p.created_by', $user->id))
            // Được chia sẻ với tôi for a teacher (on top of usable()), Đang chia sẻ for an admin (ADR-0041 D6.4).
            ->when($filters['source'] === 'shared', fn ($query) => $user->role !== 'customer_admin'
                ? $query->where('p.created_by', '<>', $user->id)
                : AssessmentSharing::whereShared($query, 'p', 'passage_id', $this->customerId()))
            ->when($filters['keyword'] !== '', fn ($query) => $query->where(fn ($query) => $query
                ->where('p.title', 'like', '%'.$filters['keyword'].'%')
                ->orWhere('p.content', 'like', '%'.$filters['keyword'].'%')))
            ->when($filters['category_id'], fn ($query, $id) => $query->where('p.category_id', $id))
            ->when($filters['skill_type'], fn ($query, $skill) => $query->where('p.skill_type', $skill))
            ->when($filters['status'], fn ($query, $status) => $query->where('p.status', $status))
            // Ngữ liệu tương đương (ADR-0042 D4.3): originals with equivalents, or without any yet, as each row's caption counts them.
            ->when($filters['variants'], fn ($query, $variants) => $query->whereNull('p.variant_of_id')
                ->whereExists(fn ($equivalent) => $equivalent->selectRaw('1')->from(Passages::TABLE.' as fv')
                    ->whereColumn('fv.variant_of_id', 'p.id')->where('fv.customer_id', $this->customerId()), 'and', $variants === 'without'));
    }

    /** Dùng chung hàng loạt (ADR-0040 D2.3): the rows checked, or every row of the filters, that the user may change. */
    public function shareDialog(Request $request): View
    {
        abort_unless($request->ajax(), 404);
        $filters = $this->filters($request);
        $ids = collect((array) $request->query('ids', []))->filter(fn ($id) => is_numeric($id))->map(fn ($id) => (int) $id)->unique()->take(100)->values()->all();
        $rows = $this->shareable($request, $filters, 'selected', $ids)->get(['p.id', 'p.is_shared']);

        return view('assessments.partials.share-dialog', [
            'kind' => 'passage',
            'action' => route($this->routePrefix($request).'.share.store'),
            'ids' => $rows->pluck('id')->map(fn ($id) => (int) $id)->all(),
            'state' => $rows->count() === 1 ? AssessmentSharing::states($this->customerId(), 'passage_id', $rows)[(int) $rows->first()->id] : null,
            'recipients' => AssessmentSharing::recipients($this->customerId(), $request->user()),
            'filters' => array_filter($filters, fn ($value) => $value !== null && $value !== ''),
            'filterCount' => $this->shareable($request, $filters, 'filter', [])->count(),
            // The questions of the passages go with them: the popup counts them beside the passages (rà UI 2026-12-12).
            'childCounts' => [
                'selected' => $this->childCount($rows->pluck('id')->map(fn ($id) => (int) $id)->all()),
                'filter' => $this->childCount($this->shareable($request, $filters, 'filter', [])->select('p.id')),
            ],
        ]);
    }

    /** Questions of the given passages (ids, or a query selecting `p.id`), whatever their status. */
    private function childCount(array|Builder $passages): int
    {
        if ($passages === []) {
            return 0;
        }

        return DB::table('core_assessment_questions')->where('customer_id', $this->customerId())
            ->whereIn('passage_id', $passages)->count();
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
        $people = AssessmentSharing::chosen($this->customerId(), $validated['share_scope'], $validated['share_user_ids'] ?? []);
        $rows = $this->shareable($request, $this->filters($request), $validated['scope'], array_map('intval', $validated['ids'] ?? []));
        $result = AssessmentSharing::apply($rows, 'passage', $this->customerId(), $validated['share_scope'], $people, $request->user());

        $message = trans_choice('lf.LF_assessment_share_done_passage', $result['changed'], ['count' => $result['changed']]);
        if ($result['others'] > 0) {
            $message .= ' '.trans_choice('lf.LF_assessment_share_still_used', $result['others'], ['count' => $result['others']]);
        }

        return $request->expectsJson() ? response()->json(['message' => $message]) : back()->with('success', $message);
    }

    private function shareable(Request $request, array $filters, string $scope, array $ids): Builder
    {
        // An equivalent follows its original (ADR-0042 D4.1).
        $query = $this->passages->scoped($this->customerId(), $request->user(), 'p')->whereNull('p.variant_of_id');

        return $scope === 'filter' ? $this->filtered($query, $filters, $request->user()) : $query->whereIn('p.id', $ids);
    }

    public function create(Request $request): View
    {
        abort_unless($request->ajax(), 404);

        return $this->dialog($request, null);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $data = $this->validated($request);
        $library = $this->libraryChoices($request, $data);
        $data = $this->transcriptWithAudio($request, $data, null);
        $id = $this->passages->save($this->customerId(), $request->user(), null, $data);

        try {
            $this->syncMedia($request, $id, $data['title'], $library);
        } catch (Throwable $exception) {
            // The popup stays open on an error, so a passage left behind here would be created again on the next save.
            $this->passages->deleteMany($this->customerId(), $request->user(), [$id]);

            throw $exception;
        }

        $message = __('lf.LF_assessment_passage_created');

        // A new passage continues on its own page, where its questions are added.
        return $request->expectsJson()
            ? response()->json(['message' => $message, 'redirect' => route($this->routePrefix($request).'.show', $id)], 201)
            : redirect()->route($this->routePrefix($request).'.show', $id)->with('success', $message);
    }

    public function edit(Request $request, int $id): View
    {
        abort_unless($request->ajax(), 404);

        return $this->dialog($request, $this->passages->find($this->customerId(), $request->user(), $id));
    }

    public function update(Request $request, int $id): JsonResponse|RedirectResponse
    {
        $data = $this->validated($request);
        $this->passages->find($this->customerId(), $request->user(), $id);
        $library = $this->libraryChoices($request, $data, $id);
        $data = $this->transcriptWithAudio($request, $data, $id);
        $this->passages->save($this->customerId(), $request->user(), $id, $data);
        $this->syncMedia($request, $id, $data['title'], $library);
        $message = __('lf.LF_assessment_passage_updated');

        return $request->expectsJson()
            ? response()->json(['message' => $message])
            : back()->with('success', $message);
    }

    public function show(Request $request, int $id): View
    {
        $customerId = $this->customerId();
        // Dùng chung của người khác (ADR-0040 D3.2): the page is read-only, without adding, ordering or editing.
        $passage = $this->passages->findUsable($customerId, $request->user(), $id);
        // Ngữ liệu tương đương (ADR-0042 D3.4): changed by whoever may change its original.
        $original = $passage->variant_of_id === null ? null
            : DB::table(Passages::TABLE)->where('customer_id', $customerId)->where('id', $passage->variant_of_id)->first();
        $canEdit = $request->user()->role === 'customer_admin' || (int) $passage->created_by === (int) $request->user()->id
            || (int) ($original?->created_by ?? 0) === (int) $request->user()->id;
        $variants = app(AssessmentPassageVariantService::class);
        $equivalents = $original === null ? $variants->variants($customerId, $id) : collect();
        $shapes = $variants->shapes($customerId, [$original?->id ?? $id, ...$equivalents->pluck('id')->map(fn ($v) => (int) $v)->all(), $id]);
        $root = $shapes[(int) ($original?->id ?? $id)];
        $equivalents->each(function (object $equivalent) use ($shapes, $root): void {
            $equivalent->mismatch = AssessmentPassageVariantService::mismatch($root, $shapes[(int) $equivalent->id]);
            $equivalent->matches = $equivalent->mismatch === null;
            $equivalent->question_count = count($shapes[(int) $equivalent->id]);
        });

        return view('assessments.passages.show', [
            'passage' => $passage,
            'category' => $passage->category_id
                ? DB::table(AssessmentCategoryService::TABLE)->where('customer_id', $customerId)->where('id', $passage->category_id)->value('name')
                : null,
            'media' => $this->mediaSlots($passage),
            'children' => $this->passages->children($customerId, $id, $this->questions->locale()),
            'routePrefix' => $this->routePrefix($request),
            'canEdit' => $canEdit,
            // Chia sẻ (ADR-0041 D6.4): its level for whoever may change it; "Được chia sẻ" for the others.
            'shareLabel' => AssessmentSharing::badge((bool) $passage->is_shared,
                DB::table(AssessmentSharing::TABLE)->where('customer_id', $passage->customer_id)->where('passage_id', $passage->id)->count(), $canEdit)
                ?? __('lf.LF_share_level_private'),
            'authorName' => $canEdit ? null : (string) DB::table('users')->where('id', $passage->created_by)->value('name'),
            'questionRoute' => str_replace('passages', 'questions', $this->routePrefix($request)),
            'original' => $original,
            'mismatch' => $original !== null ? AssessmentPassageVariantService::mismatch($root, $shapes[$id]) : null,
            'matchesOriginal' => $original !== null && AssessmentPassageVariantService::mismatch($root, $shapes[$id]) === null,
            'equivalents' => $equivalents,
            'groupMax' => Passages::VARIANT_GROUP_MAX,
        ]);
    }

    /** Tạo ngữ liệu tương đương (ADR-0042 D3.1): a Nháp copy with its questions, then its page opens. */
    public function storeVariant(Request $request, int $id): JsonResponse|RedirectResponse
    {
        $copyId = app(AssessmentPassageVariantService::class)->create($this->customerId(), $request->user(), $id);
        $message = __('lf.LF_assessment_variant_passage_created');
        $url = route($this->routePrefix($request).'.show', $copyId);

        return $request->expectsJson() ? response()->json(['message' => $message, 'redirect' => $url], 201) : redirect($url)->with('success', $message);
    }

    /** Gắn ngữ liệu có sẵn (ADR-0042 D3.2): the user's passages with no group and no child in a quiz draft. */
    public function attachVariantsDialog(Request $request, int $id): View
    {
        abort_unless($request->ajax(), 404);
        $customerId = $this->customerId();
        $original = $this->passages->scoped($customerId, $request->user())->where('id', $id)->whereNull('variant_of_id')->first();
        abort_if(! $original, 404);
        $candidates = $this->passages->scoped($customerId, $request->user(), 'p')->where('p.id', '<>', $id)->whereNull('p.variant_of_id')
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from(Passages::TABLE.' as ep')->whereColumn('ep.variant_of_id', 'p.id')->where('ep.customer_id', $customerId))
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('core_assessment_quiz_questions as qq')
                ->join(Questions::TABLE.' as child', fn ($join) => $join->on('child.id', '=', 'qq.question_id')->on('child.customer_id', '=', 'qq.customer_id'))
                ->whereColumn('child.passage_id', 'p.id')->where('qq.customer_id', $customerId))
            ->orderByDesc('p.created_at')->orderByDesc('p.id')->limit(300)->get(['p.id', 'p.title as prompt', 'p.status']);

        return view('assessments.questions.attach-variants', [
            'original' => $original,
            'candidates' => $candidates,
            'room' => Passages::VARIANT_GROUP_MAX - 1 - app(AssessmentPassageVariantService::class)->count($customerId, $id),
            'action' => route($this->routePrefix($request).'.variants.attach', $id),
            'kind' => 'passage',
        ]);
    }

    public function attachVariants(Request $request, int $id): JsonResponse|RedirectResponse
    {
        $validated = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:'.Passages::VARIANT_GROUP_MAX], 'ids.*' => ['integer', 'distinct']]);
        $count = app(AssessmentPassageVariantService::class)->attach($this->customerId(), $request->user(), $id, array_map('intval', $validated['ids']));
        $message = trans_choice('lf.LF_assessment_variant_passage_attached', $count, ['count' => $count]);

        return $request->expectsJson() ? response()->json(['message' => $message]) : back()->with('success', $message);
    }

    /** Tách khỏi nhóm (ADR-0042 D3.3). */
    public function detachVariant(Request $request, int $id): JsonResponse|RedirectResponse
    {
        app(AssessmentPassageVariantService::class)->detach($this->customerId(), $request->user(), $id);
        $message = __('lf.LF_assessment_variant_detached');

        return $request->expectsJson() ? response()->json(['message' => $message, 'redirect' => route($this->routePrefix($request).'.show', $id)])
            : back()->with('success', $message);
    }

    public function moveQuestion(Request $request, int $id, int $questionId): JsonResponse|RedirectResponse
    {
        $validated = $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]]);
        $this->passages->moveChild($this->customerId(), $request->user(), $id, $questionId, $validated['direction'] === 'up' ? -1 : 1);

        // The page moves a child in place and fetches the table again; without script the form reloads the page.
        return $request->expectsJson() ? response()->json(['moved' => true]) : back();
    }

    public function bulkDestroy(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['required', 'integer', 'distinct'],
        ]);
        $ids = array_map('intval', $validated['ids']);
        $blocked = $this->passages->deleteMany($this->customerId(), $request->user(), $ids);

        if ($blocked !== null) {
            $message = '«'.$blocked['name'].'» — '.trans_choice(
                'lf.LF_assessment_passage_delete_blocked_'.$blocked['reason'], $blocked['count'], ['count' => $blocked['count']]
            );

            return $request->expectsJson()
                ? response()->json(['message' => $message], 409)
                : back()->withErrors(['passage' => $message]);
        }

        $message = trans_choice('lf.LF_assessment_passage_bulk_deleted', count($ids), ['count' => count($ids)]);

        return $request->expectsJson()
            ? response()->json(['message' => $message])
            : redirect()->route($this->routePrefix($request).'.index')->with('success', $message);
    }

    private function dialog(Request $request, ?object $passage): View
    {
        $promptMedia = $this->mediaSlots($passage);
        // The editor saves markup: plain content opens with its signs escaped, so it still reads the same (D7.7).
        $contentText = ($passage?->content_format ?? AssessmentMarkup::PLAIN) === AssessmentMarkup::MARKUP
            ? $passage->content : ($passage?->content === null ? null : AssessmentMarkup::fromPlain($passage->content));

        return view('assessments.passages.dialog', [
            'passage' => $passage,
            // Images are placed with the Ảnh tool only: a saved image not in the text opens as a line at its end.
            'contentText' => $passage ? AssessmentMarkup::withImageLines($contentText, AssessmentPromptMediaService::filledImageNumbers('passage', $promptMedia)) : $contentText,
            // Lời thoại (ADR-0036 D10.2) has the content's format.
            'transcriptText' => ($passage?->content_format ?? AssessmentMarkup::PLAIN) === AssessmentMarkup::MARKUP
                ? ($passage->transcript ?? null) : (($passage?->transcript ?? null) === null ? null : AssessmentMarkup::fromPlain($passage->transcript)),
            'categories' => $this->categories->options($this->customerId(), $passage?->category_id),
            'promptMedia' => $promptMedia,
            'routePrefix' => $this->routePrefix($request),
        ]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $max = 'max:'.UploadLimit::effectiveKilobytes();
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'content' => ['nullable', 'string', 'max:50000'],
            'transcript' => ['nullable', 'string', 'max:50000'],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'skill_type' => ['nullable', 'string', Rule::in(Questions::SKILLS)],
            'difficulty_level' => ['nullable', 'string', Rule::in(Questions::LEVELS)],
            'status' => ['required', 'string', Rule::in(Passages::STATUSES)],
        ] + collect(AssessmentPromptMediaService::roles('passage'))->flatMap(fn (string $slot) => [
            $slot.'_file' => match (AssessmentPromptMediaService::fileType('passage', $slot)) {
                'image' => ['nullable', 'file', 'image', $max],
                'audio' => ['nullable', 'file', 'mimes:mp3,wav,m4a,aac,ogg', $max],
                default => ['nullable', 'file', 'mimes:mp4,webm,mov', 'max:'.UploadLimit::MAX_VIDEO_KILOBYTES],
            },
            'remove_'.$slot => ['nullable', 'boolean'],
            $slot.'_library_id' => ['nullable', 'integer', 'min:1'],
        ])->all(), [], [
            // Errors name the fields as the form does (rà UI 2026-12-03), not by their keys.
            'title' => __('lf.LF_assessment_passage_title'),
            'content' => __('lf.LF_assessment_passage_content'),
            'transcript' => __('lf.LF_assessment_question_transcript'),
            'category_id' => __('lf.LF_assessment_question_category'),
            'skill_type' => __('lf.LF_assessment_question_skill'),
            'difficulty_level' => __('lf.LF_assessment_question_level'),
            'status' => __('lf.LF_assessment_category_status'),
        ]);
        $content = trim((string) ($validated['content'] ?? ''));
        $transcript = trim((string) ($validated['transcript'] ?? ''));

        return [
            'title' => trim($validated['title']),
            'content' => $content === '' ? null : $content,
            'transcript' => $transcript === '' ? null : $transcript,
            'content_format' => AssessmentMarkup::MARKUP,
            'category_id' => isset($validated['category_id']) ? (int) $validated['category_id'] : null,
            'skill_type' => $validated['skill_type'] ?? null,
            'difficulty_level' => $validated['difficulty_level'] ?? null,
            'status' => $validated['status'],
        ];
    }

    /**
     * Lời thoại belongs to the audio (ADR-0036 D10.2): a passage left without one keeps no transcript, which learners
     * would otherwise read after submitting under a passage with nothing to listen to (rà UI 2026-12-03).
     */
    private function transcriptWithAudio(Request $request, array $data, ?int $passageId): array
    {
        $kept = $passageId !== null && ! $request->boolean('remove_prompt_audio')
            && $this->promptMedia->forOwner('passage', $this->customerId(), $passageId)->get('prompt_audio') !== null;
        $audio = $kept || $request->hasFile('prompt_audio_file') || $request->filled('prompt_audio_library_id');

        return $audio ? $data : ['transcript' => null] + $data;
    }

    /** Files are stored after the passage is saved: storage writes cannot be rolled back with the database. */
    private function syncMedia(Request $request, int $passageId, string $title, array $library): void
    {
        $files = [];
        $remove = [];
        foreach (AssessmentPromptMediaService::roles('passage') as $role) {
            $files[$role] = $request->file($role.'_file');
            $remove[$role] = $request->boolean('remove_'.$role);
        }

        $this->promptMedia->sync('passage', $this->customerId(), (int) $request->user()->id, $passageId, $files, $remove, $title, $library);
    }

    /**
     * Media picked from the library, checked before the passage is saved so a bad pick saves nothing; so is every image
     * the content places (ADR-0036 D7.11).
     */
    private function libraryChoices(Request $request, array $data, ?int $passageId = null): array
    {
        $roles = AssessmentPromptMediaService::roles('passage');
        $files = collect($roles)->mapWithKeys(fn (string $role) => [$role => $request->file($role.'_file')])->all();

        $library = $this->promptMedia->libraryChoices(
            'passage',
            $this->customerId(),
            $request->user(),
            collect($roles)->mapWithKeys(fn (string $role) => [$role => $request->input($role.'_library_id')])->all(),
            $files,
        );
        $this->promptMedia->assertPlacedImages('passage', $this->customerId(), $passageId, 'content', $data['content'], $data['content_format'],
            $files, collect($roles)->mapWithKeys(fn (string $role) => [$role => $request->boolean('remove_'.$role)])->all(), $library);

        return $library;
    }

    /** @return array<string, array{presentation: array, name: string, url: string|null}|null> */
    private function mediaSlots(?object $passage): array
    {
        $saved = $passage ? $this->promptMedia->forOwner('passage', $this->customerId(), (int) $passage->id) : collect();

        return collect(AssessmentPromptMediaService::roles('passage'))->mapWithKeys(function (string $role) use ($saved): array {
            $media = $saved->get($role);
            if (! $media) {
                return [$role => null];
            }

            $media->signed_url = $media->status === 'ready' ? $this->mediaService->generateSignedUrl((int) $media->id) : null;

            return [$role => [
                'presentation' => match (AssessmentPromptMediaService::fileType('passage', $role)) {
                    'image' => $this->thumbnails->image($media),
                    'video' => $this->thumbnails->uploadedVideo($media),
                    default => $this->thumbnails->audio($media),
                },
                'name' => (string) $media->display_name,
                'url' => $media->signed_url,
            ]];
        })->all();
    }

    private function routePrefix(Request $request): string
    {
        return match ($request->user()?->role) {
            'customer_admin' => 'admin.assessments.passages',
            'teacher' => 'teacher.assessments.passages',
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
