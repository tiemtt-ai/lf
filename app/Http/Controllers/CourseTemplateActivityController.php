<?php

namespace App\Http\Controllers;

use App\Services\Assessment\AssessmentQuizService;
use App\Services\CourseActivityMediaPresenter;
use App\Services\DocumentProcessRunner;
use App\Services\MediaProcessingOrchestrator;
use App\Services\MediaService;
use App\Services\MediaShareService;
use App\Services\TrustedVideoUrlService;
use App\Services\VideoSttQualification;
use App\Support\CourseTemplateEditable;
use App\Support\CourseTemplateWorkingRevision;
use App\Support\CourseType;
use App\Support\ExternalLinkUrl;
use App\Support\LessonType;
use App\Support\TenantContext;
use App\Support\UploadLimit;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

class CourseTemplateActivityController extends Controller
{
    private const LEARNING_PHASES = [
        'anytime',
        'before_session',
        'during_session',
        'after_session',
    ];

    private const ACTIVITY_TYPES = [
        'video',
        'embedded_video',
        'audio',
        'document',
        'quiz',
        'live_class',
        'external_link',
    ];

    private const MANUAL_DURATION_TYPES = [
    ];

    private const AUTO_MEDIA_DURATION_TYPES = [
        'video',
        'audio',
    ];

    public function __construct(
        private readonly MediaService $mediaService,
        private readonly MediaProcessingOrchestrator $processingOrchestrator,
        private readonly CourseActivityMediaPresenter $activityMediaPresenter,
        private readonly TrustedVideoUrlService $trustedVideoUrls,
        private readonly VideoSttQualification $videoSttQualification,
    ) {}

    public function initializeTranscriptionDirect(Request $request, int $templateId, int $lessonId, int $activityId)
    {
        return $this->initializeTranscriptionForActivity($request, $templateId, $lessonId, $activityId, null);
    }

    public function initializeTranscription(Request $request, int $templateId, int $sectionId, int $lessonId, int $activityId)
    {
        return $this->initializeTranscriptionForActivity($request, $templateId, $lessonId, $activityId, $sectionId);
    }

    private function initializeTranscriptionForActivity(
        Request $request,
        int $templateId,
        int $lessonId,
        int $activityId,
        ?int $sectionId,
    ) {
        $customerId = $this->customerId();
        $this->findHierarchy($customerId, $templateId, $sectionId, $lessonId);
        $activity = $this->findActivity($customerId, $templateId, $lessonId, $activityId);
        abort_unless($activity->activity_type === 'audio', 404);

        $validated = $request->validate([
            'processing_locale' => ['nullable', 'string', Rule::in((array) config('media.processing.speech_to_text.locales', []))],
            'processing_locales' => [Rule::requiredIf(fn () => ! $request->filled('processing_locale')), 'nullable', 'array', 'min:1', 'max:3'],
            'processing_locales.*' => ['string', 'distinct:strict', Rule::in((array) config('media.processing.speech_to_text.locales', []))],
        ]);
        $locales = $validated['processing_locales'] ?? [$validated['processing_locale']];
        try {
            // An archived Template is read-only: no new processing job for its activities.
            DB::transaction(function () use ($customerId, $templateId, $activityId, $locales, $request): void {
                $this->lockTemplate($customerId, $templateId);
                $this->processingOrchestrator->initializeLegacySpeechToText(
                    $customerId,
                    $activityId,
                    $locales,
                    (int) $request->user()->id,
                );
            });
        } catch (InvalidArgumentException $exception) {
            $message = __('lf.LF_course_template_activity_stt_initialize_ineligible');

            return back()->withErrors(['processing_locales' => $message, 'processing_locale' => $message]);
        }

        return redirect()->to(
            route($this->templateRoutePrefix($request).'.edit', $templateId)
            ."?tab=structure#course-template-lesson-{$lessonId}-activities"
        )->with('success', __('lf.LF_course_template_activity_stt_initialized'));
    }

    public function requestBoardPreviewDirect(Request $request, int $templateId, int $lessonId, int $activityId)
    {
        return $this->requestBoardPreviewForActivity($request, $templateId, $lessonId, $activityId, null);
    }

    public function requestBoardPreview(Request $request, int $templateId, int $sectionId, int $lessonId, int $activityId)
    {
        return $this->requestBoardPreviewForActivity($request, $templateId, $lessonId, $activityId, $sectionId);
    }

    /** "Convert to PDF (again)" for the board PDF of an Office document. */
    private function requestBoardPreviewForActivity(Request $request, int $templateId, int $lessonId, int $activityId, ?int $sectionId)
    {
        $customerId = $this->customerId();
        $this->findHierarchy($customerId, $templateId, $sectionId, $lessonId);
        $activity = $this->findActivity($customerId, $templateId, $lessonId, $activityId);
        abort_unless($activity->activity_type === 'document', 404);
        $media = $this->mediaService->getOwnerMedia('course_activity', $activityId, 'document')->first();
        abort_unless($media && $media->status === 'ready', 404);

        try {
            // An archived Template is read-only: no new processing job for its activities.
            DB::transaction(function () use ($customerId, $templateId, $media, $request): void {
                $this->lockTemplate($customerId, $templateId);
                $this->processingOrchestrator->requestBoardPreview($customerId, (int) $media->id, (int) $request->user()->id);
            });
        } catch (InvalidArgumentException) {
            return back()->withErrors(['board_preview' => __('lf.LF_course_template_activity_board_preview_request_failed')]);
        }

        return redirect()->to(
            route($this->templateRoutePrefix($request).'.edit', $templateId)
            ."?tab=structure#course-template-lesson-{$lessonId}-activities"
        )->with('success', __('lf.LF_course_template_activity_board_preview_requested'));
    }

    public function index(
        Request $request,
        int $templateId,
        int $sectionId,
        int $lessonId
    ) {
        return $this->indexForLesson(
            $request,
            $templateId,
            $lessonId,
            $sectionId
        );
    }

    public function indexDirect(
        Request $request,
        int $templateId,
        int $lessonId
    ) {
        return $this->indexForLesson($request, $templateId, $lessonId, null);
    }

    public function create(
        Request $request,
        int $templateId,
        int $sectionId,
        int $lessonId
    ): View {
        return $this->createView(
            $request,
            $templateId,
            $lessonId,
            $sectionId
        );
    }

    public function createDirect(
        Request $request,
        int $templateId,
        int $lessonId
    ): View {
        return $this->createView($request, $templateId, $lessonId, null);
    }

    public function store(
        Request $request,
        int $templateId,
        int $sectionId,
        int $lessonId
    ) {
        return $this->storeActivity(
            $request,
            $templateId,
            $lessonId,
            $sectionId
        );
    }

    public function storeDirect(
        Request $request,
        int $templateId,
        int $lessonId
    ) {
        return $this->storeActivity($request, $templateId, $lessonId, null);
    }

    public function edit(
        Request $request,
        int $templateId,
        int $sectionId,
        int $lessonId,
        int $activityId
    ): View {
        return $this->editView(
            $request,
            $templateId,
            $lessonId,
            $activityId,
            $sectionId
        );
    }

    public function show(
        Request $request,
        int $templateId,
        int $sectionId,
        int $lessonId,
        int $activityId
    ): View {
        return $this->showView(
            $request,
            $templateId,
            $lessonId,
            $activityId,
            $sectionId
        );
    }

    public function showDirect(
        Request $request,
        int $templateId,
        int $lessonId,
        int $activityId
    ): View {
        return $this->showView(
            $request,
            $templateId,
            $lessonId,
            $activityId,
            null
        );
    }

    public function editDirect(
        Request $request,
        int $templateId,
        int $lessonId,
        int $activityId
    ): View {
        return $this->editView(
            $request,
            $templateId,
            $lessonId,
            $activityId,
            null
        );
    }

