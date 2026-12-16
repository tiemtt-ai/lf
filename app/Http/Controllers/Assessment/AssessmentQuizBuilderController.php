<?php

namespace App\Http\Controllers\Assessment;

use App\Http\Controllers\Controller;
use App\Services\Assessment\AssessmentCategoryService;
use App\Services\Assessment\AssessmentCompositeService;
use App\Services\Assessment\AssessmentDrawRules;
use App\Services\Assessment\AssessmentDrawService;
use App\Services\Assessment\AssessmentGraderService;
use App\Services\Assessment\AssessmentInterviewService;
use App\Services\Assessment\AssessmentMarkup;
use App\Services\Assessment\AssessmentPassageService;
use App\Services\Assessment\AssessmentQuestionService;
use App\Services\Assessment\AssessmentQuestionService as Questions;
use App\Services\Assessment\AssessmentQuizDraftService as Drafts;
use App\Services\Assessment\AssessmentQuizPublishService as Publisher;
use App\Services\Assessment\AssessmentQuizService as Quizzes;
use App\Services\Assessment\AssessmentRegistrationService;
use App\Services\Assessment\QuestionTypes\QuestionTypes;
use App\Services\Assessment\QuestionTypes\Scoring;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * The quiz page of the Kiểm tra module (ADR-0025 D6–D7). Step 2: sections and the questions chosen into them (points,
 * order). Step 3: publishing a version, archiving, opening registration. Admins reach every quiz of the tenant,
 * teachers their own (the services scope each query).
 */
final class AssessmentQuizBuilderController extends Controller
{
    /** Thêm câu hỏi: rows the popup opens with (newest first), and the most a filter brings in from the whole bank. */
    private const PICKER_QUESTION_LIMIT = 500;

    private const PICKER_PASSAGE_LIMIT = 300;

    private const PICKER_SEARCH_LIMIT = 100;

    public function __construct(
        private readonly Quizzes $quizzes,
        private readonly Drafts $drafts,
        private readonly Publisher $publisher,
        private readonly Questions $questions,
        private readonly AssessmentGraderService $graders,
        private readonly AssessmentCompositeService $composites,
        private readonly AssessmentDrawService $draws,
    ) {}

    public function show(Request $request, int $id): View
    {
        $customerId = $this->customerId();
        $quiz = $this->quizzes->find($customerId, $request->user(), $id);
        if ($quiz->quiz_kind === 'composite') {
            return $this->compositeShow($request, $quiz);
        }
        $items = $this->drafts->items($customerId, $id, $this->questions->locale());
        $versions = $this->publisher->versions($customerId, $id);
        $current = $versions->firstWhere('id', $quiz->current_version_id);
        $itemsBySection = $items->groupBy('quiz_section_id');
        // Bốc câu mỗi lượt (ADR-0039): the rule lines, what each may draw now, and the pool of the version in use.
        $rules = AssessmentDrawRules::decode($quiz->draw_rules ?? null);
        $lineCounts = $rules ? $this->draws->lineCounts($customerId, $request->user(), $rules) : [];

        return view('assessments.quizzes.show', [
            'drawRules' => $rules,
            'drawCounts' => $lineCounts,
            'categoryNames' => $rules !== null ? $this->draws->categoryNames($customerId) : [],
            'drawBankNow' => array_sum($lineCounts),
            'drawPoolInUse' => $rules !== null && $current !== null && $current->draw_rules !== null
                ? DB::table(Publisher::VERSION_QUESTIONS_TABLE)->where('customer_id', $customerId)->where('quiz_version_id', $current->id)->count()
                : null,
            'drawBlocked' => $rules === null ? ($quiz->assessment_type === 'exam' ? 'exam' : ($items->isNotEmpty() ? 'questions' : null))
                : ($rules !== [] ? 'rules' : null),
            'variantPositions' => $rules === null ? $this->variantPositions($customerId, $items) : 0,
            // ADR-0042 D5.3, D5.5: what publishing now would keep and leave out, position by position.
            'variantReport' => $rules === null ? $this->publisher->variantReport($customerId, $quiz, $items) : [],
            'variantsInUse' => $current !== null && $current->draw_rules === null
                ? DB::table(Publisher::VERSION_QUESTIONS_TABLE)->where('customer_id', $customerId)->where('quiz_version_id', $current->id)
                    ->whereNotNull('variant_slot')->whereColumn('variant_slot', '<>', 'sort_order')->count()
                : 0,
            'quiz' => $quiz,
            'category' => $quiz->category_id
                ? DB::table(AssessmentCategoryService::TABLE)->where('customer_id', $customerId)->where('id', $quiz->category_id)->value('name')
                : null,
            'sections' => $this->drafts->withQuotaProgress($this->drafts->sections($customerId, $id), $itemsBySection),
            'items' => $itemsBySection,
            'hasAudio' => $this->drafts->hasAudio($customerId, $id),
            'itemCount' => $rules !== null ? AssessmentDrawRules::count($rules) : $items->count(),
            'totalPoints' => $rules !== null ? AssessmentDrawRules::points($rules) : $items->sum(fn (object $item) => (float) $item->points),
            'versions' => $versions,
            'currentVersion' => $current,
            // The draft changed after the current version was published (settings, sections or questions), or one of its
            // questions, passages or rubrics was edited in the bank since: either reaches learners only on the next publish.
            'hasChanges' => $current !== null && (($quiz->content_updated_at !== null
                && strtotime((string) $quiz->content_updated_at) > strtotime((string) $current->published_at))
                || $this->drafts->bankChangedSince($customerId, $id, (string) $current->published_at)),
            'activeRegistrations' => DB::table(AssessmentRegistrationService::TABLE)
                ->where('customer_id', $customerId)->where('quiz_id', $id)->where('status', 'active')->count(),
            'quizGraders' => $this->graders->quizGraders($customerId, $id),
            // No essay / speaking question → nothing to grade by hand, so no Người chấm tab.
            'needsGrading' => $this->graders->gradableQuizIds($customerId, [$id]) !== [],
            'routePrefix' => $this->routePrefix($request),
        ]);
    }

