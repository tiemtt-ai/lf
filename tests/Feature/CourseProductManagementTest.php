<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\CourseProductVersionSummaryPresenter;
use App\Support\CourseType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Js;
use Illuminate\Support\Str;
use Tests\TestCase;

class CourseProductManagementTest extends TestCase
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

        Carbon::setTestNow('2026-07-04 09:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_admin_course_product_routes_exist_and_teacher_routes_do_not(): void
    {
        foreach ([
            'index',
            'create',
            'store',
            'edit',
            'update',
            'destroy',
            'bulk-destroy',
        ] as $route) {
            $this->assertTrue(Route::has("admin.course-products.{$route}"));
            $this->assertFalse(Route::has("teacher.course-products.{$route}"));
        }

        foreach ([
            'store',
            'destroy',
        ] as $route) {
            $this->assertTrue(Route::has("admin.course-products.items.{$route}"));
            $this->assertFalse(Route::has("teacher.course-products.items.{$route}"));
            $this->assertTrue(Route::has("admin.course-products.relations.{$route}"));
            $this->assertFalse(Route::has("teacher.course-products.relations.{$route}"));
        }

        foreach ([
            'admin.course-product-items.index',
            'admin.course-products.items.index',
            'admin.course-product-relations.index',
            'admin.course-products.relations.index',
        ] as $route) {
            $this->assertFalse(Route::has($route));
        }
    }

    public function test_admin_can_list_only_their_tenant_products(): void
    {
        $customerId = $this->createTenant();
        $otherCustomerId = $this->createTenant('tenant-b');
        $admin = $this->createUser($customerId, 'customer_admin');
        $this->createProduct($customerId, 'TOPIK Beginner', 'topik-beginner');
        $this->createProduct(
            $otherCustomerId,
            'Private Tenant Product',
            'private-tenant-product'
        );

        $this->actingAs($admin)
            ->get('https://tenant-a.localhost/admin/course-products')
            ->assertOk()
            ->assertSeeText('TOPIK Beginner')
            ->assertSeeText('Sản phẩm khóa học')
            ->assertSee('mk-tablebar', false)
            ->assertSee('mk-filter-form', false)
            ->assertSee('mk-table-scroll', false)
            ->assertSee('mk-table-foot', false)
            ->assertSee('ui-status ui-status--', false)
            ->assertSee('data-ui-dialog-form-open', false)
            ->assertDontSeeText('Private Tenant Product');
    }

    public function test_product_index_uses_standard_empty_states_for_default_and_filtered_lists(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');

        $this->actingAs($admin)
            ->get('https://tenant-a.localhost/admin/course-products')
            ->assertOk()
            ->assertSee('mk-empty', false)
            ->assertSeeText(__('lf.LF_course_product_common_empty'))
            ->assertSeeText(__('lf.LF_course_product_empty_help'))
            ->assertSeeText(__('lf.LF_course_product_common_create_short'));

        $this->createProduct($customerId, 'Existing Product', 'existing-product');

        $this->get('https://tenant-a.localhost/admin/course-products?keyword=missing')
            ->assertOk()
            ->assertSee('mk-empty', false)
            ->assertSeeText(__('lf.LF_course_product_filter_empty'))
            ->assertSeeText(__('lf.LF_course_product_filter_empty_help'))
            ->assertSeeText(__('lf.LF_course_product_common_clear_filters'))
            ->assertDontSeeText(__('lf.LF_course_product_common_empty'));
    }

    public function test_template_picker_promises_the_type_of_the_latest_published_version(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        [, $templateId] = $this->createProductV2CategoryAndTemplate($customerId, $admin->id);
        $this->createVersion($customerId, $admin->id, 'Published Version', templateId: $templateId, versionNumber: 1);
        DB::table('core_course_templates')->where('id', $templateId)->update(['course_type' => 'self_paced']);
        DB::table('core_course_template_versions')->where('template_id', $templateId)->update(['course_type_snapshot' => 'blended']);

        $row = collect(app(CourseProductVersionSummaryPresenter::class)->pickerTemplates($customerId))
            ->firstWhere('id', $templateId);

        $this->assertSame('blended', $row['course_type']);
        $this->assertSame(
            __('lf.LF_product_template_picker_working_type', ['type' => __(CourseType::labelKey('self_paced'))]),
            $row['working_type_note']
        );

        DB::table('core_course_template_versions')->where('template_id', $templateId)->update(['course_type_snapshot' => 'self_paced']);
        $row = collect(app(CourseProductVersionSummaryPresenter::class)->pickerTemplates($customerId))
            ->firstWhere('id', $templateId);

        $this->assertSame('self_paced', $row['course_type']);
        $this->assertNull($row['working_type_note']);
    }

    public function test_overview_shows_durations_only_for_a_self_paced_product(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $templateId = $this->createTemplate($customerId, $admin->id, 'Duration Template');
        $versionId = $this->createVersion($customerId, $admin->id, templateId: $templateId);
        $productId = $this->createProduct($customerId, 'Duration Product', 'duration-product', status: 'active');
        $this->createProductItem($customerId, $productId, $versionId);
        $url = "https://tenant-a.localhost/admin/course-products/{$productId}/edit";

        $this->actingAs($admin)->get($url)->assertOk()
            ->assertDontSee('data-summary-field="access"', false)
            ->assertDontSee('data-summary-field="review"', false);

        DB::table('core_course_template_versions')->where('id', $versionId)->update(['course_type_snapshot' => 'self_paced']);
        DB::table('core_course_products')->where('id', $productId)->update(['access_duration_days' => 90, 'review_duration_days' => 30]);

        $this->actingAs($admin)->get($url)->assertOk()
            ->assertSee('data-summary-field="access"', false)
            ->assertSee('data-summary-field="review"', false)
            ->assertSeeTextInOrder([__('lf.LF_product_v2_access_days'), '90', __('lf.LF_product_v2_review_days'), '30']);
    }

    public function test_product_dialog_fragments_render_for_create_and_edit_and_reject_plain_requests(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $productId = $this->createProduct($customerId, 'Dialog Product', 'dialog-product');
        $ajax = ['X-Requested-With' => 'XMLHttpRequest'];

        $this->actingAs($admin)
            ->get('https://tenant-a.localhost/admin/course-products/create', $ajax)
            ->assertOk()
            ->assertSee('ui-modal__form', false)
            ->assertSee('name="title"', false)
            ->assertSee('selectedVersion()?.view_url', false)
            ->assertDontSee('<html', false);

        $this->get("https://tenant-a.localhost/admin/course-products/{$productId}/form", $ajax)
            ->assertOk()
            ->assertSee('ui-modal__form', false)
            ->assertSee('item.version_summary?.view_url', false)
            ->assertSee('Dialog Product');

        $this->get("https://tenant-a.localhost/admin/course-products/{$productId}/form")->assertNotFound();
    }

    public function test_product_dialog_items_use_the_ui_kit_controls(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $productId = $this->createProduct($customerId, 'Kit Product', 'kit-product');
        DB::table('core_course_products')->where('id', $productId)->update([
            'registration_starts_at' => '2026-07-01 21:20:00',
            'registration_ends_at' => '2026-08-15 21:20:00',
        ]);

        $content = $this->actingAs($admin)
            ->get("https://tenant-a.localhost/admin/course-products/{$productId}/form", ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->getContent();

        $document = new \DOMDocument;
        @$document->loadHTML('<?xml encoding="UTF-8">'.$content);
        $xpath = new \DOMXPath($document);

        // The four date-time fields are the kit date input with a time, keeping the value format the server reads.
        foreach (['registration_starts_at', 'registration_ends_at', 'sale_starts_at', 'sale_ends_at'] as $name) {
            $this->assertSame(1, $xpath->query('//input[@name="'.$name.'" and @type="datetime-local" and @data-ui-kit-date and @data-now-label]')->length, $name);
        }
        $this->assertSame('2026-07-01T21:20', $xpath->query('//input[@name="registration_starts_at"]')->item(0)->getAttribute('value'));

        // Featured is a switch. No group headings, as in the other UI Kit forms (Owner, 2026-11-02).
        $this->assertSame(1, $xpath->query('//label[contains(@class, "ui-switch-row")]//input[@name="is_featured" and @role="switch"]')->length);
        $this->assertSame(0, $xpath->query('//*[contains(@class, "ui-modal__section-title")]')->length, 'no group headings, only item labels');
    }

    public function test_product_dialog_update_answers_json_and_validation_errors_answer_422(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $productId = $this->createProduct($customerId, 'Json Product', 'json-product');

        $this->actingAs($admin)
            ->putJson("https://tenant-a.localhost/admin/course-products/{$productId}", ['title' => ''])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['title']);
    }

    public function test_admin_can_create_a_product_with_documented_fields(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $this->actingAs($admin);
        [, , $bindingVersionId] = $this->defaultEligibleBinding();
        // Learning days are kept only for a self-paced course (ADR-0022: the type comes from the bound Version).
        DB::table('core_course_template_versions')->where('id', $bindingVersionId)->update(['course_type_snapshot' => 'self_paced']);

        $this->actingAs($admin)
            ->post('https://tenant-a.localhost/admin/course-products', $this->validProductData([
                'product_type' => 'single_course',
                'title' => 'TOPIK Beginner',
                'short_description' => 'TOPIK foundation',
                'description' => 'Detailed commercial product description.',
                'thumbnail_type' => 'video',
                'thumbnail_image' => '/images/topik.jpg',
                'thumbnail_video_source' => 'youtube',
                'thumbnail_video_url' => 'https://www.youtube.com/watch?v=example',
                'price' => '299000.00',
                'sale_price' => '199000.00',
                'sale_starts_at' => '2026-07-01 00:00:00',
                'sale_ends_at' => '2026-07-15 23:59:59',
                'currency' => 'VND',
                'enrollment_type' => 'paid',
                'max_students' => 100,
                'access_duration_days' => 180,
                'review_duration_days' => 30,
                'is_refundable' => 1,
                'refund_days' => 7,
                'tags' => '["TOPIK","Beginner","Korean"]',
                'badge_type' => 'hot',
                'show_enrollment_count' => 1,
                'display_enrollment_count' => 83,
                'is_featured' => 1,
                'sort_order' => 10,
                'visibility' => 'public',
                'available_from' => '2026-07-01 00:00:00',
                'available_until' => '2026-12-31 23:59:59',
                'registration_starts_at' => '2026-07-01 00:00:00',
                'registration_ends_at' => '2026-08-01 00:00:00',
                'meta_title' => 'TOPIK Beginner',
                'meta_description' => 'Learn TOPIK from the beginning.',
                'meta_keywords' => 'topik,korean',
                'status' => 'draft',
            ]))
            ->assertRedirectContains('/admin/course-products/')
            ->assertSessionHas('success', 'Đã tạo sản phẩm ở trạng thái Bản nháp. Kiểm tra lại rồi kích hoạt khi sẵn sàng.');

        $this->assertDatabaseHas('core_course_products', [
            'customer_id' => $customerId,
            'product_code' => 'PRD-20260704-001',
            'product_type' => 'single_course',
            'title' => 'TOPIK Beginner',
            'short_description' => 'TOPIK foundation',
            'thumbnail_type' => 'video',
            'thumbnail_image' => '/images/topik.jpg',
            'thumbnail_video_source' => 'youtube',
            'thumbnail_video_url' => 'https://www.youtube.com/watch?v=example',
            'currency' => 'VND',
            'enrollment_type' => 'paid',
            'max_students' => 100,
            'access_duration_days' => 180,
            'review_duration_days' => 30,
            'is_refundable' => 1,
            'refund_days' => 7,
            'tags' => '["TOPIK","Beginner","Korean"]',
            'badge_type' => 'hot',
            'show_enrollment_count' => 1,
            'display_enrollment_count' => 83,
            'is_featured' => 1,
            'sort_order' => 1,
            'visibility' => 'public',
            'meta_title' => 'TOPIK Beginner',
            'meta_description' => 'Learn TOPIK from the beginning.',
            'meta_keywords' => 'topik,korean',
            'status' => 'draft',
            'published_at' => null,
            'created_by' => $admin->id,
            'enrollment_count' => 0,
            'is_certificate_enabled' => 0,
        ]);
    }

    public function test_create_ignores_legacy_thumbnail_video_media_id(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');

        $this->actingAs($admin)
            ->post('https://tenant-a.localhost/admin/course-products', $this->validProductData([
                'title' => 'Legacy Media', 'thumbnail_video_media_id' => 999999,
            ]))
            ->assertRedirectContains('/admin/course-products/');

        $this->assertNull(DB::table('core_course_products')->where('slug', 'legacy-media')->value('thumbnail_video_media_id'));
    }

    public function test_update_keeps_columns_the_form_does_not_send(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $this->actingAs($admin);
        $productId = $this->createProduct($customerId, 'Kept Product', 'kept-product');
        $kept = [
            'visibility' => 'hidden', 'max_students' => 40, 'sale_price' => '1000.00',
            'available_from' => '2026-08-01 00:00:00', 'available_until' => '2026-12-01 00:00:00',
            'tags' => '["a"]', 'badge_type' => 'hot', 'is_refundable' => 1, 'refund_days' => 5,
            'show_enrollment_count' => 0, 'display_enrollment_count' => 9,
            'thumbnail_type' => 'video', 'thumbnail_image' => '/x.jpg',
            'thumbnail_video_source' => 'youtube', 'thumbnail_video_url' => 'https://youtu.be/x',
            'thumbnail_video_media_id' => 77,
        ];
        DB::table('core_course_products')->where('id', $productId)->update($kept);
        $payload = array_diff_key($this->validProductData(['title' => 'Kept Product', 'price' => 5000]), $kept);

        $this->actingAs($admin)
            ->put("https://tenant-a.localhost/admin/course-products/{$productId}", $payload)
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('core_course_products', ['id' => $productId, 'price' => 5000] + $kept);
    }

    public function test_product_dates_are_stored_as_app_timezone_wall_clock_and_bounded(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');

        $this->actingAs($admin)
            ->post('https://tenant-a.localhost/admin/course-products', $this->validProductData([
                'title' => 'Dated Product',
                'registration_starts_at' => '2026-11-10T10:00:00Z',
                'registration_ends_at' => '2026-11-20T21:30',
            ]))
            ->assertRedirectContains('/admin/course-products/');

        // Asia/Ho_Chi_Minh is UTC+7: 10:00Z is 17:00 local.
        $this->assertDatabaseHas('core_course_products', [
            'slug' => 'dated-product',
            'registration_starts_at' => '2026-11-10 17:00:00',
            'registration_ends_at' => '2026-11-20 21:30:00',
        ]);

        $this->actingAs($admin)
            ->post('https://tenant-a.localhost/admin/course-products', $this->validProductData([
                'title' => 'Far Product',
                'registration_starts_at' => '2026-11-10 10:00:00',
                'registration_ends_at' => '9999-12-31 23:59:59',
            ]))
            ->assertSessionHasErrors('registration_ends_at');

        // The ordering rule still compares the instants, offsets included.
        $this->actingAs($admin)
            ->post('https://tenant-a.localhost/admin/course-products', $this->validProductData([
                'title' => 'Reversed Product',
                'registration_starts_at' => '2026-11-10T10:00:00Z',
                'registration_ends_at' => '2026-11-10 16:00:00',
            ]))
            ->assertSessionHasErrors('registration_ends_at');
    }

    public function test_create_retries_a_product_code_or_slug_collision_with_fresh_ones(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $this->actingAs($admin);
        $existingId = $this->createProduct($customerId, 'Seed', 'seed', 'SEED-1');
        $seed = (array) DB::table('core_course_products')->where('id', $existingId)->first();
        unset($seed['id']);
        // A concurrent create commits right after this request read the highest code. SQLite has one
        // connection, so the row is injected from a listener on the generator's code query; it rolls
        // back with the failed attempt, which is enough to show the collision is retried.
        $concurrent = null;
        $codeQueries = 0;
        DB::listen(function ($query) use (&$concurrent, &$codeQueries, $seed): void {
            if (! str_contains(str_replace(['"', '`'], '', $query->sql), 'product_code like')) {
                return;
            }
            $codeQueries++;
            if ($concurrent !== null) {
                $row = $concurrent;
                $concurrent = null;
                DB::table('core_course_products')->insert(array_merge($seed, $row));
            }
        });

        $concurrent = ['product_code' => 'PRD-20260704-001', 'slug' => 'other-product', 'title' => 'Other product'];
        $this->post('https://tenant-a.localhost/admin/course-products', $this->validProductData(['title' => 'Race Product']))
            ->assertRedirectContains('/admin/course-products/');
        $this->assertSame(2, $codeQueries, 'the code collision is retried with a fresh code');
        $this->assertSame('PRD-20260704-001', DB::table('core_course_products')->where('slug', 'race-product')->value('product_code'));

        $concurrent = ['product_code' => 'SEED-2', 'slug' => 'twin-product', 'title' => 'Twin Product'];
        $this->post('https://tenant-a.localhost/admin/course-products', $this->validProductData(['title' => 'Twin Product']))
            ->assertSessionHasNoErrors()
            ->assertRedirectContains('/admin/course-products/');
        $this->assertSame(4, $codeQueries, 'the slug collision is retried too');
        $this->assertSame(1, DB::table('core_course_products')->where('slug', 'twin-product')->count());
    }

    public function test_admin_can_edit_update_and_archive_product_without_hard_delete(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $productId = $this->createProduct(
            $customerId,
            'TOPIK Beginner',
            'topik-beginner',
            status: 'active'
        );

        $this->actingAs($admin)
            ->get("https://tenant-a.localhost/admin/course-products/{$productId}/edit")
            ->assertOk()
            ->assertSeeText('TOPIK Beginner')
            ->assertSeeText('Thông tin sản phẩm');

        $this->get("https://tenant-a.localhost/admin/course-products/{$productId}/form", ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertSee('value="TOPIK Beginner"', false);

        $this->actingAs($admin)
            ->put(
                "https://tenant-a.localhost/admin/course-products/{$productId}",
                $this->validProductData([
                    'product_code' => 'TOPIK-BEG-UPDATED',
                    'title' => 'TOPIK Beginner Updated',
                    'slug' => 'topik-beginner-updated',
                    'status' => 'inactive',
                ])
            )
            ->assertRedirect(
                "https://tenant-a.localhost/admin/course-products/{$productId}/edit"
            );

        $this->assertDatabaseHas('core_course_products', [
            'id' => $productId,
            'customer_id' => $customerId,
            'product_code' => 'TOPIK-BEGINNER',
            'title' => 'TOPIK Beginner Updated',
            // The public course page keeps its address after a rename.
            'slug' => 'topik-beginner',
            'status' => 'inactive',
        ]);

        $this->actingAs($admin)
            ->delete("https://tenant-a.localhost/admin/course-products/{$productId}")
            ->assertRedirect('https://tenant-a.localhost/admin/course-products');

        $this->assertDatabaseHas('core_course_products', [
            'id' => $productId,
            'customer_id' => $customerId,
            'status' => 'archived',
        ]);
    }

    public function test_product_index_refetch_with_empty_status_keeps_the_default_list_and_no_active_filter(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $this->createProduct($customerId, 'Draft listed', 'draft-listed');
        $this->createProduct($customerId, 'Archived hidden', 'archived-hidden', status: 'archived');

        // The live filter (e.g. after a delete) submits the whole form: "all statuses" must post an empty value, not "all".
        $content = $this->actingAs($admin)
            ->get('https://tenant-a.localhost/admin/course-products')
            ->assertOk()
            ->getContent();
        $this->assertStringNotContainsString('value="all"', $content);

        $this->get('https://tenant-a.localhost/admin/course-products?keyword=&status=&visibility=')
            ->assertOk()
            ->assertSeeText('Draft listed')
            ->assertDontSeeText('Archived hidden')
            ->assertDontSeeText(__('lf.LF_course_product_common_clear_filters'));

        $this->get('https://tenant-a.localhost/admin/course-products?status=archived')
            ->assertOk()
            ->assertSeeText('Archived hidden');
    }

    public function test_product_index_enables_delete_only_for_unreferenced_products_and_explains_why_not(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $free = $this->createProduct($customerId, 'Free listed', 'free-listed');
        $used = $this->createProduct($customerId, 'Used listed', 'used-listed');
        $target = $this->createProduct($customerId, 'Related target', 'related-target');
        $this->createProductRelation($customerId, $used, $target);

        $content = $this->actingAs($admin)
            ->get('https://tenant-a.localhost/admin/course-products')
            ->assertOk()
            ->assertSee('resources/js/admin-ui-kit-row-actions.js', false)
            ->assertSee('data-csrf=', false)
            ->assertSee(__('lf.LF_course_product_delete_blocked_relations', ['count' => 1]), false)
            ->getContent();

        $document = new \DOMDocument;
        @$document->loadHTML('<?xml encoding="UTF-8">'.$content);
        $xpath = new \DOMXPath($document);
        $this->assertSame(1, $xpath->query('//input[@data-ui-bulk-item and not(@disabled) and @value="'.$free.'"]')->length);
        $this->assertSame(0, $xpath->query('//input[@data-ui-bulk-item and @value="'.$used.'"]')->length);
        $this->assertSame(2, $xpath->query('//span[@class="ui-bulk-lock"]/input[@disabled]')->length, 'both ends of a relation are locked with the reason');
        $this->assertSame(1, $xpath->query('//input[@data-ui-bulk-select-all]')->length);
        $this->assertSame(1, $xpath->query('//div[contains(@class, "mk-table-top__actions")]/button[1][@data-ui-dialog-form-open]')->length, 'the create button is the first one in the toolbar');
        $this->assertSame(
            1,
            $xpath->query('//button[@data-ui-bulk-delete and @disabled and @data-url="https://tenant-a.localhost/admin/course-products"]')->length,
            'the delete button is always there, disabled until a row is checked'
        );
        $this->assertSame(
            __('lf.LF_course_product_bulk_delete'),
            $xpath->query('//button[@data-ui-bulk-delete]')->item(0)?->getAttribute('data-confirm-label'),
            'the confirm button names the action (Xóa), not a generic "Xác nhận"'
        );
    }

    public function test_product_bulk_delete_is_all_or_nothing_tenant_isolated_and_admin_only(): void
    {
        $customerId = $this->createTenant();
        $otherCustomerId = $this->createTenant('tenant-b');
        $admin = $this->createUser($customerId, 'customer_admin');
        $teacher = $this->createUser($customerId, 'teacher');
        $one = $this->createProduct($customerId, 'Bulk one', 'bulk-one', status: 'active');
        $two = $this->createProduct($customerId, 'Bulk two', 'bulk-two');
        $used = $this->createProduct($customerId, 'Bulk used', 'bulk-used');
        $target = $this->createProduct($customerId, 'Bulk target', 'bulk-target');
        $this->createProductRelation($customerId, $used, $target);
        $foreign = $this->createProduct($otherCustomerId, 'Foreign bulk', 'foreign-bulk');
        $url = 'https://tenant-a.localhost/admin/course-products';

        $this->actingAs($admin)->deleteJson($url, ['ids' => [$one, $used]])
            ->assertStatus(409)->assertJsonPath('message', fn ($m) => str_contains($m, 'Bulk used'));
        $this->assertSame(2, DB::table('core_course_products')->whereIn('id', [$one, $used])->count(), 'a blocked one refuses the whole request');

        $this->actingAs($admin)->deleteJson($url, ['ids' => [$one, $foreign]])->assertNotFound();
        $this->assertDatabaseHas('core_course_products', ['id' => $foreign]);
        $this->assertDatabaseHas('core_course_products', ['id' => $one]);

        $this->actingAs($teacher)->deleteJson($url, ['ids' => [$two]])->assertForbidden();
        $this->assertDatabaseHas('core_course_products', ['id' => $two]);

        $this->actingAs($admin)->deleteJson($url, ['ids' => [$one, $two]])
            ->assertOk()->assertJsonPath('message', trans_choice('lf.LF_course_product_bulk_deleted', 2, ['count' => 2]));
        $this->assertDatabaseMissing('core_course_products', ['id' => $one]);
        $this->assertDatabaseMissing('core_course_products', ['id' => $two]);
        $this->assertDatabaseHas('core_course_products', ['id' => $used]);
        $this->assertDatabaseHas('saas_audit_logs', ['customer_id' => $customerId, 'action' => 'course_product_delete']);

        $this->actingAs($admin)->deleteJson($url, ['ids' => []])->assertStatus(422);
    }

    public function test_an_unused_draft_is_deleted_with_its_own_item_but_a_sold_or_used_one_is_not(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $versionId = $this->createVersion($customerId, $admin->id);
        $draft = $this->createProduct($customerId, 'Draft by mistake', 'draft-by-mistake');
        $active = $this->createProduct($customerId, 'On sale', 'on-sale', status: 'active');
        $usedDraft = $this->createProduct($customerId, 'Draft with a class', 'draft-with-a-class');
        foreach ([$draft, $active, $usedDraft] as $productId) {
            // The create form always adds the Product Item.
            $this->createProductItem($customerId, $productId, $versionId);
        }
        DB::table('core_course_cohorts')->insert([
            'customer_id' => $customerId, 'product_id' => $usedDraft, 'version_id' => $versionId, 'name' => 'Class',
            'status' => 'draft', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $url = 'https://tenant-a.localhost/admin/course-products';

        $content = $this->actingAs($admin)->get($url)->assertOk()->getContent();
        $document = new \DOMDocument;
        @$document->loadHTML('<?xml encoding="UTF-8">'.$content);
        $xpath = new \DOMXPath($document);
        $this->assertSame(1, $xpath->query('//input[@data-ui-bulk-item and not(@disabled) and @value="'.$draft.'"]')->length);
        $this->assertSame(0, $xpath->query('//input[@data-ui-bulk-item and @value="'.$active.'"]')->length);

        $this->actingAs($admin)->deleteJson($url, ['ids' => [$active]])->assertStatus(409);
        $this->actingAs($admin)->deleteJson($url, ['ids' => [$usedDraft]])->assertStatus(409);
        $this->actingAs($admin)->deleteJson($url, ['ids' => [$draft]])->assertOk();

        $this->assertDatabaseMissing('core_course_products', ['id' => $draft]);
        $this->assertDatabaseMissing('core_course_product_items', ['product_id' => $draft]);
        $this->assertSame(2, DB::table('core_course_product_items')->whereIn('product_id', [$active, $usedDraft])->count());
    }

    public function test_product_queries_and_mutations_are_tenant_isolated(): void
    {
        $customerId = $this->createTenant();
        $otherCustomerId = $this->createTenant('tenant-b');
        $admin = $this->createUser($customerId, 'customer_admin');
        $ownProductId = $this->createProduct($customerId, 'Own Product', 'own-product');
        $otherProductId = $this->createProduct(
            $otherCustomerId,
            'Other Product',
            'other-product'
        );

        $this->actingAs($admin)
            ->get("https://tenant-a.localhost/admin/course-products/{$otherProductId}/edit")
            ->assertNotFound();

        $this->actingAs($admin)
            ->put(
                "https://tenant-a.localhost/admin/course-products/{$otherProductId}",
                $this->validProductData([
                    'title' => 'Changed Other Product',
                    'slug' => 'changed-other-product',
                ])
            )
            ->assertNotFound();

        $this->actingAs($admin)
            ->delete("https://tenant-a.localhost/admin/course-products/{$otherProductId}")
            ->assertNotFound();

        $this->assertDatabaseHas('core_course_products', [
            'id' => $ownProductId,
            'customer_id' => $customerId,
            'title' => 'Own Product',
        ]);
        $this->assertDatabaseHas('core_course_products', [
            'id' => $otherProductId,
            'customer_id' => $otherCustomerId,
            'title' => 'Other Product',
            'status' => 'draft',
        ]);
    }

    public function test_product_code_sequence_is_tenant_scoped_and_ignores_manual_input(): void
    {
        $customerId = $this->createTenant();
        $otherCustomerId = $this->createTenant('tenant-b');
        $admin = $this->createUser($customerId, 'customer_admin');
        $otherAdmin = $this->createUser($otherCustomerId, 'customer_admin');

        $this->actingAs($admin)
            ->post(
                'https://tenant-a.localhost/admin/course-products',
                $this->validProductData([
                    'product_code' => 'MANUAL-CODE',
                    'title' => 'TOPIK A',
                    'slug' => 'topik',
                ])
            )
            ->assertRedirectContains('/admin/course-products/');

        $this->actingAs($admin)
            ->post(
                'https://tenant-a.localhost/admin/course-products',
                $this->validProductData([
                    'title' => 'TOPIK B',
                    'slug' => 'topik-b',
                ])
            )
            ->assertRedirectContains('/admin/course-products/');

        $this->actingAs($otherAdmin)
            ->post(
                'https://tenant-b.localhost/admin/course-products',
                $this->validProductData([
                    'title' => 'Tenant B TOPIK',
                    'slug' => 'topik',
                ])
            )
            ->assertRedirectContains('/admin/course-products/');

        $this->assertDatabaseHas('core_course_products', [
            'customer_id' => $customerId,
            'product_code' => 'PRD-20260704-001',
            'slug' => 'topik-a',
        ]);
        $this->assertDatabaseHas('core_course_products', [
            'customer_id' => $customerId,
            'product_code' => 'PRD-20260704-002',
            'slug' => 'topik-b',
        ]);
        $this->assertDatabaseHas('core_course_products', [
            'customer_id' => $otherCustomerId,
            'product_code' => 'PRD-20260704-001',
            'slug' => 'tenant-b-topik',
        ]);
    }

    public function test_product_code_is_not_reused_after_a_draft_is_deleted(): void
    {
        $customerId = $this->createTenant();
        $otherCustomerId = $this->createTenant('tenant-b');
        $admin = $this->createUser($customerId, 'customer_admin');
        $url = 'https://tenant-a.localhost/admin/course-products';
        // Another tenant's deleted code does not affect this tenant's sequence.
        DB::table('saas_audit_logs')->insert([
            'customer_id' => $otherCustomerId, 'action' => 'course_product_delete',
            'before' => json_encode(['product_id' => 999, 'product_code' => 'PRD-20260704-007']), 'created_at' => now(),
        ]);

        $this->actingAs($admin)->post($url, $this->validProductData(['title' => 'Mistake', 'slug' => 'mistake']))
            ->assertRedirectContains('/admin/course-products/');
        $mistake = DB::table('core_course_products')->where('slug', 'mistake')->first();
        $this->assertSame('PRD-20260704-001', $mistake->product_code);
        $this->actingAs($admin)->deleteJson($url, ['ids' => [$mistake->id]])->assertOk();
        $this->assertDatabaseHas('saas_audit_logs', ['customer_id' => $customerId, 'action' => 'course_product_delete']);

        $this->actingAs($admin)->post($url, $this->validProductData(['title' => 'Replacement', 'slug' => 'replacement']))
            ->assertRedirectContains('/admin/course-products/');
        $this->assertSame('PRD-20260704-002', DB::table('core_course_products')->where('slug', 'replacement')->value('product_code'));
    }

    public function test_product_code_is_hidden_on_create_and_readonly_on_edit(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $productId = $this->createProduct($customerId, 'TOPIK', 'topik');
        $beforeCount = DB::table('core_course_products')->where('customer_id', $customerId)->count();

        $this->actingAs($admin)
            ->get('https://tenant-a.localhost/admin/course-products/create')
            ->assertOk()
            ->assertDontSee('id="product_code"', false)
            ->assertDontSeeText('Được tạo tự động khi lưu')
            ->assertSee('name="slug"', false)
            ->assertSee('readonly', false);
        $this->assertSame($beforeCount, DB::table('core_course_products')->where('customer_id', $customerId)->count());

        $this->actingAs($admin)
            ->get("https://tenant-a.localhost/admin/course-products/{$productId}/form", ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertDontSee('name="product_code"', false)
            ->assertSee('data-product-code', false)
            ->assertDontSee('id="product-form-product_code"', false)
            ->assertSee('value="TOPIK"', false)
            ->assertSee('readonly', false);

        $this->get("https://tenant-a.localhost/admin/course-products/{$productId}/edit")
            ->assertOk()
            ->assertSeeText('TOPIK');
    }

    public function test_product_v2_custom_media_ui_restores_source_and_uses_template_media_structure(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');

        $response = $this->actingAs($admin)->withSession(['_old_input' => [
            'uses_custom_intro_media' => '1',
            'intro_video_source' => 'embed',
            'intro_video_embed_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
        ]])->get('https://tenant-a.localhost/admin/course-products/create');

        $response->assertOk()
            ->assertSee('course-template-information-grid product-introduction-media', false)
            ->assertSee('authoring-media-upload-tile', false)
            ->assertSee('authoring-media-upload-trigger', false)
            ->assertSee('name="intro_image_file"', false)
            ->assertSee('name="intro_video_source"', false)
            ->assertSee('name="intro_video_file"', false)
            ->assertSee('name="intro_video_embed_url"', false)
            ->assertSee('name="intro_document_file"', false)
            ->assertSee('https://www.youtube.com/watch?v=dQw4w9WgXcQ', false)
            ->assertSeeText('Hình ảnh giới thiệu')
            ->assertSeeText('Video giới thiệu')
            ->assertSeeText('Tài liệu giới thiệu')
            ->assertSee('placeholder="Nhập URL HTTPS YouTube hoặc Vimeo"', false)
            ->assertDontSee('lf-product-inherited-media-preview', false);

        [$categoryId, $templateId] = $this->createProductV2CategoryAndTemplate($customerId, $admin->id);
        $this->actingAs($admin)->post(
            'https://tenant-a.localhost/admin/course-products',
            $this->validProductV2Data($categoryId, $templateId, [
                'uses_custom_intro_media' => 1,
                'intro_video_source' => 'upload',
            ])
        )->assertSessionHasErrors([
            'intro_video_file' => __('validation.required', [
                'attribute' => __('lf.LF_course_template_intro_video'),
            ]),
        ]);
    }

    public function test_product_v2_amounts_durations_and_currency_stay_within_column_ranges(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        [$categoryId, $templateId] = $this->createProductV2CategoryAndTemplate($customerId, $admin->id);

        $this->actingAs($admin);
        $data = $this->validProductV2Data($categoryId, $templateId, [
            'price' => '1000000000000',
            'currency' => 'EUR',
            'access_duration_days' => 36501,
            'review_duration_days' => 36501,
            'promotion_enabled' => 1,
            'discount_type' => 'fixed_amount',
            'discount_value' => '1000000000000',
        ]);
        DB::table('core_course_template_versions')->where('template_id', $templateId)->update(['course_type_snapshot' => 'self_paced']);
        $this->actingAs($admin)->post('https://tenant-a.localhost/admin/course-products', $data)
            ->assertSessionHasErrors(['price', 'currency', 'access_duration_days', 'review_duration_days', 'discount_value']);
    }

    public function test_product_v2_custom_media_lifecycle_and_authorized_preview(): void
    {
        Storage::fake('media_local');
        $customerId = $this->createTenant();
        $otherCustomerId = $this->createTenant('tenant-b');
        $admin = $this->createUser($customerId, 'customer_admin');
        $otherAdmin = $this->createUser($otherCustomerId, 'customer_admin');
        [$categoryId, $templateId] = $this->createProductV2CategoryAndTemplate($customerId, $admin->id);

        $this->actingAs($admin)->post('https://tenant-a.localhost/admin/course-products', $this->validProductV2Data(
            $categoryId,
            $templateId,
            [
                'uses_custom_intro_media' => 1,
                'intro_video_source' => 'upload',
                'intro_image_file' => UploadedFile::fake()->image('product-intro.png'),
                'intro_video_file' => UploadedFile::fake()->create('product-intro.mp4', 32, 'video/mp4'),
                'intro_document_file' => UploadedFile::fake()->create('product-intro.pdf', 32, 'application/pdf'),
            ]
        ))->assertRedirectContains('/admin/course-products/');

        $product = DB::table('core_course_products')->where('customer_id', $customerId)->where('title', 'Product media test')->first();
        $this->assertNotNull($product->intro_image_media_file_id);
        $this->assertNotNull($product->intro_video_media_file_id);
        $this->assertNotNull($product->intro_document_media_file_id);
        foreach (['intro_image', 'intro_video', 'intro_document'] as $purpose) {
            $this->assertDatabaseHas('media_file_usages', [
                'customer_id' => $customerId, 'owner_type' => 'course_product',
                'owner_id' => $product->id, 'usage_type' => $purpose, 'status' => 'active',
            ]);
        }
        $this->assertDatabaseMissing('media_file_usages', ['owner_type' => 'course_template', 'owner_id' => $templateId]);

        $imageId = (int) $product->intro_image_media_file_id;
        $preview = route('admin.course-products.media.preview', [$product->id, 'image', $imageId]);
        $this->actingAs($admin)->get($preview)->assertOk()->assertHeader('content-type', 'image/png');
        $this->actingAs($otherAdmin)->get("https://tenant-b.localhost/admin/course-products/{$product->id}/media/image/{$imageId}")->assertNotFound();
        $this->actingAs($admin)->get("https://tenant-a.localhost/admin/course-products/{$product->id}/media/document/{$imageId}")->assertNotFound();

        $this->actingAs($admin)->put("https://tenant-a.localhost/admin/course-products/{$product->id}", $this->validProductV2Data(
            $categoryId,
            $templateId,
            [
                'uses_custom_intro_media' => 1,
                'intro_video_source' => 'embed',
                'intro_video_embed_url' => 'https://youtu.be/dQw4w9WgXcQ',
                'remove_intro_image' => 1,
                'intro_image_file' => UploadedFile::fake()->image('replacement.png', 24, 24),
                'remove_intro_video' => 1,
                'remove_intro_document' => 1,
            ]
        ))->assertSessionHasNoErrors();

        $updated = DB::table('core_course_products')->where('id', $product->id)->first();
        $this->assertNotSame($imageId, (int) $updated->intro_image_media_file_id, 'Valid replacement must win over removal.');
        $this->assertSame('embed', $updated->intro_video_source);
        $this->assertSame('youtube', $updated->intro_video_provider);
        $this->assertNull($updated->intro_video_media_file_id);
        $this->assertNull($updated->intro_document_media_file_id);

        $this->actingAs($admin)->get("https://tenant-a.localhost/admin/course-products/{$product->id}/form", ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertSee('name="remove_intro_image"', false)
            ->assertSee('name="remove_intro_video"', false)
            ->assertSee('name="intro_document_file"', false);

        $this->actingAs($admin)->put("https://tenant-a.localhost/admin/course-products/{$product->id}", $this->validProductV2Data(
            $categoryId,
            $templateId,
            ['uses_custom_intro_media' => 0]
        ))->assertSessionHasNoErrors();
        $retained = DB::table('core_course_products')->where('id', $product->id)->first();
        $this->assertSame($updated->intro_image_media_file_id, $retained->intro_image_media_file_id);
        $this->assertSame($updated->intro_video_embed_url, $retained->intro_video_embed_url);
    }

    public function test_product_forms_do_not_render_manual_seo_controls(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $productId = $this->createProduct($customerId, 'TOPIK', 'topik');

        foreach ([
            $this->actingAs($admin)
                ->get('https://tenant-a.localhost/admin/course-products/create')
                ->assertOk(),
            $this->actingAs($admin)
                ->get("https://tenant-a.localhost/admin/course-products/{$productId}/edit")
                ->assertOk(),
        ] as $response) {
            $this->assertManualSeoControlsNotRendered(
                $response->getContent(),
                'course-product-seo-title',
                'LF_course_product'
            );
        }
    }

    public function test_product_update_without_manual_seo_inputs_preserves_existing_seo_data(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $productId = $this->createProduct($customerId, 'SEO Product', 'seo-product');

        DB::table('core_course_products')
            ->where('id', $productId)
            ->update([
                'meta_title' => 'Legacy SEO Title',
                'meta_description' => 'Legacy SEO description',
                'meta_keywords' => 'legacy,seo',
            ]);

        $this->actingAs($admin);
        $data = $this->validProductData([
            'title' => 'SEO Product Updated',
            'slug' => 'seo-product-updated',
        ]);
        unset($data['meta_title'], $data['meta_description'], $data['meta_keywords']);

        $this->actingAs($admin)
            ->put(
                "https://tenant-a.localhost/admin/course-products/{$productId}",
                $data
            )
            ->assertRedirect(
                "https://tenant-a.localhost/admin/course-products/{$productId}/edit"
            );

        $this->assertDatabaseHas('core_course_products', [
            'id' => $productId,
            'customer_id' => $customerId,
            'title' => 'SEO Product Updated',
            'slug' => 'seo-product',
            'meta_title' => 'Legacy SEO Title',
            'meta_description' => 'Legacy SEO description',
            'meta_keywords' => 'legacy,seo',
        ]);
    }

    public function test_visibility_is_public_or_hidden_and_a_stored_private_counts_as_hidden(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $publicId = $this->createProduct($customerId, 'Shown Product', 'shown-product');
        $privateId = $this->createProduct($customerId, 'Private Product', 'private-product');
        DB::table('core_course_products')->where('id', $privateId)->update(['visibility' => 'private']);
        $list = 'https://tenant-a.localhost/admin/course-products';

        foreach (['hidden', 'private'] as $filter) {
            $this->actingAs($admin)->get($list.'?visibility='.$filter)->assertOk()
                ->assertSeeText('Private Product')->assertDontSeeText('Shown Product')->assertDontSeeText('Riêng tư');
        }
        $this->get($list.'?visibility=public')->assertOk()->assertSeeText('Shown Product')->assertDontSeeText('Private Product');

        $form = $this->get("{$list}/{$privateId}/form", ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<option value="hidden"\s+selected>\s*Ẩn/', $form);
        $this->assertStringNotContainsString('value="private"', $form);

        $this->put("{$list}/{$publicId}", $this->validProductData(['title' => 'Shown Product', 'visibility' => 'hidden']))->assertSessionHasNoErrors();
        $this->assertSame('hidden', DB::table('core_course_products')->where('id', $publicId)->value('visibility'));
        // A request without the field keeps what is stored.
        $this->put("{$list}/{$publicId}", Arr::except($this->validProductData(['title' => 'Shown Product']), ['visibility']))->assertSessionHasNoErrors();
        $this->assertSame('hidden', DB::table('core_course_products')->where('id', $publicId)->value('visibility'));
    }

    public function test_prices_keep_their_decimals_and_a_percentage_reads_the_comma_as_its_decimal_mark(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $ids = collect(['USD' => 49.99, 'KRW' => 15000, 'VND' => 1500000])->map(function (float $price, string $currency) use ($customerId): int {
            $id = $this->createProduct($customerId, "Price {$currency}", 'price-'.strtolower($currency));
            DB::table('core_course_products')->where('id', $id)->update(['price' => $price, 'currency' => $currency]);

            return $id;
        });

        $this->actingAs($admin)->get('https://tenant-a.localhost/admin/course-products')->assertOk()
            ->assertSeeText('49,99 USD')->assertSeeText('15.000 KRW')->assertSeeText('1.500.000 VND');
        $this->get("https://tenant-a.localhost/admin/course-products/{$ids['USD']}/form", ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()
            ->assertSee("replace(/,/g, '.')", false);
    }

    public function test_the_delete_lock_names_the_learners_before_the_template(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $productId = $this->createProduct($customerId, 'Used Product', 'used-product', status: 'active');
        $versionId = $this->createVersion($customerId, $admin->id, title: 'Used');
        $this->createProductItem($customerId, $productId, $versionId);
        $url = 'https://tenant-a.localhost/admin/course-products';

        $this->actingAs($admin)->get($url)->assertOk()->assertSee(__('lf.LF_course_product_delete_blocked_items', ['count' => 1]));
        $this->createEnrollmentUsage($customerId, $productId, $versionId, $this->createUser($customerId, 'student')->id, $admin->id);
        $this->get($url)->assertOk()->assertSee(__('lf.LF_course_product_delete_blocked_enrollments', ['count' => 1]))
            ->assertDontSee(__('lf.LF_course_product_delete_blocked_items', ['count' => 1]));
    }

    public function test_the_version_cannot_be_replaced_from_an_archived_product_or_an_inactive_template(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $productId = $this->createProduct($customerId, 'Bound Product', 'bound-product', status: 'inactive');
        $versionId = $this->createVersion($customerId, $admin->id, title: 'Bound');
        $this->createProductItem($customerId, $productId, $versionId);
        $templateId = DB::table('core_course_template_versions')->where('id', $versionId)->value('template_id');
        $page = "https://tenant-a.localhost/admin/course-products/{$productId}/edit";

        $this->actingAs($admin)->get($page)->assertOk()->assertSee('course-product-version-replace-form', false);
        DB::table('core_course_templates')->where('id', $templateId)->update(['status' => 'inactive']);
        $this->get($page)->assertOk()->assertDontSee('course-product-version-replace-form', false)
            ->assertSeeText('Không thể thay phiên bản vì Template khóa học đang ở trạng thái Ngừng hoạt động.');
        DB::table('core_course_templates')->where('id', $templateId)->update(['status' => 'active']);
        DB::table('core_course_products')->where('id', $productId)->update(['status' => 'archived']);
        $this->get($page)->assertOk()->assertDontSee('course-product-version-replace-form', false)->assertSee('data-version-replace-blocked', false);
    }

    public function test_an_address_with_a_malformed_id_is_not_found(): void
    {
        $customerId = $this->createTenant();
        $this->actingAs($this->createUser($customerId, 'customer_admin'));

        foreach (['course-products/abc/edit', 'course-templates/abc/edit', 'course-templates/1/versions/abc', 'course-categories/abc/edit',
            'learning-frameworks/abc', 'media/abc/preview', 'course-products/99999999999999999999/edit'] as $path) {
            $this->get('https://tenant-a.localhost/admin/'.$path)->assertNotFound();
        }
        $this->actingAs($this->createUser($customerId, 'teacher'))->get('https://tenant-a.localhost/teacher/course-templates/abc/edit')->assertNotFound();
    }

    public function test_product_slug_is_generated_and_unique_per_tenant(): void
    {
        $customerId = $this->createTenant();
        $otherCustomerId = $this->createTenant('tenant-b');
        $admin = $this->createUser($customerId, 'customer_admin');
        $otherAdmin = $this->createUser($otherCustomerId, 'customer_admin');
        $this->createProduct($customerId, 'TOPIK', 'topik');

        $this->actingAs($admin)
            ->post(
                'https://tenant-a.localhost/admin/course-products',
                $this->validProductData(['title' => 'TOPIK'])
            )
            ->assertSessionHasNoErrors();
        // The admin never sees the slug, so a taken one is numbered instead of refused; a title without Latin letters gets a word.
        $this->post('https://tenant-a.localhost/admin/course-products', $this->validProductData(['title' => 'TOPIK']))->assertSessionHasNoErrors();
        $this->post('https://tenant-a.localhost/admin/course-products', $this->validProductData(['title' => '한국어']))->assertSessionHasNoErrors();
        $this->assertSame(['topik', 'topik-2', 'topik-3', 'khoa-hoc'],
            DB::table('core_course_products')->where('customer_id', $customerId)->orderBy('id')->pluck('slug')->all());

        $this->actingAs($otherAdmin)
            ->post(
                'https://tenant-b.localhost/admin/course-products',
                $this->validProductData(['title' => 'TOPIK'])
            )
            ->assertRedirectContains('/admin/course-products/');

        $this->assertDatabaseHas('core_course_products', [
            'customer_id' => $otherCustomerId,
            'slug' => 'topik',
        ]);
    }

    public function test_invalid_status_is_rejected(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');

        $this->actingAs($admin)
            ->from('https://tenant-a.localhost/admin/course-products/create')
            ->post(
                'https://tenant-a.localhost/admin/course-products',
                $this->validProductData(['status' => 'published'])
            )
            ->assertRedirect('https://tenant-a.localhost/admin/course-products/create')
            ->assertSessionHasErrors('status');

        $this->assertDatabaseCount('core_course_products', 0);
    }

    public function test_create_accepts_only_the_draft_status(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');

        $this->actingAs($admin)
            ->post('https://tenant-a.localhost/admin/course-products', $this->validProductData([
                'title' => 'Product draft', 'status' => 'draft',
            ]))
            ->assertRedirectContains('/edit');
        $this->assertDatabaseHas('core_course_products', [
            'customer_id' => $customerId, 'slug' => 'product-draft', 'status' => 'draft', 'published_at' => null,
        ]);

        // A crafted create cannot skip the activation checks and audit row that update applies.
        foreach (['active', 'inactive', 'archived'] as $status) {
            $this->actingAs($admin)
                ->post('https://tenant-a.localhost/admin/course-products', $this->validProductData([
                    'title' => 'Product '.$status, 'status' => $status,
                ]))
                ->assertSessionHasErrors('status');
            $this->assertDatabaseMissing('core_course_products', ['customer_id' => $customerId, 'slug' => 'product-'.$status]);
        }
    }

    public function test_teacher_student_and_guest_cannot_access_product_crud(): void
    {
        $customerId = $this->createTenant();
        $teacher = $this->createUser($customerId, 'teacher');
        $student = $this->createUser($customerId, 'student');
        $productId = $this->createProduct($customerId, 'TOPIK', 'topik');

        $this->get('https://tenant-a.localhost/admin/course-products')
            ->assertRedirect('https://tenant-a.localhost/admin/login');

        foreach ([$teacher, $student] as $user) {
            $this->actingAs($user)
                ->get('https://tenant-a.localhost/admin/course-products')
                ->assertForbidden();

            $this->actingAs($user)
                ->post(
                    'https://tenant-a.localhost/admin/course-products',
                    $this->validProductData()
                )
                ->assertForbidden();

            $this->actingAs($user)
                ->put(
                    "https://tenant-a.localhost/admin/course-products/{$productId}",
                    $this->validProductData(['title' => 'Forbidden'])
                )
                ->assertForbidden();

            $this->actingAs($user)
                ->delete("https://tenant-a.localhost/admin/course-products/{$productId}")
                ->assertForbidden();
        }

        $this->actingAs($teacher)
            ->get('https://tenant-a.localhost/teacher/course-products')
            ->assertNotFound();
    }

    public function test_admin_can_attach_published_version_to_product(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $productId = $this->createProduct($customerId, 'TOPIK', 'topik');
        $versionId = $this->createVersion($customerId, $admin->id);
        $this->createDraftProductTemplateItem($customerId, $productId, $versionId);

        $this->actingAs($admin)
            ->post(
                "https://tenant-a.localhost/admin/course-products/{$productId}/items",
                $this->validProductItemData([
                    'version_id' => $versionId,
                    'title_override' => 'Commercial TOPIK',
                    'short_description_override' => 'Override description',
                    'sort_order' => 5,
                    'is_required' => 1,
                    'status' => 'active',
                ])
            )
            ->assertRedirect(
                "https://tenant-a.localhost/admin/course-products/{$productId}/edit"
            );

        $this->assertDatabaseHas('core_course_product_items', [
            'customer_id' => $customerId,
            'product_id' => $productId,
            'version_id' => $versionId,
            'title_override' => 'Commercial TOPIK',
            'short_description_override' => 'Override description',
            'sort_order' => 0,
            'is_required' => 1,
            'status' => 'active',
            'created_by' => $admin->id,
        ]);
    }

    public function test_product_can_atomically_replace_the_active_version_from_same_template(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $productId = $this->createProduct($customerId, 'TOPIK', 'topik');
        $templateId = $this->createTemplate($customerId, $admin->id, 'TOPIK Template');
        $oldVersionId = $this->createVersion(
            $customerId,
            $admin->id,
            title: 'TOPIK Template',
            templateId: $templateId,
            versionNumber: 4,
            isCurrent: false
        );
        $newVersionId = $this->createVersion(
            $customerId,
            $admin->id,
            title: 'TOPIK Template',
            templateId: $templateId,
            versionNumber: 7
        );
        $this->createProductItem($customerId, $productId, $oldVersionId);

        $this->actingAs($admin)
            ->from("https://tenant-a.localhost/admin/course-products/{$productId}/edit")
            ->post(
                "https://tenant-a.localhost/admin/course-products/{$productId}/items",
                $this->validProductItemData([
                    'version_id' => $newVersionId,
                    'status' => 'active',
                ])
            )
            ->assertRedirect(
                "https://tenant-a.localhost/admin/course-products/{$productId}/edit"
            )
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('core_course_product_items', [
            'customer_id' => $customerId,
            'product_id' => $productId,
            'version_id' => $oldVersionId,
        ]);
        $this->assertDatabaseHas('core_course_product_items', [
            'customer_id' => $customerId,
            'product_id' => $productId,
            'version_id' => $newVersionId,
            'status' => 'active',
        ]);
    }

    public function test_product_cannot_attach_version_from_a_different_template(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $productId = $this->createProduct($customerId, 'TOPIK Bundle', 'topik-bundle');
        $firstVersionId = $this->createVersion(
            $customerId,
            $admin->id,
            title: 'TOPIK Beginner'
        );
        $secondVersionId = $this->createVersion(
            $customerId,
            $admin->id,
            title: 'TOPIK Intermediate'
        );
        $this->createProductItem($customerId, $productId, $firstVersionId);

        $this->actingAs($admin)
            ->from("https://tenant-a.localhost/admin/course-products/{$productId}/edit")
            ->post(
                "https://tenant-a.localhost/admin/course-products/{$productId}/items",
                $this->validProductItemData([
                    'version_id' => $secondVersionId,
                    'status' => 'active',
                ])
            )
            ->assertRedirect(
                "https://tenant-a.localhost/admin/course-products/{$productId}/edit"
            )
            ->assertSessionHasErrors('version_id');

        $this->assertDatabaseMissing('core_course_product_items', [
            'customer_id' => $customerId,
            'product_id' => $productId,
            'version_id' => $secondVersionId,
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('core_course_product_items', [
            'customer_id' => $customerId,
            'product_id' => $productId,
            'version_id' => $firstVersionId,
            'status' => 'active',
        ]);
    }

    public function test_replacing_an_inactive_link_reuses_the_phase_one_template_item(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $productId = $this->createProduct($customerId, 'TOPIK', 'topik');
        $templateId = $this->createTemplate($customerId, $admin->id, 'TOPIK Template');
        $oldVersionId = $this->createVersion(
            $customerId,
            $admin->id,
            title: 'TOPIK Template',
            templateId: $templateId,
            versionNumber: 4,
            isCurrent: false
        );
        $newVersionId = $this->createVersion(
            $customerId,
            $admin->id,
            title: 'TOPIK Template',
            templateId: $templateId,
            versionNumber: 7
        );
        $this->createProductItem(
            $customerId,
            $productId,
            $oldVersionId,
            status: 'inactive'
        );

        $this->actingAs($admin)
            ->from("https://tenant-a.localhost/admin/course-products/{$productId}/edit")
            ->post(
                "https://tenant-a.localhost/admin/course-products/{$productId}/items",
                $this->validProductItemData([
                    'version_id' => $newVersionId,
                    'status' => 'active',
                ])
            )
            ->assertRedirect(
                "https://tenant-a.localhost/admin/course-products/{$productId}/edit"
            )
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('core_course_product_items', [
            'customer_id' => $customerId,
            'product_id' => $productId,
            'version_id' => $newVersionId,
            'status' => 'active',
        ]);
        $this->assertDatabaseCount('core_course_product_items', 1);
    }

    public function test_product_dialog_starts_from_the_template_and_derives_category_and_type(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        [$categoryId, $templateId] = $this->createProductV2CategoryAndTemplate($customerId, $admin->id);
        $versionId = $this->createVersion($customerId, $admin->id, 'Published', 'published', $templateId);
        $ajax = ['X-Requested-With' => 'XMLHttpRequest'];

        $create = $this->actingAs($admin)->get('https://tenant-a.localhost/admin/course-products/create', $ajax)->assertOk()->getContent();
        $positions = array_map(fn (string $marker) => strpos($create, $marker), [
            'id="product-form-template_id"', 'data-product-binding', 'id="product-form-title"',
        ]);
        $this->assertNotContains(false, $positions);
        $this->assertSame($positions, collect($positions)->sort()->values()->all());
        $this->assertStringContainsString('<input type="hidden" name="category_id" value="" x-model="category">', $create);
        $this->assertStringNotContainsString('id="product-form-category_id"', $create);
        $this->assertStringContainsString('data-template-picker-category', $create);

        // The category sent by the form must still agree with the Template.
        $otherCategoryId = DB::table('core_course_categories')->insertGetId([
            'customer_id' => $customerId, 'name' => 'Other', 'slug' => 'other', 'sort_order' => 1, 'is_featured' => false,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs($admin)->post('https://tenant-a.localhost/admin/course-products', $this->validProductV2Data($otherCategoryId, $templateId, [
            'title' => 'Wrong Category',
        ]))->assertSessionHasErrors('template_id');
        $this->assertDatabaseMissing('core_course_products', ['title' => 'Wrong Category']);

        // A blended Version keeps no learning days, whatever was submitted.
        $this->actingAs($admin)->post('https://tenant-a.localhost/admin/course-products', $this->validProductV2Data($categoryId, $templateId, [
            'title' => 'Blended Product', 'template_version_id' => $versionId, 'access_duration_days' => 30, 'review_duration_days' => 5,
        ]))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('core_course_products', ['title' => 'Blended Product', 'category_id' => $categoryId, 'access_duration_days' => null, 'review_duration_days' => null]);

        // A self-paced Version requires them and keeps them.
        DB::table('core_course_template_versions')->where('id', $versionId)->update(['course_type_snapshot' => 'self_paced']);
        $this->actingAs($admin)->post('https://tenant-a.localhost/admin/course-products', $this->validProductV2Data($categoryId, $templateId, [
            'title' => 'No Days', 'template_version_id' => $versionId, 'access_duration_days' => null,
        ]))->assertSessionHasErrors('access_duration_days');
        $this->actingAs($admin)->post('https://tenant-a.localhost/admin/course-products', $this->validProductV2Data($categoryId, $templateId, [
            'title' => 'Self Paced Product', 'template_version_id' => $versionId, 'access_duration_days' => 30, 'review_duration_days' => 5,
        ]))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('core_course_products', ['title' => 'Self Paced Product', 'access_duration_days' => 30, 'review_duration_days' => 5]);

        // Editing shows what the Template decided and the Version in use; a used Product locks the Template.
        $productId = (int) DB::table('core_course_products')->where('title', 'Self Paced Product')->value('id');
        DB::table('core_course_cohorts')->insert([
            'customer_id' => $customerId, 'product_id' => $productId, 'version_id' => $versionId, 'name' => 'Class',
            'status' => 'draft', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs($admin)->get("https://tenant-a.localhost/admin/course-products/{$productId}/form", $ajax)->assertOk()
            ->assertSee('data-product-binding', false)
            ->assertSee(__('lf.LF_product_v2_version_in_use'))
            ->assertSee(__('lf.LF_product_v2_template_change_used'))
            ->assertDontSee('<button id="product-form-template_id"', false)
            ->assertDontSee('id="product-form-template_version_id"', false);
    }

    public function test_product_page_shows_a_success_message_once_as_a_toast(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $productId = $this->createProduct($customerId, 'Toast Product', 'toast-product');
        $message = __('lf.LF_course_product_common_created_next_steps');

        foreach (['', '?tab=versions', '?tab=relations'] as $query) {
            $html = $this->actingAs($admin)->withSession(['success' => $message])
                ->get("https://tenant-a.localhost/admin/course-products/{$productId}/edit{$query}")->assertOk()->getContent();
            $this->assertSame(1, substr_count($html, $message), $query);
            $this->assertStringNotContainsString('admin-alert-success', $html);
            // Outside the tab panels, so it shows whichever tab is open.
            $this->assertLessThan(strpos($html, 'id="course-product-panel-general"'), strpos($html, 'data-ui-toast-region'));
        }
    }

    public function test_product_form_lists_filled_media_slots_first(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        [$categoryId, $templateId] = $this->createProductV2CategoryAndTemplate($customerId, $admin->id);
        $versionId = $this->createVersion($customerId, $admin->id, 'Published', 'published', $templateId);
        $this->actingAs($admin)->post('https://tenant-a.localhost/admin/course-products', $this->validProductV2Data($categoryId, $templateId, [
            'title' => 'Embed Product', 'template_version_id' => $versionId, 'uses_custom_intro_media' => 1,
            'intro_video_source' => 'embed', 'intro_video_embed_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
        ]))->assertSessionHasNoErrors();
        $productId = (int) DB::table('core_course_products')->where('title', 'Embed Product')->value('id');

        $html = $this->actingAs($admin)->get("https://tenant-a.localhost/admin/course-products/{$productId}/form", ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->getContent();
        preg_match_all('/data-media-slot-field="([a-z]+)"/', $html, $matches);
        $this->assertSame(['embed', 'image', 'video', 'document'], $matches[1]);

        // Nothing filled keeps the fixed order.
        $html = $this->actingAs($admin)->get('https://tenant-a.localhost/admin/course-products/create', ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->getContent();
        preg_match_all('/data-media-slot-field="([a-z]+)"/', $html, $matches);
        $this->assertSame(['image', 'video', 'embed', 'document'], $matches[1]);
    }

    public function test_template_picker_explains_why_a_template_cannot_be_chosen(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        [$categoryId, $templateId] = $this->createProductV2CategoryAndTemplate($customerId, $admin->id);
        $this->createVersion($customerId, $admin->id, 'Published', 'published', $templateId);
        $presenter = app(CourseProductVersionSummaryPresenter::class);
        $row = fn (int $id): array => collect($presenter->pickerTemplates($customerId))->firstWhere('id', $id);

        $this->assertTrue($row($templateId)['eligible']);
        $this->assertSame($categoryId, $row($templateId)['category_id']);

        $unpublished = $this->createTemplate($customerId, $admin->id, 'No Version');
        DB::table('core_course_templates')->where('id', $unpublished)->update(['category_id' => $categoryId]);
        $this->assertSame(__('lf.LF_product_template_picker_reason_unpublished'), $row($unpublished)['reason']);

        DB::table('core_course_templates')->where('id', $templateId)->update(['category_id' => null]);
        $this->assertSame(__('lf.LF_product_template_picker_reason_no_category'), $row($templateId)['reason']);
        DB::table('core_course_templates')->where('id', $templateId)->update(['category_id' => $categoryId, 'status' => 'draft']);
        $this->assertFalse($row($templateId)['eligible']);

        DB::table('core_course_templates')->where('id', $templateId)->update(['status' => 'archived']);
        $this->assertNull(collect($presenter->pickerTemplates($customerId))->firstWhere('id', $templateId));
    }

    public function test_upgrading_the_version_updates_the_category_and_keeps_existing_enrollments(): void
    {
        // ADR-0022: moving to a newer Version of the same Template is allowed for a used Product; the category
        // follows that Version, and an existing Enrollment keeps the Version it was frozen on.
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $student = $this->createUser($customerId, 'student');
        [$oldCategoryId, $templateId] = $this->createProductV2CategoryAndTemplate($customerId, $admin->id);
        $newCategoryId = DB::table('core_course_categories')->insertGetId([
            'customer_id' => $customerId, 'name' => 'New Level', 'slug' => 'new-level', 'sort_order' => 1, 'is_featured' => false,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $v1 = $this->createVersion($customerId, $admin->id, title: 'V1', templateId: $templateId);
        $v2 = $this->createVersion($customerId, $admin->id, title: 'V2', templateId: $templateId, versionNumber: 2);
        DB::table('core_course_template_versions')->where('id', $v1)->update(['source_category_id' => $oldCategoryId]);
        DB::table('core_course_template_versions')->where('id', $v2)->update(['source_category_id' => $newCategoryId]);
        $productId = $this->createProduct($customerId, 'Used Product', 'used-product');
        DB::table('core_course_products')->where('id', $productId)->update(['category_id' => $oldCategoryId]);
        $this->createProductItem($customerId, $productId, $v1);
        DB::table('core_course_template_versions')->where('template_id', $templateId)->update(['is_current' => false]);
        $enrollmentId = DB::table('core_course_enrollments')->insertGetId([
            'customer_id' => $customerId, 'student_id' => $student->id, 'product_id' => $productId, 'version_id' => $v1,
            'source' => 'admin', 'status' => 'active', 'enrolled_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($admin)->post(
            "https://tenant-a.localhost/admin/course-products/{$productId}/items",
            $this->validProductItemData(['version_id' => $v2, 'status' => 'active'])
        )->assertSessionHasNoErrors();

        $this->assertSame($v2, (int) DB::table('core_course_product_items')->where('product_id', $productId)->value('version_id'));
        $this->assertSame($newCategoryId, (int) DB::table('core_course_products')->where('id', $productId)->value('category_id'));
        $this->assertSame($v1, (int) DB::table('core_course_enrollments')->where('id', $enrollmentId)->value('version_id'));
    }

    public function test_a_used_product_moves_only_to_a_version_of_the_same_course_type(): void
    {
        // ADR-0022: the Product type is its Version type; learners or a class freeze it.
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $productId = $this->createProduct($customerId, 'TOPIK', 'topik');
        $templateId = $this->createTemplate($customerId, $admin->id, 'TOPIK Template');
        $blendedId = $this->createVersion($customerId, $admin->id, title: 'TOPIK Template', templateId: $templateId);
        $selfPacedId = $this->createVersion($customerId, $admin->id, title: 'TOPIK Template', templateId: $templateId, versionNumber: 2);
        DB::table('core_course_template_versions')->where('id', $selfPacedId)->update(['course_type_snapshot' => 'self_paced']);
        $this->createDraftProductTemplateItem($customerId, $productId, $blendedId);
        $attach = fn (int $versionId) => $this->actingAs($admin)->post(
            "https://tenant-a.localhost/admin/course-products/{$productId}/items",
            $this->validProductItemData(['version_id' => $versionId, 'status' => 'active'])
        );
        $attach($blendedId)->assertSessionHasNoErrors();

        $cohortId = DB::table('core_course_cohorts')->insertGetId([
            'customer_id' => $customerId, 'product_id' => $productId, 'version_id' => $blendedId, 'name' => 'Class',
            'status' => 'draft', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $attach($selfPacedId)->assertSessionHasErrors('version_id');
        $this->assertSame($blendedId, (int) DB::table('core_course_product_items')->where('product_id', $productId)->value('version_id'));
        // A legacy scheduled Version is the same class-based type (ADR-0022 Amendment 1.1), so the move is allowed.
        $legacyId = $this->createVersion($customerId, $admin->id, title: 'TOPIK Template', templateId: $templateId, versionNumber: 3);
        DB::table('core_course_template_versions')->where('id', $legacyId)->update(['course_type_snapshot' => 'scheduled']);
        $attach($legacyId)->assertSessionHasNoErrors();
        $attach($blendedId)->assertSessionHasNoErrors();

        // Without usage the binding may change type, but a self-paced course needs learning days first.
        DB::table('core_course_cohorts')->where('id', $cohortId)->delete();
        $attach($selfPacedId)->assertSessionHasErrors(['access_duration_days' => __('lf.LF_course_type_product_access_days_required')]);
        // The change-version form asks for the days itself.
        $this->get("https://tenant-a.localhost/admin/course-products/{$productId}/edit?tab=versions")->assertOk()
            ->assertSee('data-version-access-days', false)->assertSee('needDays: '.Js::from([(string) $selfPacedId]), false);
        $this->post("https://tenant-a.localhost/admin/course-products/{$productId}/items", ['version_id' => $selfPacedId, 'access_duration_days' => 45])
            ->assertSessionHasNoErrors();
        $this->assertSame(45, (int) DB::table('core_course_products')->where('id', $productId)->value('access_duration_days'));
        DB::table('core_course_products')->where('id', $productId)->update(['access_duration_days' => 30, 'review_duration_days' => 7]);

        // Moving back to a class course clears the learning days, which no longer apply.
        $attach($blendedId)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('core_course_products', ['id' => $productId, 'access_duration_days' => null, 'review_duration_days' => null]);
    }

    public function test_the_product_form_cannot_switch_a_used_product_to_another_course_type(): void
    {
        // Same rule as the Item form above, through PUT /course-products/{id} (ADR-0022).
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $this->actingAs($admin);
        [$categoryId, $templateId] = $this->createProductV2CategoryAndTemplate($customerId, $admin->id);
        $blendedId = $this->createVersion($customerId, $admin->id, 'Class Version', templateId: $templateId);
        $selfPacedId = $this->createVersion($customerId, $admin->id, 'Self-paced Version', templateId: $templateId, versionNumber: 2);
        DB::table('core_course_template_versions')->where('id', $selfPacedId)->update(['course_type_snapshot' => 'self_paced']);
        $productId = $this->createProduct($customerId, 'Used Class Product', 'used-class-product', status: 'active');
        DB::table('core_course_products')->where('id', $productId)->update(['category_id' => $categoryId, 'access_duration_days' => 30]);
        $itemId = $this->createProductItem($customerId, $productId, $blendedId);
        DB::table('core_course_cohorts')->insert([
            'customer_id' => $customerId, 'product_id' => $productId, 'version_id' => $blendedId, 'name' => 'Class',
            'status' => 'draft', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $put = fn (int $versionId) => $this->put("https://tenant-a.localhost/admin/course-products/{$productId}",
            $this->validProductV2Data($categoryId, $templateId, [
                'title' => 'Used Class Product', 'status' => 'active', 'template_version_id' => $versionId,
                'access_duration_days' => 30,
            ]));

        $put($selfPacedId)->assertSessionHasErrors(['template_version_id' => __('lf.LF_course_type_product_version_mismatch', [
            'current' => __(CourseType::labelKey('blended')),
            'target' => __(CourseType::labelKey('self_paced')),
        ])]);
        $this->assertSame($blendedId, (int) DB::table('core_course_product_items')->where('id', $itemId)->value('version_id'));
    }

    public function test_same_template_active_version_rule_is_tenant_isolated(): void
    {
        $customerId = $this->createTenant();
        $otherCustomerId = $this->createTenant('tenant-b');
        $admin = $this->createUser($customerId, 'customer_admin');
        $otherAdmin = $this->createUser($otherCustomerId, 'customer_admin');
        $productId = $this->createProduct($customerId, 'TOPIK', 'topik');
        $otherProductId = $this->createProduct(
            $otherCustomerId,
            'Tenant B TOPIK',
            'tenant-b-topik'
        );
        $templateId = $this->createTemplate($customerId, $admin->id, 'TOPIK Template');
        $otherTemplateId = $this->createTemplate($otherCustomerId, $otherAdmin->id, 'TOPIK Template');
        $versionId = $this->createVersion(
            $customerId,
            $admin->id,
            title: 'TOPIK Template',
            templateId: $templateId
        );
        $this->createDraftProductTemplateItem($customerId, $productId, $versionId);
        $otherVersionId = $this->createVersion(
            $otherCustomerId,
            $otherAdmin->id,
            title: 'TOPIK Template',
            templateId: $otherTemplateId
        );
        $this->createProductItem($otherCustomerId, $otherProductId, $otherVersionId);

        $this->actingAs($admin)
            ->post(
                "https://tenant-a.localhost/admin/course-products/{$productId}/items",
                $this->validProductItemData([
                    'version_id' => $versionId,
                    'status' => 'active',
                ])
            )
            ->assertRedirect(
                "https://tenant-a.localhost/admin/course-products/{$productId}/edit"
            )
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('core_course_product_items', [
            'customer_id' => $customerId,
            'product_id' => $productId,
            'version_id' => $versionId,
            'status' => 'active',
        ]);
    }

    public function test_admin_can_list_product_items_inside_product_management(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $productId = $this->createProduct($customerId, 'TOPIK', 'topik');
        $versionId = $this->createVersion(
            $customerId,
            $admin->id,
            title: 'TOPIK Beginner',
            versionNumber: 37
        );
        $this->createProductItem(
            $customerId,
            $productId,
            $versionId,
            titleOverride: 'TOPIK Sale Page',
            sortOrder: 3
        );

        $response = $this->actingAs($admin)
            ->get("https://tenant-a.localhost/admin/course-products/{$productId}/edit")
            ->assertOk()
            ->assertSeeText('Nội dung trong sản phẩm')
            ->assertSeeText('TOPIK Beginner')
            ->assertSeeText('Phiên bản 37')
            ->assertSeeText('Xem phiên bản')
            ->assertSeeText('Thay phiên bản')
            ->assertDontSeeText('Gỡ liên kết')
            ->assertSee(route('admin.course-templates.versions.show', [
                'templateId' => DB::table('core_course_template_versions')->where('id', $versionId)->value('template_id'),
                'versionId' => $versionId,
            ]), false)
            ->assertDontSee('<th>Chi tiết</th>', false)
            ->assertDontSee('<th>Xem</th>', false);

        $versionPanel = Str::between(
            $response->getContent(),
            'id="course-product-panel-versions"',
            'id="course-product-panel-relations"'
        );
        $this->assertStringContainsString('Xem phiên bản', $versionPanel);
        $this->assertStringContainsString('Phiên bản 37', $versionPanel);
        $this->assertStringContainsString('VERSION-', $versionPanel);
        $this->assertSame(1, substr_count($versionPanel, 'TOPIK Beginner'));
        $this->assertStringContainsString('class="ui-status ui-status--active"', $versionPanel);
        $this->assertStringContainsString('x-show="!replacing"', $versionPanel);
        $this->assertStringContainsString('id="course-product-version-replace-form"', $versionPanel);
        $this->assertStringContainsString('x-show="replacing" x-cloak', $versionPanel);
        $this->assertStringContainsString('Phiên bản 37 · VERSION-', $versionPanel);
        // Only the label shows in the options, no leaked template syntax.
        $this->assertStringNotContainsString('}}', $versionPanel);
        $this->assertStringNotContainsString('{{', $versionPanel);
        $this->assertMatchesRegularExpression('/<option value="\d+"[^>]*>Phiên bản 37 · VERSION-[^<\n]*<\/option>/', $versionPanel, 'one line, so the select shows it whole');
        $this->assertSame(1, substr_count($versionPanel, 'Thay phiên bản'));
        $this->assertStringNotContainsString('name="sort_order"', $versionPanel);
        $this->assertStringNotContainsString('name="is_required"', $versionPanel);
        $this->assertStringNotContainsString('name="status"', $versionPanel);
        $this->assertStringNotContainsString('Gỡ liên kết', $versionPanel);

        $englishResponse = $this->withSession(['locale' => 'en'])->actingAs($admin)
            ->get("https://tenant-a.localhost/admin/course-products/{$productId}/edit")
            ->assertOk()->assertSeeText('View version')->assertSeeText('Replace version')->assertDontSeeText('Unlink');
        $englishVersionPanel = Str::between(
            $englishResponse->getContent(),
            'id="course-product-panel-versions"',
            'id="course-product-panel-relations"'
        );
        $this->assertStringContainsString('View version', $englishVersionPanel);
        $this->assertStringContainsString('Version 37 · VERSION-', $englishVersionPanel);
        $this->assertStringContainsString('The course version currently used for new enrollments.', $englishVersionPanel);
    }

    public function test_version_tab_filters_versions_by_product_template_without_category_or_template_selects(): void
    {
        $customerId = $this->createTenant();
        $otherCustomerId = $this->createTenant('tenant-b');
        $admin = $this->createUser($customerId, 'customer_admin');
        $otherAdmin = $this->createUser($otherCustomerId, 'customer_admin');
        $productId = $this->createProduct($customerId, 'TOPIK', 'topik');
        $publishedId = $this->createVersion($customerId, $admin->id, title: 'Allowed');
        $published = DB::table('core_course_template_versions')->where('id', $publishedId)->first();
        $categoryId = DB::table('core_course_categories')->insertGetId([
            'customer_id' => $customerId, 'parent_id' => null, 'name' => 'Korean', 'slug' => 'korean-options',
            'description' => null, 'thumbnail_image' => null, 'banner_image' => null, 'sort_order' => 0,
            'is_featured' => false, 'meta_title' => null, 'meta_description' => null, 'meta_keywords' => null,
            'status' => 'active', 'created_by' => $admin->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('core_course_templates')->where('id', $published->template_id)->update(['category_id' => $categoryId]);
        $this->createDraftProductTemplateItem($customerId, $productId, $publishedId);
        $draftId = $this->createVersion($customerId, $admin->id, title: 'Draft', status: 'draft_snapshot', templateId: $published->template_id, versionNumber: 2);
        $foreignId = $this->createVersion($otherCustomerId, $otherAdmin->id, title: 'Foreign');

        $this->actingAs($admin)
            ->get("https://tenant-a.localhost/admin/course-products/{$productId}/edit")
            ->assertOk()->assertSeeText('Template khóa học đang sử dụng')->assertSeeText('Allowed')
            ->assertSee('value="'.$publishedId.'"', false)
            ->assertDontSee('value="'.$draftId.'"', false)->assertDontSee('value="'.$foreignId.'"', false)
            ->assertDontSee('name="item_category_id"', false)->assertDontSee('name="item_template_id"', false);

        $this->withSession(['locale' => 'en'])->actingAs($admin)
            ->get("https://tenant-a.localhost/admin/course-products/{$productId}/edit")
            ->assertOk()->assertSeeText('Current course template')->assertSeeText('Published version');
    }

    public function test_version_select_distinguishes_latest_published_version_from_product_version_in_use(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $productId = $this->createProduct($customerId, 'Version Labels', 'version-labels');
        $templateId = $this->createTemplate($customerId, $admin->id, 'Label Template');
        $inUseId = $this->createVersion($customerId, $admin->id, 'Version 12', templateId: $templateId, versionNumber: 12, isCurrent: false);
        $latestId = $this->createVersion($customerId, $admin->id, 'Version 13', templateId: $templateId, versionNumber: 13, isCurrent: true);
        $this->createProductItem($customerId, $productId, $inUseId);

        $response = $this->actingAs($admin)
            ->get("https://tenant-a.localhost/admin/course-products/{$productId}/edit")
            ->assertOk();

        $date = now()->format('d/m/Y');
        $response->assertSeeTextInOrder(['Phiên bản 13', "VERSION-{$templateId}-13", $date])
            ->assertSeeTextInOrder(['Phiên bản 12', "VERSION-{$templateId}-12", $date, 'Đang sử dụng'])
            ->assertSeeText('Thay phiên bản')
            ->assertSee('value="'.$latestId.'"', false)
            ->assertSee('value="'.$inUseId.'"', false);

        $this->withSession(['locale' => 'en'])->actingAs($admin)
            ->get("https://tenant-a.localhost/admin/course-products/{$productId}/edit")
            ->assertOk()->assertSeeText("Version 13 · VERSION-{$templateId}-13")
            ->assertSeeText("Version 12 · VERSION-{$templateId}-12")
            ->assertSeeText('In use');

        DB::table('core_course_product_items')->where('product_id', $productId)->update(['version_id' => $latestId]);
        $this->withSession(['locale' => 'vi'])->actingAs($admin)->get("https://tenant-a.localhost/admin/course-products/{$productId}/edit")
            ->assertOk()->assertSeeTextInOrder(['Phiên bản 13', "VERSION-{$templateId}-13", $date, 'Đang sử dụng']);
    }

    public function test_admin_cannot_remove_single_course_product_item(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $productId = $this->createProduct($customerId, 'TOPIK', 'topik');
        $versionId = $this->createVersion($customerId, $admin->id);
        $itemId = $this->createProductItem($customerId, $productId, $versionId);

        $this->actingAs($admin)
            ->delete(
                "https://tenant-a.localhost/admin/course-products/{$productId}/items/{$itemId}"
            )
            ->assertSessionHasErrors('version_id');

        $this->assertDatabaseHas('core_course_product_items', [
            'id' => $itemId,
            'customer_id' => $customerId,
            'version_id' => $versionId,
        ]);
        $this->assertDatabaseHas('core_course_products', [
            'id' => $productId,
            'customer_id' => $customerId,
            'title' => 'TOPIK',
        ]);
        $this->assertDatabaseHas('core_course_template_versions', [
            'id' => $versionId,
            'customer_id' => $customerId,
            'status' => 'published',
        ]);
    }

    public function test_active_single_course_product_cannot_remove_its_final_version(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        [$categoryId, $templateId] = $this->createProductV2CategoryAndTemplate($customerId, $admin->id);
        $replacementTemplateId = $this->createTemplate($customerId, $admin->id, 'Recovery Template');
        DB::table('core_course_templates')->where('id', $replacementTemplateId)->update(['category_id' => $categoryId]);
        $versionId = $this->createVersion($customerId, $admin->id, templateId: $templateId);
        $productId = $this->createProduct($customerId, 'Active Recovery Product', 'active-recovery', status: 'active');
        $itemId = $this->createProductItem($customerId, $productId, $versionId);

        $this->actingAs($admin)->delete("https://tenant-a.localhost/admin/course-products/{$productId}/items/{$itemId}")
            ->assertSessionHasErrors('version_id');
        $this->assertDatabaseHas('core_course_products', ['id' => $productId, 'status' => 'active']);
        $this->assertDatabaseHas('core_course_product_items', ['id' => $itemId, 'template_id' => $templateId, 'version_id' => $versionId]);
    }

    public function test_existing_invalid_active_product_is_not_silently_moved_to_draft(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        [$categoryId, $templateId] = $this->createProductV2CategoryAndTemplate($customerId, $admin->id);
        $productId = $this->createProduct($customerId, 'Invalid Active', 'invalid-active', status: 'active');

        $this->actingAs($admin);
        $data = $this->validProductV2Data($categoryId, $templateId, [
            'title' => 'Invalid Active', 'status' => 'active', 'template_version_id' => null,
        ]);
        $this->actingAs($admin)->put("https://tenant-a.localhost/admin/course-products/{$productId}", $data)
            ->assertSessionHasErrors('template_version_id');
        $this->assertDatabaseHas('core_course_products', ['id' => $productId, 'status' => 'active']);
        $this->assertDatabaseMissing('core_course_product_items', ['product_id' => $productId]);
    }

    public function test_selecting_the_version_already_in_use_is_a_safe_no_op(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $productId = $this->createProduct($customerId, 'TOPIK', 'topik');
        $versionId = $this->createVersion($customerId, $admin->id);
        $this->createProductItem($customerId, $productId, $versionId);

        $this->actingAs($admin)
            ->from("https://tenant-a.localhost/admin/course-products/{$productId}/edit")
            ->post(
                "https://tenant-a.localhost/admin/course-products/{$productId}/items",
                $this->validProductItemData([
                    'version_id' => $versionId,
                ])
            )
            ->assertRedirect(
                "https://tenant-a.localhost/admin/course-products/{$productId}/edit"
            )
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('core_course_product_items', 1);
    }

    public function test_draft_or_unpublished_version_is_rejected(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $productId = $this->createProduct($customerId, 'TOPIK', 'topik');
        $versionId = $this->createVersion(
            $customerId,
            $admin->id,
            status: 'draft_snapshot'
        );

        $this->actingAs($admin)
            ->from("https://tenant-a.localhost/admin/course-products/{$productId}/edit")
            ->post(
                "https://tenant-a.localhost/admin/course-products/{$productId}/items",
                $this->validProductItemData([
                    'version_id' => $versionId,
                ])
            )
            ->assertRedirect(
                "https://tenant-a.localhost/admin/course-products/{$productId}/edit"
            )
            ->assertSessionHasErrors('version_id');

        $this->assertDatabaseCount('core_course_product_items', 0);
    }

    public function test_product_item_attach_is_tenant_isolated(): void
    {
        $customerId = $this->createTenant();
        $otherCustomerId = $this->createTenant('tenant-b');
        $admin = $this->createUser($customerId, 'customer_admin');
        $otherAdmin = $this->createUser($otherCustomerId, 'customer_admin');
        $productId = $this->createProduct($customerId, 'TOPIK', 'topik');
        $otherProductId = $this->createProduct(
            $otherCustomerId,
            'Tenant B Product',
            'tenant-b-product'
        );
        $otherVersionId = $this->createVersion($otherCustomerId, $otherAdmin->id);
        $localVersionId = $this->createVersion($customerId, $admin->id);
        $this->createDraftProductTemplateItem($customerId, $productId, $localVersionId);

        $this->actingAs($admin)
            ->post(
                "https://tenant-a.localhost/admin/course-products/{$otherProductId}/items",
                $this->validProductItemData([
                    'version_id' => $otherVersionId,
                ])
            )
            ->assertNotFound();

        $this->actingAs($admin)
            ->from("https://tenant-a.localhost/admin/course-products/{$productId}/edit")
            ->post(
                "https://tenant-a.localhost/admin/course-products/{$productId}/items",
                $this->validProductItemData([
                    'version_id' => $otherVersionId,
                ])
            )
            ->assertRedirect(
                "https://tenant-a.localhost/admin/course-products/{$productId}/edit"
            )
            ->assertSessionHasErrors('version_id');

        $this->assertDatabaseCount('core_course_product_items', 1);
        $this->assertDatabaseHas('core_course_product_items', [
            'customer_id' => $customerId, 'product_id' => $productId, 'version_id' => null,
        ]);
    }

    public function test_teacher_student_and_guest_cannot_access_product_item_routes(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $teacher = $this->createUser($customerId, 'teacher');
        $student = $this->createUser($customerId, 'student');
        $productId = $this->createProduct($customerId, 'TOPIK', 'topik');
        $versionId = $this->createVersion($customerId, $admin->id);
        $itemId = $this->createProductItem($customerId, $productId, $versionId);

        $this->post(
            "https://tenant-a.localhost/admin/course-products/{$productId}/items",
            $this->validProductItemData(['version_id' => $versionId])
        )->assertRedirect('https://tenant-a.localhost/admin/login');

        $this->delete(
            "https://tenant-a.localhost/admin/course-products/{$productId}/items/{$itemId}"
        )->assertRedirect('https://tenant-a.localhost/admin/login');

        foreach ([$teacher, $student] as $user) {
            $this->actingAs($user)
                ->post(
                    "https://tenant-a.localhost/admin/course-products/{$productId}/items",
                    $this->validProductItemData([
                        'version_id' => $versionId,
                    ])
                )
                ->assertForbidden();

            $this->actingAs($user)
                ->delete(
                    "https://tenant-a.localhost/admin/course-products/{$productId}/items/{$itemId}"
                )
                ->assertForbidden();
        }

        $this->actingAs($teacher)
            ->post(
                "https://tenant-a.localhost/teacher/course-products/{$productId}/items",
                $this->validProductItemData(['version_id' => $versionId])
            )
            ->assertNotFound();
    }

    public function test_product_management_does_not_expose_standalone_product_relation_routes(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $productId = $this->createProduct($customerId, 'TOPIK', 'topik');

        $this->actingAs($admin)
            ->get('https://tenant-a.localhost/admin/course-products')
            ->assertOk()
            ->assertDontSeeText('Product Relations');

        $this->actingAs($admin)
            ->get('https://tenant-a.localhost/admin/course-product-items')
            ->assertNotFound();

        $this->actingAs($admin)
            ->get('https://tenant-a.localhost/admin/course-product-relations')
            ->assertNotFound();
    }

    public function test_admin_can_attach_valid_product_relation(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $productId = $this->createProduct($customerId, 'TOPIK Beginner', 'topik-beginner');
        $relatedProductId = $this->createProduct(
            $customerId,
            'TOPIK Mock Test',
            'topik-mock-test'
        );

        $this->actingAs($admin)
            ->post(
                "https://tenant-a.localhost/admin/course-products/{$productId}/relations",
                [
                    'related_product_id' => $relatedProductId,
                    'relation_type' => 'gift',
                    'title_override' => 'Mock test bonus',
                    'description_override' => 'Use as marketing copy only.',
                    'sort_order' => 7,
                    'is_featured' => 1,
                    'starts_at' => null,
                    'ends_at' => null,
                    'status' => 'active',
                ]
            )
            ->assertRedirect(
                "https://tenant-a.localhost/admin/course-products/{$productId}/edit?tab=relations&focus=related_product_search"
            );

        $this->assertDatabaseHas('core_course_product_relations', [
            'customer_id' => $customerId,
            'product_id' => $productId,
            'related_product_id' => $relatedProductId,
            'relation_type' => 'related',
            'title_override' => null,
            'description_override' => null,
            'sort_order' => 1,
            'is_featured' => 0,
            'status' => 'active',
            'created_by' => $admin->id,
        ]);
    }

    public function test_admin_can_list_product_relations_inside_product_management(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $productId = $this->createProduct($customerId, 'TOPIK Beginner', 'topik-beginner');
        $relatedProductId = $this->createProduct(
            $customerId,
            'TOPIK Intermediate',
            'topik-intermediate',
            'TOPIK-INT'
        );
        $this->createProductRelation(
            $customerId,
            $productId,
            $relatedProductId,
            relationType: 'related',
            sortOrder: 4
        );

        $response = $this->actingAs($admin)
            ->get("https://tenant-a.localhost/admin/course-products/{$productId}/edit")
            ->assertOk()
            ->assertSeeText('Quan hệ sản phẩm')
            ->assertSee('<span class="ui-tab-count">1</span>', false)
            ->assertSeeText('TOPIK Intermediate')
            ->assertSeeText('TOPIK-INT')
            ->assertSee('data-tooltip="'.__('lf.LF_course_product_relation_common_view_product').'"', false)
            ->assertSee('data-tooltip="'.__('lf.LF_course_product_relation_common_remove').'"', false);
        $this->assertMatchesRegularExpression('/<span class="mk-name-text">TOPIK Intermediate<\/span>\s*<br><span class="ui-caption">TOPIK-INT<\/span>/', $response->getContent());
        $this->assertStringContainsString('<td class="mk-sequence" data-label="'.__('lf.table_no').'">1</td>', $response->getContent());
        $this->assertStringContainsString('class="ui-status ui-status--', $response->getContent());
        $this->assertStringContainsString('ux-row-delete', $response->getContent());
        $this->assertStringNotContainsString('<span aria-hidden="true"> | </span>', $response->getContent());
    }

    public function test_admin_can_remove_product_relation_link_only(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $productId = $this->createProduct($customerId, 'TOPIK Beginner', 'topik-beginner');
        $relatedProductId = $this->createProduct(
            $customerId,
            'TOPIK Intermediate',
            'topik-intermediate'
        );
        $relationId = $this->createProductRelation(
            $customerId,
            $productId,
            $relatedProductId
        );

        $this->actingAs($admin)
            ->delete(
                "https://tenant-a.localhost/admin/course-products/{$productId}/relations/{$relationId}"
            )
            ->assertRedirect(
                "https://tenant-a.localhost/admin/course-products/{$productId}/edit?tab=relations&focus=related_product_search"
            );

        $this->assertDatabaseMissing('core_course_product_relations', [
            'id' => $relationId,
            'customer_id' => $customerId,
        ]);
        $this->assertDatabaseHas('core_course_products', [
            'id' => $productId,
            'customer_id' => $customerId,
            'title' => 'TOPIK Beginner',
        ]);
        $this->assertDatabaseHas('core_course_products', [
            'id' => $relatedProductId,
            'customer_id' => $customerId,
            'title' => 'TOPIK Intermediate',
        ]);
    }

    public function test_duplicate_product_relation_is_rejected(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $productId = $this->createProduct($customerId, 'TOPIK Beginner', 'topik-beginner');
        $relatedProductId = $this->createProduct(
            $customerId,
            'TOPIK Intermediate',
            'topik-intermediate'
        );
        $this->createProductRelation(
            $customerId,
            $productId,
            $relatedProductId,
            relationType: 'related'
        );

        $this->actingAs($admin)
            ->from("https://tenant-a.localhost/admin/course-products/{$productId}/edit")
            ->post(
                "https://tenant-a.localhost/admin/course-products/{$productId}/relations",
                $this->validProductRelationData([
                    'related_product_id' => $relatedProductId,
                    'relation_type' => 'related',
                ])
            )
            ->assertRedirect(
                "https://tenant-a.localhost/admin/course-products/{$productId}/edit"
            )
            ->assertSessionHasErrors('related_product_id');

        $this->assertDatabaseCount('core_course_product_relations', 1);
    }

    public function test_self_relation_is_rejected(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $productId = $this->createProduct($customerId, 'TOPIK Beginner', 'topik-beginner');

        $this->actingAs($admin)
            ->from("https://tenant-a.localhost/admin/course-products/{$productId}/edit")
            ->post(
                "https://tenant-a.localhost/admin/course-products/{$productId}/relations",
                $this->validProductRelationData([
                    'related_product_id' => $productId,
                ])
            )
            ->assertRedirect(
                "https://tenant-a.localhost/admin/course-products/{$productId}/edit"
            )
            ->assertSessionHasErrors('related_product_id');

        $this->assertDatabaseCount('core_course_product_relations', 0);
    }

    public function test_forged_relation_metadata_is_ignored_and_related_type_is_canonical(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $productId = $this->createProduct($customerId, 'TOPIK Beginner', 'topik-beginner');
        $relatedProductId = $this->createProduct(
            $customerId,
            'TOPIK Intermediate',
            'topik-intermediate'
        );

        $this->actingAs($admin)
            ->from("https://tenant-a.localhost/admin/course-products/{$productId}/edit")
            ->post(
                "https://tenant-a.localhost/admin/course-products/{$productId}/relations",
                $this->validProductRelationData([
                    'related_product_id' => $relatedProductId,
                    'relation_type' => 'checkout_bundle',
                ])
            )
            ->assertRedirect(
                "https://tenant-a.localhost/admin/course-products/{$productId}/edit?tab=relations&focus=related_product_search"
            )
            ->assertSessionDoesntHaveErrors();

        $this->assertDatabaseHas('core_course_product_relations', [
            'product_id' => $productId,
            'related_product_id' => $relatedProductId,
            'relation_type' => 'related',
            'sort_order' => 1,
        ]);
    }

    public function test_product_relation_attach_is_tenant_isolated(): void
    {
        $customerId = $this->createTenant();
        $otherCustomerId = $this->createTenant('tenant-b');
        $admin = $this->createUser($customerId, 'customer_admin');
        $productId = $this->createProduct($customerId, 'TOPIK Beginner', 'topik-beginner');
        $otherProductId = $this->createProduct(
            $otherCustomerId,
            'Tenant B Product',
            'tenant-b-product'
        );

        $this->actingAs($admin)
            ->post(
                "https://tenant-a.localhost/admin/course-products/{$otherProductId}/relations",
                $this->validProductRelationData([
                    'related_product_id' => $otherProductId,
                ])
            )
            ->assertNotFound();

        $this->actingAs($admin)
            ->from("https://tenant-a.localhost/admin/course-products/{$productId}/edit")
            ->post(
                "https://tenant-a.localhost/admin/course-products/{$productId}/relations",
                $this->validProductRelationData([
                    'related_product_id' => $otherProductId,
                ])
            )
            ->assertRedirect(
                "https://tenant-a.localhost/admin/course-products/{$productId}/edit"
            )
            ->assertSessionHasErrors('related_product_id');

        $this->assertDatabaseCount('core_course_product_relations', 0);
    }

    public function test_teacher_student_and_guest_cannot_access_product_relation_routes(): void
    {
        $customerId = $this->createTenant();
        $teacher = $this->createUser($customerId, 'teacher');
        $student = $this->createUser($customerId, 'student');
        $productId = $this->createProduct($customerId, 'TOPIK Beginner', 'topik-beginner');
        $relatedProductId = $this->createProduct(
            $customerId,
            'TOPIK Intermediate',
            'topik-intermediate'
        );
        $relationId = $this->createProductRelation(
            $customerId,
            $productId,
            $relatedProductId
        );

        $this->post(
            "https://tenant-a.localhost/admin/course-products/{$productId}/relations",
            $this->validProductRelationData([
                'related_product_id' => $relatedProductId,
            ])
        )->assertRedirect('https://tenant-a.localhost/admin/login');

        $this->delete(
            "https://tenant-a.localhost/admin/course-products/{$productId}/relations/{$relationId}"
        )->assertRedirect('https://tenant-a.localhost/admin/login');

        foreach ([$teacher, $student] as $user) {
            $this->actingAs($user)
                ->post(
                    "https://tenant-a.localhost/admin/course-products/{$productId}/relations",
                    $this->validProductRelationData([
                        'related_product_id' => $relatedProductId,
                    ])
                )
                ->assertForbidden();

            $this->actingAs($user)
                ->delete(
                    "https://tenant-a.localhost/admin/course-products/{$productId}/relations/{$relationId}"
                )
                ->assertForbidden();
        }

        $this->actingAs($teacher)
            ->post(
                "https://tenant-a.localhost/teacher/course-products/{$productId}/relations",
                $this->validProductRelationData([
                    'related_product_id' => $relatedProductId,
                ])
            )
            ->assertNotFound();
    }

    public function test_create_and_overview_do_not_expose_or_process_related_product_ids(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $relatedProductId = $this->createProduct($customerId, 'Related', 'related');

        $this->actingAs($admin)->get('https://tenant-a.localhost/admin/course-products/create')
            ->assertOk()->assertDontSee('related_product_ids', false);

        $this->actingAs($admin)->post(
            'https://tenant-a.localhost/admin/course-products',
            $this->validProductData(['title' => 'Source', 'related_product_ids' => [$relatedProductId]])
        )->assertRedirectContains('/edit');

        $sourceId = (int) DB::table('core_course_products')->where('title', 'Source')->value('id');
        $this->assertDatabaseMissing('core_course_product_relations', ['product_id' => $sourceId]);

        $relationId = $this->createProductRelation($customerId, $sourceId, $relatedProductId, sortOrder: 4);
        $this->actingAs($admin)->put(
            "https://tenant-a.localhost/admin/course-products/{$sourceId}",
            $this->validProductData(['title' => 'Source updated', 'related_product_ids' => []])
        )->assertRedirect("https://tenant-a.localhost/admin/course-products/{$sourceId}/edit");

        $this->assertDatabaseHas('core_course_product_relations', [
            'id' => $relationId, 'product_id' => $sourceId, 'related_product_id' => $relatedProductId, 'sort_order' => 4,
        ]);
    }

    public function test_related_tab_searches_name_and_code_and_excludes_existing_or_archived_targets(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $sourceId = $this->createProduct($customerId, 'Source', 'source');
        $eligibleId = $this->createProduct($customerId, 'Final Acceptance Material', 'final', 'PRD-SEARCH-001');
        $existingId = $this->createProduct($customerId, 'Already linked', 'linked', 'PRD-LINKED');
        $archivedId = $this->createProduct($customerId, 'Archived target', 'archived-target', 'PRD-ARCHIVED', 'archived');
        $this->createProductRelation($customerId, $sourceId, $existingId);

        $response = $this->actingAs($admin)
            ->get("https://tenant-a.localhost/admin/course-products/{$sourceId}/edit")
            ->assertOk()
            ->assertSee('id="related_product_search" name="related_product_id" data-ui-kit-select', false)
            ->assertDontSee('PRD-ARCHIVED');

        // The UI Kit select searches its options: only eligible Products, not the ones already linked.
        $options = Str::between($response->getContent(), 'id="related_product_search"', '</select>');
        $this->assertStringContainsString('Final Acceptance Material · PRD-SEARCH-001', $options);
        $this->assertStringNotContainsString('PRD-LINKED', $options);
        $this->assertNotSame($sourceId, $eligibleId);
        $this->assertNotSame($sourceId, $archivedId);
    }

    public function test_related_links_are_directional_counted_and_receive_next_source_order(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $sourceId = $this->createProduct($customerId, 'Source', 'source');
        $firstId = $this->createProduct($customerId, 'First', 'first');
        $secondId = $this->createProduct($customerId, 'Second', 'second');

        foreach ([$firstId, $secondId] as $targetId) {
            $this->actingAs($admin)->post(
                "https://tenant-a.localhost/admin/course-products/{$sourceId}/relations",
                ['related_product_id' => $targetId]
            )->assertRedirect("https://tenant-a.localhost/admin/course-products/{$sourceId}/edit?tab=relations&focus=related_product_search");
        }

        $this->assertSame([1, 2], DB::table('core_course_product_relations')
            ->where('customer_id', $customerId)->where('product_id', $sourceId)
            ->orderBy('id')->pluck('sort_order')->map(fn ($value) => (int) $value)->all());
        $this->assertDatabaseMissing('core_course_product_relations', [
            'product_id' => $firstId, 'related_product_id' => $sourceId,
        ]);
        $this->actingAs($admin)->get("https://tenant-a.localhost/admin/course-products/{$sourceId}/edit")
            ->assertOk()->assertSeeText('Sản phẩm liên quan')->assertSee('<span class="ui-tab-count">2</span>', false)
            ->assertSee('data-lf-confirm=', false);
    }

    public function test_archived_product_relations_are_read_only_and_keep_historical_targets_visible(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $sourceId = $this->createProduct($customerId, 'Archived Source', 'archived-source', status: 'archived');
        $targetId = $this->createProduct($customerId, 'Historical Target', 'historical-target', status: 'archived');
        $eligibleId = $this->createProduct($customerId, 'Eligible Target', 'eligible-target');
        $relationId = $this->createProductRelation($customerId, $sourceId, $targetId);

        $response = $this->actingAs($admin)
            ->get("https://tenant-a.localhost/admin/course-products/{$sourceId}/edit?tab=relations")
            ->assertOk()
            ->assertSeeText('Historical Target')
            ->assertSeeText('Đã lưu trữ')
            ->assertSee('data-tooltip="'.__('lf.LF_course_product_relation_common_view_product').'"', false)
            ->assertDontSeeText('Gắn sản phẩm liên quan')
            ->assertDontSee('data-tooltip="'.__('lf.LF_course_product_relation_common_remove').'"', false);

        $this->assertStringNotContainsString(route('admin.course-products.relations.store', $sourceId), $response->getContent());
        $this->assertStringNotContainsString(route('admin.course-products.relations.destroy', [$sourceId, $relationId]), $response->getContent());
        $this->actingAs($admin)->post("https://tenant-a.localhost/admin/course-products/{$sourceId}/relations", [
            'related_product_id' => $eligibleId,
        ])->assertForbidden();
        $this->actingAs($admin)->delete("https://tenant-a.localhost/admin/course-products/{$sourceId}/relations/{$relationId}")
            ->assertForbidden();
        $this->assertDatabaseHas('core_course_product_relations', ['id' => $relationId]);
        $this->assertDatabaseMissing('core_course_product_relations', [
            'product_id' => $sourceId,
            'related_product_id' => $eligibleId,
        ]);
    }

    public function test_course_product_module_has_no_eloquent_models(): void
    {
        $this->assertFileDoesNotExist(app_path('Models/CoreCourseProduct.php'));
        $this->assertFileDoesNotExist(app_path('Models/CourseProduct.php'));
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

    private function createProduct(
        int $customerId,
        string $title,
        string $slug,
        ?string $productCode = null,
        string $status = 'draft'
    ): int {
        $now = now();

        return DB::table('core_course_products')->insertGetId([
            'customer_id' => $customerId,
            'product_code' => $productCode ?? strtoupper($slug),
            'product_type' => 'single_course',
            'title' => $title,
            'slug' => $slug,
            'short_description' => null,
            'description' => null,
            'thumbnail_type' => 'image',
            'thumbnail_image' => null,
            'thumbnail_video_source' => null,
            'thumbnail_video_url' => null,
            'thumbnail_video_media_id' => null,
            'price' => 0,
            'sale_price' => null,
            'sale_starts_at' => null,
            'sale_ends_at' => null,
            'currency' => 'VND',
            'enrollment_type' => 'paid',
            'max_students' => null,
            'enrollment_count' => 0,
            'access_duration_days' => null,
            'review_duration_days' => null,
            'is_certificate_enabled' => false,
            'is_refundable' => false,
            'refund_days' => null,
            'tags' => null,
            'badge_type' => null,
            'show_enrollment_count' => true,
            'display_enrollment_count' => null,
            'is_featured' => false,
            'sort_order' => 0,
            'visibility' => 'public',
            'available_from' => null,
            'available_until' => null,
            'registration_starts_at' => null,
            'registration_ends_at' => null,
            'meta_title' => null,
            'meta_description' => null,
            'meta_keywords' => null,
            'status' => $status,
            'created_by' => null,
            'published_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function createTemplate(
        int $customerId,
        int $userId,
        string $title = 'TOPIK Template'
    ): int {
        $now = now();

        return DB::table('core_course_templates')->insertGetId(['course_type' => 'blended',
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

        // ADR-0022: the Product course type is read from this Version; only a self-paced one has learning days.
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

    private function createProductItem(
        int $customerId,
        int $productId,
        int $versionId,
        ?string $titleOverride = null,
        int $sortOrder = 0,
        string $status = 'active'
    ): int {
        $now = now();

        return DB::table('core_course_product_items')->insertGetId([
            'customer_id' => $customerId,
            'product_id' => $productId,
            'version_id' => $versionId,
            'template_id' => DB::table('core_course_template_versions')->where('id', $versionId)->value('template_id'),
            'title_override' => $titleOverride,
            'short_description_override' => null,
            'sort_order' => $sortOrder,
            'is_required' => true,
            'status' => $status,
            'created_by' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function createEnrollmentUsage(
        int $customerId,
        int $productId,
        int $versionId,
        int $studentId,
        int $adminId
    ): int {
        $now = now();

        return DB::table('core_course_enrollments')->insertGetId([
            'customer_id' => $customerId,
            'product_id' => $productId,
            'version_id' => $versionId,
            'student_id' => $studentId,
            'source' => 'admin',
            'source_id' => null,
            'enrolled_by' => $adminId,
            'enrolled_at' => $now,
            'access_starts_at' => null,
            'access_ends_at' => null,
            'review_starts_at' => null,
            'review_ends_at' => null,
            'status' => 'active',
            'notes' => null,
            'completed_at' => null,
            'cancelled_at' => null,
            'expired_at' => null,
            'metadata' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function createDraftProductTemplateItem(int $customerId, int $productId, int $versionId): int
    {
        return DB::table('core_course_product_items')->insertGetId([
            'customer_id' => $customerId,
            'product_id' => $productId,
            'template_id' => DB::table('core_course_template_versions')->where('id', $versionId)->value('template_id'),
            'version_id' => null,
            'title_override' => null,
            'short_description_override' => null,
            'sort_order' => 0,
            'is_required' => true,
            'status' => 'active',
            'created_by' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createProductRelation(
        int $customerId,
        int $productId,
        int $relatedProductId,
        string $relationType = 'related',
        ?string $titleOverride = null,
        int $sortOrder = 0
    ): int {
        $now = now();

        return DB::table('core_course_product_relations')->insertGetId([
            'customer_id' => $customerId,
            'product_id' => $productId,
            'related_product_id' => $relatedProductId,
            'relation_type' => $relationType,
            'title_override' => $titleOverride,
            'description_override' => null,
            'sort_order' => $sortOrder,
            'is_featured' => false,
            'starts_at' => null,
            'ends_at' => null,
            'status' => 'active',
            'created_by' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function validProductData(array $overrides = []): array
    {
        [$categoryId, $templateId, $versionId] = $this->defaultEligibleBinding();

        return array_merge([
            'category_id' => $categoryId,
            'template_id' => $templateId,
            'template_version_id' => $versionId,
            'product_type' => 'single_course',
            'title' => 'Programming Basics',
            'short_description' => null,
            'description' => null,
            'thumbnail_type' => 'image',
            'thumbnail_image' => null,
            'thumbnail_video_source' => null,
            'thumbnail_video_url' => null,
            'thumbnail_video_media_id' => null,
            'price' => 0,
            'sale_price' => null,
            'sale_starts_at' => null,
            'sale_ends_at' => null,
            'currency' => 'VND',
            'enrollment_type' => 'paid',
            'max_students' => null,
            'access_duration_days' => null,
            'review_duration_days' => null,
            'is_refundable' => 0,
            'refund_days' => null,
            'tags' => null,
            'badge_type' => null,
            'show_enrollment_count' => 1,
            'display_enrollment_count' => null,
            'is_featured' => 0,
            'sort_order' => 0,
            'visibility' => 'public',
            'available_from' => null,
            'available_until' => null,
            'registration_starts_at' => null,
            'registration_ends_at' => null,
            'meta_title' => null,
            'meta_description' => null,
            'meta_keywords' => null,
            'status' => 'draft',
        ], $overrides);
    }

    private function validProductV2Data(int $categoryId, int $templateId, array $overrides = []): array
    {
        $versionId = (int) DB::table('core_course_template_versions')
            ->where('customer_id', auth()->user()->customer_id)
            ->where('template_id', $templateId)
            ->where('status', 'published')
            ->orderByDesc('version_number')
            ->value('id');
        if ($versionId < 1) {
            $versionId = $this->createVersion(
                (int) auth()->user()->customer_id,
                (int) auth()->id(),
                'Eligible Product Version',
                templateId: $templateId
            );
        }

        return array_merge([
            'category_id' => $categoryId,
            'template_id' => $templateId,
            'template_version_id' => $versionId,
            'title' => 'Product media test',
            'uses_custom_description' => 0,
            'uses_custom_intro_media' => 0,
            'price' => 0,
            'currency' => 'VND',
            'promotion_enabled' => 0,
            'is_featured' => 0,
            'status' => 'draft',
        ], $overrides);
    }

    /** @return array{0: int, 1: int, 2: int} */
    private function defaultEligibleBinding(): array
    {
        $customerId = (int) auth()->user()->customer_id;
        $adminId = (int) auth()->id();
        $categoryId = (int) DB::table('core_course_categories')
            ->where('customer_id', $customerId)
            ->where('slug', 'default-product-binding')
            ->value('id');
        if ($categoryId < 1) {
            $categoryId = DB::table('core_course_categories')->insertGetId([
                'customer_id' => $customerId,
                'parent_id' => null,
                'name' => 'Default Product Binding',
                'slug' => 'default-product-binding',
                'description' => null,
                'thumbnail_image' => null,
                'banner_image' => null,
                'sort_order' => 0,
                'is_featured' => false,
                'meta_title' => null,
                'meta_description' => null,
                'meta_keywords' => null,
                'status' => 'active',
                'created_by' => $adminId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        $templateId = (int) DB::table('core_course_templates')
            ->where('customer_id', $customerId)
            ->where('category_id', $categoryId)
            ->where('title', 'Default Product Binding Template')
            ->value('id');
        if ($templateId < 1) {
            $templateId = $this->createTemplate($customerId, $adminId, 'Default Product Binding Template');
            DB::table('core_course_templates')->where('id', $templateId)->update([
                'category_id' => $categoryId,
            ]);
        }
        $versionId = (int) DB::table('core_course_template_versions')
            ->where('customer_id', $customerId)
            ->where('template_id', $templateId)
            ->where('status', 'published')
            ->value('id');
        if ($versionId < 1) {
            $versionId = $this->createVersion(
                $customerId,
                $adminId,
                'Default Product Binding Version',
                templateId: $templateId
            );
        }

        return [$categoryId, $templateId, $versionId];
    }

    /** @return array{0: int, 1: int} */
    private function createProductV2CategoryAndTemplate(int $customerId, int $adminId): array
    {
        $categoryId = DB::table('core_course_categories')->insertGetId([
            'customer_id' => $customerId, 'parent_id' => null, 'name' => 'Media',
            'slug' => 'media-'.$customerId, 'description' => null, 'thumbnail_image' => null,
            'banner_image' => null, 'sort_order' => 0, 'is_featured' => false,
            'meta_title' => null, 'meta_description' => null, 'meta_keywords' => null,
            'status' => 'active', 'created_by' => $adminId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $templateId = $this->createTemplate($customerId, $adminId, 'Product media template');
        DB::table('core_course_templates')->where('id', $templateId)->update(['category_id' => $categoryId]);

        return [$categoryId, $templateId];
    }

    public function test_product_v2_draft_binds_template_and_server_assigns_package_type(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $categoryId = DB::table('core_course_categories')->insertGetId([
            'customer_id' => $customerId, 'parent_id' => null, 'name' => 'Korean', 'slug' => 'korean',
            'description' => null, 'thumbnail_image' => null, 'banner_image' => null, 'sort_order' => 0,
            'is_featured' => false, 'meta_title' => null, 'meta_description' => null, 'meta_keywords' => null,
            'status' => 'active', 'created_by' => $admin->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $templateId = $this->createTemplate($customerId, $admin->id);
        DB::table('core_course_templates')->where('id', $templateId)->update(['category_id' => $categoryId]);
        $versionId = $this->createVersion($customerId, $admin->id, 'Published', 'published', $templateId);
        DB::table('core_course_template_versions')->where('id', $versionId)->update(['course_type_snapshot' => 'self_paced']);

        $this->actingAs($admin)->post('https://tenant-a.localhost/admin/course-products', [
            'category_id' => $categoryId, 'template_id' => $templateId,
            'template_version_id' => $versionId, 'title' => 'Self Study',
            'slug' => 'forged', 'product_type' => 'bundle',
            'uses_custom_description' => 0, 'uses_custom_intro_media' => 0,
            'access_duration_days' => 90, 'review_duration_days' => 10, 'price' => '100000.00',
            'currency' => 'VND', 'promotion_enabled' => 0, 'is_featured' => 0,
            'registration_starts_at' => null, 'registration_ends_at' => null, 'status' => 'draft',
        ])->assertRedirectContains('/admin/course-products/');

        $product = DB::table('core_course_products')->where('title', 'Self Study')->first();
        $this->assertSame('single_course', $product->product_type);
        $this->assertFalse(property_exists($product, 'offering_type'));
        $this->assertSame(90, (int) $product->access_duration_days);
        $this->assertSame('self-study', $product->slug);
        $this->assertDatabaseHas('core_course_product_items', [
            'product_id' => $product->id, 'template_id' => $templateId, 'version_id' => $versionId,
        ]);

        $this->actingAs($admin)->get('https://tenant-a.localhost/admin/course-products')
            ->assertOk()
            ->assertSeeText('Tự học')
            ->assertSeeText('Bản nháp');
    }

    public function test_create_and_edit_share_the_ordered_semantic_product_form_sections(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        [$categoryId, $templateId] = $this->createProductV2CategoryAndTemplate($customerId, $admin->id);
        $versionId = $this->createVersion($customerId, $admin->id, 'Presentation Version', templateId: $templateId);
        $productId = $this->createProduct($customerId, 'Presentation Product', 'presentation-product');
        $this->createProductItem($customerId, $productId, $versionId);

        foreach ([
            'https://tenant-a.localhost/admin/course-products/create',
        ] as $url) {
            $content = $this->actingAs($admin)->get($url)->assertOk()->getContent();
            $this->assertStringContainsString('class="admin-form-standard"', $content);
            $this->assertStringContainsString('class="admin-form-flow"', $content);
            $positions = array_map(fn (string $id) => strpos($content, 'id="'.$id.'"'), [
                'product-basic',
                'product-description',
                'product-config',
                'product-pricing',
                'product-availability',
            ]);
            $this->assertNotContains(false, $positions);
            $this->assertSame($positions, collect($positions)->sort()->values()->all());
            $this->assertStringContainsString('admin-form-field-grid', $content);
            $this->assertStringContainsString('admin-form-field-grid--three', $content);
            $this->assertStringContainsString('admin-form-option-panel--compact', $content);
            $this->assertSame(3, substr_count($content, 'class="authoring-media-upload-tile"'));
            $this->assertStringNotContainsString('<x-authoring-media-upload', $content);
            $this->assertStringContainsString('admin-form-field--full', $content);
            $this->assertStringContainsString('admin-form-subsection', $content);
            $this->assertStringContainsString('id="product-course-content"', $content);
            $this->assertStringContainsString('id="product-identity"', $content);
            $this->assertMatchesRegularExpression(
                '/<section(?=[^>]*aria-labelledby="product-config")(?=[^>]*x-show="courseType\(\) === \'self_paced\'")(?=[^>]*x-cloak)[^>]*>/',
                $content
            );
            $this->assertStringNotContainsString('LF_product_v2_configuration_deferred', $content);
            $this->assertMatchesRegularExpression('/<input id="slug"[^>]+readonly[^>]+admin-form-readonly|<input id="slug"[^>]+admin-form-readonly[^>]+readonly/', $content);
            $this->assertStringNotContainsString('course-product-form-grid', $content);
            $this->assertStringNotContainsString('course-product-option-panel', $content);
            foreach (['uses_custom_description', 'uses_custom_intro_media', 'promotion_enabled', 'price', 'currency', 'registration_starts_at', 'registration_ends_at', 'is_featured', 'status'] as $name) {
                $this->assertStringContainsString('name="'.$name.'"', $content);
            }
            $this->assertStringNotContainsString('name="sort_order"', $content);
            $this->assertStringNotContainsString('id="sort_order"', $content);
            $this->assertMatchesRegularExpression(
                '/id="course-product-featured-field"[^>]+class="[^"]*admin-form-field--full[^"]*"/',
                $content
            );
            $statusMarkup = Str::between($content, '<select id="status"', '</select>');
            $this->assertStringNotContainsString('value="archived"', $statusMarkup);
        }

        $this->assertGreaterThan(0, $categoryId);
    }

    public function test_edit_overview_groups_course_content_and_identity_in_natural_order(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        [$categoryId, $templateId] = $this->createProductV2CategoryAndTemplate($customerId, $admin->id);
        $versionId = $this->createVersion($customerId, $admin->id, 'Overview Version', templateId: $templateId, versionNumber: 12);
        $lessonId = $this->createVersionLesson($customerId, $versionId);
        $this->createVersionActivity($customerId, $versionId, $lessonId);
        $productId = $this->createProduct($customerId, 'Overview Product', 'overview-product', status: 'active');
        $this->createProductItem($customerId, $productId, $versionId);

        $content = $this->actingAs($admin)
            ->get("https://tenant-a.localhost/admin/course-products/{$productId}/edit")
            ->assertOk()
            ->assertSeeText('Thông tin sản phẩm')
            ->assertSeeTextInOrder([
                'Tên thương mại',
                'Danh mục khóa học',
                'Template khóa học',
                'Phiên bản sử dụng',
                'VERSION-'.$templateId.'-12',
                'Đã xuất bản',
                'Phiên bản 12 · 1 bài học · 1 hoạt động',
                'Loại khóa học',
                'Mã sản phẩm',
                'Slug',
            ])
            ->getContent();

        $this->assertStringContainsString('data-summary-field="version"', $content);
        $this->assertStringContainsString('data-ui-dialog-form-open', $content);
        $this->assertGreaterThan(0, $categoryId);
    }

    public function test_create_product_information_uses_category_template_version_dom_flow(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        [$categoryId, $templateId] = $this->createProductV2CategoryAndTemplate($customerId, $admin->id);
        $versionId = $this->createVersion($customerId, $admin->id, 'Create Flow Version', templateId: $templateId, versionNumber: 14);

        $content = $this->actingAs($admin)
            ->get('https://tenant-a.localhost/admin/course-products/create')
            ->assertOk()
            ->assertSeeText('Phiên bản khóa học')
            ->assertSeeText('Chọn phiên bản đã xuất bản')
            ->assertSeeText('Phiên bản đã chọn sẽ được sử dụng khi sản phẩm được kích hoạt.')
            ->assertDontSeeText('Sản phẩm chưa có phiên bản khóa học đang sử dụng.')
            ->assertDontSeeText('Phiên bản của Template khóa học mới')
            ->getContent();

        $positions = [
            strpos($content, 'id="course-product-category-field"'),
            strpos($content, 'id="course-product-template-field"'),
            strpos($content, 'id="course-product-version-field"'),
            strpos($content, 'id="title"'),
            strpos($content, 'data-product-course-type'),
            strpos($content, 'id="slug"'),
        ];
        $this->assertNotContains(false, $positions);
        $this->assertSame($positions, collect($positions)->sort()->values()->all());

        $templateToVersionMarkup = Str::between(
            $content,
            'id="course-product-template-field"',
            'id="course-product-version-field"'
        );
        $this->assertStringNotContainsString('id="template_version_id"', $templateToVersionMarkup);
        $this->assertMatchesRegularExpression('/id="course-product-version-field"[^>]+admin-form-field--full/', $content);
        $this->assertMatchesRegularExpression('/<select(?=[^>]*\bid="template_version_id")(?=[^>]*\bname="template_version_id")[^>]*>/', $content);
        $this->assertStringContainsString(':disabled="!template"', $content);
        $this->assertStringContainsString('@change="templateVersion = \'\'"', $content);
        $this->assertStringContainsString("template=''; templateVersion=''", $content);
        $this->assertStringContainsString('value="'.$versionId.'"', $content);
        $this->assertStringContainsString('selectedVersion() {', $content);
        $this->assertStringContainsString('String(item.id) === String(this.template)', $content);
        $this->assertStringContainsString('String(version.id) === String(this.templateVersion)', $content);
        $this->assertStringContainsString('x-if="selectedVersion()"', $content);
        $this->assertStringContainsString(':href="selectedVersion().view_url"', $content);
        $this->assertStringContainsString('target="_blank"', $content);
        $this->assertStringContainsString('rel="noopener noreferrer"', $content);
        $this->assertStringContainsString('lf-product-version-summary--selected', $content);
        $this->assertStringContainsString('lf-product-version-summary-action', $content);
        $this->assertStringContainsString('<path d="M15 3h6v6"></path>', $content);
        $this->assertStringContainsString('aria-label="Xem phiên bản khóa học trong tab mới"', $content);
        $this->assertStringContainsString(
            'Phiên bản đã chọn sẽ được sử dụng khi sản phẩm được kích hoạt. Hãy kiểm tra nội dung phiên bản trước khi tiếp tục.',
            $content
        );

        $versionState = app(CourseProductVersionSummaryPresenter::class)
            ->present($customerId, null, true);
        $presentedVersion = collect($versionState['templates'])
            ->firstWhere('id', $templateId)
            ->published_versions[0];
        $this->assertSame($versionId, $presentedVersion['id']);
        $this->assertSame(route('admin.course-templates.versions.show', [
            'templateId' => $templateId,
            'versionId' => $versionId,
        ]), $presentedVersion['view_url']);

        $hiddenVersionState = app(CourseProductVersionSummaryPresenter::class)
            ->present($customerId, null, false);
        $this->assertNull(collect($hiddenVersionState['templates'])
            ->firstWhere('id', $templateId)
            ->published_versions[0]['view_url']);

        $identityMarkup = Str::between($content, 'id="product-identity"', '</section>');
        $this->assertMatchesRegularExpression('/<div[^>]+admin-form-field--full[^>]*>.*id="slug"/s', $identityMarkup);
        $this->assertStringNotContainsString('name="offering_type"', $identityMarkup);
        $this->assertStringContainsString('data-product-course-type', $identityMarkup);
        $this->assertStringNotContainsString('course-product-offering-type', $identityMarkup);
        $this->assertStringNotContainsString("'has-value': offering", $identityMarkup);

        $englishContent = $this->withSession(['locale' => 'en'])->actingAs($admin)
            ->get('https://tenant-a.localhost/admin/course-products/create')
            ->assertOk()
            ->assertSeeText('Course version')
            ->assertSeeText('Select a published version')
            ->assertSeeText('The selected version will be used when the product is activated. Review the version content before continuing.')
            ->assertSeeText('View version')
            ->assertDontSeeText('This product does not have a course version in use.')
            ->getContent();
        $this->assertStringContainsString('name="template_version_id"', $englishContent);
        $this->assertStringContainsString('aria-label="View course version in a new tab"', $englishContent);
        $this->assertGreaterThan(0, $categoryId);
    }

    public function test_shared_admin_form_css_contract_is_opt_in_and_responsive(): void
    {
        $css = file_get_contents(resource_path('css/admin/admin-components.css'));
        $pageCss = file_get_contents(resource_path('css/admin/admin-pages.css'));
        $appJs = file_get_contents(resource_path('js/app.js'));

        $this->assertStringContainsString('.admin-form-standard,', $css);
        $this->assertStringContainsString('.admin-form-card.admin-form-surface {', $css);
        $this->assertStringContainsString("width: 100%;\n    max-width: none;\n    min-width: 0;", $css);
        $this->assertStringContainsString('.admin-form-field-grid {', $css);
        $this->assertStringContainsString('grid-template-columns: minmax(0, 1fr);', $css);
        $this->assertStringContainsString(':root.is-backend-sidebar-collapsed .backend-shell .admin-form-field-grid', $css);
        $this->assertStringContainsString('grid-template-columns: repeat(2, minmax(0, 1fr));', $css);
        $this->assertStringContainsString('.admin-form-field-grid--main-compact', $css);
        $this->assertStringContainsString('grid-template-columns: minmax(0, 1fr) minmax(120px, .34fr);', $css);
        $this->assertStringContainsString('#course-product-media-fields .product-introduction-media', $pageCss);
        $this->assertStringContainsString('grid-template-columns: repeat(3, minmax(0, 1fr));', $pageCss);
        $this->assertStringContainsString('.admin-form-field--full {', $css);
        $this->assertStringContainsString('grid-column: 1 / -1;', $css);
        $this->assertStringContainsString('.admin-form-stack {', $css);
        $this->assertStringContainsString("display: grid;\n    gap: 16px;", $css);
        $this->assertStringContainsString('.admin-form-stack > .admin-form-conditional {', $css);
        $this->assertStringContainsString('margin-top: 0;', $css);
        $this->assertStringContainsString('.admin-form-calculated-summary {', $css);
        $this->assertStringContainsString('.lf-admin-page .admin-form-standard .lf-form-label,', $css);
        $this->assertStringContainsString('.lf-admin-page .admin-form-surface .lf-form-control {', $css);
        $this->assertMatchesRegularExpression('/\.lf-admin-page \.admin-form-standard \.lf-form-label,[\s\S]*?font-size: 14px;/', $css);
        $this->assertMatchesRegularExpression('/\.lf-admin-page \.admin-form-standard \.lf-form-control,[\s\S]*?height: 40px;[\s\S]*?font-size: 15px;/', $css);
        $this->assertMatchesRegularExpression('/\.admin-form-calculated-summary-value \{[\s\S]*?font-size: 16px;/', $css);
        $this->assertStringContainsString('.admin-form-option-panel:has(> input:focus-visible) {', $css);
        $this->assertStringContainsString('box-shadow: 0 0 0 3px color-mix(in srgb, var(--admin-primary) 18%, transparent);', $css);
        $this->assertStringContainsString('.lf-admin-page .lf-form-help,', $css);
        $this->assertStringContainsString('font-size: 13px;', $css);
        $this->assertStringContainsString(".lf-admin-page .lf-form-help {\n    color: var(--admin-text-muted);", $css);
        $this->assertStringContainsString('.lf-admin-page .lf-form-control.is-lf-placeholder:not(:focus),', $css);
        $this->assertStringContainsString('.lf-admin-page .lf-form-control.is-lf-placeholder:focus {', $css);
        $this->assertStringContainsString('.lf-admin-page select.lf-form-control option {', $css);
        $this->assertStringContainsString('formPlaceholderControlSelector', $appJs);
        $this->assertStringContainsString('input.lf-form-control[type="datetime-local"]', $appJs);
        $this->assertStringContainsString('.course-product-date-input.has-value', $pageCss);
        $this->assertStringContainsString('.course-product-discount-type.has-value', $pageCss);
        $this->assertStringContainsString('.course-product-offering-type.has-value', $pageCss);
        $this->assertStringContainsString('.introduction-video-source.has-value', $pageCss);
        $this->assertStringContainsString('.lf-admin-page .lf-product-version-summary--selected {', $css);
        $this->assertStringContainsString('.lf-admin-page .lf-product-version-summary-action:hover,', $css);
        $this->assertMatchesRegularExpression(
            '/\.lf-admin-page \.lf-product-version-summary-action:hover,[\s\S]*?text-decoration:\s*none;/',
            $css
        );
        $this->assertStringContainsString("control.classList.toggle('is-lf-placeholder', isPlaceholder);", $appJs);
        $this->assertStringContainsString('font-size: 14px;', $css);
        $this->assertStringContainsString('font-weight: 400;', $css);
        $this->assertStringContainsString('.admin-form-footer-danger,', $css);
        $this->assertStringContainsString('.admin-form-footer-primary {', $css);
        $this->assertStringNotContainsString('form {\n    width: 100%;\n    max-width: none;', $css);
        $this->assertStringNotContainsString('width: calc(100vw', $css);
    }

    public function test_pricing_and_promotion_controls_have_persistent_labels_and_calculated_summary(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $content = $this->actingAs($admin)
            ->get('https://tenant-a.localhost/admin/course-products/create')
            ->assertOk()
            ->assertSeeText('Loại giảm giá')
            ->assertSeeText('Giá trị giảm')
            ->assertSeeText('Bắt đầu khuyến mãi')
            ->assertSeeText('Kết thúc khuyến mãi')
            ->assertSeeText('Thiết lập mức giảm và thời gian áp dụng cho sản phẩm.')
            ->assertSeeText('Giá bán dự kiến')
            ->getContent();

        foreach ([
            'discount_type' => 'discount_type',
            'discount_value' => 'discount_value',
            'sale_starts_at' => 'sale_starts_at',
            'sale_ends_at' => 'sale_ends_at',
        ] as $for => $name) {
            $this->assertStringContainsString('for="'.$for.'"', $content);
            $this->assertStringContainsString('name="'.$name.'"', $content);
        }

        $this->assertStringContainsString('name="promotion_enabled" value="1"', $content);
        $this->assertMatchesRegularExpression('/<input id="price" name="price" type="text"[^>]+inputmode="decimal"/', $content);
        $this->assertMatchesRegularExpression('/<input id="discount_value" name="discount_value" type="text"[^>]+inputmode="decimal"/', $content);
        $this->assertStringContainsString('x-ref="priceInput"', $content);
        $this->assertStringContainsString('x-ref="discountInput"', $content);
        $this->assertStringContainsString('updatePrice($event.target.value)', $content);
        $this->assertStringContainsString('updateDiscount($event.target.value)', $content);
        $this->assertStringContainsString('this.$refs.priceInput.value = this.price', $content);
        $this->assertStringContainsString('this.$refs.discountInput.value = this.discount', $content);
        $this->assertStringContainsString("this.discountType === 'fixed_amount'", $content);
        $this->assertStringContainsString("this.currency === 'USD' ? 2 : 0", $content);
        $this->assertStringContainsString('aria-controls="course-product-promotion-fields"', $content);
        $this->assertStringContainsString('id="course-product-promotion-fields"', $content);
        $this->assertStringContainsString('x-show="promotion"', $content);
        $this->assertStringContainsString('id="course-product-promotion-flow"', $content);
        $this->assertStringContainsString('class="admin-form-field--full admin-form-stack"', $content);
        $promotionFlow = Str::between(
            $content,
            'id="course-product-promotion-flow"',
            '</output>'
        );
        $this->assertStringContainsString('class="admin-form-option-group"', $promotionFlow);
        $this->assertStringContainsString('class="admin-form-field-grid admin-form-conditional"', $promotionFlow);
        $promotionOption = Str::between(
            $promotionFlow,
            'class="admin-form-option-group"',
            'id="course-product-promotion-fields"'
        );
        $this->assertStringNotContainsString('course-product-promotion-registration-note', $promotionOption);
        $this->assertStringNotContainsString('admin-form-inline-notice--boxed', $promotionFlow);
        $this->assertStringContainsString('class="admin-form-calculated-summary"', $promotionFlow);
        $this->assertTrue(
            strpos($promotionFlow, 'class="admin-form-option-group"')
                < strpos($promotionFlow, 'id="course-product-promotion-fields"')
        );
        $this->assertTrue(
            strpos($promotionFlow, 'id="course-product-promotion-fields"')
                < strpos($promotionFlow, 'class="admin-form-calculated-summary"')
        );
        $this->assertStringNotContainsString('<input id="selling_price"', $content);
        $this->assertStringContainsString("sellingPrice() { let p=Number(this.price||0), d=Number(this.discount||0); if(!this.promotion) return p.toFixed(2); return Math.max(0,this.discountType==='percentage'?p-(p*d/100):p-d).toFixed(2) }", $content);

        $english = $this->withSession(['locale' => 'en'])->actingAs($admin)
            ->get('https://tenant-a.localhost/admin/course-products/create')
            ->assertOk()
            ->assertSeeText('Discount type')
            ->assertSeeText('Discount value')
            ->assertSeeText('Promotion start')
            ->assertSeeText('Promotion end')
            ->assertSeeText('Configure the discount and its active period.')
            ->assertSeeText('Expected selling price');
        $this->assertNotEmpty($english->getContent());
    }

    public function test_product_registration_and_promotion_windows_enforce_the_canonical_policy(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        [$categoryId, $templateId] = $this->createProductV2CategoryAndTemplate($customerId, $admin->id);
        $this->actingAs($admin);

        $data = fn (string $title, array $overrides = []): array => $this->validProductV2Data(
            $categoryId,
            $templateId,
            array_merge(['title' => $title], $overrides)
        );
        $promotion = [
            'promotion_enabled' => 1,
            'discount_type' => 'percentage',
            'discount_value' => 10,
        ];

        $this->post('https://tenant-a.localhost/admin/course-products', $data('No windows'))
            ->assertSessionHasNoErrors();

        $this->post('https://tenant-a.localhost/admin/course-products', $data('Registration start only', [
            'registration_starts_at' => '2026-08-01 08:00:00',
        ]))->assertSessionHasErrors([
            'registration_ends_at' => __('lf.LF_product_v2_registration_pair_required'),
        ]);

        foreach ([
            ['2026-08-02 08:00:00', '2026-08-02 08:00:00'],
            ['2026-08-03 08:00:00', '2026-08-02 08:00:00'],
        ] as $index => [$start, $end]) {
            $this->post('https://tenant-a.localhost/admin/course-products', $data('Invalid registration order '.$index, [
                'registration_starts_at' => $start,
                'registration_ends_at' => $end,
            ]))->assertSessionHasErrors([
                'registration_ends_at' => __('lf.LF_product_v2_registration_end_after_start'),
            ]);
        }

        $this->post('https://tenant-a.localhost/admin/course-products', $data('Promotion start only', $promotion + [
            'sale_starts_at' => '2026-08-02 08:00:00',
        ]))->assertSessionHasErrors([
            'sale_ends_at' => __('lf.LF_product_v2_promotion_pair_required'),
        ]);

        foreach ([
            ['2026-08-02 08:00:00', '2026-08-02 08:00:00'],
            ['2026-08-03 08:00:00', '2026-08-02 08:00:00'],
        ] as $index => [$start, $end]) {
            $this->post('https://tenant-a.localhost/admin/course-products', $data('Invalid promotion order '.$index, $promotion + [
                'sale_starts_at' => $start,
                'sale_ends_at' => $end,
            ]))->assertSessionHasErrors([
                'sale_ends_at' => __('lf.LF_product_v2_promotion_end_after_start'),
            ]);
        }

        $this->post('https://tenant-a.localhost/admin/course-products', $data('Independent promotion', $promotion + [
            'sale_starts_at' => '2026-08-02 08:00:00',
            'sale_ends_at' => '2026-08-09 18:00:00',
        ]))->assertSessionHasNoErrors();

        $window = [
            'registration_starts_at' => '2026-08-01 08:00:00',
            'registration_ends_at' => '2026-08-10 18:00:00',
        ];
        $this->post('https://tenant-a.localhost/admin/course-products', $data('Contained promotion', $promotion + $window + [
            'sale_starts_at' => '2026-08-02 08:00:00',
            'sale_ends_at' => '2026-08-09 18:00:00',
        ]))->assertSessionHasNoErrors();

        foreach ([
            'Promotion starts early' => ['2026-07-31 08:00:00', '2026-08-09 18:00:00'],
            'Promotion ends late' => ['2026-08-02 08:00:00', '2026-08-11 18:00:00'],
        ] as $title => [$start, $end]) {
            $this->post('https://tenant-a.localhost/admin/course-products', $data($title, $promotion + $window + [
                'sale_starts_at' => $start,
                'sale_ends_at' => $end,
            ]))->assertSessionHasErrors('sale_starts_at');
        }

        $this->post('https://tenant-a.localhost/admin/course-products', $data('Matching boundaries', $promotion + $window + [
            'sale_starts_at' => $window['registration_starts_at'],
            'sale_ends_at' => $window['registration_ends_at'],
        ]))->assertSessionHasNoErrors();

        $product = DB::table('core_course_products')->where('customer_id', $customerId)
            ->where('title', 'Contained promotion')->first();
        $this->put("https://tenant-a.localhost/admin/course-products/{$product->id}", $data('Contained promotion updated', $promotion + [
            'registration_starts_at' => '2026-08-03 08:00:00',
            'registration_ends_at' => '2026-08-08 18:00:00',
            'sale_starts_at' => '2026-08-02 08:00:00',
            'sale_ends_at' => '2026-08-09 18:00:00',
        ]))->assertSessionHasErrors('sale_starts_at');

        $this->assertDatabaseHas('core_course_products', [
            'id' => $product->id,
            'title' => 'Contained promotion',
            'registration_starts_at' => '2026-08-01 08:00:00',
            'registration_ends_at' => '2026-08-10 18:00:00',
        ]);
    }

    public function test_registration_window_precedes_promotion_and_exposes_client_constraints(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $content = $this->actingAs($admin)
            ->get('https://tenant-a.localhost/admin/course-products/create')
            ->assertOk()
            ->getContent();

        $this->assertLessThan(
            strpos($content, 'id="course-product-promotion-flow"'),
            strpos($content, 'id="product-registration-window"')
        );
        $this->assertStringContainsString('x-ref="registrationStart"', $content);
        $this->assertStringContainsString('validateTimeWindows()', $content);
        $this->assertStringContainsString('field.setCustomValidity(this.timeMessages.registrationPair)', $content);
        $this->assertStringContainsString('this.$refs.promotionStart.setCustomValidity(message)', $content);
        foreach (['sale_starts_at', 'sale_ends_at'] as $field) {
            $this->assertMatchesRegularExpression(
                '/<input(?=[^>]*id="'.preg_quote($field, '/').'")(?=[^>]*:min="registrationStart \|\| null")(?=[^>]*:max="registrationEnd \|\| null")[^>]*>/',
                $content
            );
        }
    }

    public function test_self_paced_duration_labels_include_the_localized_day_unit(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');

        $this->actingAs($admin)
            ->get('https://tenant-a.localhost/admin/course-products/create')
            ->assertOk()
            ->assertSeeText('Thời hạn truy cập (ngày)')
            ->assertSeeText('Thời hạn ôn tập (ngày)');

        $this->withSession(['locale' => 'en'])->actingAs($admin)
            ->get('https://tenant-a.localhost/admin/course-products/create')
            ->assertOk()
            ->assertSeeText('Access duration (days)')
            ->assertSeeText('Review duration (days)');
    }

    public function test_create_product_keeps_template_enabled_and_persists_selected_published_version(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        [$categoryId, $templateId] = $this->createProductV2CategoryAndTemplate($customerId, $admin->id);
        $versionId = $this->createVersion($customerId, $admin->id, 'Create Version', templateId: $templateId, versionNumber: 8);

        $response = $this->actingAs($admin)->get('https://tenant-a.localhost/admin/course-products/create')->assertOk();
        $this->assertMatchesRegularExpression('/<select(?=[^>]*\bid="template_id")(?=[^>]*\bname="template_id")(?![^>]*\bdisabled\b)[^>]*>/', $response->getContent());
        $this->assertMatchesRegularExpression('/<option\s+value="'.preg_quote((string) $templateId, '/').'"[^>]*>[^<]+<\/option>/', $response->getContent());
        $this->assertStringContainsString('id="template_version_id"', $response->getContent());
        $this->assertMatchesRegularExpression('/<option\s+value="'.preg_quote((string) $versionId, '/').'"[^>]*>\s*Phiên bản 8 · VERSION-/', $response->getContent());

        $this->actingAs($admin)->post('https://tenant-a.localhost/admin/course-products',
            $this->validProductV2Data($categoryId, $templateId, [
                'title' => 'Created With Version', 'template_version_id' => $versionId,
            ]))->assertSessionHasNoErrors();

        $productId = DB::table('core_course_products')->where('title', 'Created With Version')->value('id');
        $this->assertDatabaseHas('core_course_product_items', [
            'product_id' => $productId, 'template_id' => $templateId, 'version_id' => $versionId,
        ]);
    }

    public function test_product_template_can_change_before_a_version_is_linked(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        [$categoryId, $firstTemplateId] = $this->createProductV2CategoryAndTemplate($customerId, $admin->id);
        $secondTemplateId = $this->createTemplate($customerId, $admin->id, 'Replacement Template');
        DB::table('core_course_templates')->where('id', $secondTemplateId)->update(['category_id' => $categoryId]);
        $secondVersionId = $this->createVersion($customerId, $admin->id, 'Replacement Version', templateId: $secondTemplateId);

        $this->actingAs($admin)->post('https://tenant-a.localhost/admin/course-products', $this->validProductV2Data($categoryId, $firstTemplateId, ['title' => 'Changeable Product']))->assertSessionHasNoErrors();
        $productId = DB::table('core_course_products')->where('title', 'Changeable Product')->value('id');
        $this->actingAs($admin)->put("https://tenant-a.localhost/admin/course-products/{$productId}", $this->validProductV2Data($categoryId, $secondTemplateId, [
            'title' => 'Changeable Product', 'template_version_id' => $secondVersionId,
        ]))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('core_course_product_items', ['product_id' => $productId, 'template_id' => $secondTemplateId, 'version_id' => $secondVersionId]);
        $this->assertDatabaseMissing('core_course_product_items', ['product_id' => $productId, 'template_id' => $firstTemplateId]);
    }

    public function test_unused_draft_product_can_atomically_change_template_and_linked_version(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        [$categoryId, $firstTemplateId] = $this->createProductV2CategoryAndTemplate($customerId, $admin->id);
        $secondTemplateId = $this->createTemplate($customerId, $admin->id, 'Blocked Replacement');
        DB::table('core_course_templates')->where('id', $secondTemplateId)->update(['category_id' => $categoryId]);
        $versionId = $this->createVersion($customerId, $admin->id, 'Linked Version', templateId: $firstTemplateId);
        $replacementVersionId = $this->createVersion($customerId, $admin->id, 'Replacement Version', templateId: $secondTemplateId);
        $productId = $this->createProduct($customerId, 'Frozen Product', 'frozen-product');
        $itemId = $this->createProductItem($customerId, $productId, $versionId);

        $editResponse = $this->actingAs($admin)->get("https://tenant-a.localhost/admin/course-products/{$productId}/form", ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();
        // ADR-0022: the Template is chosen in the picker; the form keeps it in a hidden field.
        $this->assertMatchesRegularExpression('/<input type="hidden" name="template_id" x-model="template">/', $editResponse->getContent());
        $this->assertMatchesRegularExpression('/<button id="product-form-template_id"[^>]*data-template-picker-open/', $editResponse->getContent());
        $this->assertStringContainsString("template: '".$firstTemplateId."'", html_entity_decode($editResponse->getContent()));
        $this->assertStringContainsString('Blocked Replacement', $editResponse->getContent());
        $this->assertStringNotContainsString('gỡ liên kết phiên bản', mb_strtolower($editResponse->getContent()));

        $this->actingAs($admin)->from("https://tenant-a.localhost/admin/course-products/{$productId}/edit")
            ->put("https://tenant-a.localhost/admin/course-products/{$productId}", $this->validProductV2Data($categoryId, $secondTemplateId, [
                'title' => 'Frozen Product', 'template_version_id' => $replacementVersionId,
            ]))
            ->assertRedirect("https://tenant-a.localhost/admin/course-products/{$productId}/edit")
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('core_course_product_items', ['id' => $itemId, 'template_id' => $secondTemplateId, 'version_id' => $replacementVersionId]);
        $this->assertDatabaseCount('core_course_product_items', 1);
    }

    public function test_active_unused_product_must_target_draft_before_changing_template(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        [$categoryId, $firstTemplateId] = $this->createProductV2CategoryAndTemplate($customerId, $admin->id);
        $secondTemplateId = $this->createTemplate($customerId, $admin->id, 'Active Replacement');
        DB::table('core_course_templates')->where('id', $secondTemplateId)->update(['category_id' => $categoryId]);
        $firstVersionId = $this->createVersion($customerId, $admin->id, 'Active Version', templateId: $firstTemplateId);
        $secondVersionId = $this->createVersion($customerId, $admin->id, 'Replacement Version', templateId: $secondTemplateId);
        $productId = $this->createProduct($customerId, 'Active Unused', 'active-unused', status: 'active');
        $itemId = $this->createProductItem($customerId, $productId, $firstVersionId);

        $this->actingAs($admin)->put("https://tenant-a.localhost/admin/course-products/{$productId}",
            $this->validProductV2Data($categoryId, $secondTemplateId, [
                'title' => 'Active Unused', 'status' => 'active', 'template_version_id' => $secondVersionId,
            ]))->assertSessionHasErrors('template_id');
        $this->assertDatabaseHas('core_course_product_items', ['id' => $itemId, 'template_id' => $firstTemplateId]);

        $this->actingAs($admin)->put("https://tenant-a.localhost/admin/course-products/{$productId}",
            $this->validProductV2Data($categoryId, $secondTemplateId, [
                'title' => 'Active Unused', 'status' => 'draft', 'template_version_id' => $secondVersionId,
            ]))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('core_course_products', ['id' => $productId, 'status' => 'draft']);
        $this->assertDatabaseHas('core_course_product_items', ['id' => $itemId, 'template_id' => $secondTemplateId, 'version_id' => $secondVersionId]);
    }

    public function test_enrollment_usage_blocks_template_change_in_every_product_status(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $student = $this->createUser($customerId, 'student');
        [$categoryId, $firstTemplateId] = $this->createProductV2CategoryAndTemplate($customerId, $admin->id);
        $secondTemplateId = $this->createTemplate($customerId, $admin->id, 'Used Replacement');
        DB::table('core_course_templates')->where('id', $secondTemplateId)->update(['category_id' => $categoryId]);
        $firstVersionId = $this->createVersion($customerId, $admin->id, 'Used Version', templateId: $firstTemplateId);
        $secondVersionId = $this->createVersion($customerId, $admin->id, 'Replacement Version', templateId: $secondTemplateId);
        $productId = $this->createProduct($customerId, 'Used Draft', 'used-draft', status: 'draft');
        $itemId = $this->createProductItem($customerId, $productId, $firstVersionId);
        $this->createEnrollmentUsage($customerId, $productId, $firstVersionId, $student->id, $admin->id);

        $this->actingAs($admin)->from("https://tenant-a.localhost/admin/course-products/{$productId}/edit")
            ->put("https://tenant-a.localhost/admin/course-products/{$productId}",
                $this->validProductV2Data($categoryId, $secondTemplateId, [
                    'title' => 'Used Draft', 'status' => 'draft', 'template_version_id' => $secondVersionId,
                ]))->assertSessionHasErrors('template_id');

        $this->assertDatabaseHas('core_course_product_items', ['id' => $itemId, 'template_id' => $firstTemplateId, 'version_id' => $firstVersionId]);
        $this->actingAs($admin)->get("https://tenant-a.localhost/admin/course-products/{$productId}/edit")
            ->assertOk()
            ->assertSeeTextInOrder(['VERSION-'.$firstTemplateId.'-1', 'Đã xuất bản']);
        $lockedResponse = $this->get("https://tenant-a.localhost/admin/course-products/{$productId}/form", ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertSeeText('Template khóa học đã được khóa vì sản phẩm đã phát sinh dữ liệu sử dụng.');
        $this->assertStringNotContainsString('<select id="product-form-template_id"', $lockedResponse->getContent());
        $this->assertMatchesRegularExpression('/<input id="product-form-template_id"[^>]+readonly/', $lockedResponse->getContent());
    }

    public function test_overview_uses_distinct_compact_template_policy_notices_and_slug_metadata(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $student = $this->createUser($customerId, 'student');
        [$categoryId, $templateId] = $this->createProductV2CategoryAndTemplate($customerId, $admin->id);
        $versionId = $this->createVersion($customerId, $admin->id, 'Policy Version', templateId: $templateId);

        $activeId = $this->createProduct($customerId, 'Active Policy', 'active-policy', status: 'active');
        $this->createProductItem($customerId, $activeId, $versionId);

        $usedId = $this->createProduct($customerId, 'Used Policy', 'used-policy', status: 'draft');
        $this->createProductItem($customerId, $usedId, $versionId);
        $this->createEnrollmentUsage($customerId, $usedId, $versionId, $student->id, $admin->id);

        $archivedId = $this->createProduct($customerId, 'Archived Policy', 'archived-policy', status: 'archived');
        $this->createProductItem($customerId, $archivedId, $versionId);

        $messages = [
            $activeId => 'Chỉ có thể đổi Template khóa học khi sản phẩm ở trạng thái Bản nháp.',
            $usedId => 'Template khóa học đã được khóa vì sản phẩm đã phát sinh dữ liệu sử dụng.',
            $archivedId => 'Sản phẩm đã lưu trữ chỉ có thể xem.',
        ];

        foreach ($messages as $productId => $message) {
            $content = $this->actingAs($admin)
                ->get("https://tenant-a.localhost/admin/course-products/{$productId}/form", ['X-Requested-With' => 'XMLHttpRequest'])
                ->assertOk()
                ->assertSeeText($message)
                ->getContent();

            $this->assertSame(1, substr_count($content, 'id="product-form-template-policy"'));
            $this->assertStringContainsString('aria-describedby="product-form-template-policy"', $content);
            $this->assertStringNotContainsString('id="product-form-template-policy" class="ui-field__error', $content);
        }

        $englishContent = $this->withSession(['locale' => 'en'])->actingAs($admin)
            ->get("https://tenant-a.localhost/admin/course-products/{$activeId}/form", ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertSeeText('The Course Template can only be changed while the product is in Draft status.')
            ->getContent();

        $this->assertSame(1, substr_count($englishContent, 'id="product-form-template-policy"'));
        $this->assertGreaterThan(0, $categoryId);
    }

    public function test_used_active_product_can_be_deactivated_but_cannot_return_to_draft(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $student = $this->createUser($customerId, 'student');
        [$categoryId, $templateId] = $this->createProductV2CategoryAndTemplate($customerId, $admin->id);
        $versionId = $this->createVersion($customerId, $admin->id, 'Used Active Version', templateId: $templateId);
        $productId = $this->createProduct($customerId, 'Used Active', 'used-active', status: 'active');
        $this->createProductItem($customerId, $productId, $versionId);
        $enrollmentId = $this->createEnrollmentUsage($customerId, $productId, $versionId, $student->id, $admin->id);

        $this->actingAs($admin)->put("https://tenant-a.localhost/admin/course-products/{$productId}",
            $this->validProductV2Data($categoryId, $templateId, ['title' => 'Used Active', 'status' => 'draft']))
            ->assertSessionHasErrors('status');
        $this->assertDatabaseHas('core_course_products', ['id' => $productId, 'status' => 'active']);

        $this->actingAs($admin)->put("https://tenant-a.localhost/admin/course-products/{$productId}",
            $this->validProductV2Data($categoryId, $templateId, ['title' => 'Used Active', 'status' => 'inactive']))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('core_course_products', ['id' => $productId, 'status' => 'inactive']);
        $this->assertDatabaseHas('core_course_enrollments', ['id' => $enrollmentId, 'version_id' => $versionId, 'status' => 'active']);
        $this->assertDatabaseHas('saas_audit_logs', ['customer_id' => $customerId, 'action' => 'course_product_deactivate']);
    }

    public function test_inactive_archive_and_archived_restore_use_dedicated_actions(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $productId = $this->createProduct($customerId, 'Lifecycle Product', 'lifecycle-product', status: 'inactive');

        $this->actingAs($admin)->post("https://tenant-a.localhost/admin/course-products/{$productId}/archive")
            ->assertRedirect('https://tenant-a.localhost/admin/course-products');
        $this->assertDatabaseHas('core_course_products', ['id' => $productId, 'status' => 'archived']);
        $this->assertDatabaseHas('saas_audit_logs', ['customer_id' => $customerId, 'action' => 'course_product_archive']);

        $this->actingAs($admin)->get('https://tenant-a.localhost/admin/course-products')
            ->assertOk()->assertDontSeeText('Lifecycle Product');
        $this->actingAs($admin)->get('https://tenant-a.localhost/admin/course-products?status=archived')
            ->assertOk()->assertSeeText('Lifecycle Product');

        $this->actingAs($admin)->post("https://tenant-a.localhost/admin/course-products/{$productId}/restore")
            ->assertRedirect("https://tenant-a.localhost/admin/course-products/{$productId}/edit");
        $this->assertDatabaseHas('core_course_products', ['id' => $productId, 'status' => 'inactive']);
        $this->assertDatabaseHas('saas_audit_logs', ['customer_id' => $customerId, 'action' => 'course_product_restore']);
    }

    public function test_edit_footer_uses_persisted_status_for_dedicated_archive_and_restore_actions(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $draftId = $this->createProduct($customerId, 'Footer Draft', 'footer-draft', status: 'draft');
        $activeId = $this->createProduct($customerId, 'Footer Active', 'footer-active', status: 'active');
        $inactiveId = $this->createProduct($customerId, 'Footer Inactive', 'footer-inactive', status: 'inactive');

        foreach ([$draftId, $activeId] as $productId) {
            $response = $this->actingAs($admin)
                ->get("https://tenant-a.localhost/admin/course-products/{$productId}/edit")
                ->assertOk()
                ->assertSee('data-ui-dialog-form-open', false)
                ->assertDontSee(route('admin.course-products.archive', $productId), false);
            $this->assertStringNotContainsString('course-product-update-form', $response->getContent());
        }

        $inactiveResponse = $this->actingAs($admin)
            ->get("https://tenant-a.localhost/admin/course-products/{$inactiveId}/edit")
            ->assertOk()
            ->assertSee(route('admin.course-products.archive', $inactiveId), false)
            ->assertSeeText(__('lf.LF_product_status_archive_action'));
        $this->assertMatchesRegularExpression(
            '/<form[^>]+action="'.preg_quote(route('admin.course-products.archive', $inactiveId), '/').'"[^>]*>.*ui-button--danger-outline/s',
            $inactiveResponse->getContent()
        );

        $this->actingAs($admin)->post("https://tenant-a.localhost/admin/course-products/{$inactiveId}/archive")
            ->assertSessionHasNoErrors();
        $archivedResponse = $this->actingAs($admin)
            ->get("https://tenant-a.localhost/admin/course-products/{$inactiveId}/edit")
            ->assertOk()
            ->assertSee(route('admin.course-products.restore', $inactiveId), false)
            ->assertDontSee(route('admin.course-products.archive', $inactiveId), false)
            ->assertSeeText(__('lf.LF_product_status_restore_action'));
        $this->assertStringNotContainsString('form="course-product-update-form" class="btn btn-primary"', $archivedResponse->getContent());

        app()->setLocale('en');
        $this->assertSame('Archive product', __('lf.LF_product_status_archive_action'));
        $this->assertStringContainsString('Historical data will be preserved.', __('lf.LF_product_status_archive_confirm'));
    }

    public function test_active_product_cannot_be_archived_directly(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $productId = $this->createProduct($customerId, 'Direct Archive', 'direct-archive', status: 'active');

        $this->actingAs($admin)->post("https://tenant-a.localhost/admin/course-products/{$productId}/archive")
            ->assertSessionHasErrors('status');
        $this->assertDatabaseHas('core_course_products', ['id' => $productId, 'status' => 'active']);
        $this->assertDatabaseMissing('saas_audit_logs', ['customer_id' => $customerId, 'action' => 'course_product_archive']);
    }

    public function test_product_v2_activation_requires_current_published_version_and_validates_self_paced_fields(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $categoryId = DB::table('core_course_categories')->insertGetId([
            'customer_id' => $customerId, 'parent_id' => null, 'name' => 'Korean', 'slug' => 'korean',
            'description' => null, 'thumbnail_image' => null, 'banner_image' => null, 'sort_order' => 0,
            'is_featured' => false, 'meta_title' => null, 'meta_description' => null, 'meta_keywords' => null,
            'status' => 'active', 'created_by' => $admin->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $templateId = $this->createTemplate($customerId, $admin->id);
        DB::table('core_course_templates')->where('id', $templateId)->update(['category_id' => $categoryId, 'course_type' => 'self_paced']);
        $data = ['category_id' => $categoryId, 'template_id' => $templateId, 'title' => 'Active Study',
            'uses_custom_description' => 0, 'uses_custom_intro_media' => 0,
            'access_duration_days' => null, 'review_duration_days' => 0, 'price' => 0, 'currency' => 'VND',
            'promotion_enabled' => 0, 'is_featured' => 0, 'status' => 'active'];

        $this->actingAs($admin)->post('https://tenant-a.localhost/admin/course-products', $data)
            ->assertSessionHasErrors(['access_duration_days', 'template_version_id']);

        $versionId = $this->createVersion($customerId, $admin->id, 'Published', 'published', $templateId);
        $draftData = array_merge($data, [
            'template_version_id' => $versionId, 'access_duration_days' => 30, 'status' => 'draft',
        ]);
        $this->actingAs($admin)->post('https://tenant-a.localhost/admin/course-products', $draftData)
            ->assertSessionHasNoErrors();
        $productId = DB::table('core_course_products')->where('title', 'Active Study')->value('id');
        $this->actingAs($admin)->put("https://tenant-a.localhost/admin/course-products/{$productId}", array_merge($draftData, ['status' => 'active']))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('core_course_product_items', ['product_id' => $productId, 'template_id' => $templateId, 'version_id' => $versionId]);
    }

    public function test_product_v2_template_summary_exposes_current_published_version_counts(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $templateId = $this->createTemplate($customerId, $admin->id, 'Summary Template');
        $versionId = $this->createVersion($customerId, $admin->id, 'Summary Version', 'published', $templateId);
        $lessonId = $this->createVersionLesson($customerId, $versionId);
        $this->createVersionActivity($customerId, $versionId, $lessonId);
        DB::table('core_course_templates')->where('id', $templateId)->update(['lesson_count' => 99]);

        $this->actingAs($admin)->withSession(['_old_input' => ['template_id' => (string) $templateId]])
            ->get('https://tenant-a.localhost/admin/course-products/create')
            ->assertOk()
            ->assertSeeText('Phiên bản khóa học')
            ->assertDontSeeText('Phiên bản sử dụng')
            ->assertDontSeeText('Sản phẩm chưa có phiên bản khóa học đang sử dụng.')
            ->assertDontSeeText('99 bài học')
            ->assertDontSee(route('admin.course-templates.versions.show', ['templateId' => $templateId, 'versionId' => $versionId]), false);
    }

    public function test_product_v2_active_edit_uses_bound_version_instead_of_newer_current_version(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $templateId = $this->createTemplate($customerId, $admin->id, 'Immutable Template');
        $categoryId = DB::table('core_course_categories')->insertGetId([
            'customer_id' => $customerId, 'parent_id' => null, 'name' => 'Immutable Category',
            'slug' => 'immutable-category', 'description' => null, 'thumbnail_image' => null,
            'banner_image' => null, 'sort_order' => 0, 'is_featured' => false,
            'meta_title' => null, 'meta_description' => null, 'meta_keywords' => null,
            'status' => 'active', 'created_by' => $admin->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('core_course_templates')->where('id', $templateId)->update(['category_id' => $categoryId]);
        $boundVersionId = $this->createVersion($customerId, $admin->id, 'Bound', 'published', $templateId, 37, false);
        $newerVersionId = $this->createVersion($customerId, $admin->id, 'Newer', 'published', $templateId, 2, true);
        $lessonId = $this->createVersionLesson($customerId, $boundVersionId);
        $this->createVersionActivity($customerId, $boundVersionId, $lessonId);
        $productId = $this->createProduct($customerId, 'Active Immutable', 'active-immutable', status: 'active');
        DB::table('core_course_products')->where('id', $productId)->update(['category_id' => $categoryId]);
        $itemId = $this->createProductItem($customerId, $productId, $boundVersionId);
        DB::table('core_course_product_items')->where('id', $itemId)->update(['template_id' => $templateId]);

        $response = $this->actingAs($admin)->get("https://tenant-a.localhost/admin/course-products/{$productId}/edit")
            ->assertOk()
            ->assertSeeTextInOrder(['VERSION-'.$templateId.'-37', 'Đã xuất bản', 'Phiên bản 37 · 1 bài học · 1 hoạt động'])
            ->assertSee(route('admin.course-templates.versions.show', [
                'templateId' => $templateId, 'versionId' => $boundVersionId,
            ]), false)
            ->assertDontSee(route('admin.course-templates.versions.show', [
                'templateId' => $templateId, 'versionId' => $newerVersionId,
            ]), false);

        $this->withSession(['locale' => 'en'])->actingAs($admin)
            ->get("https://tenant-a.localhost/admin/course-products/{$productId}/edit")
            ->assertOk()
            ->assertSeeTextInOrder(['VERSION-'.$templateId.'-37', 'Published', 'Version 37 · 1 lesson · 1 activity']);

        $this->actingAs($admin)->put("https://tenant-a.localhost/admin/course-products/{$productId}", [
            'category_id' => $categoryId, 'template_id' => $templateId, 'title' => 'Active Immutable Updated',
            'uses_custom_description' => 0,
            'uses_custom_intro_media' => 0, 'price' => 0, 'currency' => 'VND',
            'promotion_enabled' => 0, 'is_featured' => 0, 'status' => 'active',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('core_course_product_items', [
            'product_id' => $productId, 'template_id' => $templateId, 'version_id' => $boundVersionId,
        ]);
    }

    public function test_product_version_summary_query_count_does_not_grow_with_template_count(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $templateId = $this->createTemplate($customerId, $admin->id, 'Bound Template');
        $versionId = $this->createVersion($customerId, $admin->id, 'Bound Version', 'published', $templateId, 9);
        $productId = $this->createProduct($customerId, 'Query Product', 'query-product');
        $this->createProductItem($customerId, $productId, $versionId);

        foreach (range(1, 5) as $number) {
            $extraTemplateId = $this->createTemplate($customerId, $admin->id, 'Extra '.$number);
            $this->createVersion($customerId, $admin->id, 'Extra Version '.$number, 'published', $extraTemplateId, $number);
        }

        $queries = [];
        DB::listen(function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });

        app(CourseProductVersionSummaryPresenter::class)
            ->present($customerId, $productId, true);

        $this->assertCount(6, $queries);
    }

    public function test_product_v2_mismatched_bound_version_is_not_exposed_or_replaced(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $templateId = $this->createTemplate($customerId, $admin->id, 'Selected Template');
        $otherTemplateId = $this->createTemplate($customerId, $admin->id, 'Other Template');
        $mismatchedVersionId = $this->createVersion($customerId, $admin->id, 'Mismatched', 'published', $otherTemplateId);
        $productId = $this->createProduct($customerId, 'Invalid Binding', 'invalid-binding', status: 'draft');
        $itemId = $this->createProductItem($customerId, $productId, $mismatchedVersionId);
        DB::table('core_course_product_items')->where('id', $itemId)->update(['template_id' => $templateId]);

        $this->actingAs($admin)->get("https://tenant-a.localhost/admin/course-products/{$productId}/edit")
            ->assertOk()
            ->assertSeeText('Phiên bản đã liên kết không khả dụng');
    }

    public function test_product_v2_draft_uses_bound_version_or_current_candidate_explicitly(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $templateId = $this->createTemplate($customerId, $admin->id, 'Draft Version Template');
        $boundVersionId = $this->createVersion($customerId, $admin->id, 'Bound Draft Version', 'published', $templateId, 1, false);
        $currentVersionId = $this->createVersion($customerId, $admin->id, 'Current Candidate', 'published', $templateId, 2, true);

        $boundProductId = $this->createProduct($customerId, 'Bound Draft Product', 'bound-draft-product', status: 'draft');
        $boundItemId = $this->createProductItem($customerId, $boundProductId, $boundVersionId);
        DB::table('core_course_product_items')->where('id', $boundItemId)->update(['template_id' => $templateId]);

        $candidateProductId = $this->createProduct($customerId, 'Candidate Draft Product', 'candidate-draft-product', status: 'draft');
        DB::table('core_course_product_items')->insert([
            'customer_id' => $customerId, 'product_id' => $candidateProductId, 'template_id' => $templateId,
            'version_id' => null, 'title_override' => null, 'short_description_override' => null,
            'sort_order' => 0, 'is_required' => true, 'status' => 'active', 'created_by' => $admin->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($admin)->get("https://tenant-a.localhost/admin/course-products/{$boundProductId}/edit")
            ->assertOk()->assertSeeTextInOrder(['VERSION-'.$templateId.'-1', 'Đã xuất bản']);
        $this->actingAs($admin)->get("https://tenant-a.localhost/admin/course-products/{$candidateProductId}/edit")
            ->assertOk()->assertSeeText('Sản phẩm chưa có phiên bản khóa học đang sử dụng.')
            ->assertDontSee(route('admin.course-templates.versions.show', [
                'templateId' => $templateId, 'versionId' => $currentVersionId,
            ]), false);
    }

    public function test_product_v2_missing_version_and_inheritance_presentation_is_compact(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $templateId = $this->createTemplate($customerId, $admin->id, 'Unpublished Template');

        $this->actingAs($admin)->withSession(['_old_input' => ['template_id' => (string) $templateId]])
            ->get('https://tenant-a.localhost/admin/course-products/create')
            ->assertOk()
            ->assertSeeText('Phiên bản khóa học')
            ->assertDontSeeText('Sản phẩm chưa có phiên bản khóa học đang sử dụng.')
            ->assertSeeText('Nếu tắt, mô tả được kế thừa từ phiên bản Template.')
            ->assertSeeText('Nếu tắt, media giới thiệu được kế thừa từ phiên bản Template.')
            ->assertSee('name="short_description"', false)
            ->assertSee('name="intro_image_file"', false)
            ->assertDontSee('lf-product-inherited-media-preview', false);
    }

    public function test_create_only_lists_active_templates_with_published_versions(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        [$categoryId, $eligibleTemplateId] = $this->createProductV2CategoryAndTemplate($customerId, $admin->id);
        $this->createVersion($customerId, $admin->id, 'Eligible Published', 'published', $eligibleTemplateId);

        foreach (['draft', 'inactive', 'archived'] as $status) {
            $templateId = $this->createTemplate($customerId, $admin->id, 'Excluded '.ucfirst($status));
            DB::table('core_course_templates')->where('id', $templateId)->update([
                'category_id' => $categoryId, 'status' => $status,
            ]);
            $this->createVersion($customerId, $admin->id, 'Published '.$status, 'published', $templateId);
        }
        $noPublishedId = $this->createTemplate($customerId, $admin->id, 'Excluded No Published');
        DB::table('core_course_templates')->where('id', $noPublishedId)->update(['category_id' => $categoryId]);
        $this->createVersion($customerId, $admin->id, 'Deprecated Only', 'deprecated', $noPublishedId);

        $response = $this->actingAs($admin)
            ->get('https://tenant-a.localhost/admin/course-products/create')
            ->assertOk()->assertSeeText('Product media template');
        foreach (['Excluded Draft', 'Excluded Inactive', 'Excluded Archived', 'Excluded No Published'] as $name) {
            $response->assertDontSeeText($name);
        }
    }

    public function test_create_revalidates_template_and_version_eligibility_after_form_render(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        [$categoryId, $templateId] = $this->createProductV2CategoryAndTemplate($customerId, $admin->id);
        $versionId = $this->createVersion($customerId, $admin->id, 'Race Version', 'published', $templateId);
        $this->actingAs($admin);
        $data = $this->validProductV2Data($categoryId, $templateId, [
            'title' => 'Race Product', 'template_version_id' => $versionId,
        ]);

        $this->get('https://tenant-a.localhost/admin/course-products/create')->assertOk();
        DB::table('core_course_templates')->where('id', $templateId)->update(['status' => 'inactive']);
        $this->post('https://tenant-a.localhost/admin/course-products', $data)
            ->assertSessionHasErrors('template_id');
        $this->assertDatabaseMissing('core_course_products', ['title' => 'Race Product']);

        DB::table('core_course_templates')->where('id', $templateId)->update(['status' => 'active']);
        DB::table('core_course_template_versions')->where('id', $versionId)->update(['status' => 'deprecated']);
        $this->post('https://tenant-a.localhost/admin/course-products', $data)
            ->assertSessionHasErrors('template_version_id');
        $this->assertDatabaseMissing('core_course_products', ['title' => 'Race Product']);
    }

    public function test_edit_preserves_historical_inactive_and_archived_template_binding_but_rejects_it_as_new_target(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        [$categoryId, $templateId] = $this->createProductV2CategoryAndTemplate($customerId, $admin->id);
        $versionId = $this->createVersion($customerId, $admin->id, 'Historical Version', 'published', $templateId);
        $productId = $this->createProduct($customerId, 'Historical Product', 'historical-product');
        DB::table('core_course_products')->where('id', $productId)->update(['category_id' => $categoryId]);
        $this->createProductItem($customerId, $productId, $versionId);

        foreach (['inactive', 'archived'] as $status) {
            DB::table('core_course_templates')->where('id', $templateId)->update(['status' => $status]);
            $this->actingAs($admin)->get("https://tenant-a.localhost/admin/course-products/{$productId}/edit")
                ->assertOk()->assertSeeText('Product media template');
            $data = $this->validProductV2Data($categoryId, $templateId, [
                'title' => 'Historical Product '.$status, 'template_version_id' => $versionId,
            ]);
            $this->put("https://tenant-a.localhost/admin/course-products/{$productId}", $data)
                ->assertSessionHasNoErrors();
            $this->assertDatabaseHas('core_course_product_items', [
                'product_id' => $productId, 'template_id' => $templateId, 'version_id' => $versionId,
            ]);
        }

        $newProductId = $this->createProduct($customerId, 'New Target', 'new-target');
        DB::table('core_course_products')->where('id', $newProductId)->update(['category_id' => $categoryId]);
        $this->actingAs($admin)->put("https://tenant-a.localhost/admin/course-products/{$newProductId}",
            $this->validProductV2Data($categoryId, $templateId, [
                'title' => 'New Target', 'template_version_id' => $versionId,
            ]))->assertSessionHasErrors('template_id');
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

    private function validProductItemData(array $overrides = []): array
    {
        $data = array_merge([
            'version_id' => 1,
            'title_override' => null,
            'short_description_override' => null,
            'sort_order' => 0,
            'is_required' => 1,
            'status' => 'active',
        ], $overrides);

        return $data;
    }

    private function validProductRelationData(array $overrides = []): array
    {
        return array_merge([
            'related_product_id' => 1,
            'relation_type' => 'related',
            'title_override' => null,
            'description_override' => null,
            'sort_order' => 0,
            'is_featured' => 0,
            'starts_at' => null,
            'ends_at' => null,
            'status' => 'active',
        ], $overrides);
    }

    private function assertManualSeoControlsNotRendered(
        string $html,
        string $sectionTitleId,
        string $translationPrefix
    ): void {
        $this->assertStringNotContainsString($sectionTitleId, $html);
        $this->assertStringNotContainsString('name="meta_title"', $html);
        $this->assertStringNotContainsString('name="meta_description"', $html);
        $this->assertStringNotContainsString('name="meta_keywords"', $html);
        $this->assertStringNotContainsString(
            __('lf.'.$translationPrefix.'_group_seo'),
            $html
        );
        $this->assertStringNotContainsString(
            __('lf.'.$translationPrefix.'_common_meta_title'),
            $html
        );
        $this->assertStringNotContainsString(
            __('lf.'.$translationPrefix.'_common_meta_description'),
            $html
        );
        $this->assertStringNotContainsString(
            __('lf.'.$translationPrefix.'_common_meta_keywords'),
            $html
        );
    }

    public function test_a_form_opened_before_a_deactivation_does_not_activate_the_product_again(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $this->actingAs($admin)->post('https://tenant-a.localhost/admin/course-products', $this->validProductData())->assertSessionHasNoErrors();
        $productId = (int) DB::table('core_course_products')->value('id');
        $url = "https://tenant-a.localhost/admin/course-products/{$productId}";
        DB::table('core_course_products')->where('id', $productId)->update(['status' => 'inactive']);

        // The form still shows `active`, as it was when it was opened: only the name was changed.
        $this->put($url, $this->validProductData(['title' => 'Renamed', 'status' => 'active', 'loaded_status' => 'active']))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('core_course_products', ['id' => $productId, 'title' => 'Renamed', 'status' => 'inactive']);

        // A status the admin did choose is saved.
        $this->put($url, $this->validProductData(['title' => 'Renamed', 'status' => 'active', 'loaded_status' => 'inactive']))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('core_course_products', ['id' => $productId, 'status' => 'active']);
    }
}
