<?php

namespace Tests\Feature;

use App\Http\Controllers\CourseEnrollmentController;
use App\Models\User;
use App\Services\CourseEnrollmentLifecycleService;
use App\Services\EnrollmentCreationAction;
use App\Services\EnrollmentEligibilityPolicy;
use App\Support\EnrollmentCode;
use App\Support\SimpleXlsx;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class CourseEnrollmentManagementTest extends TestCase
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
    }

    public function test_admin_course_enrollment_routes_exist_and_teacher_routes_do_not(): void
    {
        foreach (['index', 'create', 'show', 'edit', 'update', 'activate', 'suspend', 'reactivate', 'cancel'] as $route) {
            $this->assertTrue(Route::has("admin.course-enrollments.{$route}"));
            $this->assertFalse(Route::has("teacher.course-enrollments.{$route}"));
        }
        // The single-pair create skipped re-enrollment confirmation and the submission token.
        $this->assertFalse(Route::has('admin.course-enrollments.store'));
        $this->assertFalse(Route::has('admin.course-enrollments.bulk-update'));
        $this->assertFalse(Route::has('teacher.course-enrollments.bulk-update'));
        $this->assertTrue(Route::has('admin.course-enrollments.bulk-lifecycle'));
        $this->assertFalse(Route::has('teacher.course-enrollments.bulk-lifecycle'));
        foreach (['bulk-store', 'bulk-preflight', 'bulk-invalidate', 'bulk-result'] as $route) {
            $this->assertTrue(Route::has("admin.course-enrollments.{$route}"));
            $this->assertFalse(Route::has("teacher.course-enrollments.{$route}"));
        }
    }

    public function test_bulk_submission_schema_is_durable_and_does_not_change_enrollment_identity(): void
    {
        $this->assertTrue(Schema::hasColumns('core_course_enrollment_submissions', [
            'id', 'customer_id', 'admin_id', 'token_hash', 'payload_hash', 'student_ids', 'product_ids',
            'reenrollment_confirmations', 'configuration', 'pair_count', 'status', 'expires_at',
            'committed_at', 'invalidated_at', 'result', 'created_at', 'updated_at',
        ]));
        $this->assertFalse(Schema::hasColumn('core_course_enrollments', 'submission_id'));
    }

    public function test_customer_admin_can_create_enrollment_with_resolved_version(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $student = $this->createUser($customerId, 'student');
        $productId = $this->createProduct($customerId, 'TOPIK Beginner', 'topik-beginner');
        $versionId = $this->createVersion($customerId, $admin->id, title: 'TOPIK Beginner');
        $this->createProductItem($customerId, $productId, $versionId);

        $this->enrollPair($admin, $student->id, $productId, ['notes' => 'Manual admin assignment.']);

        $this->assertDatabaseHas('core_course_enrollments', [
            'customer_id' => $customerId,
            'student_id' => $student->id,
            'product_id' => $productId,
            'version_id' => $versionId,
            'source' => 'admin',
            'status' => 'active',
            'enrolled_by' => $admin->id,
            'notes' => 'Manual admin assignment.',
            'metadata' => null,
        ]);
        $this->assertSame(
            1,
            DB::table('core_course_products')
                ->where('customer_id', $customerId)
                ->where('id', $productId)
                ->value('enrollment_count')
        );
        $enrollment = DB::table('core_course_enrollments')->where('product_id', $productId)->first();
        $this->assertSame($enrollment->enrolled_at, $enrollment->access_starts_at);
        $this->assertSame(
            Carbon::parse($enrollment->enrolled_at)->addDays(30)->format('Y-m-d H:i:s'),
            $enrollment->access_ends_at
        );
    }

    public function test_multiline_note_posted_by_the_form_matches_the_json_preflight(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $student = $this->createUser($customerId, 'student');
        $productId = $this->createProduct($customerId, 'TOPIK Beginner', 'topik-beginner');
        $this->createProductItem($customerId, $productId, $this->createVersion($customerId, $admin->id, title: 'TOPIK Beginner'));
        // The preflight is JSON ("\n"); the commit is the native form post of the textarea ("\r\n").
        $token = $this->prepareBulkSubmission($admin, [$student->id], [$productId], [], $this->bulkConfiguration(['notes' => "Line one\nLine two"]));

        $this->actingAs($admin)->post(
            'https://tenant-a.localhost/admin/course-enrollments/bulk',
            $this->bulkStoreData([$student->id], [$productId], $token, [], $this->bulkConfiguration(['notes' => "Line one\r\nLine two"]))
        )->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('core_course_enrollments', [
            'customer_id' => $customerId, 'student_id' => $student->id, 'product_id' => $productId, 'notes' => "Line one\nLine two",
        ]);
    }

    public function test_enrollment_forms_show_real_notes_and_hide_metadata_json(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $student = $this->createUser($customerId, 'student');
        $productId = $this->createProduct($customerId, 'TOPIK Beginner', 'topik-beginner');
        $versionId = $this->createVersion($customerId, $admin->id, title: 'TOPIK Beginner');
        $this->createProductItem($customerId, $productId, $versionId);
        $enrollmentId = $this->createEnrollment($customerId, $student->id, $productId, $versionId);

        DB::table('core_course_enrollments')
            ->where('id', $enrollmentId)
            ->update([
                'notes' => 'Manual enrollment approved by admin.',
                'metadata' => '{"notes":"Metadata must stay internal."}',
            ]);

        foreach ([
            $this->actingAs($admin)
                ->get("https://tenant-a.localhost/admin/course-enrollments/{$enrollmentId}/edit", ['X-Requested-With' => 'XMLHttpRequest'])
                ->assertOk()
                ->assertSee('Manual enrollment approved by admin.'),
            $this->actingAs($admin)
                ->get("https://tenant-a.localhost/admin/course-enrollments/{$enrollmentId}")
                ->assertOk()
                ->assertSeeText('Manual enrollment approved by admin.'),
        ] as $response) {
            $response
                ->assertSeeText(__('lf.LF_course_enrollment_common_notes'))
                ->assertDontSeeText('Metadata JSON')
                ->assertDontSee('Metadata must stay internal.')
                ->assertDontSee('name="metadata"', false);
        }
    }

    public function test_enrollment_update_preserves_internal_metadata(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $student = $this->createUser($customerId, 'student');
        $productId = $this->createProduct($customerId, 'TOPIK Beginner', 'topik-beginner');
        $versionId = $this->createVersion($customerId, $admin->id, title: 'TOPIK Beginner');
        $enrollmentId = $this->createEnrollment($customerId, $student->id, $productId, $versionId);

        DB::table('core_course_enrollments')
            ->where('id', $enrollmentId)
            ->update(['metadata' => '{"system":"internal"}']);

        $this->actingAs($admin)
            ->put(
                "https://tenant-a.localhost/admin/course-enrollments/{$enrollmentId}",
                [
                    'access_starts_at' => null,
                    'access_ends_at' => null,
                    'notes' => 'Visible enrollment note',
                    'metadata' => '{"system":"user submitted"}',
                ]
            )
            ->assertRedirect("https://tenant-a.localhost/admin/course-enrollments/{$enrollmentId}");

        $this->assertDatabaseHas('core_course_enrollments', [
            'id' => $enrollmentId,
            'status' => 'active',
            'notes' => 'Visible enrollment note',
            'metadata' => '{"system":"internal"}',
        ]);
    }

    public function test_enrollment_detail_uses_grouped_readonly_form_contract(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $student = $this->createUser($customerId, 'student');
        $productId = $this->createProduct($customerId, 'TOPIK Beginner', 'topik-beginner');
        $versionId = $this->createVersion($customerId, $admin->id, title: 'TOPIK Beginner');
        $enrollmentId = $this->createEnrollment($customerId, $student->id, $productId, $versionId);

        DB::table('core_course_enrollments')->where('id', $enrollmentId)->update([
            'review_starts_at' => '2026-08-01 09:00:00',
            'review_ends_at' => '2026-08-31 18:00:00',
        ]);

        $this->actingAs($admin)
            ->get("https://tenant-a.localhost/admin/course-enrollments/{$enrollmentId}")
            ->assertOk()
            ->assertSee('class="mk-section ui-framework__identity"', false)
            ->assertSee('class="ui-summary ui-enroll-summary"', false)
            ->assertSee('id="enrollment-show-access"', false)
            ->assertSee('id="enrollment-show-information"', false)
            ->assertSee('class="ui-modal__form"', false)
            ->assertSeeInOrder([
                __('lf.LF_course_enrollment_common_enrolled_at'),
                __('lf.LF_course_enrollment_common_source'),
            ])
            ->assertDontSee('id="enrollment-show-access-window"', false)
            ->assertDontSee('id="enrollment-show-review-window"', false)
            ->assertDontSee('id="enrollment-show-additional"', false)
            ->assertSeeText('01/08/2026 09:00')
            ->assertSeeText('31/08/2026 18:00')
            ->assertDontSee('<table', false);
    }

    public function test_edit_shows_computed_windows_readonly_and_preserves_them_when_notes_change(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $student = $this->createUser($customerId, 'student');
        $productId = $this->createProduct($customerId, 'TOPIK Beginner', 'topik-beginner');
        $versionId = $this->createVersion($customerId, $admin->id, title: 'TOPIK Beginner');
        $enrollmentId = $this->createEnrollment($customerId, $student->id, $productId, $versionId);

        $response = $this->actingAs($admin)
            ->get("https://tenant-a.localhost/admin/course-enrollments/{$enrollmentId}/edit", ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertSee('class="ui-modal__form"', false)
            ->assertDontSee('<html', false)
            ->assertSee('id="review_starts_at"', false)
            ->assertSee('id="review_ends_at"', false)
            ->assertDontSee('name="review_starts_at"', false)
            ->assertDontSee('name="review_ends_at"', false)
            ->assertDontSee('name="status"', false)
            ->assertDontSee('<table', false);

        $html = $response->getContent();
        $positions = array_map(fn (string $id) => strpos($html, 'id="'.$id.'"'), [
            'enrolled_at',
            'access_starts_at',
            'review_ends_at',
            'notes',
        ]);
        $this->assertNotContains(false, $positions);
        $sorted = $positions;
        sort($sorted);
        $this->assertSame($sorted, $positions);

        $this->actingAs($admin)
            ->from("https://tenant-a.localhost/admin/course-enrollments/{$enrollmentId}/edit")
            ->put("https://tenant-a.localhost/admin/course-enrollments/{$enrollmentId}", [
                'notes' => 'Review window approved.',
            ])
            ->assertRedirect("https://tenant-a.localhost/admin/course-enrollments/{$enrollmentId}");

        $this->assertDatabaseHas('core_course_enrollments', [
            'id' => $enrollmentId,
            'review_starts_at' => null,
            'review_ends_at' => null,
            'notes' => 'Review window approved.',
        ]);

        $this->actingAs($admin)
            ->from("https://tenant-a.localhost/admin/course-enrollments/{$enrollmentId}/edit")
            ->put("https://tenant-a.localhost/admin/course-enrollments/{$enrollmentId}", [
                'review_starts_at' => '2026-09-01 09:00:00',
            ])
            ->assertRedirect("https://tenant-a.localhost/admin/course-enrollments/{$enrollmentId}/edit")
            ->assertSessionHasErrors('review_starts_at');
    }

    public function test_admin_cannot_submit_version_id_manually(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $student = $this->createUser($customerId, 'student');
        $productId = $this->createProduct($customerId, 'TOPIK Beginner', 'topik-beginner');
        $versionId = $this->createVersion($customerId, $admin->id);
        $otherVersionId = $this->createVersion($customerId, $admin->id, title: 'Other Version');
        $this->createProductItem($customerId, $productId, $versionId);

        $this->actingAs($admin)
            ->postJson('https://tenant-a.localhost/admin/course-enrollments/bulk/preflight', [
                'student_ids' => [$student->id], 'product_ids' => [$productId],
                'configuration' => $this->bulkConfiguration(), 'version_id' => $otherVersionId,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('version_id');

        $this->assertDatabaseCount('core_course_enrollments', 0);
    }

    public function test_product_without_active_product_item_fails(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $student = $this->createUser($customerId, 'student');
        $productId = $this->createProduct($customerId, 'TOPIK Beginner', 'topik-beginner');

        $this->assertSame(
            __('lf.LF_course_enrollment_validation_active_item'),
            $this->assertPairRefused($admin, $student->id, $productId)
        );

        $this->assertDatabaseCount('core_course_enrollments', 0);
    }

    public function test_inactive_and_archived_products_do_not_accept_new_enrollments(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $student = $this->createUser($customerId, 'student');

        foreach (['inactive', 'archived'] as $status) {
            $productId = $this->createProduct($customerId, ucfirst($status).' Product', $status.'-product', status: $status);
            $versionId = $this->createVersion($customerId, $admin->id, title: ucfirst($status).' Version');
            $this->createProductItem($customerId, $productId, $versionId);

            $this->assertPairRefused($admin, $student->id, $productId);
        }

        $this->assertDatabaseCount('core_course_enrollments', 0);
    }

    public function test_unpublished_resolved_version_fails(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $student = $this->createUser($customerId, 'student');
        $productId = $this->createProduct($customerId, 'TOPIK Beginner', 'topik-beginner');
        $versionId = $this->createVersion(
            $customerId,
            $admin->id,
            status: 'draft_snapshot'
        );
        $this->createProductItem($customerId, $productId, $versionId);

        $this->assertSame(
            __('lf.LF_course_enrollment_validation_published_version'),
            $this->assertPairRefused($admin, $student->id, $productId)
        );

        $this->assertDatabaseCount('core_course_enrollments', 0);
    }

    public function test_cross_tenant_student_product_and_non_student_are_rejected(): void
    {
        $customerId = $this->createTenant();
        $otherCustomerId = $this->createTenant('tenant-b');
        $admin = $this->createUser($customerId, 'customer_admin');
        $student = $this->createUser($customerId, 'student');
        $teacher = $this->createUser($customerId, 'teacher');
        $otherStudent = $this->createUser($otherCustomerId, 'student');
        $productId = $this->createProduct($customerId, 'TOPIK Beginner', 'topik-beginner');
        $otherProductId = $this->createProduct(
            $otherCustomerId,
            'Tenant B TOPIK',
            'tenant-b-topik'
        );
        $versionId = $this->createVersion($customerId, $admin->id);
        $this->createProductItem($customerId, $productId, $versionId);

        $this->assertPairRefused($admin, $otherStudent->id, $productId);
        $this->assertPairRefused($admin, $student->id, $otherProductId);
        $this->assertPairRefused($admin, $teacher->id, $productId);

        $this->assertDatabaseCount('core_course_enrollments', 0);
    }

    public function test_existing_enrollment_keeps_old_version_after_product_changes(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $studentA = $this->createUser($customerId, 'student');
        $studentB = $this->createUser($customerId, 'student');
        $productId = $this->createProduct($customerId, 'TOPIK Beginner', 'topik-beginner');
        $templateId = $this->createTemplate($customerId, $admin->id, 'TOPIK Template');
        $version7Id = $this->createVersion(
            $customerId,
            $admin->id,
            title: 'TOPIK Template',
            templateId: $templateId,
            versionNumber: 7,
            isCurrent: false
        );
        $version8Id = $this->createVersion(
            $customerId,
            $admin->id,
            title: 'TOPIK Template',
            templateId: $templateId,
            versionNumber: 8
        );
        $itemId = $this->createProductItem($customerId, $productId, $version7Id);

        $this->enrollPair($admin, $studentA->id, $productId);

        DB::table('core_course_product_items')
            ->where('customer_id', $customerId)
            ->where('id', $itemId)
            ->update(['version_id' => $version8Id, 'updated_at' => now()]);

        $this->enrollPair($admin, $studentB->id, $productId);

        $this->assertDatabaseHas('core_course_enrollments', [
            'student_id' => $studentA->id,
            'product_id' => $productId,
            'version_id' => $version7Id,
        ]);
        $this->assertDatabaseHas('core_course_enrollments', [
            'student_id' => $studentB->id,
            'product_id' => $productId,
            'version_id' => $version8Id,
        ]);
    }

    public function test_version_id_cannot_be_updated_after_creation(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $student = $this->createUser($customerId, 'student');
        $productId = $this->createProduct($customerId, 'TOPIK Beginner', 'topik-beginner');
        $versionId = $this->createVersion($customerId, $admin->id);
        $otherVersionId = $this->createVersion($customerId, $admin->id, title: 'Other Version');
        $enrollmentId = $this->createEnrollment($customerId, $student->id, $productId, $versionId);

        $this->actingAs($admin)
            ->from("https://tenant-a.localhost/admin/course-enrollments/{$enrollmentId}/edit")
            ->put(
                "https://tenant-a.localhost/admin/course-enrollments/{$enrollmentId}",
                [
                    'status' => 'suspended',
                    'access_starts_at' => null,
                    'access_ends_at' => null,
                    'notes' => null,
                    'version_id' => $otherVersionId,
                ]
            )
            ->assertRedirect("https://tenant-a.localhost/admin/course-enrollments/{$enrollmentId}/edit")
            ->assertSessionHasErrors('version_id');

        $this->assertDatabaseHas('core_course_enrollments', [
            'id' => $enrollmentId,
            'version_id' => $versionId,
            'status' => 'active',
        ]);
    }

    public function test_teacher_student_and_guest_cannot_access_admin_enrollment_management(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $teacher = $this->createUser($customerId, 'teacher');
        $student = $this->createUser($customerId, 'student');
        $productId = $this->createProduct($customerId, 'TOPIK Beginner', 'topik-beginner');
        $versionId = $this->createVersion($customerId, $admin->id);
        $enrollmentId = $this->createEnrollment($customerId, $student->id, $productId, $versionId);

        $this->get('https://tenant-a.localhost/admin/course-enrollments')
            ->assertRedirect('https://tenant-a.localhost/admin/login');

        foreach ([$teacher, $student] as $user) {
            $this->actingAs($user)
                ->get('https://tenant-a.localhost/admin/course-enrollments')
                ->assertForbidden();

            $this->actingAs($user)
                ->put(
                    "https://tenant-a.localhost/admin/course-enrollments/{$enrollmentId}",
                    ['status' => 'suspended']
                )
                ->assertForbidden();
        }

        $this->actingAs($teacher)
            ->get('https://tenant-a.localhost/teacher/course-enrollments')
            ->assertNotFound();
    }

    public function test_tenant_isolation_on_list_detail_and_update(): void
    {
        $customerId = $this->createTenant();
        $otherCustomerId = $this->createTenant('tenant-b');
        $admin = $this->createUser($customerId, 'customer_admin');
        $student = $this->createUser($customerId, 'student');
        $otherStudent = $this->createUser($otherCustomerId, 'student');
        $productId = $this->createProduct($customerId, 'Tenant A Product', 'tenant-a-product');
        $otherProductId = $this->createProduct(
            $otherCustomerId,
            'Tenant B Product',
            'tenant-b-product'
        );
        $versionId = $this->createVersion($customerId, $admin->id, title: 'Tenant A Version');
        $otherVersionId = $this->createVersion($otherCustomerId, $otherStudent->id, title: 'Tenant B Version');
        $ownEnrollmentId = $this->createEnrollment($customerId, $student->id, $productId, $versionId);
        $otherEnrollmentId = $this->createEnrollment(
            $otherCustomerId,
            $otherStudent->id,
            $otherProductId,
            $otherVersionId
        );

        $this->actingAs($admin)
            ->get('https://tenant-a.localhost/admin/course-enrollments')
            ->assertOk()
            ->assertSeeText('Tenant A Product')
            ->assertDontSeeText('Tenant B Product');

        $this->actingAs($admin)
            ->get("https://tenant-a.localhost/admin/course-enrollments/{$otherEnrollmentId}")
            ->assertNotFound();

        $this->actingAs($admin)
            ->put(
                "https://tenant-a.localhost/admin/course-enrollments/{$otherEnrollmentId}",
                ['status' => 'suspended']
            )
            ->assertNotFound();

        $this->assertDatabaseHas('core_course_enrollments', [
            'id' => $ownEnrollmentId,
            'customer_id' => $customerId,
        ]);
        $this->assertDatabaseHas('core_course_enrollments', [
            'id' => $otherEnrollmentId,
            'customer_id' => $otherCustomerId,
            'status' => 'active',
        ]);
    }

    public function test_non_terminal_cycle_blocks_duplicate_and_terminal_cycle_allows_re_enrollment(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $student = $this->createUser($customerId, 'student');
        $productId = $this->createProduct($customerId, 'TOPIK Beginner', 'topik-beginner');
        $versionId = $this->createVersion($customerId, $admin->id);
        $this->createProductItem($customerId, $productId, $versionId);

        $this->enrollPair($admin, $student->id, $productId);
        $this->assertPairRefused($admin, $student->id, $productId, status: 'existing_non_terminal');
        $firstId = (int) DB::table('core_course_enrollments')->value('id');
        DB::table('core_course_enrollments')->where('id', $firstId)->update([
            'status' => 'completed', 'completed_at' => now(), 'updated_at' => now(),
        ]);
        // A terminal cycle allows a new one only after the admin confirms that pair.
        $this->assertPairRefused($admin, $student->id, $productId, status: 'reenrollment_eligible');
        $this->enrollPair($admin, $student->id, $productId, confirmations: [
            ['student_id' => $student->id, 'product_id' => $productId, 'previous_enrollment_id' => $firstId],
        ]);

        $this->assertSame(
            2,
            DB::table('core_course_enrollments')
                ->where('customer_id', $customerId)
                ->where('student_id', $student->id)
                ->where('product_id', $productId)
                ->count()
        );
    }

    public function test_create_form_uses_business_order_and_server_owned_metadata(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');

        $response = $this->actingAs($admin)
            ->get('https://tenant-a.localhost/admin/course-enrollments/create')
            ->assertOk()
            ->assertSee('class="lf-admin-ui lf-admin-ui--list enr"', false)
            ->assertSeeText(__('lf.LF_bulk_enrollment_design_step_review'))
            ->assertSeeText(__('lf.LF_bulk_enrollment_design_step_done'))
            ->assertSeeText(__('lf.LF_bulk_enrollment_design_pairs_title'))
            ->assertSeeText(__('lf.LF_bulk_enrollment_design_locked_note'))
            ->assertSeeText(__('lf.LF_bulk_enrollment_students_panel'))
            ->assertSeeText(__('lf.LF_bulk_enrollment_products_panel'))
            ->assertSee('name="submission_token"', false)
            ->assertSee('name="configuration[enrolled_at]"', false)
            ->assertSee('configuration[notes]', false)
            ->assertDontSee('configuration[access_starts_at]', false)
            ->assertDontSee('configuration[review_ends_at]', false)
            ->assertDontSee('name="version_id"', false)
            ->assertDontSee('name="source"', false)
            ->assertDontSee('name="source_id"', false)
            ->assertDontSee('name="status"', false)
            ->assertDontSee('name="enrolled_at"', false);

        $html = $response->getContent();
        foreach ([
            'student_ids[]', 'product_ids[]', 'reenrollment_confirmations[${index}][previous_enrollment_id]',
            'get pairCount()', 'runPreflight(false)', 'runPreflight(true)', 'scheduleProductEligibility()',
            'requestVersion !== this.productRequestVersion', 'this.productAbortController?.abort()',
            'x-show="productEligibilityError"', 'in invalidProducts', 'in productResults', 'in otherIneligibleProducts',
            'removeInvalidProducts', 'ineligibleProductsVisible',
        ] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }
        // Locked state instead of the old popups; a product is only selectable once checked as eligible.
        $this->assertStringNotContainsString('promptForStudentSelection', $html);
        $this->assertStringNotContainsString('enrollmentDatePromptVisible', $html);
        $this->assertStringContainsString("this.selectedStudents.length === 0 || !this.productEligibilityReady || item.eligibility !== 'eligible'", $html);
        $this->assertStringContainsString("if (checked && item.eligibility !== 'eligible') return", $html);
        // Enter in a search box must not submit the form; only step 2 commits.
        $this->assertSame(2, substr_count($html, 'x-on:keydown.enter.prevent'));
        $this->assertStringContainsString('if (this.step !== 2 || this.submitting || this.pendingPairs.length || this.blockedPairs.length) return', $html);
        // Every re-enrollment pair needs confirmation, one by one or through the UI Kit dialog.
        $this->assertStringContainsString(':disabled="loading || submitting || pendingPairs.length > 0 || blockedPairs.length > 0"', $html);
        $this->assertStringContainsString('<dialog x-ref="confirmAll" class="ui-modal" data-columns="1"', $html);
        $this->assertStringContainsString('x-model="confirmedPairKeys"', $html);
    }

    public function test_bulk_preflight_is_tenant_scoped_for_both_selection_sets(): void
    {
        $customerId = $this->createTenant();
        $otherCustomerId = $this->createTenant('tenant-b');
        $admin = $this->createUser($customerId, 'customer_admin');
        $studentA = $this->createUser($customerId, 'student');
        $studentB = $this->createUser($customerId, 'student');
        $otherStudent = $this->createUser($otherCustomerId, 'student');
        $productA = $this->createProduct($customerId, 'Bootstrap Product A', 'bootstrap-product-a');
        $productB = $this->createProduct($customerId, 'Bootstrap Product B', 'bootstrap-product-b');
        $otherProduct = $this->createProduct($otherCustomerId, 'Other Product', 'other-product');
        foreach ([[$customerId, $productA], [$customerId, $productB], [$otherCustomerId, $otherProduct]] as [$tenantId, $productId]) {
            $owner = $tenantId === $customerId ? $admin : $this->createUser($tenantId, 'customer_admin');
            $this->createProductItem($tenantId, $productId, $this->createVersion($tenantId, $owner->id));
        }

        $this->actingAs($admin)->postJson('https://tenant-a.localhost/admin/course-enrollments/bulk/preflight', [
            'student_ids' => [$studentA->id, $studentB->id, $otherStudent->id],
            'product_ids' => [$productA, $productB, $otherProduct],
            'configuration' => ['enrolled_at' => now()->format('Y-m-d H:i:s')],
        ])->assertOk()->assertJson(['can_continue' => false, 'submission_token' => null]);

        $this->assertDatabaseCount('core_course_enrollments', 0);
        $this->assertDatabaseCount('core_course_enrollment_submissions', 0);
    }

    public function test_bulk_enrollment_requires_an_enrollment_date_in_preflight_and_commit(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');

        $payload = [
            'student_ids' => [1],
            'product_ids' => [1],
            'configuration' => ['enrolled_at' => null],
        ];

        $this->actingAs($admin)
            ->postJson('https://tenant-a.localhost/admin/course-enrollments/bulk/preflight', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('configuration.enrolled_at');

        $this->actingAs($admin)
            ->post('https://tenant-a.localhost/admin/course-enrollments/bulk', $payload + ['submission_token' => str_repeat('a', 64)])
            ->assertSessionHasErrors('configuration.enrolled_at');

        $this->assertDatabaseCount('core_course_enrollments', 0);
    }

    public function test_admin_lifecycle_transition_matrix_is_explicit_and_preserves_binding(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $student = $this->createUser($customerId, 'student');
        $productId = $this->createProduct($customerId, 'Lifecycle Product', 'lifecycle-product');
        $versionId = $this->createVersion($customerId, $admin->id);

        foreach ([
            ['pending', 'activate', 'active'],
            ['pending', 'cancel', 'cancelled'],
            ['active', 'suspend', 'suspended'],
            ['active', 'cancel', 'cancelled'],
            ['suspended', 'reactivate', 'active'],
            ['suspended', 'cancel', 'cancelled'],
        ] as [$source, $action, $target]) {
            $enrollmentId = $this->createEnrollment($customerId, $student->id, $productId, $versionId);
            DB::table('core_course_enrollments')->where('id', $enrollmentId)->update(['status' => $source]);

            $this->actingAs($admin)
                ->post("https://tenant-a.localhost/admin/course-enrollments/{$enrollmentId}/{$action}")
                ->assertRedirect("https://tenant-a.localhost/admin/course-enrollments/{$enrollmentId}");

            $this->assertDatabaseHas('core_course_enrollments', [
                'id' => $enrollmentId,
                'status' => $target,
                'version_id' => $versionId,
            ]);
            if ($target === 'cancelled') {
                $this->assertNotNull(DB::table('core_course_enrollments')->where('id', $enrollmentId)->value('cancelled_at'));
            }
        }
    }

    public function test_lifecycle_fails_closed_and_keeps_cohort_membership(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $teacher = $this->createUser($customerId, 'teacher');
        $student = $this->createUser($customerId, 'student');
        $productId = $this->createProduct($customerId, 'Lifecycle Product', 'lifecycle-product');
        $versionId = $this->createVersion($customerId, $admin->id);
        $enrollmentId = $this->createEnrollment($customerId, $student->id, $productId, $versionId);
        $cohortId = $this->createCohort($customerId, $productId, $versionId);
        DB::table('core_course_cohort_students')->insert([
            'customer_id' => $customerId, 'cohort_id' => $cohortId, 'enrollment_id' => $enrollmentId,
            'product_id' => $productId, 'student_id' => $student->id, 'assigned_by' => $admin->id,
            'joined_at' => now(), 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($admin)->post("https://tenant-a.localhost/admin/course-enrollments/{$enrollmentId}/suspend")->assertRedirect();
        $this->assertDatabaseHas('core_course_cohort_students', ['cohort_id' => $cohortId, 'enrollment_id' => $enrollmentId, 'status' => 'active']);
        $this->actingAs($admin)->post("https://tenant-a.localhost/admin/course-enrollments/{$enrollmentId}/cancel")->assertRedirect();
        $this->assertDatabaseHas('core_course_cohort_students', ['cohort_id' => $cohortId, 'enrollment_id' => $enrollmentId, 'status' => 'active']);

        $this->actingAs($admin)
            ->post("https://tenant-a.localhost/admin/course-enrollments/{$enrollmentId}/reactivate")
            ->assertSessionHasErrors('lifecycle');
        $this->actingAs($admin)->get("https://tenant-a.localhost/admin/course-enrollments/{$enrollmentId}/edit", ['X-Requested-With' => 'XMLHttpRequest'])->assertStatus(422);
        $this->actingAs($teacher)->post("https://tenant-a.localhost/admin/course-enrollments/{$enrollmentId}/cancel")->assertForbidden();
    }

    public function test_edit_rejects_forged_status_and_show_uses_localized_action_matrix(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $student = $this->createUser($customerId, 'student');
        $productId = $this->createProduct($customerId, 'Lifecycle Product', 'lifecycle-product');
        $versionId = $this->createVersion($customerId, $admin->id);
        $enrollmentId = $this->createEnrollment($customerId, $student->id, $productId, $versionId);

        $this->actingAs($admin)
            ->put("https://tenant-a.localhost/admin/course-enrollments/{$enrollmentId}", ['status' => 'cancelled'])
            ->assertSessionHasErrors('status');
        $this->assertDatabaseHas('core_course_enrollments', ['id' => $enrollmentId, 'status' => 'active']);

        $this->actingAs($admin)->get("https://tenant-a.localhost/admin/course-enrollments/{$enrollmentId}")
            ->assertOk()->assertSeeText(__('lf.LF_course_enrollment_lifecycle_suspend'))
            ->assertSeeText(__('lf.LF_course_enrollment_lifecycle_cancel'))
            ->assertDontSeeText(__('lf.LF_course_enrollment_lifecycle_reactivate'));

        $this->withSession(['locale' => 'en'])->actingAs($admin)
            ->get("https://tenant-a.localhost/admin/course-enrollments/{$enrollmentId}")
            ->assertOk()->assertSeeText('Suspend')->assertSeeText('Cancel enrollment');

        DB::table('core_course_enrollments')->where('id', $enrollmentId)->update(['status' => 'completed', 'completed_at' => now()]);
        $this->actingAs($admin)->get("https://tenant-a.localhost/admin/course-enrollments/{$enrollmentId}")
            ->assertOk()->assertDontSee('course-enrollments/'.$enrollmentId.'/suspend', false)
            ->assertDontSee('course-enrollments/'.$enrollmentId.'/cancel', false);
    }

    public function test_index_uses_the_approved_class_list_table_contract(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');

        $this->actingAs($admin)
            ->get('https://tenant-a.localhost/admin/course-enrollments')
            ->assertOk()
            ->assertSee('class="ui-page-head"', false)
            ->assertSee('data-ui-live-filter', false)
            ->assertSee('class="mk-table-scroll"', false)
            ->assertSee('class="mk-table-foot"', false)
            ->assertSeeText(__('lf.LF_course_enrollment_common_empty'))
            ->assertSeeText(__('lf.LF_course_enrollment_empty_help'))
            ->assertSeeText(__('lf.LF_course_enrollment_common_create'));

        $pagesCss = file_get_contents(resource_path('css/admin/admin-pages.css'));
        $this->assertStringContainsString('.lf-admin-page .badge.course-enrollment-status-badge {', $pagesCss);
        $this->assertStringContainsString('width: 96px;', $pagesCss);
        $this->assertStringContainsString('height: 30px;', $pagesCss);

        $this->get('https://tenant-a.localhost/admin/course-enrollments?keyword=missing')
            ->assertOk()
            ->assertSeeText(__('lf.LF_course_enrollment_filter_empty'))
            ->assertSeeText(__('lf.LF_course_enrollment_filter_empty_help'))
            ->assertSeeText(__('lf.LF_course_enrollment_common_clear_filters'))
            ->assertDontSeeText(__('lf.LF_course_enrollment_common_empty'));
    }

    public function test_index_paginates_ten_and_orders_newest_enrollments_first(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $student = $this->createUser($customerId, 'student');
        $productId = $this->createProduct($customerId, 'Priority Product', 'priority-product');
        $versionId = $this->createVersion($customerId, $admin->id);
        $versionCode = DB::table('core_course_template_versions')->where('id', $versionId)->value('version_code');

        $records = [
            ['status' => 'cancelled', 'created_at' => '2026-07-30 10:00:00'],
            ['status' => 'completed', 'created_at' => '2026-07-28 10:00:00'],
            ['status' => 'active', 'created_at' => '2026-07-24 10:00:00'],
            ['status' => 'pending', 'created_at' => '2026-07-21 10:00:00'],
            ['status' => 'suspended', 'created_at' => '2026-07-26 10:00:00'],
            ['status' => 'expired', 'created_at' => '2026-07-27 10:00:00'],
            ['status' => 'active', 'created_at' => '2026-07-23 10:00:00'],
            ['status' => 'pending', 'created_at' => '2026-07-20 10:00:00'],
            ['status' => 'cancelled', 'created_at' => '2026-07-29 10:00:00'],
            ['status' => 'suspended', 'created_at' => '2026-07-25 10:00:00'],
            ['status' => 'active', 'created_at' => '2026-07-22 10:00:00'],
            ['status' => 'pending', 'created_at' => '2026-07-19 10:00:00'],
        ];

        $idsByStatus = [];
        foreach ($records as $record) {
            $id = $this->createEnrollment($customerId, $student->id, $productId, $versionId, $record['status']);
            DB::table('core_course_enrollments')->where('id', $id)->update([
                'created_at' => $record['created_at'],
            ]);
            $idsByStatus[$record['status']][] = $id;
        }

        $firstResponse = $this->actingAs($admin)
            ->get('https://tenant-a.localhost/admin/course-enrollments?keyword=Priority&per_page=100')
            ->assertOk()
            ->assertSeeText(__('lf.LF_course_enrollment_information_source'))
            ->assertSeeText(__('lf.LF_course_enrollment_information_date'))
            ->assertSeeText(__('lf.LF_course_product_item_common_version_number', ['number' => 1]))
            ->assertSeeText($versionCode)
            ->assertDontSeeText('TOPIK Version')
            ->assertSee('ui-status--inactive', false);
        $firstPage = $firstResponse->viewData('enrollments');

        $this->assertSame(10, $firstPage->perPage());
        $this->assertSame(12, $firstPage->total());
        $this->assertStringContainsString('keyword=Priority', $firstPage->url(2));
        $this->assertStringContainsString('per_page=100', $firstPage->url(2));
        $this->assertSame([
            $idsByStatus['cancelled'][0], $idsByStatus['cancelled'][1],
            $idsByStatus['completed'][0], $idsByStatus['expired'][0],
            $idsByStatus['suspended'][0], $idsByStatus['suspended'][1],
            $idsByStatus['active'][0], $idsByStatus['active'][1], $idsByStatus['active'][2],
            $idsByStatus['pending'][0],
        ], collect($firstPage->items())->pluck('id')->all());

        $secondResponse = $this->actingAs($admin)
            ->get('https://tenant-a.localhost/admin/course-enrollments?keyword=Priority&per_page=100&page=2')
            ->assertOk();
        $secondPage = $secondResponse->viewData('enrollments');

        $this->assertSame(10, $secondPage->perPage());
        $this->assertSame([
            $idsByStatus['pending'][1], $idsByStatus['pending'][2],
        ], collect($secondPage->items())->pluck('id')->all());
    }

    public function test_enrollment_index_filters_and_bulk_selection_markup_use_canonical_contracts(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $student = $this->createUser($customerId, 'student');
        $productId = $this->createProduct($customerId, 'Filter Product', 'filter-product');
        $versionId = $this->createVersion($customerId, $admin->id);
        $activeId = $this->createEnrollment($customerId, $student->id, $productId, $versionId);
        $terminalId = $this->createEnrollment($customerId, $student->id, $productId, $versionId, 'completed');
        DB::table('core_course_enrollments')->where('id', $activeId)->update([
            'source' => 'self_registration', 'enrolled_by' => $admin->id,
            'enrolled_at' => '2026-07-10 10:00:00',
        ]);

        $response = $this->actingAs($admin)->get('https://tenant-a.localhost/admin/course-enrollments?source=self_registration&status=active&product_id='.$productId.'&enrolled_by='.$admin->id.'&enrolled_from=2026-07-10&enrolled_to=2026-07-10')
            ->assertOk()->assertSee('Filter Product')->assertSee('value="self_registration" selected', false)
            ->assertSee('name="product_id"', false)->assertSee('name="course_type"', false)
            ->assertSee('name="enrolled_from"', false)->assertSee('name="enrolled_by"', false)
            ->assertSee('name="enrollment_ids[]"', false)
            ->assertDontSee('bulk-update', false);
        $html = $response->getContent();
        $this->assertStringContainsString('value="'.$activeId.'" x-model="selectedIds"', $html);
        $this->assertStringNotContainsString('value="'.$terminalId.'" x-model="selectedIds"', $html);
        $this->assertStringContainsString('get canSuspend()', $html);
        $this->assertStringContainsString("status === 'active'", $html);
        $this->assertStringContainsString('get canReactivate()', $html);
        $this->assertStringContainsString("status === 'suspended'", $html);
        $this->assertStringContainsString('state.reactivationEligible', $html);
        $this->assertStringContainsString('get canCancel()', $html);
        $this->assertStringContainsString("['pending', 'active', 'suspended'].includes(status)", $html);
        $this->assertStringContainsString('course-enrollment-bulk-action--suspend', $html);
        $this->assertStringContainsString('course-enrollment-bulk-action--reactivate', $html);
        $this->assertStringContainsString('course-enrollment-bulk-action--cancel', $html);
        // The bulk actions sit in the list toolbar (create → bulk actions → export), not in a separate bar.
        $this->assertMatchesRegularExpression('/mk-table-top__actions">.*course-enrollments\/create.*bulk-action--suspend.*bulk-action--reactivate.*bulk-action--cancel.*course-enrollments\/export/s', $html);
        $this->assertStringNotContainsString('ui-enroll-bulkbar', $html);
        $this->assertStringContainsString('<dialog x-ref="lifecycleDialog" class="ui-modal" data-columns="1" aria-labelledby="bulk-lifecycle-title" aria-describedby="bulk-lifecycle-body"', $html);
        // No separate advanced panel: every filter is a field of the foldable bar ("Thêm bộ lọc" opens the ones that do not fit).
        $this->assertStringNotContainsString('advanced_filters', $html);
        $this->assertStringNotContainsString('course-enrollment-advanced-filter-grid', $html);
        $this->assertStringContainsString('mk-tablebar mk-tablebar--filters mk-tablebar--fold', $html);
        $this->assertMatchesRegularExpression('/mk-filter-form.*name="product_id".*name="enrolled_by".*name="source".*name="enrolled_from".*name="enrolled_to".*data-ui-filter-more.*<\/form>/s', $html);
        $this->assertStringContainsString(':aria-busy="submitting"', $html);
        $this->assertStringContainsString("if (this.submitting || (action === 'suspend' && !this.canSuspend)", $html);
        $this->assertStringContainsString('x-ref="lifecycleForm"', $html);
        $this->assertStringContainsString('event.preventDefault(); if (this.submitting) return; const form = event.currentTarget; this.submitting = true;', $html);
        $this->assertStringContainsString(':disabled="submitting || !canReactivate"', $html);
        $this->assertStringContainsString("lifecycleAction === 'cancel' ? 'ui-button ui-button--danger-outline cursor-interaction' : 'ui-button ui-button--primary cursor-interaction'", $html);
        $lifecycleForm = substr($html, strpos($html, 'action="'.route('admin.course-enrollments.bulk-lifecycle').'"'));
        $lifecycleForm = substr($lifecycleForm, 0, strpos($lifecycleForm, '</form>'));
        $this->assertStringNotContainsString('name="status"', $lifecycleForm);
        $indexView = file_get_contents(resource_path('views/course-enrollments/index.blade.php'));
        $this->assertStringContainsString("'reactivate' => ['title' => __('lf.LF_course_enrollment_bulk_reactivate_title')", $indexView);
        // A greyed-out action says why, by tooltip.
        $this->assertStringContainsString(':data-tooltip="canReactivate ? null', $html);

        DB::table('core_course_enrollments')->where('id', $activeId)->update([
            'status' => 'suspended',
            'access_ends_at' => now()->subMinute(),
        ]);
        $expiredAccessResponse = $this->actingAs($admin)
            ->get('https://tenant-a.localhost/admin/course-enrollments?status=suspended')
            ->assertOk();
        $this->assertFalse((bool) $expiredAccessResponse->viewData('enrollments')->getCollection()->first()->reactivation_eligible);

        DB::table('core_course_enrollments')->where('id', $activeId)->update([
            'access_ends_at' => now()->subDay(),
            'review_starts_at' => now()->subDay(),
            'review_ends_at' => now()->addDay(),
        ]);
        $eligibleResponse = $this->actingAs($admin)
            ->get('https://tenant-a.localhost/admin/course-enrollments?status=suspended')
            ->assertOk();
        $this->assertTrue((bool) $eligibleResponse->viewData('enrollments')->getCollection()->first()->reactivation_eligible);

        $this->withSession(['locale' => 'en'])->actingAs($admin)
            ->get('https://tenant-a.localhost/admin/course-enrollments')
            ->assertOk()
            ->assertSeeText('Suspend')
            ->assertSeeText('Reactivate')
            ->assertSeeText('Cancel enrollment');

        $invalidFilterResponse = $this->actingAs($admin)->get('https://tenant-a.localhost/admin/course-enrollments?source=not-real&product_id=999999&enrolled_from=2026-99-99');

        $invalidFilterResponse->assertOk()
            ->assertDontSee('value="not-real" selected', false)
            ->assertDontSee('value="999999" selected', false)
            ->assertSee('name="enrolled_from"', false)
            ->assertSee('value=""', false);
    }

    public function test_bulk_lifecycle_applies_only_canonical_atomic_transitions_and_preserves_binding(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $student = $this->createUser($customerId, 'student');
        $productId = $this->createProduct($customerId, 'Bulk Lifecycle', 'bulk-lifecycle');
        $versionId = $this->createVersion($customerId, $admin->id);

        $activeIds = [
            $this->createEnrollment($customerId, $student->id, $productId, $versionId),
            $this->createEnrollment($customerId, $student->id, $productId, $versionId),
        ];
        $this->from('https://tenant-a.localhost/admin/course-enrollments?status=active')
            ->actingAs($admin)->post('https://tenant-a.localhost/admin/course-enrollments/bulk-lifecycle', [
                'enrollment_ids' => $activeIds,
                'action' => 'suspend',
            ])->assertRedirect('https://tenant-a.localhost/admin/course-enrollments?status=active')
            ->assertSessionHas('success', __('lf.LF_course_enrollment_bulk_lifecycle_suspend_success', ['count' => 2]));
        foreach ($activeIds as $id) {
            $this->assertDatabaseHas('core_course_enrollments', [
                'id' => $id, 'status' => 'suspended', 'product_id' => $productId,
                'version_id' => $versionId, 'source' => 'admin', 'cancelled_at' => null,
            ]);
        }

        $preservedCancelledAt = '2026-07-01 00:00:00';
        DB::table('core_course_enrollments')->where('id', $activeIds[0])->update(['cancelled_at' => $preservedCancelledAt]);
        $this->actingAs($admin)->post('https://tenant-a.localhost/admin/course-enrollments/bulk-lifecycle', [
            'enrollment_ids' => array_reverse($activeIds),
            'action' => 'reactivate',
        ])->assertRedirect();
        $this->assertDatabaseHas('core_course_enrollments', ['id' => $activeIds[0], 'status' => 'active', 'cancelled_at' => $preservedCancelledAt]);
        $this->assertDatabaseHas('core_course_enrollments', ['id' => $activeIds[1], 'status' => 'active', 'cancelled_at' => null]);

        $cancelIds = [
            $this->createEnrollment($customerId, $student->id, $productId, $versionId, 'pending'),
            $this->createEnrollment($customerId, $student->id, $productId, $versionId, 'active'),
            $this->createEnrollment($customerId, $student->id, $productId, $versionId, 'suspended'),
        ];
        $cohortId = $this->createCohort($customerId, $productId, $versionId);
        DB::table('core_course_cohort_students')->insert([
            'customer_id' => $customerId, 'cohort_id' => $cohortId, 'enrollment_id' => $cancelIds[1],
            'product_id' => $productId, 'student_id' => $student->id, 'assigned_by' => $admin->id,
            'joined_at' => now(), 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $progressId = DB::table('core_course_progress')->insertGetId([
            'customer_id' => $customerId, 'enrollment_id' => $cancelIds[1], 'student_id' => $student->id,
            'product_id' => $productId, 'version_id' => $versionId, 'progress_percentage' => 42.50,
            'completed_lessons' => 2, 'total_lessons' => 5, 'completed_activities' => 3,
            'total_activities' => 8, 'required_activities_completed' => 2, 'required_activities_total' => 6,
            'assessment_completed' => 0, 'assessment_total' => 1, 'total_learning_seconds' => 900,
            'last_version_activity_id' => null, 'last_version_lesson_id' => null, 'last_accessed_at' => now(),
            'started_at' => now(), 'completed_at' => null, 'status' => 'in_progress', 'recalculated_at' => null,
            'metadata' => null, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs($admin)->post('https://tenant-a.localhost/admin/course-enrollments/bulk-lifecycle', [
            'enrollment_ids' => $cancelIds,
            'action' => 'cancel',
        ])->assertRedirect()->assertSessionHas('success', __('lf.LF_course_enrollment_bulk_lifecycle_cancel_success', ['count' => 3]));
        foreach ($cancelIds as $id) {
            $this->assertSame('cancelled', DB::table('core_course_enrollments')->where('id', $id)->value('status'));
            $this->assertNotNull(DB::table('core_course_enrollments')->where('id', $id)->value('cancelled_at'));
        }
        $this->assertDatabaseHas('core_course_cohort_students', ['cohort_id' => $cohortId, 'enrollment_id' => $cancelIds[1], 'status' => 'active']);
        $this->assertDatabaseHas('core_course_progress', ['id' => $progressId, 'progress_percentage' => 42.50, 'status' => 'in_progress']);
    }

    public function test_bulk_lifecycle_rejects_stale_cross_tenant_terminal_and_forged_requests_atomically(): void
    {
        $customerId = $this->createTenant();
        $otherCustomerId = $this->createTenant('tenant-b');
        $admin = $this->createUser($customerId, 'customer_admin');
        $otherAdmin = $this->createUser($otherCustomerId, 'customer_admin');
        $student = $this->createUser($customerId, 'student');
        $otherStudent = $this->createUser($otherCustomerId, 'student');
        $productId = $this->createProduct($customerId, 'Atomic Lifecycle', 'atomic-lifecycle');
        $otherProductId = $this->createProduct($otherCustomerId, 'Other Lifecycle', 'other-lifecycle');
        $versionId = $this->createVersion($customerId, $admin->id);
        $otherVersionId = $this->createVersion($otherCustomerId, $otherAdmin->id);
        $activeId = $this->createEnrollment($customerId, $student->id, $productId, $versionId, 'active');
        $suspendedId = $this->createEnrollment($customerId, $student->id, $productId, $versionId, 'suspended');
        $eligibleSuspendedId = $this->createEnrollment($customerId, $student->id, $productId, $versionId, 'suspended');
        $terminalId = $this->createEnrollment($customerId, $student->id, $productId, $versionId, 'completed');
        $otherId = $this->createEnrollment($otherCustomerId, $otherStudent->id, $otherProductId, $otherVersionId, 'active');

        foreach ([[$activeId, $suspendedId], [$activeId, $terminalId], [$activeId, $otherId], [$activeId, 999999]] as $ids) {
            $this->actingAs($admin)->post('https://tenant-a.localhost/admin/course-enrollments/bulk-lifecycle', [
                'enrollment_ids' => $ids, 'action' => 'suspend',
            ])->assertSessionHasErrors('enrollment_ids');
            $this->assertDatabaseHas('core_course_enrollments', ['id' => $activeId, 'status' => 'active']);
        }

        DB::table('core_course_enrollments')->where('id', $suspendedId)->update([
            'access_ends_at' => now()->subDay(),
            'review_starts_at' => now()->subDay(),
            'review_ends_at' => now()->subMinute(),
        ]);
        $this->actingAs($admin)->post('https://tenant-a.localhost/admin/course-enrollments/bulk-lifecycle', [
            'enrollment_ids' => [$suspendedId, $eligibleSuspendedId], 'action' => 'reactivate',
        ])->assertSessionHasErrors('enrollment_ids');
        $this->assertDatabaseHas('core_course_enrollments', ['id' => $eligibleSuspendedId, 'status' => 'suspended']);

        $this->actingAs($admin)->post('https://tenant-a.localhost/admin/course-enrollments/bulk-lifecycle', [
            'enrollment_ids' => [$activeId], 'action' => 'activate', 'status' => 'cancelled',
            'cancelled_at' => now(), 'source_id' => 99,
        ])->assertSessionHasErrors(['action', 'status', 'cancelled_at', 'source_id']);
        $this->actingAs($admin)->post('https://tenant-a.localhost/admin/course-enrollments/bulk-lifecycle', [
            'enrollment_ids' => [], 'action' => 'cancel',
        ])->assertSessionHasErrors('enrollment_ids');
        $this->actingAs($admin)->post('https://tenant-a.localhost/admin/course-enrollments/bulk-lifecycle', [
            'enrollment_ids' => range(1, 101), 'action' => 'cancel',
        ])->assertSessionHasErrors('enrollment_ids');
        $this->assertDatabaseHas('core_course_enrollments', ['id' => $activeId, 'status' => 'active']);
        $this->assertDatabaseHas('core_course_enrollments', ['id' => $otherId, 'status' => 'active']);
    }

    public function test_bulk_lifecycle_normalizes_duplicates_and_competing_replay_fails_without_rewriting_cancelled_at(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $student = $this->createUser($customerId, 'student');
        $productId = $this->createProduct($customerId, 'Replay Lifecycle', 'replay-lifecycle');
        $versionId = $this->createVersion($customerId, $admin->id);
        $id = $this->createEnrollment($customerId, $student->id, $productId, $versionId, 'active');

        $payload = ['enrollment_ids' => [$id, $id], 'action' => 'cancel'];
        $this->actingAs($admin)->post('https://tenant-a.localhost/admin/course-enrollments/bulk-lifecycle', $payload)
            ->assertSessionHas('success', __('lf.LF_course_enrollment_bulk_lifecycle_cancel_success', ['count' => 1]));
        $cancelledAt = DB::table('core_course_enrollments')->where('id', $id)->value('cancelled_at');
        $this->travel(1)->minute();
        $this->actingAs($admin)->post('https://tenant-a.localhost/admin/course-enrollments/bulk-lifecycle', $payload)
            ->assertSessionHasErrors('enrollment_ids');
        $this->assertEquals($cancelledAt, DB::table('core_course_enrollments')->where('id', $id)->value('cancelled_at'));

        $suspendedId = $this->createEnrollment($customerId, $student->id, $productId, $versionId, 'suspended');
        DB::table('core_course_enrollments')->where('id', $suspendedId)->update([
            'access_ends_at' => now()->subDay(),
            'review_starts_at' => now()->subDay(),
            'review_ends_at' => now()->addDay(),
        ]);
        $reactivatePayload = ['enrollment_ids' => [$suspendedId], 'action' => 'reactivate'];
        $this->actingAs($admin)->post('https://tenant-a.localhost/admin/course-enrollments/bulk-lifecycle', $reactivatePayload)
            ->assertSessionHas('success', __('lf.LF_course_enrollment_bulk_lifecycle_reactivate_success', ['count' => 1]));
        $this->actingAs($admin)->post('https://tenant-a.localhost/admin/course-enrollments/bulk-lifecycle', $reactivatePayload)
            ->assertSessionHasErrors('enrollment_ids');
        $this->assertDatabaseHas('core_course_enrollments', ['id' => $suspendedId, 'status' => 'active']);
    }

    public function test_search_endpoints_are_tenant_scoped_and_products_include_version_summary(): void
    {
        $customerId = $this->createTenant();
        $otherCustomerId = $this->createTenant('tenant-b');
        $admin = $this->createUser($customerId, 'customer_admin');
        $student = $this->createUser($customerId, 'student');
        $otherStudent = $this->createUser($otherCustomerId, 'student');
        $productId = $this->createProduct($customerId, 'Eligible TOPIK', 'eligible-topik');
        DB::table('core_course_products')->where('id', $productId)->update([
            'review_duration_days' => 7,
        ]);
        $versionId = $this->createVersion($customerId, $admin->id, title: 'Eligible Version');
        $this->createProductItem($customerId, $productId, $versionId);

        $studentSearch = $this->actingAs($admin)
            ->getJson('https://tenant-a.localhost/admin/course-enrollments/students/search?q=student')
            ->assertOk()
            ->assertJsonFragment(['id' => $student->id, 'email' => $student->email])
            ->assertJsonMissing(['email' => $otherStudent->email]);
        $this->assertSame(10, $studentSearch->json('pagination.per_page'));

        $productSearch = $this->actingAs($admin)
            ->getJson('https://tenant-a.localhost/admin/course-enrollments/products/search?q=eligible')
            ->assertOk()
            ->assertJsonFragment([
                'id' => $productId,
                'title' => 'Eligible TOPIK',
                'code' => 'ELIGIBLE-TOPIK',
                'supports_review' => true,
                'lesson_count' => 0,
                'activity_count' => 0,
            ]);
        $this->assertSame(10, $productSearch->json('pagination.per_page'));
    }

    public function test_product_search_classifies_every_selected_student_and_stably_sorts_the_current_page(): void
    {
        $customerId = $this->createTenant();
        $otherCustomerId = $this->createTenant('tenant-b');
        $admin = $this->createUser($customerId, 'customer_admin');
        $studentA = $this->createUser($customerId, 'student');
        $studentB = $this->createUser($customerId, 'student');
        $otherStudent = $this->createUser($otherCustomerId, 'student');
        $products = collect([
            'Alpha Product' => 'alpha-product',
            'Beta Product' => 'beta-product',
            'Gamma Product' => 'gamma-product',
        ])->mapWithKeys(function (string $slug, string $title) use ($customerId, $admin): array {
            $productId = $this->createProduct($customerId, $title, $slug);
            $versionId = $this->createVersion($customerId, $admin->id, title: $title);
            $this->createProductItem($customerId, $productId, $versionId);

            return [$title => ['product' => $productId, 'version' => $versionId]];
        });
        $this->createEnrollment($customerId, $studentA->id, $products['Beta Product']['product'], $products['Beta Product']['version']);
        $this->createEnrollment($customerId, $studentB->id, $products['Gamma Product']['product'], $products['Gamma Product']['version']);

        $oneStudent = $this->actingAs($admin)->getJson(
            'https://tenant-a.localhost/admin/course-enrollments/products/search?student_ids[]='.$studentA->id
        )->assertOk();
        $this->assertSame(['Alpha Product', 'Gamma Product'], collect($oneStudent->json('data'))->pluck('title')->all());
        $this->assertSame(['eligible', 'eligible'], collect($oneStudent->json('data'))->pluck('eligibility')->all());
        $this->assertSame(['Beta Product'], collect($oneStudent->json('ineligible.data'))->pluck('title')->all());
        $this->assertSame(1, $oneStudent->json('ineligible.data.0.invalid_pair_count'));
        $this->assertSame(['eligible' => 2, 'ineligible' => 1], $oneStudent->json('counts'));

        $selectedOffPage = $this->actingAs($admin)->getJson(
            'https://tenant-a.localhost/admin/course-enrollments/products/search?q=Alpha&student_ids[]='.$studentA->id.'&selected_product_ids[]='.$products['Beta Product']['product']
        )->assertOk();
        $this->assertSame('ineligible', $selectedOffPage->json('selected_eligibility.'.$products['Beta Product']['product'].'.eligibility'));

        $manyStudents = $this->actingAs($admin)->getJson(
            'https://tenant-a.localhost/admin/course-enrollments/products/search?student_ids[]='.$studentA->id.'&student_ids[]='.$studentB->id
        )->assertOk();
        $this->assertSame(['Alpha Product'], collect($manyStudents->json('data'))->pluck('title')->all());
        $this->assertSame(['Beta Product', 'Gamma Product'], collect($manyStudents->json('ineligible.data'))->pluck('title')->all());
        $this->assertSame(2, $manyStudents->json('data.0.valid_pair_count'));

        $this->actingAs($admin)->getJson(
            'https://tenant-a.localhost/admin/course-enrollments/products/search?student_ids[]='.$otherStudent->id
        )->assertUnprocessable();
    }

    public function test_admin_create_derives_authority_and_validates_time_windows(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $student = $this->createUser($customerId, 'student');
        $productId = $this->createProduct($customerId, 'Secure Product', 'secure-product');
        $versionId = $this->createVersion($customerId, $admin->id);
        $this->createProductItem($customerId, $productId, $versionId);

        $preflight = 'https://tenant-a.localhost/admin/course-enrollments/bulk/preflight';
        $this->actingAs($admin)
            ->postJson($preflight, [
                'student_ids' => [$student->id], 'product_ids' => [$productId],
                'configuration' => $this->bulkConfiguration(),
                'source' => 'api',
                'status' => 'completed',
                'enrolled_at' => '2000-01-01 00:00:00',
                'version_id' => 999,
            ])
            ->assertJsonValidationErrors(['source', 'status', 'enrolled_at', 'version_id']);

        $this->actingAs($admin)
            ->postJson($preflight, [
                'student_ids' => [$student->id], 'product_ids' => [$productId],
                'configuration' => $this->bulkConfiguration([
                    'access_starts_at' => '2026-08-02 10:00:00',
                    'access_ends_at' => '2026-08-01 10:00:00',
                    'review_starts_at' => '2026-09-02 10:00:00',
                    'review_ends_at' => '2026-09-01 10:00:00',
                ]),
            ])
            ->assertJsonValidationErrors([
                'configuration.access_starts_at', 'configuration.access_ends_at',
                'configuration.review_starts_at', 'configuration.review_ends_at',
            ]);

        $this->enrollPair($admin, $student->id, $productId, ['notes' => 'Internal only']);

        $this->assertDatabaseHas('core_course_enrollments', [
            'student_id' => $student->id,
            'product_id' => $productId,
            'version_id' => $versionId,
            'source' => 'admin',
            'source_id' => null,
            'status' => 'active',
            'notes' => 'Internal only',
        ]);
        $this->assertDatabaseCount('core_course_cohort_students', 0);
    }

    public function test_multiple_active_product_items_are_not_eligible_for_enrollment(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $student = $this->createUser($customerId, 'student');
        $productId = $this->createProduct($customerId, 'Ambiguous Product', 'ambiguous-product');
        $versionA = $this->createVersion($customerId, $admin->id, title: 'Version A');
        $versionB = $this->createVersion($customerId, $admin->id, title: 'Version B');
        $this->createProductItem($customerId, $productId, $versionA);
        $this->createProductItem($customerId, $productId, $versionB, sortOrder: 1);

        $this->assertPairRefused($admin, $student->id, $productId);

        $this->actingAs($admin)
            ->getJson('https://tenant-a.localhost/admin/course-enrollments/products/search?q=ambiguous')
            ->assertOk()
            ->assertJsonMissing(['id' => $productId]);
        $this->assertDatabaseCount('core_course_enrollments', 0);
    }

    public function test_product_item_and_version_template_mismatch_is_rejected_by_single_and_bulk(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $student = $this->createUser($customerId, 'student');
        $productId = $this->createProduct($customerId, 'Corrupt Binding', 'corrupt-binding');
        $versionId = $this->createVersion($customerId, $admin->id);
        $itemId = $this->createProductItem($customerId, $productId, $versionId);
        $otherTemplateId = $this->createTemplate($customerId, $admin->id, 'Other Template');
        DB::table('core_course_product_items')->where('id', $itemId)->update([
            'template_id' => $otherTemplateId,
        ]);

        $this->actingAs($admin)->postJson('https://tenant-a.localhost/admin/course-enrollments/bulk/preflight', [
            'student_ids' => [$student->id], 'product_ids' => [$productId],
            'reenrollment_confirmations' => [], 'configuration' => $this->bulkConfiguration(),
            'finalize' => true,
        ])->assertOk()->assertJson(['valid' => false, 'submission_token' => null]);
        $this->assertDatabaseCount('core_course_enrollments', 0);
    }

    public function test_enrollment_ui_explains_preview_and_locked_historical_version(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $student = $this->createUser($customerId, 'student');
        $productId = $this->createProduct($customerId, 'Locked Product', 'locked-product');
        $versionId = $this->createVersion($customerId, $admin->id, versionNumber: 7);
        $this->createProductItem($customerId, $productId, $versionId);
        $enrollmentId = $this->createEnrollment($customerId, $student->id, $productId, $versionId);

        $this->actingAs($admin)->get('https://tenant-a.localhost/admin/course-enrollments/create')
            ->assertOk()->assertSeeText(__('lf.LF_bulk_enrollment_design_version_locked'));
        foreach (['show'] as $page) {
            $url = 'https://tenant-a.localhost/admin/course-enrollments/'.$enrollmentId;
            $this->actingAs($admin)->get($url)->assertOk()
                ->assertSeeInOrder([
                    __('lf.LF_course_enrollment_common_product'),
                    __('lf.LF_course_enrollment_locked_version_label'),
                    __('lf.LF_course_enrollment_common_frozen_help'),
                ])
                ->assertSeeText(__('lf.LF_course_enrollment_common_frozen_help'))
                ->assertSeeText(__('lf.LF_course_enrollment_locked_version_label'))
                ->assertDontSeeText(__('lf.LF_course_enrollment_locked_badge'))
                ->assertDontSeeText(__('lf.LF_course_enrollment_locked_history_help', ['number' => 7]))
                ->assertDontSeeText('Học viên, sản phẩm và phiên bản đã phát hành được khóa cho ghi danh này và không thể chỉnh sửa.')
                ->assertDontSee('name="product_id"', false)
                ->assertDontSee('name="version_id"', false);
        }
    }

    public function test_detail_shows_real_learning_access_by_course_type(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $student = $this->createUser($customerId, 'student');
        $productId = $this->createProduct($customerId, 'Detail Product', 'detail-product');
        $versionId = $this->createVersion($customerId, $admin->id);
        $this->createProductItem($customerId, $productId, $versionId);
        $enrollmentId = $this->createEnrollment($customerId, $student->id, $productId, $versionId);
        $url = "https://tenant-a.localhost/admin/course-enrollments/{$enrollmentId}";

        // A class-based course without a class: the student cannot learn and the page says so.
        DB::table('core_course_template_versions')->where('id', $versionId)->update(['course_type_snapshot' => 'blended']);
        $this->actingAs($admin)->get($url)->assertOk()
            ->assertSee('data-enrollment-no-class', false)
            ->assertSeeText(__('lf.LF_course_enrollment_detail_no_class'))
            ->assertDontSeeText(__('lf.LF_bulk_enrollment_access_unlimited'));

        // Self-paced after its window: still stored as active, shown as ended, and a suspended one cannot be reactivated.
        DB::table('core_course_template_versions')->where('id', $versionId)->update(['course_type_snapshot' => 'self_paced']);
        DB::table('core_course_enrollments')->where('id', $enrollmentId)->update([
            'access_starts_at' => now()->subDays(40), 'access_ends_at' => now()->subDays(20),
            'review_starts_at' => now()->subDays(20), 'review_ends_at' => now()->subDays(10),
        ]);
        $this->actingAs($admin)->get($url)->assertOk()
            ->assertSeeText(__('lf.LF_course_enrollment_learning_ended'))
            ->assertDontSee('data-enrollment-no-class', false);
        $this->actingAs($admin)->get('https://tenant-a.localhost/admin/course-enrollments')->assertOk()
            ->assertSeeText(__('lf.LF_course_enrollment_learning_ended'));

        DB::table('core_course_enrollments')->where('id', $enrollmentId)->update(['status' => 'suspended']);
        $this->actingAs($admin)->get($url)->assertOk()
            ->assertSee('data-tooltip="'.e(__('lf.LF_course_enrollment_lifecycle_activation_ineligible')).'"', false)
            ->assertDontSee('action="'.$url.'/reactivate"', false);

        // An earlier cycle is linked from the re-enrollment.
        DB::table('core_course_enrollments')->where('id', $enrollmentId)->update(['status' => 'cancelled', 'cancelled_at' => now()]);
        $next = $this->createEnrollment($customerId, $student->id, $productId, $versionId);
        $this->actingAs($admin)->get("https://tenant-a.localhost/admin/course-enrollments/{$next}")->assertOk()
            ->assertSee('href="'.$url.'"', false)
            ->assertSeeText(__('lf.LF_course_enrollment_detail_reenrolled_from', ['id' => EnrollmentCode::format($enrollmentId)]));
    }

    public function test_edit_is_a_popup_that_saves_as_json_and_a_direct_link_lands_on_the_detail_page(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $student = $this->createUser($customerId, 'student');
        $productId = $this->createProduct($customerId, 'Popup Product', 'popup-product');
        $versionId = $this->createVersion($customerId, $admin->id);
        $this->createProductItem($customerId, $productId, $versionId);
        $enrollmentId = $this->createEnrollment($customerId, $student->id, $productId, $versionId);
        $detail = "https://tenant-a.localhost/admin/course-enrollments/{$enrollmentId}";

        $this->actingAs($admin)->get($detail.'/edit')->assertRedirect($detail);
        $this->actingAs($admin)->get($detail)->assertOk()
            ->assertSee('data-url="'.$detail.'/edit"', false)
            ->assertSee('aria-labelledby="enrollment-dialog-title"', false);
        $this->actingAs($admin)->get('https://tenant-a.localhost/admin/course-enrollments')->assertOk()
            ->assertSee('data-url="'.$detail.'/edit"', false)
            ->assertSee('aria-labelledby="enrollment-dialog-title"', false);
        $this->actingAs($admin)->get($detail.'/edit', ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()
            ->assertSee('class="ui-modal__form"', false)
            ->assertSee('name="notes"', false)
            ->assertDontSee('name="product_id"', false)
            ->assertDontSee('name="version_id"', false);

        $list = 'https://tenant-a.localhost/admin/course-enrollments?keyword=Popup';
        $this->actingAs($admin)->from($list)->putJson($detail, ['notes' => 'From the popup'])
            ->assertOk()->assertJsonPath('redirect', $list);
        $this->assertDatabaseHas('core_course_enrollments', ['id' => $enrollmentId, 'notes' => 'From the popup']);

        $this->actingAs($admin)->putJson($detail, ['notes' => ['not', 'text']])
            ->assertUnprocessable()->assertJsonValidationErrors('notes');
    }

    public function test_registration_boundaries_are_inclusive_and_projected_windows_are_frozen(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $students = collect(range(1, 5))->map(fn () => $this->createUser($customerId, 'student'));
        $productId = $this->createProduct($customerId, 'Timed Product', 'timed-product');
        $this->createProductItem($customerId, $productId, $this->createVersion($customerId, $admin->id));
        DB::table('core_course_products')->where('id', $productId)->update([
            'registration_starts_at' => '2026-08-10 09:00:00',
            'registration_ends_at' => '2026-08-12 09:00:00',
            'access_duration_days' => 30,
            'review_duration_days' => 5,
        ]);

        try {
            Carbon::setTestNow('2026-08-10 08:59:59');
            $this->assertPairRefused($admin, $students[0]->id, $productId);

            Carbon::setTestNow('2026-08-10 09:00:00');
            $this->enrollPair($admin, $students[1]->id, $productId);

            Carbon::setTestNow('2026-08-12 09:00:00');
            $this->enrollPair($admin, $students[2]->id, $productId);

            Carbon::setTestNow('2026-08-12 09:00:01');
            $this->assertPairRefused($admin, $students[3]->id, $productId);

            Carbon::setTestNow('2026-08-20 09:00:00');
            $this->enrollPair($admin, $students[4]->id, $productId, ['enrolled_at' => '2026-08-11 10:30:00']);
        } finally {
            Carbon::setTestNow();
        }

        $this->assertDatabaseHas('core_course_enrollments', [
            'student_id' => $students[4]->id,
            'product_id' => $productId,
            'enrolled_at' => '2026-08-11 10:30:00',
        ]);

        $enrollment = DB::table('core_course_enrollments')->where('student_id', $students[1]->id)->first();
        $this->assertSame('2026-08-10 09:00:00', $enrollment->access_starts_at);
        $this->assertSame('2026-09-09 09:00:00', $enrollment->access_ends_at);
        $this->assertSame($enrollment->access_ends_at, $enrollment->review_starts_at);
        $this->assertSame('2026-09-14 09:00:00', $enrollment->review_ends_at);

        DB::table('core_course_products')->where('id', $productId)->update([
            'access_duration_days' => 60, 'review_duration_days' => 10,
        ]);
        $frozen = DB::table('core_course_enrollments')->where('id', $enrollment->id)->first();
        $this->assertSame($enrollment->access_ends_at, $frozen->access_ends_at);
        $this->assertSame($enrollment->review_ends_at, $frozen->review_ends_at);
    }

    public function test_registration_configuration_fails_closed_and_runtime_windows_are_half_open(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $student = $this->createUser($customerId, 'student');
        $productId = $this->createProduct($customerId, 'Invalid Window', 'invalid-window');
        $this->createProductItem($customerId, $productId, $this->createVersion($customerId, $admin->id));
        DB::table('core_course_products')->where('id', $productId)->update([
            'registration_starts_at' => now()->subDay(), 'registration_ends_at' => null,
        ]);

        $this->assertPairRefused($admin, $student->id, $productId);

        $policy = app(CourseEnrollmentLifecycleService::class);
        $enrollment = (object) [
            'access_starts_at' => '2026-08-01 00:00:00',
            'access_ends_at' => '2026-08-02 00:00:00',
            'review_starts_at' => '2026-08-02 00:00:00',
            'review_ends_at' => '2026-08-03 00:00:00',
        ];
        $this->assertTrue($policy->allowsLearningAccessAt($enrollment, Carbon::parse('2026-08-01 00:00:00')));
        $this->assertTrue($policy->allowsLearningAccessAt($enrollment, Carbon::parse('2026-08-02 00:00:00')));
        $this->assertFalse($policy->allowsLearningAccessAt($enrollment, Carbon::parse('2026-08-03 00:00:00')));
    }

    public function test_offering_aware_policy_rejects_invalid_self_paced_and_allows_live_with_null_windows_in_single_and_bulk(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $singleStudent = $this->createUser($customerId, 'student');
        $bulkStudent = $this->createUser($customerId, 'student');
        $outsideStudent = $this->createUser($customerId, 'student');

        $selfPacedId = $this->createProduct($customerId, 'Invalid Self Paced', 'invalid-self-paced');
        $selfPacedVersionId = $this->createVersion($customerId, $admin->id);
        $this->createProductItem($customerId, $selfPacedId, $selfPacedVersionId);
        DB::table('core_course_products')->where('id', $selfPacedId)->update([
            'access_duration_days' => null,
        ]);

        $this->assertPairRefused($admin, $singleStudent->id, $selfPacedId, ['enrolled_at' => '2026-08-10 09:00:00']);

        $liveId = $this->createProduct($customerId, 'Live Product', 'live-product');
        $liveVersionId = $this->createVersion($customerId, $admin->id);
        $this->createProductItem($customerId, $liveId, $liveVersionId);
        DB::table('core_course_template_versions')->where('id', $liveVersionId)->update([
            'course_type_snapshot' => 'scheduled',
            'lesson_count_snapshot' => 99,
            'estimated_lesson_count_snapshot' => 120,
        ]);
        DB::table('core_course_products')->where('id', $liveId)->update([
            'access_duration_days' => null,
            'review_duration_days' => null,
            'registration_starts_at' => '2026-08-01 00:00:00',
            'registration_ends_at' => '2026-08-31 23:59:59',
        ]);

        $this->enrollPair($admin, $singleStudent->id, $liveId, ['enrolled_at' => '2026-08-10 09:00:00']);

        $singleEnrollment = DB::table('core_course_enrollments')
            ->where('student_id', $singleStudent->id)->where('product_id', $liveId)->first();
        $this->assertSame($liveVersionId, (int) $singleEnrollment->version_id);
        foreach ([
            'access_duration_days', 'review_duration_days',
            'access_starts_at', 'access_ends_at', 'review_starts_at', 'review_ends_at',
        ] as $field) {
            $this->assertNull($singleEnrollment->{$field}, $field.' must remain null for live enrollment');
        }

        $this->actingAs($admin)
            ->get('https://tenant-a.localhost/admin/course-enrollments/'.$singleEnrollment->id.'/edit', ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertSee('name="enrolled_at"', false)
            ->assertDontSeeText(__('lf.LF_course_enrollment_legacy_duration_missing'));
        $this->actingAs($admin)->put(
            'https://tenant-a.localhost/admin/course-enrollments/'.$singleEnrollment->id,
            ['enrolled_at' => '2026-08-11 09:00:00']
        )->assertRedirect();
        $reprojectedLive = DB::table('core_course_enrollments')->where('id', $singleEnrollment->id)->first();
        $this->assertSame($liveVersionId, (int) $reprojectedLive->version_id);
        $this->assertSame('2026-08-11 09:00:00', $reprojectedLive->enrolled_at);
        foreach ([
            'access_duration_days', 'review_duration_days',
            'access_starts_at', 'access_ends_at', 'review_starts_at', 'review_ends_at',
        ] as $field) {
            $this->assertNull($reprojectedLive->{$field});
        }

        $this->assertPairRefused($admin, $outsideStudent->id, $liveId, ['enrolled_at' => '2026-09-01 00:00:00']);

        $configuration = $this->bulkConfiguration(['enrolled_at' => '2026-08-10 09:00:00']);
        $preflight = $this->actingAs($admin)->postJson('https://tenant-a.localhost/admin/course-enrollments/bulk/preflight', [
            'student_ids' => [$bulkStudent->id],
            'product_ids' => [$liveId],
            'reenrollment_confirmations' => [],
            'configuration' => $configuration,
        ])->assertOk()->assertJson(['valid' => true]);
        foreach ([
            'access_duration_days', 'review_duration_days',
            'access_starts_at', 'access_ends_at', 'review_starts_at', 'review_ends_at',
        ] as $field) {
            $this->assertNull($preflight->json('pairs.0.time_windows.'.$field));
        }

        $token = $this->prepareBulkSubmission($admin, [$bulkStudent->id], [$liveId], [], $configuration);
        $this->actingAs($admin)->post(
            'https://tenant-a.localhost/admin/course-enrollments/bulk',
            $this->bulkStoreData([$bulkStudent->id], [$liveId], $token, [], $configuration)
        )->assertRedirect();
        $bulkEnrollment = DB::table('core_course_enrollments')
            ->where('student_id', $bulkStudent->id)->where('product_id', $liveId)->first();
        $this->assertSame($liveVersionId, (int) $bulkEnrollment->version_id);
        $this->assertNull($bulkEnrollment->access_duration_days);
        $this->assertNull($bulkEnrollment->access_ends_at);

        $policySource = file_get_contents(app_path('Services/CourseEnrollmentLifecycleService.php'));
        foreach (['core_course_cohorts', 'core_liveclass_', 'core_course_template_version_lessons'] as $forbiddenSource) {
            $this->assertStringNotContainsString($forbiddenSource, $policySource);
        }
    }

    public function test_all_creation_sources_use_the_same_live_duration_policy(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $liveId = $this->createProduct($customerId, 'Shared Live Policy', 'shared-live-policy');
        $versionId = $this->createVersion($customerId, $admin->id);
        $this->createProductItem($customerId, $liveId, $versionId);
        DB::table('core_course_template_versions')->where('id', $versionId)->update(['course_type_snapshot' => 'scheduled']);
        DB::table('core_course_products')->where('id', $liveId)->update([
            'access_duration_days' => null,
            'review_duration_days' => null,
        ]);

        $creation = app(EnrollmentCreationAction::class);
        foreach (['admin', 'teacher', 'self_registration', 'purchase', 'promotion', 'import', 'api'] as $source) {
            $student = $this->createUser($customerId, 'student');
            $enrollmentId = $creation->create($customerId, $admin->id, [
                'student_id' => $student->id,
                'product_id' => $liveId,
                'enrolled_at' => '2026-08-10 09:00:00',
            ], $source, 1000 + $student->id);
            $enrollment = DB::table('core_course_enrollments')->where('id', $enrollmentId)->first();

            $this->assertSame($source, $enrollment->source);
            $this->assertSame($versionId, (int) $enrollment->version_id);
            foreach ([
                'access_duration_days', 'review_duration_days',
                'access_starts_at', 'access_ends_at', 'review_starts_at', 'review_ends_at',
            ] as $field) {
                $this->assertNull($enrollment->{$field}, $source.' must use the shared live policy');
            }
        }
    }

    public function test_an_enrollment_date_whose_window_has_already_ended_is_refused_and_offsets_are_read_locally(): void
    {
        Carbon::setTestNow('2026-11-10 09:00:00');
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $student = $this->createUser($customerId, 'student');
        $productId = $this->createProduct($customerId, 'Typo Product', 'typo-product');
        $this->createProductItem($customerId, $productId, $this->createVersion($customerId, $admin->id));
        DB::table('core_course_products')->where('id', $productId)->update(['access_duration_days' => 30, 'review_duration_days' => null]);
        $preflight = 'https://tenant-a.localhost/admin/course-enrollments/bulk/preflight';

        // 2025 typed instead of 2026: the 30 days ended long ago, so it would be expired at once.
        $this->assertPairRefused($admin, $student->id, $productId, ['enrolled_at' => '2025-11-10 09:00:00']);
        // Out of range years are a field error, never a DATETIME overflow.
        foreach (['9999-01-01 00:00:00', '1999-12-31 23:59:59'] as $outOfRange) {
            $this->actingAs($admin)->postJson($preflight, [
                'student_ids' => [$student->id], 'product_ids' => [$productId],
                'configuration' => $this->bulkConfiguration(['enrolled_at' => $outOfRange]),
            ])->assertUnprocessable()->assertJsonValidationErrors('configuration.enrolled_at');
            $this->actingAs($admin)->getJson('https://tenant-a.localhost/admin/course-enrollments/products/search?'
                .http_build_query(['student_ids' => [$student->id], 'enrolled_at' => $outOfRange]))
                ->assertUnprocessable()->assertJsonValidationErrors('enrolled_at');
        }
        $this->assertSame(0, DB::table('core_course_enrollments')->count());

        // A moment sent with an offset is stored as the same instant in app-timezone wall clock.
        $this->enrollPair($admin, $student->id, $productId, ['enrolled_at' => '2026-11-10T02:00:00Z']);
        $this->assertSame('2026-11-10 09:00:00', DB::table('core_course_enrollments')->value('enrolled_at'));
    }

    public function test_selected_enrollment_date_snapshots_durations_and_edit_reprojects_from_snapshots(): void
    {
        // The dates below are in the past now; the windows they project must still be open.
        Carbon::setTestNow('2026-08-01 08:00:00');
        $this->assertTrue(Schema::hasColumns('core_course_enrollments', [
            'access_duration_days', 'review_duration_days',
        ]));
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $student = $this->createUser($customerId, 'student');
        $productId = $this->createProduct($customerId, 'Snapshot Product', 'snapshot-product');
        $this->createProductItem($customerId, $productId, $this->createVersion($customerId, $admin->id));
        DB::table('core_course_products')->where('id', $productId)->update([
            'registration_starts_at' => '2026-07-01 00:00:00',
            'registration_ends_at' => '2026-12-31 23:59:59',
            'access_duration_days' => 30,
            'review_duration_days' => 5,
        ]);

        $this->enrollPair($admin, $student->id, $productId, ['enrolled_at' => '2026-08-05 10:00:00']);

        $enrollment = DB::table('core_course_enrollments')->where('student_id', $student->id)->first();
        $this->assertSame(30, $enrollment->access_duration_days);
        $this->assertSame(5, $enrollment->review_duration_days);
        $this->assertSame('2026-08-05 10:00:00', $enrollment->access_starts_at);

        $this->actingAs($admin)
            ->get('https://tenant-a.localhost/admin/course-enrollments/'.$enrollment->id.'/edit', ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertSee('course-enrollment-time-impact', false)
            ->assertSee('id="enrolled_at" type="datetime-local" name="enrolled_at"', false)
            ->assertDontSee('enrollment-edit-access-window', false)
            ->assertDontSee('enrollment-edit-review-window', false)
            ->assertSeeText(__('lf.LF_course_enrollment_time_impact_title'))
            ->assertSeeText(__('lf.LF_course_enrollment_time_impact_durations', [
                'access' => 30,
                'review' => 5,
            ]))
            ->assertSeeText(__('lf.LF_course_enrollment_time_impact_unchanged'));

        DB::table('core_course_products')->where('id', $productId)->update([
            'access_duration_days' => 60,
            'review_duration_days' => 10,
        ]);
        $this->actingAs($admin)->put('https://tenant-a.localhost/admin/course-enrollments/'.$enrollment->id, [
            'enrolled_at' => '2026-08-10 10:00:00',
            'notes' => 'Changed date',
        ])->assertRedirect();

        $updated = DB::table('core_course_enrollments')->where('id', $enrollment->id)->first();
        $this->assertSame(30, $updated->access_duration_days);
        $this->assertSame(5, $updated->review_duration_days);
        $this->assertSame('2026-08-10 10:00:00', $updated->access_starts_at);
        $this->assertSame('2026-09-09 10:00:00', $updated->access_ends_at);
        $this->assertSame('2026-09-09 10:00:00', $updated->review_starts_at);
        $this->assertSame('2026-09-14 10:00:00', $updated->review_ends_at);

        $this->actingAs($admin)->put('https://tenant-a.localhost/admin/course-enrollments/'.$enrollment->id, [
            'enrolled_at' => '2027-01-01 00:00:00',
        ])->assertSessionHasErrors('enrolled_at');
        $this->assertSame('2026-08-10 10:00:00', DB::table('core_course_enrollments')->where('id', $enrollment->id)->value('enrolled_at'));
    }

    public function test_legacy_enrollment_cannot_change_enrollment_date_and_product_search_uses_selected_date(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $student = $this->createUser($customerId, 'student');
        $productId = $this->createProduct($customerId, 'Dated Product', 'dated-product');
        $versionId = $this->createVersion($customerId, $admin->id);
        $this->createProductItem($customerId, $productId, $versionId);
        DB::table('core_course_products')->where('id', $productId)->update([
            'registration_starts_at' => '2026-08-10 09:00:00',
            'registration_ends_at' => '2026-08-12 09:00:00',
        ]);
        $legacyId = $this->createEnrollment($customerId, $student->id, $productId, $versionId);

        $this->actingAs($admin)->put('https://tenant-a.localhost/admin/course-enrollments/'.$legacyId, [
            'enrolled_at' => '2026-08-11 09:00:00',
        ])->assertSessionHasErrors('enrolled_at');

        $inside = $this->actingAs($admin)->getJson(
            'https://tenant-a.localhost/admin/course-enrollments/products/search?student_ids[]='.$student->id.'&enrolled_at=2026-08-11%2009:00:00'
        )->assertOk();
        $outside = $this->actingAs($admin)->getJson(
            'https://tenant-a.localhost/admin/course-enrollments/products/search?student_ids[]='.$student->id.'&selected_product_ids[]='.$productId.'&enrolled_at=2026-08-13%2009:00:00'
        )->assertOk();
        $this->assertFalse($inside->json('ineligible.data.0.outside_registration_window'));
        $this->assertTrue($outside->json('ineligible.data.0.outside_registration_window'));
        $this->assertSame('open', $inside->json('ineligible.data.0.registration_window.status'));
        $this->assertSame('ended', $outside->json('ineligible.data.0.registration_window.status'));
        $this->assertStringStartsWith('2026-08-10T09:00:00', $inside->json('ineligible.data.0.registration_window.starts_at'));
        $this->assertStringStartsWith('2026-08-12T09:00:00', $inside->json('ineligible.data.0.registration_window.ends_at'));
        $this->assertStringContainsString('13/08/2026 09:00', $outside->json('ineligible.data.0.invalid_pairs.0.reason'));
        $this->assertSame('ineligible', $outside->json('selected_eligibility.'.$productId.'.eligibility'));
    }

    public function test_a_notes_only_save_from_the_minute_precision_popup_keeps_the_stored_moment(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $student = $this->createUser($customerId, 'student');
        $productId = $this->createProduct($customerId, 'Minute Product', 'minute-product');
        $versionId = $this->createVersion($customerId, $admin->id);
        $this->createProductItem($customerId, $productId, $versionId);
        $enrollmentId = $this->createEnrollment($customerId, $student->id, $productId, $versionId);
        DB::table('core_course_enrollments')->where('id', $enrollmentId)->update([
            'enrolled_at' => '2026-08-05 10:00:37', 'access_starts_at' => '2026-08-05 10:00:37',
            'access_ends_at' => '2026-09-04 10:00:37', 'access_duration_days' => 30,
        ]);
        // A re-projection would now be refused, so only an unchanged date can save.
        DB::table('core_course_products')->where('id', $productId)->update(['status' => 'inactive']);

        $this->actingAs($admin)->putJson('https://tenant-a.localhost/admin/course-enrollments/'.$enrollmentId, [
            'enrolled_at' => '2026-08-05T10:00', 'notes' => 'Only the note changed.',
        ])->assertOk();

        $saved = DB::table('core_course_enrollments')->where('id', $enrollmentId)->first();
        $this->assertSame('Only the note changed.', $saved->notes);
        $this->assertSame('2026-08-05 10:00:37', $saved->enrolled_at);
        $this->assertSame('2026-09-04 10:00:37', $saved->access_ends_at);

        $this->actingAs($admin)->putJson('https://tenant-a.localhost/admin/course-enrollments/'.$enrollmentId, [
            'enrolled_at' => '2026-08-05T10:01', 'notes' => 'Date moved.',
        ])->assertUnprocessable()->assertJsonValidationErrors('enrolled_at');
    }

    public function test_product_search_checks_a_bounded_number_of_products(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $student = $this->createUser($customerId, 'student');
        $limit = CourseEnrollmentController::PRODUCT_SEARCH_LIMIT;
        foreach (range(1, $limit + 1) as $index) {
            $productId = $this->createProduct($customerId, sprintf('Capped %03d', $index), sprintf('capped-%03d', $index));
            $this->createProductItem($customerId, $productId, $this->createVersion($customerId, $admin->id, title: 'Capped '.$index));
        }
        $search = 'https://tenant-a.localhost/admin/course-enrollments/products/search?';

        $capped = $this->actingAs($admin)->getJson($search.http_build_query(['q' => 'Capped', 'student_ids' => [$student->id]]))
            ->assertOk()->assertJson(['limited' => true]);
        $this->assertSame($limit, $capped->json('counts.eligible') + $capped->json('counts.ineligible'));
        $this->assertSame('Capped 001', $capped->json('data.0.title'));
        $this->actingAs($admin)->getJson($search.http_build_query(['q' => 'Capped 05']))
            ->assertOk()->assertJson(['limited' => false, 'counts' => ['eligible' => 2]]);
    }

    public function test_product_search_bounds_selected_products_by_the_pair_limit(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $students = collect(range(1, 2))->map(fn () => $this->createUser($customerId, 'student'));
        $search = 'https://tenant-a.localhost/admin/course-enrollments/products/search?';
        $studentIds = $students->pluck('id')->all();

        $this->actingAs($admin)->getJson($search.http_build_query(['student_ids' => $studentIds, 'selected_product_ids' => range(1, 51)]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['selected_product_ids' => __('lf.LF_bulk_enrollment_validation_pair_limit')]);
        $this->actingAs($admin)->getJson($search.http_build_query(['student_ids' => $studentIds, 'selected_product_ids' => range(1, 50)]))
            ->assertOk();
        $this->actingAs($admin)->getJson($search.http_build_query(['selected_product_ids' => range(1, 100)]))
            ->assertOk();
    }

    public function test_enrollment_binding_trigger_is_created_on_mysql_and_mariadb(): void
    {
        $migration = file_get_contents(database_path('migrations/2026_08_03_000000_protect_course_enrollment_binding.php'));
        $this->assertSame(2, substr_count($migration, "in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)"));
        $this->assertStringNotContainsString("!== 'mysql'", $migration);
    }

    public function test_course_enrollment_module_has_no_eloquent_models(): void
    {
        $this->assertFileDoesNotExist(app_path('Models/CoreCourseEnrollment.php'));
        $this->assertFileDoesNotExist(app_path('Models/CourseEnrollment.php'));
    }

    public function test_bulk_enrollment_creates_the_full_cartesian_product_and_freezes_versions(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $students = collect([1, 2])->map(fn () => $this->createUser($customerId, 'student'));
        $products = collect(['A', 'B'])->map(function (string $suffix) use ($customerId, $admin): array {
            $productId = $this->createProduct($customerId, 'Product '.$suffix, 'product-'.strtolower($suffix));
            $versionId = $this->createVersion($customerId, $admin->id, title: 'Version '.$suffix);
            $this->createProductItem($customerId, $productId, $versionId);

            return [$productId, $versionId];
        });
        $studentIds = $students->pluck('id')->all();
        $productIds = $products->pluck(0)->all();
        $configuration = $this->bulkConfiguration();
        $token = $this->prepareBulkSubmission($admin, $studentIds, $productIds, [], $configuration);

        $payload = $this->bulkStoreData($studentIds, $productIds, $token, [], $configuration);
        $storeResponse = $this->actingAs($admin)->post('https://tenant-a.localhost/admin/course-enrollments/bulk', $payload);

        $this->assertDatabaseCount('core_course_enrollments', 4);
        $submissionId = (int) DB::table('core_course_enrollment_submissions')->value('id');
        $resultUrl = 'https://tenant-a.localhost/admin/course-enrollments/bulk/result?submission='.$submissionId;
        $storeResponse->assertRedirect($resultUrl);
        $firstEnrollmentId = (int) DB::table('core_course_enrollments')->min('id');
        $firstVersionCode = DB::table('core_course_template_versions')->where('id', $products->first()[1])->value('version_code');
        $this->actingAs($admin)
            ->get($resultUrl)
            ->assertOk()
            ->assertSeeText(__('lf.LF_bulk_enrollment_result_success_title'))
            ->assertSeeText(__('lf.LF_bulk_enrollment_result_success_content', ['count' => 4]))
            ->assertSeeText(__('lf.LF_bulk_enrollment_result_details'))
            ->assertSeeText($admin->name)
            ->assertSee('href="'.route('admin.course-enrollments.show', $firstEnrollmentId).'"', false)
            ->assertDontSeeText(__('lf.LF_bulk_enrollment_summary_skipped_existing'))
            ->assertDontSeeText(__('lf.LF_bulk_enrollment_summary_re_enrollment_required'))
            ->assertDontSeeText(__('lf.LF_bulk_enrollment_summary_failed'));
        $this->assertFileDoesNotExist(resource_path('views/course-enrollments/bulk-result.blade.php'));
        $this->actingAs($admin)->get($resultUrl)->assertOk();
        $otherAdmin = $this->createUser($customerId, 'customer_admin');
        $this->actingAs($otherAdmin)->get($resultUrl)->assertNotFound();
        $storedResult = json_decode(DB::table('core_course_enrollment_submissions')->value('result'), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame($admin->name, $storedResult['context']['completed_by_name']);
        $this->assertEquals($configuration, $storedResult['context']['configuration']);
        $this->assertSame($firstVersionCode, $storedResult['items'][0]['version_code']);
        $this->assertSame(30, $storedResult['items'][0]['time_windows']['access_duration_days']);
        $this->assertNotNull($storedResult['items'][0]['time_windows']['access_starts_at']);
        $this->assertNotNull($storedResult['items'][0]['time_windows']['access_ends_at']);
        foreach ($students as $student) {
            foreach ($products as [$productId, $versionId]) {
                $this->assertDatabaseHas('core_course_enrollments', [
                    'customer_id' => $customerId, 'student_id' => $student->id,
                    'product_id' => $productId, 'version_id' => $versionId,
                    'source' => 'admin', 'status' => 'active',
                ]);
            }
        }
    }

    public function test_bulk_result_paginates_ten_rows_and_places_sequence_before_enrollment_id(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $items = collect(range(1, 11))->map(fn (int $number): array => [
            'student_id' => $number,
            'student_name' => 'Result Student '.$number,
            'product_id' => 1,
            'product_title' => 'Result Product',
            'version_code' => 'VER-001',
            'enrollment_id' => 100 + $number,
            'status' => 'created',
        ])->all();
        $result = [
            'context' => [
                'submission_id' => 1,
                'completed_at' => now()->toIso8601String(),
                'completed_by_name' => $admin->name,
                'configuration' => ['notes' => null],
            ],
            'summary' => ['total' => 11, 'created' => 11, 'reenrolled' => 0],
            'items' => $items,
        ];
        $submissionId = DB::table('core_course_enrollment_submissions')->insertGetId([
            'customer_id' => $customerId,
            'admin_id' => $admin->id,
            'token_hash' => hash('sha256', 'result-token'),
            'payload_hash' => hash('sha256', 'result-payload'),
            'student_ids' => '[]',
            'product_ids' => '[]',
            'reenrollment_confirmations' => '[]',
            'configuration' => '{}',
            'pair_count' => 11,
            'status' => 'completed',
            'expires_at' => now()->addMinutes(30),
            'committed_at' => now(),
            'invalidated_at' => null,
            'result' => json_encode($result, JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $url = 'https://tenant-a.localhost/admin/course-enrollments/bulk/result?submission='.$submissionId;

        $pageOne = $this->actingAs($admin)->get($url)->assertOk();
        $pageOne->assertSeeInOrder([
            __('lf.table_no'),
            __('lf.LF_course_enrollment_common_student'),
            __('lf.LF_bulk_enrollment_design_result'),
            __('lf.LF_bulk_enrollment_enrollment_id'),
        ])->assertSee('Result Student 10')
            ->assertDontSee('Result Student 11');

        $this->actingAs($admin)->get($url.'&page=2')->assertOk()
            ->assertSee('<td class="enr-col-no">11</td>', false)
            ->assertSee('Result Student 11')
            ->assertDontSee('Result Student 10');
    }

    public function test_a_refused_submission_keeps_the_selection_and_the_page_opens_with_it(): void
    {
        $customerId = $this->createTenant();
        $otherCustomerId = $this->createTenant('tenant-b');
        $admin = $this->createUser($customerId, 'customer_admin');
        $student = $this->createUser($customerId, 'student');
        $foreignStudent = $this->createUser($otherCustomerId, 'student');
        $productId = $this->createProduct($customerId, 'Kept Product', 'kept-product');
        $this->createProductItem($customerId, $productId, $this->createVersion($customerId, $admin->id));
        $foreignProductId = $this->createProduct($otherCustomerId, 'Foreign Product', 'foreign-product');
        $configuration = $this->bulkConfiguration(['notes' => 'Kept note']);
        $token = $this->prepareBulkSubmission($admin, [$student->id], [$productId], [], $configuration);
        DB::table('core_course_products')->where('id', $productId)->update(['status' => 'inactive']);

        $restored = $this->actingAs($admin)->followingRedirects()->post('https://tenant-a.localhost/admin/course-enrollments/bulk',
            $this->bulkStoreData([$student->id], [$productId], $token, [], $configuration))
            ->assertOk()->assertSeeText(__('lf.LF_bulk_enrollment_atomic_failed'))->viewData('restored');
        $this->assertSame([$student->id], array_column($restored['students'], 'id'));
        $this->assertSame([$productId], array_column($restored['products'], 'id'));
        $this->assertSame('unlimited', $restored['products'][0]['registration_window']['status']);
        $this->assertSame('Kept note', $restored['notes']);
        $this->assertSame(Carbon::parse($configuration['enrolled_at'])->format('Y-m-d\TH:i'), $restored['enrolled_at']);

        // Forged ids of another tenant never come back, and a plain visit starts empty.
        $forged = $this->actingAs($admin)->followingRedirects()->from('https://tenant-a.localhost/admin/course-enrollments/create')
            ->post('https://tenant-a.localhost/admin/course-enrollments/bulk',
                $this->bulkStoreData([$foreignStudent->id], [$foreignProductId], str_repeat('a', 64), [], $configuration))
            ->assertOk()->assertDontSee($foreignStudent->email)->assertDontSee('Foreign Product')->viewData('restored');
        $this->assertSame([[], []], [$forged['students'], $forged['products']]);
        $this->assertSame(['students' => [], 'products' => [], 'enrolled_at' => null, 'notes' => null],
            $this->actingAs($admin)->get('https://tenant-a.localhost/admin/course-enrollments/create')->viewData('restored'));
    }

    public function test_list_search_reads_the_enrollment_code_the_phone_and_wildcards_literally(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $student = $this->createUser($customerId, 'student');
        DB::table('users')->where('id', $student->id)->update(['phone' => '0912345678']);
        $productId = $this->createProduct($customerId, 'Search Product', 'search-product');
        $versionId = $this->createVersion($customerId, $admin->id);
        $id = $this->createEnrollment($customerId, $student->id, $productId, $versionId);
        $found = fn (string $keyword): array => $this->actingAs($admin)
            ->get('https://tenant-a.localhost/admin/course-enrollments?keyword='.urlencode($keyword))
            ->assertOk()->viewData('enrollments')->pluck('id')->all();

        $code = EnrollmentCode::format($id);
        foreach ([$code, strtolower($code), '#'.$id, (string) $id, '0912345678'] as $keyword) {
            $this->assertSame([$id], $found($keyword), $keyword);
        }
        $this->assertSame([], $found('ENR-000999'));
        $this->assertSame([], $found('%'));
        $this->actingAs($admin)->get('https://tenant-a.localhost/admin/course-enrollments')->assertSeeText($code);
        $this->actingAs($admin)->getJson('https://tenant-a.localhost/admin/course-enrollments/students/search?q=0912345678')
            ->assertOk()->assertJsonPath('data.0.id', $student->id);
    }

    public function test_a_suspended_enrollment_is_not_shown_as_learning(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $student = $this->createUser($customerId, 'student');
        $productId = $this->createProduct($customerId, 'State Product', 'state-product');
        $id = $this->createEnrollment($customerId, $student->id, $productId, $this->createVersion($customerId, $admin->id));
        DB::table('core_course_enrollments')->where('id', $id)->update(['access_starts_at' => now()->subDay(), 'access_ends_at' => now()->addDay()]);
        $state = fn () => $this->actingAs($admin)->get("https://tenant-a.localhost/admin/course-enrollments/{$id}")->assertOk()->viewData('learningState');

        $this->assertSame('learning', $state());
        DB::table('core_course_enrollments')->where('id', $id)->update(['status' => 'suspended']);
        $this->assertNull($state());
        DB::table('core_course_enrollments')->where('id', $id)->update(['access_ends_at' => now()->subMinute()]);
        $this->assertSame('ended', $state());
    }

    public function test_internal_notes_have_a_length_limit_on_create_and_edit(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $student = $this->createUser($customerId, 'student');
        $productId = $this->createProduct($customerId, 'Notes Product', 'notes-product');
        $versionId = $this->createVersion($customerId, $admin->id);
        $this->createProductItem($customerId, $productId, $versionId);
        $message = __('lf.LF_course_enrollment_notes_max', ['max' => 5000]);

        $this->actingAs($admin)->postJson('https://tenant-a.localhost/admin/course-enrollments/bulk/preflight', [
            'student_ids' => [$student->id], 'product_ids' => [$productId], 'configuration' => $this->bulkConfiguration(['notes' => str_repeat('a', 5001)]),
        ])->assertUnprocessable()->assertJsonPath('errors', ['configuration.notes' => [$message]]);

        $id = $this->createEnrollment($customerId, $student->id, $productId, $versionId);
        $url = "https://tenant-a.localhost/admin/course-enrollments/{$id}";
        $this->actingAs($admin)->putJson($url, ['notes' => str_repeat('a', 5001)])->assertUnprocessable()->assertJsonPath('errors.notes', [$message]);
        // Line breaks count once, as in the browser's own limit.
        $this->actingAs($admin)->putJson($url, ['notes' => str_repeat("a\r\n", 2500)])->assertOk();
    }

    public function test_bulk_submission_is_atomic_when_eligibility_changes_after_preflight(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $students = [$this->createUser($customerId, 'student')->id, $this->createUser($customerId, 'student')->id];
        $productId = $this->createProduct($customerId, 'Atomic Product', 'atomic-product');
        $this->createProductItem($customerId, $productId, $this->createVersion($customerId, $admin->id));
        $configuration = $this->bulkConfiguration();
        $token = $this->prepareBulkSubmission($admin, $students, [$productId], [], $configuration);

        DB::table('users')->where('id', $students[1])->update(['status' => 'inactive']);

        $this->actingAs($admin)->post('https://tenant-a.localhost/admin/course-enrollments/bulk',
            $this->bulkStoreData($students, [$productId], $token, [], $configuration))
            ->assertRedirect('https://tenant-a.localhost/admin/course-enrollments/create')
            ->assertSessionHasErrors('submission');
        $this->assertDatabaseCount('core_course_enrollments', 0);
        $this->assertDatabaseHas('core_course_enrollment_submissions', ['token_hash' => hash('sha256', $token), 'status' => 'prepared']);
    }

    public function test_bulk_preflight_uses_the_shared_registration_window_policy(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $student = $this->createUser($customerId, 'student');
        $productId = $this->createProduct($customerId, 'Future Product', 'future-product');
        $this->createProductItem($customerId, $productId, $this->createVersion($customerId, $admin->id));
        DB::table('core_course_products')->where('id', $productId)->update([
            'registration_starts_at' => '2026-08-02 09:00:00',
            'registration_ends_at' => '2026-08-03 09:00:00',
        ]);

        try {
            Carbon::setTestNow('2026-08-01 09:00:00');
            $this->actingAs($admin)->postJson('https://tenant-a.localhost/admin/course-enrollments/bulk/preflight', [
                'student_ids' => [$student->id],
                'product_ids' => [$productId],
                'reenrollment_confirmations' => [],
                'configuration' => $this->bulkConfiguration(),
                'finalize' => true,
            ])->assertOk()->assertJson([
                'valid' => false,
                'submission_token' => null,
            ]);
        } finally {
            Carbon::setTestNow();
        }

        $this->assertDatabaseCount('core_course_enrollments', 0);
        $this->assertDatabaseCount('core_course_enrollment_submissions', 0);
    }

    public function test_reenrollment_requires_exact_confirmation_and_completed_token_replays_result(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $student = $this->createUser($customerId, 'student');
        $productId = $this->createProduct($customerId, 'Lifecycle Product', 'lifecycle-product');
        $versionId = $this->createVersion($customerId, $admin->id);
        $this->createProductItem($customerId, $productId, $versionId);
        $oldId = $this->createEnrollment($customerId, $student->id, $productId, $versionId, 'completed');
        $configuration = $this->bulkConfiguration();

        $this->actingAs($admin)->postJson('https://tenant-a.localhost/admin/course-enrollments/bulk/preflight', [
            'student_ids' => [$student->id], 'product_ids' => [$productId],
            'reenrollment_confirmations' => [], 'configuration' => $configuration, 'finalize' => true,
        ])->assertOk()->assertJson(['valid' => false, 'submission_token' => null]);

        $confirmations = [['student_id' => $student->id, 'product_id' => $productId, 'previous_enrollment_id' => $oldId]];
        $token = $this->prepareBulkSubmission($admin, [$student->id], [$productId], $confirmations, $configuration);
        $payload = $this->bulkStoreData([$student->id], [$productId], $token, $confirmations, $configuration);
        $firstCommit = $this->actingAs($admin)->post('https://tenant-a.localhost/admin/course-enrollments/bulk', $payload);
        $submissionId = (int) DB::table('core_course_enrollment_submissions')->where('token_hash', hash('sha256', $token))->value('id');
        $resultUrl = 'https://tenant-a.localhost/admin/course-enrollments/bulk/result?submission='.$submissionId;
        $firstCommit->assertRedirect($resultUrl);
        $this->actingAs($admin)->post('https://tenant-a.localhost/admin/course-enrollments/bulk', $payload)
            ->assertRedirect($resultUrl);

        $this->assertSame('completed', DB::table('core_course_enrollments')->where('id', $oldId)->value('status'));
        $this->assertDatabaseCount('core_course_enrollments', 2);
        $this->assertDatabaseHas('core_course_enrollment_submissions', ['token_hash' => hash('sha256', $token), 'status' => 'completed']);
        $this->assertDatabaseMissing('core_course_enrollment_submissions', ['token_hash' => $token]);
    }

    public function test_list_filters_by_course_type_within_the_tenant(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $student = $this->createUser($customerId, 'student');
        $selfPacedProduct = $this->createProduct($customerId, 'Self Paced Product', 'self-paced-product');
        $selfPacedVersion = $this->createVersion($customerId, $admin->id);
        $this->createProductItem($customerId, $selfPacedProduct, $selfPacedVersion);
        $selfPacedRow = 'value="'.$this->createEnrollment($customerId, $student->id, $selfPacedProduct, $selfPacedVersion).'" x-model="selectedIds"';
        $classProduct = $this->createProduct($customerId, 'Class Product', 'class-product');
        $classVersion = $this->createVersion($customerId, $admin->id, versionNumber: 2);
        $this->createProductItem($customerId, $classProduct, $classVersion);
        $classRow = 'value="'.$this->createEnrollment($customerId, $student->id, $classProduct, $classVersion).'" x-model="selectedIds"';
        DB::table('core_course_template_versions')->where('id', $selfPacedVersion)->update(['course_type_snapshot' => 'self_paced']);
        DB::table('core_course_template_versions')->where('id', $classVersion)->update(['course_type_snapshot' => 'scheduled']);
        $url = 'https://tenant-a.localhost/admin/course-enrollments';

        $this->actingAs($admin)->get($url.'?course_type=blended')->assertOk()
            ->assertSee('name="course_type"', false)
            ->assertDontSee('name="student_id"', false)
            ->assertSeeInOrder(['name="course_type"', 'name="source"', 'data-ui-filter-more'], false)
            ->assertSee($classRow, false)
            ->assertDontSee($selfPacedRow, false);
        // An unknown value is ignored instead of emptying the list.
        $this->actingAs($admin)->get($url.'?course_type=unknown')->assertOk()
            ->assertSee($classRow, false)
            ->assertSee($selfPacedRow, false);
    }

    public function test_reenrollment_follows_the_latest_ended_enrollment(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $student = $this->createUser($customerId, 'student');
        $productId = $this->createProduct($customerId, 'Cycle Product', 'cycle-product');
        $versionId = $this->createVersion($customerId, $admin->id);
        $this->createProductItem($customerId, $productId, $versionId);
        $oldestId = $this->createEnrollment($customerId, $student->id, $productId, $versionId, 'cancelled');
        $latestId = $this->createEnrollment($customerId, $student->id, $productId, $versionId, 'cancelled');
        $preflight = fn (int $previousId) => $this->actingAs($admin)->postJson('https://tenant-a.localhost/admin/course-enrollments/bulk/preflight', [
            'student_ids' => [$student->id], 'product_ids' => [$productId],
            'reenrollment_confirmations' => [['student_id' => $student->id, 'product_id' => $productId, 'previous_enrollment_id' => $previousId]],
            'configuration' => $this->bulkConfiguration(), 'finalize' => true,
        ]);

        $preflight($oldestId)->assertOk()->assertJson(['valid' => false, 'submission_token' => null]);
        $preflight($latestId)->assertOk()->assertJson(['valid' => true])
            ->assertJsonPath('pairs.0.previous_enrollment_id', $latestId);
    }

    public function test_bulk_configuration_pair_limit_payload_binding_and_automatic_time_policy_are_enforced(): void
    {
        Carbon::setTestNow('2026-07-31 08:00:00');
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $student = $this->createUser($customerId, 'student');
        $reviewProduct = $this->createProduct($customerId, 'Review Product', 'review-product');
        $plainProduct = $this->createProduct($customerId, 'Plain Product', 'plain-product');
        DB::table('core_course_products')->where('id', $reviewProduct)->update(['review_duration_days' => 14]);
        DB::table('core_course_products')->where('id', $plainProduct)->update(['review_duration_days' => null]);
        foreach ([$reviewProduct, $plainProduct] as $productId) {
            $this->createProductItem($customerId, $productId, $this->createVersion($customerId, $admin->id));
        }
        // A non-self-paced Product has no review period (ADR-0022: the type is read from its Version).
        DB::table('core_course_template_versions')->whereIn('id', DB::table('core_course_product_items')
            ->where('product_id', $plainProduct)->pluck('version_id'))->update(['course_type_snapshot' => 'scheduled']);
        $configuration = $this->bulkConfiguration([
            'enrolled_at' => '2026-08-01 09:00:00',
            'notes' => ' Shared note ',
        ]);
        $preview = $this->actingAs($admin)->postJson('https://tenant-a.localhost/admin/course-enrollments/bulk/preflight', [
            'student_ids' => [$student->id],
            'product_ids' => [$reviewProduct, $plainProduct],
            'reenrollment_confirmations' => [],
            'configuration' => $configuration,
        ])->assertOk();
        $previewPairs = collect($preview->json('pairs'))->keyBy('product_id');
        $this->assertSame(30, $previewPairs[$reviewProduct]['time_windows']['access_duration_days']);
        $this->assertSame(14, $previewPairs[$reviewProduct]['time_windows']['review_duration_days']);
        $this->assertNotNull($previewPairs[$reviewProduct]['time_windows']['access_starts_at']);
        $this->assertNotNull($previewPairs[$reviewProduct]['time_windows']['review_ends_at']);
        $this->assertNull($previewPairs[$plainProduct]['time_windows']['review_starts_at']);
        $this->assertNull($previewPairs[$plainProduct]['time_windows']['review_ends_at']);

        $token = $this->prepareBulkSubmission($admin, [$student->id], [$reviewProduct, $plainProduct], [], $configuration);
        $payload = $this->bulkStoreData([$student->id], [$reviewProduct, $plainProduct], $token, [], $configuration);

        $this->actingAs($admin)->post('https://tenant-a.localhost/admin/course-enrollments/bulk', array_replace_recursive($payload, ['configuration' => ['notes' => 'tampered']]))
            ->assertSessionHasErrors('submission_token');
        $this->assertDatabaseCount('core_course_enrollments', 0);

        $this->actingAs($admin)->post('https://tenant-a.localhost/admin/course-enrollments/bulk', $payload)->assertRedirect();
        $reviewEnrollment = DB::table('core_course_enrollments')->where('product_id', $reviewProduct)->first();
        $this->assertSame('2026-08-01 09:00:00', $reviewEnrollment->enrolled_at);
        $this->assertSame(30, $reviewEnrollment->access_duration_days);
        $this->assertSame(14, $reviewEnrollment->review_duration_days);
        $this->assertSame($reviewEnrollment->access_ends_at, $reviewEnrollment->review_starts_at);
        $this->assertEquals(
            14,
            now()->parse($reviewEnrollment->review_starts_at)->diffInDays(now()->parse($reviewEnrollment->review_ends_at))
        );
        $this->assertDatabaseHas('core_course_enrollments', ['product_id' => $reviewProduct, 'notes' => 'Shared note']);
        $this->assertDatabaseHas('core_course_enrollments', ['product_id' => $plainProduct, 'notes' => 'Shared note', 'review_starts_at' => null, 'review_ends_at' => null]);

        $this->actingAs($admin)->postJson('https://tenant-a.localhost/admin/course-enrollments/bulk/preflight', [
            'student_ids' => range(1, 11), 'product_ids' => range(1, 10), 'configuration' => [],
        ])->assertUnprocessable()->assertJsonValidationErrors('pair_count');
    }

    public function test_export_follows_the_filters_and_stays_inside_the_tenant(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $teacher = $this->createUser($customerId, 'teacher');
        $productId = $this->createProduct($customerId, 'Export Product', 'export-product');
        $versionId = $this->createVersion($customerId, $admin->id);
        $active = $this->createUser($customerId, 'student');
        $cancelled = $this->createUser($customerId, 'student');
        DB::table('users')->where('id', $active->id)->update(['phone' => '0912']);
        $activeId = $this->createEnrollment($customerId, $active->id, $productId, $versionId);
        $this->createEnrollment($customerId, $cancelled->id, $productId, $versionId, 'cancelled');
        $otherTenant = $this->createTenant('tenant-b');
        $outsider = $this->createUser($otherTenant, 'student');
        $this->createEnrollment($otherTenant, $outsider->id, $this->createProduct($otherTenant, 'Other', 'other'), $this->createVersion($otherTenant, $this->createUser($otherTenant, 'customer_admin')->id));

        $this->actingAs($admin)->get('https://tenant-a.localhost/admin/course-enrollments?status=active')->assertOk()
            ->assertSee('href="https://tenant-a.localhost/admin/course-enrollments/export?status=active"', false);

        $read = function (string $query) use ($admin): array {
            $response = $this->actingAs($admin)->get('https://tenant-a.localhost/admin/course-enrollments/export'.$query)->assertOk();
            $this->assertStringContainsString('attachment; filename="ghi-danh-', $response->headers->get('Content-Disposition'));
            $path = tempnam(sys_get_temp_dir(), 'exp');
            file_put_contents($path, $response->getContent());

            return SimpleXlsx::read($path);
        };
        $all = $read('');
        $this->assertSame(__('lf.LF_export_col_enrollment_id'), $all[0][1]);
        $this->assertEqualsCanonicalizing([$active->email, $cancelled->email], array_column(array_slice($all, 1), 3));
        $only = $read('?status=active');
        $this->assertCount(2, $only);
        $this->assertSame(['1', (string) $activeId, $active->name, $active->email, '0912', 'Export Product'], array_slice($only[1], 0, 6));
        $this->assertSame([__('lf.LF_course_enrollment_common_source_admin'), __('lf.LF_course_enrollment_common_active')], [$only[1][8], $only[1][12]]);

        $this->actingAs($teacher)->get('https://tenant-a.localhost/admin/course-enrollments/export')->assertForbidden();
    }

    public function test_expiry_moves_only_cycles_whose_learning_window_has_ended(): void
    {
        $customerId = $this->createTenant();
        $otherCustomerId = $this->createTenant('tenant-b');
        $admin = $this->createUser($customerId, 'customer_admin');
        $productId = $this->createProduct($customerId, 'TOPIK Expiry', 'topik-expiry');
        $versionId = $this->createVersion($customerId, $admin->id);
        $now = Carbon::parse('2026-11-10 10:00:00');
        Carbon::setTestNow($now);
        $cycle = function (array $window, string $status = 'active', ?int $tenant = null) use ($customerId, $productId, $versionId): int {
            $tenant ??= $customerId;
            $id = $this->createEnrollment($tenant, $this->createUser($tenant, 'student')->id, $productId, $versionId, $status);
            if ($window !== []) {
                DB::table('core_course_enrollments')->where('id', $id)->update($window);
            }

            return $id;
        };
        $accessEnded = ['access_starts_at' => '2026-08-01 00:00:00', 'access_ends_at' => '2026-11-10 10:00:00'];

        $mainWindowOver = $cycle($accessEnded);
        $suspendedOver = $cycle($accessEnded, 'suspended');
        $inReview = $cycle($accessEnded + ['review_starts_at' => '2026-11-10 10:00:00', 'review_ends_at' => '2026-12-10 10:00:00']);
        $reviewOver = $cycle($accessEnded + ['review_starts_at' => '2026-11-10 10:00:00', 'review_ends_at' => '2026-11-10 09:59:59']);
        $stillLearning = $cycle(['access_starts_at' => '2026-11-01 00:00:00', 'access_ends_at' => '2026-11-10 10:00:01']);
        $live = $cycle([]);
        $cancelled = $cycle($accessEnded, 'cancelled');
        $otherTenant = $cycle($accessEnded, 'active', $otherCustomerId);
        $cohortId = $this->createCohort($customerId, $productId, $versionId);
        DB::table('core_course_cohort_students')->insert([
            'customer_id' => $customerId, 'cohort_id' => $cohortId, 'enrollment_id' => $mainWindowOver,
            'product_id' => $productId, 'student_id' => DB::table('core_course_enrollments')->where('id', $mainWindowOver)->value('student_id'),
            'joined_at' => $now, 'status' => 'active', 'created_at' => $now, 'updated_at' => $now,
        ]);

        $this->artisan('course:expire-enrollments', ['--customer' => (string) $customerId])->assertSuccessful();

        $status = fn (int $id): string => (string) DB::table('core_course_enrollments')->where('id', $id)->value('status');
        $this->assertSame(
            ['expired', 'expired', 'active', 'expired', 'active', 'active', 'cancelled', 'active'],
            array_map($status, [$mainWindowOver, $suspendedOver, $inReview, $reviewOver, $stillLearning, $live, $cancelled, $otherTenant]),
        );
        $this->assertSame($now->toDateTimeString(), Carbon::parse(DB::table('core_course_enrollments')->where('id', $mainWindowOver)->value('expired_at'))->toDateTimeString());
        $this->assertSame('active', DB::table('core_course_cohort_students')->where('enrollment_id', $mainWindowOver)->value('status'), 'Expiry leaves the seat to an explicit Remove.');

        // An expired cycle no longer blocks a new one for the same student and Product.
        $history = DB::table('core_course_enrollments')->where('id', $mainWindowOver)->get();
        $this->assertSame('reenrollment_eligible', app(EnrollmentEligibilityPolicy::class)->classifyHistory($history)['status']);

        $this->artisan('course:expire-enrollments')->assertSuccessful();
        $this->assertSame('expired', $status($otherTenant), 'Without --customer every tenant is handled.');
        Carbon::setTestNow();
    }

    private function prepareBulkSubmission(object $admin, array $studentIds, array $productIds, array $confirmations, array $configuration): string
    {
        return (string) $this->actingAs($admin)->postJson('https://tenant-a.localhost/admin/course-enrollments/bulk/preflight', [
            'student_ids' => $studentIds, 'product_ids' => $productIds,
            'reenrollment_confirmations' => $confirmations, 'configuration' => $configuration, 'finalize' => true,
        ])->assertOk()->assertJson(['valid' => true])->json('submission_token');
    }

    private function bulkStoreData(array $studentIds, array $productIds, string $token, array $confirmations, array $configuration): array
    {
        return ['student_ids' => $studentIds, 'product_ids' => $productIds,
            'reenrollment_confirmations' => $confirmations, 'configuration' => $configuration,
            'submission_token' => $token];
    }

    /** One Student and one Product through the admin bulk flow: preflight, token, commit. */
    private function enrollPair(object $admin, int $studentId, int $productId, array $configuration = [], array $confirmations = []): TestResponse
    {
        $configuration = $this->bulkConfiguration($configuration);
        $token = $this->prepareBulkSubmission($admin, [$studentId], [$productId], $confirmations, $configuration);

        return $this->actingAs($admin)->post(
            'https://tenant-a.localhost/admin/course-enrollments/bulk',
            $this->bulkStoreData([$studentId], [$productId], $token, $confirmations, $configuration)
        )->assertRedirect()->assertSessionHasNoErrors();
    }

    /** The preflight refuses the pair and issues no token; returns the pair's reason. */
    private function assertPairRefused(object $admin, int $studentId, int $productId, array $configuration = [], string $status = 'ineligible'): string
    {
        $pair = $this->actingAs($admin)->postJson('https://tenant-a.localhost/admin/course-enrollments/bulk/preflight', [
            'student_ids' => [$studentId], 'product_ids' => [$productId], 'reenrollment_confirmations' => [],
            'configuration' => $this->bulkConfiguration($configuration), 'finalize' => true,
        ])->assertOk()->assertJson(['valid' => false, 'submission_token' => null])->json('pairs.0');
        $this->assertSame($status, $pair['status']);

        return (string) $pair['reason'];
    }

    private function bulkConfiguration(array $overrides = []): array
    {
        return array_merge(['enrolled_at' => now()->format('Y-m-d H:i:s'), 'notes' => null], $overrides);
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
            'name' => ucfirst(str_replace('_', ' ', $role)).' '.uniqid(),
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
        string $status = 'active'
    ): int {
        $now = now();

        return DB::table('core_course_products')->insertGetId([
            'customer_id' => $customerId,
            'product_code' => strtoupper($slug),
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
            'access_duration_days' => 30,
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
            'published_at' => $status === 'active' ? $now : null,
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

        // ADR-0022: the bound Version carries the course type; these fixtures default to self-paced.
        return DB::table('core_course_template_versions')->insertGetId(['course_type_snapshot' => 'self_paced',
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
        string $status = 'active',
        int $sortOrder = 0
    ): int {
        $now = now();
        $templateId = DB::table('core_course_template_versions')
            ->where('customer_id', $customerId)->where('id', $versionId)->value('template_id');

        return DB::table('core_course_product_items')->insertGetId([
            'customer_id' => $customerId,
            'product_id' => $productId,
            'template_id' => $templateId,
            'version_id' => $versionId,
            'title_override' => null,
            'short_description_override' => null,
            'sort_order' => $sortOrder,
            'is_required' => true,
            'status' => $status,
            'created_by' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function createEnrollment(
        int $customerId,
        int $studentId,
        int $productId,
        int $versionId,
        string $status = 'active'
    ): int {
        $now = now();

        return DB::table('core_course_enrollments')->insertGetId([
            'customer_id' => $customerId,
            'student_id' => $studentId,
            'product_id' => $productId,
            'version_id' => $versionId,
            'source' => 'admin',
            'source_id' => null,
            'enrolled_by' => null,
            'enrolled_at' => $now,
            'access_starts_at' => null,
            'access_ends_at' => null,
            'review_starts_at' => null,
            'review_ends_at' => null,
            'status' => $status,
            'completed_at' => null,
            'cancelled_at' => null,
            'expired_at' => null,
            'notes' => null,
            'metadata' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function createCohort(int $customerId, int $productId, int $versionId): int
    {
        return DB::table('core_course_cohorts')->insertGetId([
            'customer_id' => $customerId,
            'product_id' => $productId,
            'version_id' => $versionId,
            'teacher_id' => null,
            'name' => 'Lifecycle Cohort',
            'code' => 'COH-'.uniqid(),
            'status' => 'active',
            'capacity' => 20,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