    /**
     * Câu tương đương (ADR-0042 D10): how many positions of the draft have a ready equivalent (a lone question) or a ready
     * equivalent passage (a passage's questions); publishing checks them further.
     */
    private function variantPositions(int $customerId, Collection $items): int
    {
        if ($items->isEmpty()) {
            return 0;
        }
        $questions = DB::table(AssessmentQuestionService::TABLE)->where('customer_id', $customerId)
            ->whereIn('variant_of_id', $items->whereNull('passage_id')->pluck('question_id')->all() ?: [0])->where('status', 'published')
            ->distinct()->pluck('variant_of_id')->map(fn ($id) => (int) $id)->flip();
        $passages = DB::table(AssessmentPassageService::TABLE)->where('customer_id', $customerId)
            ->whereIn('variant_of_id', $items->pluck('passage_id')->filter()->unique()->all() ?: [0])->where('status', 'published')
            ->distinct()->pluck('variant_of_id')->map(fn ($id) => (int) $id)->flip();

        return $items->filter(fn (object $item) => $item->passage_id === null ? $questions->has((int) $item->question_id) : $passages->has((int) $item->passage_id))->count();
    }

    /** Bài thi tổ hợp (ADR-0036 D5): its stages and component quizzes instead of sections and questions. */
    private function compositeShow(Request $request, object $quiz): View
    {
        $customerId = $this->customerId();
        $versions = $this->publisher->versions($customerId, (int) $quiz->id);
        $current = $versions->firstWhere('id', $quiz->current_version_id);
        $stages = $this->composites->stages($customerId, (int) $quiz->id);
        // Ca hỏi thi (ADR-0038 D2): for the chặng Nói hẹn giờ of the published version.
        $interviews = app(AssessmentInterviewService::class);
        $interviewStage = $interviews->interviewStage($customerId, $quiz);
        $pastSlots = $request->query('slots') === 'past';

        return view('assessments.quizzes.composite', [
            'interviewStage' => $interviewStage,
            'slots' => $interviewStage ? $interviews->slots($customerId, (int) $quiz->id, $pastSlots) : collect(),
            'pastSlots' => $pastSlots,
            'quiz' => $quiz,
            'category' => $quiz->category_id
                ? DB::table(AssessmentCategoryService::TABLE)->where('customer_id', $customerId)->where('id', $quiz->category_id)->value('name')
                : null,
            'stages' => $stages,
            'problems' => $this->composites->problems($request->user(), $stages),
            'versions' => $versions,
            'currentVersion' => $current,
            // The draft changed after the current version, or a component has a newer version a new publish would take.
            'hasChanges' => $current !== null && (($quiz->content_updated_at !== null
                && strtotime((string) $quiz->content_updated_at) > strtotime((string) $current->published_at))
                || $this->composites->componentsChanged($customerId, (int) $current->id)),
            'activeRegistrations' => DB::table(AssessmentRegistrationService::TABLE)
                ->where('customer_id', $customerId)->where('quiz_id', $quiz->id)->where('status', 'active')->count(),
            'routePrefix' => $this->routePrefix($request),
        ]);
    }

