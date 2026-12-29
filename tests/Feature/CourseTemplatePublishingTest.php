<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\CourseTemplatePublishingService;
use App\Services\CourseTemplatePublishReadinessService;
use App\Services\MediaService;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

class CourseTemplatePublishingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.url' => 'https://localhost',
            'app.base_domain' => 'localhost',
            'app.tenant_scheme' => 'https',
        ]);
        Storage::fake('media_local');

        Carbon::setTestNow('2026-07-04 09:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_course_template_lifecycle_routes_are_registered_for_admin_only(): void
    {
        $this->assertTrue(Route::has('admin.course-templates.publish'));
        $this->assertTrue(Route::has('admin.course-templates.archive'));
        $this->assertTrue(Route::has('admin.course-templates.versions.show'));
        $this->assertTrue(Route::has('admin.course-templates.versions.duplicate-to-draft'));

        $this->assertFalse(Route::has('teacher.course-templates.publish'));
        $this->assertFalse(Route::has('teacher.course-templates.archive'));
        $this->assertFalse(Route::has('teacher.course-templates.versions.show'));
        $this->assertFalse(Route::has('teacher.course-templates.versions.duplicate-to-draft'));
    }

    public function test_version_content_tab_labels_and_empty_states_are_localized(): void
    {
        app()->setLocale('en');
        $this->assertSame('Independent lessons', __('lf.LF_course_template_structure_tab_direct'));
        $this->assertSame('Organize by section', __('lf.LF_course_template_structure_tab_sections'));
        $this->assertSame('No direct lessons.', __('lf.LF_version_detail_no_direct_lessons'));
        $this->assertSame('No sections.', __('lf.LF_version_detail_no_sections'));
        $this->assertSame(
            'This version has no content organized into sections.',
            __('lf.LF_version_detail_no_sections_help')
        );

        app()->setLocale('vi');
        $this->assertSame('Bài học độc lập', __('lf.LF_course_template_structure_tab_direct'));
        $this->assertSame('Chia theo phần', __('lf.LF_course_template_structure_tab_sections'));
        $this->assertSame('Chưa có bài học độc lập.', __('lf.LF_version_detail_no_direct_lessons'));
        $this->assertSame('Chưa có phần học.', __('lf.LF_version_detail_no_sections'));
        $this->assertSame(
            'Phiên bản này không có nội dung được tổ chức theo phần.',
            __('lf.LF_version_detail_no_sections_help')
        );
    }

    public function test_only_active_working_template_status_can_publish(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin', 'Status Admin');

        foreach (['draft', 'active', 'inactive', 'archived'] as $status) {
            $templateId = $this->createTemplate(
                $customerId,
                $admin->id,
                ucfirst($status).' Status Course'
            );
            DB::table('core_course_templates')
                ->where('id', $templateId)
                ->update(['status' => $status]);
            $lessonId = $this->createLesson(
                $customerId,
                $templateId,
                null,
                ucfirst($status).' Lesson',
                0,
                $admin->id
            );
            $this->createActivity(
                $customerId,
                $templateId,
                $lessonId,
                ucfirst($status).' Activity',
                0,
                $admin->id
            );

            $editUrl = "https://tenant-a.localhost/admin/course-templates/{$templateId}/edit?tab=publish";
            $publishUrl = "https://tenant-a.localhost/admin/course-templates/{$templateId}/publish";
            $readiness = $this->actingAs($admin)->get($editUrl)->assertOk();

            if ($status === 'active') {
                $readiness
                    ->assertDontSee('data-readiness-code="template_status"', false)
                    ->assertDontSee('aria-describedby="course-template-publish-disabled-help"', false);

                // ADR-0022: an Activity that does not fit the course type blocks publish.
                DB::table('core_course_templates')->where('id', $templateId)->update(['course_type' => 'self_paced']);
                $activityRows = DB::table('core_course_template_activities')->where('template_id', $templateId);
                $activityRows->update(['available_anytime' => false, 'available_during_session' => true]);
                $this->actingAs($admin)->get($editUrl)->assertOk()
                    ->assertSee('data-readiness-code="activity_course_type"', false);
                $this->actingAs($admin)->from($editUrl)->post($publishUrl)->assertSessionHasErrors();
                $this->assertDatabaseMissing('core_course_template_versions', ['template_id' => $templateId]);
                DB::table('core_course_template_activities')->where('template_id', $templateId)
                    ->update(['available_anytime' => true, 'available_during_session' => false]);
                // A lesson with two live sessions (data from before the one-per-lesson rule) blocks publish.
                DB::table('core_course_templates')->where('id', $templateId)->update(['course_type' => 'blended']);
                $liveIds = [];
                foreach ([1, 2] as $order) {
                    $liveIds[] = DB::table('core_course_template_activities')->insertGetId([
                        'customer_id' => $customerId, 'template_id' => $templateId, 'template_lesson_id' => $lessonId,
                        'title' => 'Live '.$order, 'sort_order' => $order, 'activity_type' => 'live_class',
                        'duration_seconds' => 0, 'estimated_duration_seconds' => 600, 'is_required' => true,
                        'completion_rule' => 'join', 'is_preview' => false, 'unlock_rule' => 'none',
                        'available_anytime' => false, 'available_during_session' => true,
                        'created_by' => $admin->id, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
                $this->actingAs($admin)->get($editUrl)->assertOk()
                    ->assertSee('data-readiness-code="lesson_live_class_multiple"', false)
                    ->assertSee(__('lf.LF_course_template_publish_integrity_lesson_live_class_multiple', ['lesson' => ucfirst($status).' Lesson']));
                $this->actingAs($admin)->from($editUrl)->post($publishUrl)->assertSessionHasErrors();
                $this->assertDatabaseMissing('core_course_template_versions', ['template_id' => $templateId]);
                DB::table('core_course_template_activities')->whereIn('id', $liveIds)->delete();
                // A live session set to a phase other than "during the session" (data from before that rule) blocks publish.
                $earlyLiveId = DB::table('core_course_template_activities')->insertGetId([
                    'customer_id' => $customerId, 'template_id' => $templateId, 'template_lesson_id' => $lessonId,
                    'title' => 'Early live', 'sort_order' => 1, 'activity_type' => 'live_class',
                    'duration_seconds' => 0, 'estimated_duration_seconds' => 600, 'is_required' => true,
                    'completion_rule' => 'join', 'is_preview' => false, 'unlock_rule' => 'none',
                    'available_anytime' => false, 'available_before_session' => true, 'available_during_session' => true,
                    'created_by' => $admin->id, 'created_at' => now(), 'updated_at' => now(),
                ]);
                $this->actingAs($admin)->get($editUrl)->assertOk()
                    ->assertSee('data-readiness-code="activity_live_class_phase"', false)
                    ->assertSee(__('lf.LF_course_template_publish_integrity_activity_live_class_phase', [
                        'activity' => 'Early live', 'lesson' => ucfirst($status).' Lesson',
                    ]));
                $this->actingAs($admin)->from($editUrl)->post($publishUrl)->assertSessionHasErrors();
                $this->assertDatabaseMissing('core_course_template_versions', ['template_id' => $templateId]);
                DB::table('core_course_template_activities')->where('id', $earlyLiveId)->delete();
                DB::table('core_course_templates')->where('id', $templateId)->update(['course_type' => 'self_paced']);

                $this->actingAs($admin)
                    ->from($editUrl)
                    ->post($publishUrl)
                    ->assertRedirect($editUrl)
                    ->assertSessionDoesntHaveErrors();
                // The type is frozen into the Version.
                $this->assertDatabaseHas('core_course_template_versions', [
                    'template_id' => $templateId,
                    'status' => 'published',
                    'course_type_snapshot' => 'self_paced',
                ]);
            } else {
                $statusLabel = __('lf.LF_course_template_common_'.$status);
                $blocker = $status === 'archived' ? 'Chương trình đã lưu trữ chỉ có thể xem nên không xuất bản được.' : "Chỉ chương trình học ở trạng thái Hoạt động mới có thể xuất bản. Trạng thái hiện tại là {$statusLabel}. Hãy đổi trạng thái trong tab Thông tin trước khi xuất bản.";
                $readiness
                    ->assertSee('data-readiness-code="template_status"', false)
                    ->assertSeeText($blocker);
                $this->actingAs($admin)
                    ->from($editUrl)
                    ->post($publishUrl)
                    ->assertRedirect($editUrl)
                    ->assertSessionHasErrors([
                        'publish' => $blocker,
                    ]);
                $this->assertDatabaseMissing('core_course_template_versions', [
                    'template_id' => $templateId,
                ]);
            }

            $this->assertDatabaseHas('core_course_templates', [
                'id' => $templateId,
                'status' => $status,
            ]);
        }
    }

    public function test_template_status_publish_blocker_is_localized(): void
    {
        app()->setLocale('en');
        $this->assertSame(
            'Only an Active program can be published. The current status is Draft. Change it in the Information tab before publishing.',
            __('lf.LF_course_template_publish_integrity_template_status', ['status' => 'Draft'])
        );
        $this->assertSame('1 error blocking publication', trans_choice('lf.LF_course_template_readiness_blocked_count', 1, ['count' => 1]));
        $this->assertSame('2 warnings — do not block publication', trans_choice('lf.LF_course_template_readiness_warning_count', 2, ['count' => 2]));
        $this->assertSame('Current Working Revision', __('lf.LF_course_template_publish_current_working'));

        app()->setLocale('vi');
        $this->assertSame(
            'Chỉ chương trình học ở trạng thái Hoạt động mới có thể xuất bản. Trạng thái hiện tại là Bản nháp. Hãy đổi trạng thái trong tab Thông tin trước khi xuất bản.',
            __('lf.LF_course_template_publish_integrity_template_status', ['status' => 'Bản nháp'])
        );
        $this->assertSame('1 lỗi đang chặn xuất bản', trans_choice('lf.LF_course_template_readiness_blocked_count', 1, ['count' => 1]));
        $this->assertSame('2 cảnh báo — không chặn xuất bản', trans_choice('lf.LF_course_template_readiness_warning_count', 2, ['count' => 2]));
        $this->assertSame('Bản chỉnh sửa hiện tại', __('lf.LF_course_template_publish_current_working'));
    }

    public function test_publish_rechecks_locked_status_after_readiness_render_and_ignores_forged_status(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin', 'Locked Status Admin');
        $templateId = $this->createTemplate($customerId, $admin->id, 'Locked Status Course');
        $lessonId = $this->createLesson($customerId, $templateId, null, 'Locked Status Lesson', 0, $admin->id);
        $this->createActivity($customerId, $templateId, $lessonId, 'Locked Status Activity', 0, $admin->id);
        $teacher = $this->createUser($customerId, 'teacher', 'Locked Status Teacher');
        $this->assignTeacher($customerId, $templateId, $teacher->id, $admin->id);
        $editUrl = "https://tenant-a.localhost/admin/course-templates/{$templateId}/edit?tab=publish";

        $this->actingAs($admin)->get($editUrl)
            ->assertOk()
            ->assertSeeText('Sẵn sàng xuất bản');

        DB::table('core_course_templates')->where('id', $templateId)->update([
            'status' => 'inactive',
        ]);

        $this->actingAs($admin)
            ->from($editUrl)
            ->post(
                "https://tenant-a.localhost/admin/course-templates/{$templateId}/publish",
                ['status' => 'active']
            )
            ->assertRedirect($editUrl)
            ->assertSessionHasErrors('publish');

        $this->assertDatabaseMissing('core_course_template_versions', [
            'template_id' => $templateId,
        ]);
        $this->assertDatabaseHas('core_course_templates', [
            'id' => $templateId,
            'status' => 'inactive',
        ]);

        $statusResponse = $this->actingAs($admin)->get($editUrl)
            ->assertOk()
            ->assertSeeText('Trạng thái chương trình chưa hợp lệ')
            ->assertSeeText('Đổi trạng thái')
            ->assertSee('?tab=information#status', false);
        $this->assertStringNotContainsString('lf.LF_', $statusResponse->getContent());
    }

    public function test_admin_archives_only_inactive_template_without_changing_published_version(): void
    {
        $customerId = $this->createTenant();
        $otherCustomerId = $this->createTenant('tenant-b');
        $admin = $this->createUser($customerId, 'customer_admin', 'Archive Admin');
        $teacher = $this->createUser($customerId, 'teacher', 'Archive Teacher');
        $otherAdmin = $this->createUser($otherCustomerId, 'customer_admin', 'Other Archive Admin');
        $templateId = $this->createTemplate($customerId, $admin->id, 'Archive Course');
        $lessonId = $this->createLesson($customerId, $templateId, null, 'Archive Lesson', 0, $admin->id);
        $this->createActivity($customerId, $templateId, $lessonId, 'Archive Activity', 0, $admin->id);
        $archiveUrl = "https://tenant-a.localhost/admin/course-templates/{$templateId}/archive";

        $this->actingAs($admin)->post(
            "https://tenant-a.localhost/admin/course-templates/{$templateId}/publish"
        )->assertRedirect();
        $versionBefore = DB::table('core_course_template_versions')
            ->where('template_id', $templateId)
            ->sole();

        $this->actingAs($admin)
            ->from("https://tenant-a.localhost/admin/course-templates/{$templateId}/edit")
            ->post($archiveUrl)
            ->assertSessionHasErrors('status');
        $this->assertDatabaseHas('core_course_templates', [
            'id' => $templateId,
            'status' => 'active',
        ]);

        DB::table('core_course_templates')->where('id', $templateId)->update([
            'status' => 'inactive',
        ]);
        $this->actingAs($admin)
            ->get("https://tenant-a.localhost/admin/course-templates/{$templateId}/edit")
            ->assertOk()
            ->assertSeeText('Lưu trữ chương trình')
            ->assertSee('data-lf-confirm=', false)
            ->assertDontSee('window.confirm', false)
            ->assertSee(':aria-busy="submitting"', false);

        $this->actingAs($teacher)->post($archiveUrl)->assertForbidden();

        $this->actingAs($admin)
            ->post($archiveUrl)
            ->assertRedirect('https://tenant-a.localhost/admin/course-templates');
        $this->assertDatabaseHas('core_course_templates', [
            'id' => $templateId,
            'status' => 'archived',
        ]);
        $this->assertEquals(
            $versionBefore,
            DB::table('core_course_template_versions')->where('id', $versionBefore->id)->sole()
        );
        $audit = DB::table('saas_audit_logs')
            ->where('customer_id', $customerId)
            ->where('action', 'course_template_archive')
            ->sole();
        $this->assertSame($admin->id, $audit->actor_id);
        $this->assertSame(
            ['template_id' => $templateId, 'status' => 'inactive'],
            json_decode($audit->before, true)
        );
        $this->assertSame(
            ['template_id' => $templateId, 'status' => 'archived'],
            json_decode($audit->after, true)
        );

        $archivedEdit = $this->actingAs($admin)
            ->get("https://tenant-a.localhost/admin/course-templates/{$templateId}/edit")
            ->assertOk()
            ->assertSeeText('Đã lưu trữ')
            ->assertDontSee('name="status"', false)
            ->assertDontSeeText('Lưu thay đổi');
        $this->assertStringNotContainsString('/archive', $archivedEdit->getContent());

        $otherTemplateId = $this->createTemplate(
            $otherCustomerId,
            $otherAdmin->id,
            'Other Tenant Archive Course'
        );
        DB::table('core_course_templates')->where('id', $otherTemplateId)->update([
            'status' => 'inactive',
        ]);
        $this->actingAs($admin)->post(
            "https://tenant-a.localhost/admin/course-templates/{$otherTemplateId}/archive"
        )->assertNotFound();
        $this->assertDatabaseHas('core_course_templates', [
            'id' => $otherTemplateId,
            'customer_id' => $otherCustomerId,
            'status' => 'inactive',
        ]);
    }

    public function test_version_content_reuses_authoring_visual_classes_without_parallel_tab_styles(): void
    {
        $authoringStructure = file_get_contents(resource_path(
            'views/course-template-sections/partials/list.blade.php'
        ));
        $authoringSections = file_get_contents(resource_path(
            'views/course-template-sections/partials/section-node.blade.php'
        ));
        $authoringLessons = file_get_contents(resource_path(
            'views/course-template-lessons/partials/list.blade.php'
        ));
        $version = file_get_contents(resource_path(
            'views/course-template-versions/partials/content-structure.blade.php'
        ));
        $versionSections = file_get_contents(resource_path(
            'views/course-template-versions/partials/section-node.blade.php'
        ));
        $versionLessons = file_get_contents(resource_path(
            'views/course-template-versions/partials/lesson.blade.php'
        ));
        foreach ([
            'course-template-section-card',
            'course-template-section-header',
            'course-template-structure-tabs',
            'course-template-structure-panel',
            'course-template-section-action-bar',
            'course-template-outline-sections',
        ] as $class) {
            $this->assertStringContainsString($class, $authoringStructure);
            $this->assertStringContainsString($class, $version);
        }
        $this->assertStringContainsString(
            'course-version-structure-header',
            $version
        );
        $this->assertStringNotContainsString(
            'course-version-structure-header',
            $authoringStructure
        );

        foreach ([
            'course-template-outline-section',
            'course-template-outline-section-header',
            'course-template-outline-section-title',
            'course-template-outline-children',
        ] as $class) {
            $this->assertStringContainsString($class, $authoringSections);
            $this->assertStringContainsString($class, $versionSections);
        }

        foreach ([
            'course-template-lesson-panel',
            'course-template-lesson-list',
            'course-template-lesson-item',
            'course-template-lesson-summary',
            'course-template-activity-panel',
            'course-template-activity-list',
            'course-template-activity-item',
            'course-template-activity-identity',
        ] as $class) {
            $this->assertStringContainsString($class, $authoringLessons);
            $this->assertStringContainsString($class, $version.$versionLessons);
        }

        foreach ([
            'course-version-role-badge',
            'course-version-lesson-title-row',
            'course-version-lesson-meta',
            'course-version-activity-meta',
            'LF_course_template_version_detail_preview',
        ] as $versionOnlyPresentation) {
            $this->assertStringNotContainsString(
                $versionOnlyPresentation,
                $versionLessons
            );
        }
        $this->assertStringContainsString('short_description_snapshot', $versionLessons);
        $this->assertStringContainsString('description_snapshot', $versionLessons);
        $this->assertStringContainsString('course-template-activity-icon', $versionLessons);
        $this->assertStringContainsString('title_snapshot', $versionLessons);

        $css = file_get_contents(resource_path('css/admin/admin-pages.css'));
        $this->assertStringNotContainsString('.course-version-structure-tabs', $css);
        $this->assertStringNotContainsString('.course-version-structure-tab', $css);
        $this->assertStringNotContainsString('.course-version-outline-section-header', $css);
        $this->assertStringNotContainsString('.course-version-lesson-item', $css);
        $this->assertFileDoesNotExist(resource_path(
            'views/components/course-structure-tabs.blade.php'
        ));
        $authoringTabs = (string) str($authoringStructure)->between(
            '<div class="course-template-structure-tabs"',
            '<div id="course-template-direct-panel"'
        );
        $versionTabs = (string) str($version)->between(
            '<div class="course-template-structure-tabs"',
            '<div id="course-version-direct-panel"'
        );
        $normalizeTabs = static fn (string $html): string => str_replace(
            ['course-template', 'course-version', 'activeStructureTab', 'activeContentTab', 'selectStructureTab', 'selectContentTab'],
            ['course-context', 'course-context', 'activeTab', 'activeTab', 'selectTab', 'selectTab'],
            preg_replace('/\s+/', ' ', trim($html))
        );
        $this->assertSame(
            $normalizeTabs($authoringTabs),
            $normalizeTabs($versionTabs)
        );
    }

    public function test_admin_publish_creates_a_complete_immutable_snapshot(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser(
            $customerId,
            'customer_admin',
            'Snapshot Admin'
        );
        $templateId = $this->createTemplate(
            $customerId,
            $admin->id,
            'Snapshot Course',
            'blended'
        );
        $sectionId = $this->createSection($customerId, $templateId);
        $childSectionId = $this->createSection(
            $customerId,
            $templateId,
            'Batchim',
            1,
            $sectionId
        );
        $directLessonId = $this->createLesson(
            $customerId,
            $templateId,
            null,
            'Course Orientation',
            1,
            $admin->id
        );
        $sectionLessonId = $this->createLesson(
            $customerId,
            $templateId,
            $sectionId,
            'Hangul Fundamentals',
            1,
            $admin->id
        );
        $nestedSectionLessonId = $this->createLesson(
            $customerId,
            $templateId,
            $childSectionId,
            'Batchim Practice',
            1,
            $admin->id
        );
        $directActivityId = $this->createActivity(
            $customerId,
            $templateId,
            $directLessonId,
            'Welcome Video',
            1,
            $admin->id
        );
        $sectionActivityId = $this->createActivity(
            $customerId,
            $templateId,
            $sectionLessonId,
            'Hangul Practice',
            1,
            $admin->id
        );
        $nestedSectionActivityId = $this->createActivity(
            $customerId,
            $templateId,
            $nestedSectionLessonId,
            'Batchim Drill',
            1,
            $admin->id
        );
        DB::table('core_course_template_activities')
            ->where('id', $directActivityId)
            ->update([
                'available_anytime' => false,
                'available_before_session' => true,
                'available_during_session' => false,
                'available_after_session' => false,
            ]);
        // ADR-0022 Amendment 1.3: a retired type is kept as stored and runs as a led session, which holds one
        // live class; the section lessons are self-study sessions.
        DB::table('core_course_template_lessons')
            ->where('id', $directLessonId)
            ->update(['lesson_type' => 'review']);
        DB::table('core_course_template_lessons')
            ->whereIn('id', [$sectionLessonId, $nestedSectionLessonId])
            ->update(['lesson_type' => 'self_study']);
        DB::table('core_course_template_activities')->insert([
            'customer_id' => $customerId, 'template_id' => $templateId, 'template_lesson_id' => $directLessonId,
            'title' => 'Orientation Live', 'sort_order' => 2, 'activity_type' => 'live_class', 'duration_seconds' => 0,
            'is_required' => true, 'completion_rule' => 'join', 'is_preview' => false, 'unlock_rule' => 'none',
            'available_anytime' => false, 'available_during_session' => true,
            'created_by' => $admin->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $draftBefore = $this->draftState($customerId, $templateId);

        $this->actingAs($admin)
            ->post(
                "https://tenant-a.localhost/admin/course-templates/{$templateId}/publish"
            )
            ->assertRedirect(
                "https://tenant-a.localhost/admin/course-templates/{$templateId}/edit?tab=publish"
            )
            ->assertSessionHas(
                'success',
                'Đã xuất bản phiên bản 1.'
            );

        $version = DB::table('core_course_template_versions')
            ->where('customer_id', $customerId)
            ->where('template_id', $templateId)
            ->first();

        $this->assertNotNull($version);
        $this->assertSame(1, $version->version_number);
        $this->assertSame('published', $version->status);
        $this->assertSame(1, (int) $version->is_current);
        $this->assertSame($admin->id, $version->published_by);
        $this->assertSame('Snapshot Course', $version->title_snapshot);
        $this->assertSame(3, $version->lesson_count_snapshot);

        $versionSection = DB::table(
            'core_course_template_version_sections'
        )
            ->where('customer_id', $customerId)
            ->where('template_version_id', $version->id)
            ->where('source_template_section_id', $sectionId)
            ->first();

        $this->assertNotNull($versionSection);
        $this->assertSame(1, $versionSection->display_order);
        $this->assertSame(1, (int) $versionSection->allows_lessons);
        $this->assertSame('Hangul', $versionSection->title_snapshot);

        $childVersionSection = DB::table(
            'core_course_template_version_sections'
        )
            ->where('customer_id', $customerId)
            ->where('template_version_id', $version->id)
            ->where('source_template_section_id', $childSectionId)
            ->first();

        $this->assertNotNull($childVersionSection);
        $this->assertSame(
            $versionSection->id,
            $childVersionSection->parent_version_section_id
        );
        $this->assertSame('Batchim', $childVersionSection->title_snapshot);

        $directVersionLesson = DB::table(
            'core_course_template_version_lessons'
        )
            ->where('customer_id', $customerId)
            ->where('template_version_id', $version->id)
            ->where('source_template_lesson_id', $directLessonId)
            ->first();
        $sectionVersionLesson = DB::table(
            'core_course_template_version_lessons'
        )
            ->where('customer_id', $customerId)
            ->where('template_version_id', $version->id)
            ->where('source_template_lesson_id', $sectionLessonId)
            ->first();
        $nestedSectionVersionLesson = DB::table(
            'core_course_template_version_lessons'
        )
            ->where('customer_id', $customerId)
            ->where('template_version_id', $version->id)
            ->where('source_template_lesson_id', $nestedSectionLessonId)
            ->first();

        $this->assertNotNull($directVersionLesson);
        $this->assertNull($directVersionLesson->version_section_id);
        $this->assertSame('Course Orientation', $directVersionLesson->title_snapshot);
        $this->assertSame('review', $directVersionLesson->lesson_type);
        $this->assertNotNull($sectionVersionLesson);
        $this->assertSame(
            $versionSection->id,
            $sectionVersionLesson->version_section_id
        );
        $this->assertSame('Hangul Fundamentals', $sectionVersionLesson->title_snapshot);
        $this->assertNotNull($nestedSectionVersionLesson);
        $this->assertSame(
            $childVersionSection->id,
            $nestedSectionVersionLesson->version_section_id
        );
        $this->assertSame('Batchim Practice', $nestedSectionVersionLesson->title_snapshot);

        $directVersionActivity = DB::table(
            'core_course_template_version_activities'
        )
            ->where('customer_id', $customerId)
            ->where('template_version_id', $version->id)
            ->where('source_template_activity_id', $directActivityId)
            ->first();
        $draftMediaId = DB::table('media_file_usages')
            ->where('owner_type', 'course_activity')
            ->where('owner_id', $directActivityId)
            ->where('usage_type', 'document')
            ->value('media_file_id');
        $this->assertSame((int) $draftMediaId, (int) $directVersionActivity->media_file_id);
        $this->assertDatabaseHas('media_file_usages', [
            'customer_id' => $customerId,
            'media_file_id' => $draftMediaId,
            'owner_type' => 'course_version_activity',
            'owner_id' => $directVersionActivity->id,
            'usage_type' => 'document',
            'status' => 'active',
        ]);
        $sectionVersionActivity = DB::table(
            'core_course_template_version_activities'
        )
            ->where('customer_id', $customerId)
            ->where('template_version_id', $version->id)
            ->where('source_template_activity_id', $sectionActivityId)
            ->first();
        $nestedSectionVersionActivity = DB::table(
            'core_course_template_version_activities'
        )
            ->where('customer_id', $customerId)
            ->where('template_version_id', $version->id)
            ->where('source_template_activity_id', $nestedSectionActivityId)
            ->first();

        $this->assertNotNull($directVersionActivity);
        $this->assertSame(
            $directVersionLesson->id,
            $directVersionActivity->version_lesson_id
        );
        $this->assertSame('Welcome Video', $directVersionActivity->title_snapshot);
        $this->assertSame(0, (int) $directVersionActivity->available_anytime);
        $this->assertSame(1, (int) $directVersionActivity->available_before_session);
        $this->assertSame(0, (int) $directVersionActivity->available_during_session);
        $this->assertSame(0, (int) $directVersionActivity->available_after_session);
        $this->assertNotNull($sectionVersionActivity);
        $this->assertSame(
            $sectionVersionLesson->id,
            $sectionVersionActivity->version_lesson_id
        );
        $this->assertSame('Hangul Practice', $sectionVersionActivity->title_snapshot);
        $this->assertNotNull($nestedSectionVersionActivity);
        $this->assertSame(
            $nestedSectionVersionLesson->id,
            $nestedSectionVersionActivity->version_lesson_id
        );
        $this->assertSame('Batchim Drill', $nestedSectionVersionActivity->title_snapshot);

        $draftBefore['template']['last_version_published_at'] = $version->published_at;
        $this->assertSame(
            $draftBefore,
            $this->draftState($customerId, $templateId)
        );
    }

    public function test_each_publish_increments_version_and_moves_current_marker(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser(
            $customerId,
            'customer_admin',
            'Version Admin'
        );
        $templateId = $this->createTemplate(
            $customerId,
            $admin->id,
            'Versioned Course'
        );
        $this->addValidContent($customerId, $templateId, $admin->id, 'Versioned');

        $url = "https://tenant-a.localhost/admin/course-templates/{$templateId}/publish";

        $this->actingAs($admin)->post($url)->assertRedirect();
        $this->bumpWorkingRevision($templateId);
        $this->actingAs($admin)->post($url)->assertRedirect();

        $versions = DB::table('core_course_template_versions')
            ->where('customer_id', $customerId)
            ->where('template_id', $templateId)
            ->orderBy('version_number')
            ->get();

        $this->assertSame([1, 2], $versions->pluck('version_number')->all());
        $this->assertSame(
            ['VER-20260704-001', 'VER-20260704-002'],
            $versions->pluck('version_code')->all()
        );
        $this->assertSame(0, (int) $versions[0]->is_current);
        $this->assertSame(1, (int) $versions[1]->is_current);
        $this->assertSame(
            1,
            DB::table('core_course_template_versions')
                ->where('customer_id', $customerId)
                ->where('template_id', $templateId)
                ->where('is_current', true)
                ->count()
        );

        $historyResponse = $this->actingAs($admin)
            ->get(
                "https://tenant-a.localhost/admin/course-templates/{$templateId}/edit?tab=history"
            )
            ->assertOk()
            ->assertSeeText('Phiên bản 2')
            ->assertSeeText('Phiên bản 1')
            ->assertSeeText('Version Admin')
            ->assertSeeText('Đã xuất bản')
            ->assertSeeText('Hiện tại');

        $document = new \DOMDocument;
        @$document->loadHTML($historyResponse->getContent());
        $xpath = new \DOMXPath($document);
        $this->assertSame(1, $xpath->query(
            '//table[@data-history-table]'
            .'//tbody/tr/td[5]//span[@data-version-status="published"][normalize-space()="Đã xuất bản"]'
        )->length);
        $this->assertSame(1, $xpath->query(
            '//table[@data-history-table]'
            .'//tbody/tr/td[5]//span[@data-version-status="current"][normalize-space()="Hiện tại"]'
        )->length);
        $this->assertSame(0, $xpath->query(
            '//nav[contains(@class, "mk-pages")]//a[@rel="next"]'
        )->length);

        app()->setLocale('en');
        $englishHistory = $this->actingAs($admin)
            ->get(
                "https://tenant-a.localhost/admin/course-templates/{$templateId}/edit?tab=history"
            )
            ->assertOk();
        $englishDocument = new \DOMDocument;
        @$englishDocument->loadHTML($englishHistory->getContent());
        $englishXpath = new \DOMXPath($englishDocument);
        $this->assertSame(1, $englishXpath->query(
            '//table[@data-history-table]'
            .'//tbody/tr/td[5]//span[@data-version-status="published"][normalize-space()="Published"]'
        )->length);
        $this->assertSame(1, $englishXpath->query(
            '//table[@data-history-table]'
            .'//tbody/tr/td[5]//span[@data-version-status="current"][normalize-space()="Current"]'
        )->length);
    }

    public function test_history_is_paginated_by_ten_with_sequence_column(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin', 'History Admin');
        $templateId = $this->createTemplate($customerId, $admin->id, 'Long History Course');
        $this->addValidContent($customerId, $templateId, $admin->id, 'History');
        $publishUrl = "https://tenant-a.localhost/admin/course-templates/{$templateId}/publish";

        foreach (range(1, 11) as $iteration) {
            $this->bumpWorkingRevision($templateId);
            $this->actingAs($admin)->post($publishUrl)->assertRedirect();
        }

        $firstPage = $this->actingAs($admin)->get(
            "https://tenant-a.localhost/admin/course-templates/{$templateId}/edit?tab=history"
        )->assertOk();
        $firstDocument = new \DOMDocument;
        @$firstDocument->loadHTML($firstPage->getContent());
        $firstXpath = new \DOMXPath($firstDocument);

        $this->assertSame(10, $firstXpath->query(
            '//table[@data-history-table]//tbody/tr'
        )->length);
        $firstPage->assertSeeText('11 phiên bản đã xuất bản');
        $firstPage->assertSeeText('Hiển thị 1–10 / 11 dòng');
        $firstPage->assertSeeText('Phiên bản 11');
        $this->assertSame(0, $firstXpath->query(
            '//table[@data-history-table]'
            .'//tbody/tr/td[2]//strong[normalize-space()="Phiên bản 1"]'
        )->length);
        $this->assertSame(6, $firstXpath->query(
            '//table[@data-history-table]//thead/tr/th'
        )->length);
        $this->assertSame(10, $firstXpath->query(
            '//table[@data-history-table]'
            .'//form/button[@data-history-duplicate]'
        )->length);
        $firstPage->assertSee('history_page=2', false)->assertSee('tab=history', false);

        $secondPage = $this->actingAs($admin)->get(
            "https://tenant-a.localhost/admin/course-templates/{$templateId}/edit?tab=history&history_page=2"
        )->assertOk();
        $secondDocument = new \DOMDocument;
        @$secondDocument->loadHTML($secondPage->getContent());
        $secondXpath = new \DOMXPath($secondDocument);

        $this->assertSame(1, $secondXpath->query(
            '//table[@data-history-table]//tbody/tr'
        )->length);
        $secondPage->assertSeeText('11 phiên bản đã xuất bản');
        $secondPage->assertSeeText('Hiển thị 11–11 / 11 dòng');
        $this->assertSame('Phiên bản 1', trim($secondXpath->query(
            '//table[@data-history-table]//tbody/tr[1]/td[2]//strong'
        )->item(0)->textContent));
        $secondPage->assertSeeText('Phiên bản 1');
    }

    public function test_publish_integrity_rejects_invalid_graph_and_preserves_atomic_state(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin', 'Integrity Admin');
        $templateId = $this->createTemplate($customerId, $admin->id, 'Integrity Course');
        $lessonId = $this->createLesson($customerId, $templateId, null, 'Integrity Lesson', 0, $admin->id);
        $this->createActivity($customerId, $templateId, $lessonId, 'Integrity Activity', 0, $admin->id);
        $url = "https://tenant-a.localhost/admin/course-templates/{$templateId}/publish";

        $this->actingAs($admin)->post($url)->assertRedirect();
        $publishedAt = DB::table('core_course_templates')->where('id', $templateId)->value('last_version_published_at');
        $this->assertNotNull($publishedAt);
        $this->assertSame(
            $publishedAt,
            DB::table('core_course_template_versions')->where('template_id', $templateId)->value('published_at')
        );

        DB::table('core_course_template_lessons')->where('id', $lessonId)->update(['lesson_type' => 'unsupported']);
        $this->actingAs($admin)->from(
            "https://tenant-a.localhost/admin/course-templates/{$templateId}/edit?tab=publish"
        )->post($url)->assertSessionHasErrors('publish');

        $this->assertSame(1, DB::table('core_course_template_versions')->where('template_id', $templateId)->count());
        $this->assertSame($publishedAt, DB::table('core_course_templates')->where('id', $templateId)->value('last_version_published_at'));
        $this->assertSame(1, DB::table('core_course_template_versions')->where('template_id', $templateId)->where('is_current', true)->count());
    }

    public function test_uploaded_activity_media_types_create_immutable_version_usages(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin', 'Media Snapshot Admin');
        $templateId = $this->createTemplate($customerId, $admin->id, 'Media Snapshot Course');

        foreach (['video', 'audio', 'document'] as $order => $type) {
            $lessonId = $this->createLesson($customerId, $templateId, null, ucfirst($type).' Lesson', $order, $admin->id);
            $this->createActivity($customerId, $templateId, $lessonId, ucfirst($type).' Activity', 0, $admin->id, $type);
        }

        $this->actingAs($admin)->post(
            "https://tenant-a.localhost/admin/course-templates/{$templateId}/publish"
        )->assertRedirect();

        $versionActivities = DB::table('core_course_template_version_activities')
            ->where('customer_id', $customerId)->orderBy('id')->get();
        $this->assertCount(3, $versionActivities);
        foreach ($versionActivities as $activity) {
            $this->assertNotNull($activity->media_file_id);
            $this->assertDatabaseHas('media_file_usages', [
                'customer_id' => $customerId,
                'media_file_id' => $activity->media_file_id,
                'owner_type' => 'course_version_activity',
                'owner_id' => $activity->id,
                'usage_type' => $activity->activity_type,
                'status' => 'active',
            ]);
            $this->assertSame(1, DB::table('media_files')->where('id', $activity->media_file_id)->count());
        }
    }

    public function test_version_detail_media_authorization_denies_invalid_usage_and_media_states_without_draft_fallback(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin', 'Media Auth Admin');
        // A class-based course whose lesson is a self-study session (ADR-0022 Amendment 1.3).
        $templateId = $this->createTemplate($customerId, $admin->id, 'Media Auth Course', 'blended');
        $lessonId = $this->createLesson($customerId, $templateId, null, 'Media Auth Lesson', 0, $admin->id);
        DB::table('core_course_template_lessons')->where('id', $lessonId)->update(['lesson_type' => 'self_study']);
        $draftActivityId = $this->createActivity($customerId, $templateId, $lessonId, 'Unique Media Activity', 0, $admin->id);
        $this->actingAs($admin)->post("https://tenant-a.localhost/admin/course-templates/{$templateId}/publish");
        $version = DB::table('core_course_template_versions')->where('template_id', $templateId)->first();
        $activity = DB::table('core_course_template_version_activities')->where('template_version_id', $version->id)->first();
        $usage = DB::table('media_file_usages')->where('owner_type', 'course_version_activity')->where('owner_id', $activity->id)->first();
        $url = "https://tenant-a.localhost/admin/course-templates/{$templateId}/versions/{$version->id}";

        $this->actingAs($admin)->get($url)->assertOk()->assertSee('media/files/', false)->assertDontSee('tests/activity-', false);

        // ADR-0022 Amendment 1.1: a Template still stored as `scheduled` publishes a class-based Version.
        DB::table('core_course_templates')->where('id', $templateId)->update(['course_type' => 'scheduled']);
        $this->actingAs($admin)->post("https://tenant-a.localhost/admin/course-templates/{$templateId}/publish");
        $this->assertSame('blended', DB::table('core_course_template_versions')->where('template_id', $templateId)
            ->orderByDesc('version_number')->value('course_type_snapshot'));
        DB::table('core_course_templates')->where('id', $templateId)->update(['course_type' => $version->course_type_snapshot]);

        // ADR-0022: the page shows the type frozen into this Version, whatever the working Template has now.
        $frozenType = $version->course_type_snapshot;
        $otherType = $frozenType === 'blended' ? 'scheduled' : 'blended';
        DB::table('core_course_templates')->where('id', $templateId)->update(['course_type' => $otherType]);
        $this->actingAs($admin)->get($url)->assertOk()
            ->assertSee('data-course-type="'.$frozenType.'"', false)
            ->assertDontSee('data-course-type="'.$otherType.'"', false);

        foreach ([
            'wrong_purpose' => fn () => DB::table('media_file_usages')->where('id', $usage->id)->update(['usage_type' => 'audio']),
            'inactive_usage' => fn () => DB::table('media_file_usages')->where('id', $usage->id)->update(['usage_type' => 'document', 'status' => 'detached']),
            'archived_media' => fn () => tap(DB::table('media_file_usages')->where('id', $usage->id)->update(['status' => 'active']), fn () => DB::table('media_files')->where('id', $activity->media_file_id)->update(['status' => 'archived'])),
            'missing_usage' => fn () => tap(DB::table('media_files')->where('id', $activity->media_file_id)->update(['status' => 'ready']), fn () => DB::table('media_file_usages')->where('id', $usage->id)->delete()),
        ] as $case => $corrupt) {
            $corrupt();
            $response = $this->actingAs($admin)->get($url)->assertOk()
                ->assertDontSeeText('Media snapshot không khả dụng')
                ->assertDontSee('media/files/', false)
                ->assertDontSee('tests/activity-', false);
            $this->assertStringNotContainsString('course_activity', $response->getContent(), $case);
        }
        app()->setLocale('en');
        $this->actingAs($admin)->get($url)->assertOk()
            ->assertDontSeeText('Media snapshot unavailable')
            ->assertDontSee('media/files/', false);
        $this->assertDatabaseHas('media_file_usages', ['owner_type' => 'course_activity', 'owner_id' => $draftActivityId, 'status' => 'active']);
    }

    /**
     * Restoring a Version deletes the working Activities and recreates them
     * with new ids. The replaced Activities' Media usages used to stay active
     * with no owner, keeping files "in use" for good.
     */
    public function test_duplicate_to_draft_detaches_the_replaced_draft_activity_usages(): void
    {
        [$customerId, $admin, $templateId, $versionId] = $this->publishedTemplateForDuplication('Orphan Usage');
        $oldActivityIds = DB::table('core_course_template_activities')->where('template_id', $templateId)->pluck('id')->all();
        $oldMedia = DB::table('media_file_usages')->where('owner_type', 'course_activity')
            ->whereIn('owner_id', $oldActivityIds)->where('status', 'active')->pluck('media_file_id')->all();
        $this->assertNotEmpty($oldMedia);

        $this->duplicateToDraft($admin, $templateId, $versionId);

        $this->assertSame(0, DB::table('media_file_usages')->where('owner_type', 'course_activity')
            ->whereIn('owner_id', $oldActivityIds)->where('status', 'active')->count(), 'Usages of deleted Activities must be detached.');
        $orphans = DB::table('media_file_usages as u')
            ->leftJoin('core_course_template_activities as a', fn ($join) => $join->on('a.id', '=', 'u.owner_id')->on('a.customer_id', '=', 'u.customer_id'))
            ->where('u.customer_id', $customerId)->where('u.owner_type', 'course_activity')->where('u.status', 'active')
            ->whereNull('a.id')->count();
        $this->assertSame(0, $orphans);
        $newActivityIds = DB::table('core_course_template_activities')->where('template_id', $templateId)->pluck('id')->all();
        $this->assertSame($oldMedia, DB::table('media_file_usages')->where('owner_type', 'course_activity')
            ->whereIn('owner_id', $newActivityIds)->where('status', 'active')->orderBy('id')->pluck('media_file_id')->all(),
            'The restored Activities hold the same files through their own usages.');
    }

    /** Detaching after the restore keeps processing of a file the restored draft still uses. */
    public function test_duplicate_to_draft_keeps_pending_processing_of_reused_activity_media(): void
    {
        [$customerId, $admin, $templateId, $versionId] = $this->publishedTemplateForDuplication('Pending Processing');
        $activityId = (int) DB::table('core_course_template_activities')->where('template_id', $templateId)->value('id');
        $mediaId = (int) DB::table('media_file_usages')->where('owner_type', 'course_activity')->where('owner_id', $activityId)->value('media_file_id');
        $jobId = DB::table('media_processing_jobs')->insertGetId([
            'customer_id' => $customerId, 'media_file_id' => $mediaId, 'job_type' => 'ocr', 'status' => 'pending',
            'attempt' => 1, 'provider' => 'fake', 'idempotency_key' => 'orphan-usage-pending-'.$mediaId,
            'correlation_id' => '33333333-3333-4333-8333-333333333333', 'source_fingerprint' => str_repeat('c', 64),
            'processing_version' => 'fake-v1', 'output_profile' => 'locale=vi', 'output_profile_hash' => hash('sha256', 'locale=vi'),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->duplicateToDraft($admin, $templateId, $versionId);

        $this->assertSame('pending', DB::table('media_processing_jobs')->where('id', $jobId)->value('status'));
    }

    /**
     * An intro slot keeps exactly one active usage: the restored Version's
     * file. The draft's replaced file is detached, which publish readiness
     * requires (exact slot cardinality); an unchanged file is left alone.
     */
    public function test_duplicate_to_draft_leaves_one_active_usage_per_intro_slot(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin', 'Intro Slot Admin');
        $templateId = $this->createTemplate($customerId, $admin->id, 'Intro Slot Course');
        $this->addValidContent($customerId, $templateId, $admin->id, 'Intro Slot');
        $versionImage = $this->createIntroMedia($customerId, $admin->id, 'image', 'image/png', 'png');
        $this->setIntroImage($customerId, $admin->id, $templateId, $versionImage);
        $this->actingAs($admin)->post("https://tenant-a.localhost/admin/course-templates/{$templateId}/publish")
            ->assertSessionDoesntHaveErrors();
        $versionId = (int) DB::table('core_course_template_versions')->where('template_id', $templateId)->value('id');

        // The draft moves on to another intro image, as editing the Template does.
        $draftImage = $this->createIntroMedia($customerId, $admin->id, 'image', 'image/png', 'png');
        DB::table('media_file_usages')->where('owner_type', 'course_template')->where('owner_id', $templateId)
            ->where('usage_type', 'intro_image')->update(['status' => 'detached']);
        $this->setIntroImage($customerId, $admin->id, $templateId, $draftImage);

        $this->duplicateToDraft($admin, $templateId, $versionId);
        $this->assertSame([$versionImage], $this->activeIntroImages($templateId));
        $service = app(CourseTemplatePublishReadinessService::class);
        $this->assertNotContains('template_intro_image', $service->evaluate($customerId, $service->load($customerId, $templateId))->blockers()->pluck('code')->all());

        // Restoring again with the same file keeps that usage active.
        $this->duplicateToDraft($admin, $templateId, $versionId);
        $this->assertSame([$versionImage], $this->activeIntroImages($templateId));
    }

    /** @return array{int, object, int, int} */
    private function publishedTemplateForDuplication(string $prefix): array
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin', $prefix.' Admin');
        $templateId = $this->createTemplate($customerId, $admin->id, $prefix.' Course');
        $this->addValidContent($customerId, $templateId, $admin->id, $prefix);
        $this->actingAs($admin)->post("https://tenant-a.localhost/admin/course-templates/{$templateId}/publish")
            ->assertSessionDoesntHaveErrors();

        return [$customerId, $admin, $templateId, (int) DB::table('core_course_template_versions')->where('template_id', $templateId)->value('id')];
    }

    private function duplicateToDraft(object $admin, int $templateId, int $versionId): void
    {
        $this->actingAs($admin)
            ->post("https://tenant-a.localhost/admin/course-templates/{$templateId}/versions/{$versionId}/duplicate-to-draft")
            ->assertSessionDoesntHaveErrors();
    }

    private function setIntroImage(int $customerId, int $adminId, int $templateId, int $mediaId): void
    {
        DB::table('core_course_templates')->where('id', $templateId)->update(['intro_image_media_file_id' => $mediaId]);
        DB::table('media_file_usages')->insert([
            'customer_id' => $customerId, 'media_file_id' => $mediaId, 'owner_type' => 'course_template',
            'owner_id' => $templateId, 'usage_type' => 'intro_image', 'status' => 'active', 'metadata' => null,
            'created_by' => $adminId, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @return array<int,int> */
    private function activeIntroImages(int $templateId): array
    {
        return DB::table('media_file_usages')->where('owner_type', 'course_template')->where('owner_id', $templateId)
            ->where('usage_type', 'intro_image')->where('status', 'active')->pluck('media_file_id')->map(fn ($id) => (int) $id)->all();
    }

    public function test_publish_media_errors_identify_activity_and_template_fields_safely(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin', 'Media Error Admin');
        $templateId = $this->createTemplate($customerId, $admin->id, 'Media Error Course');
        $lessonId = $this->createLesson($customerId, $templateId, null, 'Media Error Lesson', 0, $admin->id);
        $activityId = $this->createActivity($customerId, $templateId, $lessonId, 'Missing Activity Media', 0, $admin->id);
        DB::table('media_file_usages')->where('owner_type', 'course_activity')->where('owner_id', $activityId)->delete();

        $this->actingAs($admin)->post(
            "https://tenant-a.localhost/admin/course-templates/{$templateId}/publish"
        )->assertSessionHasErrors([
            'publish' => 'Media của hoạt động "Missing Activity Media" (Tài liệu) trong bài học "Media Error Lesson" đang thiếu, không khả dụng hoặc liên kết không đúng. Trong tab Nội dung, hãy sửa hoạt động này và tải lên hoặc chọn lại đúng tệp.',
        ]);

        $this->assertSame(
            'Ảnh giới thiệu của chương trình không khả dụng hoặc liên kết Media không hợp lệ. Vui lòng kiểm tra tab Thông tin.',
            __('lf.LF_course_template_publish_integrity_template_intro_image')
        );

    }

    public function test_publish_tab_uses_structured_readiness_for_ready_and_blocked_drafts(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin', 'Readiness Admin');
        $templateId = $this->createTemplate($customerId, $admin->id, 'Readiness Course');
        $lessonId = $this->createLesson($customerId, $templateId, null, 'Readiness Lesson', 0, $admin->id);
        $activityId = $this->createActivity($customerId, $templateId, $lessonId, 'Readiness Document', 0, $admin->id);

        $service = app(CourseTemplatePublishReadinessService::class);
        $ready = $service->evaluate($customerId, $service->load($customerId, $templateId));
        $this->assertTrue($ready->isReady());
        $this->assertCount(0, $ready->blockers());
        $this->assertSame(['template_teacher_missing'], $ready->warnings()->pluck('code')->all());
        $this->actingAs($admin)->get("https://tenant-a.localhost/admin/course-templates/{$templateId}/edit?tab=publish")
            ->assertOk()
            ->assertSeeText('Chưa phân công giáo viên')
            ->assertSeeText('Chương trình hiện chưa có giáo viên đang hoạt động. Bạn vẫn có thể xuất bản và phân công sau.')
            ->assertSeeText('Phân công giáo viên')
            ->assertSee('?tab=teachers#course-template-teachers', false)
            ->assertSee('data-readiness-warning-code="template_teacher_missing"', false)
            ->assertDontSee('aria-describedby="course-template-publish-disabled-help"', false);

        DB::table('core_course_templates')->where('id', $templateId)->update(['publisher_name' => null, 'working_revision' => 4]);
        DB::table('media_file_usages')->where('owner_type', 'course_activity')->where('owner_id', $activityId)->delete();
        $blocked = $service->evaluate($customerId, $service->load($customerId, $templateId));
        $this->assertFalse($blocked->isReady());
        $this->assertSame(['template_publisher', 'activity_media'], $blocked->blockers()->pluck('code')->all());
        $this->assertSame(['information', 'content'], $blocked->blockers()->pluck('targetTab')->all());

        $response = $this->actingAs($admin)->get("https://tenant-a.localhost/admin/course-templates/{$templateId}/edit?tab=publish")
            ->assertOk()
            ->assertSeeText('2 lỗi đang chặn xuất bản')
            ->assertSeeText('Cần xử lý 2 lỗi chặn trước khi xuất bản.')
            ->assertSeeText('Readiness Lesson')
            ->assertSeeText('Readiness Document')
            ->assertSee('?tab=information', false)
            ->assertSee('?tab=structure', false)
            ->assertSee("course-template-lesson-{$lessonId}-activities", false);
        $content = $response->getContent();
        $this->assertStringContainsString('data-publish-summary', $content);
        $this->assertStringContainsString('class="ui-publish-issues__body"', $content);
        $this->assertStringContainsString('name="working_revision" value="4"', $content);
        $this->assertStringContainsString('data-lf-confirm="Xuất bản Phiên bản 1 từ Bản chỉnh sửa 4?', $content);
        $document = new \DOMDocument;
        @$document->loadHTML($content);
        $xpath = new \DOMXPath($document);
        $this->assertSame(1, $xpath->query('//section[@data-publish-check="blockers"][@role="alert"][@aria-labelledby="course-template-readiness-blockers-title"]')->length);
        $this->assertSame(1, $xpath->query('//button[@data-publish-button and @disabled]')->length);
        $this->assertSame(1, $xpath->query('//button[@data-publish-button][@aria-describedby="course-template-publish-disabled-help"]')->length);
        $this->assertSame(1, substr_count($response->getContent(), 'data-readiness-code="activity_media"'));
        $informationTarget = $xpath->query('//li[@data-readiness-code="template_publisher"]//a')->item(0);
        $contentTarget = $xpath->query('//li[@data-readiness-code="activity_media"]//a')->item(0);
        $this->assertNotNull($informationTarget);
        $this->assertNotNull($contentTarget);
        $this->assertStringContainsString('?tab=information', $informationTarget->getAttribute('href'));
        $this->assertStringContainsString('#publisher_name', $informationTarget->getAttribute('href'));
        $this->assertStringContainsString('?tab=structure', $contentTarget->getAttribute('href'));
        $this->assertStringContainsString(
            "#course-template-lesson-{$lessonId}-activities",
            $contentTarget->getAttribute('href')
        );
        $this->assertStringNotContainsString('?tab=content', $contentTarget->getAttribute('href'));

        $css = file_get_contents(resource_path('css/admin/admin-ui-kit.css'));
        $this->assertStringContainsString('.lf-admin-ui .ui-publish-issues li { display: grid; grid-template-columns: auto minmax(0, 1fr) auto;', $css);
        $this->assertStringContainsString('.lf-admin-ui .ui-publish-issues__body { display: grid; gap: 2px; min-width: 0; font-size: 13px; color: var(--ui-muted); overflow-wrap: anywhere; }', $css);
        $this->assertStringNotContainsString('course-template-readiness', file_get_contents(resource_path('css/admin/admin-pages.css')));
    }

    public function test_direct_publish_post_cannot_bypass_readiness_and_correction_is_recalculated(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin', 'Recalculation Admin');
        $templateId = $this->createTemplate($customerId, $admin->id, 'Recalculation Course');
        $lessonId = $this->createLesson($customerId, $templateId, null, 'Recalculation Lesson', 0, $admin->id);
        $activityId = $this->createActivity($customerId, $templateId, $lessonId, 'Recalculation Video', 0, $admin->id, 'video');
        $teacher = $this->createUser($customerId, 'teacher', 'Recalculation Teacher');
        $this->assignTeacher($customerId, $templateId, $teacher->id, $admin->id);
        $usage = DB::table('media_file_usages')->where('owner_type', 'course_activity')->where('owner_id', $activityId)->first();
        DB::table('media_file_usages')->where('id', $usage->id)->update(['status' => 'detached']);

        $this->actingAs($admin)->post("https://tenant-a.localhost/admin/course-templates/{$templateId}/publish")
            ->assertSessionHasErrors('publish');
        $this->assertDatabaseMissing('core_course_template_versions', ['template_id' => $templateId]);

        DB::table('media_file_usages')->where('id', $usage->id)->update(['status' => 'active']);
        DB::table('core_course_templates')->where('id', $templateId)->update(['working_revision' => 4]);
        $this->actingAs($admin)->get("https://tenant-a.localhost/admin/course-templates/{$templateId}/edit?tab=publish")
            ->assertOk()
            ->assertSeeText('Bản chỉnh sửa 4')
            ->assertSeeText('Sẵn sàng xuất bản');
        // A page opened on an older revision must not publish edits the admin has not reviewed.
        $this->actingAs($admin)->post("https://tenant-a.localhost/admin/course-templates/{$templateId}/publish", ['working_revision' => 3])
            ->assertSessionHasErrors(['publish' => 'Chương trình đã thay đổi sau khi bạn mở trang. Hãy tải lại trang và kiểm tra trước khi xuất bản.']);
        $this->assertDatabaseMissing('core_course_template_versions', ['template_id' => $templateId]);
        $this->actingAs($admin)->post("https://tenant-a.localhost/admin/course-templates/{$templateId}/publish", ['working_revision' => 4])
            ->assertRedirect("https://tenant-a.localhost/admin/course-templates/{$templateId}/edit?tab=publish");
        $this->assertDatabaseHas('core_course_template_versions', ['template_id' => $templateId, 'status' => 'published', 'source_working_revision' => 4]);
        $this->actingAs($admin)->get("https://tenant-a.localhost/admin/course-templates/{$templateId}/edit?tab=publish")
            ->assertSee('data-publish-change="none"', false)
            ->assertSeeText('Không có thay đổi kể từ Phiên bản 1.')
            // Nothing to publish: the button is off instead of leading to a refusal.
            ->assertDontSeeText('Lần xuất bản tiếp theo sẽ tạo Phiên bản 2 từ bản chỉnh sửa hiện tại.')
            ->assertSee('aria-describedby="course-template-publish-change"', false);
    }

    public function test_readiness_reports_empty_content_and_template_media_video_state_without_foreign_details(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin', 'Coverage Admin');
        $templateId = $this->createTemplate($customerId, $admin->id, 'Coverage Course');

        $empty = $this->actingAs($admin)->get("https://tenant-a.localhost/admin/course-templates/{$templateId}/edit?tab=publish")
            ->assertOk()
            ->assertSeeText('Chương trình chưa có bài học')
            ->assertSee('?tab=structure', false);
        $this->assertStringNotContainsString('storage_key', $empty->getContent());
        $emptyDocument = new \DOMDocument;
        @$emptyDocument->loadHTML($empty->getContent());
        $emptyTarget = (new \DOMXPath($emptyDocument))
            ->query('//li[@data-readiness-code="empty_content"]//a')
            ->item(0);
        $this->assertNotNull($emptyTarget);
        $this->assertStringContainsString('?tab=structure', $emptyTarget->getAttribute('href'));
        $this->assertStringNotContainsString('?tab=content', $emptyTarget->getAttribute('href'));

        DB::table('core_course_templates')->where('id', $templateId)->update([
            'intro_video_source' => 'embed',
            'intro_video_embed_url' => 'https://example.test/video',
            'intro_video_provider' => 'unsupported',
        ]);
        $this->actingAs($admin)->get("https://tenant-a.localhost/admin/course-templates/{$templateId}/edit?tab=publish")
            ->assertOk()
            ->assertSeeText(__('lf.LF_course_template_invalid_video_state'))
            ->assertSee('?tab=information', false);
    }

    public function test_readiness_keeps_every_activity_media_relationship_failure_as_a_blocker(): void
    {
        $customerId = $this->createTenant();
        $otherCustomerId = $this->createTenant('tenant-b');
        $admin = $this->createUser($customerId, 'customer_admin', 'Relationship Admin');
        $templateId = $this->createTemplate($customerId, $admin->id, 'Relationship Course');
        $lessonId = $this->createLesson($customerId, $templateId, null, 'Relationship Lesson', 0, $admin->id);
        $activityId = $this->createActivity($customerId, $templateId, $lessonId, 'Relationship Document', 0, $admin->id);
        $usage = DB::table('media_file_usages')->where('owner_type', 'course_activity')->where('owner_id', $activityId)->first();
        $media = DB::table('media_files')->where('id', $usage->media_file_id)->first();
        $service = app(CourseTemplatePublishReadinessService::class);

        $cases = [
            'detached usage' => fn () => DB::table('media_file_usages')->where('id', $usage->id)->update(['status' => 'detached']),
            'archived media' => fn () => DB::table('media_files')->where('id', $media->id)->update(['status' => 'archived']),
            'wrong usage' => fn () => DB::table('media_file_usages')->where('id', $usage->id)->update(['usage_type' => 'video']),
            'wrong owner' => fn () => DB::table('media_file_usages')->where('id', $usage->id)->update(['owner_id' => $activityId + 999]),
            'wrong mime' => fn () => DB::table('media_files')->where('id', $media->id)->update(['mime_type' => 'video/mp4']),
            'wrong extension' => fn () => DB::table('media_files')->where('id', $media->id)->update(['extension' => 'exe']),
            'cross tenant media' => fn () => DB::table('media_files')->where('id', $media->id)->update(['customer_id' => $otherCustomerId]),
        ];

        foreach ($cases as $case => $corrupt) {
            DB::table('media_file_usages')->where('id', $usage->id)->update([
                'customer_id' => $customerId,
                'owner_type' => 'course_activity',
                'owner_id' => $activityId,
                'usage_type' => 'document',
                'status' => 'active',
            ]);
            DB::table('media_files')->where('id', $media->id)->update([
                'customer_id' => $customerId,
                'file_type' => 'document',
                'mime_type' => 'application/pdf',
                'extension' => 'pdf',
                'status' => 'ready',
            ]);
            $corrupt();

            $readiness = $service->evaluate($customerId, $service->load($customerId, $templateId));
            $this->assertFalse($readiness->isReady(), $case);
            $this->assertSame(['activity_media'], $readiness->blockers()->pluck('code')->all(), $case);
        }
    }

    public function test_activity_media_cardinality_counts_only_active_usages_and_detects_foreign_tenant_corruption(): void
    {
        $customerId = $this->createTenant();
        $otherCustomerId = $this->createTenant('tenant-b');
        $admin = $this->createUser($customerId, 'customer_admin');
        $templateId = $this->createTemplate($customerId, $admin->id, 'Media Cardinality Course');
        $lessonId = $this->createLesson($customerId, $templateId, null, 'Media Lesson', 0, $admin->id);
        $activityId = $this->createActivity($customerId, $templateId, $lessonId, 'Media Document', 0, $admin->id);
        $activeUsage = DB::table('media_file_usages')->where('owner_type', 'course_activity')->where('owner_id', $activityId)->first();
        $activeMedia = DB::table('media_files')->where('id', $activeUsage->media_file_id)->first();
        $historicalMedia = (array) $activeMedia;
        unset($historicalMedia['id']);
        $historicalMedia['storage_key'] = 'tests/historical-'.$activityId.'.pdf';
        $historicalMediaId = DB::table('media_files')->insertGetId($historicalMedia);
        DB::table('media_file_usages')->insert([
            'customer_id' => $customerId,
            'media_file_id' => $historicalMediaId,
            'owner_type' => 'course_activity',
            'owner_id' => $activityId,
            'usage_type' => 'document',
            'status' => 'detached',
            'metadata' => null,
            'created_by' => $admin->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $service = app(CourseTemplatePublishReadinessService::class);

        $this->assertTrue($service->evaluate($customerId, $service->load($customerId, $templateId))->isReady());

        DB::table('media_file_usages')->insert([
            'customer_id' => $otherCustomerId,
            'media_file_id' => $activeMedia->id,
            'owner_type' => 'course_activity',
            'owner_id' => $activityId,
            'usage_type' => 'document',
            'status' => 'active',
            'metadata' => null,
            'created_by' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->assertSame(
            ['activity_media'],
            $service->evaluate($customerId, $service->load($customerId, $templateId))->blockers()->pluck('code')->all(),
        );
    }

    public function test_readiness_reports_each_invalid_template_media_slot_from_the_shared_result(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin', 'Slot Admin');
        $templateId = $this->createTemplate($customerId, $admin->id, 'Slot Course');
        $documentLesson = $this->createLesson($customerId, $templateId, null, 'Document Lesson', 0, $admin->id);
        $documentActivity = $this->createActivity($customerId, $templateId, $documentLesson, 'Slot Document', 0, $admin->id);
        $videoLesson = $this->createLesson($customerId, $templateId, null, 'Video Lesson', 1, $admin->id);
        $videoActivity = $this->createActivity($customerId, $templateId, $videoLesson, 'Slot Video', 0, $admin->id, 'video');
        $documentMediaId = DB::table('media_file_usages')->where('owner_type', 'course_activity')->where('owner_id', $documentActivity)->value('media_file_id');
        $videoMediaId = DB::table('media_file_usages')->where('owner_type', 'course_activity')->where('owner_id', $videoActivity)->value('media_file_id');
        DB::table('core_course_templates')->where('id', $templateId)->update([
            'intro_image_media_file_id' => $documentMediaId,
            'intro_video_source' => 'upload',
            'intro_video_media_file_id' => $videoMediaId,
            'intro_video_embed_url' => null,
            'intro_video_provider' => null,
            'intro_document_media_file_id' => $documentMediaId,
        ]);

        $service = app(CourseTemplatePublishReadinessService::class);
        $readiness = $service->evaluate($customerId, $service->load($customerId, $templateId));
        $this->assertSame(
            ['template_intro_image', 'template_intro_video', 'template_intro_document'],
            $readiness->blockers()->pluck('code')->all()
        );
        $this->assertSame(['information', 'information', 'information'], $readiness->blockers()->pluck('targetTab')->all());
    }

    public function test_class_sessions_block_publish_until_each_follows_its_session_type(): void
    {
        // ADR-0022 Amendment 1.3: a led session holds one live class and its other Activities one part each;
        // a self-study session holds no live class; every Activity of a class uses the criterion of its type.
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin', 'Class Admin');
        $templateId = $this->createTemplate($customerId, $admin->id, 'Class Sessions Course', 'blended');
        $ledId = $this->createLesson($customerId, $templateId, null, 'Led Session', 0, $admin->id);
        $selfStudyId = $this->createLesson($customerId, $templateId, null, 'Reading Session', 1, $admin->id);
        DB::table('core_course_template_lessons')->where('id', $selfStudyId)->update(['lesson_type' => 'self_study']);
        $readingId = $this->createActivity($customerId, $templateId, $ledId, 'Slides', 0, $admin->id);
        $this->createActivity($customerId, $templateId, $selfStudyId, 'Article', 0, $admin->id);
        DB::table('core_course_template_activities')->where('id', $readingId)->update(['completion_rule' => 'manual']);
        $live = fn (int $lessonId, string $title) => DB::table('core_course_template_activities')->insertGetId([
            'customer_id' => $customerId, 'template_id' => $templateId, 'template_lesson_id' => $lessonId,
            'title' => $title, 'sort_order' => 1, 'activity_type' => 'live_class', 'duration_seconds' => 0,
            'is_required' => true, 'completion_rule' => 'join', 'is_preview' => false, 'unlock_rule' => 'none',
            'available_anytime' => false, 'available_during_session' => true,
            'created_by' => $admin->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $wrongLiveId = $live($selfStudyId, 'Wrong Live');
        $editUrl = "https://tenant-a.localhost/admin/course-templates/{$templateId}/edit?tab=publish";
        $publishUrl = "https://tenant-a.localhost/admin/course-templates/{$templateId}/publish";

        $this->actingAs($admin)->get($editUrl)->assertOk()
            ->assertSee('data-readiness-code="lesson_live_class_missing"', false)
            ->assertSee(__('lf.LF_course_template_publish_integrity_lesson_live_class_missing', ['lesson' => 'Led Session']))
            ->assertSee('data-readiness-code="lesson_self_study_live_class"', false)
            ->assertSee(__('lf.LF_course_template_publish_integrity_lesson_self_study_live_class', ['lesson' => 'Reading Session']))
            ->assertSee(__('lf.LF_course_template_publish_integrity_activity_class_phase', ['activity' => 'Slides', 'lesson' => 'Led Session']))
            ->assertSee(__('lf.LF_course_template_publish_integrity_activity_class_completion', ['activity' => 'Slides', 'lesson' => 'Led Session']))
            ->assertDontSee(__('lf.LF_course_template_publish_integrity_activity_class_phase', ['activity' => 'Article', 'lesson' => 'Reading Session']));
        $this->actingAs($admin)->from($editUrl)->post($publishUrl)->assertSessionHasErrors();
        $this->assertDatabaseMissing('core_course_template_versions', ['template_id' => $templateId]);

        DB::table('core_course_template_activities')->where('id', $wrongLiveId)->delete();
        $live($ledId, 'Led Live');
        DB::table('core_course_template_activities')->where('id', $readingId)->update([
            'completion_rule' => 'view', 'available_anytime' => false, 'available_before_session' => true,
        ]);
        $this->actingAs($admin)->get($editUrl)->assertOk()
            ->assertDontSee('data-readiness-code="lesson_live_class_missing"', false)
            ->assertDontSee('data-readiness-code="lesson_self_study_live_class"', false)
            ->assertDontSee('data-readiness-code="activity_class_phase"', false)
            ->assertDontSee('data-readiness-code="activity_class_completion"', false);
        // Đợt 3: "Tính vào điểm danh" outside the "Trong" or "Sau" part of a led session blocks publishing; inside it
        // is frozen. The database itself refuses the tick on a "Trước" Activity, so the stray one here is anytime.
        DB::table('core_course_template_activities')->where('id', $readingId)->update([
            'counts_for_attendance' => true, 'available_anytime' => true, 'available_before_session' => false,
        ]);
        $this->actingAs($admin)->get($editUrl)->assertOk()
            ->assertSee(__('lf.LF_course_template_publish_integrity_activity_attendance_scope', ['activity' => 'Slides', 'lesson' => 'Led Session']));
        $this->actingAs($admin)->from($editUrl)->post($publishUrl)->assertSessionHasErrors();
        DB::table('core_course_template_activities')->where('id', $readingId)->update([
            'available_anytime' => false, 'available_after_session' => true,
        ]);
        $this->actingAs($admin)->get($editUrl)->assertOk()->assertDontSee('data-readiness-code="activity_attendance_scope"', false);

        $this->actingAs($admin)->post($publishUrl)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('core_course_template_versions', ['template_id' => $templateId, 'course_type_snapshot' => 'blended']);
        $this->assertSame(['Slides'], DB::table('core_course_template_version_activities')->where('customer_id', $customerId)
            ->where('counts_for_attendance', true)->pluck('title_snapshot')->all());
    }

    public function test_lesson_without_activity_is_blocked_in_readiness_and_direct_publish(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $templateId = $this->createTemplate($customerId, $admin->id, 'Empty Lesson Course');
        $this->createLesson($customerId, $templateId, null, 'Empty Lesson', 0, $admin->id);
        $service = app(CourseTemplatePublishReadinessService::class);

        $readiness = $service->evaluate($customerId, $service->load($customerId, $templateId));

        $this->assertSame(['lesson_empty'], $readiness->blockers()->pluck('code')->all());
        $this->actingAs($admin)
            ->post("https://tenant-a.localhost/admin/course-templates/{$templateId}/publish")
            ->assertSessionHasErrors('publish');
        $this->assertDatabaseMissing('core_course_template_versions', ['template_id' => $templateId]);
    }

    public function test_publish_rejects_untrusted_activity_sources_and_non_runtime_unlock_rules(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $templateId = $this->createTemplate($customerId, $admin->id, 'Activity Hardening Course');
        $lessonId = $this->createLesson($customerId, $templateId, null, 'Hardened Lesson', 0, $admin->id);
        $activityId = $this->createActivity($customerId, $templateId, $lessonId, 'Hardened Activity', 0, $admin->id);
        $service = app(CourseTemplatePublishReadinessService::class);

        DB::table('media_file_usages')->where('owner_type', 'course_activity')->where('owner_id', $activityId)->delete();
        DB::table('core_course_template_activities')->where('id', $activityId)->update([
            'activity_type' => 'embedded_video',
            'external_video_url' => 'https://youtube.com.attacker.example/watch?v=dQw4w9WgXcQ',
            'completion_rule' => 'view',
        ]);
        $this->assertContains('activity_source', $service->evaluate($customerId, $service->load($customerId, $templateId))->blockers()->pluck('code')->all());

        DB::table('core_course_template_activities')->where('id', $activityId)->update([
            'external_video_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            'unlock_rule' => 'previous_lesson_completed',
        ]);
        $this->assertSame(['activity_unlock'], $service->evaluate($customerId, $service->load($customerId, $templateId))->blockers()->pluck('code')->all());

        DB::table('core_course_template_activities')->where('id', $activityId)->update([
            'unlock_rule' => 'date_based',
            'unlock_at' => now()->addDay(),
        ]);
        $this->assertSame(['activity_unlock'], $service->evaluate($customerId, $service->load($customerId, $templateId))->blockers()->pluck('code')->all());

        DB::table('core_course_template_activities')->where('id', $activityId)->update([
            'activity_type' => 'live_class',
            'external_video_url' => null,
            'live_class_url' => 'https://meet.example.test/class',
            'completion_rule' => 'join',
            'unlock_rule' => 'none',
        ]);
        $this->assertNotContains('activity', $service->evaluate($customerId, $service->load($customerId, $templateId))->blockers()->pluck('code')->all());

        // A missing live link does not block publish; an insecure one does.
        DB::table('core_course_template_activities')->where('id', $activityId)->update(['live_class_url' => null]);
        $this->assertNotContains('activity_source', $service->evaluate($customerId, $service->load($customerId, $templateId))->blockers()->pluck('code')->all());
        DB::table('core_course_template_activities')->where('id', $activityId)->update(['live_class_url' => 'http://meet.example.test/class']);
        $this->assertContains('activity_source', $service->evaluate($customerId, $service->load($customerId, $templateId))->blockers()->pluck('code')->all());
        DB::table('core_course_template_activities')->where('id', $activityId)->update(['live_class_url' => 'https://meet.example.test/class']);

        DB::table('core_course_template_activities')->where('id', $activityId)->update([
            'activity_type' => 'embedded_video',
            'external_video_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            'live_class_url' => null,
            'completion_rule' => 'view',
            'completion_threshold' => 0,
        ]);
        $this->assertContains('activity_completion', $service->evaluate($customerId, $service->load($customerId, $templateId))->blockers()->pluck('code')->all());
    }

    public function test_publish_loader_detects_cross_tenant_children_and_blocks_a_missing_quiz(): void
    {
        $customerId = $this->createTenant();
        $otherCustomerId = $this->createTenant('tenant-b');
        $admin = $this->createUser($customerId, 'customer_admin');
        $templateId = $this->createTemplate($customerId, $admin->id, 'Tenant Graph Course');
        $lessonId = $this->createLesson($customerId, $templateId, null, 'Tenant Lesson', 0, $admin->id);
        $activityId = $this->createActivity($customerId, $templateId, $lessonId, 'Tenant Activity', 0, $admin->id);
        $service = app(CourseTemplatePublishReadinessService::class);

        DB::table('core_course_template_activities')->where('id', $activityId)->update(['customer_id' => $otherCustomerId]);
        $readiness = $service->evaluate($customerId, $service->load($customerId, $templateId));
        $this->assertContains('activity', $readiness->blockers()->pluck('code')->all());

        $foreignTemplateId = $this->createTemplate($otherCustomerId, $admin->id, 'Foreign Graph Course');
        DB::table('core_course_template_activities')->where('id', $activityId)->update([
            'customer_id' => $customerId,
            'template_id' => $foreignTemplateId,
        ]);
        $readiness = $service->evaluate($customerId, $service->load($customerId, $templateId));
        $this->assertContains('activity', $readiness->blockers()->pluck('code')->all());

        // A quiz never published has no version to freeze (ADR-0032 D1).
        $draftQuiz = DB::table('core_assessment_quizzes')->insertGetId([
            'customer_id' => $customerId, 'created_by' => $admin->id, 'title' => 'Draft', 'assessment_type' => 'exam', 'max_attempts' => 1,
            'show_result_mode' => 'immediately', 'status' => 'draft', 'registration_open' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('core_course_template_activities')->where('id', $activityId)->update([
            'customer_id' => $customerId,
            'template_id' => $templateId,
            'activity_type' => 'quiz',
            'assessment_quiz_id' => $draftQuiz,
            'completion_rule' => 'submit',
        ]);
        DB::table('media_file_usages')->where('owner_type', 'course_activity')->where('owner_id', $activityId)->delete();
        $this->assertSame(
            ['activity_quiz_unavailable'],
            $service->evaluate($customerId, $service->load($customerId, $templateId))->blockers()->pluck('code')->all()
        );
        $this->actingAs($admin)
            ->post("https://tenant-a.localhost/admin/course-templates/{$templateId}/publish")
            ->assertSessionHasErrors('publish');
        $this->assertDatabaseMissing('core_course_template_versions', ['template_id' => $templateId]);

        DB::table('core_course_template_activities')->where('id', $activityId)->update(['assessment_quiz_id' => null]);
        $this->assertSame(
            ['activity_source', 'activity_quiz_unavailable'],
            $service->evaluate($customerId, $service->load($customerId, $templateId))->blockers()->pluck('code')->all()
        );
    }

    public function test_a_quiz_activity_publishes_with_the_quiz_version_current_at_publish(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $templateId = $this->createTemplate($customerId, $admin->id, 'Quiz Course');
        $lessonId = $this->createLesson($customerId, $templateId, null, 'Quiz Lesson', 0, $admin->id);
        $activityId = $this->createActivity($customerId, $templateId, $lessonId, 'Final Quiz', 0, $admin->id);
        DB::table('media_file_usages')->where('owner_type', 'course_activity')->where('owner_id', $activityId)->delete();
        $quizId = DB::table('core_assessment_quizzes')->insertGetId([
            'customer_id' => $customerId, 'created_by' => $admin->id, 'title' => 'Final', 'assessment_type' => 'exam', 'max_attempts' => 2,
            'show_result_mode' => 'hidden', 'status' => 'draft', 'registration_open' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $versionId = DB::table('core_assessment_quiz_versions')->insertGetId([
            'customer_id' => $customerId, 'quiz_id' => $quizId, 'version_no' => 1, 'title' => 'Final', 'assessment_type' => 'exam',
            'max_attempts' => 2, 'show_result_mode' => 'hidden', 'total_points' => 10, 'question_count' => 5, 'sections_snapshot' => '[]',
            'published_by' => $admin->id, 'published_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('core_course_template_activities')->where('id', $activityId)->update([
            'activity_type' => 'quiz', 'assessment_quiz_id' => $quizId, 'completion_rule' => 'pass', 'completion_threshold' => 60,
        ]);
        $service = app(CourseTemplatePublishReadinessService::class);
        $blockers = fn (): array => $service->evaluate($customerId, $service->load($customerId, $templateId))->blockers()->pluck('code')->all();

        // A quiz never published, or archived, cannot be frozen (ADR-0032 D1).
        $this->assertSame(['activity_quiz_unavailable'], $blockers());
        DB::table('core_assessment_quizzes')->where('id', $quizId)->update(['status' => 'archived', 'current_version_id' => $versionId]);
        $this->assertSame(['activity_quiz_unavailable'], $blockers());
        DB::table('core_assessment_quizzes')->where('id', $quizId)->update(['status' => 'published']);
        // "Pass" would reveal a hidden result, and a quiz is never a preview.
        $this->assertSame(['activity_quiz_rules'], $blockers());
        DB::table('core_course_template_activities')->where('id', $activityId)->update(['completion_rule' => 'submit', 'completion_threshold' => null, 'is_preview' => true]);
        $this->assertSame(['activity_quiz_rules'], $blockers());
        DB::table('core_course_template_activities')->where('id', $activityId)->update(['is_preview' => false]);
        $this->assertSame([], $blockers());

        $this->actingAs($admin)->post("https://tenant-a.localhost/admin/course-templates/{$templateId}/publish")->assertSessionHasNoErrors();
        $snapshot = DB::table('core_course_template_version_activities')->where('source_template_activity_id', $activityId)->sole();
        $this->assertSame(['quiz', $quizId, $versionId], [$snapshot->activity_type, (int) $snapshot->assessment_quiz_id_snapshot, (int) $snapshot->assessment_quiz_version_id_snapshot]);

        // The Version page tells which quiz version it froze and the rules of the activity.
        $url = "https://tenant-a.localhost/admin/course-templates/{$templateId}";
        $this->get("{$url}/versions/{$snapshot->template_version_id}")->assertOk()
            ->assertSeeText('Đề: Final (Phiên bản 1)')->assertSeeText('Hoàn thành: Nộp bài kiểm tra');

        // Nothing changed: publish is refused. A quiz published again since then is a change of its own.
        $this->post("{$url}/publish")->assertSessionHasErrors('publish');
        $newQuizVersion = (array) DB::table('core_assessment_quiz_versions')->where('id', $versionId)->first();
        unset($newQuizVersion['id']);
        $newQuizVersionId = DB::table('core_assessment_quiz_versions')->insertGetId(['version_no' => 2] + $newQuizVersion);
        DB::table('core_assessment_quizzes')->where('id', $quizId)->update(['current_version_id' => $newQuizVersionId]);
        $revision = DB::table('core_course_templates')->where('id', $templateId)->value('working_revision');
        $this->get("{$url}/edit?tab=publish")->assertOk()->assertSee('data-publish-change="pending"', false)
            ->assertSeeText('Đề kiểm tra đã xuất bản lại sau Phiên bản 1: Final.');
        $this->post("{$url}/publish", ['working_revision' => $revision])->assertSessionHasNoErrors();
        $this->assertSame([$versionId, $newQuizVersionId], DB::table('core_course_template_version_activities')
            ->where('source_template_activity_id', $activityId)->orderBy('id')->pluck('assessment_quiz_version_id_snapshot')->map(fn ($id): int => (int) $id)->all());
        $this->get("{$url}/edit?tab=publish")->assertOk()->assertSee('data-publish-change="none"', false);
        $this->post("{$url}/publish")->assertSessionHasErrors('publish');
        $this->assertSame(2, DB::table('core_course_template_versions')->where('template_id', $templateId)->count());
    }

    public function test_an_external_link_activity_freezes_its_https_link_and_duplicates_it(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $templateId = $this->createTemplate($customerId, $admin->id, 'Platform Course');
        $lessonId = $this->createLesson($customerId, $templateId, null, 'Platform Lesson', 0, $admin->id);
        $activityId = $this->createActivity($customerId, $templateId, $lessonId, 'Wings practice', 0, $admin->id);
        DB::table('media_file_usages')->where('owner_type', 'course_activity')->where('owner_id', $activityId)->delete();
        $service = app(CourseTemplatePublishReadinessService::class);
        $blockers = fn (): array => $service->evaluate($customerId, $service->load($customerId, $templateId))->blockers()->pluck('code')->all();
        $setLink = fn (?string $url) => DB::table('core_course_template_activities')->where('id', $activityId)
            ->update(['activity_type' => 'external_link', 'external_link_url' => $url]);

        // ADR-0035 §3: a missing link, a non-HTTPS one or one carrying credentials blocks publish.
        foreach ([null, 'http://wings.example.test/class', 'https://user:secret@wings.example.test/class', 'javascript:alert(1)'] as $bad) {
            $setLink($bad);
            $this->assertContains('activity_source', $blockers(), (string) $bad);
        }
        $setLink('https://wings.example.test/class/1');
        $this->assertSame([], $blockers());
        // Only an external link Activity holds a link.
        DB::table('core_course_template_activities')->where('id', $activityId)->update(['activity_type' => 'embedded_video', 'external_video_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ']);
        $this->assertContains('activity_source', $blockers());
        DB::table('core_course_template_activities')->where('id', $activityId)->update(['activity_type' => 'external_link', 'external_video_url' => null]);

        $this->actingAs($admin)->post("https://tenant-a.localhost/admin/course-templates/{$templateId}/publish")->assertSessionHasNoErrors();
        $snapshot = DB::table('core_course_template_version_activities')->where('source_template_activity_id', $activityId)->sole();
        $this->assertSame(['external_link', 'https://wings.example.test/class/1', null], [$snapshot->activity_type, $snapshot->external_link_url_snapshot, $snapshot->media_file_id]);

        // A later edit of the working link leaves the published version as it was.
        $setLink('https://wings.example.test/class/2');
        $this->assertSame('https://wings.example.test/class/1', DB::table('core_course_template_version_activities')->where('id', $snapshot->id)->value('external_link_url_snapshot'));

        $this->actingAs($admin)->get("https://tenant-a.localhost/admin/course-templates/{$templateId}/versions/{$snapshot->template_version_id}")
            ->assertOk()
            ->assertSee('href="https://wings.example.test/class/1" target="_blank" rel="noopener noreferrer"', false)
            ->assertSeeText('Link nền tảng ngoài');

        $this->duplicateToDraft($admin, $templateId, (int) $snapshot->template_version_id);
        $this->assertSame('https://wings.example.test/class/1', DB::table('core_course_template_activities')
            ->where('template_id', $templateId)->where('activity_type', 'external_link')->value('external_link_url'));
    }

    public function test_publish_and_duplicate_preserve_documented_duplicate_content_order_values(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser(
            $customerId,
            'customer_admin',
            'Duplicate Order Admin'
        );
        $templateId = $this->createTemplate(
            $customerId,
            $admin->id,
            'Duplicate Order Course'
        );
        $firstSectionId = $this->createSection(
            $customerId,
            $templateId,
            'First Section',
            1
        );
        $secondSectionId = $this->createSection(
            $customerId,
            $templateId,
            'Second Section',
            1
        );
        $nestedSectionId = $this->createSection(
            $customerId,
            $templateId,
            'Nested Section',
            1,
            $firstSectionId
        );
        $firstDirectId = $this->createLesson(
            $customerId,
            $templateId,
            null,
            'First Direct Lesson',
            3,
            $admin->id
        );
        $secondDirectId = $this->createLesson(
            $customerId,
            $templateId,
            null,
            'Second Direct Lesson',
            3,
            $admin->id
        );
        $firstLessonId = $this->createLesson(
            $customerId,
            $templateId,
            $firstSectionId,
            'First Lesson',
            1,
            $admin->id
        );
        $secondLessonId = $this->createLesson(
            $customerId,
            $templateId,
            $firstSectionId,
            'Second Lesson',
            1,
            $admin->id
        );
        $nestedLessonId = $this->createLesson(
            $customerId,
            $templateId,
            $nestedSectionId,
            'Nested Lesson',
            4,
            $admin->id
        );
        $this->createActivity(
            $customerId,
            $templateId,
            $firstLessonId,
            'First Activity',
            1,
            $admin->id
        );
        $this->createActivity(
            $customerId,
            $templateId,
            $nestedLessonId,
            'Nested Activity',
            2,
            $admin->id
        );
        $this->createActivity($customerId, $templateId, $firstDirectId, 'Direct Activity', 1, $admin->id);
        $this->createActivity($customerId, $templateId, $secondDirectId, 'Second Direct Activity', 1, $admin->id);
        $this->createActivity($customerId, $templateId, $secondLessonId, 'Second Lesson Activity', 1, $admin->id);
        $this->createActivity(
            $customerId,
            $templateId,
            $firstLessonId,
            'Second Activity',
            1,
            $admin->id
        );

        $this->actingAs($admin)
            ->post(
                "https://tenant-a.localhost/admin/course-templates/{$templateId}/publish"
            )
            ->assertSessionDoesntHaveErrors()
            ->assertSessionHas('success', 'Đã xuất bản phiên bản 1.');

        $this->assertDatabaseHas('core_course_template_versions', [
            'customer_id' => $customerId,
            'template_id' => $templateId,
            'status' => 'published',
        ]);

        $version = DB::table('core_course_template_versions')
            ->where('customer_id', $customerId)
            ->where('template_id', $templateId)
            ->first();
        $versionState = $this->versionState(
            $customerId,
            $templateId,
            $version->id
        );
        $this->clearDraftContent($customerId, $templateId);
        $this->createLesson(
            $customerId,
            $templateId,
            null,
            'Stale Draft Lesson',
            99,
            $admin->id
        );

        $this->actingAs($admin)
            ->post(
                "https://tenant-a.localhost/admin/course-templates/{$templateId}/versions/{$version->id}/duplicate-to-draft"
            )
            ->assertSessionDoesntHaveErrors()
            ->assertSessionHas(
                'success',
                'Đã sao chép phiên bản đã xuất bản vào bản nháp.'
            );

        $directLessons = DB::table('core_course_template_lessons')
            ->where('customer_id', $customerId)
            ->where('template_id', $templateId)
            ->whereNull('template_section_id')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
        $this->assertSame(
            ['First Direct Lesson', 'Second Direct Lesson'],
            $directLessons->pluck('title')->all()
        );
        $this->assertSame([3, 3], $directLessons->pluck('sort_order')->all());

        $restoredFirstSection = DB::table('core_course_template_sections')
            ->where('customer_id', $customerId)
            ->where('template_id', $templateId)
            ->where('title', 'First Section')
            ->first();
        $restoredSecondSection = DB::table('core_course_template_sections')
            ->where('customer_id', $customerId)
            ->where('template_id', $templateId)
            ->where('title', 'Second Section')
            ->first();
        $restoredNestedSection = DB::table('core_course_template_sections')
            ->where('customer_id', $customerId)
            ->where('template_id', $templateId)
            ->where('title', 'Nested Section')
            ->first();
        $this->assertSame(1, $restoredFirstSection->display_order);
        $this->assertSame(1, $restoredSecondSection->display_order);
        $this->assertSame(
            $restoredFirstSection->id,
            $restoredNestedSection->parent_section_id
        );

        $restoredSectionLessons = DB::table('core_course_template_lessons')
            ->where('customer_id', $customerId)
            ->where('template_id', $templateId)
            ->where('template_section_id', $restoredFirstSection->id)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
        $this->assertSame([1, 1], $restoredSectionLessons->pluck('sort_order')->all());
        $restoredFirstLesson = $restoredSectionLessons->firstWhere(
            'title',
            'First Lesson'
        );
        $restoredActivities = DB::table('core_course_template_activities')
            ->where('customer_id', $customerId)
            ->where('template_id', $templateId)
            ->where('template_lesson_id', $restoredFirstLesson->id)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
        $this->assertSame([1, 1], $restoredActivities->pluck('sort_order')->all());
        $this->assertSame(
            $versionState,
            $this->versionState($customerId, $templateId, $version->id)
        );
        $this->assertDatabaseMissing('core_course_template_lessons', [
            'customer_id' => $customerId,
            'template_id' => $templateId,
            'title' => 'Stale Draft Lesson',
        ]);
    }

    public function test_template_version_code_sequence_is_tenant_scoped(): void
    {
        $customerA = $this->createTenant();
        $customerB = $this->createTenant('tenant-b');
        $adminA = $this->createUser($customerA, 'customer_admin');
        $adminB = $this->createUser($customerB, 'customer_admin');
        $templateA1 = $this->createTemplate($customerA, $adminA->id, 'Tenant A First');
        $templateA2 = $this->createTemplate($customerA, $adminA->id, 'Tenant A Second');
        $templateB = $this->createTemplate($customerB, $adminB->id, 'Tenant B First');
        $this->addValidContent($customerA, $templateA1, $adminA->id, 'Tenant A First');
        $this->addValidContent($customerA, $templateA2, $adminA->id, 'Tenant A Second');
        $this->addValidContent($customerB, $templateB, $adminB->id, 'Tenant B First');

        $this->actingAs($adminA)
            ->post("https://tenant-a.localhost/admin/course-templates/{$templateA1}/publish")
            ->assertRedirect();
        $this->actingAs($adminA)
            ->post("https://tenant-a.localhost/admin/course-templates/{$templateA2}/publish")
            ->assertRedirect();
        $this->actingAs($adminB)
            ->post("https://tenant-b.localhost/admin/course-templates/{$templateB}/publish")
            ->assertRedirect();

        $this->assertDatabaseHas('core_course_template_versions', [
            'customer_id' => $customerA,
            'template_id' => $templateA1,
            'version_code' => 'VER-20260704-001',
        ]);
        $this->assertDatabaseHas('core_course_template_versions', [
            'customer_id' => $customerA,
            'template_id' => $templateA2,
            'version_code' => 'VER-20260704-002',
        ]);
        $this->assertDatabaseHas('core_course_template_versions', [
            'customer_id' => $customerB,
            'template_id' => $templateB,
            'version_code' => 'VER-20260704-001',
        ]);
    }

    public function test_non_admin_users_cannot_publish(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $teacher = $this->createUser($customerId, 'teacher');
        $student = $this->createUser($customerId, 'student');
        $templateId = $this->createTemplate(
            $customerId,
            $admin->id,
            'Protected Course'
        );

        $this->actingAs($teacher)
            ->post(
                "https://tenant-a.localhost/admin/course-templates/{$templateId}/publish"
            )
            ->assertForbidden();

        $this->actingAs($student)
            ->post(
                "https://tenant-a.localhost/admin/course-templates/{$templateId}/publish"
            )
            ->assertForbidden();

        auth()->logout();

        $this->post(
            "https://tenant-a.localhost/admin/course-templates/{$templateId}/publish"
        )->assertRedirect();

        $this->assertDatabaseCount('core_course_template_versions', 0);
    }

    public function test_publish_is_tenant_isolated(): void
    {
        $customerA = $this->createTenant();
        $customerB = $this->createTenant('tenant-b');
        $adminA = $this->createUser($customerA, 'customer_admin');
        $adminB = $this->createUser($customerB, 'customer_admin');
        $templateB = $this->createTemplate(
            $customerB,
            $adminB->id,
            'Tenant B Course'
        );

        $this->actingAs($adminA)
            ->post(
                "https://tenant-a.localhost/admin/course-templates/{$templateB}/publish"
            )
            ->assertNotFound();

        $this->assertDatabaseCount('core_course_template_versions', 0);
    }

    public function test_admin_can_view_readonly_version_detail_with_snapshot_content(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser(
            $customerId,
            'customer_admin',
            'Detail Admin'
        );
        $templateId = $this->createTemplate(
            $customerId,
            $admin->id,
            'Readonly Snapshot'
        );
        $sectionId = $this->createSection($customerId, $templateId);
        $childSectionId = $this->createSection(
            $customerId,
            $templateId,
            'Nested Hangul',
            1,
            $sectionId
        );
        $directLessonId = $this->createLesson(
            $customerId,
            $templateId,
            null,
            'Direct Snapshot Lesson',
            1,
            $admin->id
        );
        $sectionLessonId = $this->createLesson(
            $customerId,
            $templateId,
            $sectionId,
            'Section Snapshot Lesson',
            1,
            $admin->id
        );
        $blankDescriptionLessonId = $this->createLesson(
            $customerId,
            $templateId,
            $sectionId,
            'Blank Description Lesson',
            2,
            $admin->id
        );
        DB::table('core_course_template_lessons')
            ->where('id', $directLessonId)
            ->update([
                'short_description' => 'Immutable <script>alert("lesson")</script> summary.',
                'description' => 'Detailed description must not replace the short description.',
            ]);
        DB::table('core_course_template_lessons')
            ->where('id', $sectionLessonId)
            ->update([
                'short_description' => null,
                'description' => 'Immutable section lesson description.',
            ]);
        DB::table('core_course_template_lessons')
            ->where('id', $blankDescriptionLessonId)
            ->update([
                'short_description' => '   ',
                'description' => "\n\t",
            ]);
        $this->createActivity(
            $customerId,
            $templateId,
            $directLessonId,
            'Direct Snapshot Activity',
            1,
            $admin->id
        );
        $this->createActivity(
            $customerId,
            $templateId,
            $sectionLessonId,
            'Section Snapshot Activity',
            1,
            $admin->id
        );
        $this->createActivity(
            $customerId,
            $templateId,
            $blankDescriptionLessonId,
            'Blank Description Activity',
            1,
            $admin->id
        );

        $this->actingAs($admin)->post(
            "https://tenant-a.localhost/admin/course-templates/{$templateId}/publish"
        );

        DB::table('core_course_template_lessons')
            ->whereIn('id', [$directLessonId, $sectionLessonId])
            ->update([
                'short_description' => 'Changed draft description.',
                'description' => 'Changed draft detailed description.',
            ]);

        $versionId = (int) DB::table('core_course_template_versions')
            ->where('customer_id', $customerId)
            ->where('template_id', $templateId)
            ->value('id');

        $response = $this->actingAs($admin)
            ->get(
                "https://tenant-a.localhost/admin/course-templates/{$templateId}/versions/{$versionId}"
            )
            ->assertOk()
            ->assertSeeText('Chi tiết phiên bản đã xuất bản')
            ->assertSeeText('Phiên bản 1')
            ->assertSeeText('Phiên bản xuất bản hiện tại')
            ->assertSeeText('Bản chỉnh sửa nguồn')
            ->assertSeeText('Đây là phiên bản lịch sử bất biến')
            ->assertSeeText('Readonly Snapshot')
            ->assertSeeText('Bài học độc lập')
            ->assertSeeText('Direct Snapshot Lesson')
            ->assertSeeText('Immutable <script>alert("lesson")</script> summary.')
            ->assertSeeText('Immutable section lesson description.')
            ->assertSeeText('Blank Description Lesson')
            ->assertDontSeeText('Changed draft description.')
            ->assertDontSeeText('Detailed description must not replace the short description.')
            ->assertDontSee('<script>alert("lesson")</script>', false)
            ->assertSeeText('Direct Snapshot Activity')
            ->assertSeeText('Hangul')
            ->assertSeeText('Section Snapshot Lesson')
            ->assertSeeText('Section Snapshot Activity')
            ->assertSeeText('Lịch sử phiên bản')
            ->assertSeeText('Sao chép vào bản nháp')
            ->assertSee('class="course-template-version-detail"', false)
            ->assertSee('class="course-version-copy-label"', false)
            ->assertSee('class="course-version-copy-content"', false)
            ->assertSee('<dialog class="ui-modal" data-columns="2" data-preview', false)
            ->assertDontSee('media-library-modal-panel', false)
            ->assertSee('role="tablist"', false)
            ->assertSee('id="course-version-direct-tab"', false)
            ->assertSee('id="course-version-sections-tab"', false)
            ->assertSee('role="tabpanel"', false)
            ->assertSee('class="course-template-structure-tab-help"', false)
            ->assertDontSee('course-version-structure-tab-help', false)
            ->assertSee('x-on:keydown.right.prevent', false)
            ->assertSee('x-on:keydown.left.prevent', false)
            ->assertSee('class="course-template-outline-section"', false)
            ->assertSee(
                'class="course-template-lesson-panel course-template-direct-lesson-panel"',
                false
            )
            ->assertSee(
                'class="course-template-section-action-bar course-template-content-toolbar"',
                false
            )
            ->assertSee('class="course-template-lesson-item"', false)
            ->assertSee('class="course-template-activity-item"', false)
            ->assertSee('openVersionPreview', false)
            ->assertDontSeeText('Thời điểm có thể học')
            ->assertDontSeeText('Giáo viên được phân công')
            ->assertDontSeeText('Lưu thay đổi')
            ->assertDontSeeText('Xóa');

        $html = $response->getContent();
        $directPanel = str($html)->between(
            'id="course-version-direct-panel"',
            'id="course-version-sections-panel"'
        );
        $sectionsPanel = str($html)->after('id="course-version-sections-panel"');

        $this->assertStringContainsString('Direct Snapshot Lesson', $directPanel);
        $this->assertStringNotContainsString('Section Snapshot Lesson', $directPanel);
        $this->assertStringContainsString('Section Snapshot Lesson', $sectionsPanel);

        $document = new \DOMDocument;
        @$document->loadHTML($html);
        $xpath = new \DOMXPath($document);
        $contentCard = $xpath->query('//*[@id="course-version-content"]')->item(0);
        $this->assertNotNull($contentCard);
        $descriptionValues = $xpath->query(
            '//*[contains(concat(" ", normalize-space(@class), " "),'
            .' " course-version-copy-content ")]'
        );
        $this->assertSame(2, $descriptionValues->length);
        foreach ($descriptionValues as $descriptionValue) {
            $this->assertFalse(str_starts_with(
                $descriptionValue->textContent,
                "\n"
            ));
        }
        $this->assertSame(0, $xpath->query('.//form', $contentCard)->length);
        $this->assertSame(0, $xpath->query('.//input[not(@type="search")]|.//select|.//textarea', $contentCard)->length);
        $this->assertSame(0, $xpath->query('.//*[contains(@class, "course-version-role-badge")]', $contentCard)->length);
        $this->assertSame(0, $xpath->query('.//*[contains(@class, "course-version-lesson-meta")]', $contentCard)->length);
        $this->assertSame(0, $xpath->query('.//*[contains(@class, "course-version-activity-meta")]', $contentCard)->length);

        $lessonSelector = './/article[contains(concat(" ", normalize-space(@class), " "), " course-template-lesson-item ")]';
        $directLesson = $xpath->query($lessonSelector.'[.//strong[normalize-space()="Direct Snapshot Lesson"]]', $contentCard)->item(0);
        $sectionLesson = $xpath->query($lessonSelector.'[.//strong[normalize-space()="Section Snapshot Lesson"]]', $contentCard)->item(0);
        $blankLesson = $xpath->query($lessonSelector.'[.//strong[normalize-space()="Blank Description Lesson"]]', $contentCard)->item(0);
        foreach ([$directLesson, $sectionLesson, $blankLesson] as $lessonNode) {
            $this->assertNotNull($lessonNode);
        }
        $descriptionSelector = './/*[contains(concat(" ", normalize-space(@class), " "), " course-template-lesson-summary ")]/div/strong/following-sibling::*[1][self::span[contains(concat(" ", normalize-space(@class), " "), " lf-secondary-text ") and contains(concat(" ", normalize-space(@class), " "), " lf-line-clamp-2 ")]]';
        $this->assertSame(1, $xpath->query($descriptionSelector, $directLesson)->length);
        $this->assertSame(1, $xpath->query($descriptionSelector, $sectionLesson)->length);
        $this->assertSame(0, $xpath->query($descriptionSelector, $blankLesson)->length);

        $pageCss = file_get_contents(
            base_path('resources/css/admin/admin-pages.css')
        );
        $this->assertStringContainsString(
            '.course-template-version-detail {'.PHP_EOL
                .'    width: 100%;'.PHP_EOL
                .'    min-width: 0;',
            $pageCss
        );
        $this->assertStringNotContainsString(
            '.course-template-version-detail {'.PHP_EOL
                .'    width: 100%;'.PHP_EOL
                .'    max-width: 960px;',
            $pageCss
        );

        $this->actingAs($admin)
            ->get(
                "https://tenant-a.localhost/admin/course-templates/{$templateId}/edit?tab=history"
            )
            ->assertOk()
            ->assertSee(
                "/admin/course-templates/{$templateId}/versions/{$versionId}",
                false
            );
    }

    public function test_non_admin_users_cannot_view_version_detail(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $teacher = $this->createUser($customerId, 'teacher');
        $student = $this->createUser($customerId, 'student');
        $templateId = $this->createTemplate(
            $customerId,
            $admin->id,
            'Protected Detail'
        );

        $this->actingAs($admin)->post(
            "https://tenant-a.localhost/admin/course-templates/{$templateId}/publish"
        );
        $versionId = (int) DB::table('core_course_template_versions')
            ->where('customer_id', $customerId)
            ->where('template_id', $templateId)
            ->value('id');
        $url = "https://tenant-a.localhost/admin/course-templates/{$templateId}/versions/{$versionId}";

        $this->actingAs($teacher)->get($url)->assertForbidden();
        $this->actingAs($student)->get($url)->assertForbidden();

        auth()->logout();
        $this->get($url)->assertRedirect();
    }

    public function test_version_detail_is_tenant_isolated(): void
    {
        $customerA = $this->createTenant();
        $customerB = $this->createTenant('tenant-b');
        $adminA = $this->createUser($customerA, 'customer_admin');
        $adminB = $this->createUser($customerB, 'customer_admin');
        $templateB = $this->createTemplate(
            $customerB,
            $adminB->id,
            'Tenant B Detail'
        );

        $this->actingAs($adminB)->post(
            "https://tenant-b.localhost/admin/course-templates/{$templateB}/publish"
        );
        $versionB = (int) DB::table('core_course_template_versions')
            ->where('customer_id', $customerB)
            ->where('template_id', $templateB)
            ->value('id');

        $this->actingAs($adminA)
            ->get(
                "https://tenant-a.localhost/admin/course-templates/{$templateB}/versions/{$versionB}"
            )
            ->assertNotFound();
    }

    public function test_missing_version_detail_returns_not_found(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $templateId = $this->createTemplate(
            $customerId,
            $admin->id,
            'Missing Version'
        );

        $this->actingAs($admin)
            ->get(
                "https://tenant-a.localhost/admin/course-templates/{$templateId}/versions/999999"
            )
            ->assertNotFound();
    }

    public function test_admin_can_duplicate_version_to_the_single_existing_draft(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser(
            $customerId,
            'customer_admin',
            'Duplicate Admin'
        );
        $templateId = $this->createTemplate(
            $customerId,
            $admin->id,
            'Restorable Course'
        );
        // Lesson unlock rules belong to a self-paced course (ADR-0022 Amendment 1.2).
        DB::table('core_course_templates')->where('id', $templateId)->update(['course_type' => 'self_paced']);
        $categoryId = $this->createCategory(
            $customerId,
            $admin->id,
            'Historic Category'
        );

        DB::table('core_course_templates')
            ->where('customer_id', $customerId)
            ->where('id', $templateId)
            ->update([
                'category_id' => $categoryId,
            ]);

        $sectionId = $this->createSection($customerId, $templateId);
        $childSectionId = $this->createSection(
            $customerId,
            $templateId,
            'Nested Hangul',
            1,
            $sectionId
        );
        $directFirstId = $this->createLesson(
            $customerId,
            $templateId,
            null,
            'Direct First',
            1,
            $admin->id
        );
        $directLaterId = $this->createLesson(
            $customerId,
            $templateId,
            null,
            'Direct Later',
            2,
            $admin->id
        );
        $sectionLessonId = $this->createLesson(
            $customerId,
            $templateId,
            $childSectionId,
            'Section Lesson',
            1,
            $admin->id
        );
        $activityFirstId = $this->createActivity(
            $customerId,
            $templateId,
            $directFirstId,
            'Activity First',
            1,
            $admin->id
        );
        $activityLaterId = $this->createActivity(
            $customerId,
            $templateId,
            $directFirstId,
            'Activity Later',
            2,
            $admin->id
        );
        $this->createActivity(
            $customerId,
            $templateId,
            $directLaterId,
            'Direct Later Activity',
            1,
            $admin->id
        );
        $this->createActivity(
            $customerId,
            $templateId,
            $sectionLessonId,
            'Section Activity',
            1,
            $admin->id
        );

        DB::table('core_course_template_lessons')
            ->where('customer_id', $customerId)
            ->where('id', $directLaterId)
            ->update([
                'unlock_rule' => 'previous_lesson_completed',
                'unlock_after_lesson_id' => $directFirstId,
            ]);
        DB::table('core_course_template_activities')
            ->where('customer_id', $customerId)
            ->where('id', $activityLaterId)
            ->update([
                'unlock_rule' => 'previous_activity_completed',
                'unlock_after_activity_id' => $activityFirstId,
            ]);

        $this->actingAs($admin)->post(
            "https://tenant-a.localhost/admin/course-templates/{$templateId}/publish"
        )->assertRedirect();

        $version = DB::table('core_course_template_versions')
            ->where('customer_id', $customerId)
            ->where('template_id', $templateId)
            ->first();
        $this->assertNotNull($version);
        DB::table('core_course_template_version_lessons')
            ->where('customer_id', $customerId)
            ->where('template_version_id', $version->id)
            ->update(['lesson_type' => 'final_exam']);

        $versionState = $this->versionState(
            $customerId,
            $templateId,
            $version->id
        );
        $lastPublishedAt = DB::table('core_course_templates')
            ->where('customer_id', $customerId)
            ->where('id', $templateId)
            ->value('last_version_published_at');

        DB::table('core_course_templates')
            ->where('customer_id', $customerId)
            ->where('id', $templateId)
            ->update([
                'category_id' => null,
                'title' => 'Changed Working Draft',
                'status' => 'active',
                'working_revision' => 11,
            ]);
        DB::table('core_course_categories')
            ->where('customer_id', $customerId)
            ->where('id', $categoryId)
            ->delete();

        $this->clearDraftContent($customerId, $templateId);
        $staleSectionId = $this->createSection($customerId, $templateId);
        DB::table('core_course_template_sections')
            ->where('customer_id', $customerId)
            ->where('id', $staleSectionId)
            ->update([
                'title' => 'Stale Section',
            ]);
        $staleLessonId = $this->createLesson(
            $customerId,
            $templateId,
            $staleSectionId,
            'Stale Lesson',
            1,
            $admin->id
        );
        $this->createActivity(
            $customerId,
            $templateId,
            $staleLessonId,
            'Stale Activity',
            1,
            $admin->id
        );

        $duplicateUrl = "https://tenant-a.localhost/admin/course-templates/{$templateId}/versions/{$version->id}/duplicate-to-draft";
        $this->withSession(['locale' => 'en'])
            ->actingAs($admin)
            ->get(
                "https://tenant-a.localhost/admin/course-templates/{$templateId}/edit?tab=history"
            )
            ->assertOk()
            ->assertSee('data-tooltip="Duplicate to Draft"', false)
            ->assertSee(
                'Replace the draft content with Version 1? The program returns to Draft and must be published again. Published versions do not change.',
                false
            );

        $this->actingAs($admin)
            ->post($duplicateUrl)
            ->assertRedirect(
                "https://tenant-a.localhost/admin/course-templates/{$templateId}/edit?tab=structure"
            )
            ->assertSessionHas(
                'success',
                'Published version duplicated to draft successfully.'
            );

        $template = DB::table('core_course_templates')
            ->where('customer_id', $customerId)
            ->where('id', $templateId)
            ->first();

        $this->assertNotNull($template);
        $this->assertSame('Restorable Course', $template->title);
        $this->assertSame('draft', $template->status);
        $this->assertSame(12, $template->working_revision);
        $this->assertNull($template->category_id);
        $this->assertNull($template->intro_video_source);
        $this->assertNull($template->intro_image_media_file_id);
        $this->assertNull($template->intro_video_media_file_id);
        $this->assertEquals(
            $lastPublishedAt,
            $template->last_version_published_at
        );

        $this->assertDatabaseMissing('core_course_template_sections', [
            'customer_id' => $customerId,
            'template_id' => $templateId,
            'title' => 'Stale Section',
        ]);
        $this->assertDatabaseMissing('core_course_template_lessons', [
            'customer_id' => $customerId,
            'template_id' => $templateId,
            'title' => 'Stale Lesson',
        ]);
        // A self-paced course has no lesson type: a Version frozen with one restores it as regular (ADR-0022 Amendment 1.2).
        $this->assertDatabaseMissing('core_course_template_lessons', [
            'customer_id' => $customerId,
            'template_id' => $templateId,
            'lesson_type' => 'final_exam',
        ]);
        $this->assertDatabaseMissing('core_course_template_activities', [
            'customer_id' => $customerId,
            'template_id' => $templateId,
            'title' => 'Stale Activity',
        ]);

        $directLessons = DB::table('core_course_template_lessons')
            ->where('customer_id', $customerId)
            ->where('template_id', $templateId)
            ->whereNull('template_section_id')
            ->orderBy('sort_order')
            ->get();
        $this->assertSame(
            ['Direct First', 'Direct Later'],
            $directLessons->pluck('title')->all()
        );
        $this->assertSame(
            $directLessons[0]->id,
            $directLessons[1]->unlock_after_lesson_id
        );

        $section = DB::table('core_course_template_sections')
            ->where('customer_id', $customerId)
            ->where('template_id', $templateId)
            ->where('title', 'Hangul')
            ->first();
        $this->assertNotNull($section);
        $childSection = DB::table('core_course_template_sections')
            ->where('customer_id', $customerId)
            ->where('template_id', $templateId)
            ->where('title', 'Nested Hangul')
            ->first();
        $this->assertNotNull($childSection);
        $this->assertSame($section->id, $childSection->parent_section_id);
        $this->assertSame(1, (int) $section->allows_lessons);
        $this->assertSame(1, (int) $childSection->allows_lessons);
        $this->assertDatabaseHas('core_course_template_lessons', [
            'customer_id' => $customerId,
            'template_id' => $templateId,
            'template_section_id' => $childSection->id,
            'title' => 'Section Lesson',
            'sort_order' => 1,
        ]);

        $restoredDirectFirst = $directLessons->first();
        $directActivities = DB::table('core_course_template_activities')
            ->where('customer_id', $customerId)
            ->where('template_id', $templateId)
            ->where('template_lesson_id', $restoredDirectFirst->id)
            ->orderBy('sort_order')
            ->get();
        $this->assertSame(
            ['Activity First', 'Activity Later'],
            $directActivities->pluck('title')->all()
        );
        $this->assertSame(
            $directActivities[0]->id,
            $directActivities[1]->unlock_after_activity_id
        );
        $this->assertDatabaseHas('core_course_template_activities', [
            'customer_id' => $customerId,
            'template_id' => $templateId,
            'title' => 'Section Activity',
            'sort_order' => 1,
        ]);

        $this->assertSame(
            $versionState,
            $this->versionState(
                $customerId,
                $templateId,
                $version->id
            )
        );
        $this->assertSame(
            1,
            DB::table('core_course_template_versions')
                ->where('customer_id', $customerId)
                ->where('template_id', $templateId)
                ->count()
        );
        $this->assertSame(
            $version->id,
            DB::table('core_course_template_versions')
                ->where('customer_id', $customerId)
                ->where('template_id', $templateId)
                ->where('is_current', true)
                ->value('id')
        );
        $this->assertSame(
            1,
            DB::table('core_course_templates')
                ->where('customer_id', $customerId)
                ->where('id', $templateId)
                ->count()
        );

        $audit = DB::table('saas_audit_logs')
            ->where('customer_id', $customerId)
            ->where(
                'action',
                'course_template_version_duplicated_to_draft'
            )
            ->first();
        $this->assertNotNull($audit);
        $this->assertSame($admin->id, $audit->actor_id);
        $this->assertSame(
            $version->id,
            json_decode($audit->after, true)[
                'source_template_version_id'
            ]
        );

        // An archived Template is read-only: no duplicate action, and a direct request is rejected unchanged.
        DB::table('core_course_templates')->where('id', $templateId)->update(['status' => 'archived']);
        $revision = DB::table('core_course_templates')->where('id', $templateId)->value('working_revision');
        $this->actingAs($admin)->get("https://tenant-a.localhost/admin/course-templates/{$templateId}/edit?tab=history")
            ->assertOk()
            ->assertDontSee('data-history-duplicate', false)
            ->assertSee('data-history-view', false);
        $this->actingAs($admin)->post($duplicateUrl)->assertSessionHasErrors('duplicate');
        $this->assertDatabaseHas('core_course_templates', ['id' => $templateId, 'status' => 'archived', 'working_revision' => $revision]);
    }

    public function test_all_previous_can_publish_duplicate_and_republish_without_restoring_expanded_working_edges(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser(
            $customerId,
            'customer_admin',
            'Prerequisite Duplicate Admin'
        );
        $templateId = $this->createTemplate(
            $customerId,
            $admin->id,
            'Prerequisite Duplicate Course'
        );
        // Lesson unlock rules belong to a self-paced course (ADR-0022 Amendment 1.2).
        DB::table('core_course_templates')->where('id', $templateId)->update(['course_type' => 'self_paced']);

        $lessonIds = [];
        foreach ([
            'First Lesson',
            'Second Lesson',
            'All Previous Lesson',
            'Selected Lesson',
        ] as $order => $title) {
            $lessonIds[$title] = $this->createLesson(
                $customerId,
                $templateId,
                null,
                $title,
                $order + 1,
                $admin->id
            );
            $this->createActivity(
                $customerId,
                $templateId,
                $lessonIds[$title],
                $title.' Activity',
                1,
                $admin->id
            );
        }

        DB::table('core_course_template_lessons')
            ->where('id', $lessonIds['All Previous Lesson'])
            ->update([
                'unlock_rule' => 'all_previous_lessons_completed',
                'prerequisite_match' => null,
            ]);
        DB::table('core_course_template_lessons')
            ->where('id', $lessonIds['Selected Lesson'])
            ->update([
                'unlock_rule' => 'selected_lessons_completed',
                'prerequisite_match' => 'all',
            ]);
        foreach ([
            $lessonIds['First Lesson'],
            $lessonIds['All Previous Lesson'],
        ] as $order => $prerequisiteId) {
            DB::table('core_course_template_lesson_prerequisites')->insert([
                'customer_id' => $customerId,
                'template_id' => $templateId,
                'lesson_id' => $lessonIds['Selected Lesson'],
                'prerequisite_lesson_id' => $prerequisiteId,
                'sort_order' => $order,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $publishUrl = "https://tenant-a.localhost/admin/course-templates/{$templateId}/publish";
        $this->actingAs($admin)
            ->post($publishUrl)
            ->assertSessionDoesntHaveErrors();

        $firstVersion = DB::table('core_course_template_versions')
            ->where('customer_id', $customerId)
            ->where('template_id', $templateId)
            ->where('version_number', 1)
            ->first();
        $this->assertNotNull($firstVersion);

        $firstVersionLessons = DB::table(
            'core_course_template_version_lessons'
        )
            ->where('customer_id', $customerId)
            ->where('template_version_id', $firstVersion->id)
            ->get()
            ->keyBy('title_snapshot');
        $this->assertSame(
            'all_previous_lessons_completed',
            $firstVersionLessons['All Previous Lesson']->unlock_rule_snapshot
        );
        $this->assertNull(
            $firstVersionLessons['All Previous Lesson']
                ->prerequisite_match_snapshot
        );
        $this->assertSame(
            'selected_lessons_completed',
            $firstVersionLessons['Selected Lesson']->unlock_rule_snapshot
        );
        $this->assertSame(
            'all',
            $firstVersionLessons['Selected Lesson']
                ->prerequisite_match_snapshot
        );
        $this->assertSame(
            2,
            DB::table('core_course_template_version_lesson_prerequisites')
                ->where(
                    'version_lesson_id',
                    $firstVersionLessons['All Previous Lesson']->id
                )
                ->count()
        );
        $this->assertSame(
            [
                $firstVersionLessons['First Lesson']->id,
                $firstVersionLessons['Second Lesson']->id,
            ],
            DB::table('core_course_template_version_lesson_prerequisites')
                ->where(
                    'version_lesson_id',
                    $firstVersionLessons['All Previous Lesson']->id
                )
                ->orderBy('sort_order')
                ->pluck('prerequisite_version_lesson_id')
                ->all()
        );
        $this->assertSame(
            [
                $firstVersionLessons['First Lesson']->id,
                $firstVersionLessons['All Previous Lesson']->id,
            ],
            DB::table('core_course_template_version_lesson_prerequisites')
                ->where(
                    'version_lesson_id',
                    $firstVersionLessons['Selected Lesson']->id
                )
                ->orderBy('sort_order')
                ->pluck('prerequisite_version_lesson_id')
                ->all()
        );

        $this->actingAs($admin)
            ->post(
                "https://tenant-a.localhost/admin/course-templates/{$templateId}/versions/{$firstVersion->id}/duplicate-to-draft"
            )
            ->assertSessionDoesntHaveErrors();

        $restoredLessons = DB::table('core_course_template_lessons')
            ->where('customer_id', $customerId)
            ->where('template_id', $templateId)
            ->get()
            ->keyBy('title');
        $restoredAllPrevious = $restoredLessons['All Previous Lesson'];
        $restoredSelected = $restoredLessons['Selected Lesson'];

        $this->assertSame(
            'all_previous_lessons_completed',
            $restoredAllPrevious->unlock_rule
        );
        $this->assertSame(
            0,
            DB::table('core_course_template_lesson_prerequisites')
                ->where('lesson_id', $restoredAllPrevious->id)
                ->count()
        );
        $this->assertSame(
            2,
            DB::table('core_course_template_lesson_prerequisites')
                ->where('lesson_id', $restoredSelected->id)
                ->count()
        );

        DB::table('core_course_templates')
            ->where('customer_id', $customerId)
            ->where('id', $templateId)
            ->update(['status' => 'active']);

        $this->actingAs($admin)
            ->post($publishUrl)
            ->assertSessionDoesntHaveErrors();

        $secondVersion = DB::table('core_course_template_versions')
            ->where('customer_id', $customerId)
            ->where('template_id', $templateId)
            ->where('version_number', 2)
            ->first();
        $this->assertNotNull($secondVersion);

        $secondVersionLessons = DB::table(
            'core_course_template_version_lessons'
        )
            ->where('customer_id', $customerId)
            ->where('template_version_id', $secondVersion->id)
            ->get()
            ->keyBy('title_snapshot');
        $this->assertSame(
            2,
            DB::table('core_course_template_version_lesson_prerequisites')
                ->where(
                    'version_lesson_id',
                    $secondVersionLessons['All Previous Lesson']->id
                )
                ->count()
        );
        $this->assertSame(
            2,
            DB::table('core_course_template_version_lesson_prerequisites')
                ->where(
                    'version_lesson_id',
                    $secondVersionLessons['Selected Lesson']->id
                )
                ->count()
        );
    }

    public function test_non_admin_users_cannot_duplicate_version_to_draft(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $teacher = $this->createUser($customerId, 'teacher');
        $student = $this->createUser($customerId, 'student');
        $templateId = $this->createTemplate(
            $customerId,
            $admin->id,
            'Protected Duplicate'
        );

        $this->actingAs($admin)->post(
            "https://tenant-a.localhost/admin/course-templates/{$templateId}/publish"
        );
        $versionId = (int) DB::table('core_course_template_versions')
            ->where('customer_id', $customerId)
            ->where('template_id', $templateId)
            ->value('id');
        $url = "https://tenant-a.localhost/admin/course-templates/{$templateId}/versions/{$versionId}/duplicate-to-draft";
        $draftBefore = $this->draftState($customerId, $templateId);

        $this->actingAs($teacher)->post($url)->assertForbidden();
        $this->actingAs($student)->post($url)->assertForbidden();

        auth()->logout();
        $this->post($url)->assertRedirect();

        $this->assertSame(
            $draftBefore,
            $this->draftState($customerId, $templateId)
        );
        $this->assertDatabaseMissing('saas_audit_logs', [
            'customer_id' => $customerId,
            'action' => 'course_template_version_duplicated_to_draft',
        ]);
    }

    public function test_duplicate_version_to_draft_is_tenant_isolated(): void
    {
        $customerA = $this->createTenant();
        $customerB = $this->createTenant('tenant-b');
        $adminA = $this->createUser($customerA, 'customer_admin');
        $adminB = $this->createUser($customerB, 'customer_admin');
        $templateB = $this->createTemplate(
            $customerB,
            $adminB->id,
            'Tenant B Duplicate'
        );

        $this->actingAs($adminB)->post(
            "https://tenant-b.localhost/admin/course-templates/{$templateB}/publish"
        );
        $versionB = (int) DB::table('core_course_template_versions')
            ->where('customer_id', $customerB)
            ->where('template_id', $templateB)
            ->value('id');
        $draftBefore = $this->draftState($customerB, $templateB);

        $this->actingAs($adminA)
            ->post(
                "https://tenant-a.localhost/admin/course-templates/{$templateB}/versions/{$versionB}/duplicate-to-draft"
            )
            ->assertNotFound();

        $this->assertSame(
            $draftBefore,
            $this->draftState($customerB, $templateB)
        );
        $this->assertDatabaseMissing('saas_audit_logs', [
            'customer_id' => $customerA,
            'action' => 'course_template_version_duplicated_to_draft',
        ]);
    }

    public function test_duplicate_validation_failure_keeps_current_draft_intact(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $templateId = $this->createTemplate(
            $customerId,
            $admin->id,
            'Slug Source'
        );
        $lessonId = $this->createLesson(
            $customerId,
            $templateId,
            null,
            'Original Lesson',
            1,
            $admin->id
        );
        $this->createActivity($customerId, $templateId, $lessonId, 'Original Activity', 1, $admin->id);

        $this->actingAs($admin)->post(
            "https://tenant-a.localhost/admin/course-templates/{$templateId}/publish"
        );
        $versionId = (int) DB::table('core_course_template_versions')
            ->where('customer_id', $customerId)
            ->where('template_id', $templateId)
            ->value('id');

        DB::table('core_course_templates')
            ->where('customer_id', $customerId)
            ->where('id', $templateId)
            ->update([
                'title' => 'Current Working Draft',
                'working_revision' => 9,
            ]);
        DB::table('core_course_template_versions')
            ->where('id', $versionId)
            ->update(['intro_video_source_snapshot' => 'embed']);
        $draftBefore = $this->draftState($customerId, $templateId);

        $this->actingAs($admin)
            ->from(
                "https://tenant-a.localhost/admin/course-templates/{$templateId}/edit?tab=history"
            )
            ->post(
                "https://tenant-a.localhost/admin/course-templates/{$templateId}/versions/{$versionId}/duplicate-to-draft"
            )
            ->assertRedirect(
                "https://tenant-a.localhost/admin/course-templates/{$templateId}/edit?tab=history"
            )
            ->assertSessionHasErrors('duplicate');

        $this->assertSame(
            $draftBefore,
            $this->draftState($customerId, $templateId)
        );
        $this->assertDatabaseMissing('saas_audit_logs', [
            'customer_id' => $customerId,
            'action' => 'course_template_version_duplicated_to_draft',
        ]);
    }

    public function test_duplicate_rejects_invalid_snapshot_order_and_rolls_back(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $templateId = $this->createTemplate(
            $customerId,
            $admin->id,
            'Invalid Snapshot Order'
        );
        $lessonId = $this->createLesson(
            $customerId,
            $templateId,
            null,
            'Published Lesson',
            1,
            $admin->id
        );
        $this->createActivity($customerId, $templateId, $lessonId, 'Published Activity', 1, $admin->id);
        $this->actingAs($admin)->post(
            "https://tenant-a.localhost/admin/course-templates/{$templateId}/publish"
        );
        $version = DB::table('core_course_template_versions')
            ->where('customer_id', $customerId)
            ->where('template_id', $templateId)
            ->first();
        DB::table('core_course_template_version_lessons')
            ->where('customer_id', $customerId)
            ->where('template_version_id', $version->id)
            ->update(['sort_order' => -1]);
        DB::table('core_course_templates')
            ->where('customer_id', $customerId)
            ->where('id', $templateId)
            ->update(['title' => 'Current Draft Must Remain']);
        $draftBefore = $this->draftState($customerId, $templateId);

        $this->actingAs($admin)
            ->from(
                "https://tenant-a.localhost/admin/course-templates/{$templateId}/edit?tab=history"
            )
            ->post(
                "https://tenant-a.localhost/admin/course-templates/{$templateId}/versions/{$version->id}/duplicate-to-draft"
            )
            ->assertSessionHasErrors('duplicate');

        $this->assertSame(
            $draftBefore,
            $this->draftState($customerId, $templateId)
        );
        $this->assertSame(
            -1,
            DB::table('core_course_template_version_lessons')
                ->where('customer_id', $customerId)
                ->where('template_version_id', $version->id)
                ->value('sort_order')
        );
        $this->assertDatabaseMissing('saas_audit_logs', [
            'customer_id' => $customerId,
            'action' => 'course_template_version_duplicated_to_draft',
        ]);
    }

    public function test_duplicate_rejects_semantically_invalid_prerequisite_snapshots_without_changing_draft(): void
    {
        $customerId = $this->createTenant();
        $otherCustomerId = $this->createTenant('tenant-b');
        $admin = $this->createUser($customerId, 'customer_admin');
        $templateId = $this->createTemplate(
            $customerId,
            $admin->id,
            'Invalid Prerequisite Snapshot'
        );
        $sectionId = $this->createSection(
            $customerId,
            $templateId,
            'Section Lane'
        );
        $lessonIds = [];
        foreach ([
            ['First Direct', null],
            ['Second Direct', null],
            ['Dependent Direct', null],
            ['Future Direct', null],
            ['Section Lesson', $sectionId],
        ] as $order => [$title, $lessonSectionId]) {
            $lessonIds[$title] = $this->createLesson(
                $customerId,
                $templateId,
                $lessonSectionId,
                $title,
                $order + 1,
                $admin->id
            );
            $this->createActivity(
                $customerId,
                $templateId,
                $lessonIds[$title],
                $title.' Activity',
                1,
                $admin->id
            );
        }
        DB::table('core_course_template_lessons')
            ->where('id', $lessonIds['Dependent Direct'])
            ->update([
                'unlock_rule' => 'selected_lessons_completed',
                'prerequisite_match' => 'all',
            ]);
        DB::table('core_course_template_lesson_prerequisites')->insert([
            'customer_id' => $customerId,
            'template_id' => $templateId,
            'lesson_id' => $lessonIds['Dependent Direct'],
            'prerequisite_lesson_id' => $lessonIds['First Direct'],
            'sort_order' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin)
            ->post(
                "https://tenant-a.localhost/admin/course-templates/{$templateId}/publish"
            )
            ->assertSessionDoesntHaveErrors();
        $this->bumpWorkingRevision($templateId);
        $this->actingAs($admin)
            ->post(
                "https://tenant-a.localhost/admin/course-templates/{$templateId}/publish"
            )
            ->assertSessionDoesntHaveErrors();

        $version = DB::table('core_course_template_versions')
            ->where('customer_id', $customerId)
            ->where('template_id', $templateId)
            ->where('version_number', 1)
            ->first();
        $otherVersionId = (int) DB::table('core_course_template_versions')
            ->where('customer_id', $customerId)
            ->where('template_id', $templateId)
            ->where('version_number', 2)
            ->value('id');
        $versionLessons = DB::table('core_course_template_version_lessons')
            ->where('customer_id', $customerId)
            ->where('template_version_id', $version->id)
            ->get()
            ->keyBy('title_snapshot');
        $edge = DB::table(
            'core_course_template_version_lesson_prerequisites'
        )
            ->where(
                'version_lesson_id',
                $versionLessons['Dependent Direct']->id
            )
            ->first();
        $this->assertNotNull($edge);

        DB::table('core_course_templates')
            ->where('id', $templateId)
            ->update([
                'title' => 'Current Draft Must Survive Graph Validation',
                'working_revision' => 9,
            ]);
        $draftBefore = $this->draftState($customerId, $templateId);
        $duplicateUrl = "https://tenant-a.localhost/admin/course-templates/{$templateId}/versions/{$version->id}/duplicate-to-draft";
        $assertRejected = function () use (
            $admin,
            $customerId,
            $templateId,
            $duplicateUrl,
            $draftBefore
        ): void {
            $this->actingAs($admin)
                ->from(
                    "https://tenant-a.localhost/admin/course-templates/{$templateId}/edit?tab=history"
                )
                ->post($duplicateUrl)
                ->assertSessionHasErrors('duplicate');
            $this->assertSame(
                $draftBefore,
                $this->draftState($customerId, $templateId)
            );
        };

        DB::table('core_course_template_version_lessons')
            ->where('id', $versionLessons['Dependent Direct']->id)
            ->update(['prerequisite_match_snapshot' => null]);
        $assertRejected();
        DB::table('core_course_template_version_lessons')
            ->where('id', $versionLessons['Dependent Direct']->id)
            ->update(['prerequisite_match_snapshot' => 'all']);

        DB::table('core_course_template_version_lesson_prerequisites')
            ->where('id', $edge->id)
            ->update([
                'prerequisite_version_lesson_id' => $versionLessons['Future Direct']->id,
            ]);
        $assertRejected();
        DB::table('core_course_template_version_lesson_prerequisites')
            ->where('id', $edge->id)
            ->update([
                'prerequisite_version_lesson_id' => $versionLessons['First Direct']->id,
            ]);

        DB::table('core_course_template_version_lesson_prerequisites')
            ->where('id', $edge->id)
            ->update([
                'prerequisite_version_lesson_id' => $versionLessons['Section Lesson']->id,
            ]);
        $assertRejected();
        DB::table('core_course_template_version_lesson_prerequisites')
            ->where('id', $edge->id)
            ->update([
                'prerequisite_version_lesson_id' => $versionLessons['First Direct']->id,
            ]);

        DB::table('core_course_template_version_lesson_prerequisites')
            ->where('id', $edge->id)
            ->update(['sort_order' => 3]);
        $assertRejected();
        DB::table('core_course_template_version_lesson_prerequisites')
            ->where('id', $edge->id)
            ->update(['sort_order' => 0]);

        DB::table('core_course_template_version_lessons')
            ->where('id', $versionLessons['Dependent Direct']->id)
            ->update([
                'unlock_rule_snapshot' => 'all_previous_lessons_completed',
                'prerequisite_match_snapshot' => null,
            ]);
        $assertRejected();
        DB::table('core_course_template_version_lessons')
            ->where('id', $versionLessons['Dependent Direct']->id)
            ->update([
                'unlock_rule_snapshot' => 'selected_lessons_completed',
                'prerequisite_match_snapshot' => 'all',
            ]);

        DB::table('core_course_template_version_lesson_prerequisites')
            ->where('id', $edge->id)
            ->update(['template_version_id' => $otherVersionId]);
        $assertRejected();
        DB::table('core_course_template_version_lesson_prerequisites')
            ->where('id', $edge->id)
            ->update(['template_version_id' => $version->id]);

        DB::table('core_course_template_version_lesson_prerequisites')
            ->where('id', $edge->id)
            ->update(['customer_id' => $otherCustomerId]);
        $assertRejected();

        $this->assertDatabaseMissing('saas_audit_logs', [
            'customer_id' => $customerId,
            'action' => 'course_template_version_duplicated_to_draft',
        ]);
    }

    public function test_publish_information_category_is_tenant_scoped_active_and_locked(): void
    {
        $customerId = $this->createTenant();
        $otherCustomerId = $this->createTenant('tenant-b');
        $admin = $this->createUser($customerId, 'customer_admin', 'Category Admin');
        $otherAdmin = $this->createUser($otherCustomerId, 'customer_admin', 'Other Admin');
        $templateId = $this->createTemplate($customerId, $admin->id, 'Category Course');
        $this->addValidContent($customerId, $templateId, $admin->id, 'Category');
        $service = app(CourseTemplatePublishReadinessService::class);

        $this->assertTrue($service->evaluate($customerId, $service->load($customerId, $templateId))->isReady());
        $this->actingAs($admin)->post("https://tenant-a.localhost/admin/course-templates/{$templateId}/publish")
            ->assertSessionDoesntHaveErrors();
        $version = DB::table('core_course_template_versions')->where('template_id', $templateId)->first();
        $this->assertNotNull($version->category_name_snapshot);

        $categoryId = DB::table('core_course_templates')->where('id', $templateId)->value('category_id');
        DB::table('core_course_categories')->where('id', $categoryId)->update(['status' => 'inactive']);
        $readiness = $service->evaluate($customerId, $service->load($customerId, $templateId));
        $this->assertSame(['template_category_inactive'], $readiness->blockers()->pluck('code')->all());
        $this->actingAs($admin)->post("https://tenant-a.localhost/admin/course-templates/{$templateId}/publish")
            ->assertSessionHasErrors('publish');
        $this->assertSame(1, DB::table('core_course_template_versions')->where('template_id', $templateId)->count());
        $this->assertSame($version->id, DB::table('core_course_template_versions')->where('template_id', $templateId)->where('is_current', true)->value('id'));

        DB::table('core_course_templates')->where('id', $templateId)->update(['category_id' => null]);
        $this->assertSame(['template_category'], $service->evaluate($customerId, $service->load($customerId, $templateId))->blockers()->pluck('code')->all());

        $foreignCategory = $this->createCategory($otherCustomerId, $otherAdmin->id, 'Foreign Category');
        DB::table('core_course_templates')->where('id', $templateId)->update(['category_id' => $foreignCategory]);
        $foreign = $service->evaluate($customerId, $service->load($customerId, $templateId));
        $this->assertSame(['template_category'], $foreign->blockers()->pluck('code')->all());
        $this->assertSame('#category_id', parse_url($foreign->blockers()->first()->targetUrl('admin.course-templates', $templateId), PHP_URL_FRAGMENT) ? '#'.parse_url($foreign->blockers()->first()->targetUrl('admin.course-templates', $templateId), PHP_URL_FRAGMENT) : null);
    }

    public function test_publish_information_text_difficulty_and_estimates_fail_closed_without_changing_nullable_policy(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin', 'Information Admin');
        $templateId = $this->createTemplate($customerId, $admin->id, 'Khóa học English 日本語');
        $this->addValidContent($customerId, $templateId, $admin->id, 'Information');
        $service = app(CourseTemplatePublishReadinessService::class);

        DB::table('core_course_templates')->where('id', $templateId)->update([
            'short_description' => null,
            'description' => null,
            'difficulty_level' => null,
            'estimated_minutes_per_lesson' => null,
            'estimated_lesson_count' => null,
            'publisher_name' => 'Nhà xuất bản LearnForge',
        ]);
        $this->assertTrue($service->evaluate($customerId, $service->load($customerId, $templateId))->isReady());

        foreach ([
            ['title', '   ', 'template_title'],
            ['title', str_repeat('a', 256), 'template_title'],
            ['publisher_name', null, 'template_publisher'],
            ['publisher_name', " \t ", 'template_publisher'],
            ['publisher_name', str_repeat('p', 256), 'template_publisher'],
            ['short_description', str_repeat('s', 501), 'template_short_description'],
            ['difficulty_level', 'expert', 'template_difficulty'],
            ['estimated_minutes_per_lesson', 0, 'template_estimated_minutes'],
            ['estimated_minutes_per_lesson', -1, 'template_estimated_minutes'],
            ['estimated_minutes_per_lesson', '1.5', 'template_estimated_minutes'],
            ['estimated_lesson_count', 0, 'template_estimated_lesson_count'],
            ['estimated_lesson_count', -1, 'template_estimated_lesson_count'],
            ['estimated_lesson_count', '2.5', 'template_estimated_lesson_count'],
        ] as [$field, $value, $code]) {
            $original = DB::table('core_course_templates')->where('id', $templateId)->value($field);
            try {
                DB::table('core_course_templates')->where('id', $templateId)->update([$field => $value]);
            } catch (QueryException) {
                // MariaDB refuses the value itself (column width, CHECK, UNSIGNED): nothing to publish.
                $this->assertNotSame('sqlite', DB::connection()->getDriverName(), $field);

                continue;
            }
            $stored = DB::table('core_course_templates')->where('id', $templateId)->value($field);
            if ($value !== null && (string) $stored !== (string) $value) {
                // MariaDB rounds a fractional string into an INT column: the stored value is no longer the bad one.
                $this->assertNotSame('sqlite', DB::connection()->getDriverName(), $field);
                DB::table('core_course_templates')->where('id', $templateId)->update([$field => $original]);

                continue;
            }
            $readiness = $service->evaluate($customerId, $service->load($customerId, $templateId));
            $this->assertContains($code, $readiness->blockers()->pluck('code')->all(), $field);
            DB::table('core_course_templates')->where('id', $templateId)->update([$field => $original]);
        }

        foreach (['beginner', 'intermediate', 'advanced'] as $difficulty) {
            DB::table('core_course_templates')->where('id', $templateId)->update(['difficulty_level' => $difficulty]);
            $this->assertTrue($service->evaluate($customerId, $service->load($customerId, $templateId))->isReady(), $difficulty);
        }
    }

    public function test_estimated_lesson_count_mismatch_is_rendered_as_a_non_blocking_warning(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin', 'Warning Admin');
        $templateId = $this->createTemplate($customerId, $admin->id, 'Warning Course');
        $this->addValidContent($customerId, $templateId, $admin->id, 'Warning');
        $teacher = $this->createUser($customerId, 'teacher', 'Warning Teacher');
        $this->assignTeacher($customerId, $templateId, $teacher->id, $admin->id);
        $service = app(CourseTemplatePublishReadinessService::class);

        DB::table('core_course_templates')->where('id', $templateId)->update(['estimated_lesson_count' => 1]);
        $this->assertCount(0, $service->evaluate($customerId, $service->load($customerId, $templateId))->warnings());
        DB::table('core_course_templates')->where('id', $templateId)->update(['estimated_lesson_count' => 3]);
        $readiness = $service->evaluate($customerId, $service->load($customerId, $templateId));
        $this->assertTrue($readiness->isReady());
        $this->assertSame(['template_estimated_lesson_count_mismatch'], $readiness->warnings()->pluck('code')->all());
        $warningResponse = $this->actingAs($admin)->get("https://tenant-a.localhost/admin/course-templates/{$templateId}/edit?tab=publish")
            ->assertOk()
            ->assertSeeText('1 cảnh báo — không chặn xuất bản')
            ->assertSeeText('Số bài học thực tế khác dự kiến')
            ->assertSeeText('Dự kiến: 3 bài học · Hiện có: 1 bài học.')
            ->assertSeeText('Kiểm tra số bài học')
            ->assertSee('?tab=information#estimated_lesson_count', false)
            ->assertSee('data-readiness-warning-code="template_estimated_lesson_count_mismatch"', false)
            ->assertDontSee('data-readiness-code="template_estimated_lesson_count_mismatch"', false)
            ->assertDontSee('aria-describedby="course-template-publish-disabled-help"', false);
        $warningDocument = new \DOMDocument;
        @$warningDocument->loadHTML($warningResponse->getContent());
        $warningXpath = new \DOMXPath($warningDocument);
        $this->assertSame(1, $warningXpath->query('//section[@data-publish-check="warnings"][@role="status"][@aria-live="polite"]')->length);
        $this->assertSame(0, $warningXpath->query('//section[@data-publish-check="blockers"]//*[@data-readiness-warning-code]')->length);
        $this->actingAs($admin)->post("https://tenant-a.localhost/admin/course-templates/{$templateId}/publish")
            ->assertSessionDoesntHaveErrors();
        $this->assertSame(3, DB::table('core_course_template_versions')->where('template_id', $templateId)->value('estimated_lesson_count_snapshot'));

        DB::table('core_course_templates')->where('id', $templateId)->update(['publisher_name' => null]);
        $blocked = $service->evaluate($customerId, $service->load($customerId, $templateId));
        $this->assertFalse($blocked->isReady());
        $this->assertCount(1, $blocked->warnings());
        $mixedResponse = $this->actingAs($admin)->get("https://tenant-a.localhost/admin/course-templates/{$templateId}/edit?tab=publish")->assertOk();
        $mixedDocument = new \DOMDocument;
        @$mixedDocument->loadHTML($mixedResponse->getContent());
        $mixedXpath = new \DOMXPath($mixedDocument);
        $this->assertSame(1, $mixedXpath->query('//section[@data-publish-check="blockers"]')->length);
        $this->assertSame(1, $mixedXpath->query('//section[@data-publish-check="warnings"]')->length);
        $this->assertSame(0, $mixedXpath->query('//section[@data-publish-check="blockers"]//*[@data-readiness-warning-code]')->length);
    }

    public function test_publish_revalidates_canonical_trusted_embed_state(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin', 'Embed Admin');
        $templateId = $this->createTemplate($customerId, $admin->id, 'Embed Course');
        $this->addValidContent($customerId, $templateId, $admin->id, 'Embed');
        $service = app(CourseTemplatePublishReadinessService::class);

        foreach ([
            ['https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'youtube', true],
            ['https://vimeo.com/123456789', 'vimeo', true],
            ['http://www.youtube.com/watch?v=dQw4w9WgXcQ', 'youtube', false],
            ['https://example.com/watch?v=dQw4w9WgXcQ', 'youtube', false],
            ['https://youtube.com.evil.test/watch?v=dQw4w9WgXcQ', 'youtube', false],
            ['<iframe src="https://www.youtube.com/watch?v=dQw4w9WgXcQ"></iframe>', 'youtube', false],
            ['https://vimeo.com/123456789', 'youtube', false],
            ['https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'vimeo', false],
            ['https://youtu.be/dQw4w9WgXcQ', 'youtube', false],
        ] as [$url, $provider, $valid]) {
            DB::table('core_course_templates')->where('id', $templateId)->update([
                'intro_video_source' => 'embed',
                'intro_video_media_file_id' => null,
                'intro_video_embed_url' => $url,
                'intro_video_provider' => $provider,
            ]);
            $readiness = $service->evaluate($customerId, $service->load($customerId, $templateId));
            $this->assertSame($valid, $readiness->isReady(), $url.' '.$provider);
            if (! $valid) {
                $this->assertContains('video_state', $readiness->blockers()->pluck('code')->all());
            }
        }
    }

    public function test_publish_revalidates_intro_media_content_and_exact_slot_cardinality(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin', 'Intro Media Admin');
        $templateId = $this->createTemplate($customerId, $admin->id, 'Intro Media Course');
        $this->addValidContent($customerId, $templateId, $admin->id, 'Intro Media');
        $imageId = $this->createIntroMedia($customerId, $admin->id, 'image', 'image/png', 'png');
        DB::table('core_course_templates')->where('id', $templateId)->update(['intro_image_media_file_id' => $imageId]);
        $usageId = DB::table('media_file_usages')->insertGetId([
            'customer_id' => $customerId, 'media_file_id' => $imageId, 'owner_type' => 'course_template',
            'owner_id' => $templateId, 'usage_type' => 'intro_image', 'status' => 'active', 'metadata' => null,
            'created_by' => $admin->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $service = app(CourseTemplatePublishReadinessService::class);
        $this->assertTrue($service->evaluate($customerId, $service->load($customerId, $templateId))->isReady());

        $imageStorageKey = DB::table('media_files')->where('id', $imageId)->value('storage_key');
        Storage::disk('media_local')->delete($imageStorageKey);
        $missingObjectReadiness = $service->evaluate($customerId, $service->load($customerId, $templateId));
        $this->assertTrue($missingObjectReadiness->isReady());
        $this->actingAs($admin)
            ->get("https://tenant-a.localhost/admin/course-templates/{$templateId}/edit?tab=publish")
            ->assertOk()
            ->assertDontSee('data-readiness-code="template_intro_image"', false);

        foreach ([
            ['mime_type', 'application/pdf'],
            ['extension', 'pdf'],
            ['file_type', 'document'],
            ['status', 'processing'],
        ] as [$field, $invalid]) {
            $original = DB::table('media_files')->where('id', $imageId)->value($field);
            DB::table('media_files')->where('id', $imageId)->update([$field => $invalid]);
            $this->assertContains('template_intro_image', $service->evaluate($customerId, $service->load($customerId, $templateId))->blockers()->pluck('code')->all(), $field);
            DB::table('media_files')->where('id', $imageId)->update([$field => $original]);
        }
        DB::table('media_file_usages')->where('id', $usageId)->update(['status' => 'detached']);
        $this->assertContains('template_intro_image', $service->evaluate($customerId, $service->load($customerId, $templateId))->blockers()->pluck('code')->all());
        DB::table('media_file_usages')->where('id', $usageId)->update(['status' => 'active']);

        $competitorId = $this->createIntroMedia($customerId, $admin->id, 'image', 'image/png', 'png');
        DB::table('media_file_usages')->insert([
            'customer_id' => $customerId, 'media_file_id' => $competitorId, 'owner_type' => 'course_template',
            'owner_id' => $templateId, 'usage_type' => 'intro_image', 'status' => 'active', 'metadata' => null,
            'created_by' => $admin->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->assertContains('template_intro_image', $service->evaluate($customerId, $service->load($customerId, $templateId))->blockers()->pluck('code')->all());
    }

    public function test_intro_version_usage_failure_rolls_back_the_complete_publish_transaction(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin', 'Rollback Admin');
        $templateId = $this->createTemplate($customerId, $admin->id, 'Rollback Course');
        $this->addValidContent($customerId, $templateId, $admin->id, 'Rollback');
        $this->actingAs($admin)->post("https://tenant-a.localhost/admin/course-templates/{$templateId}/publish")
            ->assertSessionDoesntHaveErrors();
        $currentVersion = DB::table('core_course_template_versions')->where('template_id', $templateId)->first();

        $imageId = $this->createIntroMedia($customerId, $admin->id, 'image', 'image/png', 'png');
        DB::table('core_course_templates')->where('id', $templateId)->update(['intro_image_media_file_id' => $imageId]);
        $this->bumpWorkingRevision($templateId);
        DB::table('media_file_usages')->insert([
            'customer_id' => $customerId, 'media_file_id' => $imageId, 'owner_type' => 'course_template',
            'owner_id' => $templateId, 'usage_type' => 'intro_image', 'status' => 'active', 'metadata' => null,
            'created_by' => $admin->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $templateBefore = (array) DB::table('core_course_templates')->where('id', $templateId)->first();
        $draftUsageBefore = (array) DB::table('media_file_usages')->where('owner_type', 'course_template')->where('owner_id', $templateId)->first();

        $mediaService = \Mockery::mock(MediaService::class)->makePartial();
        $mediaService->shouldReceive('attachUsage')
            ->once()
            ->withArgs(fn (int $mediaId, string $ownerType, int $ownerId, string $usageType): bool => $mediaId === $imageId
                && $ownerType === 'course_template_version'
                && $ownerId > 0
                && $usageType === 'intro_image')
            ->andThrow(new \RuntimeException('Injected Version intro usage failure.'));
        $this->app->instance(MediaService::class, $mediaService);
        $this->withoutExceptionHandling();

        try {
            app(CourseTemplatePublishingService::class)->publish(
                $customerId,
                $templateId,
                $admin->id,
            );
            $this->fail('Expected Version intro usage creation to fail.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Injected Version intro usage failure.', $exception->getMessage());
        }

        $this->assertSame(1, DB::table('core_course_template_versions')->where('template_id', $templateId)->count());
        $this->assertSame($currentVersion->id, DB::table('core_course_template_versions')->where('template_id', $templateId)->where('is_current', true)->value('id'));
        $this->assertDatabaseMissing('media_file_usages', ['owner_type' => 'course_template_version', 'media_file_id' => $imageId]);
        $this->assertSame($templateBefore, (array) DB::table('core_course_templates')->where('id', $templateId)->first());
        $this->assertSame($draftUsageBefore, (array) DB::table('media_file_usages')->where('owner_type', 'course_template')->where('owner_id', $templateId)->first());
    }

    private function bumpWorkingRevision(int $templateId): void
    {
        DB::table('core_course_templates')->where('id', $templateId)->increment('working_revision');
    }

    public function test_publish_without_changes_since_latest_version_is_rejected_without_a_duplicate(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin', 'Double Submit Admin');
        $templateId = $this->createTemplate($customerId, $admin->id, 'Double Submit Course');
        $this->addValidContent($customerId, $templateId, $admin->id, 'Double');
        $url = "https://tenant-a.localhost/admin/course-templates/{$templateId}/publish";
        $revision = (int) DB::table('core_course_templates')->where('id', $templateId)->value('working_revision');

        $this->actingAs($admin)->post($url, ['working_revision' => $revision])->assertSessionDoesntHaveErrors();
        $this->actingAs($admin)->post($url, ['working_revision' => $revision])
            ->assertSessionHasErrors(['publish' => 'Không có thay đổi kể từ Phiên bản 1.']);

        $this->assertSame(1, DB::table('core_course_template_versions')->where('template_id', $templateId)->count());

        $this->bumpWorkingRevision($templateId);
        $this->actingAs($admin)->post($url, ['working_revision' => $revision + 1])->assertSessionDoesntHaveErrors();
        $this->assertSame(2, DB::table('core_course_template_versions')->where('template_id', $templateId)->count());
    }

    private function createIntroMedia(int $customerId, int $createdBy, string $type, string $mime, string $extension): int
    {
        $storageKey = uniqid('intro-', true).'.'.$extension;
        $mediaId = DB::table('media_files')->insertGetId([
            'customer_id' => $customerId, 'category_id' => null, 'uploaded_by' => $createdBy,
            'file_type' => $type, 'mime_type' => $mime, 'original_name' => 'intro.'.$extension,
            'display_name' => 'Intro', 'extension' => $extension, 'storage_disk' => 'media_local',
            'storage_bucket' => 'local-media', 'storage_region' => null, 'storage_key' => $storageKey,
            'storage_class' => null, 'cdn_url' => null, 'public_url' => null, 'checksum' => null,
            'file_size_bytes' => 1, 'duration_seconds' => null, 'width' => null, 'height' => null,
            'page_count' => null, 'language' => null, 'visibility' => 'private', 'status' => 'ready',
            'metadata' => null, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Storage::disk('media_local')->put($storageKey, 'media');

        return $mediaId;
    }

    private function createTenant(string $slug = 'tenant-a'): int
    {
        return DB::table('saas_customers')->insertGetId([
            'name' => $slug,
            'slug' => $slug,
            'subdomain' => $slug,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createCategory(
        int $customerId,
        int $createdBy,
        string $name
    ): int {
        return DB::table('core_course_categories')->insertGetId([
            'customer_id' => $customerId,
            'parent_id' => null,
            'name' => $name,
            'slug' => str($name)->slug()->toString(),
            'description' => null,
            'thumbnail_image' => null,
            'banner_image' => null,
            'sort_order' => 1,
            'is_featured' => false,
            'meta_title' => null,
            'meta_description' => null,
            'meta_keywords' => null,
            'status' => 'active',
            'created_by' => $createdBy,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createUser(
        int $customerId,
        string $role,
        ?string $name = null
    ): User {
        return User::forceCreate([
            'customer_id' => $customerId,
            'name' => $name ?? ucfirst(str_replace('_', ' ', $role)),
            'email' => $role.'-'.$customerId.'-'.uniqid().'@example.test',
            'password' => Hash::make('password123'),
            'role' => $role,
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
    }

    // Self-paced by default: the class-based session rules (ADR-0022 Amendment 1.3) have tests of their own.
    private function createTemplate(
        int $customerId,
        int $createdBy,
        string $title,
        string $courseType = 'self_paced'
    ): int {
        $now = now();
        $categoryId = DB::table('core_course_categories')
            ->where('customer_id', $customerId)
            ->where('status', 'active')
            ->value('id') ?? $this->createCategory(
                $customerId,
                $createdBy,
                'General '.$customerId
            );

        return DB::table('core_course_templates')->insertGetId(['course_type' => $courseType,
            'customer_id' => $customerId,
            'category_id' => $categoryId,
            'title' => $title,
            'short_description' => 'Published snapshot course',
            'description' => 'Detailed snapshot description.',
            'publisher_name' => 'LearnForge',
            'intro_video_source' => null,
            'intro_image_media_file_id' => null,
            'intro_video_media_file_id' => null,
            'difficulty_level' => 'beginner',
            'estimated_minutes_per_lesson' => 90,
            'estimated_lesson_count' => null,
            'lesson_count' => 2,
            'meta_title' => 'Snapshot Course',
            'meta_description' => 'Snapshot course metadata.',
            'meta_keywords' => 'snapshot,course',
            'working_revision' => 3,
            'status' => 'active',
            'created_by' => $createdBy,
            'last_version_published_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function assignTeacher(int $customerId, int $templateId, int $teacherId, int $assignedBy): void
    {
        $now = now();
        DB::table('core_course_template_teachers')->insert([
            'customer_id' => $customerId,
            'template_id' => $templateId,
            'teacher_id' => $teacherId,
            'role' => 'primary',
            'sort_order' => 0,
            'status' => 'active',
            'assigned_by' => $assignedBy,
            'assigned_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function createSection(
        int $customerId,
        int $templateId,
        string $title = 'Hangul',
        int $displayOrder = 1,
        ?int $parentSectionId = null
    ): int {
        return DB::table('core_course_template_sections')->insertGetId([
            'customer_id' => $customerId,
            'template_id' => $templateId,
            'parent_section_id' => $parentSectionId,
            'allows_lessons' => true,
            'title' => $title,
            'description' => $title.' section.',
            'display_order' => $displayOrder,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createLesson(
        int $customerId,
        int $templateId,
        ?int $sectionId,
        string $title,
        int $sortOrder,
        int $createdBy
    ): int {
        return DB::table('core_course_template_lessons')->insertGetId([
            'customer_id' => $customerId,
            'template_id' => $templateId,
            'template_section_id' => $sectionId,
            'title' => $title,
            'short_description' => 'Lesson summary.',
            'description' => 'Lesson description.',
            'sort_order' => $sortOrder,
            'is_preview' => $sectionId === null,
            'duration_seconds' => 0,
            'activity_count' => 1,
            'unlock_rule' => 'none',
            'unlock_after_lesson_id' => null,
            'unlock_at' => null,
            'created_by' => $createdBy,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createActivity(
        int $customerId,
        int $templateId,
        int $lessonId,
        string $title,
        int $sortOrder,
        int $createdBy,
        string $activityType = 'document'
    ): int {
        $activityId = DB::table('core_course_template_activities')->insertGetId([
            'customer_id' => $customerId,
            'template_id' => $templateId,
            'template_lesson_id' => $lessonId,
            'title' => $title,
            'description' => 'Activity description.',
            'sort_order' => $sortOrder,
            'activity_type' => $activityType,
            'external_video_url' => null,
            'live_class_url' => null,
            'assessment_quiz_id' => null,
            'duration_seconds' => 600,
            'is_required' => true,
            'completion_rule' => 'view',
            'completion_threshold' => null,
            'is_preview' => false,
            'unlock_rule' => 'none',
            'unlock_after_activity_id' => null,
            'unlock_at' => null,
            'created_by' => $createdBy,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $mime = ['video' => 'video/mp4', 'audio' => 'audio/mpeg', 'document' => 'application/pdf'][$activityType];
        $extension = ['video' => 'mp4', 'audio' => 'mp3', 'document' => 'pdf'][$activityType];
        $mediaId = DB::table('media_files')->insertGetId([
            'customer_id' => $customerId, 'category_id' => null, 'uploaded_by' => $createdBy,
            'file_type' => $activityType, 'mime_type' => $mime,
            'original_name' => "activity-{$activityId}.{$extension}", 'display_name' => $title,
            'extension' => $extension, 'storage_disk' => 'media_local', 'storage_bucket' => 'local-media',
            'storage_region' => null, 'storage_key' => "tests/activity-{$customerId}-{$activityId}.{$extension}",
            'storage_class' => null, 'cdn_url' => null, 'public_url' => null, 'checksum' => null,
            'file_size_bytes' => 1, 'duration_seconds' => null, 'width' => null, 'height' => null,
            'page_count' => 1, 'language' => null, 'visibility' => 'private', 'status' => 'ready',
            'metadata' => null, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('media_file_usages')->insert([
            'customer_id' => $customerId, 'media_file_id' => $mediaId,
            'owner_type' => 'course_activity', 'owner_id' => $activityId,
            'usage_type' => $activityType, 'status' => 'active', 'metadata' => null,
            'created_by' => $createdBy, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $activityId;
    }

    private function addValidContent(int $customerId, int $templateId, int $createdBy, string $prefix): void
    {
        $lessonId = $this->createLesson(
            $customerId,
            $templateId,
            null,
            $prefix.' Lesson',
            0,
            $createdBy
        );
        $this->createActivity(
            $customerId,
            $templateId,
            $lessonId,
            $prefix.' Activity',
            0,
            $createdBy
        );
    }

    private function draftState(int $customerId, int $templateId): array
    {
        return [
            'template' => (array) DB::table('core_course_templates')
                ->where('customer_id', $customerId)
                ->where('id', $templateId)
                ->first(),
            'sections' => DB::table('core_course_template_sections')
                ->where('customer_id', $customerId)
                ->where('template_id', $templateId)
                ->orderBy('id')
                ->get()
                ->map(fn (object $row): array => (array) $row)
                ->all(),
            'lessons' => DB::table('core_course_template_lessons')
                ->where('customer_id', $customerId)
                ->where('template_id', $templateId)
                ->orderBy('id')
                ->get()
                ->map(fn (object $row): array => (array) $row)
                ->all(),
            'activities' => DB::table('core_course_template_activities')
                ->where('customer_id', $customerId)
                ->where('template_id', $templateId)
                ->orderBy('id')
                ->get()
                ->map(fn (object $row): array => (array) $row)
                ->all(),
        ];
    }

    private function versionState(
        int $customerId,
        int $templateId,
        int $versionId
    ): array {
        return [
            'version' => (array) DB::table(
                'core_course_template_versions'
            )
                ->where('customer_id', $customerId)
                ->where('template_id', $templateId)
                ->where('id', $versionId)
                ->first(),
            'sections' => DB::table(
                'core_course_template_version_sections'
            )
                ->where('customer_id', $customerId)
                ->where('template_version_id', $versionId)
                ->orderBy('id')
                ->get()
                ->map(fn (object $row): array => (array) $row)
                ->all(),
            'lessons' => DB::table(
                'core_course_template_version_lessons'
            )
                ->where('customer_id', $customerId)
                ->where('template_version_id', $versionId)
                ->orderBy('id')
                ->get()
                ->map(fn (object $row): array => (array) $row)
                ->all(),
            'activities' => DB::table(
                'core_course_template_version_activities'
            )
                ->where('customer_id', $customerId)
                ->where('template_version_id', $versionId)
                ->orderBy('id')
                ->get()
                ->map(fn (object $row): array => (array) $row)
                ->all(),
        ];
    }

    private function clearDraftContent(
        int $customerId,
        int $templateId
    ): void {
        DB::table('core_course_template_activities')
            ->where('customer_id', $customerId)
            ->where('template_id', $templateId)
            ->update(['unlock_after_activity_id' => null]);
        DB::table('core_course_template_activities')
            ->where('customer_id', $customerId)
            ->where('template_id', $templateId)
            ->delete();

        DB::table('core_course_template_lessons')
            ->where('customer_id', $customerId)
            ->where('template_id', $templateId)
            ->update(['unlock_after_lesson_id' => null]);
        DB::table('core_course_template_lessons')
            ->where('customer_id', $customerId)
            ->where('template_id', $templateId)
            ->delete();

        // Nested sections point at their parent (fk_ccts_parent on MariaDB).
        DB::table('core_course_template_sections')
            ->where('customer_id', $customerId)
            ->where('template_id', $templateId)
            ->update(['parent_section_id' => null]);
        DB::table('core_course_template_sections')
            ->where('customer_id', $customerId)
            ->where('template_id', $templateId)
            ->delete();
    }

    public function test_publish_takes_the_next_code_when_another_template_took_the_number_first(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin', 'Code Race Admin');
        $templateId = $this->createTemplate($customerId, $admin->id, 'Race Course');
        $this->addValidContent($customerId, $templateId, $admin->id, 'Race');
        $revision = (int) DB::table('core_course_templates')->where('id', $templateId)->value('working_revision');
        $attempts = 0;
        // Stands for the unique index refusing the number, as when another Template's publish commits it first.
        DB::connection()->beforeExecuting(function (string $sql, array $bindings) use (&$attempts): void {
            if (str_contains($sql, 'insert into "core_course_template_versions"') && ++$attempts === 1) {
                throw new UniqueConstraintViolationException('sqlite', $sql, $bindings,
                    new \Exception('UNIQUE constraint failed: core_course_template_versions.customer_id, core_course_template_versions.version_code'));
            }
        });

        $this->actingAs($admin)->post("https://tenant-a.localhost/admin/course-templates/{$templateId}/publish", ['working_revision' => $revision])
            ->assertSessionDoesntHaveErrors();
        $this->assertSame(2, $attempts);
        $this->assertSame(1, DB::table('core_course_template_versions')->where('template_id', $templateId)->count());
    }

    public function test_the_version_page_shows_why_an_action_was_refused(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin', 'Refused Admin');
        $templateId = $this->createTemplate($customerId, $admin->id, 'Refused Course');
        $this->addValidContent($customerId, $templateId, $admin->id, 'Refused');
        $this->actingAs($admin)->post("https://tenant-a.localhost/admin/course-templates/{$templateId}/publish", ['working_revision' => 3])->assertSessionDoesntHaveErrors();
        $versionId = (int) DB::table('core_course_template_versions')->where('template_id', $templateId)->value('id');
        $url = "https://tenant-a.localhost/admin/course-templates/{$templateId}/versions/{$versionId}";

        $this->get($url)->assertOk()->assertDontSee('data-version-errors', false)
            ->assertDontSee(__('lf.LF_course_template_duplicate_confirm_unpublished'));
        $this->bumpWorkingRevision($templateId);
        $errors = (new ViewErrorBag)->put('default', new MessageBag(['template' => ['Không chép được.']]));
        $this->withSession(['errors' => $errors])->get($url)->assertOk()->assertSee('data-version-errors', false)->assertSeeText('Không chép được.')
            ->assertSee(__('lf.LF_course_template_duplicate_confirm_unpublished'));
    }
}
