<?php

namespace App\Http\Controllers\Assessment;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Assessment\AnswerLength;
use App\Services\Assessment\AssessmentCategoryService;
use App\Services\Assessment\AssessmentMarkup;
use App\Services\Assessment\AssessmentPassageService;
use App\Services\Assessment\AssessmentPromptMediaService;
use App\Services\Assessment\AssessmentQuestionService as Questions;
use App\Services\Assessment\AssessmentQuizDraftService;
use App\Services\Assessment\AssessmentQuizService;
use App\Services\Assessment\AssessmentRubricService;
use App\Services\Assessment\AssessmentSharing;
use App\Services\Assessment\QuestionTypes\FillBlank;
use App\Services\Assessment\QuestionTypes\ListChoiceType;
use App\Services\Assessment\QuestionTypes\QuestionType;
use App\Services\Assessment\QuestionTypes\QuestionTypes;
use App\Services\Assessment\QuestionTypes\Scoring;
use App\Services\Assessment\QuestionTypes\ShortAnswer;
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
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

/**
 * Câu hỏi of the Kiểm tra module, for admins (whole tenant) and teachers (their own questions).
 * Prompt, choices, explanation and reference answer are saved as văn bản có đánh dấu (ADR-0036 D7); a plain question
 * opens with its signs escaped so it reads the same. Up to five prompt images, and an image per choice.
 */
final class AssessmentQuestionController extends Controller
{
    public function __construct(
        private readonly Questions $questions,
        private readonly AssessmentPromptMediaService $promptMedia,
        private readonly AssessmentPassageService $passages,
        private readonly MediaService $mediaService,
        private readonly MediaThumbnailPresenter $thumbnails,
        private readonly AssessmentRubricService $rubrics,
        private readonly AssessmentCategoryService $categories,
        private readonly AssessmentQuizService $quizzes,
        private readonly AssessmentQuizDraftService $drafts,
    ) {}

    public function index(Request $request): View
    {
        $customerId = $this->customerId();
        $user = $request->user();
        $filters = $this->filters($request);
        $count = fn (string $table) => fn ($query) => $query->from($table)->selectRaw('count(*)')
            ->whereColumn($table.'.question_id', 'q.id')->where($table.'.customer_id', $customerId);

        // Câu tương đương (ADR-0042 D4.3): the list shows originals; ?variant_of= shows one original with its group.
        $group = null;
        if ($request->filled('variant_of')) {
            $group = $this->questions->usable($customerId, $user)->where('id', (int) $request->query('variant_of'))
                ->whereNull('passage_id')->whereNull('variant_of_id')->first();
            abort_if(! $group, 404);
            $group->can_edit = Questions::editableBy($group, $user);
            $group->variant_count = $this->questions->variantCount($customerId, (int) $group->id);
        }

        // Ngân hàng chung (ADR-0040 D3): the list shows what the user may use; each row says whether they may change it.
        $questions = $this->filtered($this->questions->usable($customerId, $user, 'q'), $filters, $user)
            ->when($group, fn ($query) => $query->where(fn ($inGroup) => $inGroup->where('q.id', $group->id)->orWhere('q.variant_of_id', $group->id))
                ->orderByRaw('q.variant_of_id is null desc'), fn ($query) => $query->whereNull('q.variant_of_id'))
            ->leftJoin(Questions::TABLE.' as original', function ($join): void {
                $join->on('original.id', '=', 'q.variant_of_id')->on('original.customer_id', '=', 'q.customer_id');
            })
            ->leftJoin('core_assessment_question_contents as c', function ($join) {
                $join->on('c.question_id', '=', 'q.id')->on('c.customer_id', '=', 'q.customer_id')
                    ->where('c.locale', '=', $this->questions->locale());
            })
            ->leftJoin(AssessmentCategoryService::TABLE.' as cat', function ($join): void {
                $join->on('cat.id', '=', 'q.category_id')->on('cat.customer_id', '=', 'q.customer_id');
            })
            ->leftJoin('users as author', 'author.id', '=', 'q.created_by')
            ->leftJoin(AssessmentPassageService::TABLE.' as psg', function ($join): void {
                $join->on('psg.id', '=', 'q.passage_id')->on('psg.customer_id', '=', 'q.customer_id');
            })
            ->leftJoin(AssessmentPassageService::TABLE.' as psgo', function ($join): void {
                $join->on('psgo.id', '=', 'psg.variant_of_id')->on('psgo.customer_id', '=', 'q.customer_id');
            })
            ->select('q.*', 'c.prompt', 'c.content_format', 'cat.name as category_name', 'author.name as author_name', 'psg.title as passage_title', 'psg.variant_of_id as passage_variant_of_id',
                'psg.created_by as passage_created_by', 'psg.is_shared as passage_shared', 'original.created_by as original_created_by', 'psgo.created_by as passage_original_created_by')
            ->selectSub(fn ($query) => $query->from(Questions::TABLE.' as eq')->selectRaw('count(*)')
                ->whereColumn('eq.variant_of_id', 'q.id')->where('eq.customer_id', $customerId), 'variant_count')
            ->selectSub($count('core_assessment_quiz_version_questions'), 'version_count')
            ->selectSub($count('core_assessment_quiz_questions'), 'quiz_count')
            ->selectSub($count(AssessmentPromptMediaService::TABLE), 'media_count')
            ->selectSub(AssessmentSharing::peopleCount($customerId, 'question_id', 'q.id'), 'share_people')
            ->selectSub(AssessmentSharing::peopleCount($customerId, 'passage_id', 'q.passage_id'), 'passage_share_people')
            ->orderByDesc('q.created_at')
            ->orderByDesc('q.id')
            ->paginate(10)
            ->withQueryString();
        AssessmentMarkup::plainPrompts($questions->getCollection());
        $questions->getCollection()->each(function (object $question) use ($user): void {
            $question->can_edit = Questions::editableBy($question, $user);
            // Chia sẻ (ADR-0041 D6.4): a child question shows its passage's level.
            $question->share_badge = $question->passage_id === null
                ? AssessmentSharing::badge((bool) $question->is_shared, (int) $question->share_people, $question->can_edit)
                : AssessmentSharing::badge((bool) $question->passage_shared, (int) $question->passage_share_people, $question->can_edit);
        });
        // Xuất Excel leaves out what only the form can write; the list says how many of the filtered ones.
        $exportSkipped = $this->filtered($this->questions->scoped($customerId, $user, 'q'), $filters, $user)
            ->where(fn ($query) => $query->whereIn('q.question_type', QuestionTypes::formOnly())
                // Trắc nghiệm past A–F or with a choice picture (ListChoiceType::exportCells, rà Kiểm tra 2026-12-05).
                ->orWhere(fn ($choice) => $choice->whereIn('q.question_type', ['single_choice', 'multiple_choice'])
                    ->whereExists(fn ($own) => $own->selectRaw('1')->from('core_assessment_question_options as o')
                        ->whereColumn('o.question_id', 'q.id')->whereColumn('o.customer_id', 'q.customer_id')
                        ->groupBy('o.question_id')
                        ->havingRaw('COUNT(*) > ? OR COUNT(o.media_file_id) > 0', [count(QuestionType::OPTION_LETTERS)])))
                // Nối cặp with `=` in a left-hand item would not read back from a cell (Matching::exportCells, D7.12).
                ->orWhere(fn ($matching) => $matching->where('q.question_type', 'matching')
                    ->whereExists(fn ($own) => $own->selectRaw('1')->from('core_assessment_question_options as o')
                        ->whereColumn('o.question_id', 'q.id')->whereColumn('o.customer_id', 'q.customer_id')
                        ->where('o.option_role', 'match_left')->where('o.option_text', 'like', '%=%'))))
            ->count();

        return view('assessments.questions.index', [
            'questions' => $questions,
            'exportSkipped' => $exportSkipped,
            'filters' => $filters,
            'categories' => $this->categories->options($customerId),
            'routePrefix' => $this->routePrefix($request),
            'isAdmin' => $user->role === 'customer_admin',
            'group' => $group,
            'groupMax' => Questions::VARIANT_GROUP_MAX,
        ]);
    }

