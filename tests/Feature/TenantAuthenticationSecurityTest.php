<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class TenantAuthenticationSecurityTest extends TestCase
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

    public function test_login_only_authenticates_active_user_in_current_tenant(): void
    {
        $tenantA = $this->createTenant('tenant-a');
        $tenantB = $this->createTenant('tenant-b');

        $activeUser = $this->createUser($tenantA, 'active@example.test', 'active');
        $this->createUser($tenantB, 'other@example.test', 'active');
        $this->createUser($tenantA, 'inactive@example.test', 'inactive');

        $this->post('https://tenant-a.localhost/login', [
            'email' => 'other@example.test',
            'password' => 'password123',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post('https://tenant-a.localhost/login', [
            'email' => 'inactive@example.test',
            'password' => 'password123',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post('https://tenant-a.localhost/login', [
            'email' => $activeUser->email,
            'password' => 'password123',
        ])->assertRedirect('https://tenant-a.localhost/admin');
        $this->assertAuthenticatedAs($activeUser);
    }

    public function test_authenticated_user_cannot_access_another_tenant(): void
    {
        $tenantA = $this->createTenant('tenant-a');
        $this->createTenant('tenant-b');
        $user = $this->createUser($tenantA, 'admin@example.test', 'active');

        $this->actingAs($user)
            ->get('https://tenant-b.localhost/admin')
            ->assertForbidden();
    }

    public function test_admin_user_list_does_not_expose_another_tenant(): void
    {
        $tenantA = $this->createTenant('tenant-a');
        $tenantB = $this->createTenant('tenant-b');
        $admin = $this->createUser($tenantA, 'admin-a@example.test', 'active');
        $this->createUser($tenantB, 'admin-b@example.test', 'active');

        $this->actingAs($admin)
            ->get('https://tenant-a.localhost/admin/users')
            ->assertOk()
            ->assertSeeText('admin-a@example.test')
            ->assertDontSeeText('admin-b@example.test');
    }

    public function test_broadcast_auth_uses_the_tenant_authentication_stack(): void
    {
        $tenantA = $this->createTenant('tenant-a');
        $this->createTenant('tenant-b');
        $user = $this->createUser($tenantA, 'admin@example.test', 'active');

        $this->post('https://tenant-a.localhost/broadcasting/auth')
            ->assertRedirect('https://tenant-a.localhost/login');

        $this->actingAs($user)
            ->post('https://tenant-b.localhost/broadcasting/auth')
            ->assertForbidden();
    }

    public function test_unused_breeze_auth_routes_are_removed_but_logout_remains_available(): void
    {
        $tenantId = $this->createTenant('tenant-a');
        $user = $this->createUser($tenantId, 'admin@example.test', 'active');

        $this->get('https://tenant-a.localhost/register')->assertNotFound();
        $this->post('https://tenant-a.localhost/register')->assertNotFound();
        $this->actingAs($user)->get('https://tenant-a.localhost/confirm-password')->assertNotFound();
        $this->actingAs($user)->post('https://tenant-a.localhost/confirm-password')->assertNotFound();
        $this->actingAs($user)->put('https://tenant-a.localhost/password')->assertNotFound();

        $user->forceFill(['status' => 'inactive'])->save();
        Auth::forgetUser();

        $this->actingAs($user->fresh())
            ->post('https://tenant-a.localhost/logout')
            ->assertRedirect('https://tenant-a.localhost/admin/login');
        $this->assertGuest();
    }

    public function test_logout_is_post_only_and_ui_does_not_render_get_logout_links(): void
    {
        $tenantId = $this->createTenant('tenant-a');
        $admin = $this->createUser($tenantId, 'admin@example.test', 'active');
        $teacher = $this->createUser($tenantId, 'teacher@example.test', 'active', 'teacher');
        $student = $this->createUser($tenantId, 'student@example.test', 'active', 'student');

        $this->actingAs($admin)
            ->get('https://tenant-a.localhost/logout')
            ->assertStatus(405);

        $this->actingAs($admin)
            ->get('https://tenant-a.localhost/admin')
            ->assertOk()
            ->assertSee('method="POST" action="https://tenant-a.localhost/logout"', false)
            ->assertDontSee('href="https://tenant-a.localhost/logout"', false)
            ->assertDontSee('href="/logout"', false);

        $this->actingAs($teacher)
            ->get('https://tenant-a.localhost/teacher')
            ->assertOk()
            ->assertSee('method="POST" action="https://tenant-a.localhost/logout"', false)
            ->assertDontSee('href="https://tenant-a.localhost/logout"', false)
            ->assertDontSee('href="/logout"', false);

        $this->actingAs($student)
            ->get('https://tenant-a.localhost/')
            ->assertOk()
            ->assertSee('method="POST" action="https://tenant-a.localhost/logout"', false)
            ->assertDontSee('href="https://tenant-a.localhost/logout"', false)
            ->assertDontSee('href="/logout"', false);
    }

    public function test_factory_users_always_belong_to_a_tenant(): void
    {
        $user = User::factory()->create();

        $this->assertNotNull($user->customer_id);
        $this->assertDatabaseHas('saas_customers', ['id' => $user->customer_id]);
    }

    public function test_customer_id_is_required_and_customer_delete_is_restricted(): void
    {
        $tenantId = $this->createTenant('tenant-a');
        $this->createUser($tenantId, 'admin@example.test', 'active');

        $this->expectException(QueryException::class);
        DB::table('saas_customers')->where('id', $tenantId)->delete();
    }

    private function createTenant(string $slug): int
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

    private function createUser(int $customerId, string $email, string $status, string $role = 'customer_admin'): User
    {
        return User::forceCreate([
            'customer_id' => $customerId,
            'name' => $email,
            'email' => $email,
            'password' => Hash::make('password123'),
            'role' => $role,
            'status' => $status,
            'email_verified_at' => now(),
        ]);
    }
}
