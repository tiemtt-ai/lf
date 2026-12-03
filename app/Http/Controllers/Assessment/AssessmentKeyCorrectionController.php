<?php

namespace App\Http\Controllers\Assessment;

use App\Http\Controllers\Controller;
use App\Services\Assessment\AssessmentKeyCorrectionService as Corrections;
use App\Services\Assessment\AssessmentMarkup;
use App\Services\Assessment\QuestionTypes\QuestionTypes;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Sửa đáp án sau khi đã thi (ADR-0036 Amendment 1.8, D9.6): the popup on a frozen question (from Thống kê or an
 * attempt's page) and saving it. An admin corrects any quiz of the tenant, a teacher only quizzes they created; the
 * service answers 404 to anyone else.
 */
final class AssessmentKeyCorrectionController extends Controller
{
    /** Seconds a save spends grading attempts again; the rest is finished by assessment:apply-key-corrections. */
    private const APPLY_SECONDS = 20;

    public function __construct(private readonly Corrections $corrections) {}

    public function edit(Request $request, int $versionQuestionId): View
    {
        abort_unless($request->ajax(), 404);
        $customerId = $this->customerId();
        $question = $this->corrections->question($customerId, $request->user(), $versionQuestionId);
        $snapshot = json_decode((string) $question->question_snapshot, true) ?: [];
        $type = QuestionTypes::get($question->question_type);

        return view('assessments.results.corrections.dialog', [
            'question' => $question,
            'prompt' => AssessmentMarkup::plain((string) ($snapshot['prompt'] ?? ''), $snapshot['content_format'] ?? null, $question->question_type === 'fill_blank'),
            'format' => $snapshot['content_format'] ?? 'plain',
            'options' => json_decode((string) $question->options_snapshot, true) ?: [],
            'correct' => json_decode((string) $question->correct_answer_snapshot, true) ?: [],
            'keyView' => $type->keyCorrectionView($question),
            'fullCredit' => Corrections::fullCredit($question),
            'history' => $this->corrections->history($customerId, $versionQuestionId),
            'reach' => $this->corrections->reach($customerId, $question),
            'routePrefix' => $this->routePrefix($request),
        ]);
    }

    public function store(Request $request, int $versionQuestionId): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'correction_type' => ['required', 'string', Rule::in(Corrections::TYPES)],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'option_keys' => ['nullable', 'array', 'max:20'],
            'option_keys.*' => ['integer'],
            'statements' => ['nullable', 'array', 'max:6'],
            'statements.*' => ['string', Rule::in(['true', 'false'])],
            'extra_answers' => ['nullable', 'string', 'max:12000'],
            'blanks' => ['nullable', 'array', 'max:20'],
            'blanks.*.key' => ['nullable', 'integer'],
            'blanks.*.extra' => ['nullable', 'string', 'max:12000'],
        ]);
        $customerId = $this->customerId();
        $correction = $this->corrections->create($customerId, $request->user(), $versionQuestionId, $validated['correction_type'],
            $validated, trim($validated['reason']));
        $done = $this->corrections->apply($customerId, (int) $correction->id, self::APPLY_SECONDS);
        $correction = $this->corrections->history($customerId, $versionQuestionId)->firstWhere('id', $correction->id);
        $message = $done
            ? trans_choice('lf.LF_assessment_correction_done', (int) $correction->changed_count, ['count' => (int) $correction->changed_count])
            : __('lf.LF_assessment_correction_running');

        if (! $request->expectsJson()) {
            return back()->with('success', $message);
        }
        // The page it was opened from (Bài làm, Thống kê) shows the scores graded again: it is loaded anew, the message
        // flashed to it.
        $request->session()->flash('success', $message);

        return response()->json(['message' => $message, 'id' => (int) $correction->id, 'redirect' => url()->previous()], 201);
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
