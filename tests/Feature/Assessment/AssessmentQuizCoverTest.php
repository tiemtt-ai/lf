<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use App\Services\MediaShareService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Js;
use Tests\TestCase;

/**
 * Ảnh bìa của đề (ADR-0036 Amendment 1.24, D3.1): at most one cover per quiz, a media_file_usages row
 * assessment_quiz / cover_image; set in the quiz form by upload or library pick, not frozen into versions, shown on the
 * learner's quiz cards when ready.
 */
class AssessmentQuizCoverTest extends TestCase
{
    use RefreshDatabase;

    private const SITE = 'https://tenant-a.localhost';

    private const ADMIN = 'https://tenant-a.localhost/admin/assessments/quizzes';

    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];

    private int $customerId;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'https://localhost', 'app.base_domain' => 'localhost', 'app.tenant_scheme' => 'https', 'media.disk' => 'media_local']);
        Storage::fake('media_local');

        $this->customerId = DB::table('saas_customers')->insertGetId([
            'name' => 'tenant-a', 'slug' => 'tenant-a', 'subdomain' => 'tenant-a', 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->admin = $this->user('customer_admin');
    }

    public function test_an_uploaded_cover_is_attached_replaced_and_removed(): void
    {
        $this->actingAs($this->admin)->post(self::ADMIN, $this->payload(['cover_image_file' => UploadedFile::fake()->image('bia.png', 120, 68)]), self::AJAX)
            ->assertCreated();
        $quiz = (int) DB::table('core_assessment_quizzes')->max('id');
        $first = $this->cover($quiz);
        $this->assertNotNull($first);
        $this->assertSame('Đề mẫu — '.__('lf.LF_assessment_quiz_cover'), DB::table('media_files')->where('id', $first)->value('display_name'));

        // The edit form shows it, with the library and a remove switch.
        $this->actingAs($this->admin)->get(self::ADMIN.'/'.$quiz.'/edit', self::AJAX)->assertOk()
            ->assertSee('name="cover_image_file"', false)->assertSee('name="cover_image_library_id"', false)
            ->assertSee('name="remove_cover_image"', false)->assertSee('data-saved="true"', false)
            ->assertSee('enctype="multipart/form-data"', false);

        // A new file replaces it: the old usage is detached, the file stays in the library.
        $content = DB::table('core_assessment_quizzes')->where('id', $quiz)->value('content_updated_at');
        $this->update($quiz, ['cover_image_file' => UploadedFile::fake()->image('moi.png', 160, 90)]);
        $second = $this->cover($quiz);
        $this->assertNotSame($first, $second);
        $this->assertSame('detached', $this->usageStatus($first, $quiz));
        $this->assertNotNull(DB::table('media_files')->where('id', $first)->where('status', '!=', 'deleted')->value('id'));
        // Presentation only: nothing waits to be published again.
        $this->assertSame($content, DB::table('core_assessment_quizzes')->where('id', $quiz)->value('content_updated_at'));

        // Saving without touching the slot keeps it; Bỏ ảnh detaches it.
        $this->update($quiz, []);
        $this->assertSame($second, $this->cover($quiz));
        $this->update($quiz, ['remove_cover_image' => '1']);
        $this->assertNull($this->cover($quiz));
        $this->assertSame(0, DB::table('media_file_usages')->where('owner_type', 'assessment_quiz')->where('status', 'active')->count());
    }

    public function test_a_library_pick_is_checked_before_anything_is_saved(): void
    {
        $audio = $this->media($this->admin, 'audio', 'nghe.mp3', 'audio/mpeg');
        $processing = $this->media($this->admin, 'image', 'dang-xu-ly.png', 'image/png', 'processing');
        foreach ([$audio, $processing, 999999] as $mediaId) {
            $this->actingAs($this->admin)->post(self::ADMIN, $this->payload(['cover_image_library_id' => $mediaId]), self::AJAX)
                ->assertUnprocessable()->assertJsonValidationErrors(['cover_image_file']);
        }
        $this->assertSame(0, DB::table('core_assessment_quizzes')->count());

        $image = $this->media($this->admin, 'image', 'thu-vien.png', 'image/png');
        $this->actingAs($this->admin)->post(self::ADMIN, $this->payload(['cover_image_library_id' => $image]), self::AJAX)->assertCreated();
        $this->assertSame($image, $this->cover((int) DB::table('core_assessment_quizzes')->max('id')));
    }

    public function test_a_teacher_picks_only_their_own_or_shared_media(): void
    {
        $teacher = $this->user('teacher');
        $adminOnly = $this->media($this->admin, 'image', 'rieng.png', 'image/png');
        $url = self::SITE.'/teacher/assessments/quizzes';

        $this->actingAs($teacher)->post($url, $this->payload(['cover_image_library_id' => $adminOnly]), self::AJAX)
            ->assertUnprocessable()->assertJsonValidationErrors(['cover_image_file']);

        app(MediaShareService::class)->apply($this->admin, $this->customerId, $adminOnly, MediaShareService::SCOPE_ALL_TEACHERS);
        $this->actingAs($teacher)->post($url, $this->payload(['cover_image_library_id' => $adminOnly]), self::AJAX)->assertCreated();
        $this->assertSame($adminOnly, $this->cover((int) DB::table('core_assessment_quizzes')->max('id')));
    }

    public function test_delete_detaches_and_duplicate_copies_the_cover(): void
    {
        $image = $this->media($this->admin, 'image', 'bia.png', 'image/png');
        $this->actingAs($this->admin)->post(self::ADMIN, $this->payload(['cover_image_library_id' => $image]), self::AJAX)->assertCreated();
        $quiz = (int) DB::table('core_assessment_quizzes')->max('id');

        $this->actingAs($this->admin)->post(self::ADMIN.'/'.$quiz.'/duplicate', ['content' => 'structure'], self::AJAX)->assertSuccessful();
        $copy = (int) DB::table('core_assessment_quizzes')->max('id');
        $this->assertNotSame($quiz, $copy);
        $this->assertSame($image, $this->cover($copy));

        $this->actingAs($this->admin)->delete(self::ADMIN, ['ids' => [$quiz]], self::AJAX)->assertSuccessful();
        $this->assertSame('detached', $this->usageStatus($image, $quiz));
        $this->assertSame($image, $this->cover($copy));
    }

    public function test_learner_cards_show_a_ready_cover_and_the_media_library_names_the_quiz(): void
    {
        $student = $this->user('student');
        $image = $this->media($this->admin, 'image', 'bia.png', 'image/png');
        $this->actingAs($this->admin)->post(self::ADMIN, $this->payload(['cover_image_library_id' => $image, 'title' => 'Ôn tập Khoa học']), self::AJAX)->assertCreated();
        $quiz = (int) DB::table('core_assessment_quizzes')->max('id');
        $this->actingAs($this->admin)->postJson(self::SITE.'/admin/assessments/questions', [
            'question_type' => 'essay', 'default_points' => '1', 'status' => 'published', 'prompt' => 'Viết đoạn văn',
        ], self::AJAX)->assertCreated();
        $section = (int) DB::table('core_assessment_quiz_sections')->where('quiz_id', $quiz)->value('id');
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/'.$quiz.'/questions', [
            'quiz_section_id' => $section, 'question_ids' => [(int) DB::table('core_assessment_questions')->max('id')],
        ], self::AJAX)->assertCreated();
        $this->actingAs($this->admin)->post(self::ADMIN.'/'.$quiz.'/publish')->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(self::ADMIN.'/'.$quiz.'/registration', ['open' => '1'])->assertSessionHasNoErrors();

        $this->actingAs($student)->get(self::SITE.'/assessments')->assertOk()->assertSee('data-quiz-cover', false);
        $this->actingAs($student)->post(self::SITE.'/assessments/'.$quiz.'/register')->assertSessionHasNoErrors();
        // Its own cover: across the card on a phone too, not the small default picture (Owner 2026-12-17).
        $this->actingAs($student)->get(self::SITE.'/my-courses?tab=exams')->assertOk()->assertSee('data-quiz-cover', false)
            ->assertDontSee('lf-my-exam--no-cover', false);

        // Not ready: the card keeps its icon.
        DB::table('media_files')->where('id', $image)->update(['status' => 'processing']);
        $this->actingAs($student)->get(self::SITE.'/assessments')->assertOk()->assertDontSee('data-quiz-cover', false)
            ->assertSee('student-exam-placeholder', false);
        DB::table('media_files')->where('id', $image)->update(['status' => 'ready']);

        // Removing it shows at once, without publishing again.
        $this->update($quiz, ['remove_cover_image' => '1', 'title' => 'Ôn tập Khoa học']);
        $this->actingAs($student)->get(self::SITE.'/my-courses?tab=exams')->assertOk()->assertDontSee('data-quiz-cover', false);
        $this->actingAs($student)->get(self::SITE.'/my-courses?tab=exams')->assertOk()->assertDontSee('data-quiz-cover', false)
            ->assertSee('student-exam-placeholder', false)->assertSee('lf-my-exam--no-cover', false);

        $this->update($quiz, ['cover_image_library_id' => $image, 'title' => 'Ôn tập Khoa học']);
        // The library's "Dùng ở" (JSON in the page) names the quiz and links to it.
        $usages = json_encode([['type' => __('lf.LF_media_usage_label_assessment_quiz'), 'name' => 'Ôn tập Khoa học', 'url' => self::ADMIN.'/'.$quiz]]);
        $this->actingAs($this->admin)->get(self::SITE.'/admin/media')->assertOk()
            ->assertSee(Js::from(json_decode($usages, true))->toHtml(), false);
    }

    private function cover(int $quizId): ?int
    {
        $id = DB::table('media_file_usages')->where('customer_id', $this->customerId)->where('owner_type', 'assessment_quiz')
            ->where('owner_id', $quizId)->where('usage_type', 'cover_image')->where('status', 'active')->value('media_file_id');

        return $id === null ? null : (int) $id;
    }

    private function usageStatus(int $mediaId, int $quizId): ?string
    {
        return DB::table('media_file_usages')->where('media_file_id', $mediaId)->where('owner_type', 'assessment_quiz')
            ->where('owner_id', $quizId)->value('status');
    }

    /** @param  array<string, mixed>  $extra */
    private function update(int $quizId, array $extra): void
    {
        $this->actingAs($this->admin)->post(self::ADMIN.'/'.$quizId, $this->payload($extra + ['_method' => 'PUT']), self::AJAX)->assertOk();
    }

    /** @param  array<string, mixed>  $extra */
    private function payload(array $extra): array
    {
        return $extra + ['title' => 'Đề mẫu', 'assessment_type' => 'exercise', 'max_attempts' => '1', 'show_result_mode' => 'immediately'];
    }

    private function media(User $owner, string $type, string $name, string $mime, string $status = 'ready'): int
    {
        return DB::table('media_files')->insertGetId([
            'customer_id' => $this->customerId, 'uploaded_by' => $owner->id,
            'file_type' => $type, 'mime_type' => $mime, 'original_name' => $name, 'display_name' => $name,
            'extension' => pathinfo($name, PATHINFO_EXTENSION), 'storage_disk' => 'media_local', 'storage_bucket' => 'lf-test-media', 'storage_region' => 'ap-southeast-1',
            'storage_key' => "tenants/{$this->customerId}/library/{$name}", 'checksum' => 'sha256:'.hash('sha256', $this->customerId.$name),
            'file_size_bytes' => 32, 'visibility' => 'private', 'status' => $status, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function user(string $role): User
    {
        return User::forceCreate([
            'customer_id' => $this->customerId, 'name' => ucfirst($role), 'email' => $role.'-'.uniqid().'@example.test',
            'password' => Hash::make('password123'), 'role' => $role, 'status' => 'active', 'email_verified_at' => now(),
        ]);
    }
}
