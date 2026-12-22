<?php

namespace App\Http\Controllers\Assessment;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Assessment\AssessmentAssignmentService;
use App\Services\Assessment\AssessmentAttemptService as Attempts;
use App\Services\Assessment\AssessmentCompositeService as Composites;
use App\Services\Assessment\AssessmentGradingService as Grading;
use App\Services\Assessment\AssessmentInterviewService as Interviews;
use App\Services\Assessment\AssessmentPaperOrder;
use App\Services\Assessment\AssessmentQuizPublishService;
use App\Services\Assessment\AssessmentQuizService as Quizzes;
use App\Services\MediaService;
use App\Services\TeacherPermissions;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Chặng Nói hẹn giờ in the back office (ADR-0038): the ca of a Bài thi tổ hợp (its quiz page), Lịch hỏi thi and the
 * interview screen of the examiner, and staff booking for a student from the composite's result page.
 */
final class AssessmentInterviewController extends Controller
{
    public function __construct(
        private readonly Interviews $interviews,
        private readonly Composites $composites,
        private readonly Grading $grading,
        private readonly Attempts $attempts,
        private readonly MediaService $media,
    ) {}

    // ---- Ca hỏi thi on the quiz page (D2) --------------------------------------------------------------------------

    public function createSlot(Request $request, int $id): View
    {
        abort_unless($request->ajax(), 404);
        $customerId = $this->customerId();
        $quiz = $this->composites->find($customerId, $request->user(), $id);
        $stage = $this->interviews->interviewStage($customerId, $quiz);
        abort_if(! $stage, 404);

        return $this->slotDialog($request, $id, null, (int) $stage->duration_minutes);
    }

    public function storeSlot(Request $request, int $id): JsonResponse
    {
        $created = $this->interviews->createSlots($this->customerId(), $request->user(), $id, $this->validatedSlot($request, true));

        return response()->json(['message' => trans_choice('lf.LF_assessment_interview_slots_created', $created, ['count' => $created])], 201);
    }

    public function editSlot(Request $request, int $id, int $slotId): View
    {
        abort_unless($request->ajax(), 404);
        $customerId = $this->customerId();
        $this->composites->find($customerId, $request->user(), $id);
        $slot = $this->interviews->slot($customerId, $slotId);
        abort_unless((int) $slot->quiz_id === $id && $slot->status === 'open', 404);

        return $this->slotDialog($request, $id, $slot, (int) ((strtotime((string) $slot->ends_at) - strtotime((string) $slot->starts_at)) / 60));
    }

    public function updateSlot(Request $request, int $id, int $slotId): JsonResponse
    {
        $this->interviews->updateSlot($this->customerId(), $request->user(), $id, $slotId, $this->validatedSlot($request, false));

        return response()->json(['message' => __('lf.LF_assessment_interview_slot_updated')]);
    }

    public function cancelSlot(Request $request, int $id, int $slotId): JsonResponse
    {
        try {
            $count = $this->interviews->cancelSlot($this->customerId(), $request->user(), $id, $slotId);
        } catch (ValidationException $exception) {
            // An interview under way: the row action shows why (409).
            return response()->json(['message' => collect($exception->errors())->flatten()->first()], 409);
        }

        return response()->json(['message' => trans_choice('lf.LF_assessment_interview_slot_cancelled', $count, ['count' => $count])]);
    }

    public function destroySlot(Request $request, int $id, int $slotId): JsonResponse
    {
        try {
            $this->interviews->deleteSlot($this->customerId(), $request->user(), $id, $slotId);
        } catch (ValidationException $exception) {
            // Booked meanwhile: the row action shows why (409).
            return response()->json(['message' => collect($exception->errors())->flatten()->first()], 409);
        }

        return response()->json(['message' => __('lf.LF_assessment_interview_slot_deleted')]);
    }

    // ---- Lịch hỏi thi (D4) -----------------------------------------------------------------------------------------

