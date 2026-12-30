<?php

namespace App\Http\Controllers\Assessment;

use App\Http\Controllers\Controller;
use App\Services\Assessment\AssessmentCategoryService;
use App\Services\Assessment\AssessmentQuestionService;
use App\Services\Assessment\AssessmentQuizService;
use App\Services\Assessment\Capture\AssessmentCaptureService;
use App\Services\Assessment\Capture\CaptureFiles;
use App\Services\Assessment\Capture\CaptureGate;
use App\Services\Assessment\Capture\CaptureOriginals;
use App\Services\Assessment\Capture\CapturePages;
use App\Services\Assessment\Capture\CaptureReviewService;
use App\Services\Assessment\Capture\PageCrop;
use App\Support\Ai\QuestionCaptureContract;
use App\Support\TenantContext;
use App\Support\UploadLimit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Tạo đề từ ảnh, PDF, DOCX (ADR-0046): send pages, follow the reading, review what was read, make a draft quiz; and AI
 * tạo câu tương tự (D9), asked for from a bank question or a quiz and reviewed on the same page. For
 * admins and teachers who may author; each sees only what they sent. The screens post with fetch and get JSON back.
 */
final class AssessmentCaptureController extends Controller
{
    /** One photo or document, at most; the form already makes photos smaller. */
    private const MAX_FILE_KB = 30720;

    public function __construct(
        private readonly AssessmentCaptureService $captures,
        private readonly CaptureReviewService $reviews,
        private readonly CaptureGate $gate,
        private readonly CaptureFiles $files,
        private readonly AssessmentCategoryService $categories,
        private readonly CaptureOriginals $originals,
        private readonly AssessmentQuestionService $questions,
        private readonly AssessmentQuizService $quizzes,
    ) {}

