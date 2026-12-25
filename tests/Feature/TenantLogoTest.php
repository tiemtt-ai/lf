<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\MediaShareService;
use App\Services\TenantLogoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Logo của trung tâm (ADR-0045): one per tenant, a media_file_usages row customer / image; an admin sets and removes it on
 * the Organization page; the website, the sign-in pages and the back office show it, or the tenant's name without one.
 */
class TenantLogoTest extends TestCase
{
    use RefreshDatabase;

    private const SITE = 'https://tenant-a.localhost';

    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];

    private int $customerId;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'https://localhost', 'app.base_domain' => 'localhost', 'app.tenant_scheme' => 'https', 'media.disk' => 'media_local']);
        Storage::fake('media_local');

        $this->customerId = $this->tenant('tenant-a', 'Trung tâm Ánh Dương');
    }

    public function test_without_a_logo_every_place_shows_the_tenant_name_and_no_other_brand(): void
    {
        $admin = $this->user('customer_admin');
        foreach (['/' => 'sb2b-brand__name', '/login' => 'sb2b-brand__name', '/admin/login' => 'lf-login-tenant', '/admin/forgot-password' => 'lf-login-tenant'] as $path => $class) {
            $this->get(self::SITE.$path)->assertOk()
                ->assertSee('<strong class="'.$class.'">Trung tâm Ánh Dương</strong>', false)
                ->assertDontSee('alt="Master Korean"', false)->assertDontSee('alt="VISANG Vietnam"', false);
        }
        $this->actingAs($admin)->get(self::SITE.'/admin/organization')->assertOk()
            ->assertSee('<strong class="admin-brand-name">Trung tâm Ánh Dương</strong>', false)
            ->assertSee('<span class="admin-brand-symbol" aria-hidden="true">T</span>', false)
            ->assertSeeText(__('lf.LF_admin_logo_add'))->assertDontSee('data-avatar-remove', false)
            ->assertDontSee('alt="Master Korean"', false);
    }

    public function test_an_admin_adds_replaces_and_removes_the_logo(): void
    {
        $admin = $this->user('customer_admin');
        $this->upload($admin, UploadedFile::fake()->image('logo.png', 1600, 400))->assertOk()->assertJson(['message' => __('lf.LF_admin_logo_updated')]);
        $first = $this->logoId();
        $row = DB::table('media_files')->where('id', $first)->first();
        $this->assertSame('ready', $row->status);
        // Scaled down to fit, the proportions kept.
        $this->assertSame([1000, 250], [(int) $row->width, (int) $row->height]);

        // The back office of both roles, preloaded for the first paint.
        foreach ([[$admin, '/admin/organization'], [$this->user('teacher'), '/teacher/profile']] as [$user, $path]) {
            $html = $this->actingAs($user)->get(self::SITE.$path)->assertOk()->getContent();
            $this->assertMatchesRegularExpression('~<link rel="preload" as="image" href="[^"]+/media/files/'.$first.'/signed~', $html);
            $this->assertMatchesRegularExpression('~<span class="admin-brand-image">\s*<img[^>]+/media/files/'.$first.'/signed[^>]+alt="Trung tâm Ánh Dương"\s+width="1000"\s+height="250"~', $html);
        }
        // Visitors see it on the website and on both doors, through the same link, which opens without signing in.
        $this->app['auth']->forgetGuards();
        $links = [];
        foreach (['/', '/login', '/admin/login'] as $path) {
            $html = $this->get(self::SITE.$path)->assertOk()->getContent();
            $this->assertSame(1, preg_match('~<img[^>]+src="([^"]+/media/files/'.$first.'/signed[^"]+)"~', $html, $found));
            $links[] = html_entity_decode($found[1]);
        }
        $this->assertCount(1, array_unique($links));
        $this->get($links[0])->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertStringContainsString('class="sb2b-footer__logo"', $this->get(self::SITE.'/')->getContent());

        // Another admin replaces it: the old file goes, whoever uploaded it.
        $second = $this->user('customer_admin');
        $this->upload($second, UploadedFile::fake()->image('moi.jpg', 300, 100))->assertOk();
        $newId = $this->logoId();
        $this->assertNotSame($first, $newId);
        $this->assertSame('deleted', DB::table('media_files')->where('id', $first)->value('status'));
        $this->assertSame(1, DB::table('media_file_usages')->where('owner_type', 'customer')->where('status', 'active')->count());

        $this->actingAs($admin)->delete(self::SITE.'/admin/organization/logo', [], self::AJAX)->assertOk()->assertJson(['message' => __('lf.LF_admin_logo_removed')]);
        $this->assertNull($this->logoId());
        $this->assertSame('deleted', DB::table('media_files')->where('id', $newId)->value('status'));
        $this->actingAs($admin)->get(self::SITE.'/admin/organization')->assertOk()->assertSee('<strong class="admin-brand-name">', false);
        // Removing it again changes nothing.
        $this->actingAs($admin)->delete(self::SITE.'/admin/organization/logo', [], self::AJAX)->assertOk();

        $this->assertSame(['customer.logo_updated', 'customer.logo_updated', 'customer.logo_removed'],
            DB::table('saas_audit_logs')->where('action', 'like', 'customer.logo%')->orderBy('id')->pluck('action')->all());
    }

    public function test_a_logo_still_being_scanned_shows_the_name(): void
    {
        $admin = $this->user('customer_admin');
        $this->upload($admin, UploadedFile::fake()->image('logo.png', 300, 100))->assertOk();
        DB::table('media_files')->where('id', $this->logoId())->update(['status' => 'processing']);

        $this->app->forgetInstance(TenantLogoService::class);
        $this->actingAs($admin)->get(self::SITE.'/admin/organization')->assertOk()
            ->assertSee('<strong class="admin-brand-name">', false)->assertSeeText(__('lf.LF_admin_logo_processing'))
            ->assertSee('data-avatar-remove', false);
    }

    public function test_a_refused_file_keeps_the_logo(): void
    {
        $admin = $this->user('customer_admin');
        $this->upload($admin, UploadedFile::fake()->image('logo.png', 300, 100))->assertOk();
        $kept = $this->logoId();
        $svg = '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><script>alert(1)</script></svg>';

        $refused = [
            [UploadedFile::fake()->createWithContent('logo.svg', $svg), 'type'],
            [UploadedFile::fake()->image('logo.gif'), 'type'],
            // An SVG named .png is read as what it is, never drawn.
            [UploadedFile::fake()->createWithContent('logo.png', $svg), 'unreadable'],
            [UploadedFile::fake()->createWithContent('logo.jpg', 'not an image'), 'unreadable'],
            [UploadedFile::fake()->image('logo.png')->size(TenantLogoService::MAX_KILOBYTES + 1), 'size'],
            [null, 'type'],
        ];
        foreach ($refused as [$file, $error]) {
            $this->upload($admin, $file)->assertUnprocessable()->assertJsonValidationErrors(['logo' => __('lf.LF_admin_logo_error_'.$error)]);
        }
        $this->assertSame($kept, $this->logoId());
        $this->assertSame(1, DB::table('media_files')->count());
    }

    public function test_only_an_admin_of_the_tenant_changes_its_logo(): void
    {
        $file = fn () => UploadedFile::fake()->image('logo.png', 300, 100);
        foreach (['teacher', 'student'] as $role) {
            $user = $this->user($role);
            $this->upload($user, $file())->assertForbidden();
            $this->actingAs($user)->delete(self::SITE.'/admin/organization/logo', [], self::AJAX)->assertForbidden();
        }
        $this->assertNull($this->logoId());

        // Another tenant neither gets this logo nor opens its file, and its admin cannot change it here.
        $this->upload($this->user('customer_admin'), $file())->assertOk();
        $logo = $this->logoId();
        $other = $this->tenant('tenant-b', 'Trung tâm B');
        $otherAdmin = $this->user('customer_admin', $other);
        $this->assertNotSame(200, $this->upload($otherAdmin, $file())->getStatusCode());
        $this->assertSame($logo, $this->logoId());

        $this->app['auth']->forgetGuards();
        $html = $this->get(self::SITE.'/admin/login')->assertOk()->getContent();
        preg_match('~src="([^"]+/media/files/'.$logo.'/signed[^"]+)"~', $html, $found);
        $this->assertContains($this->get(str_replace('tenant-a.', 'tenant-b.', html_entity_decode($found[1])))->getStatusCode(), [403, 404]);
        $this->get('https://tenant-b.localhost/admin/login')->assertOk()->assertSee('<strong class="lf-login-tenant">Trung tâm B</strong>', false)
            ->assertDontSee('/media/files/', false);
    }

    public function test_the_logo_stays_out_of_the_media_library_and_shares(): void
    {
        $admin = $this->user('customer_admin');
        $this->upload($admin, UploadedFile::fake()->image('logo.png', 300, 100))->assertOk();
        $logo = $this->logoId();

        $picked = $this->actingAs($admin)->getJson(self::SITE.'/admin/media/picker?type=image')->assertOk()->json();
        $this->assertStringNotContainsString('"id":'.$logo.',', json_encode($picked));
        $this->get(self::SITE.'/admin/media/'.$logo.'/preview')->assertNotFound();
        $this->get(self::SITE.'/admin/media')->assertOk()->assertDontSee('value="customer"', false);
        $this->putJson(self::SITE.'/admin/media/'.$logo.'/shares', ['scope' => MediaShareService::SCOPE_ALL_TEACHERS])->assertNotFound();
        $this->assertNull(DB::transaction(fn () => app(MediaShareService::class)->lockForAttach($this->customerId, $logo, $admin)));
    }

    public function test_the_same_picture_as_profile_photo_and_logo_survives_removing_one(): void
    {
        $admin = $this->user('customer_admin');
        $picture = UploadedFile::fake()->image('anh.png', 200, 100);
        $path = $picture->getRealPath();
        $copy = fn () => new UploadedFile($path, 'anh.png', 'image/png', null, true);
        $this->actingAs($admin)->post(self::SITE.'/admin/my-account/avatar', ['avatar' => $copy()], self::AJAX)->assertOk();
        $this->upload($admin, $copy())->assertOk();
        $avatar = DB::table('media_file_usages')->where('owner_type', 'avatar')->value('media_file_id');

        $this->actingAs($admin)->delete(self::SITE.'/admin/organization/logo', [], self::AJAX)->assertOk();
        $this->assertSame('ready', DB::table('media_files')->where('id', $avatar)->value('status'));
    }

    public function test_the_website_footer_shows_what_the_tenant_entered(): void
    {
        DB::table('saas_customers')->where('id', $this->customerId)->update(['email' => 'lienhe@anhduong.test', 'phone' => '024 3688-6333']);
        $this->get(self::SITE.'/')->assertOk()
            ->assertSee('<p class="sb2b-footer__company">Trung tâm Ánh Dương</p>', false)
            ->assertSee('href="tel:02436886333"', false)->assertSee('href="mailto:lienhe@anhduong.test"', false)
            ->assertSeeText('Copyright © '.now()->year.' Trung tâm Ánh Dương')
            ->assertDontSeeText('VISANG')->assertDontSeeText('0100000000')->assertDontSee('lienhe@hkca.example', false);

        DB::table('saas_customers')->where('id', $this->customerId)->update(['email' => null, 'phone' => null]);
        $this->get(self::SITE.'/')->assertOk()->assertDontSee('sb2b-footer__contact', false);
    }

    private function upload(User $user, ?UploadedFile $file)
    {
        return $this->actingAs($user)->post(self::SITE.'/admin/organization/logo', $file ? ['logo' => $file] : [], self::AJAX);
    }

    private function logoId(): ?int
    {
        $id = DB::table('media_file_usages')->where('customer_id', $this->customerId)->where('owner_type', 'customer')
            ->where('owner_id', $this->customerId)->where('usage_type', 'image')->where('status', 'active')->value('media_file_id');

        return $id === null ? null : (int) $id;
    }

    private function tenant(string $slug, string $name): int
    {
        return DB::table('saas_customers')->insertGetId([
            'name' => $name, 'slug' => $slug, 'subdomain' => $slug, 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function user(string $role, ?int $customerId = null): User
    {
        return User::forceCreate([
            'customer_id' => $customerId ?? $this->customerId, 'name' => ucfirst($role), 'email' => $role.'-'.uniqid().'@example.test',
            'password' => Hash::make('password123'), 'role' => $role, 'status' => 'active', 'email_verified_at' => now(),
        ]);
    }
}