    public function update(
        Request $request,
        int $templateId,
        int $sectionId,
        int $lessonId,
        int $activityId
    ) {
        return $this->updateActivity(
            $request,
            $templateId,
            $lessonId,
            $activityId,
            $sectionId
        );
    }

    public function updateDirect(
        Request $request,
        int $templateId,
        int $lessonId,
        int $activityId
    ) {
        return $this->updateActivity(
            $request,
            $templateId,
            $lessonId,
            $activityId,
            null
        );
    }

    public function destroy(
        Request $request,
        int $templateId,
        int $sectionId,
        int $lessonId,
        int $activityId
    ) {
        return $this->destroyActivity(
            $request,
            $templateId,
            $lessonId,
            $activityId,
            $sectionId
        );
    }

    public function destroyDirect(
        Request $request,
        int $templateId,
        int $lessonId,
        int $activityId
    ) {
        return $this->destroyActivity(
            $request,
            $templateId,
            $lessonId,
            $activityId,
            null
        );
    }

    public function reorder(
        Request $request,
        int $templateId,
        int $sectionId,
        int $lessonId
    ): JsonResponse {
        return $this->reorderActivities($request, $templateId, $lessonId, $sectionId);
    }

    public function reorderDirect(
        Request $request,
        int $templateId,
        int $lessonId
    ): JsonResponse {
        return $this->reorderActivities($request, $templateId, $lessonId, null);
    }

    /**
     * The order of an Activity is display order only: an Activity prerequisite need not precede its dependent.
     */
    private function reorderActivities(
        Request $request,
        int $templateId,
        int $lessonId,
        ?int $sectionId
    ): JsonResponse {
        abort_unless($request->expectsJson(), 404);

        $customerId = $this->customerId();
        $this->findHierarchy($customerId, $templateId, $sectionId, $lessonId);

        $validated = $request->validate([
            'activity_ids' => ['required', 'array', 'min:1'],
            'activity_ids.*' => ['required', 'integer', 'distinct'],
        ]);
        $activityIds = array_map('intval', array_values($validated['activity_ids']));

        $applied = DB::transaction(function () use ($customerId, $templateId, $lessonId, $activityIds): bool {
            $this->lockTemplate($customerId, $templateId);

            $group = fn () => DB::table('core_course_template_activities')
                ->where('customer_id', $customerId)
                ->where('template_id', $templateId)
                ->where('template_lesson_id', $lessonId);
            $currentOrders = $group()->pluck('sort_order', 'id');

            if ($currentOrders->keys()->map(fn ($id): int => (int) $id)->sort()->values()->all()
                !== collect($activityIds)->sort()->values()->all()) {
                return false;
            }
            CourseTemplateWorkingRevision::bump($customerId, $templateId);

            $now = now();

            foreach ($activityIds as $index => $activityId) {
                if ((int) $currentOrders[$activityId] !== $index + 1) {
                    $group()->where('id', $activityId)->update([
                        'sort_order' => $index + 1,
                        'updated_at' => $now,
                    ]);
                }
            }

            return true;
        });

        if (! $applied) {
            return response()->json([
                'message' => __('lf.LF_course_template_activity_reorder_stale'),
            ], 409);
        }

        return response()->json([
            'message' => __('lf.LF_course_template_activity_reorder_saved'),
        ]);
    }

    private function indexForLesson(
        Request $request,
        int $templateId,
        int $lessonId,
        ?int $sectionId
    ) {
        $customerId = $this->customerId();
        $this->findHierarchy(
            $customerId,
            $templateId,
            $sectionId,
            $lessonId
        );

        return redirect()->to(
            route($this->templateRoutePrefix($request).'.edit', $templateId)
            ."?tab=structure#course-template-lesson-{$lessonId}-activities"
        );
    }

    private function createView(
        Request $request,
        int $templateId,
        int $lessonId,
        ?int $sectionId
    ): View {
        abort_unless($request->ajax(), 404);

        $customerId = $this->customerId();
        [$template, $section, $lesson] = $this->findHierarchy(
            $customerId,
            $templateId,
            $sectionId,
            $lessonId
        );

        return view('course-template-activities.dialog', [
            'template' => $template,
            'section' => $section,
            'lesson' => $lesson,
            'prerequisiteActivities' => $this->prerequisiteActivities(
                $customerId,
                $templateId,
                $lessonId
            ),
            'requiredFields' => $this->requiredFields(
                $customerId,
                $templateId
            ),
            'activityTypes' => self::ACTIVITY_TYPES,
            'manualDurationTypes' => self::MANUAL_DURATION_TYPES,
            'activityMedia' => collect(),
            'routePrefix' => $this->routePrefix($request, $sectionId),
            'templateRoutePrefix' => $this->templateRoutePrefix($request),
            'videoSttQualification' => $this->videoSttQualification->status(),
            'presetPhase' => in_array($request->query('phase'), ['anytime', 'before_session', 'during_session', 'after_session'], true)
                ? $request->query('phase')
                : null,
        ]);
    }

    private function storeActivity(
        Request $request,
        int $templateId,
        int $lessonId,
        ?int $sectionId
    ) {
        $customerId = $this->customerId();
        $this->findHierarchy(
            $customerId,
            $templateId,
            $sectionId,
            $lessonId
        );
        $validated = $this->validatedData(
            $request,
            $customerId,
            $templateId,
            null,
            $lessonId
        );
        $activityId = DB::transaction(function () use (
            $request,
            $validated,
            $customerId,
            $templateId,
            $lessonId
        ): int {
            $template = $this->lockTemplate($customerId, $templateId);
            $lesson = DB::table('core_course_template_lessons')
                ->where('customer_id', $customerId)
                ->where('template_id', $templateId)
                ->where('id', $lessonId)
                ->lockForUpdate()
                ->first();

            abort_if(! $lesson, 404);
            // The course type and the lesson type may have changed since validation: the locked rows decide.
            $validated = $this->fitClassActivity($validated, $template->course_type ?? null, $lesson->lesson_type ?? null);
            $keepsEstimate = ! CourseType::isClassBased($template->course_type ?? null);
            $this->assertSingleLiveClass($validated, $customerId, $templateId, $lessonId, null);

            $validated['sort_order'] ??= $this->nextSortOrder(
                $customerId,
                $templateId,
                $lessonId
            );
            $now = now();

            $activityId = DB::table(
                'core_course_template_activities'
            )->insertGetId($this->activityValues($validated, [
                'customer_id' => $customerId,
                'template_id' => $templateId,
                'template_lesson_id' => $lessonId,
                'created_by' => $request->user()?->id,
                'created_at' => $now,
                'updated_at' => $now,
            ], null, $keepsEstimate));
            $this->detachInactiveMedia($activityId, $validated['activity_type'], $request);
            $uploadedMedia = $this->attachUploadedMedia($request, $activityId)
                ?? $this->attachLibraryMedia($request, $activityId, $validated['activity_type']);
            $this->synchronizeUploadedMediaDuration(
                $activityId,
                $validated['activity_type'],
                $uploadedMedia,
                $keepsEstimate,
                isset($validated['estimated_duration_minutes'])
            );
            $this->recalculateLessonDuration($customerId, $templateId, $lessonId);
            CourseTemplateWorkingRevision::bump($customerId, $templateId);

            return $activityId;
        });

        return $this->savedResponse(
            $request,
            'lf.LF_course_template_activity_common_created',
            route($this->templateRoutePrefix($request).'.edit', $templateId)
                ."?tab=structure#course-template-lesson-{$lessonId}-activities",
            201,
            fn () => redirect()->to(
                route($this->templateRoutePrefix($request).'.edit', $templateId)
                    ."?tab=structure#course-template-lesson-{$lessonId}-activities"
            )
        );
    }

