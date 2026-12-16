<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

/**
 * Two login doors, one mechanism (ADR-0043): `/login` in the tenant-website look,
 * `/admin/login` in the back office look. Either door accepts every role and
 * redirects by role.
 */
class LoginDoorsTest extends TestCase
{
    use RefreshDatabase;

    private const HOST = 'https://tenant-a.localhost';

    private const LEARNER_DOOR = self::HOST.'/login';

    private const BACKOFFICE_DOOR = self::HOST.'/admin/login';

    private const DESTINATIONS = [
        'customer_admin' => '/admin',
        'teacher' => '/teacher',
        'student' => '/my-courses',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.url' => 'https://localhost',
            'app.base_domain' => 'localhost',
            'app.tenant_scheme' => 'https',
            'mail.default' => 'array',
        ]);
    }

    public function test_each_door_renders_its_own_look_and_recovery_link(): void
    {
        $this->createTenant('tenant-a');

        $this->get(self::LEARNER_DOOR)->assertOk()
            ->assertViewIs('auth.login')
            ->assertSee('sb2b-header', false)
            ->assertDontSee('lf-login-header', false)
            ->assertSee('href="'.self::HOST.'/forgot-password"', false);

        $this->get(self::BACKOFFICE_DOOR)->assertOk()
            ->assertViewIs('auth.backoffice.login')
            ->assertSee('lf-login-header', false)
            ->assertDontSee('sb2b-header', false)
            ->assertSeeText(__('lf.LF_auth_login_system_description'))
            ->assertSee('action="'.self::LEARNER_DOOR.'"', false)
            ->assertSee('href="'.self::HOST.'/admin/forgot-password"', false);
    }

    public function test_either_door_accepts_every_role_and_redirects_by_role(): void
    {
        $customerId = $this->createTenant('tenant-a');

        foreach ([self::LEARNER_DOOR, self::BACKOFFICE_DOOR] as $door) {
            foreach (self::DESTINATIONS as $role => $destination) {
                $user = $this->createUser($customerId, $role, $role.'-'.md5($door).'@example.test');

                $this->from($door)->post(self::LEARNER_DOOR, [
                    'email' => $user->email,
                    'password' => 'password123',
                ])->assertRedirect(self::HOST.$destination)->assertSessionHasNoErrors();

                $this->assertAuthenticatedAs($user);

                $this->post(self::HOST.'/logout')
                    ->assertRedirect($role === 'student' ? self::LEARNER_DOOR : self::BACKOFFICE_DOOR);
                $this->assertGuest();
            }
        }
    }

    public function test_wrong_password_gives_the_same_answer_at_both_doors(): void
    {
        $customerId = $this->createTenant('tenant-a');
        $student = $this->createUser($customerId, 'student');
        $admin = $this->createUser($customerId, 'customer_admin');

        foreach ([self::LEARNER_DOOR, self::BACKOFFICE_DOOR] as $door) {
            foreach ([$student, $admin] as $user) {
                $this->from($door)->post(self::LEARNER_DOOR, [
                    'email' => $user->email,
                    'password' => 'wrong-password',
                ])
                    ->assertRedirect($door)
                    ->assertSessionHasErrors(['email' => trans('auth.failed')]);

                $this->assertGuest();
            }
        }
    }

    public function test_both_doors_share_one_attempt_limit(): void
    {
        $customerId = $this->createTenant('tenant-a');
        $teacher = $this->createUser($customerId, 'teacher');

        foreach (range(1, 5) as $attempt) {
            $this->from($attempt % 2 ? self::LEARNER_DOOR : self::BACKOFFICE_DOOR)->post(self::LEARNER_DOOR, [
                'email' => $teacher->email,
                'password' => 'wrong-password',
            ])->assertSessionHasErrors(['email' => trans('auth.failed')]);
        }

        $this->from(self::BACKOFFICE_DOOR)->post(self::LEARNER_DOOR, [
            'email' => $teacher->email,
            'password' => 'password123',
        ])->assertRedirect(self::BACKOFFICE_DOOR)->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_both_doors_keep_tenant_isolation(): void
    {
        $tenantA = $this->createTenant('tenant-a');
        $tenantB = $this->createTenant('tenant-b');
        $studentB = $this->createUser($tenantB, 'student', 'student-b@example.test');
        $adminB = $this->createUser($tenantB, 'customer_admin', 'admin-b@example.test');
        $this->createUser($tenantA, 'student');

        foreach ([self::LEARNER_DOOR, self::BACKOFFICE_DOOR] as $door) {
            foreach ([$studentB, $adminB] as $user) {
                $this->from($door)->post(self::LEARNER_DOOR, [
                    'email' => $user->email,
                    'password' => 'password123',
                ])
                    ->assertRedirect($door)
                    ->assertSessionHasErrors(['email' => trans('auth.failed')]);

                $this->assertGuest();
            }
        }

        $this->post('https://tenant-b.localhost/login', [
            'email' => $adminB->email,
            'password' => 'password123',
        ])->assertRedirect('https://tenant-b.localhost/admin');
        $this->assertAuthenticatedAs($adminB);
    }

    public function test_old_learner_link_moves_permanently_to_login(): void
    {
        $this->createTenant('tenant-a');

        $this->get(self::LEARNER_DOOR.'?experience=student')->assertStatus(301)->assertRedirect(self::LEARNER_DOOR);
        $this->get(self::HOST.'/forgot-password?experience=student')->assertOk()->assertViewIs('auth.forgot-password');
    }

    public function test_guest_is_sent_to_the_door_of_the_page(): void
    {
        $this->createTenant('tenant-a');

        $this->get(self::HOST.'/my-courses')->assertRedirect(self::LEARNER_DOOR);
        $this->get(self::HOST.'/profile')->assertRedirect(self::LEARNER_DOOR);
        $this->get(self::HOST.'/admin')->assertRedirect(self::BACKOFFICE_DOOR);
        $this->get(self::HOST.'/teacher')->assertRedirect(self::BACKOFFICE_DOOR);
    }

    public function test_password_recovery_follows_the_door_and_the_role(): void
    {
        Notification::fake();
        $customerId = $this->createTenant('tenant-a');

        $this->get(self::HOST.'/forgot-password')->assertOk()
            ->assertViewIs('auth.forgot-password')
            ->assertSee('href="'.self::LEARNER_DOOR.'"', false);
        $this->get(self::HOST.'/admin/forgot-password')->assertOk()
            ->assertViewIs('auth.backoffice.forgot-password')
            ->assertSee('href="'.self::BACKOFFICE_DOOR.'"', false)
            ->assertSee('action="'.self::HOST.'/forgot-password"', false);

        foreach ([
            'student' => ['/reset-password/', 'auth.reset-password', self::LEARNER_DOOR],
            'teacher' => ['/admin/reset-password/', 'auth.backoffice.reset-password', self::BACKOFFICE_DOOR],
            'customer_admin' => ['/admin/reset-password/', 'auth.backoffice.reset-password', self::BACKOFFICE_DOOR],
        ] as $role => [$path, $view, $door]) {
            $user = $this->createUser($customerId, $role);

            $user->sendPasswordResetNotification('door-token');
            Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user, $path) {
                $this->assertStringStartsWith(self::HOST.$path.'door-token?email=', $notification->toMail($user)->actionUrl);

                return true;
            });

            $token = Password::createToken($user);
            $this->get(self::HOST.$path.$token.'?email='.urlencode($user->email))->assertOk()->assertViewIs($view);

            $this->post(self::HOST.'/reset-password', [
                'token' => $token, 'email' => $user->email,
                'password' => 'new-password-456', 'password_confirmation' => 'new-password-456',
            ])->assertRedirect($door);
            $this->assertTrue(Hash::check('new-password-456', $user->fresh()->password));
        }
    }

    public function test_no_third_role_door_exists(): void
    {
        $this->createTenant('tenant-a');

        foreach (['/admin-login', '/teacher-login', '/student-login', '/teacher/login'] as $path) {
            $this->assertNotSame(200, $this->get(self::HOST.$path)->getStatusCode(), $path);
        }
    }

    private function createTenant(string $subdomain): int
    {
        return DB::table('saas_customers')->insertGetId([
            'name' => ucfirst($subdomain),
            'slug' => $subdomain,
            'subdomain' => $subdomain,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createUser(int $customerId, string $role, ?string $email = null): User
    {
        return User::forceCreate([
            'customer_id' => $customerId,
            'name' => ucfirst(str_replace('_', ' ', $role)),
            'email' => $email ?? $role.'@example.test',
            'password' => Hash::make('password123'),
            'role' => $role,
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
    }
}