    // ---- Bốc câu mỗi lượt (ADR-0039) ----

    /** Câu cố định ↔ Bốc câu mỗi lượt (D1.1–D1.3). */
    public function drawMode(Request $request, int $id): RedirectResponse
    {
        $validated = $request->validate(['mode' => ['required', Rule::in(['fixed', 'draw'])]]);
        $this->draws->setMode($this->customerId(), $request->user(), $id, $validated['mode'] === 'draw');

        return redirect()->route($this->routePrefix($request).'.show', ['id' => $id, 'tab' => 'questions'])
            ->with('success', __($validated['mode'] === 'draw' ? 'lf.LF_assessment_draw_mode_on' : 'lf.LF_assessment_draw_mode_off'));
    }

    /** Sửa luật: the rule lines, each with what the bank lets it draw now. */
    public function editDrawRules(Request $request, int $id): View
    {
        abort_unless($request->ajax(), 404);
        $customerId = $this->customerId();
        $quiz = $this->single($customerId, $request->user(), $id);
        $rules = AssessmentDrawRules::decode($quiz->draw_rules ?? null);
        abort_if($rules === null, 404);
        $lines = $rules !== [] ? $rules : [['category_id' => $quiz->category_id === null ? null : (int) $quiz->category_id,
            'difficulty' => null, 'skill' => null, 'count' => 10, 'points' => '1.00']];

        return view('assessments.quizzes.draw-dialog', [
            'quizId' => $id,
            'lines' => $lines,
            'counts' => array_values($this->draws->lineCounts($customerId, $request->user(), $lines)),
            'categories' => app(AssessmentCategoryService::class)->options($customerId, null),
            'routePrefix' => $this->routePrefix($request),
        ]);
    }

    /** What each line may draw now, for the editor while it is filled (nothing saved). */
    public function drawCounts(Request $request, int $id): JsonResponse
    {
        $customerId = $this->customerId();
        $this->single($customerId, $request->user(), $id);
        $lines = array_slice(AssessmentDrawRules::decode((array) $request->input(AssessmentDrawRules::FIELD, [])) ?? [], 0, AssessmentDrawRules::MAX_LINES);

        return response()->json(['counts' => array_values($this->draws->lineCounts($customerId, $request->user(), $lines))]);
    }

    public function saveDrawRules(Request $request, int $id): JsonResponse
    {
        $lines = AssessmentDrawRules::fromInput((array) $request->input(AssessmentDrawRules::FIELD, []));
        $this->draws->saveRules($this->customerId(), $request->user(), $id, $lines);

        return response()->json(['message' => __('lf.LF_assessment_draw_saved')]);
    }

    // ---- Sections ----

    public function createSection(Request $request, int $id): View
    {
        abort_unless($request->ajax(), 404);
        $this->single($this->customerId(), $request->user(), $id);

        return $this->sectionDialog($request, $id, null);
    }

    public function storeSection(Request $request, int $id): JsonResponse
    {
        $this->drafts->saveSection($this->customerId(), $request->user(), $id, null, $this->validatedSection($request));

        return response()->json(['message' => __('lf.LF_assessment_quiz_section_created')], 201);
    }

    public function editSection(Request $request, int $id, int $sectionId): View
    {
        abort_unless($request->ajax(), 404);
        $customerId = $this->customerId();
        $this->single($customerId, $request->user(), $id);

        return $this->sectionDialog($request, $id, $this->drafts->section($customerId, $id, $sectionId));
    }