    private function editView(
        Request $request,
        int $templateId,
        int $lessonId,
        int $activityId,
        ?int $sectionId
    ): View {
        abort_unless($request->ajax(), 404);

        $customerId = $this->customerId();
        [$template, $section, $lesson] = $this->findHierarchy(
            $customerId,
            $templateId,
            $sectionId,
            $lessonId
        );
        $activity = $this->findActivity(
            $customerId,
            $templateId,
            $lessonId,
            $activityId
        );
        $currentMedia = $this->activityMediaPresenter->present($customerId, $activity);

        if ($currentMedia['state'] === 'available') {
            $currentMedia['preview_url'] = route(
                $this->templateRoutePrefix($request).'.activities.media.preview',
                [$templateId, $activityId, $activity->activity_type, $currentMedia['media']->id]
            );
        }

        return view('course-template-activities.dialog', [
            'template' => $template,
            'section' => $section,
            'lesson' => $lesson,
            'activity' => $activity,
            'activityQuiz' => $this->quizSummary($customerId, $activity->assessment_quiz_id ?? null),
            'prerequisiteActivities' => $this->prerequisiteActivities(
                $customerId,
                $templateId,
                $lessonId,
                $activityId
            ),
            'requiredFields' => $this->requiredFields(
                $customerId,
                $templateId,
                $activityId
            ),
            'activityTypes' => self::ACTIVITY_TYPES,
            'manualDurationTypes' => self::MANUAL_DURATION_TYPES,
            'currentActivityMedia' => $currentMedia,
            'routePrefix' => $this->routePrefix($request, $sectionId),
            'templateRoutePrefix' => $this->templateRoutePrefix($request),
            'videoSttQualification' => $this->videoSttQualification->status(),
        ]);
    }

    private function showView(
        Request $request,
        int $templateId,
        int $lessonId,
        int $activityId,
        ?int $sectionId
    ): View {
        abort_unless($request->ajax(), 404);

        $customerId = $this->customerId();
        [$template, $section, $lesson] = $this->findHierarchy(
            $customerId,
            $templateId,
            $sectionId,
            $lessonId
        );
        $activity = $this->findActivity(
            $customerId,
            $templateId,
            $lessonId,
            $activityId
        );

        return view('course-template-activities.view-dialog', [
            'template' => $template,
            'section' => $section,
            'lesson' => $lesson,
            'activity' => $activity,
            'activityQuiz' => $this->quizSummary($customerId, $activity->assessment_quiz_id ?? null),
            'externalUrl' => $this->safeExternalUrl(
                $activity->external_video_url ?? $activity->external_link_url ?? $activity->live_class_url
            ),
            'activityMedia' => $this->ownerMedia(
                'course_activity',
                $activityId
            ),
            'routePrefix' => $this->routePrefix($request, $sectionId),
            'templateRoutePrefix' => $this->templateRoutePrefix($request),
        ]);
    }

