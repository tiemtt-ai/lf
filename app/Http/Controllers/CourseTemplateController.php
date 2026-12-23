<?php

namespace App\Http\Controllers;

use App\Services\AiAuthoringEntryService;
use App\Services\CourseTemplateCourseTypeService;
use App\Services\CourseTemplateLearningMappingIntentService;
use App\Services\CourseTemplateLessonUnlockOrder;
use App\Services\CourseTemplatePublishingService;
use App\Services\CourseTemplatePublishReadinessService;
use App\Services\CourseTemplateVersionDetailPresenter;
use App\Services\CourseTemplateVersionDuplicatingService;
use App\Services\CourseTemplateVersionMediaPresenter;
use App\Services\DocumentBoardPreview;
use App\Services\LearningFrameworkAuthoringService;
use App\Services\LearningFrameworkReadService;
use App\Services\MediaService;
use App\Services\MediaShareService;
use App\Services\MediaThumbnailPresenter;
use App\Services\TrustedVideoUrlService;
use App\Support\AuditLog;
use App\Support\CourseTemplateEditable;
use App\Support\CourseTemplateStatus;
use App\Support\CourseTemplateWorkingRevision;
use App\Support\CourseType;
use App\Support\ListReturnUrl;
use App\Support\TenantContext;
use App\Support\UploadLimit;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Database\RecordsNotFoundException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CourseTemplateController extends Controller
{
    public function __construct(
        private readonly CourseTemplatePublishingService $publishingService,
        private readonly CourseTemplateLearningMappingIntentService $learningMappingIntents,
        private readonly CourseTemplatePublishReadinessService $readinessService,
        private readonly CourseTemplateVersionDetailPresenter $versionDetailPresenter,
        private readonly CourseTemplateVersionDuplicatingService $duplicatingService,
        private readonly CourseTemplateVersionMediaPresenter $versionMediaPresenter,
        private readonly MediaService $mediaService,
        private readonly MediaThumbnailPresenter $mediaThumbnails,
        private readonly TrustedVideoUrlService $trustedVideoUrls
    ) {}

    public function index(Request $request): View
    {
        ListReturnUrl::remember($request, 'course-templates.'.$this->routePrefix($request));

        $customerId = $this->customerId();
        $keyword = trim((string) $request->query('keyword', ''));
        $status = $request->query('status');

        if (! in_array($status, CourseTemplateStatus::VALUES, true)) {
            $status = null;
        }
        $courseType = in_array($request->query('course_type'), CourseType::SELECTABLE, true) ? $request->query('course_type') : null;

        $templates = DB::table('core_course_templates as templates')
            ->leftJoin('core_course_categories as categories', function ($join) use ($customerId): void {
                $join->on('categories.id', '=', 'templates.category_id')
                    ->where('categories.customer_id', '=', $customerId);
            })
            ->where('templates.customer_id', $customerId)
            ->when($keyword !== '', function ($query) use ($keyword): void {
                $query->where(function ($query) use ($keyword): void {
                    $query->where('templates.title', 'like', '%'.$keyword.'%');
                });
            })
            ->when($status, function ($query) use ($status): void {
                $query->where('templates.status', $status);
            })
            ->when($courseType, fn ($query) => $query->whereIn('templates.course_type', CourseType::storedValues($courseType)))
            ->when(
                $request->user()?->role === 'teacher',
                function ($query) use ($customerId, $request): void {
                    // Access comes only from an active assignment (core_course_template_teachers.md, 2026-11-10).
                    $query->whereExists(function ($query) use ($customerId, $request): void {
                        $query->selectRaw('1')
                            ->from('core_course_template_teachers as assignments')
                            ->whereColumn('assignments.template_id', 'templates.id')
                            ->where('assignments.customer_id', $customerId)
                            ->where('assignments.teacher_id', $request->user()->id)
                            ->where('assignments.status', 'active');
                    });
                }
            )
            ->orderByDesc('templates.created_at')
            ->orderByDesc('templates.id')
            ->select('templates.*', 'categories.name as category_name')
            ->paginate(10)
            ->withQueryString();

        $blockers = $this->deletionBlockers($customerId, $templates->getCollection()->pluck('id')->map(fn ($id) => (int) $id)->all());
        $templates->getCollection()->each(function (object $template) use ($blockers): void {
            $reasons = $blockers[(int) $template->id] ?? [];
            // Who may delete comes first: an emptied Template would still be refused to a teacher.
            $template->delete_blocker = match (true) {
                ! $this->mayDeleteTemplate($template) => __('lf.LF_course_template_delete_blocked_not_creator'),
                $reasons !== [] => $this->deletionBlockMessage($reasons),
                default => null,
            };
        });

        return view('course-templates.index', [
            'templates' => $templates,
            'keyword' => $keyword,
            'status' => $status,
            'courseType' => $courseType,
            'routePrefix' => $this->routePrefix($request),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless($request->ajax(), 404);

        $customerId = $this->customerId();

        return view('course-templates.dialog', [
            'template' => null,
            'categories' => $this->categories(),
            'requiredFields' => $this->requiredFields($customerId),
            'introImageMedia' => null,
            'introVideoMedia' => null,
            'introDocumentMedia' => null,
            'introVideoEmbedUrl' => null,
            'introImageThumbnail' => null,
            'introVideoThumbnail' => null,
            'introDocumentThumbnail' => null,
            'routePrefix' => $this->routePrefix($request),
        ]);
    }

    /**
     * The information form (edit mode) as a dialog fragment, for the list's popup.
     */
    public function form(Request $request, int $id): View
    {
        abort_unless($request->ajax(), 404);

        $customerId = $this->customerId();
        $routePrefix = $this->routePrefix($request);
        $template = $this->findTemplate($customerId, $id);
        $readiness = $this->readinessService->evaluate(
            $customerId,
            $this->readinessService->load($customerId, $id),
        );

        return view('course-templates.dialog', [
            'template' => $template,
            'context' => $request->query('context') === 'workspace' ? 'workspace' : null,
            'categories' => $this->categories(),
            'requiredFields' => $this->requiredFields($customerId, $id),
            'routePrefix' => $routePrefix,
            ...$this->introductionMediaViewData($template, $customerId, $routePrefix, $readiness),
        ]);
    }

    public function store(Request $request)
    {
        $customerId = $this->customerId();
        $validated = $this->validatedData($request, $customerId);
        $now = now();

        $templateId = DB::transaction(function () use ($customerId, $request, $validated, $now): int {
            $validated['sort_order'] = $this->nextSortOrder(
                $customerId,
                (int) $validated['category_id']
            );
            $templateId = DB::table('core_course_templates')->insertGetId(
                $this->templateValues($validated, [
                    'customer_id' => $customerId,
                    'lesson_count' => 0,
                    'working_revision' => 1,
                    'created_by' => $request->user()?->id,
                    'last_version_published_at' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])
            );

            // A teacher who creates a Template is its primary assignment; access comes only from assignments.
            if ($request->user()?->role === 'teacher') {
                DB::table('core_course_template_teachers')->insert([
                    'customer_id' => $customerId,
                    'template_id' => $templateId,
                    'teacher_id' => $request->user()->id,
                    'role' => 'primary',
                    'sort_order' => 0,
                    'status' => 'active',
                    'assigned_by' => $request->user()->id,
                    'assigned_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $this->syncIntroductionMedia($request, $templateId, $validated);

            return $templateId;
        });

        $created = [
            'course_template_created_title' => __('lf.LF_course_template_common_created_title'),
            'course_template_created_guidance' => __('lf.LF_course_template_common_created_guidance'),
        ];
        $editUrl = route($this->routePrefix($request).'.edit', $templateId);

        if ($request->expectsJson()) {
            // The dialog follows `redirect` to the workspace, which shows the guidance flashed here.
            $request->session()->flash('course_template_created_title', $created['course_template_created_title']);
            $request->session()->flash('course_template_created_guidance', $created['course_template_created_guidance']);

            return response()->json([
                'message' => $created['course_template_created_title'],
                'redirect' => $editUrl,
            ], 201);
        }

        return redirect()->to($editUrl)->with($created);
    }

    public function show(Request $request, int $id): RedirectResponse
    {
        $this->findTemplate($this->customerId(), $id);

        return redirect()->route(
            $this->routePrefix($request).'.edit',
            $id
        );
    }

    public function edit(Request $request, int $id): View
    {
        $customerId = $this->customerId();
        $routePrefix = $this->routePrefix($request);
        $template = $this->findTemplate($customerId, $id);
        $versionsQuery = $this->versionsQuery($customerId, $id);
        $versions = (clone $versionsQuery)
            ->reorder()
            ->orderByDesc('versions.created_at')
            ->orderByDesc('versions.id')
            ->paginate(10, ['*'], 'history_page')
            ->withQueryString();
        $latestVersion = (clone $versionsQuery)->first();
        $currentVersion = (clone $versionsQuery)
            ->where('versions.is_current', true)
            ->first();
        // Read only while the draft itself is unchanged: then a quiz published again is the one thing left to publish.
        $republishedQuizzes = $currentVersion && (int) $currentVersion->source_working_revision === (int) $template->working_revision
            ? $this->publishingService->republishedQuizTitles($customerId, (int) $currentVersion->id)
            : collect();
        $publishGraph = $this->readinessService->load($customerId, $id);
        $publishReadiness = $this->readinessService->evaluate(
            $customerId,
            $publishGraph,
        );
        $learningMappingState = $request->user()?->role === 'customer_admin'
            && Schema::hasTable('core_learning_framework_versions')
            && Schema::hasTable('core_course_template_learning_mapping_intents')
            ? $this->learningMappingIntents->state((int) $request->user()->id, $customerId, $id, $request->integer('upgrade_version') ?: null)
            : null;

        // The one place for AI proposals: null unless the actor has AI authority over the Template.
        $aiAuthoring = $request->user() === null ? null : app(AiAuthoringEntryService::class)->forTemplate(
            (int) $request->user()->id,
            $customerId,
            $template,
            $routePrefix,
            ctype_digit((string) $request->query('ai_activity')) ? (int) $request->query('ai_activity') : null,
        );

        $activitiesByLesson = $this->activitiesByLesson($customerId, $id);

        return view('course-templates.edit', [
            'template' => $template,
            'versions' => $versions,
            'latestVersion' => $latestVersion,
            'currentVersion' => $currentVersion,
            'publishReadiness' => $publishReadiness,
            'republishedQuizzes' => $republishedQuizzes,
            'learningMappingState' => $learningMappingState,
            'aiAuthoring' => $aiAuthoring,
            'categories' => $this->categories(),
            'sections' => $publishGraph->sections,
            'directLessons' => $publishGraph->lessons->whereNull('template_section_id'),
            'lessonsBySection' => $publishGraph->lessons->whereNotNull('template_section_id')->groupBy('template_section_id'),
            'activitiesByLesson' => $activitiesByLesson,
            'lessonDeleteBlockers' => $this->lessonDeleteBlockers($customerId, $id, $activitiesByLesson),
            'activityDeleteBlockers' => $this->activityDeleteBlockers($customerId, $id),
            'backUrl' => ListReturnUrl::get($request, 'course-templates.'.$routePrefix, route($routePrefix.'.index')),
            ...$this->introductionMediaViewData($template, $customerId, $routePrefix, $publishReadiness),
            'teacherAssignments' => $this->teacherAssignments(
                $customerId,
                $id
            ),
            'requiredFields' => $this->requiredFields($customerId, $id),
            'routePrefix' => $routePrefix,
            'teacherRoutePrefix' => $routePrefix.'.teachers',
            'sectionRoutePrefix' => $routePrefix.'.sections',
            'directLessonRoutePrefix' => $routePrefix.'.lessons',
            'directActivityRoutePrefix' => $routePrefix
                .'.lessons.activities',
            'lessonRoutePrefix' => $routePrefix.'.sections.lessons',
            'activityRoutePrefix' => $routePrefix
                .'.sections.lessons.activities',
        ]);
    }

    public function publish(Request $request, int $id)
    {
        abort_unless($request->user()?->role === 'customer_admin', 403);

        $customerId = $this->customerId();
        $this->findTemplate($customerId, $id);
        $data = $request->validate(['working_revision' => ['nullable', 'integer', 'min:0']]);
        $version = $this->publishingService->publish(
            $customerId,
            $id,
            (int) $request->user()->id,
            isset($data['working_revision']) ? (int) $data['working_revision'] : null
        );

        return redirect()
            ->route(
                $this->routePrefix($request).'.edit',
                ['id' => $id, 'tab' => 'publish']
            )
            ->with(
                'success',
                __(
                    'lf.LF_course_template_publish_success',
                    ['version' => $version->version_number]
                )
            );
    }

    public function showVersion(
        Request $request,
        int $templateId,
        int $versionId
    ): View {
        abort_unless($request->user()?->role === 'customer_admin', 403);

        $customerId = $this->customerId();
        $template = $this->findTemplate($customerId, $templateId);
        $version = DB::table('core_course_template_versions as versions')
            ->leftJoin('users as publishers', function ($join) use (
                $customerId
            ): void {
                $join->on('publishers.id', '=', 'versions.published_by')
                    ->where('publishers.customer_id', '=', $customerId);
            })
            ->where('versions.customer_id', $customerId)
            ->where('versions.template_id', $templateId)
            ->where('versions.id', $versionId)
            ->select(
                'versions.*',
                'publishers.name as published_by_name'
            )
            ->first();

        abort_if(! $version, 404);

        $sections = DB::table(
            'core_course_template_version_sections as sections'
        )
            ->where('sections.customer_id', $customerId)
            ->where('sections.template_version_id', $versionId)
            ->orderBy('sections.parent_version_section_id')
            ->orderBy('sections.display_order')
            ->orderBy('sections.id')
            ->select('sections.*')
            ->get();

        $lessons = DB::table('core_course_template_version_lessons')
            ->where('customer_id', $customerId)
            ->where('template_version_id', $versionId)
            ->orderByRaw('version_section_id IS NOT NULL')
            ->orderBy('version_section_id')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $activitiesByLesson = DB::table(
            'core_course_template_version_activities'
        )
            ->where('customer_id', $customerId)
            ->where('template_version_id', $versionId)
            ->orderBy('version_lesson_id')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->groupBy('version_lesson_id');
        $presentation = $this->versionDetailPresenter->present($versionId, $lessons, $activitiesByLesson->flatten(1));
        $templateMedia = $this->versionMediaPresenter->present($version);

        $currentRevision = DB::table('core_course_template_versions')->where('customer_id', $customerId)
            ->where('template_id', $templateId)->where('is_current', true)->value('source_working_revision');

        return view('course-template-versions.show', [
            'template' => $template,
            // Copying a Version into the draft replaces it: warn when the draft holds changes no Version has.
            'draftHasUnpublishedChanges' => $currentRevision === null || (int) $currentRevision !== (int) $template->working_revision,
            'version' => $version,
            'sections' => $sections,
            'directLessons' => $lessons->filter(
                fn (object $lesson): bool => $lesson->version_section_id === null
            ),
            'lessonsBySection' => $lessons
                ->filter(
                    fn (object $lesson): bool => $lesson->version_section_id !== null
                )
                ->groupBy('version_section_id'),
            'activitiesByLesson' => $activitiesByLesson,
            'frozenQuizzes' => DB::table('core_assessment_quiz_versions')->where('customer_id', $customerId)
                ->whereIn('id', $activitiesByLesson->flatten(1)->pluck('assessment_quiz_version_id_snapshot')->filter()->unique())
                ->get(['id', 'title', 'version_no'])->keyBy('id'),
            'prerequisiteTitles' => DB::table('core_course_template_version_lesson_prerequisites as links')
                ->join('core_course_template_version_lessons as lessons', 'lessons.id', '=', 'links.prerequisite_version_lesson_id')
                ->where('links.customer_id', $customerId)->where('lessons.customer_id', $customerId)
                ->whereIn('links.version_lesson_id', $lessons->pluck('id'))
                ->orderBy('links.sort_order')->get(['links.version_lesson_id', 'lessons.title_snapshot'])->groupBy('version_lesson_id'),
            'templateVersionMedia' => $templateMedia,
            // ADR-0029: the competency links this Version published, wrong ones marked.
            'learningLinks' => Schema::hasTable('core_learning_node_mappings')
                ? app(LearningFrameworkReadService::class)->courseVersionMappingReview((int) $request->user()->id, $versionId)
                : collect(),
            ...$presentation,
        ]);
    }

    /** ADR-0029: an admin marks one published competency link of this Version as wrong, with a reason. */
    public function invalidateVersionMapping(Request $request, int $templateId, int $versionId, int $mappingId): RedirectResponse
    {
        abort_unless($request->user()?->role === 'customer_admin', 403);
        $customerId = $this->customerId();
        $this->findTemplate($customerId, $templateId);
        abort_unless(DB::table('core_course_template_versions')->where('customer_id', $customerId)
            ->where('template_id', $templateId)->where('id', $versionId)->exists(), 404);
        $validated = $request->validate(['invalidation_reason' => ['required', 'string', 'max:1000']]);

        try {
            app(LearningFrameworkAuthoringService::class)->invalidateCourseMapping(
                (int) $request->user()->id, $versionId, $mappingId, (string) $validated['invalidation_reason']
            );
        } catch (RecordsNotFoundException) {
            abort(404);
        } catch (DomainException $exception) {
            return back()->withErrors(['invalidation_reason' => __($exception->getMessage() === 'LF_FRAMEWORK_AUTHORING_MAPPING_ALREADY_INVALIDATED'
                ? 'lf.LF_course_template_version_link_already_invalid'
                : 'lf.LF_course_template_version_link_reason_required')]);
        }

        return redirect()->to(route('admin.course-templates.versions.show', [$templateId, $versionId]).'#course-version-links-title')
            ->with('success', __('lf.LF_course_template_version_link_invalidated'));
    }

    public function duplicateVersionToDraft(
        Request $request,
        int $templateId,
        int $versionId
    ) {
        abort_unless($request->user()?->role === 'customer_admin', 403);

        $customerId = $this->customerId();
        $this->duplicatingService->duplicateToDraft(
            $customerId,
            $templateId,
            $versionId,
            (int) $request->user()->id,
            $request->ip()
        );

        return redirect()
            ->route(
                'admin.course-templates.edit',
                ['id' => $templateId, 'tab' => 'structure']
            )
            ->with(
                'success',
                __('lf.LF_course_template_duplicate_success')
            );
    }

    public function update(Request $request, int $id)
    {
        $customerId = $this->customerId();
        $template = $this->findTemplate($customerId, $id);
        if ($template->status === CourseTemplateStatus::ARCHIVED) {
            throw ValidationException::withMessages([
                'status' => __('lf.LF_course_template_status_archived_readonly'),
            ]);
        }
        $validated = $this->validatedData($request, $customerId, $id, $template);
        $validated['course_type'] ??= $template->course_type;

        DB::transaction(function () use ($customerId, $id, $request, $validated, $template): void {
            // The check above is UX; this one runs on the locked row, so an Archive committed meanwhile
            // is never undone and two saves never lose a revision step.
            $locked = CourseTemplateEditable::lock($customerId, $id);
            // A legacy `scheduled` Template submitted as `blended` is the same type (ADR-0022 Amendment 1.1).
            if (! CourseType::same($validated['course_type'], $template->course_type)) {
                // Serialized with Activity writes and Product binding by the lock above; check against the locked graph.
                $courseTypes = app(CourseTemplateCourseTypeService::class);
                $courseTypes->assertCanChange($customerId, $id, $validated['course_type']);
                $courseTypes->resetUnusedLessonFields($customerId, $id, $validated['course_type']);
                if ($locked->course_type === CourseType::SELF_PACED && CourseType::isClassBased($validated['course_type'])) {
                    $courseTypes->startLessonsAsSelfStudy($customerId, $id);
                }
            }
            $categoryChanged = (int) $validated['category_id'] !== (int) $template->category_id;
            if ($categoryChanged) {
                $validated['sort_order'] = $this->nextSortOrder(
                    $customerId,
                    (int) $validated['category_id']
                );
            } else {
                $validated['sort_order'] ??= (int) $template->sort_order;
            }

            $values = $this->withoutMissingSeoValues(
                $request,
                $this->templateValues($validated, ['updated_at' => now()])
            );

            DB::table('core_course_templates')
                ->where('customer_id', $customerId)
                ->where('id', $id)
                ->update($values);

            $this->syncIntroductionMedia($request, $id, $validated);

            // Only a change to what a Version snapshots moves the revision: saving the form unchanged, or changing
            // the status or the order, must not offer an identical Version for publishing.
            $saved = DB::table('core_course_templates')->where('customer_id', $customerId)->where('id', $id)->first();
            if ($this->snapshotFieldsChanged($locked, $saved)) {
                CourseTemplateWorkingRevision::bump($customerId, $id);
            }
        });

        if ($request->expectsJson()) {
            if ($request->query('context') === 'workspace') {
                // Saved from the workspace's Information tab: return there with the message (the summary changed).
                $request->session()->flash('success', __('lf.LF_course_template_common_updated'));

                return response()->json([
                    'message' => __('lf.LF_course_template_common_updated'),
                    'redirect' => route($this->routePrefix($request).'.edit', ['id' => $id, 'tab' => 'information']),
                ]);
            }

            return response()->json(['message' => __('lf.LF_course_template_common_updated')]);
        }

        return redirect()
            ->route($this->routePrefix($request).'.edit', $id)
            ->with('success', __('lf.LF_course_template_common_updated'));
    }

    public function archive(Request $request, int $id): RedirectResponse
    {
        abort_unless($request->user()?->role === 'customer_admin', 403);

        $customerId = $this->customerId();
        DB::transaction(function () use ($request, $customerId, $id): void {
            $template = DB::table('core_course_templates')
                ->where('customer_id', $customerId)
                ->where('id', $id)
                ->lockForUpdate()
                ->first();

            abort_if(! $template, 404);
            if ($template->status !== CourseTemplateStatus::INACTIVE) {
                throw ValidationException::withMessages([
                    'status' => __('lf.LF_course_template_status_archive_requires_inactive'),
                ]);
            }

            DB::table('core_course_templates')
                ->where('customer_id', $customerId)
                ->where('id', $id)
                ->update([
                    'status' => CourseTemplateStatus::ARCHIVED,
                    'updated_at' => now(),
                ]);

            AuditLog::record(
                $request,
                $customerId,
                'course_template_archive',
                null,
                ['template_id' => $id, 'status' => CourseTemplateStatus::INACTIVE],
                ['template_id' => $id, 'status' => CourseTemplateStatus::ARCHIVED]
            );
        });

        return redirect()
            ->route('admin.course-templates.index')
            ->with('success', __('lf.LF_course_template_status_archived_success'));
    }

    public function bulkDestroy(Request $request)
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['required', 'integer', 'distinct'],
        ]);
        $customerId = $this->customerId();
        $ids = array_map('intval', $validated['ids']);

        foreach ($ids as $id) {
            abort_unless($this->mayDeleteTemplate($this->findTemplate($customerId, $id)), 403);
        }

        try {
            $blocked = DB::transaction(function () use ($customerId, $ids): ?string {
                $locked = DB::table('core_course_templates')
                    ->where('customer_id', $customerId)
                    ->whereIn('id', $ids)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get(['id', 'title']);

                abort_if($locked->count() !== count($ids), 404);

                // All or nothing: one Template that is still in use refuses the whole request and says which.
                $blockers = $this->deletionBlockers($customerId, $ids);

                foreach ($locked as $template) {
                    $reasons = $blockers[(int) $template->id] ?? [];

                    if ($reasons !== []) {
                        return '«'.$template->title.'» — '.$this->deletionBlockMessage($reasons);
                    }
                }

                foreach ($ids as $id) {
                    foreach (['intro_image', 'intro_video', 'intro_document'] as $usageType) {
                        $this->detachOwnerMedia($id, $usageType);
                    }
                }
                // Assignments go with the Template in the same transaction (Owner decision 2026-11-10).
                DB::table('core_course_template_teachers')
                    ->where('customer_id', $customerId)
                    ->whereIn('template_id', $ids)
                    ->delete();

                DB::table('core_course_templates')
                    ->where('customer_id', $customerId)
                    ->whereIn('id', $ids)
                    ->delete();

                return null;
            });
        } catch (QueryException $exception) {
            $blocked = __('lf.LF_course_template_delete_blocked_generic');
        }

        if ($blocked !== null) {
            return $request->expectsJson()
                ? response()->json(['message' => $blocked], 409)
                : back()->withErrors(['template' => $blocked]);
        }

        $message = trans_choice('lf.LF_course_template_bulk_deleted', count($ids), ['count' => count($ids)]);

        return $request->expectsJson()
            ? response()->json(['message' => $message])
            : redirect()->route($this->routePrefix($request).'.index')->with('success', $message);
    }

    private function validatedData(
        Request $request,
        int $customerId,
        ?int $templateId = null,
        ?object $template = null
    ): array {
        $fields = [
            'category_id',
            'title',
            'short_description',
            'description',
            'publisher_name',
            'intro_image_media_file_id',
            'intro_video_source',
            'intro_video_media_file_id',
            'intro_video_embed_url',
            'intro_document_media_file_id',
            'remove_intro_image', 'remove_intro_video', 'remove_intro_document',
            'course_type',
            'difficulty_level',
            'estimated_minutes_per_lesson',
            'estimated_lesson_count',
            'meta_title',
            'meta_description',
            'meta_keywords',
            'status',
            'sort_order',
        ];

        $input = array_intersect_key(
            $request->request->all(),
            array_flip($fields)
        );

        foreach (['intro_image_file', 'intro_video_file', 'intro_document_file'] as $field) {
            if ($request->hasFile($field)) {
                $input[$field] = $request->file($field);
            }
        }

        // An intro image chosen from the library (Chọn từ thư viện, rà 2026-12-04) takes the slot as the Media the slot
        // keeps, so it passes the same checks: the tenant's ready image, and for a teacher their own or shared (ADR-0021).
        // It replaces a saved image even one marked for removal; a file uploaded in the same submit wins over it.
        $libraryImageId = $request->input('intro_image_library_id');
        if (filled($libraryImageId) && ! isset($input['intro_image_file'])) {
            $input['intro_image_media_file_id'] = $libraryImageId;
            $input['remove_intro_image'] = '0';
        }

        $source = $input['intro_video_source'] ?? null;
        if ($source === 'upload') {
            $input['intro_video_embed_url'] = null;
        } elseif ($source === 'embed') {
            $input['intro_video_media_file_id'] = null;
            try {
                $normalized = $this->trustedVideoUrls->normalize((string) ($input['intro_video_embed_url'] ?? ''));
                $input['intro_video_embed_url'] = $normalized['url'];
                $input['intro_video_provider'] = $normalized['provider'];
            } catch (\InvalidArgumentException) {
                // Validator reports the localized field error below.
            }
        } elseif ($source === null || $source === '') {
            $input['intro_video_source'] = null;
            $input['intro_video_media_file_id'] = null;
            $input['intro_video_embed_url'] = null;
            $input['intro_video_provider'] = null;
        } else {
            $input['intro_video_media_file_id'] = null;
            $input['intro_video_embed_url'] = null;
            $input['intro_video_provider'] = null;
        }

        $validator = Validator::make(
            $input,
            $this->validationRules($customerId, $templateId)
        );

        $validator->after(function ($validator) use ($input, $request, $customerId, $template): void {
            foreach ($this->introductionMediaTeacherMayNotPick($request, $customerId, $input, $template) as $field) {
                $validator->errors()->add($field, __('validation.exists', ['attribute' => str_replace('_', ' ', $field)]));
            }
            $source = $input['intro_video_source'] ?? null;
            if ($source === 'upload' && ! $request->hasFile('intro_video_file') && empty($input['intro_video_media_file_id'])) {
                $validator->errors()->add('intro_video_media_file_id', __('validation.required'));
            }
            if ($source === 'embed') {
                try {
                    $this->trustedVideoUrls->normalize((string) ($input['intro_video_embed_url'] ?? ''));
                } catch (\InvalidArgumentException) {
                    $validator->errors()->add('intro_video_embed_url', __('lf.LF_course_template_invalid_embed_url'));
                }
            }
        });

        $validated = $validator->validate();

        if (($validated['remove_intro_video'] ?? false) && $template) {
            if ($this->hasIntroductionVideoReplacement($request, $validated, $template)) {
                $validated['remove_intro_video'] = false;
            } else {
                $validated['intro_video_source'] = null;
                $validated['intro_video_media_file_id'] = null;
                $validated['intro_video_embed_url'] = null;
                $validated['intro_video_provider'] = null;
            }
        }

        return $validated;
    }

    /**
     * Introduction Media a teacher sent but may not pick (ADR-0021 D2): a teacher
     * picks only their own Media and Media shared with them. The Media already in
     * the slot stays allowed, so a teacher working on a Template an admin filled
     * in can still save the form (D5). Admins pick any Media of the tenant.
     *
     * @return list<string> the refused fields
     */
    private function introductionMediaTeacherMayNotPick(Request $request, int $customerId, array $input, ?object $template): array
    {
        $user = $request->user();
        if ($user?->role !== 'teacher') {
            return [];
        }

        $refused = [];
        foreach (['intro_image_media_file_id', 'intro_video_media_file_id', 'intro_document_media_file_id'] as $field) {
            $mediaId = (int) ($input[$field] ?? 0);
            if ($mediaId < 1 || ($template && (int) $template->{$field} === $mediaId)) {
                continue;
            }
            if (! app(MediaShareService::class)->visibleToTeacher($customerId, (int) $user->id)->where('media_files.id', $mediaId)->exists()) {
                $refused[] = $field;
            }
        }

        return $refused;
    }

    private function hasIntroductionVideoReplacement(
        Request $request,
        array $validated,
        object $template
    ): bool {
        if ($request->hasFile('intro_video_file')) {
            return true;
        }

        $source = $validated['intro_video_source'] ?? null;
        if ($source !== $template->intro_video_source) {
            return $source !== null;
        }

        return match ($source) {
            'upload' => ! empty($validated['intro_video_media_file_id'])
                && (int) $validated['intro_video_media_file_id']
                    !== (int) $template->intro_video_media_file_id,
            'embed' => ($validated['intro_video_embed_url'] ?? null)
                !== $template->intro_video_embed_url,
            default => false,
        };
    }

    /**
     * A newly picked introduction Media must be ready. The Media already in the slot
     * is accepted in any live state: while it is still being processed the slot shows
     * nothing, yet the form posts its id back, and refusing it would make every save of
     * the Template fail until processing ends (or forever when it failed).
     */
    private function introductionMediaRule(int $customerId, ?int $templateId, string $fileType): array
    {
        $column = 'intro_'.$fileType.'_media_file_id';
        $currentId = $templateId === null ? null : DB::table('core_course_templates')
            ->where('customer_id', $customerId)->where('id', $templateId)->value($column);

        return [
            'nullable',
            'integer',
            Rule::exists('media_files', 'id')
                ->where(fn ($query) => $query
                    ->where('customer_id', $customerId)
                    ->where('file_type', $fileType)
                    ->where(fn ($state) => $state->where('status', 'ready')
                        ->when($currentId !== null, fn ($kept) => $kept->orWhere('id', (int) $currentId)))),
        ];
    }

    private function validationRules(int $customerId, ?int $templateId = null): array
    {
        return [
            'category_id' => [
                'required',
                'integer',
                Rule::exists('core_course_categories', 'id')
                    ->where(fn ($query) => $query->where('customer_id', $customerId)),
            ],
            'title' => ['required', 'string', 'max:255'],
            // Chosen when the Template is created; an edit may omit it to keep the stored type (ADR-0022).
            'course_type' => [$templateId === null ? 'required' : 'nullable', Rule::in(CourseType::SELECTABLE)],
            'short_description' => ['nullable', 'string', 'max:500'],
            'description' => ['nullable', 'string'],
            'publisher_name' => ['required', 'string', 'max:255'],
            'intro_video_source' => ['nullable', Rule::in(['upload', 'embed'])],
            'intro_image_media_file_id' => $this->introductionMediaRule($customerId, $templateId, 'image'),
            'intro_video_media_file_id' => $this->introductionMediaRule($customerId, $templateId, 'video'),
            'intro_video_embed_url' => ['nullable', 'string', 'max:2048'],
            'intro_video_provider' => [
                'nullable',
                Rule::in(['youtube', 'vimeo']),
            ],
            'intro_document_media_file_id' => $this->introductionMediaRule($customerId, $templateId, 'document'),
            'remove_intro_image' => ['nullable', 'boolean'],
            'remove_intro_video' => ['nullable', 'boolean'],
            'remove_intro_document' => ['nullable', 'boolean'],
            'difficulty_level' => [
                'nullable',
                Rule::in(['beginner', 'intermediate', 'advanced']),
            ],
            'estimated_minutes_per_lesson' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'estimated_lesson_count' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'meta_title' => ['nullable', 'string', 'max:255'],
            'meta_description' => ['nullable', 'string', 'max:500'],
            'meta_keywords' => ['nullable', 'string', 'max:500'],
            'status' => [
                'required',
                Rule::in(CourseTemplateStatus::EDITABLE_VALUES),
            ],
            'intro_image_file' => [
                'nullable',
                'file',
                'max:'.UploadLimit::effectiveKilobytes(),
            ],
            'intro_video_file' => [
                'nullable',
                'file',
                'max:'.UploadLimit::effectiveVideoKilobytes(),
            ],
            'intro_document_file' => [
                'nullable',
                'file',
                'max:'.UploadLimit::effectiveKilobytes(),
            ],
        ];
    }

    private function requiredFields(int $customerId, ?int $templateId = null): array
    {
        return array_values(array_diff(array_keys(array_filter(
            $this->validationRules($customerId, $templateId),
            fn (array $rules): bool => in_array('required', $rules, true)
        ))));
    }

    private function templateValues(array $validated, array $extra = []): array
    {
        return array_merge([
            'category_id' => $validated['category_id'] ?? null,
            'title' => $validated['title'],
            'short_description' => $validated['short_description'] ?? null,
            'description' => $validated['description'] ?? null,
            'publisher_name' => $validated['publisher_name'] ?? null,
            'intro_image_media_file_id' => ($validated['remove_intro_image'] ?? false) ? null : ($validated['intro_image_media_file_id'] ?? null),
            'intro_video_source' => ($validated['remove_intro_video'] ?? false) ? null : ($validated['intro_video_source'] ?? null),
            'intro_video_media_file_id' => ($validated['remove_intro_video'] ?? false) ? null : ($validated['intro_video_media_file_id'] ?? null),
            'intro_video_embed_url' => ($validated['remove_intro_video'] ?? false) ? null : ($validated['intro_video_embed_url'] ?? null),
            'intro_video_provider' => ($validated['remove_intro_video'] ?? false) ? null : ($validated['intro_video_provider'] ?? null),
            'intro_document_media_file_id' => ($validated['remove_intro_document'] ?? false) ? null : ($validated['intro_document_media_file_id'] ?? null),
            'course_type' => $validated['course_type'],
            'difficulty_level' => $validated['difficulty_level'] ?? null,
            'estimated_minutes_per_lesson' => $validated['estimated_minutes_per_lesson'] ?? null,
            'estimated_lesson_count' => $validated['estimated_lesson_count'] ?? null,
            'meta_title' => $validated['meta_title'] ?? null,
            'meta_description' => $validated['meta_description'] ?? null,
            'meta_keywords' => $validated['meta_keywords'] ?? null,
            'status' => $validated['status'],
            'sort_order' => $validated['sort_order'],
        ], $extra);
    }

    /** Whether a save changed any Template field that CourseTemplatePublishingService copies into a Version. */
    private function snapshotFieldsChanged(object $before, object $after): bool
    {
        // `scheduled` and `blended` are one type (ADR-0022 Amendment 1.1).
        if (! CourseType::same($before->course_type, $after->course_type)) {
            return true;
        }

        foreach ([
            'category_id', 'title', 'short_description', 'description', 'publisher_name',
            'intro_image_media_file_id', 'intro_video_source', 'intro_video_media_file_id', 'intro_video_embed_url',
            'intro_video_provider', 'intro_document_media_file_id', 'difficulty_level', 'estimated_minutes_per_lesson',
            'estimated_lesson_count', 'meta_title', 'meta_description', 'meta_keywords',
        ] as $field) {
            if ((string) $before->{$field} !== (string) $after->{$field}) {
                return true;
            }
        }

        return false;
    }

    private function withoutMissingSeoValues(Request $request, array $values): array
    {
        foreach (['meta_title', 'meta_description', 'meta_keywords'] as $field) {
            if (! $request->has($field)) {
                unset($values[$field]);
            }
        }

        return $values;
    }

    private function categories()
    {
        return DB::table('core_course_categories')
            ->where('customer_id', $this->customerId())
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
    }

    private function nextSortOrder(int $customerId, int $categoryId): int
    {
        $category = DB::table('core_course_categories')
            ->where('customer_id', $customerId)
            ->where('id', $categoryId)
            ->lockForUpdate()
            ->first(['id']);

        abort_if(! $category, 404);

        $maximum = DB::table('core_course_templates')
            ->where('customer_id', $customerId)
            ->where('category_id', $categoryId)
            ->max('sort_order');

        return $maximum === null ? 1 : (int) $maximum + 1;
    }

    private function sections(int $customerId, int $templateId)
    {
        return DB::table('core_course_template_sections as sections')
            ->where('sections.customer_id', $customerId)
            ->where('sections.template_id', $templateId)
            ->orderBy('sections.parent_section_id')
            ->orderBy('sections.display_order')
            ->orderBy('sections.id')
            ->select('sections.*')
            ->get();
    }

    private function lessonsBySection(int $customerId, int $templateId)
    {
        return DB::table('core_course_template_lessons')
            ->where('customer_id', $customerId)
            ->where('template_id', $templateId)
            ->whereNotNull('template_section_id')
            ->orderBy('template_section_id')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->groupBy('template_section_id');
    }

    private function directLessons(int $customerId, int $templateId)
    {
        return DB::table('core_course_template_lessons')
            ->where('customer_id', $customerId)
            ->where('template_id', $templateId)
            ->whereNull('template_section_id')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    /**
     * Why a lesson of this template cannot be deleted (lesson id => message): it still has activities, or another
     * lesson unlocks after it. The delete button of such a lesson is disabled with the reason.
     *
     * @return array<int, string>
     */
    private function lessonDeleteBlockers(int $customerId, int $templateId, $activitiesByLesson): array
    {
        $referenced = DB::table('core_course_template_lesson_prerequisites')
            ->where('customer_id', $customerId)
            ->where('template_id', $templateId)
            ->pluck('prerequisite_lesson_id')
            ->merge(
                DB::table('core_course_template_lessons')
                    ->where('customer_id', $customerId)
                    ->where('template_id', $templateId)
                    ->whereNotNull('unlock_after_lesson_id')
                    ->pluck('unlock_after_lesson_id')
            )
            ->map(static fn ($id): int => (int) $id);

        $blockers = [];
        foreach ($referenced as $lessonId) {
            $blockers[$lessonId] = __('lf.LF_course_template_lesson_delete_blocked_referenced');
        }
        foreach ($activitiesByLesson as $lessonId => $activities) {
            if (count($activities) > 0) {
                $blockers[(int) $lessonId] = __('lf.LF_course_template_lesson_delete_blocked_activities');
            }
        }

        $unlockOrder = app(CourseTemplateLessonUnlockOrder::class);
        foreach ([false, true] as $sectioned) {
            $firstLessonId = (int) ($unlockOrder->orderedLessons($customerId, $templateId, $sectioned ? 0 : null)->first()?->id ?? 0);
            $violation = $firstLessonId
                ? $unlockOrder->deleteViolation($customerId, $templateId, $firstLessonId, $sectioned)
                : null;

            if ($violation !== null) {
                $blockers[$firstLessonId] ??= $violation;
            }
        }

        return $blockers;
    }

    /**
     * Activities that cannot be deleted because another activity unlocks after them (activity id => message).
     *
     * @return array<int, string>
     */
    private function activityDeleteBlockers(int $customerId, int $templateId): array
    {
        $blockers = [];

        foreach (DB::table('core_course_template_activities')
            ->where('customer_id', $customerId)
            ->where('template_id', $templateId)
            ->whereNotNull('unlock_after_activity_id')
            ->pluck('unlock_after_activity_id') as $activityId) {
            $blockers[(int) $activityId] = __('lf.LF_course_template_activity_delete_blocked_unlock');
        }

        return $blockers;
    }

    private function activitiesByLesson(int $customerId, int $templateId)
    {
        $activities = DB::table('core_course_template_activities')
            ->where('customer_id', $customerId)
            ->where('template_id', $templateId)
            ->orderBy('template_lesson_id')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $activityIds = $activities->pluck('id')->map(static fn ($id): int => (int) $id);
        $structuredUsages = DB::table('media_file_usages')
            ->where('customer_id', $customerId)
            ->where('owner_type', 'course_activity')
            ->where('usage_type', 'document')
            ->where('status', 'active')
            ->whereIn('owner_id', $activityIds)
            ->orderByDesc('id')
            ->get()
            ->filter(static function (object $usage): bool {
                $metadata = json_decode((string) ($usage->metadata ?? ''), true);

                return (bool) ($metadata['structured_extraction'] ?? false);
            })
            ->unique('owner_id')
            ->keyBy('owner_id');

        $structuredJobs = DB::table('media_processing_jobs')
            ->where('customer_id', $customerId)
            ->where('job_type', 'structured_extraction')
            ->whereIn('media_file_id', $structuredUsages->pluck('media_file_id'))
            ->orderByDesc('id')
            ->get()
            ->unique('media_file_id')
            ->keyBy('media_file_id');

        $speechUsages = DB::table('media_file_usages')
            ->where('customer_id', $customerId)
            ->where('owner_type', 'course_activity')
            ->whereIn('usage_type', ['audio', 'video'])
            ->where('status', 'active')
            ->whereIn('owner_id', $activities->pluck('id'))
            ->orderByDesc('id')
            ->get()
            ->unique('owner_id')
            ->keyBy('owner_id');
        $speechJobs = DB::table('media_processing_jobs')
            ->where('customer_id', $customerId)
            ->where('job_type', 'speech_to_text')
            ->whereIn('media_file_id', $speechUsages->pluck('media_file_id'))
            ->orderByDesc('id')
            ->get()
            ->unique('media_file_id')
            ->keyBy('media_file_id');
        $videoJobs = DB::table('media_processing_jobs')
            ->where('customer_id', $customerId)
            ->whereIn('job_type', ['speech_to_text', 'frame_ocr', 'caption'])
            ->whereIn('media_file_id', $speechUsages->where('usage_type', 'video')->pluck('media_file_id'))
            ->orderByDesc('id')
            ->get()
            ->unique(static fn (object $job): string => $job->media_file_id.':'.$job->job_type)
            ->groupBy('media_file_id');

        return $activities
            ->map(function (object $activity) use ($customerId, $structuredUsages, $structuredJobs, $speechUsages, $speechJobs, $videoJobs): object {
                $activity->view_kind = 'readonly';
                $activity->view_url = null;
                $activity->view_mime_type = null;
                $activity->view_behavior = 'readonly';
                $activity->structured_extraction_status = null;
                $activity->structured_extraction_error_code = null;
                $activity->speech_to_text_status = null;
                $activity->speech_to_text_error_code = null;
                $activity->board_preview = null;

                $structuredUsage = $structuredUsages->get($activity->id);
                if ($structuredUsage !== null) {
                    $structuredJob = $structuredJobs->get($structuredUsage->media_file_id);
                    $activity->structured_extraction_status = $this->jobStatus($structuredJob)
                        ?? (now()->subMinutes(2)->lte($structuredUsage->created_at) ? 'initializing' : 'absent');
                    $activity->structured_extraction_error_code = $structuredJob?->error_code;
                }
                $speechUsage = $speechUsages->get($activity->id);
                if ($speechUsage !== null) {
                    $speechMetadata = json_decode((string) ($speechUsage->metadata ?? ''), true);
                    $speechMetadata = is_array($speechMetadata) ? $speechMetadata : [];
                    $speechToTextRequested = array_key_exists('speech_to_text_requested', $speechMetadata)
                        ? (bool) $speechMetadata['speech_to_text_requested']
                        : (! array_key_exists('speech_to_text', $speechMetadata) || (bool) $speechMetadata['speech_to_text']);
                    $speechToTextEligible = (bool) ($speechMetadata['speech_to_text'] ?? $speechToTextRequested);
                    $speechJob = $speechJobs->get($speechUsage->media_file_id);
                    // Khong co job KHAC voi job dang cho. Bao `pending` khi chua
                    // tung co job nao la noi sai: admin se refresh mai mot thu
                    // khong bao gio toi. Cung loai loi ma `structure_unavailable`
                    // sinh ra de chan — su vang mat khong duoc doc thanh mot
                    // trang thai da biet.
                    if (! $speechToTextRequested) {
                        $activity->speech_to_text_status = 'disabled';
                    } elseif ($activity->activity_type === 'video' && $speechToTextEligible) {
                        [$activity->speech_to_text_status, $activity->speech_to_text_error_code]
                            = $this->aggregateVideoProcessingStatus($videoJobs->get($speechUsage->media_file_id, collect()));
                    } else {
                        $activity->speech_to_text_status = $this->jobStatus($speechJob)
                            ?? (! $speechToTextEligible ? 'unqualified' : 'absent');
                        $activity->speech_to_text_error_code = $speechJob?->error_code;
                    }
                }

                if (in_array($activity->activity_type, ['embedded_video', 'external_link', 'live_class'], true)) {
                    $activity->view_url = $this->safeExternalUrl(
                        $activity->external_video_url ?? $activity->external_link_url ?? $activity->live_class_url
                    );
                    $activity->view_kind = $activity->view_url
                        ? 'external'
                        : 'none';
                    $activity->view_behavior = $activity->view_url
                        ? 'new_tab'
                        : 'none';

                    return $activity;
                }

                $media = $this->mediaService
                    ->getOwnerMedia('course_activity', (int) $activity->id)
                    ->first();

                if ($media && $media->status === 'ready' && $activity->activity_type === 'document') {
                    // Board PDF of an Office file (LF-Media-Processing-Contract § Document board preview).
                    $activity->board_preview = app(DocumentBoardPreview::class)->state($customerId, $media);
                }

                if ($media && $media->status === 'ready') {
                    // A route, not a signed URL: those expire in minutes, and this page stays open much longer.
                    $activity->view_url = route(
                        $this->routePrefix(request()).'.activities.media.preview',
                        [$activity->template_id, $activity->id, $activity->activity_type, $media->id]
                    );
                    $activity->view_kind = 'media';
                    $activity->view_mime_type = $media->mime_type;
                    $activity->view_behavior = in_array(
                        $activity->activity_type,
                        ['video', 'audio'],
                        true
                    )
                        ? 'popup'
                        : 'new_tab';
                } elseif (in_array(
                    $activity->activity_type,
                    ['video', 'audio', 'document'],
                    true
                )) {
                    $activity->view_kind = 'none';
                }

                return $activity;
            })
            ->groupBy('template_lesson_id');
    }

    /** A cancelled job (the file was detached before it ran) will never run: read as no job at all. */
    private function jobStatus(?object $job): ?string
    {
        return $job === null || $job->status === 'cancelled' ? null : $job->status;
    }

    /** @return array{string, ?string} */
    private function aggregateVideoProcessingStatus(Collection $jobs): array
    {
        $byType = $jobs->keyBy('job_type');
        $speech = $byType->get('speech_to_text');
        if ($this->jobStatus($speech) === null) {
            return ['absent', null];
        }
        foreach (['speech_to_text', 'frame_ocr', 'caption'] as $type) {
            $job = $byType->get($type);
            if ($job?->status === 'failed') {
                return ['failed', $job->error_code];
            }
        }
        if ($jobs->contains(fn (object $job): bool => $job->status === 'processing')) {
            return ['processing', null];
        }
        if ($jobs->contains(fn (object $job): bool => $job->status === 'pending')) {
            return ['pending', null];
        }
        if ($speech->status === 'ready'
            && $byType->get('caption')?->status === 'ready'
            && ($byType->get('frame_ocr') === null || $byType->get('frame_ocr')->status === 'ready')) {
            return ['ready', null];
        }
        // A step of the chain was cancelled and nothing is left to run: waiting for it would never end.
        if ($jobs->contains(fn (object $job): bool => $job->status === 'cancelled')) {
            return ['absent', null];
        }

        return ['pending', null];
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

    private function teacherAssignments(int $customerId, int $templateId)
    {
        return DB::table(
            'core_course_template_teachers as assignments'
        )
            ->join('users as teachers', function ($join) use (
                $customerId
            ): void {
                $join->on('teachers.id', '=', 'assignments.teacher_id')
                    ->where('teachers.customer_id', '=', $customerId)
                    ->where('teachers.role', '=', 'teacher');
            })
            ->where('assignments.customer_id', $customerId)
            ->where('assignments.template_id', $templateId)
            ->orderBy('assignments.sort_order')
            ->orderBy('assignments.id')
            ->select(
                'assignments.*',
                'teachers.name as teacher_name',
                'teachers.email as teacher_email'
            )
            ->get();
    }

    private function versionsQuery(int $customerId, int $templateId)
    {
        return DB::table('core_course_template_versions as versions')
            ->leftJoin('users as publishers', function ($join) use (
                $customerId
            ): void {
                $join->on('publishers.id', '=', 'versions.published_by')
                    ->where('publishers.customer_id', '=', $customerId);
            })
            ->where('versions.customer_id', $customerId)
            ->where('versions.template_id', $templateId)
            ->orderByDesc('versions.version_number')
            ->select(
                'versions.*',
                'publishers.name as published_by_name'
            );
    }

    private function syncIntroductionMedia(
        Request $request,
        int $templateId,
        array $validated
    ): void {
        $values = [];
        foreach ([
            'intro_image' => ['field' => 'intro_image_file', 'type' => 'image', 'column' => 'intro_image_media_file_id'],
            'intro_video' => ['field' => 'intro_video_file', 'type' => 'video', 'column' => 'intro_video_media_file_id'],
            'intro_document' => ['field' => 'intro_document_file', 'type' => 'document', 'column' => 'intro_document_media_file_id'],
        ] as $usage => $definition) {
            $remove = (bool) ($validated['remove_'.$usage] ?? false);
            $mediaId = $remove ? null : ($validated[$definition['column']] ?? null);
            if ($request->hasFile($definition['field'])) {
                $mediaId = $this->uploadIntroductionMedia($request, $templateId, $definition['field'], $definition['type'], $usage);
            } elseif ($mediaId) {
                $this->assertIntroductionPickStillUsable($request, $templateId, (int) $mediaId, $usage, $definition['column']);
            }
            if ($mediaId) {
                $this->mediaService->attachUsage((int) $mediaId, 'course_template', $templateId, $usage);
            }
            // The slot holds one Media: whatever it held before and is not kept is let go.
            foreach ($this->mediaService->getOwnerMedia('course_template', $templateId, $usage) as $media) {
                if ((int) $media->id !== (int) $mediaId) {
                    $this->mediaService->detachUsage((int) $media->id, 'course_template', $templateId, $usage);
                }
            }
            $values[$definition['column']] = $mediaId;
        }

        if (($validated['intro_video_source'] ?? null) !== 'upload') {
            $values['intro_video_media_file_id'] = null;
            $this->detachOwnerMedia($templateId, 'intro_video');
        }

        DB::table('core_course_templates')
            ->where('customer_id', $this->customerId())
            ->where('id', $templateId)
            ->update([
                ...$values,
                'updated_at' => now(),
            ]);
    }

    /**
     * A Media newly picked from the library for an intro slot, inside the save transaction: take the share lock and
     * check again, so a revocation committed after the form was validated is seen and the new use cannot slip past it
     * (ADR-0021 D7). A Media the slot already uses is kept as is.
     */
    private function assertIntroductionPickStillUsable(Request $request, int $templateId, int $mediaId, string $usage, string $field): void
    {
        $customerId = $this->customerId();
        $kept = DB::table('media_file_usages')->where('customer_id', $customerId)->where('media_file_id', $mediaId)
            ->where('owner_type', 'course_template')->where('owner_id', $templateId)->where('usage_type', $usage)
            ->where('status', 'active')->exists();
        if ($kept) {
            return;
        }

        if (! app(MediaShareService::class)->lockForAttach($customerId, $mediaId, $request->user())) {
            throw ValidationException::withMessages([$field => __('validation.exists', ['attribute' => str_replace('_', ' ', $field)])]);
        }
    }

    private function uploadIntroductionMedia(
        Request $request,
        int $templateId,
        string $field,
        string $fileType,
        string $usageType
    ): int {
        $mediaFile = $this->mediaService->upload(
            $request->file($field),
            [
                'file_type' => $fileType,
                'module' => 'course',
                'entity_type' => 'templates',
                'entity_id' => $templateId,
                'purpose' => $usageType,
                'display_name' => $request->input('title'),
            ],
            (int) $request->user()->id
        );

        $this->mediaService->attachUsage(
            (int) $mediaFile->id,
            'course_template',
            $templateId,
            $usageType
        );

        return (int) $mediaFile->id;
    }

    private function detachOwnerMedia(int $templateId, string $usageType): void
    {
        foreach (
            $this->mediaService->getOwnerMedia(
                'course_template',
                $templateId,
                $usageType
            ) as $media
        ) {
            $this->mediaService->detachUsage(
                (int) $media->id,
                'course_template',
                $templateId,
                $usageType
            );
        }
    }

    /**
     * Current intro image/video/document with their thumbnails, as the information form needs them.
     *
     * @return array<string, mixed>
     */
    private function introductionMediaViewData(object $template, int $customerId, string $routePrefix, object $publishReadiness): array
    {
        $id = (int) $template->id;
        $introImageMedia = $this->mediaFile($template->intro_image_media_file_id, $id, 'image', $routePrefix);
        $introVideoMedia = $this->mediaFile($template->intro_video_media_file_id, $id, 'video', $routePrefix);
        $introDocumentMedia = $this->mediaFile($template->intro_document_media_file_id, $id, 'document', $routePrefix);
        $introVideoEmbedUrl = $template->intro_video_source === 'embed'
            && $template->intro_video_embed_url
            && ! $publishReadiness->blockers()->contains(
                fn (object $issue): bool => $issue->code === 'video_state'
            )
                ? $this->trustedVideoUrls->embedUrl($template->intro_video_embed_url)
                : null;

        return [
            'introImageMedia' => $introImageMedia,
            'introVideoMedia' => $introVideoMedia,
            'introDocumentMedia' => $introDocumentMedia,
            'introVideoEmbedUrl' => $introVideoEmbedUrl,
            'introImageThumbnail' => $this->mediaThumbnails->image($introImageMedia),
            'introVideoThumbnail' => $template->intro_video_source === 'embed'
                ? $this->mediaThumbnails->embeddedVideo(
                    $introVideoEmbedUrl ? $template->intro_video_embed_url : null
                )
                : $this->mediaThumbnails->uploadedVideo($introVideoMedia),
            'introDocumentThumbnail' => $this->mediaThumbnails->document($introDocumentMedia),
        ];
    }

    private function mediaFile(
        ?int $mediaFileId,
        int $templateId,
        string $slot,
        string $routePrefix
    ): ?object {
        if (! $mediaFileId) {
            return null;
        }

        $usageType = match ($slot) {
            'image' => 'intro_image',
            'video' => 'intro_video',
            'document' => 'intro_document',
        };
        $fileType = match ($slot) {
            'image' => 'image',
            'video' => 'video',
            'document' => 'document',
        };
        $customerId = $this->customerId();
        $media = DB::table('media_files as media')
            ->join('media_file_usages as usages', function ($join) use (
                $customerId,
                $templateId,
                $usageType
            ): void {
                $join->on('usages.media_file_id', '=', 'media.id')
                    ->where('usages.customer_id', $customerId)
                    ->where('usages.owner_type', 'course_template')
                    ->where('usages.owner_id', $templateId)
                    ->where('usages.usage_type', $usageType)
                    ->where('usages.status', 'active');
            })
            ->where('media.customer_id', $customerId)
            ->where('media.id', $mediaFileId)
            ->where('media.file_type', $fileType)
            ->where('media.status', 'ready')
            ->select('media.*')
            ->first();

        if (! $media) {
            return null;
        }

        $media->signed_url = route(
            $routePrefix.'.media.preview',
            [$templateId, $slot, $media->id]
        );

        return $media;
    }

    private function findTemplate(int $customerId, int $id): object
    {
        $template = DB::table('core_course_templates')
            ->where('customer_id', $customerId)
            ->where('id', $id)
            ->first();

        abort_if(! $template, 404);
        $this->authorizeTemplateAccess($customerId, $template);

        return $template;
    }

    /** Only an admin deletes a Template; teachers work on it through their assignment (Owner decision 2026-11-10). */
    private function mayDeleteTemplate(object $template): bool
    {
        return request()->user()?->role === 'customer_admin';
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

    /**
     * What still hangs on each template: reason => count, per template id. A template with any entry cannot be
     * deleted (structure, versions, products that use it, learning mappings).
     *
     * @param  array<int, int>  $templateIds
     * @return array<int, array<string, int>>
     */
    private function deletionBlockers(int $customerId, array $templateIds): array
    {
        $blockers = [];

        foreach ([
            'sections' => 'core_course_template_sections',
            'lessons' => 'core_course_template_lessons',
            'activities' => 'core_course_template_activities',
            'versions' => 'core_course_template_versions',
            'products' => 'core_course_product_items',
            'mappings' => 'core_course_template_learning_mapping_intents',
        ] as $reason => $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            $counts = DB::table($table)
                ->where('customer_id', $customerId)
                ->whereIn('template_id', $templateIds)
                ->selectRaw('template_id, count(*) as aggregate')
                ->groupBy('template_id')
                ->pluck('aggregate', 'template_id');

            foreach ($counts as $templateId => $count) {
                $blockers[(int) $templateId][$reason] = (int) $count;
            }
        }

        return $blockers;
    }

    /**
     * @param  array<string, int>  $reasons
     */
    private function deletionBlockMessage(array $reasons): string
    {
        $reason = array_key_first($reasons);

        return __('lf.LF_course_template_delete_blocked_'.$reason, ['count' => $reasons[$reason]]);
    }

    private function customerId(): int
    {
        $customerId = TenantContext::customerId();

        abort_if(! $customerId, 404);

        return $customerId;
    }

    private function routePrefix(Request $request): string
    {
        return match ($request->user()?->role) {
            'customer_admin' => 'admin.course-templates',
            'teacher' => 'teacher.course-templates',
            default => abort(403),
        };
    }
}
