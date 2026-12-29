<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\MediaService;
use App\Services\MediaShareService;
use App\Services\MediaStorageResidueSweeper;
use App\Services\RegionCropStorage;
use App\Support\TenantContext;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MediaLibraryManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.url' => 'https://localhost',
            'app.base_domain' => 'localhost',
            'app.tenant_scheme' => 'https',
            'media.disk' => 'media_local',
            'media.bucket' => 'lf-test-media',
            'media.region' => 'ap-southeast-1',
        ]);

        Carbon::setTestNow('2026-07-08 10:00:00');
        Storage::fake('media_local');
        TenantContext::set(null);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        TenantContext::set(null);

        parent::tearDown();
    }

    public function test_media_library_displays_category_uploads(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');

        $this->actingAs($admin)
            ->post('https://tenant-a.localhost/admin/course-categories', $this->validCategoryData([
                'name' => 'TOPIK Beginner',
                'slug' => 'topik-beginner',
                'thumbnail_image_file' => UploadedFile::fake()->image('topik-thumbnail.png', 120, 120),
                'banner_image_file' => UploadedFile::fake()->image('topik-banner.png', 1200, 320),
            ]))
            ->assertRedirect('https://tenant-a.localhost/admin/course-categories');

        $this->actingAs($admin)
            ->get('https://tenant-a.localhost/admin/media')
            ->assertOk()
            ->assertSeeText(__('lf.LF_media_file_common_title'))
            ->assertSeeText(__('lf.LF_navigation_menu_admin_media'))
            ->assertSee('data-ui-live-filter', false)
            ->assertSee('data-ui-multiselect', false)
            ->assertSee('ui-tab-count', false)
            ->assertSee('ui-media-table', false)
            ->assertSee('ui-bulk-lock', false)
            ->assertSee('media-library-sequence-number', false)
            ->assertSee('media-library-preview-button', false)
            ->assertDontSee('name="type"', false)
            ->assertSeeTextInOrder([
                __('lf.LF_media_file_common_keyword'),
                __('lf.LF_media_file_common_owner_type'),
                __('lf.LF_media_file_usage_status'),
            ])
            ->assertDontSee('name="usage_type"', false)
            ->assertSeeText('TOPIK Beginner')
            ->assertSeeText(__('lf.LF_media_usage_label_course_category'));

        $this->assertSame(2, DB::table('media_files')->where('customer_id', $customerId)->count());
        $this->assertSame(2, DB::table('media_file_usages')->where('customer_id', $customerId)->count());
    }

    public function test_media_library_uses_standard_empty_state(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');

        $this->actingAs($admin)
            ->get('https://tenant-a.localhost/admin/media')
            ->assertOk()
            ->assertSee('media-library-empty-state', false)
            ->assertSeeText(__('lf.LF_media_file_common_empty'))
            ->assertSeeText(__('lf.LF_media_file_empty_help'));
    }

    public function test_media_library_tabs_filter_file_types(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');

        $this->actingAs($admin);
        TenantContext::set((object) ['id' => $customerId]);
        $this->uploadManagedMedia($admin, 'Image Asset', 'image', 'image.png', 'course_category', 101, 'thumbnail');
        $this->uploadManagedMedia($admin, 'Video Asset', 'video', 'video.mp4', 'course_activity', 201, 'video');
        $this->uploadManagedMedia($admin, 'Document Asset', 'document', 'document.pdf', 'course_activity', 301, 'document');
        $this->uploadManagedMedia($admin, 'Audio Asset', 'audio', 'audio.mp3', 'course_activity', 401, 'audio');

        $this->actingAs($admin)
            ->get('https://tenant-a.localhost/admin/media?tab=images')
            ->assertOk()
            ->assertSeeText('Image Asset')
            ->assertDontSeeText('Video Asset')
            ->assertDontSeeText('Document Asset')
            ->assertDontSeeText('Audio Asset');

        $this->actingAs($admin)
            ->get('https://tenant-a.localhost/admin/media?tab=videos')
            ->assertOk()
            ->assertSeeText('Video Asset')
            ->assertSee('media-library-preview-button', false)
            ->assertSeeText('Video')
            ->assertSee('\\/preview', false)
            ->assertSee('openMediaPreview(', false)
            ->assertSee('preload="metadata"', false)
            ->assertDontSee('<video controls preload="metadata">', false)
            ->assertDontSee('/storage/tenants/', false)
            ->assertDontSeeText('Image Asset');

        $this->actingAs($admin)
            ->get('https://tenant-a.localhost/admin/media?tab=audio')
            ->assertOk()
            ->assertSeeText('Audio Asset')
            ->assertSee('data-media-thumbnail-kind="audio"', false)
            ->assertSee('media-library-preview-overlay', false)
            ->assertSee('openMediaPreview(', false)
            ->assertSee('<audio', false)
            ->assertSeeText('Hoạt động trong chương trình')
            ->assertDontSeeText('#401')
            ->assertDontSee('media-library-used-by', false)
            ->assertSee('openUsage(', false)
            ->assertDontSeeText('Document Asset');

        $this->actingAs($admin)
            ->get('https://tenant-a.localhost/admin/media?tab=documents')
            ->assertOk()
            ->assertSeeText('Document Asset')
            ->assertSee('data-media-thumbnail-kind="pdf"', false)
            ->assertSee('media-library-preview-overlay', false)
            ->assertSee('target="_blank"', false)
            ->assertSee('rel="noopener noreferrer"', false)
            ->assertDontSeeText('Audio Asset');
    }

    public function test_video_media_can_be_previewed_through_signed_private_url(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $this->actingAs($admin);
        TenantContext::set((object) ['id' => $customerId]);

        $mediaFile = $this->uploadUnattachedMedia(
            $admin,
            'Preview Video',
            'video',
            'preview-video.mp4'
        );

        $response = $this->actingAs($admin)
            ->get('https://tenant-a.localhost/admin/media?tab=videos')
            ->assertOk()
            ->assertSeeText('Preview Video')
            ->assertSee('media-library-preview-button', false)
            ->assertSeeText('Video')
            // The row opens a route that signs at that moment: a signed URL would expire while the list stays open.
            ->assertSee('admin\\/media\\/'.$mediaFile->id.'\\/preview', false)
            ->assertSee('openMediaPreview(', false)
            ->assertSee('media-library-preview-title', false)
            ->assertSee('preload="metadata"', false)
            ->assertDontSee('/storage/tenants/', false)
            ->assertDontSee('public_url', false);

        $this->assertSame(0, $this->tableMediaElementCount($response->getContent(), 'video'));
        $this->assertSame(0, $this->tableMediaElementCount($response->getContent(), 'img'));
        $this->assertSame(1, $this->mediaLibraryPreviewButtonCount($response->getContent(), 3));
        $this->assertSame(0, $this->mediaLibraryPreviewButtonCount($response->getContent(), 4));
        $this->assertMediaLibraryPreviewButtonCss();
        $this->assertSame(1, substr_count($response->getContent(), '<video'));
        $signedUrl = app(MediaService::class)->generateSignedUrl((int) $mediaFile->id);

        $this->assertStringContainsString('expiration=', $signedUrl);
        $this->assertStringContainsString('/media/files/'.$mediaFile->id.'/signed', $signedUrl);
        $this->assertStringNotContainsString('/storage/tenants/', $signedUrl);
        $this->assertStringContainsString((string) $mediaFile->id, $signedUrl);

        $this->get($signedUrl)
            ->assertOk()
            ->assertHeader('content-type', 'video/mp4')
            ->assertHeader('accept-ranges', 'bytes');

        $unsignedResponse = $this->get(
            "https://tenant-a.localhost/media/files/{$mediaFile->id}/signed"
        );
        $this->assertContains($unsignedResponse->getStatusCode(), [403, 404]);

        $wrongTenantResponse = $this->get(
            str_replace('tenant-a.', 'tenant-b.', $signedUrl)
        );
        $this->assertContains($wrongTenantResponse->getStatusCode(), [403, 404]);
    }

    public function test_image_preview_still_uses_signed_private_media_route(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $this->actingAs($admin);
        TenantContext::set((object) ['id' => $customerId]);

        $mediaFile = $this->uploadUnattachedMedia(
            $admin,
            'Preview Image',
            'image',
            'preview-image.png'
        );

        $response = $this->actingAs($admin)
            ->get('https://tenant-a.localhost/admin/media?tab=images')
            ->assertOk()
            ->assertSeeText('Preview Image')
            ->assertSee('media-library-preview-button', false)
            ->assertSee('admin\\/media\\/'.$mediaFile->id.'\\/preview', false)
            ->assertSee('openMediaPreview(', false)
            ->assertSee('loading="lazy"', false)
            ->assertSee('decoding="async"', false)
            ->assertSee('media-thumbnail-compact', false)
            ->assertSee('data-media-thumbnail-kind="image"', false)
            ->assertSee('media-library-modal-image', false)
            ->assertSee('media-library-preview-title', false)
            ->assertDontSee('target="_blank"', false)
            ->assertDontSee('/storage/tenants/', false);

        $this->assertSame(1, $this->tableMediaElementCount($response->getContent(), 'img'));
        $this->assertSame(0, $this->tableMediaElementCount($response->getContent(), 'video'));
        $this->assertSame(1, $this->mediaLibraryPreviewButtonCount($response->getContent(), 3));
        $this->assertSame(0, $this->mediaLibraryPreviewButtonCount($response->getContent(), 4));
        $this->assertMediaLibraryPreviewButtonCss();
        $this->assertStringContainsString('preview.mediaType === \'image\'', $response->getContent());

        $signedUrl = app(MediaService::class)->generateSignedUrl((int) $mediaFile->id);

        $this->assertStringContainsString('/media/files/'.$mediaFile->id.'/signed', $signedUrl);
        $this->assertStringNotContainsString('/storage/tenants/', $signedUrl);

        $this->get($signedUrl)
            ->assertOk()
            ->assertHeader('content-type', 'image/png');
    }

    /**
     * Xoa xong phai quay lai dung danh sach nguoi dung dang dung.
     *
     * Truoc day bulkDestroy() ep `usage_status=unused`. Nguoi dung dang xem tab
     * "Tat ca", xoa mot ban ghi, roi bi nem sang bo loc "Chua su dung" — va vi
     * ban ghi vua xoa la ban chua dung duy nhat, danh sach ve rong. Man hinh bao
     * "Khong tim thay Media phu hop" ngay duoi tab "Tat ca 17": dung ve ky thuat,
     * doc len nhu mat du lieu.
     */
    public function test_bulk_delete_returns_to_the_list_filters_the_user_was_viewing(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        TenantContext::set((object) ['id' => $customerId]);

        $media = app(MediaService::class)->upload(
            UploadedFile::fake()->image('unused-cover.png', 100, 100),
            ['file_type' => 'image', 'module' => 'course', 'entity_type' => 'categories', 'entity_id' => 1, 'purpose' => 'thumbnail'],
            $admin->id
        );

        $this->actingAs($admin)
            ->delete('https://tenant-a.localhost/admin/media/bulk', [
                'media_ids' => [$media->id],
                'tab' => 'images',
                'keyword' => 'cover',
            ])
            ->assertRedirect('https://tenant-a.localhost/admin/media?tab=images&keyword=cover');
    }

    public function test_single_delete_keeps_the_current_filters_instead_of_dropping_them(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        TenantContext::set((object) ['id' => $customerId]);

        $media = app(MediaService::class)->upload(
            UploadedFile::fake()->image('single-cover.png', 100, 100),
            ['file_type' => 'image', 'module' => 'course', 'entity_type' => 'categories', 'entity_id' => 1, 'purpose' => 'thumbnail'],
            $admin->id
        );

        $this->actingAs($admin)
            ->delete('https://tenant-a.localhost/admin/media/'.$media->id, ['tab' => 'images'])
            ->assertRedirect('https://tenant-a.localhost/admin/media?tab=images');
    }

    private function xpath(string $html): \DOMXPath
    {
        $previous = libxml_use_internal_errors(true);
        $document = new \DOMDocument;
        $document->loadHTML($html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return new \DOMXPath($document);
    }

    private function tableMediaElementCount(string $html, string $tagName): int
    {
        $previous = libxml_use_internal_errors(true);
        $document = new \DOMDocument;
        $document->loadHTML($html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return (new \DOMXPath($document))
            ->query('//tbody//'.$tagName)
            ->length;
    }

    private function mediaLibraryPreviewButtonCount(string $html, int $columnIndex): int
    {
        $previous = libxml_use_internal_errors(true);
        $document = new \DOMDocument;
        $document->loadHTML($html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return (new \DOMXPath($document))
            ->query(
                '//tbody/tr/td['.$columnIndex.']'
                .'//*[contains(concat(" ", normalize-space(@class), " "), " media-library-preview-button ")]'
            )
            ->length;
    }

    private function assertMediaLibraryPreviewButtonCss(): void
    {
        $css = file_get_contents(base_path('resources/css/admin/admin-pages.css'));

        $this->assertStringContainsString('.media-library-preview-button {', $css);
        $this->assertStringContainsString('.media-library-preview-button:focus-visible {', $css);
    }

    public function test_media_library_filters_multiple_objects_within_tenant(): void
    {
        $tenant = $this->createTenant();
        $admin = $this->createUser($tenant, 'customer_admin');
        $this->actingAs($admin);
        TenantContext::set((object) ['id' => $tenant]);
        $ids = [];
        foreach (['First', 'Second', 'Third'] as $name) {
            $id = $this->createCourseCategory($tenant, $name, strtolower($name));
            $ids[] = $id;
            $file = app(MediaService::class)->uploadMedia(UploadedFile::fake()->image(strtolower($name).'.png', 100 + count($ids), 100), ['file_type' => 'image', 'display_name' => $name.' Asset', 'module' => 'course', 'entity_type' => 'course-category', 'entity_id' => $id, 'purpose' => 'thumbnail'], $admin->id);
            app(MediaService::class)->attachUsage($file->id, 'course_category', $id, 'thumbnail');
        }
        $response = $this->get('https://tenant-a.localhost/admin/media?'.http_build_query(['owner_type' => 'course_category', 'owner_refs' => ['course_category:'.$ids[0], 'course_category:'.$ids[1]]]))->assertOk();
        $names = $response->viewData('mediaFiles')->pluck('display_name')->all();
        $this->assertEqualsCanonicalizing(['First Asset', 'Second Asset'], $names);
        $other = $this->createTenant('tenant-b');
        $foreign = $this->createCourseCategory($other, 'Other Tenant Secret', 'secret');
        $this->assertStringNotContainsString('Other Tenant Secret', json_encode($response->viewData('ownerObjects')));
        $this->get('https://tenant-a.localhost/admin/media?'.http_build_query(['owner_type' => 'course_category', 'owner_refs' => ['course_category:'.$foreign]]))->assertOk();
    }

    public function test_media_library_filters_by_owner_and_keyword(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $categoryId = $this->createCourseCategory($customerId, 'TOPIK Beginner', 'topik-beginner');

        $this->actingAs($admin);
        TenantContext::set((object) ['id' => $customerId]);
        $this->uploadManagedMedia($admin, 'Category Thumbnail', 'image', 'category.png', 'course_category', $categoryId, 'thumbnail');
        $this->uploadManagedMedia($admin, 'Activity Document', 'document', 'activity.pdf', 'course_activity', 301, 'document');
        $this->uploadManagedMedia($admin, 'Published Template Asset', 'audio', 'published-template.mp3', 'course_template_version', 901, 'audio');
        $this->uploadManagedMedia($admin, 'Published Activity Asset', 'video', 'published-activity.mp4', 'course_version_activity', 902, 'video');

        $this->actingAs($admin)
            ->get('https://tenant-a.localhost/admin/media?owner_type=course_category')
            ->assertOk()
            ->assertSeeText('Category Thumbnail')
            ->assertSeeText('Danh mục khóa học')
            ->assertSeeText('1 nơi sử dụng')
            ->assertDontSeeText('Lesson Document');

        $this->actingAs($admin)
            ->get('https://tenant-a.localhost/admin/media?owner_type=course_template')
            ->assertOk()
            ->assertSeeText('Published Template Asset')
            ->assertDontSeeText('Published Activity Asset')
            ->assertDontSee('value="course_template_version"', false)
            ->assertDontSee('value="course_version_activity"', false);

        $this->actingAs($admin)
            ->get('https://tenant-a.localhost/admin/media?owner_type=course_activity')
            ->assertOk()
            ->assertSeeText('Activity Document')
            ->assertSeeText('Published Activity Asset')
            ->assertDontSeeText('Published Template Asset');

        $this->actingAs($admin)
            ->get('https://tenant-a.localhost/admin/media?keyword=Activity')
            ->assertOk()
            ->assertSeeText('Activity Document')
            ->assertDontSeeText('Category Thumbnail');

        $this->actingAs($admin)
            ->get('https://tenant-a.localhost/admin/media?keyword=category.png')
            ->assertOk()
            ->assertSeeText('Category Thumbnail')
            ->assertDontSeeText('Activity Document');
    }

    public function test_existing_category_uploads_remain_functional_after_media_library_enhancement(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');

        $this->actingAs($admin)
            ->post('https://tenant-a.localhost/admin/course-categories', $this->validCategoryData([
                'name' => 'Media Korean',
                'slug' => 'media-korean',
                'thumbnail_image_file' => UploadedFile::fake()->image('category-thumbnail.png', 120, 120),
            ]))
            ->assertRedirect('https://tenant-a.localhost/admin/course-categories');

        $categoryId = (int) DB::table('core_course_categories')
            ->where('customer_id', $customerId)
            ->where('slug', 'media-korean')
            ->value('id');

        $this->assertDatabaseHas('media_file_usages', [
            'customer_id' => $customerId,
            'owner_type' => 'course_category',
            'owner_id' => $categoryId,
            'usage_type' => 'thumbnail',
            'status' => 'active',
        ]);
    }

    public function test_media_library_permissions_remain_admin_only(): void
    {
        $customerId = $this->createTenant();
        $student = $this->createUser($customerId, 'student');
        $teacher = $this->createUser($customerId, 'teacher');

        $this->get('https://tenant-a.localhost/admin/media')
            ->assertRedirect('https://tenant-a.localhost/admin/login');

        $this->actingAs($student)
            ->get('https://tenant-a.localhost/admin/media')
            ->assertForbidden();

        $this->actingAs($teacher)
            ->get('https://tenant-a.localhost/admin/media')
            ->assertForbidden();
    }

    public function test_deleting_media_removes_region_crops_together_with_the_source(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $this->actingAs($admin);
        TenantContext::set((object) ['id' => $customerId]);

        $mediaFile = $this->uploadUnattachedMedia($admin, 'Crop Doc', 'document', 'crop-doc.pdf');
        $cropKey = "tenants/{$customerId}/media/{$mediaFile->id}/regions/fp/v1/vi/1-1.png";
        Storage::disk($mediaFile->storage_disk)->put($cropKey, 'png-bytes');

        $this->actingAs($admin)
            ->delete("https://tenant-a.localhost/admin/media/{$mediaFile->id}")
            ->assertSessionHasNoErrors();

        // Crop la derivative cua chinh file nay. Giu lai crop cua mot file da
        // xoa la giu anh cua noi dung da bien mat, khong row nao tham chieu.
        Storage::disk($mediaFile->storage_disk)->assertMissing($cropKey);
        Storage::disk($mediaFile->storage_disk)->assertMissing($mediaFile->storage_key);
        $this->assertDatabaseHas('media_files', ['id' => $mediaFile->id, 'status' => 'deleted']);
    }

    public function test_media_stays_readable_when_storage_purge_fails_and_sweeper_finishes_it(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $this->actingAs($admin);
        TenantContext::set((object) ['id' => $customerId]);

        $mediaFile = $this->uploadUnattachedMedia($admin, 'Crop Doc 2', 'document', 'crop-doc-2.pdf');
        $cropKey = "tenants/{$customerId}/media/{$mediaFile->id}/regions/fp/v1/vi/1-1.png";
        Storage::disk($mediaFile->storage_disk)->put($cropKey, 'png-bytes');

        // Don storage that bai. Row van phai `deleted`: khong bao gio duoc ton
        // tai mot Media con `ready` ma thieu source hoac thieu crop.
        $crops = \Mockery::mock(RegionCropStorage::class);
        $crops->shouldReceive('purgeMediaFile')->andThrow(new \RuntimeException('storage down'));
        $this->app->instance(RegionCropStorage::class, $crops);

        $this->actingAs($admin)
            ->delete("https://tenant-a.localhost/admin/media/{$mediaFile->id}")
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('media_files', ['id' => $mediaFile->id, 'status' => 'deleted']);
        Storage::disk($mediaFile->storage_disk)->assertExists($cropKey);

        // Row `deleted` chinh la danh sach viec cua sweeper — khong can marker
        // rieng, va marker rieng thi lai co the hong.
        $this->app->forgetInstance(RegionCropStorage::class);
        $this->artisan('media:purge-deleted-storage')->assertSuccessful();
        Storage::disk($mediaFile->storage_disk)->assertMissing($cropKey);
    }

    public function test_crop_purge_reports_failure_when_objects_survive_the_delete_call(): void
    {
        // Driver co the tra `true` ma object van con. Coi gia tri tra ve la bang
        // chung da xoa nghia la bao "PII da bien mat" trong khi no van nam do.
        $disk = \Mockery::mock(Filesystem::class);
        $disk->shouldReceive('allFiles')->andReturn(['con-sot.png']);
        $disk->shouldReceive('deleteDirectory')->andReturnTrue();
        Storage::shouldReceive('disk')->with('media_local')->andReturn($disk);

        $this->assertFalse(
            (new RegionCropStorage)->purgeMediaFile(
                (object) ['id' => 1, 'customer_id' => 1, 'storage_disk' => 'media_local']
            )
        );
    }

    public function test_media_storage_purge_reports_failure_when_only_the_crop_side_fails(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $this->actingAs($admin);
        TenantContext::set((object) ['id' => $customerId]);
        $mediaFile = $this->uploadUnattachedMedia($admin, 'Crop Doc 3', 'document', 'crop-doc-3.pdf');

        $crops = \Mockery::mock(RegionCropStorage::class);
        $crops->shouldReceive('purgeMediaFile')->andReturnFalse();
        $this->app->instance(RegionCropStorage::class, $crops);

        // Source xoa duoc, crop thi khong. Ket qua phai la THAT BAI: bao thanh
        // cong o day nghia la sweeper khong bao gio quay lai don not.
        $this->assertFalse(app(MediaService::class)->purgeMediaStorage($mediaFile));
    }

    public function test_sweeper_cleans_crops_of_a_failed_revision_on_a_media_that_is_still_ready(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $this->actingAs($admin);
        TenantContext::set((object) ['id' => $customerId]);
        $mediaFile = $this->uploadUnattachedMedia($admin, 'Ready Doc', 'document', 'ready-doc.pdf');

        // Mot lan trich xuat hong KHONG lam tai lieu mat `ready`. Sweeper quet
        // theo status='deleted' vi the khong bao gio thay loai rac nay.
        DB::table('media_processing_jobs')->insert([
            'customer_id' => $customerId, 'media_file_id' => $mediaFile->id,
            'job_type' => 'structured_extraction', 'status' => 'failed',
            'provider' => 'docling_local', 'processing_version' => 'v1',
            'source_fingerprint' => str_repeat('a', 64), 'output_profile' => 'locale=vi;structure=layout',
            'output_profile_hash' => str_repeat('b', 64), 'attempt' => 1,
            'idempotency_key' => 'sweeper-orphan-1', 'correlation_id' => 'sweeper-orphan-1',
            'completed_at' => now(), 'error_code' => 'corrupt_source',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $orphan = "tenants/{$customerId}/media/{$mediaFile->id}/regions/".str_repeat('a', 64).'/v1/vi/1-1.png';
        Storage::disk($mediaFile->storage_disk)->put($orphan, 'png-bytes');

        $this->artisan('media:purge-deleted-storage')->assertSuccessful();

        Storage::disk($mediaFile->storage_disk)->assertMissing($orphan);
        Storage::disk($mediaFile->storage_disk)->assertExists($mediaFile->storage_key);
        $this->assertDatabaseHas('media_files', ['id' => $mediaFile->id, 'status' => 'ready']);
    }

    public function test_sweeper_keeps_crops_that_a_region_row_still_references(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $this->actingAs($admin);
        TenantContext::set((object) ['id' => $customerId]);
        $mediaFile = $this->uploadUnattachedMedia($admin, 'Ready Doc 2', 'document', 'ready-doc-2.pdf');

        DB::table('media_processing_jobs')->insert([
            'customer_id' => $customerId, 'media_file_id' => $mediaFile->id,
            'job_type' => 'structured_extraction', 'status' => 'failed',
            'provider' => 'docling_local', 'processing_version' => 'v1',
            'source_fingerprint' => str_repeat('a', 64), 'output_profile' => 'locale=vi;structure=layout',
            'output_profile_hash' => str_repeat('b', 64), 'attempt' => 1,
            'idempotency_key' => 'sweeper-kept-1', 'correlation_id' => 'sweeper-kept-1',
            'completed_at' => now(), 'error_code' => 'corrupt_source',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $kept = "tenants/{$customerId}/media/{$mediaFile->id}/regions/".str_repeat('c', 64).'/v2/vi/1-1.png';
        Storage::disk($mediaFile->storage_disk)->put($kept, 'png-bytes');
        DB::table('media_extracted_regions')->insert([
            'customer_id' => $customerId, 'media_file_id' => $mediaFile->id, 'locale' => 'vi',
            'locator_type' => 'region', 'locator_value' => '1#1', 'page' => 1, 'ordinal' => 1,
            'reading_order' => 1, 'role' => 'figure', 'extraction_method' => 'embedded_text',
            'processing_version' => 'v2', 'source_fingerprint' => str_repeat('c', 64), 'status' => 'ready',
            'bbox_x' => 0.1, 'bbox_y' => 0.1, 'bbox_width' => 0.2, 'bbox_height' => 0.2,
            'crop_storage_key' => $kept, 'crop_mime_type' => 'image/png',
            'crop_width' => 10, 'crop_height' => 10, 'crop_bytes' => 9,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        // Media nay co job that bai, nhung revision thanh cong sau do van dang
        // tham chieu crop. "Mo coi" phai dinh nghia theo row, khong theo job.
        $this->artisan('media:purge-deleted-storage')->assertSuccessful();
        Storage::disk($mediaFile->storage_disk)->assertExists($kept);
    }

    public function test_sweeper_does_not_starve_residue_behind_clean_tombstones(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $this->actingAs($admin);
        TenantContext::set((object) ['id' => $customerId]);

        // Ba tombstone sach dung truoc. Neu --limit dem row DA QUET thay vi row
        // DA XU LY thi residue phia sau khong bao gio toi luot.
        foreach (['t1', 't2', 't3'] as $name) {
            $clean = $this->uploadUnattachedMedia($admin, $name, 'image', $name.'.png');
            $this->actingAs($admin)->delete("https://tenant-a.localhost/admin/media/{$clean->id}");
        }

        $last = $this->uploadUnattachedMedia($admin, 'Residue', 'image', 'residue.png');
        $residueKey = $last->storage_key;
        DB::table('media_files')->where('id', $last->id)->update(['status' => 'deleted']);

        $this->artisan('media:purge-deleted-storage', ['--limit' => 1])->assertSuccessful();
        Storage::disk($last->storage_disk)->assertMissing($residueKey);
    }

    public function test_sweeper_keeps_scanning_after_one_media_fails_its_storage_check(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $this->actingAs($admin);
        TenantContext::set((object) ['id' => $customerId]);

        $broken = $this->uploadUnattachedMedia($admin, 'Broken Disk', 'image', 'broken.png');
        $healthy = $this->uploadUnattachedMedia($admin, 'Healthy', 'document', 'healthy.pdf');
        $healthyKey = $healthy->storage_key;

        DB::table('media_files')->where('id', $broken->id)
            ->update(['status' => 'deleted', 'storage_disk' => 'khong-ton-tai']);
        DB::table('media_files')->where('id', $healthy->id)->update(['status' => 'deleted']);

        // Mot disk hong khong duoc lam ca luot quet dung lai — neu khong, lan
        // chay sau van mac o dung row do va nhung row phia sau khong bao gio duoc don.
        $this->artisan('media:purge-deleted-storage')->assertFailed();
        Storage::disk($healthy->storage_disk)->assertMissing($healthyKey);
    }

    public function test_admin_button_purges_orphan_storage_only_for_the_current_tenant(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $this->actingAs($admin);
        TenantContext::set((object) ['id' => $customerId]);

        $mine = $this->uploadUnattachedMedia($admin, 'Mine', 'document', 'mine.pdf');
        DB::table('media_files')->where('id', $mine->id)->update(['status' => 'deleted']);

        // Media cua tenant khac cung dang co residue. TenantContext la ranh gioi,
        // khong phai bo loc — nut nay khong duoc dong toi no.
        $otherCustomerId = $this->createTenant('tenant-b');
        $otherId = DB::table('media_files')->insertGetId([
            'customer_id' => $otherCustomerId, 'uploaded_by' => $admin->id,
            'file_type' => 'document', 'mime_type' => 'application/pdf',
            'original_name' => 'other.pdf', 'display_name' => 'Other', 'extension' => 'pdf',
            'storage_disk' => 'media_local', 'storage_bucket' => 'lf-local',
            'storage_key' => 'tenants/'.$otherCustomerId.'/other.pdf',
            'file_size_bytes' => 10, 'visibility' => 'private', 'status' => 'deleted',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        Storage::disk('media_local')->put('tenants/'.$otherCustomerId.'/other.pdf', 'pdf');

        $this->actingAs($admin)
            ->post('https://tenant-a.localhost/admin/media/purge-orphan-storage', ['usage_status' => 'unused'])
            ->assertRedirect('https://tenant-a.localhost/admin/media?usage_status=unused')
            ->assertSessionHas('success');

        Storage::disk('media_local')->assertMissing($mine->storage_key);
        Storage::disk('media_local')->assertExists('tenants/'.$otherCustomerId.'/other.pdf');
        $this->assertSame($otherId, $otherId);
    }

    public function test_cleanup_dialog_scans_first_then_purges_the_findings_in_batches_for_the_current_tenant_only(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $this->actingAs($admin);
        TenantContext::set((object) ['id' => $customerId]);

        $mine = $this->uploadUnattachedMedia($admin, 'Mine', 'document', 'mine.pdf');
        DB::table('media_files')->where('id', $mine->id)->update(['status' => 'deleted']);
        $otherCustomerId = $this->createTenant('tenant-b');
        DB::table('media_files')->insert([
            'customer_id' => $otherCustomerId, 'uploaded_by' => $admin->id,
            'file_type' => 'document', 'mime_type' => 'application/pdf',
            'original_name' => 'other.pdf', 'display_name' => 'Other', 'extension' => 'pdf',
            'storage_disk' => 'media_local', 'storage_bucket' => 'lf-local',
            'storage_key' => 'tenants/'.$otherCustomerId.'/other.pdf',
            'file_size_bytes' => 10, 'visibility' => 'private', 'status' => 'deleted',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        Storage::disk('media_local')->put('tenants/'.$otherCustomerId.'/other.pdf', 'pdf');
        $base = 'https://tenant-a.localhost/admin/media/cleanup';

        $scan = $this->actingAs($admin)->getJson($base.'/scan')->assertOk()
            ->assertJsonStructure(['token', 'items', 'files', 'unreadable'])
            ->assertJson(['items' => 1, 'unreadable' => 0]);
        $this->assertGreaterThanOrEqual(1, $scan->json('files'));
        Storage::disk('media_local')->assertExists($mine->storage_key);   // scanning deletes nothing
        $token = $scan->json('token');

        $this->actingAs($admin)->postJson($base.'/run', ['token' => $token, 'offset' => 0, 'limit' => 26])->assertUnprocessable();
        $this->actingAs($admin)->postJson($base.'/run', ['token' => 'x', 'offset' => 0, 'limit' => 5])->assertUnprocessable();
        $this->actingAs($admin)->postJson($base.'/run', ['token' => str_repeat('a', 32), 'offset' => 0, 'limit' => 5])
            ->assertStatus(410)->assertJson(['message' => __('lf.LF_media_cleanup_expired')]);

        $run = $this->actingAs($admin)->postJson($base.'/run', ['token' => $token, 'offset' => 0, 'limit' => 5])->assertOk()
            ->assertJson(['processed' => 1, 'failed' => 0, 'total' => 1, 'next' => 1, 'finished' => true]);
        $this->assertGreaterThanOrEqual(1, $run->json('purged'));
        Storage::disk('media_local')->assertMissing($mine->storage_key);
        Storage::disk('media_local')->assertExists('tenants/'.$otherCustomerId.'/other.pdf');

        // A finished scan is spent: its token no longer works.
        $this->actingAs($admin)->postJson($base.'/run', ['token' => $token, 'offset' => 0, 'limit' => 5])->assertStatus(410);
        // Nothing left to find.
        $this->actingAs($admin)->getJson($base.'/scan')->assertOk()->assertJson(['items' => 0, 'files' => 0]);

        // A scan belongs to the admin who made it.
        $other = $this->createUser($customerId, 'customer_admin');
        $token = $this->actingAs($admin)->getJson($base.'/scan')->json('token');
        $this->actingAs($other)->postJson($base.'/run', ['token' => $token, 'offset' => 0, 'limit' => 5])->assertStatus(410);
    }

    public function test_cleanup_status_is_cached_disables_the_button_when_clean_and_is_forgotten_when_something_changes(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $this->actingAs($admin);
        TenantContext::set((object) ['id' => $customerId]);
        $key = 'media-cleanup-status:'.$customerId;
        $button = fn () => $this->xpath($this->actingAs($admin)->get('https://tenant-a.localhost/admin/media')->getContent())
            ->query('//button[@data-ui-cleanup-open]')->item(0);

        // Nothing known yet: the page does not scan while rendering; the button asks afterwards.
        $this->assertSame('unknown', $button()->getAttribute('data-state'));
        $this->assertFalse($button()->hasAttribute('disabled'));

        $mine = $this->uploadUnattachedMedia($admin, 'Mine', 'document', 'mine.pdf');
        DB::table('media_files')->where('id', $mine->id)->update(['status' => 'deleted']);
        $this->actingAs($admin)->getJson('https://tenant-a.localhost/admin/media/cleanup/status')->assertOk()->assertJson(['items' => 1]);
        $this->assertSame(1, Cache::get($key)['items']);
        $this->assertSame('dirty', $button()->getAttribute('data-state'));
        $this->assertFalse($button()->hasAttribute('disabled'), 'leftovers: the button stays enabled');

        // A finished clean-up forgets the answer; an empty storage is then reported as clean and the button is disabled like Delete.
        $token = $this->actingAs($admin)->getJson('https://tenant-a.localhost/admin/media/cleanup/scan')->json('token');
        $this->actingAs($admin)->postJson('https://tenant-a.localhost/admin/media/cleanup/run', ['token' => $token, 'offset' => 0, 'limit' => 5])->assertOk();
        $this->assertNull(Cache::get($key));
        $this->actingAs($admin)->getJson('https://tenant-a.localhost/admin/media/cleanup/status')->assertOk()->assertJson(['items' => 0]);
        $this->assertSame('clean', $button()->getAttribute('data-state'));
        $this->assertTrue($button()->hasAttribute('disabled'));
        $this->assertSame(__('lf.LF_media_cleanup_tooltip_clean'), $button()->getAttribute('data-tooltip'));

        // Deleting a Media may leave leftovers, so the answer is forgotten again.
        $second = $this->uploadUnattachedMedia($admin, 'Second', 'image', 'second.png');
        $this->actingAs($admin)->deleteJson('https://tenant-a.localhost/admin/media/'.$second->id)->assertOk();
        $this->assertNull(Cache::get($key));
    }

    public function test_media_index_explains_that_nothing_is_deleted_automatically(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $this->actingAs($admin);
        TenantContext::set((object) ['id' => $customerId]);

        $this->actingAs($admin)
            ->get('https://tenant-a.localhost/admin/media')
            ->assertOk()
            ->assertSeeText(__('lf.LF_media_storage_purge_short'))
            ->assertSeeText(__('lf.LF_media_storage_purge_note'))
            ->assertDontSee('page-heading--with-actions', false);

        $xpath = $this->xpath($this->actingAs($admin)->get('https://tenant-a.localhost/admin/media')->getContent());
        $this->assertSame(1, $xpath->query('//div[contains(@class, "mk-table-top__actions")]//button[@data-ui-cleanup-open="media-cleanup-dialog"]')->length, 'the clean-up button sits in the list toolbar');
        $this->assertSame(0, $xpath->query('//div[contains(@class, "page-heading__actions")]')->length, 'the heading carries no list buttons');
        $this->assertSame(1, $xpath->query('//div[contains(@class, "mk-table-top__actions")]/button[1][@data-ui-bulk-delete]')->length, 'priority order: delete before the clean-up button');
        $this->assertSame(0, $xpath->query('//form//button[@data-ui-cleanup-open]')->length, 'the clean-up button is not in the filter form');
        $this->assertSame(1, $xpath->query('//dialog[@id="media-cleanup-dialog" and @data-scan-url and @data-run-url]')->length);
    }

    public function test_sweeper_never_touches_a_media_with_a_structured_job_in_flight(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $this->actingAs($admin);
        TenantContext::set((object) ['id' => $customerId]);
        $mediaFile = $this->uploadUnattachedMedia($admin, 'In Flight', 'document', 'in-flight.pdf');

        // Provider day crop len storage TRUOC khi job ghi region row. Giua hai
        // buoc do, crop chua co row nao tro toi — nhin tu ngoai vao khong phan
        // biet duoc voi rac mo coi.
        $crop = "tenants/{$customerId}/media/{$mediaFile->id}/regions/".str_repeat('a', 64).'/v1/vi/1-1.png';
        Storage::disk($mediaFile->storage_disk)->put($crop, 'png-bytes');
        DB::table('media_processing_jobs')->insert([
            'customer_id' => $customerId, 'media_file_id' => $mediaFile->id,
            'job_type' => 'structured_extraction', 'status' => 'processing',
            'provider' => 'docling_local', 'processing_version' => 'v1',
            'source_fingerprint' => str_repeat('a', 64), 'output_profile' => 'locale=vi;structure=layout',
            'output_profile_hash' => str_repeat('b', 64), 'attempt' => 1,
            'idempotency_key' => 'in-flight-1', 'correlation_id' => 'in-flight-1',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        // Mot job da that bai truoc do de Media nay van nam trong danh sach quet.
        DB::table('media_processing_jobs')->insert([
            'customer_id' => $customerId, 'media_file_id' => $mediaFile->id,
            'job_type' => 'structured_extraction', 'status' => 'failed',
            'provider' => 'docling_local', 'processing_version' => 'v0',
            'source_fingerprint' => str_repeat('a', 64), 'output_profile' => 'locale=vi;structure=layout',
            'output_profile_hash' => str_repeat('c', 64), 'attempt' => 1,
            'idempotency_key' => 'in-flight-0', 'correlation_id' => 'in-flight-0',
            'completed_at' => now(), 'error_code' => 'corrupt_source',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($admin)
            ->post('https://tenant-a.localhost/admin/media/purge-orphan-storage')
            ->assertSessionHasNoErrors();

        // Job co the ket thuc `ready` ngay sau do; xoa crop bay gio se lam
        // revision `ready` tro toi file khong con ton tai.
        Storage::disk($mediaFile->storage_disk)->assertExists($crop);
    }

    public function test_broken_disks_do_not_consume_the_residue_budget(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $this->actingAs($admin);
        TenantContext::set((object) ['id' => $customerId]);

        // Ba Media tren disk hong dung truoc. Neu row loi cung tieu ton --limit
        // thi residue hop le phia sau khong bao gio toi luot.
        foreach (['b1', 'b2', 'b3'] as $name) {
            $broken = $this->uploadUnattachedMedia($admin, $name, 'document', $name.'.pdf');
            DB::table('media_files')->where('id', $broken->id)
                ->update(['status' => 'deleted', 'storage_disk' => 'khong-ton-tai']);
        }

        $last = $this->uploadUnattachedMedia($admin, 'Residue Last', 'image', 'residue-last.png');
        $residueKey = $last->storage_key;
        DB::table('media_files')->where('id', $last->id)->update(['status' => 'deleted']);

        $this->artisan('media:purge-deleted-storage', ['--limit' => 1])->assertFailed();
        Storage::disk($last->storage_disk)->assertMissing($residueKey);
    }

    /** @return array{0: object, 1: string} */
    private function mediaWithFailedRevisionAndCrop(string $name): array
    {
        $customerId = TenantContext::customerId();
        $admin = $this->createUser($customerId, 'customer_admin', $name.'@example.test');
        $mediaFile = $this->uploadUnattachedMedia($admin, $name, 'document', $name.'.pdf');
        $crop = "tenants/{$customerId}/media/{$mediaFile->id}/regions/".str_repeat('a', 64).'/v1/vi/1-1.png';
        Storage::disk($mediaFile->storage_disk)->put($crop, 'png-bytes');
        DB::table('media_processing_jobs')->insert([
            'customer_id' => $customerId, 'media_file_id' => $mediaFile->id,
            'job_type' => 'structured_extraction', 'status' => 'failed',
            'provider' => 'docling_local', 'processing_version' => 'v0',
            'source_fingerprint' => str_repeat('a', 64), 'output_profile' => 'locale=vi;structure=layout',
            'output_profile_hash' => str_repeat('c', 64), 'attempt' => 1,
            'idempotency_key' => $name.'-0', 'correlation_id' => $name.'-0',
            // chk_mpj_failed: a failed job carries completed_at and error_code (SQLite skips the CHECK, MariaDB does not).
            'completed_at' => now(), 'error_code' => 'corrupt_source',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$mediaFile, $crop];
    }

    public function test_scan_skips_media_whose_structured_job_is_in_flight(): void
    {
        $customerId = $this->createTenant();
        $this->actingAs($this->createUser($customerId, 'customer_admin'));
        TenantContext::set((object) ['id' => $customerId]);
        [$mediaFile] = $this->mediaWithFailedRevisionAndCrop('scanskip');

        $sweeper = app(MediaStorageResidueSweeper::class);
        $this->assertCount(1, $sweeper->scan($customerId), 'Truoc khi co job chay, day la residue that.');

        DB::table('media_processing_jobs')->insert([
            'customer_id' => $customerId, 'media_file_id' => $mediaFile->id,
            'job_type' => 'structured_extraction', 'status' => 'processing',
            'provider' => 'docling_local', 'processing_version' => 'v1',
            'source_fingerprint' => str_repeat('a', 64), 'output_profile' => 'locale=vi;structure=layout',
            'output_profile_hash' => str_repeat('b', 64), 'attempt' => 1,
            'idempotency_key' => 'scanskip-1', 'correlation_id' => 'scanskip-1',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->assertSame([], $sweeper->scan($customerId));
    }

    public function test_purge_refuses_when_a_job_starts_between_scan_and_delete(): void
    {
        $customerId = $this->createTenant();
        $this->actingAs($this->createUser($customerId, 'customer_admin'));
        TenantContext::set((object) ['id' => $customerId]);
        [$mediaFile, $crop] = $this->mediaWithFailedRevisionAndCrop('betweenscan');

        $sweeper = app(MediaStorageResidueSweeper::class);
        $found = $sweeper->scan($customerId);
        $this->assertCount(1, $found);

        // Job duoc claim SAU khi quet xong. Lop chan thu hai nam trong khoa row
        // phai bat duoc, neu khong thi khoang giua quet va xoa van la cua so ho.
        DB::table('media_processing_jobs')->insert([
            'customer_id' => $customerId, 'media_file_id' => $mediaFile->id,
            'job_type' => 'structured_extraction', 'status' => 'processing',
            'provider' => 'docling_local', 'processing_version' => 'v1',
            'source_fingerprint' => str_repeat('a', 64), 'output_profile' => 'locale=vi;structure=layout',
            'output_profile_hash' => str_repeat('b', 64), 'attempt' => 1,
            'idempotency_key' => 'betweenscan-1', 'correlation_id' => 'betweenscan-1',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->assertSame(['success' => false, 'deleted_count' => 0], $sweeper->purge($found[0]));
        Storage::disk($mediaFile->storage_disk)->assertExists($crop);
    }

    public function test_purge_recomputes_references_and_keeps_a_crop_claimed_after_the_scan(): void
    {
        $customerId = $this->createTenant();
        $this->actingAs($this->createUser($customerId, 'customer_admin'));
        TenantContext::set((object) ['id' => $customerId]);
        [$mediaFile, $crop] = $this->mediaWithFailedRevisionAndCrop('reclaimed');

        $sweeper = app(MediaStorageResidueSweeper::class);
        $found = $sweeper->scan($customerId);
        $this->assertCount(1, $found);

        // Mot revision chay lai vua ghi de dung key do va da commit row. Danh
        // sach keys tu luc quet gio da cu; xoa theo no la xoa asset hop le.
        DB::table('media_extracted_regions')->insert([
            'customer_id' => $customerId, 'media_file_id' => $mediaFile->id, 'locale' => 'vi',
            'locator_type' => 'region', 'locator_value' => '1#1', 'page' => 1, 'ordinal' => 1,
            'reading_order' => 1, 'role' => 'figure', 'extraction_method' => 'embedded_text',
            'processing_version' => 'v1', 'source_fingerprint' => str_repeat('a', 64), 'status' => 'ready',
            'bbox_x' => 0.1, 'bbox_y' => 0.1, 'bbox_width' => 0.2, 'bbox_height' => 0.2,
            'crop_storage_key' => $crop, 'crop_mime_type' => 'image/png',
            'crop_width' => 10, 'crop_height' => 10, 'crop_bytes' => 9,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->assertSame(['success' => true, 'deleted_count' => 0], $sweeper->purge($found[0]));
        Storage::disk($mediaFile->storage_disk)->assertExists($crop);
    }

    public function test_purge_reports_the_number_of_objects_actually_deleted_after_recheck(): void
    {
        $customerId = $this->createTenant();
        $this->actingAs($this->createUser($customerId, 'customer_admin'));
        TenantContext::set((object) ['id' => $customerId]);
        [, $crop] = $this->mediaWithFailedRevisionAndCrop('actualcount');

        $sweeper = app(MediaStorageResidueSweeper::class);
        $found = $sweeper->scan($customerId);

        $this->assertCount(1, $found);
        $this->assertSame(['success' => true, 'deleted_count' => 1], $sweeper->purge($found[0]));
        Storage::disk('media_local')->assertMissing($crop);
    }

    public function test_cannot_delete_used_media_file(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $this->actingAs($admin);
        TenantContext::set((object) ['id' => $customerId]);

        $mediaFile = $this->uploadManagedMedia(
            $admin,
            'Used Image',
            'image',
            'used-image.png',
            'course_category',
            101,
            'thumbnail'
        );

        $this->actingAs($admin)
            ->get('https://tenant-a.localhost/admin/media')
            ->assertOk()
            ->assertSeeText('Used Image')
            ->assertDontSee("admin/media/{$mediaFile->id}\"", false);

        $this->actingAs($admin)
            ->delete("https://tenant-a.localhost/admin/media/{$mediaFile->id}")
            ->assertSessionHasErrors('media_file_id');

        $this->assertDatabaseHas('media_files', [
            'id' => $mediaFile->id,
            'customer_id' => $customerId,
            'status' => 'ready',
        ]);
        Storage::disk('media_local')->assertExists($mediaFile->storage_key);
    }

    public function test_media_library_filters_by_usage_status(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $this->actingAs($admin);
        TenantContext::set((object) ['id' => $customerId]);

        $this->uploadManagedMedia(
            $admin,
            'Used Filter Image',
            'image',
            'used-filter.png',
            'course_category',
            101,
            'thumbnail'
        );
        $this->uploadUnattachedMedia(
            $admin,
            'Unused Filter Document',
            'document',
            'unused-filter.pdf'
        );

        $this->actingAs($admin)
            ->get('https://tenant-a.localhost/admin/media?usage_status=in_use')
            ->assertOk()
            ->assertSeeText('Used Filter Image')
            ->assertDontSeeText('Unused Filter Document');

        $this->actingAs($admin)
            ->get('https://tenant-a.localhost/admin/media?usage_status=unused')
            ->assertOk()
            ->assertSeeText('Unused Filter Document')
            ->assertDontSeeText('Used Filter Image')
            ->assertSee('media-library-selection-checkbox', false)
            ->assertSeeText(__('lf.LF_media_file_bulk_delete'));
    }

    public function test_can_bulk_delete_unused_media_files(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $this->actingAs($admin);
        TenantContext::set((object) ['id' => $customerId]);

        $first = $this->uploadUnattachedMedia($admin, 'Bulk First', 'image', 'bulk-first.png');
        $second = $this->uploadUnattachedMedia($admin, 'Bulk Second', 'document', 'bulk-second.pdf');

        $this->actingAs($admin)
            ->delete('https://tenant-a.localhost/admin/media/bulk', [
                'media_ids' => [$first->id, $second->id],
                // Form gui kem bo loc dang xem; redirect phai quay lai dung do.
                'usage_status' => 'unused',
            ])
            ->assertRedirect('https://tenant-a.localhost/admin/media?usage_status=unused')
            ->assertSessionHas(
                'success',
                trans_choice('lf.LF_media_file_bulk_deleted', 2, ['count' => 2])
            );

        foreach ([$first, $second] as $mediaFile) {
            $this->assertDatabaseHas('media_files', [
                'id' => $mediaFile->id,
                'customer_id' => $customerId,
                'status' => 'deleted',
            ]);
            Storage::disk('media_local')->assertMissing($mediaFile->storage_key);
        }
    }

    public function test_bulk_delete_is_atomic_when_selection_contains_used_media(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $this->actingAs($admin);
        TenantContext::set((object) ['id' => $customerId]);

        $unused = $this->uploadUnattachedMedia($admin, 'Bulk Unused', 'document', 'bulk-unused.pdf');
        $used = $this->uploadManagedMedia(
            $admin,
            'Bulk Used',
            'image',
            'bulk-used.png',
            'course_category',
            102,
            'thumbnail'
        );

        $this->actingAs($admin)
            ->delete('https://tenant-a.localhost/admin/media/bulk', [
                'media_ids' => [$unused->id, $used->id],
            ])
            ->assertSessionHasErrors('media_ids');

        foreach ([$unused, $used] as $mediaFile) {
            $this->assertDatabaseHas('media_files', [
                'id' => $mediaFile->id,
                'customer_id' => $customerId,
                'status' => 'ready',
            ]);
            Storage::disk('media_local')->assertExists($mediaFile->storage_key);
        }
    }

    public function test_bulk_delete_rejects_media_from_another_tenant_without_partial_delete(): void
    {
        $customerId = $this->createTenant();
        $otherCustomerId = $this->createTenant('tenant-b');
        $admin = $this->createUser($customerId, 'customer_admin');
        $otherAdmin = $this->createUser($otherCustomerId, 'customer_admin');

        $this->actingAs($admin);
        TenantContext::set((object) ['id' => $customerId]);
        $ownMedia = $this->uploadUnattachedMedia($admin, 'Own Bulk Media', 'image', 'own-bulk.png');

        $this->actingAs($otherAdmin);
        TenantContext::set((object) ['id' => $otherCustomerId]);
        $otherMedia = $this->uploadUnattachedMedia($otherAdmin, 'Other Bulk Media', 'image', 'other-bulk.png');

        $this->actingAs($admin)
            ->delete('https://tenant-a.localhost/admin/media/bulk', [
                'media_ids' => [$ownMedia->id, $otherMedia->id],
            ])
            ->assertSessionHasErrors('media_ids');

        foreach ([$ownMedia, $otherMedia] as $mediaFile) {
            $this->assertDatabaseHas('media_files', [
                'id' => $mediaFile->id,
                'status' => 'ready',
            ]);
            Storage::disk('media_local')->assertExists($mediaFile->storage_key);
        }
    }

    public function test_can_delete_unused_media_file(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $this->actingAs($admin);
        TenantContext::set((object) ['id' => $customerId]);

        $mediaFile = $this->uploadUnattachedMedia(
            $admin,
            'Unused Image',
            'image',
            'unused-image.png'
        );

        $this->actingAs($admin)
            ->get('https://tenant-a.localhost/admin/media')
            ->assertOk()
            ->assertSeeText('Unused Image')
            ->assertSee('data-ui-bulk-item value="'.$mediaFile->id.'"', false)
            ->assertDontSee('data-ui-row-delete', false)
            ->assertSee('data-ui-bulk-delete', false)
            ->assertSee('data-confirm-title="'.__('lf.LF_media_file_bulk_delete_confirm').'"', false)
            ->assertDontSee('onclick="return confirm', false);

        $this->actingAs($admin)
            ->delete("https://tenant-a.localhost/admin/media/{$mediaFile->id}")
            ->assertRedirect('https://tenant-a.localhost/admin/media')
            ->assertSessionHas('success', __('lf.LF_media_file_common_deleted'));

        $this->assertDatabaseHas('media_files', [
            'id' => $mediaFile->id,
            'customer_id' => $customerId,
            'status' => 'deleted',
        ]);
        Storage::disk('media_local')->assertMissing($mediaFile->storage_key);

        $this->actingAs($admin)
            ->get('https://tenant-a.localhost/admin/media')
            ->assertOk()
            ->assertDontSeeText('Unused Image');
    }

    public function test_ui_kit_list_actions_answer_json_with_the_list_url_and_keep_the_filters(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $this->actingAs($admin);
        TenantContext::set((object) ['id' => $customerId]);
        // Unattached uploads of the same kind replace each other, so each file here has its own type.
        $single = $this->uploadUnattachedMedia($admin, 'Single Unused', 'image', 'single.png');
        $first = $this->uploadUnattachedMedia($admin, 'Bulk One', 'document', 'bulk-one.pdf');
        $second = $this->uploadUnattachedMedia($admin, 'Bulk Two', 'audio', 'bulk-two.mp3');
        $used = $this->uploadManagedMedia($admin, 'In Use', 'video', 'in-use.mp4', 'course_activity', 201, 'video');
        $list = 'https://tenant-a.localhost/admin/media?tab=all&usage_status=unused';

        // The page hands the buttons URLs that already carry the filters the user is viewing.
        $html = $this->actingAs($admin)->get($list)->assertOk()->getContent();
        $this->assertStringContainsString('data-ui-bulk-item value="'.$single->id.'"', $html);
        $this->assertStringContainsString('data-url="https://tenant-a.localhost/admin/media/bulk?tab=all&amp;usage_status=unused"', $html);
        $this->assertStringContainsString('data-ui-cleanup-open="media-cleanup-dialog"', $html);

        $this->actingAs($admin)->deleteJson('https://tenant-a.localhost/admin/media/'.$single->id.'?tab=all&usage_status=unused')
            ->assertOk()
            ->assertJson(['message' => __('lf.LF_media_file_common_deleted'), 'redirect' => $list])
            ->assertSessionHas('success', __('lf.LF_media_file_common_deleted'));
        $this->assertDatabaseHas('media_files', ['id' => $single->id, 'status' => 'deleted']);

        $this->actingAs($admin)->deleteJson('https://tenant-a.localhost/admin/media/'.$used->id)
            ->assertStatus(409)
            ->assertJsonStructure(['message']);
        $this->assertDatabaseHas('media_files', ['id' => $used->id, 'status' => 'ready']);

        $this->actingAs($admin)->deleteJson('https://tenant-a.localhost/admin/media/bulk?tab=all&usage_status=unused', ['media_ids' => [$first->id, $used->id]])
            ->assertStatus(409);
        $this->assertDatabaseHas('media_files', ['id' => $first->id, 'status' => 'ready']);

        $this->actingAs($admin)->deleteJson('https://tenant-a.localhost/admin/media/bulk?tab=all&usage_status=unused', ['media_ids' => [$first->id, $second->id]])
            ->assertOk()
            ->assertJson(['redirect' => $list]);
        $this->assertDatabaseHas('media_files', ['id' => $first->id, 'status' => 'deleted']);
        $this->assertDatabaseHas('media_files', ['id' => $second->id, 'status' => 'deleted']);

        $this->actingAs($admin)->postJson('https://tenant-a.localhost/admin/media/purge-orphan-storage?tab=all')
            ->assertOk()
            ->assertJson(['redirect' => 'https://tenant-a.localhost/admin/media?tab=all']);
    }

    public function test_object_filter_is_rendered_as_the_ui_kit_multiselect_for_the_chosen_owner_type(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $this->actingAs($admin);
        TenantContext::set((object) ['id' => $customerId]);
        // A real category with an uploaded image: its media is "used by" an object that exists.
        $this->actingAs($admin)->post('https://tenant-a.localhost/admin/course-categories', $this->validCategoryData([
            'name' => 'Filter Category',
            'slug' => 'filter-category',
            'thumbnail_image_file' => UploadedFile::fake()->image('filter.png', 120, 120),
        ]))->assertRedirect();

        // No owner type yet: the trigger is disabled and no object is offered.
        $xpath = $this->xpath($this->actingAs($admin)->get('https://tenant-a.localhost/admin/media')->getContent());
        $this->assertSame('disabled', $xpath->query('//*[@data-ui-multiselect]//button[@data-ms-trigger]')->item(0)?->getAttribute('disabled'));
        $this->assertSame(0, $xpath->query('//*[@data-ui-multiselect]//input[@name="owner_refs[]"]')->length);
        $options = json_decode($xpath->query('//*[@data-ui-multiselect]')->item(0)->getAttribute('data-ms-options'), true);
        $this->assertArrayHasKey('course_category', $options);

        $ref = $options['course_category'][0]['value'];
        $xpath = $this->xpath($this->actingAs($admin)->get('https://tenant-a.localhost/admin/media?owner_type=course_category&owner_refs[]='.urlencode($ref))->getContent());
        $this->assertFalse($xpath->query('//*[@data-ui-multiselect]//button[@data-ms-trigger]')->item(0)->hasAttribute('disabled'));
        $this->assertSame('checked', $xpath->query('//*[@data-ui-multiselect]//input[@name="owner_refs[]" and @value="'.$ref.'"]')->item(0)?->getAttribute('checked'));
    }

    public function test_delete_unused_media_with_missing_storage_object_does_not_crash(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $this->actingAs($admin);
        TenantContext::set((object) ['id' => $customerId]);

        $mediaFile = $this->uploadUnattachedMedia(
            $admin,
            'Missing Object Video',
            'video',
            'missing-object.mp4'
        );

        Storage::disk('media_local')->delete($mediaFile->storage_key);
        Storage::disk('media_local')->assertMissing($mediaFile->storage_key);

        $this->actingAs($admin)
            ->delete("https://tenant-a.localhost/admin/media/{$mediaFile->id}")
            ->assertRedirect('https://tenant-a.localhost/admin/media')
            ->assertSessionHas('success', __('lf.LF_media_file_common_deleted'));

        $this->assertDatabaseHas('media_files', [
            'id' => $mediaFile->id,
            'customer_id' => $customerId,
            'status' => 'deleted',
        ]);
    }

    public function test_cannot_delete_media_from_another_tenant(): void
    {
        $customerId = $this->createTenant();
        $otherCustomerId = $this->createTenant('tenant-b');
        $admin = $this->createUser($customerId, 'customer_admin');
        $otherAdmin = $this->createUser($otherCustomerId, 'customer_admin');

        $this->actingAs($otherAdmin);
        TenantContext::set((object) ['id' => $otherCustomerId]);
        $otherMediaFile = $this->uploadUnattachedMedia(
            $otherAdmin,
            'Tenant B Image',
            'image',
            'tenant-b-image.png'
        );

        $this->actingAs($admin)
            ->delete("https://tenant-a.localhost/admin/media/{$otherMediaFile->id}")
            ->assertNotFound();

        $this->assertDatabaseHas('media_files', [
            'id' => $otherMediaFile->id,
            'customer_id' => $otherCustomerId,
            'status' => 'ready',
        ]);
        Storage::disk('media_local')->assertExists($otherMediaFile->storage_key);
    }

    private function uploadManagedMedia(
        User $user,
        string $displayName,
        string $fileType,
        string $filename,
        string $ownerType,
        int $ownerId,
        string $usageType
    ): object {
        $service = app(MediaService::class);
        $mediaFile = $service->uploadMedia(
            $this->fakeUpload($fileType, $filename),
            [
                'file_type' => $fileType,
                'module' => 'course',
                'entity_type' => str($ownerType)->replace('_', '-')->toString(),
                'entity_id' => $ownerId,
                'purpose' => $usageType,
                'display_name' => $displayName,
            ],
            $user->id
        );

        $service->attachUsage((int) $mediaFile->id, $ownerType, $ownerId, $usageType);

        return $mediaFile;
    }

    private function uploadUnattachedMedia(
        User $user,
        string $displayName,
        string $fileType,
        string $filename
    ): object {
        return app(MediaService::class)->uploadMedia(
            $this->fakeUpload($fileType, $filename),
            [
                'file_type' => $fileType,
                'module' => 'media',
                'entity_type' => 'library',
                'entity_id' => 1,
                'purpose' => 'upload',
                'display_name' => $displayName,
            ],
            $user->id
        );
    }

    private function fakeUpload(string $fileType, string $filename): UploadedFile
    {
        return match ($fileType) {
            'image' => UploadedFile::fake()->image($filename, 120, 80),
            'video' => UploadedFile::fake()->create($filename, 32, 'video/mp4'),
            'audio' => UploadedFile::fake()->create($filename, 32, 'audio/mpeg'),
            default => UploadedFile::fake()->create($filename, 32, 'application/pdf'),
        };
    }

    public function test_usage_items_list_every_place_and_link_to_the_version_when_the_source_was_deleted(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $versionId = $this->createVersion($customerId, $admin->id, 'Snapshot Version');
        $lessonId = $this->createVersionLesson($customerId, $versionId);
        $first = $this->createVersionActivity($customerId, $versionId, $lessonId);
        $second = $this->createVersionActivity($customerId, $versionId, $lessonId);

        $this->actingAs($admin);
        TenantContext::set((object) ['id' => $customerId]);
        // Two places with the same type and name; their source activities do not exist any more.
        $media = $this->uploadManagedMedia($admin, 'Shared Document', 'document', 'shared.pdf', 'course_version_activity', $first, 'document');
        app(MediaService::class)->attachUsage((int) $media->id, 'course_version_activity', $second, 'attachment');

        $html = $this->actingAs($admin)->get('https://tenant-a.localhost/admin/media')->assertOk()->getContent();
        preg_match("/openUsage\\('Shared Document', JSON\\.parse\\('(.*?)'\\), /s", html_entity_decode($html, ENT_QUOTES), $match);
        $this->assertNotEmpty($match, 'the usage button is rendered');
        $items = json_decode(json_decode('"'.$match[1].'"'), true);

        $this->assertCount(2, $items, 'every place is listed');
        $versionUrl = route('admin.course-templates.versions.show', [
            'templateId' => DB::table('core_course_template_versions')->where('id', $versionId)->value('template_id'),
            'versionId' => $versionId,
        ]);
        foreach ($items as $item) {
            $this->assertSame($versionUrl, $item['url'], 'a snapshot whose source is gone still links to its version');
            $this->assertSame(__('lf.LF_media_usage_type_version_activity'), $item['type']);
            $this->assertSame('Snapshot Activity', $item['name']);
        }
        // Rows are keyed by position, so two identical places both render.
        $this->assertStringContainsString('x-bind:key="index"', $html);
    }

    private function createTemplate(
        int $customerId,
        int $userId,
        string $title = 'TOPIK Template'
    ): int {
        $now = now();

        return DB::table('core_course_templates')->insertGetId(['course_type' => 'self_paced',
            'customer_id' => $customerId,
            'category_id' => null,
            'title' => $title,
            'short_description' => null,
            'description' => null,
            'publisher_name' => null,
            'intro_video_source' => null,
            'intro_image_media_file_id' => null,
            'intro_video_media_file_id' => null,
            'difficulty_level' => null,
            'estimated_minutes_per_lesson' => 0,
            'estimated_lesson_count' => null,
            'lesson_count' => 0,
            'meta_title' => null,
            'meta_description' => null,
            'meta_keywords' => null,
            'working_revision' => 1,
            'status' => 'active',
            'created_by' => $userId,
            'last_version_published_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function createVersion(
        int $customerId,
        int $userId,
        string $title = 'TOPIK Version',
        string $status = 'published',
        ?int $templateId = null,
        int $versionNumber = 1,
        ?bool $isCurrent = null
    ): int {
        $now = now();
        $templateId ??= $this->createTemplate($customerId, $userId, $title);

        return DB::table('core_course_template_versions')->insertGetId(['course_type_snapshot' => 'blended',
            'customer_id' => $customerId,
            'template_id' => $templateId,
            'version_number' => $versionNumber,
            'version_code' => 'VERSION-'.$templateId.'-'.$versionNumber,
            'is_current' => $isCurrent ?? $status === 'published',
            'source_category_id' => null,
            'category_name_snapshot' => null,
            'title_snapshot' => $title,
            'short_description_snapshot' => null,
            'description_snapshot' => null,
            'publisher_name_snapshot' => null,
            'intro_video_source_snapshot' => null,
            'intro_image_media_file_id_snapshot' => null,
            'intro_video_media_file_id_snapshot' => null,
            'difficulty_level_snapshot' => null,
            'estimated_minutes_per_lesson_snapshot' => 0,
            'estimated_lesson_count_snapshot' => null,
            'lesson_count_snapshot' => 0,
            'meta_title_snapshot' => null,
            'meta_description_snapshot' => null,
            'meta_keywords_snapshot' => null,
            'source_working_revision' => 1,
            'status' => $status,
            'published_at' => $status === 'published' ? $now : null,
            'published_by' => $userId,
            'source_template_updated_at' => $now,
            'metadata' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function createVersionLesson(int $customerId, int $versionId): int
    {
        return DB::table('core_course_template_version_lessons')->insertGetId([
            'customer_id' => $customerId, 'template_version_id' => $versionId, 'version_section_id' => null,
            'source_template_lesson_id' => random_int(100000, 999999), 'title_snapshot' => 'Snapshot Lesson',
            'short_description_snapshot' => null, 'description_snapshot' => null, 'sort_order' => 0,
            'is_preview' => false, 'lesson_type' => 'regular', 'duration_seconds' => 0, 'activity_count' => 1,
            'unlock_rule_snapshot' => 'none', 'unlock_after_version_lesson_id' => null, 'unlock_at_snapshot' => null,
            'created_by_snapshot' => null, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function createVersionActivity(int $customerId, int $versionId, int $lessonId): int
    {
        return DB::table('core_course_template_version_activities')->insertGetId([
            'customer_id' => $customerId, 'template_version_id' => $versionId, 'version_lesson_id' => $lessonId,
            'source_template_activity_id' => random_int(100000, 999999), 'title_snapshot' => 'Snapshot Activity',
            'description_snapshot' => null, 'sort_order' => 0, 'activity_type' => 'video', 'media_file_id' => null,
            'external_video_url_snapshot' => null, 'live_class_url_snapshot' => null,
            'assessment_quiz_id_snapshot' => null, 'duration_seconds' => 0,
            'estimated_duration_seconds_snapshot' => null, 'is_required' => true, 'completion_rule' => 'view',
            'completion_threshold' => null, 'is_preview' => false, 'unlock_rule_snapshot' => 'none',
            'unlock_after_version_activity_id' => null, 'unlock_at_snapshot' => null, 'created_by_snapshot' => null,
            'metadata' => null, 'created_at' => now(), 'updated_at' => now(),
        ]);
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

    private function createUser(int $customerId, string $role): User
    {
        return User::forceCreate([
            'customer_id' => $customerId,
            'name' => ucfirst(str_replace('_', ' ', $role)),
            'email' => $role.'-'.$customerId.'-'.uniqid().'@example.test',
            'password' => Hash::make('password123'),
            'role' => $role,
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
    }

    private function createCourseCategory(int $customerId, string $name, string $slug): int
    {
        return DB::table('core_course_categories')->insertGetId([
            'customer_id' => $customerId,
            'parent_id' => null,
            'name' => $name,
            'slug' => $slug,
            'description' => null,
            'thumbnail_image' => null,
            'banner_image' => null,
            'sort_order' => 0,
            'is_featured' => false,
            'meta_title' => null,
            'meta_description' => null,
            'meta_keywords' => null,
            'status' => 'active',
            'created_by' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function validCategoryData(array $overrides = []): array
    {
        return array_merge([
            'parent_id' => null,
            'name' => 'Programming',
            'slug' => 'programming',
            'description' => null,
            'thumbnail_image' => null,
            'banner_image' => null,
            'sort_order' => 0,
            'is_featured' => 0,
            'meta_title' => null,
            'meta_description' => null,
            'meta_keywords' => null,
            'status' => 'active',
        ], $overrides);
    }

    public function test_the_preview_route_signs_at_that_moment_and_keeps_the_library_access_rules(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $teacher = $this->createUser($customerId, 'teacher');
        $this->actingAs($admin);
        TenantContext::set((object) ['id' => $customerId]);
        $mediaFile = $this->uploadUnattachedMedia($admin, 'Preview Video', 'video', 'preview-video.mp4');

        $response = $this->get("https://tenant-a.localhost/admin/media/{$mediaFile->id}/preview")->assertRedirect();
        $this->assertStringContainsString('/media/files/'.$mediaFile->id.'/signed', (string) $response->headers->get('Location'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));

        // A teacher opens it only once it is shared with them.
        $teacherUrl = "https://tenant-a.localhost/teacher/media/{$mediaFile->id}/preview";
        $this->actingAs($teacher)->get($teacherUrl)->assertNotFound();
        app(MediaShareService::class)->apply($admin, $customerId, (int) $mediaFile->id, 'all_teachers');
        $this->actingAs($teacher)->get($teacherUrl)->assertRedirect();

        DB::table('media_files')->where('id', $mediaFile->id)->update(['status' => 'processing']);
        $this->actingAs($admin)->get("https://tenant-a.localhost/admin/media/{$mediaFile->id}/preview")->assertNotFound();

        $otherAdmin = $this->createUser($this->createTenant('tenant-b'), 'customer_admin');
        DB::table('media_files')->where('id', $mediaFile->id)->update(['status' => 'ready']);
        $this->actingAs($otherAdmin)->get("https://tenant-b.localhost/admin/media/{$mediaFile->id}/preview")->assertNotFound();
    }

    public function test_the_list_says_which_files_are_processing_or_unusable(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $this->actingAs($admin);
        TenantContext::set((object) ['id' => $customerId]);
        $mediaFile = $this->uploadUnattachedMedia($admin, 'State Video', 'video', 'state.mp4');
        $page = fn () => $this->get('https://tenant-a.localhost/admin/media')->assertOk();

        $page()->assertDontSee('data-media-state', false);
        DB::table('media_files')->where('id', $mediaFile->id)->update(['status' => 'processing']);
        $page()->assertSee('data-media-state="processing"', false);
        DB::table('media_files')->where('id', $mediaFile->id)->update(['status' => 'failed', 'processing_error_code' => 'infected_source']);
        $page()->assertSee('data-media-state="failed"', false)->assertSee(__('lf.LF_media_file_state_infected_tip'));
    }

    public function test_a_page_number_past_the_end_shows_the_last_page(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $this->actingAs($admin);
        TenantContext::set((object) ['id' => $customerId]);
        $this->uploadUnattachedMedia($admin, 'Only Video', 'video', 'only.mp4');

        // The last row of page 2 was just deleted and the list reloads with page=2.
        $this->get('https://tenant-a.localhost/admin/media?page=2')->assertOk()->assertSeeText('Only Video');
    }

    public function test_the_sweeper_finds_caption_and_preview_files_no_row_points_to_after_a_media_is_deleted(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $this->actingAs($admin);
        TenantContext::set((object) ['id' => $customerId]);
        $mediaFile = $this->uploadUnattachedMedia($admin, 'Gone Video', 'video', 'gone.mp4');
        app(MediaService::class)->deleteMedia((int) $mediaFile->id);
        $base = "tenants/{$customerId}/media/{$mediaFile->id}";
        $disk = Storage::disk($mediaFile->storage_disk);
        $disk->put($base.'/captions/f/v1/vi.vtt', 'WEBVTT');
        $disk->put($base.'/previews/v1/9.mp4', 'copy');

        $sweeper = app(MediaStorageResidueSweeper::class);
        $found = $sweeper->scan($customerId);
        $this->assertCount(1, $found);
        $this->assertCount(2, $found[0]['keys']);
        $this->assertSame(['success' => true, 'deleted_count' => 2], $sweeper->purge($found[0]));
        $this->assertSame([], $disk->allFiles($base));
        $this->assertSame([], $sweeper->scan($customerId));
    }
}
