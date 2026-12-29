<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class CourseTemplateTeacherManagementTest extends TestCase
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

    public function test_admin_and_teacher_can_view_assignments_on_template_edit(): void
    {
        $customerId = $this->createTenant();
        $otherCustomerId = $this->createTenant('tenant-b');
        $admin = $this->createUser($customerId, 'customer_admin');
        $viewer = $this->createUser($customerId, 'teacher', 'Viewer');
        $assignedTeacher = $this->createUser(
            $customerId,
            'teacher',
            'Assigned Teacher'
        );
        $otherTeacher = $this->createUser(
            $otherCustomerId,
            'teacher',
            'Private Teacher'
        );
        $templateId = $this->createTemplate(
            $customerId,
            'Own Template',
            $viewer->id
        );
        $otherTemplateId = $this->createTemplate(
            $otherCustomerId,
            'Private Template'
        );
        $assignmentId = $this->createAssignment(
            $customerId,
            $templateId,
            $assignedTeacher->id,
            'primary'
        );
        $this->createAssignment(
            $otherCustomerId,
            $otherTemplateId,
            $otherTeacher->id,
            'assistant'
        );

        foreach ([
            [$admin, 'admin'],
            [$viewer, 'teacher'],
        ] as [$user, $area]) {
            $canAssign = $area === 'admin';
            $response = $this->actingAs($user)
                ->get(
                    "https://tenant-a.localhost/{$area}/course-templates/"
                    ."{$templateId}/edit?tab=teachers"
                )
                ->assertOk()
                ->assertSeeText('Nhóm phụ trách chương trình')
                ->assertSeeText('Assigned Teacher')
                ->assertSeeText($assignedTeacher->email)
                ->assertSeeText('Chủ trì nội dung')
                ->assertDontSeeText('Private Teacher');

            // Only admins can assign: a teacher reads the list without any control to change it.
            if ($canAssign) {
                $response->assertSeeText('Phân công giáo viên')
                    ->assertSeeInOrder(['<th scope="col" class="mk-sequence">', '<td class="mk-sequence"'], false)
                    ->assertSee('data-ui-row-delete', false)
                    ->assertSee(e(__('lf.LF_course_template_teacher_remove_confirm_named', ['name' => 'Assigned Teacher'])), false)
                    ->assertSee($this->assignmentCollectionUrl($area, $templateId)."/{$assignmentId}/edit", false);
            } else {
                $response->assertDontSeeText('Phân công giáo viên')
                    ->assertDontSee('data-ui-row-delete', false)
                    ->assertDontSee($this->assignmentCollectionUrl($area, $templateId)."/{$assignmentId}/edit", false);
            }

            $document = new \DOMDocument;
            @$document->loadHTML($response->getContent());
            $xpath = new \DOMXPath($document);

            $this->assertSame($canAssign ? 6 : 5, $xpath->query(
                '//section[@id="course-template-teachers"]//table/thead/tr/th'
            )->length);
            $this->assertSame(0, $xpath->query(
                '//section[@id="course-template-teachers"]'
                .'//table//*[contains(concat(" ", normalize-space(@class), " "),'
                .' " admin-table-sequence ")]'
            )->length);
        }
    }

    public function test_admin_can_assign_and_update_an_own_tenant_teacher(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $teacher = $this->createUser(
            $customerId,
            'teacher',
            'Course Teacher'
        );
        $templateId = $this->createTemplate($customerId, 'Admin Template');
        $url = $this->assignmentCollectionUrl('admin', $templateId);

        $this->actingAs($admin)
            ->post($url, $this->validAssignmentData([
                'teacher_id' => $teacher->id,
                'role' => 'primary',
                'sort_order' => 2,
            ]))
            ->assertRedirect(
                'https://tenant-a.localhost/admin/course-templates/'
                ."{$templateId}/edit?tab=teachers#course-template-teachers"
            );

        $assignment = DB::table('core_course_template_teachers')
            ->where('customer_id', $customerId)
            ->where('template_id', $templateId)
            ->where('teacher_id', $teacher->id)
            ->first();

        $this->assertNotNull($assignment);
        $this->assertSame('primary', $assignment->role);
        $this->assertSame(0, (int) $assignment->sort_order);
        $this->assertSame('active', $assignment->status);
        $this->assertSame($admin->id, (int) $assignment->assigned_by);
        $this->assertNotNull($assignment->assigned_at);

        $this->actingAs($admin)
            ->put("{$url}/{$assignment->id}", [
                'role' => 'reviewer',
                'sort_order' => 999,
                'status' => 'inactive',
            ])
            ->assertRedirect("{$url}/{$assignment->id}/edit");

        $this->assertDatabaseHas('core_course_template_teachers', [
            'id' => $assignment->id,
            'customer_id' => $customerId,
            'teacher_id' => $teacher->id,
            'role' => 'reviewer',
            'sort_order' => 0,
            'status' => 'active',
        ]);
    }

    public function test_a_teacher_cannot_assign_or_change_assignments_even_on_their_own_template(): void
    {
        $customerId = $this->createTenant();
        $actor = $this->createUser($customerId, 'teacher', 'Actor Teacher');
        $peer = $this->createUser($customerId, 'teacher', 'Peer Teacher');
        $templateId = $this->createTemplate($customerId, 'Teacher Template', $actor->id);
        $assignmentId = $this->createAssignment($customerId, $templateId, $peer->id, 'primary');
        $base = $this->assignmentCollectionUrl('teacher', $templateId);
        $this->actingAs($actor);

        $notAllowed = fn ($response) => $this->assertContains($response->getStatusCode(), [403, 404, 405]);
        $notAllowed($this->postJson($base, $this->validAssignmentData(['teacher_id' => $peer->id])));
        $notAllowed($this->getJson("{$base}/create"));
        $notAllowed($this->getJson("{$base}/{$assignmentId}/edit"));
        $notAllowed($this->putJson("{$base}/{$assignmentId}", $this->validAssignmentData(['teacher_id' => $peer->id, 'role' => 'assistant'])));
        $notAllowed($this->deleteJson("{$base}/{$assignmentId}"));

        // The creator's own primary assignment and the peer's: nothing added or removed.
        $this->assertSame(2, DB::table('core_course_template_teachers')->where('template_id', $templateId)->count());
        $this->assertSame('active', DB::table('core_course_template_teachers')->where('id', $assignmentId)->value('status'));
        $this->assertSame('primary', DB::table('core_course_template_teachers')->where('id', $assignmentId)->value('role'));
    }

    public function test_the_creator_migration_gives_each_teacher_creator_a_primary_assignment_and_changes_nothing_else(): void
    {
        $customerId = $this->createTenant();
        $otherCustomerId = $this->createTenant('tenant-b');
        $admin = $this->createUser($customerId, 'customer_admin');
        $creator = $this->createUser($customerId, 'teacher', 'Creator');
        $peer = $this->createUser($customerId, 'teacher', 'Peer');
        $foreign = $this->createUser($otherCustomerId, 'teacher', 'Foreign');
        $fresh = $this->createTemplate($customerId, 'Never assigned', $creator->id);
        $removed = $this->createTemplate($customerId, 'Creator removed', $creator->id);
        $kept = $this->createTemplate($customerId, 'Creator assistant', $creator->id);
        $byAdmin = $this->createTemplate($customerId, 'Admin made', $admin->id);
        $crossTenant = $this->createTemplate($customerId, 'Foreign creator', $foreign->id);
        // Rows as they were before the decision: creators had access through created_by alone.
        DB::table('core_course_template_teachers')->delete();
        $peerRow = $this->createAssignment($customerId, $fresh, $peer->id, 'reviewer');
        $removedRow = $this->createAssignment($customerId, $removed, $creator->id, 'assistant');
        DB::table('core_course_template_teachers')->where('id', $removedRow)->update(['status' => 'inactive']);
        $keptRow = $this->createAssignment($customerId, $kept, $creator->id, 'assistant');

        $migration = require database_path('migrations/2026_11_10_000200_template_creator_becomes_primary_assignment.php');
        $migration->up();
        $migration->up();

        $added = DB::table('core_course_template_teachers')->where('template_id', $fresh)->where('teacher_id', $creator->id)->get();
        $this->assertCount(1, $added, 'a second run adds nothing');
        $this->assertSame(['primary', 'active', 1, $creator->id], [$added[0]->role, $added[0]->status, (int) $added[0]->sort_order, (int) $added[0]->assigned_by]);
        $this->assertSame('reviewer', DB::table('core_course_template_teachers')->where('id', $peerRow)->value('role'));
        $reactivated = DB::table('core_course_template_teachers')->where('id', $removedRow)->first();
        $this->assertSame(['primary', 'active'], [$reactivated->role, $reactivated->status]);
        $this->assertSame(1, DB::table('core_course_template_teachers')->where('template_id', $removed)->count(), 'the old row is reused, not duplicated');
        $this->assertSame('assistant', DB::table('core_course_template_teachers')->where('id', $keptRow)->value('role'), 'an active assignment keeps its role');
        $this->assertDatabaseMissing('core_course_template_teachers', ['template_id' => $byAdmin]);
        $this->assertDatabaseMissing('core_course_template_teachers', ['template_id' => $crossTenant]);
    }

    public function test_assignment_order_is_automatic_and_scoped_to_template(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $firstTeacher = $this->createUser($customerId, 'teacher', 'First Teacher');
        $secondTeacher = $this->createUser($customerId, 'teacher', 'Second Teacher');
        $otherTeacher = $this->createUser($customerId, 'teacher', 'Other Teacher');
        $templateId = $this->createTemplate($customerId, 'Ordered Template');
        $otherTemplateId = $this->createTemplate($customerId, 'Other Template');
        $this->createAssignment($customerId, $templateId, $firstTeacher->id);
        DB::table('core_course_template_teachers')
            ->where('template_id', $templateId)
            ->where('teacher_id', $firstTeacher->id)
            ->update(['sort_order' => 4]);
        $this->createAssignment($customerId, $otherTemplateId, $otherTeacher->id);

        $this->actingAs($admin)->post(
            $this->assignmentCollectionUrl('admin', $templateId),
            $this->validAssignmentData([
                'teacher_id' => $secondTeacher->id,
                'sort_order' => 999,
                'status' => 'inactive',
            ])
        )->assertRedirect();

        $this->assertDatabaseHas('core_course_template_teachers', [
            'template_id' => $templateId,
            'teacher_id' => $secondTeacher->id,
            'sort_order' => 5,
            'status' => 'active',
        ]);
    }

    public function test_assignment_validation_rejects_invalid_users_and_values(): void
    {
        $customerId = $this->createTenant();
        $otherCustomerId = $this->createTenant('tenant-b');
        $admin = $this->createUser($customerId, 'customer_admin');
        $student = $this->createUser($customerId, 'student', 'Student');
        $teacher = $this->createUser($customerId, 'teacher', 'Teacher');
        $otherTeacher = $this->createUser(
            $otherCustomerId,
            'teacher',
            'Other Teacher'
        );
        $templateId = $this->createTemplate($customerId, 'Validation Template');
        $url = $this->assignmentCollectionUrl('admin', $templateId);

        foreach ([$student->id, $otherTeacher->id] as $invalidTeacherId) {
            $this->actingAs($admin)
                ->post($url, $this->validAssignmentData([
                    'teacher_id' => $invalidTeacherId,
                ]))
                ->assertSessionHasErrors('teacher_id');
        }

        $this->actingAs($admin)
            ->post($url, [
                'teacher_id' => $teacher->id,
                'role' => 'owner',
                'sort_order' => -1,
                'status' => 'archived',
            ])
            ->assertSessionHasErrors('role')
            ->assertSessionDoesntHaveErrors(['sort_order', 'status']);

        $this->assertDatabaseCount('core_course_template_teachers', 0);
    }

    public function test_same_teacher_cannot_be_assigned_twice_to_a_template(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $teacher = $this->createUser($customerId, 'teacher', 'Teacher');
        $templateId = $this->createTemplate($customerId, 'Unique Template');
        $url = $this->assignmentCollectionUrl('admin', $templateId);
        $this->createAssignment(
            $customerId,
            $templateId,
            $teacher->id
        );

        $this->actingAs($admin)
            ->post($url, $this->validAssignmentData([
                'teacher_id' => $teacher->id,
            ]))
            ->assertSessionHasErrors('teacher_id');

        $this->assertDatabaseCount('core_course_template_teachers', 1);
    }

    public function test_a_double_submitted_assignment_is_rechecked_under_the_template_lock(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $teacher = $this->createUser($customerId, 'teacher', 'Teacher');
        $templateId = $this->createTemplate($customerId, 'Race Template');
        // The concurrent first submit commits between this request's early check and its Template lock.
        $raced = false;
        DB::listen(function ($query) use (&$raced, $customerId, $templateId, $teacher): void {
            if (! $raced && DB::transactionLevel() > 1 && str_contains($query->sql, 'from "core_course_templates"')) {
                $raced = true;
                $this->createAssignment($customerId, $templateId, $teacher->id);
            }
        });

        $this->actingAs($admin)
            ->post($this->assignmentCollectionUrl('admin', $templateId), $this->validAssignmentData([
                'teacher_id' => $teacher->id,
            ]))
            ->assertSessionHasErrors('teacher_id');

        // One connection only: the simulated concurrent row rolls back with this request; a real one is committed.
        $this->assertTrue($raced);
    }

    public function test_assignment_access_and_mutations_are_tenant_isolated(): void
    {
        $customerId = $this->createTenant();
        $otherCustomerId = $this->createTenant('tenant-b');
        $admin = $this->createUser($customerId, 'customer_admin');
        $otherTeacher = $this->createUser(
            $otherCustomerId,
            'teacher',
            'Other Teacher'
        );
        $ownTemplateId = $this->createTemplate($customerId, 'Own Template');
        $otherTemplateId = $this->createTemplate(
            $otherCustomerId,
            'Other Template'
        );
        $otherAssignmentId = $this->createAssignment(
            $otherCustomerId,
            $otherTemplateId,
            $otherTeacher->id
        );
        $otherUrl = $this->assignmentCollectionUrl(
            'admin',
            $otherTemplateId
        );

        $this->actingAs($admin)
            ->get("{$otherUrl}/create")
            ->assertNotFound();
        $this->actingAs($admin)
            ->get("{$otherUrl}/{$otherAssignmentId}/edit")
            ->assertNotFound();
        $this->actingAs($admin)
            ->put(
                "{$otherUrl}/{$otherAssignmentId}",
                $this->validAssignmentData()
            )
            ->assertNotFound();
        $this->actingAs($admin)
            ->delete("{$otherUrl}/{$otherAssignmentId}")
            ->assertNotFound();

        $this->actingAs($admin)
            ->get(
                $this->assignmentCollectionUrl(
                    'admin',
                    $ownTemplateId
                )."/{$otherAssignmentId}/edit"
            )
            ->assertNotFound();

        $this->assertDatabaseHas('core_course_template_teachers', [
            'id' => $otherAssignmentId,
            'status' => 'active',
        ]);
    }

    public function test_remove_deactivates_assignment_without_deleting_it(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $teacher = $this->createUser($customerId, 'teacher', 'Teacher');
        $templateId = $this->createTemplate($customerId, 'Removal Template');
        $assignmentId = $this->createAssignment(
            $customerId,
            $templateId,
            $teacher->id
        );

        $this->actingAs($admin)
            ->delete(
                $this->assignmentCollectionUrl('admin', $templateId)
                ."/{$assignmentId}"
            )
            ->assertRedirect(
                'https://tenant-a.localhost/admin/course-templates/'
                ."{$templateId}/edit?tab=teachers#course-template-teachers"
            );

        $this->assertDatabaseHas('core_course_template_teachers', [
            'id' => $assignmentId,
            'status' => 'inactive',
        ]);
        $this->assertDatabaseHas('users', ['id' => $teacher->id]);
        $this->assertDatabaseHas('core_course_templates', [
            'id' => $templateId,
        ]);
    }

    public function test_assignment_forms_render_documented_fields_and_indicators(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $teacher = $this->createUser($customerId, 'teacher', 'Teacher');
        $templateId = $this->createTemplate($customerId, 'UI Template');
        $assignmentId = $this->createAssignment(
            $customerId,
            $templateId,
            $teacher->id
        );
        $url = $this->assignmentCollectionUrl('admin', $templateId);

        $createResponse = $this->actingAs($admin)
            ->get("{$url}/create")
            ->assertOk()
            ->assertSee('class="course-template-tab-panel course-template-teacher-form-page"', false)
            ->assertSee('class="admin-card admin-form-card course-template-teacher-form-card"', false)
            ->assertSeeText('Chọn giáo viên')
            ->assertSeeText('Chọn vai trò')
            ->assertDontSee('name="sort_order"', false)
            ->assertDontSee('name="status"', false)
            ->assertDontSee('admin-form-section-title', false);

        foreach (['teacher_id', 'role'] as $field) {
            $this->assertSame(
                1,
                $this->requiredIndicatorCount(
                    $createResponse->getContent(),
                    $field
                )
            );
        }

        $editResponse = $this->actingAs($admin)
            ->get("{$url}/{$assignmentId}/edit")
            ->assertOk()
            ->assertSeeText('Teacher')
            ->assertDontSee('name="teacher_id"', false);

        foreach (['role'] as $field) {
            $this->assertSame(
                1,
                $this->requiredIndicatorCount(
                    $editResponse->getContent(),
                    $field
                )
            );
        }
    }

    public function test_teacher_tab_uses_a_compact_responsive_empty_state(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $templateId = $this->createTemplate($customerId, 'Empty Teacher Template');

        $content = $this->actingAs($admin)
            ->get("https://tenant-a.localhost/admin/course-templates/{$templateId}/edit?tab=teachers")
            ->assertOk()
            ->assertSeeText('Nhóm phụ trách chương trình')
            ->assertSeeText('Chưa có giáo viên')
            ->assertSeeText('Phân công giáo viên và xác định vai trò của họ trên chương trình này.')
            ->getContent();

        // The tab is a UI Kit list: an empty-state row in the table, and Add opens the assignment popup.
        $teacherSection = Str::between($content, '<section id="course-template-teachers"', '</section>');
        $this->assertStringContainsString('class="mk-empty"', $teacherSection);
        $this->assertStringContainsString('data-ui-dialog-form-open', $teacherSection);
        $this->assertStringContainsString("https://tenant-a.localhost/admin/course-templates/{$templateId}/teachers/create", $teacherSection);
        $this->assertStringNotContainsString('course-template-teacher-empty', $content);
    }

    public function test_popup_assignment_answers_json_and_a_removed_teacher_can_be_assigned_again(): void
    {
        $customerId = $this->createTenant();
        $admin = $this->createUser($customerId, 'customer_admin');
        $teacher = $this->createUser($customerId, 'teacher', 'Returning Teacher');
        $templateId = $this->createTemplate($customerId, 'Popup Template');
        $url = $this->assignmentCollectionUrl('admin', $templateId);
        $ajax = ['X-Requested-With' => 'XMLHttpRequest'];

        $this->actingAs($admin)->get("{$url}/create", $ajax)->assertOk()
            ->assertSee('ui-modal__form', false)->assertSee('Returning Teacher')->assertDontSee('<html', false);

        $this->postJson($url, ['teacher_id' => $teacher->id, 'role' => 'primary'])->assertOk()->assertJsonStructure(['message', 'redirect']);
        $assignmentId = (int) DB::table('core_course_template_teachers')->where('template_id', $templateId)->value('id');

        $this->get("{$url}/{$assignmentId}/edit", $ajax)->assertOk()->assertSee('ui-modal__form', false);
        $this->putJson("{$url}/{$assignmentId}", ['role' => 'reviewer'])->assertOk();
        $this->deleteJson("{$url}/{$assignmentId}")->assertOk();
        $this->assertDatabaseHas('core_course_template_teachers', ['id' => $assignmentId, 'status' => 'inactive', 'role' => 'reviewer']);

        // A removed assignment is no longer editable or removable, but the teacher is offered again and reactivated.
        $this->get("{$url}/{$assignmentId}/edit", $ajax)->assertNotFound();
        $this->deleteJson("{$url}/{$assignmentId}")->assertNotFound();
        $this->get("{$url}/create", $ajax)->assertOk()->assertSee('Returning Teacher');
        $this->postJson($url, ['teacher_id' => $teacher->id, 'role' => 'assistant'])->assertOk();
        $this->assertDatabaseHas('core_course_template_teachers', ['id' => $assignmentId, 'status' => 'active', 'role' => 'assistant']);
        $this->assertSame(1, DB::table('core_course_template_teachers')->where('template_id', $templateId)->count());

        // An active assignment still cannot be added twice.
        $this->postJson($url, ['teacher_id' => $teacher->id, 'role' => 'primary'])->assertStatus(422)->assertJsonValidationErrors(['teacher_id']);
    }

    public function test_guest_and_student_cannot_access_teacher_assignments(): void
    {
        $customerId = $this->createTenant();
        $student = $this->createUser($customerId, 'student', 'Student');
        $templateId = $this->createTemplate($customerId, 'Protected Template');
        $url = $this->assignmentCollectionUrl('admin', $templateId).'/create';

        $this->get($url)
            ->assertRedirect('https://tenant-a.localhost/admin/login');
        $this->actingAs($student)
            ->get($url)
            ->assertForbidden();
    }

    public function test_course_template_teacher_module_has_no_eloquent_models(): void
    {
        $this->assertFileDoesNotExist(
            app_path('Models/CoreCourseTemplateTeacher.php')
        );
        $this->assertFileDoesNotExist(
            app_path('Models/CourseTemplateTeacher.php')
        );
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

    private function createUser(
        int $customerId,
        string $role,
        string $name = 'User'
    ): User {
        return User::forceCreate([
            'customer_id' => $customerId,
            'name' => $name,
            'email' => strtolower(str_replace(' ', '.', $name))
                .'-'.$customerId.'-'.uniqid().'@example.test',
            'password' => Hash::make('password123'),
            'role' => $role,
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
    }

    private function createTemplate(
        int $customerId,
        string $title,
        ?int $createdBy = null
    ): int {
        return $this->assignCreator($customerId, DB::table('core_course_templates')->insertGetId(['course_type' => 'blended',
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
            'status' => 'draft',
            'created_by' => $createdBy,
            'last_version_published_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]), $createdBy);
    }

    /** The creator of a Template is its primary assignment when a teacher (Owner decision 2026-11-10). */
    private function assignCreator(int $customerId, int $templateId, ?int $createdBy): int
    {
        if ($createdBy !== null && DB::table('users')->where('id', $createdBy)->value('role') === 'teacher') {
            DB::table('core_course_template_teachers')->insert([
                'customer_id' => $customerId, 'template_id' => $templateId, 'teacher_id' => $createdBy,
                'role' => 'primary', 'sort_order' => 0, 'status' => 'active',
                'assigned_by' => $createdBy, 'assigned_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $templateId;
    }

    private function createAssignment(
        int $customerId,
        int $templateId,
        int $teacherId,
        string $role = 'assistant'
    ): int {
        return DB::table('core_course_template_teachers')->insertGetId([
            'customer_id' => $customerId,
            'template_id' => $templateId,
            'teacher_id' => $teacherId,
            'role' => $role,
            'sort_order' => 0,
            'status' => 'active',
            'assigned_by' => null,
            'assigned_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function validAssignmentData(array $overrides = []): array
    {
        return array_merge([
            'teacher_id' => null,
            'role' => 'assistant',
            'sort_order' => 0,
            'status' => 'active',
        ], $overrides);
    }

    private function assignmentCollectionUrl(
        string $area,
        int $templateId
    ): string {
        return "https://tenant-a.localhost/{$area}/course-templates/"
            ."{$templateId}/teachers";
    }

    private function requiredIndicatorCount(string $html, string $field): int
    {
        $previous = libxml_use_internal_errors(true);
        $document = new \DOMDocument;
        $document->loadHTML($html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xpath = new \DOMXPath($document);
        $query = sprintf(
            '//label[@for="%s"]//span[contains(concat(" ", normalize-space(@class), " "), " lf-required-indicator ")]',
            $field
        );

        return $xpath->query($query)->length;
    }
}