    public function updateSection(Request $request, int $id, int $sectionId): JsonResponse
    {
        $this->drafts->saveSection($this->customerId(), $request->user(), $id, $sectionId, $this->validatedSection($request));

        return response()->json(['message' => __('lf.LF_assessment_quiz_section_updated')]);
    }

    public function destroySection(Request $request, int $id, int $sectionId): JsonResponse
    {
        try {
            $this->drafts->deleteSection($this->customerId(), $request->user(), $id, $sectionId);
        } catch (ValidationException $exception) {
            // The row-delete button shows a 409 reason as it is.
            return response()->json(['message' => collect($exception->errors())->flatten()->first()], 409);
        }

        return response()->json(['message' => __('lf.LF_assessment_quiz_section_deleted')]);
    }

    public function moveSection(Request $request, int $id, int $sectionId): JsonResponse|RedirectResponse
    {
        $this->drafts->moveSection($this->customerId(), $request->user(), $id, $sectionId, $this->direction($request));

        // The page moves in place and fetches its live regions again; without script the form reloads the page.
        return $request->expectsJson() ? response()->json(['moved' => true]) : back();
    }

    // ---- Chosen questions ----

    public function pickQuestions(Request $request, int $id): View|JsonResponse
    {
        abort_unless($request->ajax(), 404);
        $customerId = $this->customerId();
        $user = $request->user();
        $this->single($customerId, $user, $id);
        $locale = $this->questions->locale();

        // Typing in the filter of a cut list, or choosing Của tôi / Dùng chung there: the matching rows of the whole
        // bank, appended to the list on screen.
        $source = in_array($request->query('source'), Questions::SOURCES, true) ? $request->query('source') : null;
        if ($request->filled('q') || $source !== null) {
            $search = mb_substr(trim((string) $request->query('q')), 0, 100);

            return response()->json([
                'questions' => view('assessments.quizzes.picker-rows', [
                    'kind' => 'questions',
                    'rows' => $this->drafts->availableQuestions($customerId, $user, $id, $locale, self::PICKER_SEARCH_LIMIT, $search, $source),
                ])->render(),
                'passages' => view('assessments.quizzes.picker-rows', [
                    'kind' => 'passages',
                    'rows' => $this->drafts->availablePassages($customerId, $user, $id, self::PICKER_SEARCH_LIMIT, $search, $source),
                ])->render(),
            ]);
        }

        // One row past each limit tells the popup the list is cut, so its filter also asks the server.
        $questions = $this->drafts->availableQuestions($customerId, $user, $id, $locale, self::PICKER_QUESTION_LIMIT + 1);
        $passages = $this->drafts->availablePassages($customerId, $user, $id, self::PICKER_PASSAGE_LIMIT + 1);

        $sections = $this->drafts->sections($customerId, $id);

        return view('assessments.quizzes.picker', [
            'quizId' => $id,
            'sections' => $sections,
            // A section with quota points gives them to what it takes: the rows say so (rà UI 2026-12-03).
            'quotaPoints' => $this->quotaPoints($sections),
            'sectionId' => (int) $request->query('section_id'),
            'questions' => $questions->take(self::PICKER_QUESTION_LIMIT),
            'passages' => $passages->take(self::PICKER_PASSAGE_LIMIT),
            'truncated' => $questions->count() > self::PICKER_QUESTION_LIMIT || $passages->count() > self::PICKER_PASSAGE_LIMIT,
            'routePrefix' => $this->routePrefix($request),
        ]);
    }

    /**
     * Ghép tự động (ADR-0025 D6a): category and the table of counts, kỹ năng × độ khó for every quiz (ADR-0036
     * Amendment 1.16 D13.1.6); the preview fills the list to confirm.
     */
    public function autoQuestions(Request $request, int $id): View
    {
        abort_unless($request->ajax(), 404);
        $customerId = $this->customerId();
        $this->single($customerId, $request->user(), $id);
        $axes = Drafts::AUTO_AXES;
        $cells = Drafts::autoCells();
        $sections = $this->drafts->sections($customerId, $id);

        return view('assessments.quizzes.auto', [
            'quizId' => $id,
            'sections' => $sections,
            'sectionId' => (int) $request->query('section_id'),
            // A section with a quota type only takes that type (ADR-0036 D11.2).
            'quotaTypes' => $sections->filter(fn (object $section) => $section->quota_question_type !== null)
                ->mapWithKeys(fn (object $section) => [(int) $section->id => __('lf.LF_assessment_question_type_'.$section->quota_question_type)]),
            'categories' => app(AssessmentCategoryService::class)->options($customerId),
            'rows' => collect($cells['rows'])->mapWithKeys(fn (string $row) => [$row => $this->autoLabel($axes['rows'], $row)]),
            'columns' => collect($cells['columns'])->mapWithKeys(fn (string $column) => [$column => $this->autoLabel($axes['columns'], $column)]),
            'max' => Drafts::AUTO_MAX,
            'routePrefix' => $this->routePrefix($request),
        ]);
    }

