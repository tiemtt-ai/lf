<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\TeacherPermissions;
use App\Support\VerificationMail;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Tests\TestCase;

/** Locking, passwords, email, roles and concurrent edits of accounts (LF-Core-User § Admin User List, 2026-12-24). */
class AdminAccountRulesTest extends TestCase
{
    use RefreshDatabase;

    private const HOST = 'https://tenant-a.localhost';

    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'text/html'];

    private int $customerId;

    private User $owner;

    private User $admin;

    private User $teacher;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'https://localhost', 'app.base_domain' => 'localhost', 'app.tenant_scheme' => 'https']);
        $this->customerId = DB::table('saas_customers')->insertGetId(['name' => 'A', 'slug' => 'tenant-a', 'subdomain' => 'tenant-a', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $this->owner = $this->user('customer_admin', 'owner@example.test');
        $this->admin = $this->user('customer_admin', 'admin@example.test');
        $this->teacher = $this->user('teacher', 'teacher@example.test');
        $this->student = $this->user('student', 'student@example.test');
        DB::table('saas_customers')->where('id', $this->customerId)->update(['owner_user_id' => $this->owner->id]);
    }

    // ---- Khóa / mở khóa ----

    public function test_an_account_is_locked_and_unlocked_from_the_list_and_an_old_page_never_reverses_it(): void
    {
        $this->actingAs($this->admin)->get(self::HOST.'/admin/users?role=teacher')->assertOk()
            ->assertSee('/admin/users/'.$this->teacher->id.'/toggle-status', false)
            ->assertSee('<input type="hidden" name="status" value="inactive">', false);

        foreach ([1, 2] as $time) {
            $this->actingAs($this->admin)->post($this->toggle($this->teacher), ['status' => 'inactive'])
                ->assertSessionHas('success', __('lf.LF_admin_user_message_locked'));
            $this->assertSame('inactive', $this->teacher->fresh()->status, 'sent '.$time.' time(s)');
        }
        $this->assertSame(1, DB::table('saas_audit_logs')->where('action', 'user.status_toggled')->count());

        $this->actingAs($this->admin)->get(self::HOST.'/admin/users?role=teacher&status=inactive')->assertOk()
            ->assertSeeText(__('lf.LF_admin_user_status_locked'))
            ->assertSee('<input type="hidden" name="status" value="active">', false);
        $this->actingAs($this->admin)->post($this->toggle($this->teacher), ['status' => 'active'])
            ->assertSessionHas('success', __('lf.LF_admin_user_message_unlocked'));
        $this->assertSame('active', $this->teacher->fresh()->status);

        $this->actingAs($this->admin)->post($this->toggle($this->teacher))->assertSessionHasErrors('status');
    }

    public function test_nobody_locks_their_own_account(): void
    {
        $this->actingAs($this->admin)->post($this->toggle($this->admin), ['status' => 'inactive'])
            ->assertSessionHasErrors(['status' => __('lf.LF_admin_user_error_lock_self')]);
        $this->assertSame('active', $this->admin->fresh()->status);
        $this->actingAs($this->admin)->get(self::HOST.'/admin/users?role=customer_admin')->assertOk()
            ->assertDontSee('/admin/users/'.$this->admin->id.'/toggle-status', false)
            ->assertSee(__('lf.LF_admin_user_error_lock_self'));
    }

    public function test_locking_a_teacher_names_the_classes_that_need_another_teacher(): void
    {
        $this->assignTo($this->teacher, 'Lớp đang học', 'active');
        $this->assignTo($this->teacher, 'Lớp đã xong', 'completed');

        $this->actingAs($this->admin)->get(self::HOST.'/admin/users?role=teacher')->assertOk()
            ->assertSee(__('lf.LF_admin_user_lock_classes', ['classes' => '"Lớp đang học"']))
            ->assertDontSee('Lớp đã xong');
        $this->actingAs($this->admin)->post($this->toggle($this->teacher), ['status' => 'inactive'])->assertSessionHas('success');
        $this->assertSame('inactive', $this->teacher->fresh()->status);
    }

    public function test_a_person_locked_while_signed_in_is_signed_out_and_told_why(): void
    {
        foreach ([[$this->teacher, '/teacher', '/admin/login'], [$this->student, '/my-courses', '/login']] as [$user, $page, $door]) {
            $user->forceFill(['status' => 'inactive'])->save();

            // A background request keeps the message for the next page.
            $this->actingAs($user)->getJson(self::HOST.$page)->assertForbidden()->assertJson(['message' => __('lf.LF_auth_error_account_locked')]);
            $this->actingAs($user)->withHeaders(self::AJAX)->get(self::HOST.$page)->assertForbidden();
            $this->flushHeaders();
            $this->assertAuthenticatedAs($user);

            $this->actingAs($user)->get(self::HOST.$page)->assertRedirect(self::HOST.$door)
                ->assertSessionHasErrors(['email' => __('lf.LF_auth_error_account_locked')]);
            $this->assertGuest();
            $this->get(self::HOST.$door)->assertOk()->assertSeeText(__('lf.LF_auth_error_account_locked'));
        }
    }

    // ---- Mật khẩu ----

    public function test_a_password_reset_ends_the_open_and_the_remembered_sessions_of_that_account(): void
    {
        $this->teacher->forceFill(['remember_token' => 'remembered'])->save();
        // The teacher is signed in on their own device.
        $this->post(self::HOST.'/login', ['email' => $this->teacher->email, 'password' => 'password123'])->assertRedirect(self::HOST.'/teacher');
        $this->get(self::HOST.'/teacher')->assertOk();
        $device = $this->app['session']->all();

        $this->flushSession();
        $this->actingAs($this->admin)->putJson(self::HOST.'/admin/users/'.$this->teacher->id, [
            'password_reset' => 1, 'password' => 'Brand-new-pass-77', 'password_confirmation' => 'Brand-new-pass-77',
        ])->assertOk();
        $this->assertNotSame('remembered', $this->teacher->fresh()->remember_token);
        // The admin who did it stays signed in.
        $this->get(self::HOST.'/admin/users')->assertOk();

        $this->flushSession();
        $this->app['auth']->forgetGuards();
        foreach ($device as $key => $value) {
            $this->app['session']->put($key, $value);
        }
        $this->get(self::HOST.'/teacher')->assertRedirect(self::HOST.'/admin/login');
        $this->assertGuest();
    }

    // ---- Email ----

    public function test_an_admin_changes_somebodys_email_without_a_new_verification(): void
    {
        Notification::fake();
        $this->actingAs($this->admin)->putJson($this->url($this->teacher), $this->form($this->teacher, ['email' => 'Moi@Example.test']))->assertOk()
            ->assertJson(['redirect' => self::HOST.'/admin/users?role=teacher']);

        $teacher = $this->teacher->fresh();
        $this->assertSame('moi@example.test', $teacher->email);
        $this->assertNotNull($teacher->email_verified_at);
        Notification::assertNothingSent();
        $this->actingAs($teacher)->get(self::HOST.'/teacher')->assertOk();
    }

    public function test_your_own_new_email_is_asked_about_mailed_and_verified(): void
    {
        Notification::fake();
        foreach ([[$this->admin, '/admin/users/'.$this->admin->id.'/edit'], [$this->teacher, '/teacher/profile']] as [$user, $popup]) {
            $this->actingAs($user)->withHeaders(self::AJAX)->get(self::HOST.$popup)->assertOk()
                ->assertSee('data-ui-confirm-initial="'.$user->email.'"', false)->assertSee(__('lf.LF_account_email_change_confirm'));
            $this->flushHeaders();
        }
        // Editing somebody else asks nothing.
        $this->actingAs($this->admin)->withHeaders(self::AJAX)->get(self::HOST.'/admin/users/'.$this->teacher->id.'/edit')->assertOk()
            ->assertDontSee('data-ui-confirm-change', false);
        $this->flushHeaders();

        $requests = [
            [$this->admin, 'putJson', '/admin/users/'.$this->admin->id, ['role' => 'customer_admin']],
            [$this->teacher, 'patchJson', '/teacher/profile', []],
        ];
        foreach ($requests as [$user, $method, $path, $extra]) {
            $email = 'new-'.$user->email;
            $this->actingAs($user)->{$method}(self::HOST.$path, ['name' => $user->name, 'email' => $email, ...$extra])->assertOk()
                ->assertJson(['redirect' => self::HOST.'/verify-email']);
            $this->assertNull($user->fresh()->email_verified_at);
            Notification::assertSentTo($user, VerifyEmail::class);
            $this->actingAs($user->fresh())->get(self::HOST.'/verify-email')->assertOk()
                ->assertSeeText(__('lf.LF_auth_verify_email_changed', ['email' => $email]));
        }
        $this->actingAs($this->student)->patch(self::HOST.'/profile', ['name' => 'S', 'email' => 'new-student@example.test'])
            ->assertRedirect(self::HOST.'/verify-email')->assertSessionHas('status', VerificationMail::SENT);
        Notification::assertSentTo($this->student, VerifyEmail::class);

        $this->actingAs($this->owner)->get(self::HOST.'/admin/users?role=teacher')->assertOk()->assertSeeText(__('lf.LF_admin_user_unverified'));
    }

    public function test_a_failing_mail_server_does_not_turn_a_saved_change_into_an_error(): void
    {
        $this->app['events']->listen(NotificationSending::class, function (): void {
            throw new RuntimeException('smtp down');
        });

        $this->actingAs($this->admin)->putJson($this->url($this->admin), $this->form($this->admin, ['email' => 'admin2@example.test']))
            ->assertOk()->assertJson(['redirect' => self::HOST.'/verify-email']);
        $this->assertSame('admin2@example.test', $this->admin->fresh()->email);
        $this->actingAs($this->admin->fresh())->get(self::HOST.'/verify-email')->assertOk()
            ->assertSeeText(__('lf.LF_auth_verify_email_changed_unsent', ['email' => 'admin2@example.test']));
        $this->actingAs($this->admin->fresh())->post(self::HOST.'/email/verification-notification')
            ->assertSessionHas('status', 'verification-link-failed');
    }

    // ---- Vai trò ----

    public function test_nobody_changes_their_own_role_and_the_popup_does_not_offer_it(): void
    {
        $this->actingAs($this->admin)->putJson($this->url($this->admin), $this->form($this->admin, ['role' => 'teacher']))
            ->assertStatus(422)->assertJsonValidationErrors(['role' => __('lf.LF_admin_user_error_role_self')]);
        $this->assertSame('customer_admin', $this->admin->fresh()->role);
        $this->actingAs($this->admin)->withHeaders(self::AJAX)->get(self::HOST.'/admin/users/'.$this->admin->id.'/edit')->assertOk()
            ->assertDontSee('<option value="teacher"', false)->assertSee(__('lf.LF_admin_user_error_role_self'));
        $this->flushHeaders();
        $this->actingAs($this->owner)->putJson($this->url($this->admin), $this->form($this->admin, ['role' => 'teacher']))->assertOk();
    }

    public function test_a_teacher_with_running_classes_and_a_student_with_running_enrollments_keep_their_role(): void
    {
        foreach (['Lớp A', 'Lớp B', 'Lớp C', 'Lớp D'] as $name) {
            $this->assignTo($this->teacher, $name, 'draft');
        }
        $this->actingAs($this->admin)->putJson($this->url($this->teacher), $this->form($this->teacher, ['role' => 'student']))
            ->assertStatus(422)->assertJsonValidationErrors(['role' => __('lf.LF_admin_user_error_role_has_classes', [
                'classes' => '"Lớp A", "Lớp B", "Lớp C" '.__('lf.LF_admin_user_and_more', ['count' => 1]),
            ])]);
        // Other details still save; finished classes and ended assignments do not hold the role.
        $this->actingAs($this->admin)->putJson($this->url($this->teacher), $this->form($this->teacher, ['name' => 'Tên mới']))->assertOk();
        DB::table('core_course_cohorts')->update(['status' => 'completed']);
        $this->assignTo($this->teacher, 'Lớp cũ', 'active', 'inactive');
        $this->actingAs($this->admin)->putJson($this->url($this->teacher), $this->form($this->teacher->fresh(), ['role' => 'student']))->assertOk();

        $enrollment = $this->enroll($this->student, 'Tiếng Anh 7');
        $blocked = ['role' => __('lf.LF_admin_user_error_role_has_enrollments', ['courses' => '"Tiếng Anh 7"'])];
        $change = fn () => $this->actingAs($this->admin)->putJson($this->url($this->student), $this->form($this->student, ['role' => 'teacher']));
        $change()->assertStatus(422)->assertJsonValidationErrors($blocked);
        // Access is over but the review period still runs.
        DB::table('core_course_enrollments')->where('id', $enrollment)->update(['access_ends_at' => now()->subDay(), 'review_ends_at' => now()->addDay()]);
        $change()->assertStatus(422)->assertJsonValidationErrors($blocked);
        DB::table('core_course_enrollments')->where('id', $enrollment)->update(['review_ends_at' => null]);
        $change()->assertOk();
    }

    // ---- Hai người cùng sửa ----

    public function test_an_account_popup_opened_before_somebody_elses_save_does_not_undo_it(): void
    {
        $version = $this->versionIn($this->actingAs($this->admin)->withHeaders(self::AJAX)->get(self::HOST.'/admin/users/'.$this->teacher->id.'/edit')->getContent());
        $this->flushHeaders();
        $this->actingAs($this->owner)->putJson($this->url($this->teacher), $this->form($this->teacher, ['phone' => '0911']))->assertOk();

        $this->actingAs($this->admin)->putJson($this->url($this->teacher), $this->form($this->teacher, ['name' => 'Cũ', 'form_version' => $version]))
            ->assertStatus(422)->assertJsonValidationErrors(['form_version' => __('lf.LF_admin_user_error_stale')]);
        $this->assertSame('0911', $this->teacher->fresh()->phone);

        $version = $this->versionIn($this->actingAs($this->admin)->withHeaders(self::AJAX)->get(self::HOST.'/admin/users/'.$this->teacher->id.'/edit')->getContent());
        $this->flushHeaders();
        $this->actingAs($this->admin)->putJson($this->url($this->teacher), $this->form($this->teacher, ['name' => 'Mới', 'phone' => '0911', 'form_version' => $version]))->assertOk();
        $this->assertSame('Mới', $this->teacher->fresh()->name);
    }

    public function test_the_permission_popups_reopen_with_the_current_data_when_somebody_saved_first(): void
    {
        $page = self::HOST.'/admin/teacher-permissions';
        $groupA = $this->group('Nhóm A');
        $groupB = $this->group('Nhóm B');

        // The teacher goes to B while the popup of A is open; saving A must not pull them back.
        $version = $this->versionIn($this->actingAs($this->admin)->get("{$page}?group_form=teachers&group_id={$groupA}")->assertOk()->getContent());
        DB::table('users')->where('id', $this->teacher->id)->update(['teacher_permission_group_id' => $groupB]);
        $save = ['shown_teacher_ids' => [$this->teacher->id], 'teacher_ids' => [$this->teacher->id]];
        $response = $this->actingAs($this->admin)->put("{$page}/{$groupA}/teachers", [...$save, 'form_version' => $version])
            ->assertRedirect("{$page}?group_form=teachers&group_id={$groupA}");
        $this->assertSame($groupB, (int) $this->teacher->fresh()->teacher_permission_group_id);
        $html = $this->followRedirects($response)->assertOk()->assertSeeText(__('lf.LF_teacher_permission_error_stale'))->getContent();
        $this->actingAs($this->admin)->put("{$page}/{$groupA}/teachers", [...$save, 'form_version' => $this->versionIn($html)])->assertSessionHas('success');
        $this->assertSame($groupA, (int) $this->teacher->fresh()->teacher_permission_group_id);

        // The same for the group itself.
        $version = $this->versionIn($this->actingAs($this->admin)->get("{$page}?group_form=edit&group_id={$groupA}")->assertOk()->getContent());
        $this->actingAs($this->owner)->put("{$page}/{$groupA}", ['name' => 'Nhóm A2', 'keys' => ['class.operate']])->assertSessionHas('success');
        $response = $this->actingAs($this->admin)->put("{$page}/{$groupA}", ['name' => 'Nhóm A3', 'keys' => [], 'form_version' => $version])
            ->assertRedirect("{$page}?group_form=edit&group_id={$groupA}");
        $this->assertDatabaseHas(TeacherPermissions::GROUPS_TABLE, ['id' => $groupA, 'name' => 'Nhóm A2']);
        $html = $this->followRedirects($response)->assertOk()->assertSeeText(__('lf.LF_teacher_permission_error_stale'))
            ->assertSee('value="Nhóm A2"', false)->assertDontSee('Nhóm A3')->getContent();
        $this->actingAs($this->admin)->put("{$page}/{$groupA}", ['name' => 'Nhóm A3', 'keys' => [], 'form_version' => $this->versionIn($html)])->assertSessionHas('success');
    }

    // ---- Dữ liệu nhập, tìm kiếm, nhật ký ----

    public function test_every_account_form_refuses_the_same_input_and_stores_emails_in_lower_case(): void
    {
        $bad = ['name' => str_repeat('a', 256), 'date_of_birth' => now()->addDay()->format('Y-m-d')];
        foreach ([
            [$this->admin, 'postJson', '/admin/users', ['email' => 'x@example.test', 'role' => 'student', 'password' => 'password123', 'password_confirmation' => 'password123']],
            [$this->admin, 'putJson', '/admin/users/'.$this->teacher->id, ['email' => $this->teacher->email, 'role' => 'teacher']],
            [$this->admin, 'patchJson', '/admin/my-account', []],
            [$this->teacher, 'patchJson', '/teacher/profile', ['email' => $this->teacher->email]],
            [$this->student, 'patchJson', '/profile', ['email' => $this->student->email]],
        ] as [$user, $method, $path, $extra]) {
            $this->actingAs($user)->{$method}(self::HOST.$path, [...$bad, ...$extra])->assertStatus(422)
                ->assertJsonValidationErrors(['name', 'date_of_birth' => __('lf.LF_account_error_birth_future')]);
            $this->actingAs($user)->{$method}(self::HOST.$path, [...$extra, 'name' => ['x']])->assertStatus(422)->assertJsonValidationErrors(['name']);
        }

        $this->actingAs($this->admin)->postJson(self::HOST.'/admin/users', [
            'name' => 'T', 'email' => 'Co.Giao@Example.test', 'role' => 'teacher', 'password' => 'password123', 'password_confirmation' => 'password123',
        ])->assertCreated();
        $this->assertDatabaseHas('users', ['email' => 'co.giao@example.test']);

        // An address stored in capitals earlier is the same address: saving asks for no verification.
        DB::table('users')->where('id', $this->teacher->id)->update(['email' => 'Teacher@Example.test']);
        $this->actingAs($this->teacher->fresh())->patchJson(self::HOST.'/teacher/profile', ['name' => 'T', 'email' => 'Teacher@Example.test'])->assertOk();
        $this->assertSame('teacher@example.test', $this->teacher->fresh()->email);
        $this->assertNotNull($this->teacher->fresh()->email_verified_at);
    }

    public function test_the_search_box_takes_wildcards_literally_and_ignores_a_keyword_that_is_not_text(): void
    {
        $this->actingAs($this->admin)->get(self::HOST.'/admin/users?role=student&keyword[]=x')->assertOk()->assertSeeText($this->student->email);
        $this->actingAs($this->admin)->get(self::HOST.'/admin/users?role=student&keyword=student%25test')->assertOk()->assertDontSeeText($this->student->email);
        $this->actingAs($this->admin)->get(self::HOST.'/admin/users?role=student&keyword=student@')->assertOk()->assertSeeText($this->student->email);
    }

    public function test_a_change_of_the_organization_is_audited(): void
    {
        $save = fn (string $name) => $this->actingAs($this->admin)->patchJson(self::HOST.'/admin/organization', ['name' => $name, 'email' => 'Hi@Example.test'])->assertOk();
        $save('Trung tâm mới');
        $save('Trung tâm mới');

        $logs = DB::table('saas_audit_logs')->where('action', 'customer.updated')->get();
        $this->assertCount(1, $logs, 'saving the same values records nothing');
        $this->assertSame($this->admin->id, (int) $logs[0]->actor_id);
        $this->assertSame('A', json_decode($logs[0]->before, true)['name']);
        $this->assertSame(['name' => 'Trung tâm mới', 'email' => 'hi@example.test', 'phone' => null], json_decode($logs[0]->after, true));
    }

    // ---- Helpers ----

    private function user(string $role, string $email): User
    {
        return User::forceCreate(['customer_id' => $this->customerId, 'name' => ucfirst($role), 'email' => $email, 'password' => Hash::make('password123'), 'role' => $role, 'status' => 'active', 'email_verified_at' => now()]);
    }

    private function url(User $user): string
    {
        return self::HOST.'/admin/users/'.$user->id;
    }

    private function toggle(User $user): string
    {
        return $this->url($user).'/toggle-status';
    }

    private function form(User $user, array $changes = []): array
    {
        return [...['name' => $user->name, 'email' => $user->email, 'phone' => $user->phone, 'role' => $user->role], ...$changes];
    }

    private function versionIn(string $html): string
    {
        $this->assertSame(1, preg_match('/name="form_version"\s+value="([0-9a-f]{32})"/', $html, $match));

        return $match[1];
    }

    private function group(string $name): int
    {
        return DB::table(TeacherPermissions::GROUPS_TABLE)->insertGetId(['customer_id' => $this->customerId, 'name' => $name, 'is_default' => null, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function product(string $title): int
    {
        return DB::table('core_course_products')->insertGetId([
            'customer_id' => $this->customerId, 'product_code' => 'P-'.uniqid(), 'title' => $title, 'slug' => 'p-'.uniqid(),
            'product_type' => 'single_course', 'thumbnail_type' => 'image', 'price' => 0, 'currency' => 'VND', 'enrollment_type' => 'paid',
            'enrollment_count' => 0, 'is_certificate_enabled' => false, 'is_refundable' => false, 'show_enrollment_count' => true,
            'is_featured' => false, 'sort_order' => 0, 'visibility' => 'public', 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function version(): int
    {
        $template = DB::table('core_course_templates')->insertGetId([
            'course_type' => 'blended', 'customer_id' => $this->customerId, 'title' => 'T', 'estimated_minutes_per_lesson' => 0,
            'lesson_count' => 0, 'working_revision' => 1, 'status' => 'active', 'created_by' => $this->admin->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return DB::table('core_course_template_versions')->insertGetId([
            'course_type_snapshot' => 'blended', 'customer_id' => $this->customerId, 'template_id' => $template, 'version_number' => 1,
            'version_code' => 'V-'.$template, 'is_current' => true, 'title_snapshot' => 'V', 'estimated_minutes_per_lesson_snapshot' => 0,
            'lesson_count_snapshot' => 0, 'source_working_revision' => 1, 'status' => 'published', 'published_at' => now(),
            'published_by' => $this->admin->id, 'source_template_updated_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function assignTo(User $teacher, string $class, string $classStatus, string $status = 'active'): void
    {
        $cohort = DB::table('core_course_cohorts')->insertGetId([
            'customer_id' => $this->customerId, 'product_id' => $this->product($class), 'version_id' => $this->version(), 'code' => 'C-'.uniqid(),
            'name' => $class, 'status' => $classStatus, 'start_date' => '2026-07-01', 'end_date' => '2027-08-31', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('core_course_cohort_teachers')->insert([
            'customer_id' => $this->customerId, 'cohort_id' => $cohort, 'teacher_id' => $teacher->id, 'role' => 'primary_teacher',
            'status' => $status, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function enroll(User $student, string $product): int
    {
        return DB::table('core_course_enrollments')->insertGetId([
            'customer_id' => $this->customerId, 'product_id' => $this->product($product), 'version_id' => $this->version(), 'student_id' => $student->id,
            'source' => 'admin', 'enrolled_by' => $this->admin->id, 'status' => 'active', 'enrolled_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
