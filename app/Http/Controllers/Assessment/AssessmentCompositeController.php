<?php

namespace App\Http\Controllers\Assessment;

use App\Http\Controllers\Controller;
use App\Services\Assessment\AssessmentCompositeService as Composites;
use App\Services\Assessment\CompositeScoring;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Bài thi tổ hợp on the quiz page (ADR-0036 D5): its stages (time, choice, converted points) and the component quizzes
 * in each. The page itself and publishing are AssessmentQuizBuilderController's; the service scopes every query.
 */
final class AssessmentCompositeController extends Controller
{
    public function __construct(private readonly Composites $composites) {}

    public function createStage(Request $request, int $id): View
    {
        abort_unless($request->ajax(), 404);
        $this->composites->find($this->customerId(), $request->user(), $id);

        return $this->stageDialog($request, $id, null);
    }

    public function storeStage(Request $request, int $id): JsonResponse
    {
        $this->composites->saveStage($this->customerId(), $request->user(), $id, null, $this->validatedStage($request));

        return response()->json(['message' => __('lf.LF_assessment_composite_stage_created')], 201);
    }

    public function editStage(Request $request, int $id, int $stageId): View
    {
        abort_unless($request->ajax(), 404);
        $customerId = $this->customerId();
        $this->composites->find($customerId, $request->user(), $id);

        return $this->stageDialog($request, $id, $this->composites->stage($customerId, $id, $stageId));
    }

    public function updateStage(Request $request, int $id, int $stageId): JsonResponse
    {
        $this->composites->saveStage($this->customerId(), $request->user(), $id, $stageId, $this->validatedStage($request));

        return response()->json(['message' => __('lf.LF_assessment_composite_stage_updated')]);
    }

    public function destroyStage(Request $request, int $id, int $stageId): JsonResponse
    {
        $this->composites->deleteStage($this->customerId(), $request->user(), $id, $stageId);

        return response()->json(['message' => __('lf.LF_assessment_composite_stage_deleted')]);
    }