    /**
     * The quota points of each section, trimmed ("0.25"), or null where it has none (ADR-0036 D11).
     *
     * @param  Collection<int, object>  $sections
     * @return array<int, string|null>
     */
    private function quotaPoints(Collection $sections): array
    {
        return $sections->mapWithKeys(fn (object $section) => [(int) $section->id => $section->quota_points === null
            ? null : rtrim(rtrim(number_format((float) $section->quota_points, 2, '.', ''), '0'), '.')])->all();
    }

    public function autoPreview(Request $request, int $id): JsonResponse
    {
        $customerId = $this->customerId();
        $this->single($customerId, $request->user(), $id);
        $axes = Drafts::AUTO_AXES;
        $cells = Drafts::autoCells();
        $rules = [
            'quiz_section_id' => ['nullable', 'integer', 'min:1'],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'with_children' => ['nullable', 'boolean'],
            'counts' => ['nullable', 'array'],
        ];
        foreach ($cells['rows'] as $row) {
            foreach ($cells['columns'] as $column) {
                $rules['counts.'.$row.'.'.$column] = ['nullable', 'integer', 'min:0', 'max:'.Drafts::AUTO_MAX];
            }
        }
        $validated = $request->validate($rules);
        $counts = [];
        foreach ($cells['rows'] as $row) {
            foreach ($cells['columns'] as $column) {
                $counts[$row][$column] = (int) ($validated['counts'][$row][$column] ?? 0);
            }
        }
        $total = array_sum(array_map('array_sum', $counts));
        if ($total === 0 || $total > Drafts::AUTO_MAX) {
            $message = $total === 0
                ? __('lf.LF_assessment_quiz_auto_error_none')
                : __('lf.LF_assessment_quiz_auto_error_max', ['max' => Drafts::AUTO_MAX]);

            return response()->json(['message' => $message, 'errors' => ['counts' => [$message]]], 422);
        }

        $result = $this->drafts->autoPick($customerId, $request->user(), $id,
            isset($validated['quiz_section_id']) ? (int) $validated['quiz_section_id'] : null,
            isset($validated['category_id']) ? (int) $validated['category_id'] : null,
            $request->boolean('with_children'), $counts, $this->questions->locale());
        $trim = fn ($points) => rtrim(rtrim(number_format((float) $points, 2, '.', ''), '0'), '.');
        // Added to a section with quota points, a question takes them: the preview shows those (rà UI 2026-12-03).
        $sections = $this->drafts->sections($customerId, $id);
        $quota = $this->quotaPoints($sections)[(int) ($validated['quiz_section_id'] ?? $sections->first()?->id)] ?? null;
        // The preview names the question's values on the table's fields; an empty one is left out.
        $fields = [$axes['rows'], $axes['columns']];

        return response()->json([
            'questions' => $result['questions']->map(fn (object $question) => [
                'id' => (int) $question->id,
                'prompt' => (string) $question->prompt,
                'meta' => implode(' · ', [
                    __('lf.LF_assessment_question_type_'.$question->question_type),
                    ...array_map(fn (string $field) => $this->autoLabel($field, $question->{$field}), array_filter($fields, fn (string $field) => $question->{$field} !== null)),
                    $question->category_name ?? __('lf.LF_assessment_question_no_category'),
                ]),
                'points' => $quota !== null
                    ? __('lf.LF_assessment_quiz_points_quota', ['points' => $quota])
                    : __('lf.LF_assessment_quiz_points_value', ['points' => $trim($question->default_points)]),
            ])->values(),
            // Cells that could not be filled, said in words: "Đọc · Dễ: cần 5, có 3".
            'short' => collect($result['cells'])->filter(fn (array $cell) => $cell['found'] < $cell['wanted'])
                ->map(fn (array $cell) => __('lf.LF_assessment_quiz_auto_short', [
                    'cell' => $this->autoLabel($axes['rows'], $cell['row']).' · '.$this->autoLabel($axes['columns'], $cell['column']),
                    'wanted' => $cell['wanted'],
                    'found' => $cell['found'],
                ]))->values(),
            'wanted' => $total,
        ]);
    }

