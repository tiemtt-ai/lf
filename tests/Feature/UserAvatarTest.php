<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\MediaShareService;
use App\Services\UserAvatarService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Imagick;
use ImagickPixel;
use Tests\TestCase;

/**
 * Ảnh đại diện (ADR-0044): one uploaded photo per account, a media_file_usages row avatar / avatar_image; set and removed
 * on the account's own profile page (three roles), shown there and on the header account button, private (never in the
 * Media library, its pickers or shares); removing or replacing it deletes the old file.
 */
class UserAvatarTest extends TestCase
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

        $this->customerId = $this->tenant('tenant-a');
    }

    public function test_a_student_adds_replaces_and_removes_their_photo(): void
    {
        $student = $this->user('student', 'Trần Chí Thành');

        // No photo yet: the initials, Thêm ảnh, no Gỡ ảnh, and the header keeps its icon.
        $page = $this->actingAs($student)->get(self::SITE.'/profile')->assertOk()
            ->assertSee('data-avatar-editor', false)->assertSeeText('TC')->assertSeeText(__('lf.LF_avatar_add'))
            ->assertDontSee('data-avatar-remove', false)->assertDontSee('data-avatar-viewer', false);
        $this->assertStringNotContainsString('sb2b-account__icon has-photo', $page->getContent());

        $this->upload($student, '/profile/avatar', UploadedFile::fake()->image('anh.png', 300, 200))
            ->assertOk()->assertJson(['message' => __('lf.LF_avatar_updated')]);
        $first = $this->avatarId($student);
        $this->assertNotNull($first);
        $row = DB::table('media_files')->where('id', $first)->first();
        $this->assertSame('ready', $row->status);
        $this->assertSame('image', $row->file_type);
        $this->assertSame((int) $student->id, (int) $row->uploaded_by);
        $this->assertSame(__('lf.LF_avatar_display_name', ['name' => 'Trần Chí Thành']), $row->display_name);

        // The page shows the photo as a button that opens it full size, with Đổi ảnh and Gỡ ảnh; the header shows it too.
        $page = $this->actingAs($student)->get(self::SITE.'/profile')->assertOk()
            ->assertSee('data-avatar-view', false)->assertSee('data-avatar-viewer', false)
            ->assertSeeText(__('lf.LF_avatar_change'))->assertSee('data-avatar-remove', false)
            ->assertSee('/media/files/'.$first.'/signed', false);
        $this->assertStringContainsString('sb2b-account__icon has-photo', $page->getContent());
        // The link is the same on the next page, so the browser keeps the header image.
        $again = $this->actingAs($student)->get(self::SITE.'/profile')->getContent();
        preg_match('~/media/files/'.$first.'/signed[^"]+~', $page->getContent(), $a);
        preg_match('~/media/files/'.$first.'/signed[^"]+~', $again, $b);
        $this->assertSame($a[0], $b[0]);

        // Đổi ảnh: the new one takes its place and the old file is deleted.
        $this->upload($student, '/profile/avatar', UploadedFile::fake()->image('moi.jpg', 200, 200))->assertOk();
        $second = $this->avatarId($student);
        $this->assertNotSame($first, $second);
        $this->assertSame('deleted', DB::table('media_files')->where('id', $first)->value('status'));
        $this->assertSame(1, $this->activeAvatars($student));

        // Gỡ ảnh: detached and deleted; the page is back to the initials.
        $this->actingAs($student)->delete(self::SITE.'/profile/avatar', [], self::AJAX)
            ->assertOk()->assertJson(['message' => __('lf.LF_avatar_removed'), 'url' => null]);
        $this->assertNull($this->avatarId($student));
        $this->assertSame('deleted', DB::table('media_files')->where('id', $second)->value('status'));
        $this->actingAs($student)->get(self::SITE.'/profile')->assertOk()->assertSeeText('TC')->assertDontSee('data-avatar-view', false);
    }

    public function test_a_refused_file_keeps_the_photo_there_is(): void
    {
        $student = $this->user('student');
        $this->upload($student, '/profile/avatar', UploadedFile::fake()->image('anh.png'))->assertOk();
        $kept = $this->avatarId($student);

        $this->upload($student, '/profile/avatar', UploadedFile::fake()->create('bai.pdf', 20, 'application/pdf'))
            ->assertUnprocessable()->assertJsonValidationErrors(['avatar' => __('lf.LF_avatar_error_type')]);
        $this->upload($student, '/profile/avatar', UploadedFile::fake()->image('dong.gif'))
            ->assertUnprocessable()->assertJsonValidationErrors(['avatar' => __('lf.LF_avatar_error_type')]);
        $this->upload($student, '/profile/avatar', UploadedFile::fake()->image('lon.jpg')->size(UserAvatarService::MAX_KILOBYTES + 1))
            ->assertUnprocessable()->assertJsonValidationErrors(['avatar' => __('lf.LF_avatar_error_size')]);
        // A file named .png that is not an image.
        $this->upload($student, '/profile/avatar', UploadedFile::fake()->createWithContent('gia.png', 'not an image'))
            ->assertUnprocessable()->assertJsonValidationErrors(['avatar']);
        $this->upload($student, '/profile/avatar', null)->assertUnprocessable()->assertJsonValidationErrors(['avatar']);

        $this->assertSame($kept, $this->avatarId($student));
        $this->assertSame('ready', DB::table('media_files')->where('id', $kept)->value('status'));
        $this->assertSame(1, DB::table('media_files')->where('status', '!=', 'deleted')->count());
    }

    public function test_a_phone_photo_is_turned_upright_and_loses_its_metadata(): void
    {
        $student = $this->user('student');
        $path = $this->photoWithExif();
        $this->upload($student, '/profile/avatar', new UploadedFile($path, 'IMG_0001.jpg', 'image/jpeg', null, true))->assertOk();
        @unlink($path);

        $row = DB::table('media_files')->where('id', $this->avatarId($student))->first();
        $stored = new Imagick;
        $stored->readImageBlob(Storage::disk('media_local')->get($row->storage_key));
        // Taken as 40 x 20 with "rotate 90°": it is kept as 20 x 40, with no EXIF left.
        $this->assertSame([20, 40], [$stored->getImageWidth(), $stored->getImageHeight()]);
        $this->assertSame([], $stored->getImageProperties('exif:*'));
    }

    public function test_heic_is_kept_as_jpeg(): void
    {
        if (Imagick::queryFormats('HEIC') === []) {
            $this->markTestSkipped('Imagick without HEIC.');
        }
        try {
            $image = new Imagick;
            $image->newImage(64, 48, new ImagickPixel('#4157c8'));
            $image->setImageFormat('heic');
            $path = tempnam(sys_get_temp_dir(), 'lf-heic-');
            $image->writeImage('heic:'.$path);
        } catch (\Throwable) {
            $this->markTestSkipped('Imagick cannot write HEIC here.');
        }
        $student = $this->user('student');
        $this->upload($student, '/profile/avatar', new UploadedFile($path, 'IMG_0002.HEIC', 'image/heic', null, true))->assertOk();
        @unlink($path);

        $row = DB::table('media_files')->where('id', $this->avatarId($student))->first();
        $this->assertSame('image/jpeg', $row->mime_type);
        $this->assertSame('ready', $row->status);
        $this->assertStringEndsWith('.jpg', $row->original_name);
    }

    public function test_teacher_and_admin_set_their_own_photo_on_their_account_page(): void
    {
        $teacher = $this->user('teacher', 'Cô Lan');
        $admin = $this->user('customer_admin', 'Quản Trị');

        $this->actingAs($teacher)->get(self::SITE.'/teacher/profile')->assertOk()
            ->assertSee('data-avatar-editor', false)->assertSee('data-update-url="'.self::SITE.'/teacher/profile/avatar"', false);
        $this->upload($teacher, '/teacher/profile/avatar', UploadedFile::fake()->image('co-lan.webp'))->assertOk();
        $this->assertNotNull($this->avatarId($teacher));
        $this->actingAs($teacher)->get(self::SITE.'/teacher/profile')->assertOk()
            ->assertSee('admin-avatar has-photo', false)->assertSee('data-avatar-view', false);

        $this->actingAs($admin)->get(self::SITE.'/admin/my-account')->assertOk()
            ->assertSee('data-update-url="'.self::SITE.'/admin/my-account/avatar"', false)
            ->assertDontSee('admin-avatar has-photo', false);
        $this->upload($admin, '/admin/my-account/avatar', UploadedFile::fake()->image('qt.png'))->assertOk();
        $this->actingAs($admin)->get(self::SITE.'/admin/my-account')->assertOk()->assertSee('admin-avatar has-photo', false);
        $this->actingAs($admin)->delete(self::SITE.'/admin/my-account/avatar', [], self::AJAX)->assertOk();
        $this->assertNull($this->avatarId($admin));

        // Each one changes their own only: the teacher's photo is still there.
        $this->assertNotNull($this->avatarId($teacher));
    }

    public function test_nobody_changes_another_account_or_reaches_another_role_route(): void
    {
        $student = $this->user('student');
        $teacher = $this->user('teacher');
        $this->upload($teacher, '/teacher/profile/avatar', UploadedFile::fake()->image('gv.png'))->assertOk();

        // The role groups keep each route to its role; no route names a user.
        $this->upload($student, '/teacher/profile/avatar', UploadedFile::fake()->image('x.png'))->assertForbidden();
        $this->upload($student, '/admin/my-account/avatar', UploadedFile::fake()->image('x.png'))->assertForbidden();
        $this->actingAs($student)->delete(self::SITE.'/teacher/profile/avatar', [], self::AJAX)->assertForbidden();
        $this->upload($teacher, '/admin/my-account/avatar', UploadedFile::fake()->image('x.png'))->assertForbidden();
        $this->assertNotNull($this->avatarId($teacher));
        $this->assertNull($this->avatarId($student));

        $this->upload($teacher, '/profile/avatar', UploadedFile::fake()->image('x.png'))->assertForbidden();

        // Signed out: to the sign-in page.
        $this->app['auth']->forgetGuards();
        $this->post(self::SITE.'/profile/avatar', ['avatar' => UploadedFile::fake()->image('x.png')])->assertRedirect();

        // The same account id in another tenant has nothing to do with this one.
        $other = $this->tenant('tenant-b');
        $this->assertNull(app(UserAvatarService::class)->url($other, (int) $teacher->id));
    }

    public function test_the_photo_stays_out_of_the_media_library_pickers_and_shares(): void
    {
        $admin = $this->user('customer_admin');
        $teacher = $this->user('teacher');
        $this->upload($teacher, '/teacher/profile/avatar', UploadedFile::fake()->image('chan-dung.png'))->assertOk();
        $avatar = $this->avatarId($teacher);
        $name = DB::table('media_files')->where('id', $avatar)->value('display_name');

        foreach ([[$admin, '/admin/media'], [$teacher, '/teacher/media']] as [$user, $path]) {
            $this->actingAs($user)->get(self::SITE.$path)->assertOk()->assertDontSeeText($name);
            $this->actingAs($user)->get(self::SITE.$path.'?tab=images')->assertOk()->assertDontSeeText($name);
            $picked = $this->actingAs($user)->getJson(self::SITE.$path.'/picker?type=image')->assertOk()->json();
            $this->assertStringNotContainsString('"id":'.$avatar.',', json_encode($picked));
        }
        // No "where it is used" filter for it.
        $this->actingAs($admin)->get(self::SITE.'/admin/media')->assertOk()->assertDontSee('value="avatar"', false);

        // It is not shared, and nothing else can attach it.
        $this->actingAs($admin)->putJson(self::SITE.'/admin/media/'.$avatar.'/shares', ['scope' => MediaShareService::SCOPE_ALL_TEACHERS])
            ->assertNotFound();
        $this->assertSame(0, DB::table('media_file_shares')->count());
        $this->actingAs($admin);
        $this->assertNull(DB::transaction(fn () => app(MediaShareService::class)->lockForAttach($this->customerId, $avatar, $admin)));

        // The library cannot delete it while it is in use either.
        $this->actingAs($admin)->deleteJson(self::SITE.'/admin/media/'.$avatar)->assertStatus(409);
        $this->assertSame($avatar, $this->avatarId($teacher));
    }

    private function upload(User $user, string $path, ?UploadedFile $file)
    {
        return $this->actingAs($user)->post(self::SITE.$path, $file ? ['avatar' => $file] : [], self::AJAX);
    }

    private function avatarId(User $user): ?int
    {
        $id = DB::table('media_file_usages')->where('customer_id', $this->customerId)->where('owner_type', 'avatar')
            ->where('owner_id', $user->id)->where('usage_type', 'avatar_image')->where('status', 'active')->value('media_file_id');

        return $id === null ? null : (int) $id;
    }

    private function activeAvatars(User $user): int
    {
        return DB::table('media_file_usages')->where('owner_type', 'avatar')->where('owner_id', $user->id)->where('status', 'active')->count();
    }

    /** A 40 x 20 JPEG with an EXIF block, as a phone writes it: Model "Test Phone", Orientation 6 ("rotate 90°"). */
    private function photoWithExif(): string
    {
        $image = new Imagick;
        $image->newImage(40, 20, new ImagickPixel('#2765c8'));
        $image->setImageFormat('jpeg');
        $jpeg = $image->getImageBlob();

        $model = "Test Phone\0";
        $tiff = 'II'.pack('v', 42).pack('V', 8)
            .pack('v', 2)
            .pack('vvVV', 0x0110, 2, strlen($model), 8 + 2 + 24 + 4)
            .pack('vvVvv', 0x0112, 3, 1, 6, 0)
            .pack('V', 0)
            .$model;
        $exif = "Exif\0\0".$tiff;
        $path = tempnam(sys_get_temp_dir(), 'lf-exif-');
        file_put_contents($path, substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2));
        $check = new Imagick($path);
        $this->assertSame(Imagick::ORIENTATION_RIGHTTOP, $check->getImageOrientation());
        $this->assertSame('Test Phone', $check->getImageProperty('exif:Model'));

        return $path;
    }

    private function tenant(string $slug): int
    {
        return DB::table('saas_customers')->insertGetId([
            'name' => $slug, 'slug' => $slug, 'subdomain' => $slug, 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function user(string $role, ?string $name = null): User
    {
        return User::forceCreate([
            'customer_id' => $this->customerId, 'name' => $name ?? ucfirst($role), 'email' => $role.'-'.uniqid().'@example.test',
            'password' => Hash::make('password123'), 'role' => $role, 'status' => 'active', 'email_verified_at' => now(),
        ]);
    }
}