    public function moveStage(Request $request, int $id, int $stageId): RedirectResponse
    {
        $up = $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]])['direction'] === 'up';
        $this->composites->moveStage($this->customerId(), $request->user(), $id, $stageId, $up ? -1 : 1);

        return back();
    }

    /** Thêm đề: the quizzes this user may add to the stage. */
    public function pickQuizzes(Request $request, int $id, int $stageId): View
    {
        abort_unless($request->ajax(), 404);
        $customerId = $this->customerId();
        $this->composites->find($customerId, $request->user(), $id);

        $stage = $this->composites->stage($customerId, $id, $stageId);

        return view('assessments.quizzes.composite-picker', [
            'quizId' => $id,
            'stage' => $stage,
            'quizzes' => $this->composites->available($customerId, $request->user(), $id, $stage->stage_mode === 'interview'),
            'routePrefix' => $this->routePrefix($request),
        ]);
    }

    public function addQuizzes(Request $request, int $id, int $stageId): JsonResponse
    {
        $validated = $request->validate([
            'quiz_ids' => ['required', 'array', 'min:1', 'max:'.Composites::MAX_ELECTIVE],
            'quiz_ids.*' => ['integer', 'distinct'],
        ]);
        $added = $this->composites->addItems($this->customerId(), $request->user(), $id, $stageId, array_map('intval', $validated['quiz_ids']));

        return response()->json(['message' => trans_choice('lf.LF_assessment_composite_quizzes_added', $added, ['count' => $added])], 201);
    }

    public function removeItem(Request $request, int $id, int $itemId): JsonResponse
    {
        $this->composites->removeItem($this->customerId(), $request->user(), $id, $itemId);

        return response()->json(['message' => __('lf.LF_assessment_composite_quiz_removed')]);
    }

    private function stageDialog(Request $request, int $quizId, ?object $stage): View
    {
        return view('assessments.quizzes.stage-dialog', [
            'quizId' => $quizId,
            'stage' => $stage,
            'tables' => $this->composites->tables($this->customerId(), $request->user(), $stage ? (int) $stage->id : null),
            'routePrefix' => $this->routePrefix($request),
        ]);
    }

    /** @return array{title: string, duration_minutes: int, break_minutes: int, choose_count: int|null, converted_points: string|null, score_method: string, score_table: string|null, eliminatory_score: string|null, stage_mode: string, interview_due_days: int|null} */
    private function validatedStage(Request $request): array
    {
        // Cách tính điểm (ADR-0036 Amendment 1.20, D5.11). A form without the field still says it by the points it sends.
        if (! $request->filled('score_method')) {
            $request->merge(['score_method' => $request->filled('converted_points') || $request->input('stage_type') === 'elective' ? 'proportional' : 'raw']);
        }
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'duration_minutes' => ['required', 'integer', 'min:1', 'max:'.Composites::MAX_STAGE_MINUTES],
            'break_minutes' => ['nullable', 'integer', 'min:0', 'max:'.Composites::MAX_BREAK_MINUTES],
            // Nói hẹn giờ (ADR-0038 D1): one quiz, no break, a due time in days.
            'stage_type' => ['required', Rule::in(['fixed', 'elective', 'interview'])],
            'interview_due_days' => ['nullable', 'required_if:stage_type,interview', 'integer', 'min:1', 'max:'.Composites::MAX_INTERVIEW_DUE_DAYS],
            'choose_count' => ['nullable', 'required_if:stage_type,elective', 'integer', 'min:1', 'max:'.(Composites::MAX_ELECTIVE - 1)],
            'score_method' => ['required', Rule::in(CompositeScoring::METHODS)],
            'converted_points' => ['nullable', 'required_if:score_method,proportional', 'numeric', 'decimal:0,2', 'gt:0', 'max:999999'],
            'score_table' => ['nullable', 'required_if:score_method,table', 'string', 'max:10000'],
            'eliminatory_score' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:999999'],
        ], [
            // Errors name the fields as the form does, and say which kind of chặng needs one (rà UI 2026-12-03).
            'choose_count.required_if' => __('lf.LF_assessment_composite_stage_error_needs', ['field' => __('lf.LF_assessment_composite_stage_choose'), 'type' => __('lf.LF_assessment_composite_stage_type_elective')]),
            'converted_points.required_if' => __('lf.LF_assessment_composite_stage_error_needs', ['field' => __('lf.LF_assessment_composite_stage_points'), 'type' => __('lf.LF_assessment_composite_score_method_proportional')]),
            'score_table.required_if' => __('lf.LF_assessment_composite_stage_error_needs', ['field' => __('lf.LF_assessment_composite_score_table'), 'type' => __('lf.LF_assessment_composite_score_method_table')]),
            'interview_due_days.required_if' => __('lf.LF_assessment_composite_stage_error_needs', ['field' => __('lf.LF_assessment_composite_interview_due'), 'type' => __('lf.LF_assessment_composite_stage_type_interview')]),
        ], [
            'title' => __('lf.LF_assessment_composite_stage_title'),
            'duration_minutes' => __($request->input('stage_type') === 'interview' ? 'lf.LF_assessment_composite_interview_minutes' : 'lf.LF_assessment_composite_stage_duration'),
            'break_minutes' => __('lf.LF_assessment_composite_stage_break'),
            'stage_type' => __('lf.LF_assessment_composite_stage_type'),
            'interview_due_days' => __('lf.LF_assessment_composite_interview_due'),
            'choose_count' => __('lf.LF_assessment_composite_stage_choose'),
            'converted_points' => __('lf.LF_assessment_composite_stage_points'),
            'score_method' => __('lf.LF_assessment_composite_score_method'),
            'score_table' => __('lf.LF_assessment_composite_score_table'),
            'eliminatory_score' => __('lf.LF_assessment_composite_eliminatory'),
        ]);
        $elective = $validated['stage_type'] === 'elective';
        $interview = $validated['stage_type'] === 'interview';

        return [
            'title' => trim($validated['title']),
            'duration_minutes' => (int) $validated['duration_minutes'],
            'break_minutes' => (int) ($validated['break_minutes'] ?? 0),
            'choose_count' => $elective ? (int) $validated['choose_count'] : null,
            'converted_points' => $validated['score_method'] === 'proportional' ? (string) $validated['converted_points'] : null,
            'score_method' => $validated['score_method'],
            'score_table' => $validated['score_method'] === 'table' ? CompositeScoring::encode(CompositeScoring::parseTable((string) $validated['score_table'])) : null,
            'eliminatory_score' => isset($validated['eliminatory_score']) ? (string) $validated['eliminatory_score'] : null,
            'stage_mode' => $interview ? 'interview' : 'timed',
            'interview_due_days' => $interview ? (int) $validated['interview_due_days'] : null,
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