    private function autoLabel(string $field, string $value): string
    {
        return match (true) {
            $value === Drafts::AUTO_UNSET => __('lf.LF_assessment_quiz_auto_unset_'.$field),
            $field === 'skill_type' => __('lf.LF_assessment_question_skill_'.$value),
            default => __('lf.LF_assessment_question_level_'.$value),
        };
    }

    public function addQuestions(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'quiz_section_id' => ['required', 'integer'],
            'question_ids' => ['nullable', 'array', 'max:500'],
            'question_ids.*' => ['integer', 'distinct'],
            'passage_ids' => ['nullable', 'array', 'max:100'],
            'passage_ids.*' => ['integer', 'distinct'],
        ]);
        $questionIds = array_map('intval', $validated['question_ids'] ?? []);
        $passageIds = array_map('intval', $validated['passage_ids'] ?? []);

        if ($questionIds === [] && $passageIds === []) {
            return response()->json(['message' => __('lf.LF_assessment_quiz_add_error_none'), 'errors' => [
                'question_ids' => [__('lf.LF_assessment_quiz_add_error_none')],
            ]], 422);
        }

        $count = $this->drafts->addQuestions($this->customerId(), $request->user(), $id, (int) $validated['quiz_section_id'], $questionIds, $passageIds);

        return response()->json(['message' => trans_choice('lf.LF_assessment_quiz_questions_added', $count, ['count' => $count])], 201);
    }

    public function editItem(Request $request, int $id, int $itemId): View
    {
        abort_unless($request->ajax(), 404);
        $customerId = $this->customerId();
        $this->single($customerId, $request->user(), $id);
        $item = $this->drafts->item($customerId, $id, $itemId);

        return view('assessments.quizzes.item-dialog', [
            'quizId' => $id,
            'item' => $item,
            'prompt' => ($content = DB::table('core_assessment_question_contents')->where('customer_id', $customerId)
                ->where('question_id', $item->question_id)->where('locale', $this->questions->locale())->first(['prompt', 'content_format']))
                ? AssessmentMarkup::plain($content->prompt, $content->content_format, ($item->question_type ?? null) === 'fill_blank') : null,
            'sections' => $this->drafts->sections($customerId, $id),
            // "Sửa câu hỏi" opens the question form when the user may edit the question (rà UI 2026-12-03).
            'canEditQuestion' => $this->questions->scoped($customerId, $request->user())->where('id', $item->question_id)->exists(),
            'routePrefix' => $this->routePrefix($request),
        ]);
    }

    public function updateItem(Request $request, int $id, int $itemId): JsonResponse
    {
        $validated = $request->validate([
            'points' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:999999'],
            'quiz_section_id' => ['required', 'integer'],
        ], [], ['points' => __('lf.LF_assessment_question_points'), 'quiz_section_id' => __('lf.LF_assessment_quiz_section')]);
        $this->drafts->updateItem($this->customerId(), $request->user(), $id, $itemId, (string) $validated['points'], (int) $validated['quiz_section_id']);

        return response()->json(['message' => __('lf.LF_assessment_quiz_item_updated')]);
    }

    public function moveItem(Request $request, int $id, int $itemId): JsonResponse|RedirectResponse
    {
        $this->drafts->moveItem($this->customerId(), $request->user(), $id, $itemId, $this->direction($request));

        // The page moves in place and fetches its live regions again; without script the form reloads the page.
        return $request->expectsJson() ? response()->json(['moved' => true]) : back();
    }

    public function removeItems(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['required', 'integer', 'distinct'],
        ]);
        $ids = array_map('intval', $validated['ids']);
        $this->drafts->removeItems($this->customerId(), $request->user(), $id, $ids);

        return response()->json(['message' => trans_choice('lf.LF_assessment_quiz_items_removed', count($ids), ['count' => count($ids)])]);
    }

    // ---- Publishing and lifecycle ----

    public function publish(Request $request, int $id): RedirectResponse
    {
        $versionId = $this->publisher->publish($this->customerId(), $request->user(), $id);
        $number = DB::table(Quizzes::VERSIONS_TABLE)->where('id', $versionId)->value('version_no');

        return back()->with('success', __('lf.LF_assessment_quiz_published', ['number' => $number]));
    }

    public function archive(Request $request, int $id): RedirectResponse
    {
        $this->publisher->archive($this->customerId(), $request->user(), $id);

        return back()->with('success', __('lf.LF_assessment_quiz_archived'));
    }

    public function restore(Request $request, int $id): RedirectResponse
    {
        $this->publisher->restore($this->customerId(), $request->user(), $id);

        return back()->with('success', __('lf.LF_assessment_quiz_restored'));
    }

    public function registration(Request $request, int $id): RedirectResponse
    {
        $open = $request->validate(['open' => ['required', 'boolean']])['open'];
        $this->publisher->setRegistration($this->customerId(), $request->user(), $id, (bool) $open);

        return back()->with('success', __($open ? 'lf.LF_assessment_quiz_registration_opened' : 'lf.LF_assessment_quiz_registration_closed'));
    }

    /** A single quiz of this user; a composite has stages instead (AssessmentCompositeController). */
    private function single(int $customerId, $user, int $quizId): object
    {
        $quiz = $this->quizzes->find($customerId, $user, $quizId);
        abort_if($quiz->quiz_kind === 'composite', 404);

        return $quiz;
    }

    private function sectionDialog(Request $request, int $quizId, ?object $section): View
    {
        return view('assessments.quizzes.section-dialog', [
            'quizId' => $quizId,
            'section' => $section,
            'routePrefix' => $this->routePrefix($request),
        ]);
    }

    /** @return array<string, mixed> the section, with its quota (ADR-0036 D11) */
    private function validatedSection(Request $request): array
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'skill_type' => ['nullable', 'string', Rule::in(Questions::SKILLS)],
            'quota_question_count' => ['nullable', 'integer', 'min:1', 'max:500'],
            'quota_question_type' => ['nullable', 'string', Rule::in(QuestionTypes::keys())],
            'quota_points' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:999999'],
            'quota_scoring_method' => ['nullable', 'string', Rule::in(Scoring::METHODS)],
        ], [], [
            // Errors name the fields as the form does (rà UI 2026-12-03), not by their keys.
            'title' => __('lf.LF_assessment_quiz_section_title'),
            'description' => __('lf.LF_assessment_quiz_section_description'),
            'skill_type' => __('lf.LF_assessment_question_skill'),
            'quota_question_count' => __('lf.LF_assessment_quiz_quota_count'),
            'quota_question_type' => __('lf.LF_assessment_quiz_quota_type'),
            'quota_points' => __('lf.LF_assessment_quiz_quota_points_label'),
            'quota_scoring_method' => __('lf.LF_assessment_quiz_quota_scoring'),
        ]);
        $description = trim((string) ($validated['description'] ?? ''));
        $count = isset($validated['quota_question_count']) ? (int) $validated['quota_question_count'] : null;
        if ($count === null && (isset($validated['quota_question_type']) || isset($validated['quota_points']) || isset($validated['quota_scoring_method']))) {
            throw ValidationException::withMessages(['quota_question_count' => __('lf.LF_assessment_quiz_quota_error_needs_count')]);
        }

        return [
            'title' => trim($validated['title']),
            'description' => $description === '' ? null : $description,
            'skill_type' => $validated['skill_type'] ?? null,
            'quota_question_count' => $count,
            'quota_question_type' => $validated['quota_question_type'] ?? null,
            'quota_points' => isset($validated['quota_points']) ? (string) $validated['quota_points'] : null,
            'quota_scoring_method' => $validated['quota_scoring_method'] ?? null,
        ];
    }

    private function direction(Request $request): int
    {
        return $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]])['direction'] === 'up' ? -1 : 1;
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
