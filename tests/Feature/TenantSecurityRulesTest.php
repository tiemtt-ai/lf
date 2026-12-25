<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\TenantAddress;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/** Registration, sign-in limits, account mail, verification links and headers (LF-Core-Auth, 2026-12-24). */
class TenantSecurityRulesTest extends TestCase
{
    use RefreshDatabase;

    private const ROOT = 'https://localhost';

    private const HOST = 'https://tenant-a.localhost';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.url' => self::ROOT,
            'app.base_domain' => 'localhost',
            'app.tenant_scheme' => 'https',
            'mail.default' => 'array',
            'mail.from.address' => 'no-reply@learnforge.test',
            'auth.timebox_duration' => 1000, // the pause of a wrong password, not what is tested here
        ]);
    }

    public function test_reserved_names_cannot_be_registered(): void
    {
        foreach (['WWW', 'Admin', 'api', 'Mail', 'Login', 'Support', 'LearnForge', 'Learn Forge Support'] as $name) {
            $this->travel(1)->minutes(); // five registrations a minute
            $this->post(self::ROOT.'/register-customer', $this->registration(['customer_name' => $name]))
                ->assertSessionHasErrors('slug');
        }

        $this->assertDatabaseCount('saas_customers', 0);
        $this->assertFalse(TenantAddress::isReserved('trung-tam-mai'));
    }

    public function test_registration_survives_a_failing_mail_server_and_stores_a_normal_email(): void
    {
        $this->breakMail();

        $this->post(self::ROOT.'/register-customer', $this->registration(['email' => 'Owner@Acme.TEST']))
            ->assertRedirect(self::ROOT.'/register-customer/done');

        $this->assertDatabaseHas('users', ['email' => 'owner@acme.test', 'email_verified_at' => null]);
        $this->get(self::ROOT.'/register-customer/done')->assertOk()
            ->assertSeeText(__('lf.LF_auth_register_done_mail_failed', ['email' => 'owner@acme.test']));

        // One email, one tenant: the answer says so.
        $this->post(self::ROOT.'/register-customer', $this->registration(['customer_name' => 'Another', 'email' => 'OWNER@acme.test']))
            ->assertSessionHasErrors(['email' => __('lf.LF_account_error_email_taken')]);
    }

    public function test_the_verification_link_of_a_registration_opens_on_the_new_tenant(): void
    {
        Notification::fake();
        route('public.home'); // a link made earlier in the same request must not decide the host

        $this->post(self::ROOT.'/register-customer', $this->registration())->assertSessionHasNoErrors();

        $user = User::where('email', 'owner@acme.test')->firstOrFail();
        Notification::assertSentTo($user, VerifyEmail::class);
        $link = $this->verificationLink($user);
        $this->assertStringStartsWith('https://acme-academy.localhost/verify-email/'.$user->id.'/', $link);
        $this->actingAs($user)->get($link)->assertRedirect('https://acme-academy.localhost/dashboard?verified=1');
    }

    public function test_the_page_after_registration_needs_a_registration(): void
    {
        $this->get(self::ROOT.'/register-customer/done')->assertRedirect(self::ROOT.'/register-customer');
    }

    public function test_forgot_password_answers_the_same_with_a_failing_mail_server(): void
    {
        $user = $this->user($this->tenant(), 'student');
        $this->breakMail();

        foreach ([$user->email, 'nobody@example.test'] as $email) {
            $this->from(self::HOST.'/forgot-password')->post(self::HOST.'/forgot-password', ['email' => $email])
                ->assertRedirect(self::HOST.'/forgot-password')
                ->assertSessionHasNoErrors()
                ->assertSessionHas('status', __('passwords.sent'));
        }
    }

    public function test_forgot_password_still_sends_the_mail_whatever_case_the_email_is_typed_in(): void
    {
        Notification::fake();
        $user = $this->user($this->tenant(), 'student');

        $this->post(self::HOST.'/forgot-password', ['email' => strtoupper($user->email)])->assertRedirect();

        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_a_locked_account_is_told_so_only_with_the_right_password(): void
    {
        $user = $this->user($this->tenant(), 'teacher', ['status' => 'inactive']);

        $this->login($user->email, 'wrong-password')->assertSessionHasErrors(['email' => __('auth.failed')]);
        $this->login($user->email)->assertSessionHasErrors(['email' => __('lf.LF_auth_error_account_locked')]);
        $this->assertGuest();
    }

    public function test_one_account_is_limited_across_addresses_and_another_tenant_is_not(): void
    {
        $customerId = $this->tenant();
        $user = $this->user($customerId, 'teacher');
        $other = $this->user($this->tenant('tenant-b'), 'teacher', ['email' => 'other@example.test']);

        foreach (range(1, 20) as $attempt) {
            $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.'.$attempt]);
            $this->login($user->email, 'wrong-password')->assertSessionHasErrors(['email' => __('auth.failed')]);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.99']);
        $this->login($user->email)->assertSessionHasErrors(['email' => __('auth.throttle', ['minutes' => 15])]);
        $this->login($user->email)->assertSessionHasErrors('email');
        $this->assertGuest();

        // Written once, for the attempt that reached the limit.
        $log = DB::table('saas_audit_logs')->where('action', 'auth.login_limited')->get();
        $this->assertCount(1, $log);
        $this->assertSame([$customerId, $user->id, '{"scope":"account"}'], [(int) $log[0]->customer_id, (int) $log[0]->target_user_id, $log[0]->after]);

        $this->post('https://tenant-b.localhost/login', ['email' => $other->email, 'password' => 'password123'])
            ->assertRedirect('https://tenant-b.localhost/teacher');
        $this->post('https://tenant-b.localhost/logout');

        $this->travel(16)->minutes();
        $this->login($user->email)->assertRedirect(self::HOST.'/teacher');
    }

    public function test_one_address_trying_many_accounts_is_limited(): void
    {
        $user = $this->user($this->tenant(), 'student');

        foreach (range(1, 100) as $attempt) {
            $this->login('guess-'.$attempt.'@example.test', 'wrong-password');
        }

        $this->login($user->email)->assertSessionHasErrors(['email' => __('auth.throttle', ['minutes' => 15])]);
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.50']);
        $this->login($user->email)->assertRedirect(self::HOST.'/my-courses');
    }

    public function test_sign_in_and_password_reset_are_written_to_the_audit_log(): void
    {
        $customerId = $this->tenant();
        $user = $this->user($customerId, 'student');

        $this->login($user->email)->assertRedirect(self::HOST.'/my-courses');
        $this->post(self::HOST.'/logout');
        $this->post(self::HOST.'/reset-password', [
            'token' => Password::createToken($user), 'email' => $user->email,
            'password' => 'new-password-456', 'password_confirmation' => 'new-password-456',
        ])->assertRedirect(self::HOST.'/login')->assertSessionHas('status', __('passwords.reset'));

        $this->assertDatabaseHas('saas_audit_logs', ['customer_id' => $customerId, 'action' => 'auth.login', 'actor_id' => $user->id, 'target_user_id' => $user->id]);
        $this->assertDatabaseHas('saas_audit_logs', ['customer_id' => $customerId, 'action' => 'auth.password_reset', 'actor_id' => null, 'target_user_id' => $user->id]);
    }

    public function test_a_verification_link_opened_before_signing_in_is_finished_after_it(): void
    {
        $customerId = $this->tenant();

        foreach (['customer_admin' => '/admin/login', 'student' => '/login'] as $role => $door) {
            $user = $this->user($customerId, $role, ['email_verified_at' => null]);
            $link = $this->verificationLink($user);

            $this->get($link)->assertRedirect(self::HOST.$door);
            $this->get(self::HOST.$door)->assertOk()->assertSeeText(__('lf.LF_auth_verify_login_first'));
            $this->login($user->email)->assertRedirect($link);
            $this->get($link)->assertRedirect(self::HOST.'/dashboard?verified=1');

            $this->assertNotNull($user->fresh()->email_verified_at);
            $this->assertDatabaseHas('saas_audit_logs', ['action' => 'auth.email_verified', 'target_user_id' => $user->id]);
            $this->post(self::HOST.'/logout');
        }
    }

    public function test_signing_in_returns_to_no_other_page_than_the_verification_link(): void
    {
        $customerId = $this->tenant();
        $user = $this->user($customerId, 'student');

        foreach ([
            'https://evil.test/verify-email/1/'.str_repeat('a', 40),
            'https://tenant-b.localhost/verify-email/1/'.str_repeat('a', 40),
            self::HOST.'/admin',
        ] as $url) {
            $this->withSession(['url.intended' => $url]);
            $this->login($user->email)->assertRedirect(self::HOST.'/my-courses');
            $this->post(self::HOST.'/logout');
        }
    }

    public function test_a_verification_link_that_cannot_be_used_says_why(): void
    {
        $customerId = $this->tenant();
        $user = $this->user($customerId, 'student', ['email_verified_at' => null]);
        $other = $this->user($customerId, 'teacher');
        $link = $this->verificationLink($user);

        $this->actingAs($other)->get($link)->assertForbidden()
            ->assertViewIs('auth.verify-email-other')
            ->assertSeeText($other->email)->assertDontSeeText($user->email);
        $this->assertNull($user->fresh()->email_verified_at);

        $this->actingAs($user)->get($link.'0')->assertRedirect(self::HOST.'/verify-email');
        $this->assertNull($user->fresh()->email_verified_at);

        $this->travel(61)->minutes();
        $this->actingAs($user)->get($link)->assertRedirect(self::HOST.'/verify-email');
        $this->get(self::HOST.'/verify-email')->assertOk()->assertSeeText(__('lf.LF_auth_verify_expired', ['email' => $user->email]));
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_account_mails_speak_the_language_of_the_page_and_name_the_tenant(): void
    {
        $user = $this->user($this->tenant(), 'student');

        foreach (['vi' => 'Đặt lại mật khẩu tại Tenant A', 'en' => 'Reset your password at Tenant A'] as $locale => $subject) {
            app()->setLocale($locale);
            URL::forceRootUrl(self::HOST);
            URL::forceScheme('https');
            $mail = (new ResetPassword('token-1'))->toMail($user);

            $this->assertSame($subject, $mail->subject);
            $this->assertSame(['no-reply@learnforge.test', 'Tenant A ('.config('app.name').')'], $mail->from);
            $this->assertStringStartsWith(self::HOST.'/reset-password/token-1?', $mail->actionUrl);
            $html = (string) $mail->render();
            $this->assertStringContainsString(__('lf.LF_auth_mail_reset_body', ['tenant' => 'Tenant A']), $html);
            $this->assertStringNotContainsString('LF_auth_', $html);
        }
        $this->assertStringContainsString('Verify your email at', (new VerifyEmail)->toMail($user)->subject);
    }

    public function test_a_tenant_name_cannot_put_a_link_into_a_mail(): void
    {
        $customerId = $this->tenant();
        DB::table('saas_customers')->where('id', $customerId)->update(['name' => "Win [here](https://evil.test) www.evil.test\n<b>now</b>"]);
        $mail = (new VerifyEmail)->toMail($this->user($customerId, 'student'));

        $this->assertStringNotContainsString('evil.test', $mail->subject.$mail->from[1].$mail->render());
        $this->assertStringNotContainsString("\n", $mail->subject);
    }

    public function test_a_paused_tenant_says_so_and_opens_nothing(): void
    {
        $customerId = $this->tenant();
        $user = $this->user($customerId, 'customer_admin');

        foreach (['suspended', 'inactive'] as $status) {
            DB::table('saas_customers')->where('id', $customerId)->update(['status' => $status]);
            $this->get(self::HOST.'/login')->assertStatus(503)
                ->assertSeeText(__('lf.LF_common_message_public_tenant_paused', ['tenant' => 'Tenant A']))
                ->assertDontSee('href="'.self::HOST, false);
            $this->actingAs($user)->get(self::HOST.'/admin')->assertStatus(503);
            $this->actingAs($user)->getJson(self::HOST.'/admin')->assertStatus(503)->assertJsonStructure(['message']);
            $this->login($user->email)->assertStatus(503);
        }

        DB::table('saas_customers')->where('id', $customerId)->update(['status' => 'archived']);
        $this->get(self::HOST.'/login')->assertNotFound();
    }

    public function test_every_answer_carries_the_security_headers(): void
    {
        $this->tenant();

        foreach ([self::HOST.'/login', self::HOST.'/no-such-page', self::ROOT.'/', self::HOST.'/admin'] as $url) {
            $this->get($url)
                ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
                ->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
                ->assertHeader('Strict-Transport-Security', 'max-age=31536000');
        }

        $this->get('http://tenant-a.localhost/login')->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_forwarded_addresses_count_only_from_a_trusted_proxy(): void
    {
        $user = $this->user($this->tenant(), 'student');
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.5']);

        foreach ([null => '10.0.0.5', '10.0.0.0/8' => '198.51.100.7'] as $proxies => $address) {
            config(['trustedproxy.proxies' => $proxies ?: null]);
            $this->withHeader('X-Forwarded-For', '198.51.100.7');
            $this->login($user->email)->assertRedirect();
            $this->assertSame($address, DB::table('saas_audit_logs')->where('action', 'auth.login')->latest('id')->value('ip_address'));
            $this->post(self::HOST.'/logout');
        }
    }

    public function test_a_registration_never_verified_gives_its_name_and_email_back_after_seven_days(): void
    {
        $this->post(self::ROOT.'/register-customer', $this->registration())->assertSessionHasNoErrors();
        $tenant = DB::table('saas_customers')->where('slug', 'acme-academy')->first();

        $this->travel(6)->days();
        $this->artisan('tenant:release-unverified')->assertSuccessful();
        $this->assertDatabaseHas('saas_customers', ['id' => $tenant->id, 'slug' => 'acme-academy', 'status' => 'active']);

        // Signing in without verifying does not keep it.
        $this->post('https://acme-academy.localhost/login', ['email' => 'owner@acme.test', 'password' => 'password123', 'remember' => '1'])->assertRedirect();
        $this->post('https://acme-academy.localhost/logout');

        $this->travel(2)->days();
        $this->artisan('tenant:release-unverified', ['--dry-run' => true])->assertSuccessful();
        $this->assertDatabaseHas('saas_customers', ['id' => $tenant->id, 'status' => 'active']);
        $this->artisan('tenant:release-unverified')->assertSuccessful();

        $this->assertDatabaseHas('saas_customers', ['id' => $tenant->id, 'slug' => 'acme-academy-released-'.$tenant->id, 'subdomain' => null, 'status' => 'inactive']);
        $this->assertDatabaseHas('users', ['id' => $tenant->owner_user_id, 'email' => 'released-'.$tenant->owner_user_id.'@released.invalid', 'status' => 'inactive']);
        $this->assertDatabaseHas('saas_audit_logs', ['customer_id' => $tenant->id, 'action' => 'customer.registration_released', 'actor_id' => null]);
        $this->get('https://acme-academy.localhost/login')->assertNotFound();

        $this->post(self::ROOT.'/register-customer', $this->registration())->assertSessionHasNoErrors();
        $this->assertDatabaseHas('saas_customers', ['slug' => 'acme-academy', 'status' => 'active']);
    }

    public function test_a_tenant_in_use_is_never_released(): void
    {
        $keep = function (string $name, callable $change): int {
            $this->travel(1)->minutes();
            $this->post(self::ROOT.'/register-customer', $this->registration(['customer_name' => $name, 'email' => strtolower($name).'@example.test']))
                ->assertSessionHasNoErrors();
            $tenant = DB::table('saas_customers')->where('slug', strtolower($name))->first();
            $change((int) $tenant->id, (int) $tenant->owner_user_id);

            return (int) $tenant->id;
        };

        $ids = [
            $keep('Verified', fn ($id, $owner) => DB::table('users')->where('id', $owner)->update(['email_verified_at' => now()])),
            // Verified long ago, then changed the email and has not verified the new one yet.
            $keep('Changed', fn ($id, $owner) => DB::table('users')->where('id', $owner)->update(['updated_at' => now()->addDay()])),
            $keep('Staffed', fn ($id) => $this->user($id, 'teacher', ['email' => 'staff@example.test'])),
            $keep('Active', fn ($id, $owner) => DB::table('saas_audit_logs')->insert(['customer_id' => $id, 'target_user_id' => $owner, 'action' => 'auth.email_verified', 'created_at' => now()])),
            // No record of how it came to be, as tenants made by hand or by a seeder.
            $keep('Seeded', fn ($id) => DB::table('saas_audit_logs')->where('customer_id', $id)->delete()),
        ];

        $this->travel(30)->days();
        $this->artisan('tenant:release-unverified')->assertSuccessful();

        $this->assertSame(5, DB::table('saas_customers')->whereIn('id', $ids)->where('status', 'active')->whereNotNull('subdomain')->count());
    }

    /** @param  array<string, string>  $overrides */
    private function registration(array $overrides = []): array
    {
        return array_merge([
            'customer_name' => 'Acme Academy',
            'organization_type' => 'training_center',
            'name' => 'Acme Owner',
            'email' => 'owner@acme.test',
            'phone' => '0900000000',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ], $overrides);
    }

    private function breakMail(): void
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);
    }

    private function login(string $email, string $password = 'password123')
    {
        return $this->post(self::HOST.'/login', ['email' => $email, 'password' => $password]);
    }

    private function verificationLink(User $user): string
    {
        return (new VerifyEmail)->toMail($user)->actionUrl;
    }

    private function tenant(string $slug = 'tenant-a'): int
    {
        return DB::table('saas_customers')->insertGetId([
            'name' => ucwords(str_replace('-', ' ', $slug)), 'slug' => $slug, 'subdomain' => $slug, 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @param  array<string, mixed>  $overrides */
    private function user(int $customerId, string $role, array $overrides = []): User
    {
        return User::forceCreate(array_merge([
            'customer_id' => $customerId, 'name' => $role, 'email' => $role.'@example.test',
            'password' => Hash::make('password123'), 'role' => $role, 'status' => 'active', 'email_verified_at' => now(),
        ], $overrides));
    }
}