    private function safeExternalUrl(?string $url): ?string
    {
        if (! $url || ! filter_var($url, FILTER_VALIDATE_URL)) {
            return null;
        }

        return in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true)
            ? $url
            : null;
    }

    private function updateActivity(
        Request $request,
        int $templateId,
        int $lessonId,
        int $activityId,
        ?int $sectionId
    ) {
        $customerId = $this->customerId();
        $this->findHierarchy(
            $customerId,
            $templateId,
            $sectionId,
            $lessonId
        );
        $activity = $this->findActivity(
            $customerId,
            $templateId,
            $lessonId,
            $activityId
        );
        $validated = $this->validatedData(
            $request,
            $customerId,
            $templateId,
            $activityId,
            $lessonId
        );

        DB::transaction(function () use ($request, $customerId, $templateId, $lessonId, $activityId, $validated, $activity): void {
            $courseType = $this->lockTemplate($customerId, $templateId)->course_type ?? null;
            // The course type and the lesson type may have changed since validation: the locked rows decide.
            $validated = $this->fitClassActivity($validated, $courseType, DB::table('core_course_template_lessons')
                ->where('customer_id', $customerId)->where('template_id', $templateId)->where('id', $lessonId)
                ->value('lesson_type'));
            $keepsEstimate = ! CourseType::isClassBased($courseType);
            CourseTemplateWorkingRevision::bump($customerId, $templateId);
            $this->assertSingleLiveClass($validated, $customerId, $templateId, $lessonId, $activityId);
            DB::table('core_course_template_activities')
                ->where('customer_id', $customerId)
                ->where('template_id', $templateId)
                ->where('template_lesson_id', $lessonId)
                ->where('id', $activityId)
                ->update($this->activityValues(
                    $validated,
                    ['updated_at' => now()],
                    $activity,
                    $keepsEstimate
                ));
            $this->detachInactiveMedia($activityId, $validated['activity_type'], $request);
            $uploadedMedia = $this->attachUploadedMedia($request, $activityId)
                ?? $this->attachLibraryMedia($request, $activityId, $validated['activity_type']);
            $this->synchronizeUploadedMediaDuration(
                $activityId,
                $validated['activity_type'],
                $uploadedMedia,
                $keepsEstimate,
                isset($validated['estimated_duration_minutes'])
            );
            $this->recalculateLessonDuration($customerId, $templateId, $lessonId);
        });

        return $this->savedResponse(
            $request,
            'lf.LF_course_template_activity_common_updated',
            route($this->templateRoutePrefix($request).'.edit', $templateId)
                ."?tab=structure#course-template-lesson-{$lessonId}-activities",
            200,
            fn () => redirect()->route(
                $this->routePrefix($request, $sectionId).'.edit',
                $this->activityRouteParameters($templateId, $lessonId, $activityId, $sectionId)
            )
        );
    }

    private function destroyActivity(
        Request $request,
        int $templateId,
        int $lessonId,
        int $activityId,
        ?int $sectionId
    ) {
        $customerId = $this->customerId();
        $this->findHierarchy(
            $customerId,
            $templateId,
            $sectionId,
            $lessonId
        );
        $this->findActivity(
            $customerId,
            $templateId,
            $lessonId,
            $activityId
        );

        if (
            DB::table('core_course_template_activities')
                ->where('customer_id', $customerId)
                ->where('template_id', $templateId)
                ->where('unlock_after_activity_id', $activityId)
                ->exists()
        ) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => __('lf.LF_course_template_activity_delete_blocked_unlock'),
                ], 409);
            }

            return back()->withErrors([
                'activity' => __(
                    'lf.LF_course_template_activity_common_delete_blocked'
                ),
            ]);
        }

        DB::transaction(function () use ($customerId, $templateId, $lessonId, $activityId): void {
            $this->lockTemplate($customerId, $templateId);
            CourseTemplateWorkingRevision::bump($customerId, $templateId);
            $usages = DB::table('media_file_usages')
                ->where('customer_id', $customerId)
                ->where('owner_type', 'course_activity')
                ->where('owner_id', $activityId)
                ->where('status', 'active')
                ->get(['media_file_id', 'usage_type']);

            foreach ($usages as $usage) {
                $this->mediaService->detachUsage(
                    (int) $usage->media_file_id,
                    'course_activity',
                    $activityId,
                    (string) $usage->usage_type
                );
            }

            DB::table('core_course_template_activities')
                ->where('customer_id', $customerId)
                ->where('template_id', $templateId)
                ->where('template_lesson_id', $lessonId)
                ->where('id', $activityId)
                ->delete();
            $this->recalculateLessonDuration($customerId, $templateId, $lessonId);
        });

        $structureUrl = route(
            $this->templateRoutePrefix($request).'.edit',
            $templateId
        )."?tab=structure#course-template-lesson-{$lessonId}-activities";

        if ($request->expectsJson()) {
            $request->session()->flash('success', __('lf.LF_course_template_activity_common_deleted'));

            return response()->json([
                'message' => __('lf.LF_course_template_activity_common_deleted'),
                'redirect' => $structureUrl,
            ]);
        }

        return redirect()
            ->to($structureUrl)
            ->with('success', __('lf.LF_course_template_activity_common_deleted'));
    }

    private function lockTemplate(int $customerId, int $templateId): object
    {
        return CourseTemplateEditable::lock($customerId, $templateId);
    }

    private function validatedData(
        Request $request,
        int $customerId,
        int $templateId,
        ?int $activityId = null,
        ?int $lessonId = null
    ): array {
        // ADR-0022: the Template course type bounds which learning availability an Activity may declare.
        $courseType = (string) DB::table('core_course_templates')
            ->where('customer_id', $customerId)->where('id', $templateId)->value('course_type');
        $lessonType = $lessonId === null ? null : DB::table('core_course_template_lessons')
            ->where('customer_id', $customerId)->where('template_id', $templateId)->where('id', $lessonId)->value('lesson_type');
        $validator = Validator::make(
            $this->validationInput($request, $courseType, $lessonType),
            $this->validationRules($customerId, $templateId, $activityId, $lessonId, $courseType),
            [
                // "By session" with no phase checked sends no phase at all.
                'learning_phases.required' => __('lf.LF_course_template_activity_learning_phases_required'),
                'learning_phases.min' => __('lf.LF_course_template_activity_learning_phases_required'),
            ],
            [
                'activity_type' => __(
                    'lf.LF_course_template_activity_common_type'
                ),
            ]
        );

        $validator->after(function ($validator) use ($request, $courseType, $lessonType, $customerId, $templateId, $activityId, $lessonId): void {
            // The normalized input: a live class without a declaration already defaults to during the session.
            $phases = $validator->getData()['learning_phases'] ?? [];

            // ADR-0022 Amendment 1.3: a led session holds one live class and every other Activity in exactly one
            // phase; a self-study session has no live class and no phases (its Activities are stored as anytime).
            if (CourseType::isClassBased($courseType) && is_array($phases)) {
                if (! LessonType::isLed($lessonType)) {
                    if ($request->input('activity_type') === 'live_class') {
                        $validator->errors()->add('activity_type', __('lf.LF_course_template_activity_self_study_live_class'));

                        return;
                    }
                } elseif ($request->input('activity_type') !== 'live_class'
                    && (count(array_unique($phases)) !== 1 || ! in_array(reset($phases), CourseType::SESSION_PHASES, true))) {
                    $validator->errors()->add('learning_phases', __('lf.LF_course_template_activity_class_phase_one'));

                    return;
                }
            }

            if ($request->input('activity_type') === 'live_class' && ! CourseType::allowsLiveClass($courseType)) {
                $validator->errors()->add('activity_type', __('lf.LF_course_type_live_class_not_allowed'));
            }
            if ($request->input('activity_type') === 'live_class' && $lessonId !== null
                && $this->lessonHasOtherLiveClass($customerId, $templateId, $lessonId, $activityId)) {
                $validator->errors()->add('activity_type', __('lf.LF_course_template_activity_live_class_one_per_lesson'));
            }
            if (is_array($phases) && array_diff($phases, CourseType::allowedPhases($courseType)) !== []) {
                $validator->errors()->add('learning_phases', __('lf.LF_course_type_phases_not_allowed_'.CourseType::normalize($courseType)));

                return;
            }

            if (is_array($phases)
                && in_array('anytime', $phases, true)
                && count($phases) > 1) {
                $validator->errors()->add(
                    'learning_phases',
                    __('lf.LF_course_template_activity_learning_availability_anytime_exclusive')
                );
            }

            // A live class is scheduled with the session, so it cannot be "anytime".
            if ($request->input('activity_type') === 'live_class'
                && is_array($phases)
                && in_array('anytime', $phases, true)) {
                $validator->errors()->add(
                    'learning_phases',
                    __('lf.LF_course_template_activity_learning_availability_live_class_not_anytime')
                );
            } elseif ($request->input('activity_type') === 'live_class'
                && is_array($phases)
                && array_values(array_unique($phases)) !== ['during_session']) {
                // It is taught during the session and nowhere else (LF-Core-Course § Amendment 2026-11-17).
                $validator->errors()->add(
                    'learning_phases',
                    __('lf.LF_course_template_activity_learning_availability_live_class_during_only')
                );
            }
        });

        if ($activityId !== null) {
            $validator->after(function ($validator) use (
                $request,
                $customerId,
                $templateId,
                $activityId
            ): void {
                $prerequisiteId = $request->integer(
                    'unlock_after_activity_id'
                );

                if (
                    $prerequisiteId !== 0
                    && (
                        $prerequisiteId === $activityId
                        || $this->dependencyWouldCycle(
                            $customerId,
                            $templateId,
                            $activityId,
                            $prerequisiteId
                        )
                    )
                ) {
                    $validator->errors()->add(
                        'unlock_after_activity_id',
                        __('lf.LF_course_template_activity_common_invalid_prerequisite')
                    );
                }
            });
        }

        return $validator->validate();
    }

    private function validationInput(Request $request, string $courseType, ?string $lessonType = null): array
    {
        $fields = [
            'title',
            'description',
            'sort_order',
            'activity_type',
            'external_video_url',
            'external_link_url',
            'assessment_quiz_id',
            'duration_seconds',
            'estimated_duration_minutes',
            'learning_phases',
            'learning_phases_present',
            'is_required',
            'counts_for_attendance',
            'completion_rule',
            'completion_threshold',
            'is_preview',
            'unlock_rule',
            'unlock_after_activity_id',
            'processing_locale',
            'processing_locales',
            'structured_extraction',
            'speech_to_text',
            'video_speech_to_text',
        ];

        $input = array_intersect_key(
            $request->request->all(),
            array_flip($fields)
        );
        // Without a declaration an Activity defaults to anytime; a live class, which cannot be anytime, to during the session.
        // A self-paced course is always anytime.
        $input['learning_phases'] = match (true) {
            $courseType === CourseType::SELF_PACED => $input['learning_phases'] ?? ['anytime'],
            default => $input['learning_phases']
                ?? ($request->boolean('learning_phases_present')
                    ? []
                    : [($input['activity_type'] ?? null) === 'live_class' ? 'during_session' : 'anytime']),
        };
        unset($input['learning_phases_present']);
        if (CourseType::isClassBased($courseType)) {
            $input = $this->fitClassRules($input, $lessonType);
        } else {
            $input['counts_for_attendance'] = 0;
        }

        $typeField = [
            'embedded_video' => 'external_video_url',
            'external_link' => 'external_link_url',
            'quiz' => 'assessment_quiz_id',
        ][$input['activity_type'] ?? ''] ?? null;
        foreach (['external_video_url', 'external_link_url', 'assessment_quiz_id'] as $field) {
            if ($field !== $typeField) {
                unset($input[$field]);
            }
        }
        if (($input['activity_type'] ?? null) === 'embedded_video'
            && is_string($input['external_video_url'] ?? null)) {
            try {
                $input['external_video_url'] = $this->trustedVideoUrls
                    ->normalize($input['external_video_url'])['url'];
            } catch (InvalidArgumentException) {
                // Preserve the submitted value so canonical validation rejects it.
            }
        }
        if (! in_array($input['completion_rule'] ?? null, ['watch_percent', 'pass'], true)) {
            unset($input['completion_threshold']);
        }
        if (($input['unlock_rule'] ?? null) !== 'previous_activity_completed') {
            unset($input['unlock_after_activity_id']);
        }

        foreach ([
            'activity_video_file',
            'activity_audio_file',
            'activity_document_file',
        ] as $field) {
            $expectedType = match ($field) {
                'activity_video_file' => 'video',
                'activity_audio_file' => 'audio',
                'activity_document_file' => 'document',
            };
            // file(), not hasFile(): an upload that failed on its way is a file too, and validation reports it.
            if ($request->file($field) !== null && ($input['activity_type'] ?? null) === $expectedType) {
                $input[$field] = $request->file($field);
            }
        }

        return $input;
    }

    private function validationRules(
        int $customerId,
        int $templateId,
        ?int $activityId = null,
        ?int $lessonId = null,
        ?string $courseType = null
    ): array {
        $activityType = request()->input('activity_type');

        return [
            'title' => ['required', 'string', 'max:255'],
            // TEXT holds 65,535 bytes; 20,000 characters stays inside it even for 3-byte UTF-8.
            'description' => ['nullable', 'string', 'max:20000'],
            'sort_order' => [
                'nullable',
                'integer',
                'min:0',
                'max:1000000',
            ],
            'activity_type' => [
                'required',
                Rule::in(self::ACTIVITY_TYPES),
            ],
            'external_video_url' => [
                'nullable',
                'url',
                'max:1000',
                'starts_with:https://',
                'required_if:activity_type,embedded_video',
                'prohibited_unless:activity_type,embedded_video',
                function ($attribute, $value, $fail): void {
                    if ($value === null) {
                        return;
                    }
                    try {
                        $normalized = $this->trustedVideoUrls->normalize($value);
                    } catch (InvalidArgumentException) {
                        $fail(__('validation.url', ['attribute' => $attribute]));

                        return;
                    }
                    if ($normalized['url'] !== $value) {
                        $fail(__('validation.url', ['attribute' => $attribute]));
                    }
                },
            ],
            // ADR-0035: HTTPS only, no user name or password in the URL.
            'external_link_url' => [
                'nullable',
                'string',
                'max:'.ExternalLinkUrl::MAX_LENGTH,
                'required_if:activity_type,external_link',
                'prohibited_unless:activity_type,external_link',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($value !== null && ! ExternalLinkUrl::isValid((string) $value)) {
                        $fail(__('lf.LF_course_template_activity_external_link_invalid'));
                    }
                },
            ],
            'assessment_quiz_id' => [
                'nullable', 'integer', 'min:1',
                'required_if:activity_type,quiz',
                'prohibited_unless:activity_type,quiz',
                // Quiz Picker Amendment: a published Quiz the actor may pick; the stored one stays when saved unchanged.
                function (string $attribute, mixed $value, \Closure $fail) use ($customerId, $activityId): void {
                    $stored = $activityId === null ? null : DB::table('core_course_template_activities')
                        ->where('customer_id', $customerId)->where('id', $activityId)->value('assessment_quiz_id');
                    if ($stored !== null && (int) $stored === (int) $value) {
                        return;
                    }
                    if (! $this->pickableQuizzes($customerId)->where('z.id', (int) $value)->exists()) {
                        $fail(__('lf.LF_course_template_activity_quiz_unavailable'));
                    }
                },
            ],
            'duration_seconds' => [
                'nullable',
                'integer',
                'min:0',
                Rule::prohibitedIf(
                    ! in_array(
                        $activityType,
                        self::MANUAL_DURATION_TYPES,
                        true
                    )
                ),
            ],
            'estimated_duration_minutes' => [
                'nullable',
                'integer',
                'min:1',
                'max:525600',
            ],
            'learning_phases' => ['required', 'array', 'min:1'],
            'learning_phases.*' => ['required', 'string', Rule::in(self::LEARNING_PHASES), 'distinct'],
            'is_required' => ['required', 'boolean'],
            'counts_for_attendance' => ['nullable', 'boolean'],
            // A class-based course has one criterion per type and no manual completion (ADR-0022 Amendment 1.3).
            'completion_rule' => [
                'required',
                Rule::in(CourseType::completionRules($courseType, is_string($activityType) ? $activityType : null)),
            ],
            'completion_threshold' => [
                'nullable',
                'integer',
                'min:1',
                'max:100',
                'required_if:completion_rule,watch_percent,pass',
            ],
            'is_preview' => ['required', 'boolean'],
            'unlock_rule' => [
                'required',
                Rule::in([
                    'none',
                    'previous_activity_completed',
                ]),
            ],
            'unlock_after_activity_id' => [
                'nullable',
                'integer',
                'required_if:unlock_rule,previous_activity_completed',
                'prohibited_unless:unlock_rule,previous_activity_completed',
                Rule::exists('core_course_template_activities', 'id')
                    ->where(fn ($query) => $query
                        ->where('customer_id', $customerId)
                        ->where('template_id', $templateId)
                        ->where('template_lesson_id', $lessonId)),
            ],
            'activity_video_file' => [
                'nullable',
                'file',
                'max:'.UploadLimit::effectiveVideoKilobytes(),
            ],
            'activity_audio_file' => [
                'nullable',
                'file',
                'max:'.UploadLimit::effectiveKilobytes(),
            ],
            'activity_document_file' => [
                'nullable',
                'file',
                'max:'.UploadLimit::effectiveKilobytes(),
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! $value instanceof UploadedFile
                        || strtolower((string) $value->getClientOriginalExtension()) !== 'pdf'
                        || ! $value->isValid()) {
                        return;
                    }
                    try {
                        $output = app(DocumentProcessRunner::class)->run([
                            (string) config('media.processing.local_document.pdfinfo_binary', 'pdfinfo'),
                            $value->getRealPath(),
                        ], 30);
                    } catch (\RuntimeException) {
                        // Provider preflight remains the fail-closed authority for
                        // corrupt/unreadable PDFs; this validation only surfaces
                        // the page-limit error before persistence.
                        return;
                    }
                    if (! preg_match('/^Pages:\s+(\d+)$/mi', $output, $matches)) {
                        return;
                    }
                    $maxPages = (int) config('media.processing.local_document.max_pages', 100);
                    if ((int) $matches[1] > $maxPages) {
                        $fail(__('lf.LF_course_template_activity_pdf_page_limit', ['pages' => $matches[1], 'max' => $maxPages]));
                    }
                },
            ],
            'processing_locale' => [
                'nullable',
                'string',
                Rule::in(['vi', 'ko', 'en']),
            ],
            'processing_locales' => [
                Rule::requiredIf(fn () => ! request()->filled('processing_locale') && (request()->hasFile('activity_document_file')
                    || (request()->hasFile('activity_video_file') && request()->boolean('video_speech_to_text'))
                    || (request()->hasFile('activity_audio_file') && request()->boolean('speech_to_text')))),
                'nullable', 'array', 'min:1', 'max:3',
            ],
            'processing_locales.*' => ['string', 'distinct:strict', Rule::in(array_values(array_unique(array_merge(
                (array) config('media.processing.document.locales', []),
                (array) config('media.processing.speech_to_text.locales', [])
            ))))],
            // Opt-in cho Docling structured extraction. Chi co y nghia voi document;
            // khong tick thi luong upload giu nguyen hanh vi cu.
            'structured_extraction' => ['nullable', 'boolean'],
            'speech_to_text' => ['nullable', 'boolean'],
            'video_speech_to_text' => ['nullable', 'boolean'],
            'activity_attachment_file' => [
                'nullable',
                'file',
                'max:'.UploadLimit::effectiveKilobytes(),
            ],
            'remove_activity_media' => ['nullable', 'boolean'],
        ];
    }

    private function requiredFields(
        int $customerId,
        int $templateId,
        ?int $activityId = null
    ): array {
        return array_keys(array_filter(
            $this->validationRules($customerId, $templateId, $activityId),
            fn (array $rules): bool => in_array('required', $rules, true)
        ));
    }

    private function activityValues(
        array $validated,
        array $extra = [],
        ?object $existingActivity = null,
        bool $keepsEstimate = true
    ): array {
        $usesAutomaticMediaDuration = in_array(
            $validated['activity_type'],
            self::AUTO_MEDIA_DURATION_TYPES,
            true
        );
        $preserveAutomaticDuration = $usesAutomaticMediaDuration
            && $existingActivity?->activity_type === $validated['activity_type'];

        return array_merge(array_filter([
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'sort_order' => $validated['sort_order'] ?? null,
            'activity_type' => $validated['activity_type'],
            'external_video_url' => $validated['external_video_url'] ?? null,
            // ADR-0035: changing the type away from external_link clears the link.
            'external_link_url' => $validated['external_link_url'] ?? null,
            // The default join link is no longer entered; a stored one is kept while the Activity stays a live class.
            'live_class_url' => $validated['activity_type'] === 'live_class' && $existingActivity?->activity_type === 'live_class'
                ? $existingActivity->live_class_url
                : null,
            'assessment_quiz_id' => $validated['assessment_quiz_id'] ?? null,
            'duration_seconds' => $preserveAutomaticDuration
                ? (int) $existingActivity->duration_seconds
                : 0,
            // A class has no estimated duration: the class schedule gives the time (ADR-0022 Amendment 1.3).
            'estimated_duration_seconds' => ! $keepsEstimate ? null : (isset($validated['estimated_duration_minutes'])
                ? $validated['estimated_duration_minutes'] * 60
                : ($preserveAutomaticDuration
                    ? $existingActivity->estimated_duration_seconds
                    : null)),
            'available_anytime' => in_array('anytime', $validated['learning_phases'], true),
            'available_before_session' => in_array('before_session', $validated['learning_phases'], true),
            'available_during_session' => in_array('during_session', $validated['learning_phases'], true),
            'available_after_session' => in_array('after_session', $validated['learning_phases'], true),
            'is_required' => (bool) $validated['is_required'],
            'counts_for_attendance' => (bool) ($validated['counts_for_attendance'] ?? false),
            'completion_rule' => $validated['completion_rule'],
            'completion_threshold' => $validated['completion_threshold'] ?? null,
            'is_preview' => (bool) $validated['is_preview'],
            'unlock_rule' => $validated['unlock_rule'],
            'unlock_after_activity_id' => $validated['unlock_after_activity_id'] ?? null,
            'unlock_at' => null,
        ], fn ($value, $key) => $key !== 'sort_order' || $value !== null, ARRAY_FILTER_USE_BOTH), $extra);
    }

    /**
     * ADR-0022 Amendment 1.3: the fields a class-based course does not use are set by the server, whatever
     * the request sent. A self-study session has no phases, so its Activities are stored as anytime.
     * "Tính vào điểm danh" exists only for an Activity other than the live class: in the "Trong" or "Sau" part of
     * a led session (Đợt 3), or anywhere in a self-study session (Đợt 4, Bước 3).
     */
    private function fitClassRules(array $values, ?string $lessonType): array
    {
        $values['is_preview'] = 0;
        $values['unlock_rule'] = 'none';
        unset($values['unlock_after_activity_id'], $values['estimated_duration_minutes']);
        if (! LessonType::isLed($lessonType)) {
            $values['learning_phases'] = ['anytime'];
        }
        if (($values['completion_rule'] ?? null) === 'watch_percent'
            && in_array($values['completion_threshold'] ?? null, [null, ''], true)) {
            $values['completion_threshold'] = CourseType::CLASS_WATCH_PERCENT;
        }
        $phases = array_values((array) ($values['learning_phases'] ?? []));
        // In a led session the tick belongs to the "Trong" or "Sau" part; a self-study session has no parts (Đợt 4, Bước 3).
        $values['counts_for_attendance'] = (int) (filter_var($values['counts_for_attendance'] ?? false, FILTER_VALIDATE_BOOLEAN)
            && ($values['activity_type'] ?? null) !== 'live_class'
            && (! LessonType::isLed($lessonType)
                || (count($phases) === 1 && in_array($phases[0], ['during_session', 'after_session'], true))));

        return $values;
    }

    /** {@see fitClassRules()} under the Template lock, which also rejects a live class in a self-study session. */
    private function fitClassActivity(array $validated, ?string $courseType, ?string $lessonType): array
    {
        if (! CourseType::isClassBased($courseType)) {
            return ['counts_for_attendance' => 0] + $validated;
        }
        if ($validated['activity_type'] === 'live_class' && ! LessonType::isLed($lessonType)) {
            throw ValidationException::withMessages([
                'activity_type' => __('lf.LF_course_template_activity_self_study_live_class'),
            ]);
        }

        return $this->fitClassRules($validated, $lessonType);
    }

    /** A lesson holds at most one live session (ADR-0022 Amendment 1.3: a led session holds exactly one). */
    private function lessonHasOtherLiveClass(int $customerId, int $templateId, int $lessonId, ?int $activityId): bool
    {
        return DB::table('core_course_template_activities')
            ->where('customer_id', $customerId)
            ->where('template_id', $templateId)
            ->where('template_lesson_id', $lessonId)
            ->where('activity_type', 'live_class')
            ->when($activityId !== null, fn ($query) => $query->where('id', '!=', $activityId))
            ->exists();
    }

    private function assertSingleLiveClass(array $validated, int $customerId, int $templateId, int $lessonId, ?int $activityId): void
    {
        if ($validated['activity_type'] === 'live_class'
            && $this->lessonHasOtherLiveClass($customerId, $templateId, $lessonId, $activityId)) {
            throw ValidationException::withMessages([
                'activity_type' => __('lf.LF_course_template_activity_live_class_one_per_lesson'),
            ]);
        }
    }

    private function recalculateLessonDuration(int $customerId, int $templateId, int $lessonId): void
    {
        $duration = (int) DB::table('core_course_template_activities')
            ->where('customer_id', $customerId)->where('template_id', $templateId)
            ->where('template_lesson_id', $lessonId)->sum('estimated_duration_seconds');
        DB::table('core_course_template_lessons')->where('customer_id', $customerId)
            ->where('template_id', $templateId)->where('id', $lessonId)
            ->update(['duration_seconds' => $duration, 'updated_at' => now()]);
    }

    private function prerequisiteActivities(
        int $customerId,
        int $templateId,
        int $lessonId,
        ?int $excludedActivityId = null
    ) {
        return DB::table('core_course_template_activities')
            ->where('customer_id', $customerId)
            ->where('template_id', $templateId)
            ->where('template_lesson_id', $lessonId)
            ->when(
                $excludedActivityId !== null,
                fn ($query) => $query->where('id', '!=', $excludedActivityId)
            )
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    private function nextSortOrder(
        int $customerId,
        int $templateId,
        int $lessonId
    ): int {
        return (int) DB::table('core_course_template_activities')
            ->where('customer_id', $customerId)
            ->where('template_id', $templateId)
            ->where('template_lesson_id', $lessonId)
            ->max('sort_order') + 1;
    }

    private function dependencyWouldCycle(
        int $customerId,
        int $templateId,
        int $activityId,
        int $prerequisiteId
    ): bool {
        $dependencies = DB::table('core_course_template_activities')
            ->where('customer_id', $customerId)
            ->where('template_id', $templateId)
            ->pluck('unlock_after_activity_id', 'id');
        $visited = [];
        $currentId = $prerequisiteId;

        while ($currentId !== 0 && ! in_array($currentId, $visited, true)) {
            if ($currentId === $activityId) {
                return true;
            }

            $visited[] = $currentId;
            $currentId = (int) ($dependencies[$currentId] ?? 0);
        }

        return false;
    }

    private function findHierarchy(
        int $customerId,
        int $templateId,
        ?int $sectionId,
        int $lessonId
    ): array {
        $template = DB::table('core_course_templates')
            ->where('customer_id', $customerId)
            ->where('id', $templateId)
            ->first();

        abort_if(! $template, 404);
        $this->authorizeTemplateAccess($customerId, $template);

        $section = null;

        if ($sectionId !== null) {
            $section = DB::table('core_course_template_sections')
                ->where('customer_id', $customerId)
                ->where('template_id', $templateId)
                ->where('id', $sectionId)
                ->first();

            abort_if(! $section, 404);
        }

        $lesson = DB::table('core_course_template_lessons')
            ->where('customer_id', $customerId)
            ->where('template_id', $templateId)
            ->when(
                $sectionId === null,
                fn ($query) => $query->whereNull('template_section_id'),
                fn ($query) => $query->where(
                    'template_section_id',
                    $sectionId
                )
            )
            ->where('id', $lessonId)
            ->first();

        abort_if(! $lesson, 404);

        return [$template, $section, $lesson];
    }

    private function findActivity(
        int $customerId,
        int $templateId,
        int $lessonId,
        int $activityId
    ): object {
        $activity = DB::table('core_course_template_activities')
            ->where('customer_id', $customerId)
            ->where('template_id', $templateId)
            ->where('template_lesson_id', $lessonId)
            ->where('id', $activityId)
            ->first();

        abort_if(! $activity, 404);

        return $activity;
    }

    /**
     * Use a Media that already exists in the library (picked in the form) instead of uploading a file. An admin may pick any
     * Media of the tenant; a teacher only their own or one shared with them (ADR-0021). The type must match the activity and
     * nothing is processed again: the Media keeps what its first upload produced.
     */
    private function attachLibraryMedia(Request $request, int $activityId, string $activityType): ?object
    {
        $mediaId = (int) $request->input('existing_media_id');

        if ($mediaId <= 0 || ! in_array($activityType, ['video', 'audio', 'document'], true) || $request->hasFile("activity_{$activityType}_file")) {
            return null;
        }

        $customerId = $this->customerId();
        $media = DB::table('media_files')->where('customer_id', $customerId)->where('id', $mediaId)
            ->where('file_type', $activityType)->where('status', 'ready')->first();

        if (! $media) {
            throw ValidationException::withMessages(['existing_media_id' => __('lf.LF_media_pick_invalid')]);
        }

        $user = $request->user();
        abort_if(
            $user->role === 'teacher'
            && ! app(MediaShareService::class)->visibleToTeacher($customerId, (int) $user->id)->where('media_files.id', $mediaId)->exists(),
            403
        );

        // Take the share lock and check again in the same transaction as the attach, so a revocation committed
        // meanwhile is seen and a new use cannot slip past it (ADR-0021 D7).
        DB::transaction(function () use ($customerId, $mediaId, $user, $activityId, $activityType): void {
            $locked = app(MediaShareService::class)->lockForAttach($customerId, $mediaId, $user);
            abort_if($locked === null && $user->role === 'teacher', 403);
            if (! $locked || $locked->file_type !== $activityType || $locked->status !== 'ready') {
                throw ValidationException::withMessages(['existing_media_id' => __('lf.LF_media_pick_invalid')]);
            }

            $this->mediaService->attachUsage($mediaId, 'course_activity', $activityId, $activityType);
        });

        return $media;
    }

    private function attachUploadedMedia(
        Request $request,
        int $activityId
    ): ?object {
        foreach ([
            'activity_video_file' => ['video', 'video'],
            'activity_audio_file' => ['audio', 'audio'],
            'activity_document_file' => ['document', 'document'],
        ] as $field => [$fileType, $usageType]) {
            if (! $request->hasFile($field)) {
                continue;
            }

            $mediaFile = $this->mediaService->upload(
                $request->file($field),
                [
                    'file_type' => $fileType,
                    'module' => 'course',
                    'entity_type' => 'activities',
                    'entity_id' => $activityId,
                    'purpose' => $usageType,
                    'display_name' => $request->input('title'),
                ],
                (int) $request->user()->id
            );

            $this->mediaService->attachUsage(
                (int) $mediaFile->id,
                'course_activity',
                $activityId,
                $usageType,
                [
                    'processing_locale' => collect($request->input('processing_locales', []))->sort()->first()
                        ?? $request->input('processing_locale'),
                    'processing_locales' => $request->input('processing_locales')
                        ?: array_filter([(string) $request->input('processing_locale')]),
                    'structured_extraction' => $fileType === 'document'
                        && strtolower((string) $request->file($field)?->getClientOriginalExtension()) === 'pdf'
                        && $request->boolean('structured_extraction'),
                    'speech_to_text_requested' => match ($fileType) {
                        'audio' => $request->boolean('speech_to_text'),
                        'video' => $request->boolean('video_speech_to_text'),
                        default => false,
                    },
                    'speech_to_text' => match ($fileType) {
                        'audio' => $request->boolean('speech_to_text'),
                        'video' => $request->boolean('video_speech_to_text')
                            && $this->videoSttQualification->isQualified(),
                        default => false,
                    },
                    'video_stt_qualification' => $fileType === 'video'
                        ? $this->videoSttQualification->status()['code']
                        : null,
                ]
            );

            return $mediaFile;
        }

        return null;
    }

    /**
     * The answer to a successful save: for the popup JSON with a redirect to the structure tab (the dialog reloads
     * it); for a plain form the legacy redirect. Either way the same messages are flashed: success, and at most one
     * notice about the background processing that was queued (transcription, structure extraction).
     */
    private function savedResponse(Request $request, string $successKey, string $structureUrl, int $status, \Closure $legacyRedirect)
    {
        $flash = ['success' => __($successKey)];

        if ($this->structuredExtractionRequested($request)) {
            $flash['info'] = __('lf.LF_course_template_activity_structured_queued_notice');
        } elseif ($this->audioSpeechToTextRequested($request)) {
            $flash['info'] = __('lf.LF_course_template_activity_stt_queued_notice');
        } elseif ($this->videoSpeechToTextRequested($request)) {
            $qualified = $this->videoSttQualification->isQualified();
            $flash[$qualified ? 'info' : 'warning'] = __($qualified
                ? 'lf.LF_course_template_activity_video_stt_queued_notice'
                : $this->videoSttQualification->status()['message_key']);
        }

        if ($request->expectsJson()) {
            foreach ($flash as $key => $text) {
                $request->session()->flash($key, $text);
            }

            return response()->json(['message' => $flash['success'], 'redirect' => $structureUrl], $status);
        }

        $response = $legacyRedirect();
        foreach ($flash as $key => $text) {
            $response->with($key, $text);
        }

        return $response;
    }

    private function structuredExtractionRequested(Request $request): bool
    {
        $file = $request->file('activity_document_file');

        return $file !== null
            && strtolower((string) $file->getClientOriginalExtension()) === 'pdf'
            && $request->boolean('structured_extraction');
    }

    private function audioSpeechToTextRequested(Request $request): bool
    {
        return $request->hasFile('activity_audio_file') && $request->boolean('speech_to_text');
    }

    private function videoSpeechToTextRequested(Request $request): bool
    {
        return $request->hasFile('activity_video_file') && $request->boolean('video_speech_to_text');
    }

    private function synchronizeUploadedMediaDuration(
        int $activityId,
        string $activityType,
        ?object $mediaFile,
        bool $keepsEstimate = true,
        bool $estimateGiven = false
    ): void {
        if ($mediaFile === null
            || ! in_array(
                $activityType,
                self::AUTO_MEDIA_DURATION_TYPES,
                true
            )) {
            return;
        }

        $durationSeconds = $mediaFile->duration_seconds !== null
            ? (int) $mediaFile->duration_seconds
            : null;

        DB::table('core_course_template_activities')
            ->where('customer_id', $this->customerId())
            ->where('id', $activityId)
            ->update(array_merge([
                'duration_seconds' => $durationSeconds ?? 0,
                'updated_at' => now(),
            ], $keepsEstimate && $estimateGiven ? [] : [
                // The author's own estimate wins; the file's length fills it only when it was left empty.
                'estimated_duration_seconds' => $keepsEstimate && $durationSeconds !== null
                    ? (int) ceil($durationSeconds / 60) * 60
                    : null,
            ]));
    }

    private function detachInactiveMedia(int $activityId, string $activityType, Request $request): void
    {
        $activeUsage = in_array($activityType, ['video', 'audio', 'document'], true)
            ? $activityType
            : null;
        $replacingActiveMedia = $activeUsage !== null
            && ($request->hasFile("activity_{$activeUsage}_file") || (int) $request->input('existing_media_id') > 0);
        $removingActiveMedia = $activeUsage !== null
            && $request->boolean('remove_activity_media')
            && ! $replacingActiveMedia;
        $detachingActiveMedia = $replacingActiveMedia || $removingActiveMedia;

        // Owner decision 2026-11-10: the Media stays in the library; only its use here ends.
        DB::table('media_file_usages')
            ->where('customer_id', $this->customerId())
            ->where('owner_type', 'course_activity')
            ->where('owner_id', $activityId)
            ->where('status', 'active')
            ->when($activeUsage && ! $detachingActiveMedia, fn ($query) => $query->where('usage_type', '!=', $activeUsage))
            ->when(! $activeUsage || $detachingActiveMedia, fn ($query) => $query->whereIn('usage_type', ['video', 'audio', 'document']))
            ->get()
            ->each(function (object $usage) use ($activityId): void {
                $this->mediaService->detachUsage(
                    (int) $usage->media_file_id,
                    'course_activity',
                    $activityId,
                    $usage->usage_type
                );
            });

        if ($removingActiveMedia && in_array($activityType, self::AUTO_MEDIA_DURATION_TYPES, true)) {
            DB::table('core_course_template_activities')
                ->where('customer_id', $this->customerId())
                ->where('id', $activityId)
                ->update([
                    'duration_seconds' => 0,
                    'updated_at' => now(),
                ]);
        }
    }

    private function ownerMedia(string $ownerType, int $ownerId): object
    {
        return $this->mediaService
            ->getOwnerMedia($ownerType, $ownerId)
            ->map(function (object $media): object {
                $media->signed_url = $media->status === 'ready'
                    ? $this->mediaService->generateSignedUrl((int) $media->id)
                    : null;

                return $media;
            });
    }

    /** The Quiz picker of a Quiz Activity: published Quizzes the actor may pick (a teacher: their own). */
    public function quizPicker(Request $request, int $templateId): JsonResponse
    {
        $customerId = $this->customerId();
        $template = DB::table('core_course_templates')->where('customer_id', $customerId)->where('id', $templateId)->first();
        abort_if(! $template, 404);
        $this->authorizeTemplateAccess($customerId, $template);
        $validated = $request->validate([
            'keyword' => ['nullable', 'string', 'max:100'],
            'assessment_type' => ['nullable', Rule::in(AssessmentQuizService::COURSE_TYPES)],
        ]);
        $keyword = trim((string) ($validated['keyword'] ?? ''));

        $rows = $this->pickableQuizzes($customerId)
            ->leftJoin('core_assessment_categories as cat', function ($join): void {
                $join->on('cat.id', '=', 'z.category_id')->on('cat.customer_id', '=', 'z.customer_id');
            })
            ->leftJoin('users as author', 'author.id', '=', 'z.created_by')
            ->when($keyword !== '', fn ($query) => $query->where('z.title', 'like', '%'.addcslashes($keyword, '%_\\').'%'))
            ->when($validated['assessment_type'] ?? null, fn ($query, $type) => $query->where('z.assessment_type', $type))
            // Questions of one attempt: the version's count, not the pool of a quiz that draws (ADR-0039 D3.5).
            ->selectSub(fn ($query) => $query->from('core_assessment_quiz_versions as qv')->select('qv.question_count')
                ->whereColumn('qv.id', 'z.current_version_id')->where('qv.customer_id', $customerId), 'question_count')
            ->selectSub(fn ($query) => $query->from('core_assessment_quiz_version_stages as vs')->selectRaw('count(*)')
                ->whereColumn('vs.quiz_version_id', 'z.current_version_id')->where('vs.customer_id', $customerId), 'stage_count')
            // A Bài thi tổ hợp's time is its published version's: the stages and the breaks between them (ADR-0036 D5.9).
            ->selectSub(fn ($query) => $query->from('core_assessment_quiz_versions as cv')->select('cv.duration_minutes')
                ->whereColumn('cv.id', 'z.current_version_id')->where('cv.customer_id', $customerId), 'version_minutes')
            ->addSelect('z.id', 'z.title', 'z.assessment_type', 'z.quiz_kind', 'z.duration_minutes', 'cat.name as category_name', 'author.name as author_name')
            ->orderBy('z.title')->orderBy('z.id')
            ->limit(30)->get();

        return response()->json(['items' => $rows->map(function (object $row): array {
            $composite = $row->quiz_kind === 'composite';
            $minutes = $composite ? $row->version_minutes : $row->duration_minutes;

            return [
                'id' => (int) $row->id,
                'name' => (string) $row->title,
                'type' => $composite ? __('lf.LF_assessment_composite') : __('lf.LF_assessment_quiz_type_'.$row->assessment_type),
                'category' => (string) ($row->category_name ?? ''),
                'questions' => $composite
                    ? trans_choice('lf.LF_assessment_composite_stage_count', (int) $row->stage_count, ['count' => (int) $row->stage_count])
                    : trans_choice('lf.LF_course_template_activity_quiz_questions', (int) $row->question_count, ['count' => (int) $row->question_count]),
                'duration' => $minutes ? __('lf.LF_course_template_activity_quiz_minutes', ['count' => (int) $minutes]) : __('lf.LF_course_template_activity_quiz_untimed'),
                'owner' => (string) ($row->author_name ?? '—'),
            ];
        })->values()]);
    }

    private function pickableQuizzes(int $customerId): Builder
    {
        // Practice never counts towards course progress (ADR-0036 D3), so it is not a Quiz activity. A Bài thi tổ hợp is
        // one, like an exam (ADR-0032 Amendment 1.3).
        return app(AssessmentQuizService::class)->scoped($customerId, request()->user(), 'z')->where('z.status', 'published')
            ->where('z.assessment_type', '<>', 'practice');
    }

    /** @return array{id: int, name: string}|null the Quiz an Activity points to, by tenant only (the id may predate the picker) */
    private function quizSummary(int $customerId, mixed $quizId): ?array
    {
        if (! $quizId) {
            return null;
        }
        $title = DB::table(AssessmentQuizService::TABLE)->where('customer_id', $customerId)->where('id', (int) $quizId)->value('title');

        return ['id' => (int) $quizId, 'name' => $title !== null ? (string) $title : __('lf.LF_course_template_activity_quiz_missing', ['id' => (int) $quizId])];
    }

    private function authorizeTemplateAccess(int $customerId, object $template): void
    {
        $user = request()->user();

        if ($user?->role === 'customer_admin') {
            return;
        }

        $isAssignedTeacher = $user?->role === 'teacher'
            && DB::table('core_course_template_teachers')
                ->where('customer_id', $customerId)
                ->where('template_id', $template->id)
                ->where('teacher_id', $user->id)
                ->where('status', 'active')
                ->exists();

        abort_unless($isAssignedTeacher, 404);
    }

    private function customerId(): int
    {
        $customerId = TenantContext::customerId();

        abort_if(! $customerId, 404);

        return $customerId;
    }

    private function routePrefix(
        Request $request,
        ?int $sectionId
    ): string {
        return $this->templateRoutePrefix($request).(
            $sectionId === null
                ? '.lessons.activities'
                : '.sections.lessons.activities'
        );
    }

    private function activityRouteParameters(
        int $templateId,
        int $lessonId,
        int $activityId,
        ?int $sectionId
    ): array {
        return $sectionId === null
            ? [$templateId, $lessonId, $activityId]
            : [$templateId, $sectionId, $lessonId, $activityId];
    }

    private function templateRoutePrefix(Request $request): string
    {
        return match ($request->user()?->role) {
            'customer_admin' => 'admin.course-templates',
            'teacher' => 'teacher.course-templates',
            default => abort(403),
        };
    }
}