    public function index(Request $request): View
    {
        $customerId = $this->customerId();
        abort_unless($this->gate->enabled($customerId), 404);

        return view('assessments.captures.index', [
            'routePrefix' => $this->routePrefix($request),
            'captures' => $this->captures->recent($customerId, $request->user()),
            'categories' => $this->categories->options($customerId),
            'captureUuid' => AssessmentCaptureService::newUuid(),
            'maxPages' => CapturePages::MAX_PAGES,
            'maxFileMb' => intdiv($this->maxFileKb(), 1024),
            'keepDays' => AssessmentCaptureService::KEEP_DAYS,
            'composeMax' => AssessmentCaptureService::COMPOSE_MAX,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $customerId = $this->customerId();
        abort_unless($this->gate->enabled($customerId), 404);
        $file = 'max:'.$this->maxFileKb();
        $data = $request->validate([
            'capture_uuid' => ['required', 'uuid'],
            'title' => ['required', 'string', 'max:200'],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'photos' => ['required_without:document', 'prohibits:document', 'array', 'max:'.CapturePages::MAX_PAGES],
            'photos.*' => ['file', $file, 'extensions:'.implode(',', CaptureFiles::IMAGE_EXTENSIONS)],
            'document' => ['nullable', 'file', $file, 'extensions:'.implode(',', CaptureFiles::DOCUMENT_EXTENSIONS), 'mimes:'.implode(',', CaptureFiles::DOCUMENT_EXTENSIONS)],
            ...$this->rangeRules(),
            'task' => ['nullable', Rule::in(AssessmentCaptureService::PAGE_TASKS)],
            // Soạn câu mới (D8): how many questions of each level, and of which types.
            'levels' => ['exclude_unless:task,compose', 'required', 'array:'.implode(',', AssessmentQuestionService::COGNITIVE_LEVELS)],
            'levels.*' => ['nullable', 'integer', 'min:0', 'max:'.AssessmentCaptureService::COMPOSE_MAX],
            'types' => ['exclude_unless:task,compose', 'required', 'array'],
            'types.*' => ['distinct', Rule::in(QuestionCaptureContract::MADE_TYPES)],
            'note' => ['nullable', 'string', 'max:500'],
        ], [
            'types.required' => __('lf.LF_assessment_capture_error_no_types'),
            'photos.required_without' => __('lf.LF_assessment_capture_error_no_files'),
            'photos.max' => __('lf.LF_assessment_capture_error_too_many_pages', ['max' => CapturePages::MAX_PAGES]),
        ], $this->attributeNames());

        $compose = ($data['task'] ?? null) === 'compose';
        $levels = $compose ? array_filter(array_map('intval', $data['levels'])) : [];
        if ($compose && ($levels === [] || array_sum($levels) > AssessmentCaptureService::COMPOSE_MAX)) {
            throw ValidationException::withMessages(['levels' => __('lf.LF_assessment_capture_error_levels', ['max' => AssessmentCaptureService::COMPOSE_MAX])]);
        }

        $id = $this->captures->create($customerId, $request->user(), [
            'task' => $compose ? 'compose' : 'transcribe',
            'options' => $compose ? ['levels' => $levels, 'types' => array_values($data['types']), 'note' => $this->note($data)] : null,
            'capture_uuid' => strtolower($data['capture_uuid']),
            'title' => trim($data['title']),
            'category_id' => isset($data['category_id']) ? (int) $data['category_id'] : null,
            'from' => isset($data['from']) ? (int) $data['from'] : null,
            'to' => isset($data['to']) ? (int) $data['to'] : null,
        ], array_values($request->file('photos') ?? []), $request->file('document'));

        return response()->json(['redirect' => route($this->routePrefix($request).'.show', $id)], 201);
    }

    /** AI tạo câu tương tự for one question of the bank, or for a quiz: the popup. */
    public function similarDialog(Request $request, string $from, int $sourceId): View
    {
        abort_unless($request->ajax(), 404);
        $customerId = $this->customerId();
        abort_unless($this->gate->enabled($customerId, CaptureGate::VARIANT), 404);
        $source = $this->similarSource($customerId, $request, $from, $sourceId);
        $positions = $from === 'quizzes' ? $this->originals->ofQuiz($customerId, $request->user(), $sourceId) : null;
        $usable = $positions === null ? $this->originals->eligible($customerId, $request->user())->where('q.id', $sourceId)->exists() : $positions->isNotEmpty();

        return view('assessments.captures.similar-dialog', [
            'from' => $from,
            'source' => $source,
            'positions' => $positions,
            'usable' => $usable,
            'captureUuid' => AssessmentCaptureService::newUuid(),
            'action' => route($this->routePrefix($request).'.similar.store', ['from' => $from, 'sourceId' => $sourceId]),
            'max' => AssessmentCaptureService::VARIANT_MAX,
            'perPage' => AssessmentCaptureService::VARIANTS_PER_PAGE,
        ]);
    }

    public function storeSimilar(Request $request, string $from, int $sourceId): JsonResponse
    {
        $customerId = $this->customerId();
        abort_unless($this->gate->enabled($customerId, CaptureGate::VARIANT), 404);
        $source = $this->similarSource($customerId, $request, $from, $sourceId);
        $data = $request->validate([
            'capture_uuid' => ['required', 'uuid'],
            'per' => ['required', 'integer', 'between:1,5'],
            'changes' => ['required', 'array'],
            'changes.*' => ['distinct', Rule::in(array_keys(QuestionCaptureContract::CHANGES))],
            'note' => ['nullable', 'string', 'max:500'],
            'only_missing' => ['nullable', 'boolean'],
        ], ['changes.required' => __('lf.LF_assessment_similar_error_changes')], ['per' => __('lf.LF_assessment_similar_per'), 'note' => __('lf.LF_assessment_capture_note')]);
        $per = (int) $data['per'];
        $ids = $from === 'quizzes'
            ? $this->originals->ofQuiz($customerId, $request->user(), $sourceId, $per)->reject(fn (object $row) => $request->boolean('only_missing') && $row->has_variant)->pluck('id')->all()
            : $this->originals->eligible($customerId, $request->user(), $per)->where('q.id', $sourceId)->pluck('q.id')->map(fn ($id) => (int) $id)->all();
        if ($ids === []) {
            throw ValidationException::withMessages(['per' => __('lf.LF_assessment_similar_error_none')]);
        }
        $id = $this->captures->createVariants($customerId, $request->user(), [
            'capture_uuid' => strtolower($data['capture_uuid']),
            'title' => $from === 'quizzes' ? mb_substr(__('lf.LF_assessment_similar_title_quiz', ['title' => $source->title]), 0, 255) : __('lf.LF_assessment_similar_title_question', ['id' => $sourceId]),
            'per' => $per, 'changes' => array_values($data['changes']), 'note' => $this->note($data), 'quiz_id' => $from === 'quizzes' ? $sourceId : null,
        ], $ids);

        return response()->json(['redirect' => route($this->routePrefix($request).'.show', $id)], 201);
    }

    /** The question or quiz the request starts from: one the user may change, and one that takes equivalents. */
    private function similarSource(int $customerId, Request $request, string $from, int $id): object
    {
        if ($from === 'quizzes') {
            $quiz = $this->quizzes->find($customerId, $request->user(), $id);
            abort_unless(AssessmentQuizService::takesVariants($quiz) && $quiz->status !== 'archived', 404);

            return $quiz;
        }
        $question = $this->questions->scoped($customerId, $request->user())->where('id', $id)->whereNull('passage_id')->whereNull('variant_of_id')->first();
        abort_if($question === null, 404);

        return $question;
    }

    public function show(Request $request, int $id): View
    {
        $customerId = $this->customerId();
        $capture = $this->captures->find($customerId, $request->user(), $id);

        return view('assessments.captures.show', [
            'capture' => $capture,
            'routePrefix' => $this->routePrefix($request),
            'running' => in_array($capture->status, AssessmentCaptureService::RUNNING, true),
            'enabled' => $this->gate->enabled($customerId, $capture->task === AssessmentCaptureService::VARIANT ? CaptureGate::VARIANT : CaptureGate::PURPOSE),
            'pages' => $this->pageUrls($capture),
            'maxPages' => CapturePages::MAX_PAGES,
            'maxRunning' => AssessmentCaptureService::MAX_RUNNING,
        ] + $this->reviewData($request, $customerId, $capture));
    }

    /** What the page asks for while the capture is read, and while its page images are still being scanned. */
    public function status(Request $request, int $id): JsonResponse
    {
        $capture = $this->captures->find($this->customerId(), $request->user(), $id);

        return response()->json(['status' => $capture->status, 'pages' => $this->pageUrls($capture)]);
    }

    public function retry(Request $request, int $id): JsonResponse
    {
        $data = $request->validate($this->rangeRules(), [], $this->attributeNames());
        $this->captures->retry($this->customerId(), $request->user(), $id, isset($data['from']) ? (int) $data['from'] : null, isset($data['to']) ? (int) $data['to'] : null);

        return response()->json(['redirect' => route($this->routePrefix($request).'.show', $id)]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $this->captures->delete($this->customerId(), $request->user(), $id);
        $request->session()->flash('success', __('lf.LF_assessment_capture_deleted'));
        // The centre may have turned the feature off since.
        $back = $this->gate->enabled($this->customerId()) ? $this->routePrefix($request).'.index' : $this->area($request).'.assessments.quizzes.index';

        return response()->json(['message' => __('lf.LF_assessment_capture_deleted'), 'redirect' => route($back)]);
    }

    public function accept(Request $request, int $id, int $itemId): JsonResponse
    {
        $result = $this->reviews->accept($this->customerId(), $request->user(), $id, $itemId, $request->boolean('draft'));

        return $this->reviewed($request, $id, __('lf.LF_assessment_capture_accepted_'.$result['status']));
    }

    public function acceptClean(Request $request, int $id): JsonResponse
    {
        $result = $this->reviews->acceptClean($this->customerId(), $request->user(), $id);
        $message = trans_choice('lf.LF_assessment_capture_accepted_many', $result['accepted'], ['count' => $result['accepted']]);

        return $this->reviewed($request, $id, $result['failed'] === 0 ? $message : $message.' '.__('lf.LF_assessment_capture_accept_failed', ['count' => $result['failed']]));
    }

    public function dismiss(Request $request, int $id, int $itemId): JsonResponse
    {
        $restore = $request->boolean('restore');
        $this->reviews->dismiss($this->customerId(), $request->user(), $id, $itemId, ! $restore);

        return $this->reviewed($request, $id, __($restore ? 'lf.LF_assessment_capture_restored' : 'lf.LF_assessment_capture_dismissed'));
    }

    /** The review as it is now, e.g. after an accepted question was changed in its own form. */
    public function review(Request $request, int $id): JsonResponse
    {
        return $this->reviewed($request, $id, null);
    }

    public function figure(Request $request, int $id, int $itemId, int $index): Response
    {
        $customerId = $this->customerId();
        $capture = $this->captures->find($customerId, $request->user(), $id);
        $frame = $this->captures->items($customerId, $id)->firstWhere('id', $itemId)?->figures[$index] ?? null;
        abort_if($frame === null, 404);
        $workspace = CaptureFiles::workspace();
        try {
            $this->files->copy((int) $capture->pages[$frame['page'] - 1]['media_file_id'], $id, $workspace.'/page');
            PageCrop::jpeg($workspace.'/page', $frame, $workspace.'/figure.jpg');
            $jpeg = (string) file_get_contents($workspace.'/figure.jpg');
        } finally {
            CaptureFiles::forget($workspace);
        }

        // The link carries the frame (?v=), so a moved frame is another address.
        return response($jpeg, 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, max-age=86400', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function moveFigure(Request $request, int $id, int $itemId, int $index): JsonResponse
    {
        $side = ['required', 'numeric', 'between:0,1'];
        $box = $request->validate(['x' => $side, 'y' => $side, 'w' => $side, 'h' => $side]);
        $this->reviews->moveFigure($this->customerId(), $request->user(), $id, $itemId, $index, array_map('floatval', $box));

        return $this->reviewed($request, $id, __('lf.LF_assessment_capture_figure_saved'));
    }

    public function storeQuiz(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'assessment_type' => ['required', 'string', Rule::in(AssessmentQuizService::TYPES)],
        ], [], ['title' => __('lf.LF_assessment_quiz_title')]);
        $result = $this->reviews->createQuiz($this->customerId(), $request->user(), $id, trim($data['title']), $data['assessment_type']);
        $message = trans_choice('lf.LF_assessment_capture_quiz_created', $result['added'], ['count' => $result['added']]);
        if ($result['left'] > 0) {
            $message .= ' '.trans_choice('lf.LF_assessment_capture_quiz_left', $result['left'], ['count' => $result['left']]);
        }
        $request->session()->flash('success', $message);

        return response()->json(['message' => $message, 'redirect' => route($this->area($request).'.assessments.quizzes.show', ['id' => $result['quiz_id']])], 201);
    }

    private function reviewed(Request $request, int $id, ?string $message): JsonResponse
    {
        $customerId = $this->customerId();
        $capture = $this->captures->find($customerId, $request->user(), $id);
        $data = ['capture' => $capture, 'routePrefix' => $this->routePrefix($request)] + $this->reviewData($request, $customerId, $capture);

        return response()->json([
            'message' => $message,
            'items' => view('assessments.captures.partials.'.($capture->task === AssessmentCaptureService::VARIANT ? 'similar' : 'items'), $data)->render(),
            'bar' => view('assessments.captures.partials.bar', $data)->render(),
        ]);
    }

    /** @return array{items: Collection<int, object>, counts: array<string, int>, questionRoute: string, originals: Collection<int, object>, origin: string|null} */
    private function reviewData(Request $request, int $customerId, object $capture): array
    {
        $items = in_array($capture->status, ['review', 'completed'], true) ? $this->captures->items($customerId, (int) $capture->id) : collect();
        $questions = $items->where('item_kind', 'question');
        $saved = $this->reviews->savedStatuses($customerId, $request->user(), $questions->pluck('question_id')->filter()->all());
        foreach ($questions as $question) {
            $question->saved_status = $question->question_id === null ? null : ($saved[$question->question_id] ?? null);
        }

        return [
            'items' => $items,
            'counts' => [
                'total' => $questions->count(),
                'pending' => $questions->where('status', 'pending')->count(),
                'clean' => $questions->where('status', 'pending')->filter(fn (object $question) => $question->flags === [])->count(),
                'flagged' => $questions->where('status', 'pending')->filter(fn (object $question) => $question->flags !== [])->count(),
                'accepted' => $questions->where('status', 'accepted')->count(),
                'ready' => $questions->where('saved_status', 'published')->count(),
                'dismissed' => $questions->where('status', 'dismissed')->count(),
            ],
            'questionRoute' => $this->area($request).'.assessments.questions',
            'originals' => $capture->task === AssessmentCaptureService::VARIANT
                ? $this->originals->load($customerId, $items->pluck('source_question_id')->filter()->unique()->map(fn ($id) => (int) $id)->values()->all()) : collect(),
            'origin' => $this->origin($request, $capture),
        ];
    }

    /** Where a Câu tương tự request was made: the quiz, or the group of the question. */
    private function origin(Request $request, object $capture): ?string
    {
        if ($capture->task !== AssessmentCaptureService::VARIANT) {
            return null;
        }
        $quizId = $capture->options['quiz_id'] ?? null;

        return $quizId !== null
            ? route($this->area($request).'.assessments.quizzes.show', ['id' => $quizId, 'tab' => 'questions'])
            : route($this->area($request).'.assessments.questions.index', ['variant_of' => $capture->options['question_ids'][0]]);
    }

    /** @param  array<string, mixed>  $data */
    private function note(array $data): ?string
    {
        return ($note = trim((string) ($data['note'] ?? ''))) === '' ? null : $note;
    }

    /** @return list<string|null> null: not scanned yet */
    private function pageUrls(object $capture): array
    {
        return array_map(fn (array $page) => $this->files->url((int) $page['media_file_id']), $capture->pages);
    }

    private function rangeRules(): array
    {
        return ['from' => ['nullable', 'integer', 'min:1', 'max:9999'], 'to' => ['nullable', 'integer', 'min:1', 'max:9999', 'gte:from']];
    }

    private function attributeNames(): array
    {
        return [
            'title' => __('lf.LF_assessment_capture_title_label'), 'photos' => __('lf.LF_assessment_capture_photos'), 'photos.*' => __('lf.LF_assessment_capture_photos'),
            'levels' => __('lf.LF_assessment_capture_levels'), 'levels.*' => __('lf.LF_assessment_capture_levels'), 'note' => __('lf.LF_assessment_capture_note'),
            'document' => __('lf.LF_assessment_capture_document'), 'from' => __('lf.LF_assessment_capture_from'), 'to' => __('lf.LF_assessment_capture_to'),
        ];
    }

    private function maxFileKb(): int
    {
        return min(self::MAX_FILE_KB, UploadLimit::effectiveKilobytes());
    }

    private function area(Request $request): string
    {
        return match ($request->user()?->role) {
            'customer_admin' => 'admin',
            'teacher' => 'teacher',
            default => abort(403),
        };
    }

    private function routePrefix(Request $request): string
    {
        return $this->area($request).'.assessments.quizzes.captures';
    }

    private function customerId(): int
    {
        $customerId = TenantContext::customerId();
        abort_if(! $customerId, 404);

        return $customerId;
    }
}