    public function index(Request $request): View
    {
        $customerId = $this->customerId();
        $user = $this->examiner($request);
        $validated = $request->validate([
            'view' => ['nullable', Rule::in(['today', 'upcoming', 'unrecorded'])],
            'quiz_id' => ['nullable', 'integer'],
            'examiner_id' => ['nullable', 'integer'],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $filters = [
            'view' => $validated['view'] ?? 'today',
            'quiz_id' => isset($validated['quiz_id']) ? (int) $validated['quiz_id'] : null,
            'examiner_id' => isset($validated['examiner_id']) ? (int) $validated['examiner_id'] : null,
            'date' => $validated['date'] ?? null,
        ];

        return view('assessments.interviews.index', [
            'slots' => $this->interviews->schedule($customerId, $user, $filters),
            'filters' => $filters,
            'unrecorded' => $this->interviews->unrecordedCount($customerId, $user),
            // The Chờ chấm tab of the page tabs counts as it does on Kết quả (rà Kết quả 2026-12-09).
            'pendingCount' => app(TeacherPermissions::class)->may($user, 'assessment.authoring', 'assessment.grading')
                ? app(AssessmentResultController::class)->pendingCount($customerId, $user) : 0,
            'quizzes' => $this->interviews->scheduleQuizzes($customerId, $user),
            'examiners' => $user->role === 'customer_admin' ? $this->interviews->examiners($customerId) : collect(),
            'routePrefix' => $this->routePrefix($request),
        ]);
    }

    /** One student of a ca: Bắt đầu hỏi / Vắng, then the questions with their score fields (D4.2). */
    public function show(Request $request, int $bookingId): View
    {
        $customerId = $this->customerId();
        $user = $this->examiner($request);
        $booking = $this->interviews->booking($customerId, $user, $bookingId);
        $child = DB::table(Attempts::TABLE)->where('customer_id', $customerId)->where('attempt_stage_id', $booking->attempt_stage_id)->first();
        $version = $child ? DB::table(Quizzes::VERSIONS_TABLE)->where('customer_id', $customerId)->where('id', $child->quiz_version_id)->first() : null;

        return view('assessments.interviews.show', [
            'booking' => $booking,
            'child' => $child,
            'version' => $version,
            // A stage takes the originals (ADR-0042 D6.3).
            'questions' => $child ? AssessmentPaperOrder::roots($this->attempts->versionQuestions($customerId, (int) $child->quiz_version_id))->values() : collect(),
            'mediaUrls' => $version ? app(AssessmentQuizPublishService::class)->readyMediaIds($customerId, $version)
                ->mapWithKeys(fn (int $id) => [$id => $this->media->generateSignedUrl($id)])->all() : [],
            'started' => now()->gte($booking->starts_at),
            'routePrefix' => $this->routePrefix($request),
        ]);
    }

    public function start(Request $request, int $bookingId): RedirectResponse
    {
        $this->interviews->start($this->customerId(), $this->examiner($request), $bookingId);

        return redirect()->route($this->routePrefix($request).'.show', $bookingId);
    }

    public function complete(Request $request, int $bookingId): RedirectResponse
    {
        $validated = $request->validate([
            'scores' => ['required', 'array', 'max:100'],
            'scores.*.score' => ['nullable', 'numeric', 'decimal:0,2', 'min:0'],
            'scores.*.criteria' => ['nullable', 'array', 'max:50'],
            'scores.*.criteria.*' => ['nullable', 'numeric', 'decimal:0,2', 'min:0'],
            'scores.*.feedback' => ['nullable', 'string', 'max:5000'],
        ]);
        $this->interviews->complete($this->customerId(), $this->examiner($request), $bookingId, $validated['scores']);

        return redirect()->route($this->routePrefix($request).'.index', ['view' => 'today'])->with('success', __('lf.LF_assessment_interview_completed'));
    }

    /** Vắng, from Lịch hỏi thi (a row action: JSON) or the interview screen. */
    public function absent(Request $request, int $bookingId): RedirectResponse|JsonResponse
    {
        try {
            $this->interviews->absent($this->customerId(), $this->examiner($request), $bookingId);
        } catch (ValidationException $exception) {
            if (! $request->expectsJson()) {
                throw $exception;
            }

            return response()->json(['message' => collect($exception->errors())->flatten()->first()], 409);
        }

        // Back to Lịch hỏi thi either way (a row action follows `redirect`), where the message shows.
        $back = route($this->routePrefix($request).'.index', ['view' => 'today']);
        session()->flash('success', __('lf.LF_assessment_interview_marked_absent'));

        return $request->expectsJson() ? response()->json(['redirect' => $back]) : redirect()->to($back);
    }

    // ---- For a student, from the composite's result page (D3.6, D5.3) -----------------------------------------------

    public function bookFor(Request $request, int $id): RedirectResponse
    {
        $validated = $request->validate(['slot_id' => ['required', 'integer', 'min:1']]);
        $this->interviews->book($this->customerId(), $request->user(), $this->managedAttempt($request, $id), (int) $validated['slot_id'], true);

        return back()->with('success', __('lf.LF_assessment_interview_booked_for'));
    }

    public function cancelFor(Request $request, int $id): RedirectResponse
    {
        $this->interviews->cancel($this->customerId(), $request->user(), $this->managedAttempt($request, $id), true);

        return back()->with('success', __('lf.LF_assessment_interview_cancelled_for'));
    }

    public function reopen(Request $request, int $id): RedirectResponse
    {
        $this->interviews->reopen($this->customerId(), $request->user(), $this->managedAttempt($request, $id));

        return back()->with('success', __('lf.LF_assessment_interview_reopened'));
    }

    // ---- Helpers ---------------------------------------------------------------------------------------------------

    /** Admins, and teachers who give tests or are the examiner of a ca. */
    private function examiner(Request $request): User
    {
        $user = $request->user();
        abort_unless($user->role === 'customer_admin' || app(TeacherPermissions::class)->may($user, 'assessment.authoring')
            || Interviews::isExaminer($this->customerId(), (int) $user->id), 403, __('lf.LF_teacher_permission_denied'));

        return $user;
    }

    /** A composite attempt the user reaches, of an exam they manage: admins, and the teacher who made it (D3.6). */
    private function managedAttempt(Request $request, int $id): object
    {
        $customerId = $this->customerId();
        $user = $request->user();
        $attempt = $this->grading->find($customerId, $user, $id);
        abort_unless($user->role === 'customer_admin' || (int) $attempt->quiz_created_by === (int) $user->id, 403);

        return $attempt;
    }

    private function slotDialog(Request $request, int $quizId, ?object $slot, int $length): View
    {
        return view('assessments.interviews.slot-dialog', [
            'quizId' => $quizId,
            'slot' => $slot,
            'length' => $length,
            'booked' => $slot ? DB::table(Interviews::BOOKINGS_TABLE)->where('customer_id', $this->customerId())
                ->where('slot_id', $slot->id)->where('status', 'booked')->count() : 0,
            'examiners' => $this->interviews->examiners($this->customerId()),
            'routePrefix' => $this->quizRoutePrefix($request),
        ]);
    }

    /** @return array<string, mixed> */
    private function validatedSlot(Request $request, bool $create): array
    {
        $validated = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'before:'.AssessmentAssignmentService::DATES_BEFORE],
            'from' => ['required', 'date_format:H:i'],
            'to' => [$create ? 'nullable' : 'prohibited', 'date_format:H:i'],
            'length' => ['required', 'integer', 'min:5', 'max:'.Composites::MAX_INTERVIEW_MINUTES],
            'examiner_id' => ['required', 'integer'],
            'capacity' => ['required', 'integer', 'min:1', 'max:'.Interviews::MAX_CAPACITY],
            'place_type' => ['required', Rule::in(['center', 'online'])],
            'place' => ['nullable', 'required_if:place_type,center', 'string', 'max:255'],
            'meeting_url' => ['nullable', 'required_if:place_type,online', 'url:https', 'max:500'],
            'note' => ['nullable', 'string', 'max:500'],
        ], ['date.before' => __('lf.LF_assessment_assignment_error_year')]);

        return [
            'date' => $validated['date'],
            'from' => $validated['from'],
            'to' => $validated['to'] ?? null,
            'length' => (int) $validated['length'],
            'examiner_id' => (int) $validated['examiner_id'],
            'capacity' => (int) $validated['capacity'],
            'place_type' => $validated['place_type'],
            'place' => filled($validated['place'] ?? null) ? trim($validated['place']) : null,
            'meeting_url' => filled($validated['meeting_url'] ?? null) ? trim($validated['meeting_url']) : null,
            'note' => filled($validated['note'] ?? null) ? trim($validated['note']) : null,
        ];
    }

    private function routePrefix(Request $request): string
    {
        return match ($request->user()?->role) {
            'customer_admin' => 'admin.assessments.interviews',
            'teacher' => 'teacher.assessments.interviews',
            default => abort(403),
        };
    }

    private function quizRoutePrefix(Request $request): string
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