    /** Tạo câu tương đương (ADR-0042 D3.1): a Nháp copy in the group, then the group opens on it. */
    public function storeVariant(Request $request, int $id): JsonResponse|RedirectResponse
    {
        $this->questions->createVariant($this->customerId(), $request->user(), $id);
        $message = __('lf.LF_assessment_variant_created');
        $url = route($this->routePrefix($request).'.index', ['variant_of' => $id]);

        return $request->expectsJson() ? response()->json(['message' => $message, 'redirect' => $url], 201) : redirect($url)->with('success', $message);
    }

    /**
     * Gắn câu có sẵn (ADR-0042 D3.2): the user's lone questions of the original's type that may join its group (no group
     * of their own, in no quiz draft), newest first.
     */
    public function attachVariantsDialog(Request $request, int $id): View
    {
        abort_unless($request->ajax(), 404);
        $customerId = $this->customerId();
        $original = $this->questions->scoped($customerId, $request->user())->where('id', $id)->whereNull('passage_id')->whereNull('variant_of_id')->first();
        abort_if(! $original, 404);
        $candidates = $this->questions->scoped($customerId, $request->user(), 'q')
            ->leftJoin('core_assessment_question_contents as c', function ($join) {
                $join->on('c.question_id', '=', 'q.id')->on('c.customer_id', '=', 'q.customer_id')->where('c.locale', '=', $this->questions->locale());
            })
            ->where('q.question_type', $original->question_type)->where('q.id', '<>', $id)
            ->whereNull('q.passage_id')->whereNull('q.variant_of_id')
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from(Questions::TABLE.' as eq')->whereColumn('eq.variant_of_id', 'q.id')->where('eq.customer_id', $customerId))
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('core_assessment_quiz_questions as qq')->whereColumn('qq.question_id', 'q.id')->where('qq.customer_id', $customerId))
            ->orderByDesc('q.created_at')->orderByDesc('q.id')->limit(300)
            ->get(['q.id', 'q.status', 'q.is_shared', 'c.prompt', 'c.content_format']);
        AssessmentMarkup::plainPrompts($candidates);

        return view('assessments.questions.attach-variants', [
            'original' => $original,
            'candidates' => $candidates,
            'room' => Questions::VARIANT_GROUP_MAX - 1 - $this->questions->variantCount($customerId, $id),
            'action' => route($this->routePrefix($request).'.variants.attach', $id),
        ]);
    }

    public function attachVariants(Request $request, int $id): JsonResponse|RedirectResponse
    {
        $validated = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:'.Questions::VARIANT_GROUP_MAX], 'ids.*' => ['integer', 'distinct']]);
        $count = $this->questions->attachVariants($this->customerId(), $request->user(), $id, array_map('intval', $validated['ids']));

        return $this->saved($request, trans_choice('lf.LF_assessment_variant_attached', $count, ['count' => $count]));
    }

    /** Tách khỏi nhóm (ADR-0042 D3.3). */
    public function detachVariant(Request $request, int $id): JsonResponse|RedirectResponse
    {
        $this->questions->detachVariant($this->customerId(), $request->user(), $id);
        $message = __('lf.LF_assessment_variant_detached');

        return $request->expectsJson() ? response()->json(['message' => $message]) : back()->with('success', $message);
    }

    /** @return array{keyword: string, category_id: int|null, question_type: string|null, cognitive_level: string|null, status: string|null, source: string|null, variants: string|null} */
    private function filters(Request $request): array
    {
        $validated = $request->validate([
            'keyword' => ['nullable', 'string', 'max:255'],
            'category_id' => ['nullable', 'integer'],
            'question_type' => ['nullable', 'string'],
            'cognitive_level' => ['nullable', 'string'],
            'status' => ['nullable', 'string'],
            'source' => ['nullable', 'string'],
            'variants' => ['nullable', 'string'],
        ]);

        return [
            'keyword' => trim($validated['keyword'] ?? ''),
            'category_id' => isset($validated['category_id']) ? (int) $validated['category_id'] : null,
            'question_type' => QuestionTypes::exists($validated['question_type'] ?? null) ? $validated['question_type'] : null,
            'cognitive_level' => in_array($validated['cognitive_level'] ?? null, Questions::COGNITIVE_LEVELS, true) ? $validated['cognitive_level'] : null,
            'status' => in_array($validated['status'] ?? null, Questions::STATUSES, true) ? $validated['status'] : null,
            'source' => in_array($validated['source'] ?? null, Questions::SOURCES, true) ? $validated['source'] : null,
            'variants' => in_array($validated['variants'] ?? null, Questions::VARIANT_FILTERS, true) ? $validated['variants'] : null,
        ];
    }

    /** The list's filters on questions aliased `q` (the list, its export count and Dùng chung theo bộ lọc). */
    private function filtered(Builder $query, array $filters, User $user): Builder
    {
        $customerId = $this->customerId();
        $locale = $this->questions->locale();

        return $this->questions->whereSource($query, $customerId, $filters['source'], $user)
            ->when($filters['keyword'] !== '', fn ($query) => $query->whereExists(fn ($content) => $content->selectRaw('1')
                ->from('core_assessment_question_contents as kc')->whereColumn('kc.question_id', 'q.id')->where('kc.customer_id', $customerId)
                ->where('kc.locale', $locale)->where('kc.prompt', 'like', '%'.$filters['keyword'].'%')))
            ->when($filters['category_id'], fn ($query, $id) => $query->where('q.category_id', $id))
            ->when($filters['question_type'], fn ($query, $type) => $query->where('q.question_type', $type))
            ->when($filters['cognitive_level'], fn ($query, $level) => $query->where('q.cognitive_level', $level))
            ->when($filters['status'], fn ($query, $status) => $query->where('q.status', $status))
            ->when($filters['variants'], fn ($query, $variants) => Questions::whereVariants($query, $customerId, $variants));
    }

    /**
     * Hộp thoại Chia sẻ, hàng loạt (ADR-0040 D2.3, ADR-0041 D6): the rows checked, or every row of the list's filters,
     * that the user may change. Child questions follow their passage and are left out. One row checked opens on its level.
     */
    public function shareDialog(Request $request): View
    {
        abort_unless($request->ajax(), 404);
        $filters = $this->filters($request);
        $rows = $this->shareable($request, $filters, 'selected', $this->ids($request->query('ids', [])))->get(['q.id', 'q.is_shared']);

        return view('assessments.partials.share-dialog', [
            'kind' => 'question',
            'action' => route($this->routePrefix($request).'.share.store'),
            'ids' => $rows->pluck('id')->map(fn ($id) => (int) $id)->all(),
            'state' => $rows->count() === 1 ? AssessmentSharing::states($this->customerId(), 'question_id', $rows)[(int) $rows->first()->id] : null,
            'recipients' => AssessmentSharing::recipients($this->customerId(), $request->user()),
            'filters' => array_filter($filters, fn ($value) => $value !== null && $value !== ''),
            'filterCount' => $this->shareable($request, $filters, 'filter', [])->count(),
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
        $people = AssessmentSharing::chosen($this->customerId(), $validated['share_scope'], $validated['share_user_ids'] ?? []);
        $rows = $this->shareable($request, $this->filters($request), $validated['scope'], $this->ids($validated['ids'] ?? []));
        $result = AssessmentSharing::apply($rows, 'question', $this->customerId(), $validated['share_scope'], $people, $request->user());

        return $this->shareResponse($request, $result, 'question');
    }

    private function shareable(Request $request, array $filters, string $scope, array $ids): Builder
    {
        // An equivalent follows its original (ADR-0042 D4.1) as a child follows its passage.
        $query = $this->questions->scoped($this->customerId(), $request->user(), 'q')->whereNull('q.passage_id')->whereNull('q.variant_of_id');

        return $scope === 'filter' ? $this->filtered($query, $filters, $request->user()) : $query->whereIn('q.id', $ids);
    }

    /** @return list<int> */
    private function ids(mixed $ids): array
    {
        return collect(is_array($ids) ? $ids : [])->filter(fn ($id) => is_numeric($id))->map(fn ($id) => (int) $id)->unique()->take(100)->values()->all();
    }

    /** @param  array{changed: int, others: int}  $result */
    private function shareResponse(Request $request, array $result, string $kind): JsonResponse|RedirectResponse
    {
        $message = trans_choice('lf.LF_assessment_share_done_'.$kind, $result['changed'], ['count' => $result['changed']]);
        if ($result['others'] > 0) {
            $message .= ' '.trans_choice('lf.LF_assessment_share_still_used', $result['others'], ['count' => $result['others']]);
        }

        return $request->expectsJson() ? response()->json(['message' => $message]) : back()->with('success', $message);
    }

    /** Nhân bản câu (ADR-0040 D5.1): a copy of a lone question the user may use, theirs to change. */
    public function copy(Request $request, int $id): JsonResponse|RedirectResponse
    {
        $this->questions->copy($this->customerId(), $request->user(), $id);
        $message = __('lf.LF_assessment_question_copied');

        return $request->expectsJson() ? response()->json(['message' => $message], 201) : back()->with('success', $message);
    }

    public function create(Request $request): View
    {
        abort_unless($request->ajax(), 404);
        // Opened from a passage page: the new question becomes a child of that passage.
        $passageId = (int) $request->query('passage_id');
        $passage = $passageId > 0 ? $this->passages->find($this->customerId(), $request->user(), $passageId) : null;
        // Opened from the quiz page (ADR-0036 Amendment 1.11, D12.5): the new question goes into a section of that quiz.
        $target = $request->filled('quiz_id') ? $this->quizTarget($request, (int) $request->query('quiz_id'), (int) $request->query('section_id')) : null;

        return $this->dialog($request, null, null, collect(), $passage, $target);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        // Tạo câu mới from a quiz (D12.5): checked before anything is saved; the question is saved Sẵn sàng.
        $target = $request->filled('target_quiz_id')
            ? $this->quizTarget($request, (int) $request->input('target_quiz_id'), (int) $request->input('target_section_id'))
            : null;
        if ($target) {
            $request->merge(['status' => 'published', 'passage_id' => null]);
        }
        $data = $this->validated($request);
        $library = $this->libraryChoices($request, $data);
        $id = $this->questions->save($this->customerId(), $request->user(), null, $data);

        try {
            $this->syncMedia($request, $id, $data, $library);
            $this->storeOptionImages($request, $id, $data);
            // Added as "Thêm câu" adds it; should that fail (the quiz changed meanwhile), the question is not kept.
            if ($target) {
                $this->drafts->addQuestions($this->customerId(), $request->user(), (int) $target->quiz->id, (int) $target->section->id, [$id], [], ownPoints: true);
            }
        } catch (Throwable $exception) {
            // The popup stays open on an error, so a question left behind here would be created again on the next save.
            $this->questions->deleteMany($this->customerId(), $request->user(), [$id]);

            throw $exception;
        }

        return $this->saved($request, __($target ? 'lf.LF_assessment_question_created_in_quiz' : 'lf.LF_assessment_question_created'), 201);
    }

    /**
     * The quiz and section a question made from the quiz page goes into (D12.5): a single quiz the user may edit, and
     * one of its sections (its first when none is given). 404 otherwise.
     *
     * @return object{quiz: object, section: object, sections: Collection<int, object>}
     */
    private function quizTarget(Request $request, int $quizId, int $sectionId): object
    {
        $quiz = $this->quizzes->find($this->customerId(), $request->user(), $quizId);
        abort_if($quiz->quiz_kind === 'composite', 404);
        $sections = $this->drafts->sections($this->customerId(), $quizId);
        $section = $sectionId > 0 ? $sections->firstWhere('id', $sectionId) : $sections->first();
        abort_if(! $section, 404);

        return (object) ['quiz' => $quiz, 'section' => $section, 'sections' => $sections];
    }

    public function edit(Request $request, int $id): View
    {
        abort_unless($request->ajax(), 404);
        ['question' => $question, 'content' => $content, 'options' => $options] = $this->questions->load($this->customerId(), $request->user(), $id, usable: true);

        $passage = $question->passage_id
            ? DB::table(AssessmentPassageService::TABLE)->where('customer_id', $this->customerId())->where('id', $question->passage_id)->first()
            : null;
        // Dùng chung của người khác (ADR-0040 D3.2): shown read-only, with Nhân bản for a lone question.
        $question->passage_created_by = $passage?->created_by;
        $question->passage_original_created_by = ($passage?->variant_of_id ?? null) === null ? null
            : DB::table(AssessmentPassageService::TABLE)->where('customer_id', $this->customerId())->where('id', $passage->variant_of_id)->value('created_by');
        // Câu tương đương (ADR-0042 D3.4): changed by whoever may change its original.
        $original = $question->variant_of_id === null ? null
            : DB::table(Questions::TABLE)->where('customer_id', $this->customerId())->where('id', $question->variant_of_id)->first();
        $question->original_created_by = $original?->created_by;
        $question->variant_original = $original;
        $question->variant_count = $this->questions->variantCount($this->customerId(), (int) $question->id);
        if (! Questions::editableBy($question, $request->user())) {
            return $this->dialog($request, $question, $content, $options, $passage, readOnlyBy: (string) DB::table('users')
                ->where('id', $passage?->created_by ?? $question->created_by)->value('name'));
        }

        // The quizzes whose draft holds it: editing changes them; their published versions keep theirs (rà UI 2026-12-03).
        $usedIn = DB::table('core_assessment_quiz_questions')->where('customer_id', $this->customerId())
            ->where('question_id', $question->id)->distinct()->count('quiz_id');

        return $this->dialog($request, $question, $content, $options, $passage, usedIn: $usedIn);
    }

    /**
     * Files are stored after the question is saved (as for course categories): Media writes to storage, which a
     * database rollback could not undo. The question itself is already valid without its media.
     */
    private function syncMedia(Request $request, int $questionId, array $data, array $library): void
    {
        $files = [];
        $remove = [];
        foreach (AssessmentPromptMediaService::roles('question') as $role) {
            $files[$role] = $request->file($role.'_file');
            $remove[$role] = $request->boolean('remove_'.$role);
        }

        $this->promptMedia->sync(
            'question', $this->customerId(), (int) $request->user()->id, $questionId, $files, $remove, $this->mediaName($data, 120), $library,
        );
    }

    /** The prompt as the Media library names its files: plain text on one line, a blank as `(1) ____`. */
    private function mediaName(array $data, int $limit): string
    {
        return AssessmentMarkup::excerpt($data['prompt'], $data['content_format'] ?? null, ($data['question_type'] ?? null) === 'fill_blank', $limit);
    }

    /** Choice images uploaded in the form, stored once the question is saved and set on their choice. */
    private function storeOptionImages(Request $request, int $questionId, array $data): void
    {
        foreach ($data['option_uploads'] as $sortOrder => $file) {
            $mediaId = (int) $this->mediaService->upload($file, [
                'file_type' => 'image',
                'module' => 'assessment',
                'entity_type' => 'questions',
                'entity_id' => $questionId,
                'purpose' => 'option_image',
                // Named after its choice as the editor numbers it (Đánh số): "— B" or "— 2".
                'display_name' => $this->mediaName($data, 100).' — '.(ListChoiceType::label($data['option_numbering'] ?? 'letter', $sortOrder - 1) ?? chr(64 + $sortOrder)),
            ], (int) $request->user()->id)->id;
            $this->questions->setOptionImage($this->customerId(), $questionId, $sortOrder, $mediaId);
        }
    }

    /**
     * Media picked from the library, checked before the question is saved so a bad pick saves nothing; so is every
     * image the prompt places (ADR-0036 D7.11).
     */
    private function libraryChoices(Request $request, array $data, ?int $questionId = null): array
    {
        $roles = AssessmentPromptMediaService::roles('question');
        $files = collect($roles)->mapWithKeys(fn (string $role) => [$role => $request->file($role.'_file')])->all();

        $library = $this->promptMedia->libraryChoices(
            'question',
            $this->customerId(),
            $request->user(),
            collect($roles)->mapWithKeys(fn (string $role) => [$role => $request->input($role.'_library_id')])->all(),
            $files,
        );
        $this->promptMedia->assertPlacedImages('question', $this->customerId(), $questionId, 'prompt', $data['prompt'], $data['content_format'],
            $files, collect($roles)->mapWithKeys(fn (string $role) => [$role => $request->boolean('remove_'.$role)])->all(), $library);

        return $library;
    }

    public function update(Request $request, int $id): JsonResponse|RedirectResponse
    {
        $data = $this->validated($request, $id);
        $library = $this->libraryChoices($request, $data, $id);
        $this->questions->save($this->customerId(), $request->user(), $id, $data);
        $this->syncMedia($request, $id, $data, $library);
        $this->storeOptionImages($request, $id, $data);

        return $this->saved($request, __('lf.LF_assessment_question_updated'));
    }

    /** Xem trước: the editor's text as the page will show it (formulas are drawn by the browser). */
    public function preview(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'text' => ['nullable', 'string', 'max:50000'],
            // Điền chỗ trống: the blank rows of the form, so the preview draws each blank as the student sees it.
            'blanks' => ['nullable', 'array', 'max:'.FillBlank::MAX_BLANKS],
            'blanks.*.no' => ['required', 'integer', 'min:1', 'max:'.FillBlank::MAX_BLANKS],
            'blanks.*.kind' => ['required', 'string', Rule::in([FillBlank::KIND_INPUT, FillBlank::KIND_SELECT])],
            'blanks.*.choices' => ['nullable', 'array', 'max:10'],
            'blanks.*.choices.*' => ['nullable', 'string', 'max:500'],
            // The question form previews the whole question (rà UI 2026-12-03): its choices, statements, pairs or items
            // under the prompt, as the learner reads them.
            'parts' => ['nullable', 'array', 'max:60'],
            'parts.*.kind' => ['required', 'string', Rule::in(['item', 'pair', 'extra'])],
            'parts.*.label' => ['nullable', 'string', 'max:10'],
            'parts.*.text' => ['nullable', 'string', 'max:2000'],
            'parts.*.answer' => ['nullable', 'string', 'max:2000'],
        ]);
        $blanks = array_key_exists('blanks', $validated) ? collect($validated['blanks'] ?? [])->mapWithKeys(fn (array $blank) => [(int) $blank['no'] => [
            'kind' => $blank['kind'],
            'choices' => array_values(array_filter(array_map(fn ($text) => trim((string) $text), $blank['choices'] ?? []), fn (string $text) => $text !== '')),
        ]])->all() : null;

        $html = AssessmentMarkup::preview($validated['text'] ?? '', $blanks)->toHtml();
        if (($validated['parts'] ?? []) !== []) {
            $line = fn (?string $text) => trim((string) $text) === ''
                ? '<span class="ui-markup-preview-parts__empty">'.e(__('lf.LF_assessment_markup_preview_part_empty')).'</span>'
                : AssessmentMarkup::line($text, AssessmentMarkup::MARKUP)->toHtml();
            $html .= '<ol class="ui-markup-preview-parts">'.collect($validated['parts'])->map(fn (array $part) => '<li>'
                .'<span class="ui-markup-preview-parts__label">'.e($part['kind'] === 'extra' ? __('lf.LF_assessment_markup_preview_distractor') : ($part['label'] ?? '')).'</span>'
                .'<span class="ui-markup-preview-parts__text">'.$line($part['text'] ?? null)
                .($part['kind'] === 'pair' ? ' <span class="ui-markup-preview-parts__arrow" aria-hidden="true">→</span> '.$line($part['answer'] ?? null) : '')
                .'</span></li>')->implode('').'</ol>';
        }

        return response()->json(['html' => $html]);
    }

    public function bulkDestroy(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['required', 'integer', 'distinct'],
        ]);
        $ids = array_map('intval', $validated['ids']);
        $blocked = $this->questions->deleteMany($this->customerId(), $request->user(), $ids);

        if ($blocked !== null) {
            $message = __('lf.LF_assessment_question_number', ['id' => $blocked['id']]).' — '.trans_choice(
                'lf.LF_assessment_question_delete_blocked_'.$blocked['reason'], $blocked['count'], ['count' => $blocked['count']]
            );

            return $request->expectsJson()
                ? response()->json(['message' => $message], 409)
                : back()->withErrors(['question' => $message]);
        }

        $message = trans_choice('lf.LF_assessment_question_bulk_deleted', count($ids), ['count' => count($ids)]);

        return $request->expectsJson()
            ? response()->json(['message' => $message])
            : redirect()->route($this->routePrefix($request).'.index')->with('success', $message);
    }

    private function dialog(Request $request, ?object $question, ?object $content, Collection $options, ?object $passage = null, ?object $target = null, int $usedIn = 0, ?string $readOnlyBy = null): View
    {
        // The editor saves markup: plain text opens with its signs escaped, so it still reads the same (D7.7).
        if ($content && ($content->content_format ?? AssessmentMarkup::PLAIN) !== AssessmentMarkup::MARKUP) {
            $content = clone $content;
            foreach (['prompt', 'explanation', 'reference_answer', 'transcript'] as $field) {
                $content->{$field} = ($content->{$field} ?? null) === null ? null : AssessmentMarkup::fromPlain($content->{$field});
            }
            // Choices, statements and items have the question's format; accepted answers are always plain text.
            $options = $options->map(fn (object $option) => in_array($option->option_role ?? 'choice', ['choice', 'blank_choice', 'statement', 'match_left', 'match_right', 'order_item'], true)
                ? (object) (['option_text' => AssessmentMarkup::fromPlain($option->option_text)] + (array) $option) : $option);
        }
        $promptMedia = $this->mediaSlots($question);
        if ($content) {
            $content = clone $content;
            $content->prompt = AssessmentMarkup::withImageLines($content->prompt, AssessmentPromptMediaService::filledImageNumbers('question', $promptMedia));
        }
        $state = QuestionTypes::editorState($question?->question_type, $options, $question);
        // A saved choice image shows in its row; the form sends its id back to keep it.
        // One still being processed (or that failed) has no link yet: the row says so and the image can be removed.
        $statuses = DB::table('media_files')->where('customer_id', $this->customerId())
            ->whereIn('id', $state['choiceOptions']->pluck('media_id')->filter()->all() ?: [0])->pluck('status', 'id');
        $state['choiceOptions'] = $state['choiceOptions']->map(function (array $option) use ($statuses): array {
            $status = ($option['media_id'] ?? null) ? ($statuses[$option['media_id']] ?? null) : null;

            return $option + [
                'image_url' => $status === 'ready' ? $this->mediaService->generateSignedUrl((int) $option['media_id']) : null,
                'image_state' => $status === null || $status === 'ready' ? null : ($status === 'failed' ? 'failed' : 'processing'),
            ];
        });

        return view('assessments.questions.dialog', [
            'question' => $question,
            'content' => $content,
            // Every type's answer fields (QuestionTypes::editorState()): the question's own type filled, the others blank.
            ...$state,
            'scoringMethods' => QuestionTypes::scoringMethods(),
            'categories' => $this->categories->options($this->customerId(), $formCategory = $question?->category_id ?? $target?->quiz->category_id ?? ($question ? null : $passage?->category_id)),
            // The form's category first in the rubric choices (ADR-0026 Amendment 1.1, D8.5); the form re-sorts on a change.
            'rubrics' => $this->rubrics->options($this->customerId(), $request->user(), $question?->rubric_id, $formCategory),
            'promptMedia' => $promptMedia,
            'passage' => $passage,
            'target' => $target,
            'usedIn' => $usedIn,
            'readOnlyBy' => $readOnlyBy,
            'routePrefix' => $this->routePrefix($request),
        ]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?int $questionId = null): array
    {
        $validated = $request->validate([
            'question_type' => ['required', 'string', Rule::in(QuestionTypes::keys())],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'skill_type' => ['nullable', 'string', Rule::in(Questions::SKILLS)],
            'difficulty_level' => ['nullable', 'string', Rule::in(Questions::LEVELS)],
            'cognitive_level' => ['nullable', 'string', Rule::in(Questions::COGNITIVE_LEVELS)],
            // The editor asks for Cách tính điểm when the type offers a choice (scoring_asked, rà UI 2026-12-03); Excel and
            // older callers still get the type's first method.
            'scoring_method' => ['nullable', 'string', Rule::in(Scoring::METHODS),
                Rule::requiredIf(fn () => $request->boolean('scoring_asked')
                    && count(QuestionTypes::scoringMethods()[(string) $request->input('question_type')] ?? []) > 1)],
            'default_points' => ['required', 'numeric', 'min:0', 'max:999999.99', 'decimal:0,2'],
            'status' => ['required', 'string', Rule::in(Questions::STATUSES)],
            'prompt' => ['required', 'string', 'max:20000'],
            'explanation' => ['nullable', 'string', 'max:20000'],
            'reference_answer' => ['nullable', 'string', 'max:20000'],
            'options' => ['nullable', 'array', 'max:20'],
            'options.*.text' => ['nullable', 'string', 'max:2000'],
            'options.*.correct' => ['nullable', 'boolean'],
            'options.*.media_id' => ['nullable', 'integer', 'min:1'],
            'option_numbering' => ['nullable', 'string', Rule::in(ListChoiceType::NUMBERINGS)],
            'option_image_files' => ['nullable', 'array', 'max:20'],
            // The kinds the media library takes (MediaService), checked before anything is saved.
            'option_image_files.*' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,gif,webp', 'max:'.UploadLimit::effectiveKilobytes()],
            'accepted_answers' => ['nullable', 'array', 'max:20'],
            'accepted_answers.*' => ['nullable', 'string', 'max:500'],
            'true_false_answer' => ['nullable', 'string', Rule::in(['true', 'false'])],
            'answer_kind' => ['nullable', 'string', Rule::in([ShortAnswer::KIND_TEXT, ShortAnswer::KIND_NUMBER])],
            'numeric_tolerance' => ['nullable', 'string', 'max:30'],
            'statements' => ['nullable', 'array', 'max:6'],
            'statements.*.text' => ['nullable', 'string', 'max:2000'],
            'statements.*.answer' => ['nullable', 'string', Rule::in(['true', 'false'])],
            'blanks' => ['nullable', 'array', 'max:'.FillBlank::MAX_BLANKS],
            'blanks.*.no' => ['required', 'integer', 'min:1', 'max:'.FillBlank::MAX_BLANKS],
            'blanks.*.kind' => ['required', 'string', Rule::in([FillBlank::KIND_INPUT, FillBlank::KIND_SELECT])],
            'blanks.*.accepted' => ['nullable', 'array', 'max:20'],
            'blanks.*.accepted.*' => ['nullable', 'string', 'max:500'],
            'blanks.*.choices' => ['nullable', 'array', 'max:10'],
            'blanks.*.choices.*.text' => ['nullable', 'string', 'max:500'],
            'blanks.*.choices.*.correct' => ['nullable', 'boolean'],
            'pairs' => ['nullable', 'array', 'max:10'],
            'pairs.*.left' => ['nullable', 'string', 'max:2000'],
            'pairs.*.right' => ['nullable', 'string', 'max:2000'],
            'distractors' => ['nullable', 'array', 'max:5'],
            'distractors.*' => ['nullable', 'string', 'max:2000'],
            'order_items' => ['nullable', 'array', 'max:10'],
            'order_items.*' => ['nullable', 'string', 'max:2000'],
            'passage_id' => ['nullable', 'integer', 'min:1'],
            'rubric_id' => ['nullable', 'integer', 'min:1'],
            'allow_file_answer' => ['nullable', 'boolean'],
            'keep_option_order' => ['nullable', 'boolean'],
            // ADR-0036 D10: the transcript of the audio prompt, an essay's length and a recording's time.
            'transcript' => ['nullable', 'string', 'max:50000'],
            'answer_length_unit' => ['nullable', 'string', Rule::in(AnswerLength::UNITS)],
            'answer_min_length' => ['nullable', 'integer', 'min:0', 'max:'.AnswerLength::ceiling($request->input('answer_length_unit'))],
            'answer_max_length' => ['nullable', 'integer', 'min:1', 'max:'.AnswerLength::ceiling($request->input('answer_length_unit'))],
            'recording_max_seconds' => ['nullable', 'integer', 'min:10', 'max:1800'],
            // Amendment 1.3, D10.9: the seconds to prepare before speaking.
            'prepare_seconds' => ['nullable', 'integer', 'min:5', 'max:600'],
            ...$this->mediaRules(),
        ], ['scoring_method.required' => __('lf.LF_assessment_question_scoring_required')], [
            'option_image_files.*' => __('lf.LF_assessment_question_choice_image'),
            // Errors name the fields as the form does (rà UI 2026-12-03), not by their keys.
            'question_type' => __('lf.LF_assessment_question_type'),
            'category_id' => __('lf.LF_assessment_question_category'),
            'skill_type' => __('lf.LF_assessment_question_skill'),
            'difficulty_level' => __('lf.LF_assessment_question_level'),
            'cognitive_level' => __('lf.LF_assessment_question_cognitive'),
            'scoring_method' => __('lf.LF_assessment_question_scoring'),
            'default_points' => __('lf.LF_assessment_question_points'),
            'status' => __('lf.LF_assessment_category_status'),
            'prompt' => __('lf.LF_assessment_question_prompt'),
            'explanation' => __('lf.LF_assessment_question_explanation'),
            'reference_answer' => __('lf.LF_assessment_question_reference_answer'),
            'options' => __('lf.LF_assessment_question_choices'),
            'options.*.text' => __('lf.LF_assessment_question_choices'),
            'accepted_answers' => __('lf.LF_assessment_question_accepted_answers'),
            'accepted_answers.*' => __('lf.LF_assessment_question_accepted_answers'),
            'blanks.*.accepted.*' => __('lf.LF_assessment_question_accepted_answers'),
            'numeric_tolerance' => __('lf.LF_assessment_question_numeric_tolerance'),
            'option_numbering' => __('lf.LF_assessment_question_numbering'),
            'rubric_id' => __('lf.LF_assessment_question_rubric'),
            'transcript' => __('lf.LF_assessment_question_transcript'),
            'answer_min_length' => __('lf.LF_assessment_question_length_min_label'),
            'answer_max_length' => __('lf.LF_assessment_question_length_max_label'),
            'recording_max_seconds' => __('lf.LF_assessment_question_recording_max'),
            'prepare_seconds' => __('lf.LF_assessment_question_prepare'),
        ]);

        $type = $validated['question_type'];
        // Empty rows are left out, so a half-filled draft saves; publishing then checks what is left. A choice may be
        // just a picture. Its image is a saved one sent back, or a file uploaded with the form (stored after saving).
        $files = $request->file('option_image_files', []);
        $kept = collect($validated['options'] ?? [])
            ->map(fn (array $option, $index) => [
                'text' => trim((string) ($option['text'] ?? '')),
                'correct' => (bool) ($option['correct'] ?? false),
                'media_file_id' => isset($option['media_id']) ? (int) $option['media_id'] : null,
                'upload' => $files[$index] ?? null,
            ])
            ->filter(fn (array $option) => $option['text'] !== '' || $option['media_file_id'] !== null || $option['upload'] !== null)
            ->values();
        $this->assertOptionImages($request, $questionId, $kept->pluck('media_file_id')->filter()->unique()->all());
        // A choice getting a new picture keeps its saved one until the new file is stored (storeOptionImages), so a
        // rejected upload loses nothing.
        $options = $kept->map(fn (array $option) => ['text' => $option['text'], 'correct' => $option['correct'], 'media_file_id' => $option['media_file_id']])->all();
        $optionUploads = $kept->filter(fn (array $option) => $option['upload'] !== null)
            ->mapWithKeys(fn (array $option, int $position) => [$position + 1 => $option['upload']])->all();
        $accepted = collect($validated['accepted_answers'] ?? [])
            ->map(fn ($text) => trim((string) $text))->filter(fn (string $text) => $text !== '')
            ->unique(fn (string $text) => mb_strtolower($text))->values()->all();

        $nullable = fn (?string $value) => ($value = trim((string) $value)) === '' ? null : $value;

        return [
            'question_type' => $type,
            'category_id' => isset($validated['category_id']) ? (int) $validated['category_id'] : null,
            'skill_type' => $validated['skill_type'] ?? null,
            'difficulty_level' => $validated['difficulty_level'] ?? null,
            'default_points' => number_format((float) $validated['default_points'], 2, '.', ''),
            'status' => $validated['status'],
            'prompt' => trim($validated['prompt']),
            'explanation' => $nullable($validated['explanation'] ?? null),
            'reference_answer' => $nullable($validated['reference_answer'] ?? null),
            'options' => $options,
            'option_numbering' => $validated['option_numbering'] ?? 'letter',
            // Only a choice type keeps its choice images; another type sends none to store.
            'option_uploads' => QuestionTypes::get($type)->answersWithOptions() ? $optionUploads : [],
            'content_format' => AssessmentMarkup::MARKUP,
            'accepted_answers' => $accepted,
            'true_false_answer' => $validated['true_false_answer'] ?? null,
            'cognitive_level' => $validated['cognitive_level'] ?? null,
            'scoring_method' => $validated['scoring_method'] ?? null,
            'answer_kind' => $validated['answer_kind'] ?? ShortAnswer::KIND_TEXT,
            'numeric_tolerance' => $nullable($validated['numeric_tolerance'] ?? null),
            // Đúng / Sai: an older form sends only true_false_answer (one statement without text).
            ...(isset($validated['statements']) ? ['statements' => array_values($validated['statements'])] : []),
            'blanks' => array_values($validated['blanks'] ?? []),
            'pairs' => array_values($validated['pairs'] ?? []),
            'distractors' => array_values($validated['distractors'] ?? []),
            'order_items' => array_values($validated['order_items'] ?? []),
            'passage_id' => isset($validated['passage_id']) ? (int) $validated['passage_id'] : null,
            'rubric_id' => isset($validated['rubric_id']) ? (int) $validated['rubric_id'] : null,
            'allow_file_answer' => (bool) ($validated['allow_file_answer'] ?? false),
            'keep_option_order' => (bool) ($validated['keep_option_order'] ?? false),
            // Lời thoại belongs to the audio (ADR-0036 D10.2): a question left without one keeps none (rà UI 2026-12-03).
            'transcript' => $this->keepsAudio($request, $questionId) ? $nullable($validated['transcript'] ?? null) : null,
            'answer_length' => $this->answerLength($validated, $type),
            'recording_max_seconds' => isset($validated['recording_max_seconds']) ? (int) $validated['recording_max_seconds'] : null,
            'prepare_seconds' => isset($validated['prepare_seconds']) ? (int) $validated['prepare_seconds'] : null,
        ];
    }

    /** Whether the question has an audio prompt once saved: the one it keeps, or one uploaded or picked now. */
    private function keepsAudio(Request $request, ?int $questionId): bool
    {
        $kept = $questionId !== null && ! $request->boolean('remove_prompt_audio')
            && $this->promptMedia->forOwner('question', $this->customerId(), $questionId)->get('prompt_audio') !== null;

        return $kept || $request->hasFile('prompt_audio_file') || $request->filled('prompt_audio_library_id');
    }

    /**
     * @return array{unit: string, min: int|null, max: int|null}|null a unit with at least one bound, or no limit. An essay
     *                                                                given a unit but no bound is refused rather than saved as no limit (rà UI 2026-12-03).
     */
    private function answerLength(array $validated, string $type): ?array
    {
        $min = isset($validated['answer_min_length']) && (int) $validated['answer_min_length'] > 0 ? (int) $validated['answer_min_length'] : null;
        $max = isset($validated['answer_max_length']) ? (int) $validated['answer_max_length'] : null;
        $unit = $validated['answer_length_unit'] ?? null;
        if ($type === 'essay' && $unit !== null && $min === null && $max === null) {
            throw ValidationException::withMessages(['answer_min_length' => __('lf.LF_assessment_question_length_error_empty')]);
        }

        return $unit === null || ($min === null && $max === null) ? null : ['unit' => $unit, 'min' => $min, 'max' => $max];
    }

    /** @return array<string, list<mixed>> upload, removal and library fields of every prompt media slot */
    private function mediaRules(): array
    {
        $rules = [];
        foreach (AssessmentPromptMediaService::roles('question') as $slot) {
            $rules[$slot.'_file'] = AssessmentPromptMediaService::fileType('question', $slot) === 'image'
                ? ['nullable', 'file', 'image', 'max:'.UploadLimit::effectiveKilobytes()]
                : ['nullable', 'file', 'mimes:mp3,wav,m4a,aac,ogg', 'max:'.UploadLimit::effectiveKilobytes()];
            $rules['remove_'.$slot] = ['nullable', 'boolean'];
            $rules[$slot.'_library_id'] = ['nullable', 'integer', 'min:1'];
        }

        return $rules;
    }

    /**
     * A choice image sent back must be one this question already shows, or a ready image the user may use: the form
     * cannot point a choice at somebody else's file.
     *
     * @param  list<int>  $mediaIds
     */
    private function assertOptionImages(Request $request, ?int $questionId, array $mediaIds): void
    {
        $customerId = $this->customerId();
        $own = $questionId === null ? collect() : DB::table('core_assessment_question_options')->where('customer_id', $customerId)
            ->where('question_id', $questionId)->whereNotNull('media_file_id')->pluck('media_file_id')->map(fn ($id) => (int) $id);

        foreach ($mediaIds as $mediaId) {
            if (! $own->contains($mediaId) && ! $this->promptMedia->usable($customerId, $request->user(), $mediaId, 'image')) {
                throw ValidationException::withMessages(['options' => __('lf.LF_assessment_media_pick_invalid')]);
            }
        }
    }

    /** @return array<string, array{presentation: array, name: string, url: string|null}|null> role => saved media for the slot */
    private function mediaSlots(?object $question): array
    {
        $saved = $question ? $this->promptMedia->forOwner('question', $this->customerId(), (int) $question->id) : collect();

        return collect(AssessmentPromptMediaService::roles('question'))->mapWithKeys(function (string $role) use ($saved): array {
            $media = $saved->get($role);
            if (! $media) {
                return [$role => null];
            }

            $media->signed_url = $media->status === 'ready' ? $this->mediaService->generateSignedUrl((int) $media->id) : null;

            return [$role => [
                'presentation' => AssessmentPromptMediaService::fileType('question', $role) === 'image' ? $this->thumbnails->image($media) : $this->thumbnails->audio($media),
                'name' => (string) $media->display_name,
                'url' => $media->signed_url,
            ]];
        })->all();
    }

    private function saved(Request $request, string $message, int $status = 200): JsonResponse|RedirectResponse
    {
        return $request->expectsJson()
            ? response()->json(['message' => $message], $status)
            : redirect()->route($this->routePrefix($request).'.index')->with('success', $message);
    }

    private function routePrefix(Request $request): string
    {
        return match ($request->user()?->role) {
            'customer_admin' => 'admin.assessments.questions',
            'teacher' => 'teacher.assessments.questions',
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
