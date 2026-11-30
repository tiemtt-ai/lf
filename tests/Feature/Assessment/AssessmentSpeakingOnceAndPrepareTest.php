<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * ADR-0036 Amendment 1.3 (đợt 3B), thi Nói: "Chỉ ghi âm một lần" of the quiz (D10.8) and thời gian chuẩn bị of the
 * speaking question (D10.9), kept by the server.
 */
class AssessmentSpeakingOnceAndPrepareTest extends TestCase
{
    use AssignsQuizzes, RefreshDatabase;

    private const ADMIN = 'https://tenant-a.localhost/admin/assessments';

    private const SITE = 'https://tenant-a.localhost';

    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];

    private int $customerId;

    private User $admin;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'https://localhost', 'app.base_domain' => 'localhost', 'app.tenant_scheme' => 'https', 'media.disk' => 'media_local']);
        Storage::fake('media_local');
        $this->customerId = DB::table('saas_customers')->insertGetId([
            'name' => 'tenant-a', 'slug' => 'tenant-a', 'subdomain' => 'tenant-a', 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->admin = $this->createUser('customer_admin');
        $this->student = $this->createUser('student');
    }

    public function test_the_settings_follow_the_mode_and_are_frozen_with_the_version(): void
    {
        // An exam opens with "Chỉ ghi âm một lần" on, an exercise with it off.
        $form = $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/create?template=blank', self::AJAX)->assertOk()
            ->assertSee('name="record_once"', false);
        $this->assertStringContainsString('\\u0022shuffle_options\\u0022:true,\\u0022record_once\\u0022:true}', $form->getContent());
        $this->assertStringContainsString('\\u0022shuffle_options\\u0022:false,\\u0022record_once\\u0022:false}', $form->getContent());

        $speaking = $this->speaking(['prepare_seconds' => '30']);
        $plain = $this->speaking();
        $this->assertSame([30, null], [DB::table('core_assessment_questions')->where('id', $speaking)->value('prepare_seconds'),
            DB::table('core_assessment_questions')->where('id', $plain)->value('prepare_seconds')]);
        // Only a speaking question has it, and within 5–600 seconds.
        $essay = $this->question(['question_type' => 'essay', 'prompt' => 'Viết', 'prepare_seconds' => '30', 'scoring_method' => null]);
        $this->assertNull(DB::table('core_assessment_questions')->where('id', $essay)->value('prepare_seconds'));
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/questions', ['question_type' => 'speaking', 'prompt' => 'Nói', 'prepare_seconds' => '3',
            'status' => 'published', 'default_points' => '1'], self::AJAX)->assertUnprocessable()->assertJsonValidationErrors('prepare_seconds');

        $quiz = $this->quiz([$speaking, $plain], ['record_once' => '1']);
        $row = DB::table('core_assessment_quizzes')->find($quiz);
        $version = DB::table('core_assessment_quiz_versions')->find($row->current_version_id);
        $this->assertSame([1, 1], [(int) $row->record_once, (int) $version->record_once]);
        $snapshots = DB::table('core_assessment_quiz_version_questions')->where('quiz_version_id', $version->id)->pluck('question_snapshot', 'question_id');
        $this->assertSame(30, json_decode($snapshots[$speaking], true)['prepare_seconds']);
        $this->assertArrayNotHasKey('prepare_seconds', json_decode($snapshots[$plain], true));
        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/'.$quiz)->assertOk()->assertSeeText(__('lf.LF_assessment_quiz_record_once'));

        // Changing it is a draft change; a copy keeps it; a Bài thi tổ hợp never has it.
        $settings = ['title' => $row->title, 'assessment_type' => 'exam', 'duration_minutes' => '60', 'max_attempts' => '1', 'show_result_mode' => 'after_grading'];
        $this->travel(2)->seconds();
        $this->actingAs($this->admin)->putJson(self::ADMIN.'/quizzes/'.$quiz, $settings, self::AJAX)->assertSuccessful();
        $this->assertSame(0, (int) DB::table('core_assessment_quizzes')->where('id', $quiz)->value('record_once'));
        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/'.$quiz)->assertSeeText(__('lf.LF_assessment_quiz_unpublished_changes'));
        $this->actingAs($this->admin)->putJson(self::ADMIN.'/quizzes/'.$quiz, $settings + ['record_once' => '1'], self::AJAX)->assertSuccessful();
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/quizzes/'.$quiz.'/duplicate', ['content' => 'with_questions'], self::AJAX)->assertSuccessful();
        $this->assertSame(1, (int) DB::table('core_assessment_quizzes')->orderByDesc('id')->value('record_once'));
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/quizzes', ['title' => 'Tổ hợp', 'quiz_kind' => 'composite', 'assessment_type' => 'exam',
            'max_attempts' => '1', 'show_result_mode' => 'after_grading', 'record_once' => '1'], self::AJAX)->assertCreated();
        $this->assertSame(0, (int) DB::table('core_assessment_quizzes')->orderByDesc('id')->value('record_once'));

        // Excel import leaves what the question has; a question changed away from speaking loses it.
        $this->actingAs($this->admin)->putJson(self::ADMIN.'/questions/'.$speaking, ['question_type' => 'essay', 'prompt' => 'Viết', 'prepare_seconds' => '30',
            'status' => 'published', 'default_points' => '1'], self::AJAX)->assertSuccessful();
        $this->assertNull(DB::table('core_assessment_questions')->where('id', $speaking)->value('prepare_seconds'));
    }

    public function test_a_quiz_that_records_once_keeps_the_first_recording(): void
    {
        $speaking = $this->speaking();
        $quiz = $this->quiz([$speaking], ['record_once' => '1']);
        $attempt = $this->start($this->register($quiz));
        $vq = (int) DB::table('core_assessment_quiz_version_questions')->where('question_id', $speaking)->value('id');
        $url = self::SITE.'/assessments/attempts/'.$attempt.'/recordings/'.$vq;

        // The page offers no file to pick.
        $this->actingAs($this->student)->get(self::SITE.'/assessments/attempts/'.$attempt)->assertOk()
            ->assertSee('data-record-once', false)->assertDontSee('data-record-file', false)
            ->assertSeeText(__('lf.LF_assessment_learner_record_once_help'));

        $this->actingAs($this->student)->post($url, ['recording' => UploadedFile::fake()->create('recording.webm', 20, 'audio/webm')], self::AJAX)->assertOk();
        $first = DB::table('core_assessment_answer_files')->value('media_file_id');
        $media = DB::table('media_files')->count();

        // A second recording is refused, and its upload is not kept.
        $this->actingAs($this->student)->post($url, ['recording' => UploadedFile::fake()->create('again.webm', 21, 'audio/webm')], self::AJAX)
            ->assertUnprocessable()->assertJsonPath('errors.recording.0', __('lf.LF_assessment_learner_record_once_taken'));
        $this->assertSame([$first], DB::table('core_assessment_answer_files')->pluck('media_file_id')->all());
        $this->assertSame($media, DB::table('media_files')->where('status', '!=', 'deleted')->count());

        $this->actingAs($this->student)->get(self::SITE.'/assessments/attempts/'.$attempt)->assertOk()
            ->assertSeeText(__('lf.LF_assessment_learner_record_once_done'));

        // Off, a recording replaces the earlier one (D10.4).
        $other = $this->quiz([$this->speaking()], ['record_once' => '0']);
        $attempt = $this->start($this->register($other));
        $vq = (int) DB::table('core_assessment_quiz_version_questions')->where('quiz_version_id', DB::table('core_assessment_attempts')->where('id', $attempt)->value('quiz_version_id'))->value('id');
        $url = self::SITE.'/assessments/attempts/'.$attempt.'/recordings/'.$vq;
        $this->actingAs($this->student)->get(self::SITE.'/assessments/attempts/'.$attempt)->assertSee('data-record-file', false);
        $this->actingAs($this->student)->post($url, ['recording' => UploadedFile::fake()->create('one.webm', 20, 'audio/webm')], self::AJAX)->assertOk();
        $this->actingAs($this->student)->post($url, ['recording' => UploadedFile::fake()->create('two.webm', 21, 'audio/webm')], self::AJAX)->assertOk();
        $answer = (int) DB::table('core_assessment_answers')->where('attempt_id', $attempt)->value('id');
        $this->assertSame(1, DB::table('core_assessment_answer_files')->where('answer_id', $answer)->count());
    }

    public function test_the_time_to_prepare_begins_once_and_counts_by_the_server(): void
    {
        $speaking = $this->speaking(['prepare_seconds' => '30']);
        $plain = $this->speaking();
        $quiz = $this->quiz([$speaking, $plain], ['record_once' => '0']);
        $attempt = $this->start($this->register($quiz));
        $vqs = DB::table('core_assessment_quiz_version_questions')->pluck('id', 'question_id');
        $prepare = fn (int $vq) => $this->actingAs($this->student)->postJson(self::SITE.'/assessments/attempts/'.$attempt.'/recordings/'.$vq.'/prepare', [], self::AJAX);

        $page = $this->actingAs($this->student)->get(self::SITE.'/assessments/attempts/'.$attempt)->assertOk()
            ->assertSee('data-prepare="30"', false)->assertDontSee('data-prepare-left', false)
            ->assertSeeText(__('lf.LF_assessment_learner_prepare_start'));
        $this->assertSame(1, substr_count($page->getContent(), 'data-prepare="'));

        $prepare($vqs[$speaking])->assertOk()->assertJson(['left' => 30]);
        $answer = DB::table('core_assessment_answers')->where('attempt_id', $attempt)->first();
        $this->assertSame(['audio', null], [$answer->answer_type, $answer->answered_at]);
        $this->assertNotNull($answer->prepare_started_at);

        // Pressing again, or reloading, goes on from the first press.
        $this->travel(12)->seconds();
        $prepare($vqs[$speaking])->assertOk()->assertJson(['left' => 18]);
        $this->actingAs($this->student)->get(self::SITE.'/assessments/attempts/'.$attempt)->assertSee('data-prepare-left="18"', false);
        $this->travel(30)->seconds();
        $this->actingAs($this->student)->get(self::SITE.'/assessments/attempts/'.$attempt)->assertDontSee('data-prepare="', false)
            ->assertSeeText(__('lf.LF_assessment_learner_record'));
        // A question without time to prepare has nothing to begin.
        $prepare($vqs[$plain])->assertNotFound();

        // Not a recording yet: submitted so, the question is blank.
        $this->actingAs($this->student)->post(self::SITE.'/assessments/attempts/'.$attempt.'/submit')->assertRedirect();
        $graded = DB::table('core_assessment_answers')->where('id', $answer->id)->first();
        $this->assertSame(['graded', 0.0], [$graded->grading_status, (float) $graded->score]);
        $prepare($vqs[$speaking])->assertStatus(409);
    }

    private function speaking(array $payload = []): int
    {
        return $this->question($payload + ['question_type' => 'speaking', 'prompt' => 'Nói '.uniqid(), 'scoring_method' => null]);
    }

    private function question(array $payload): int
    {
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/questions', $payload + ['status' => 'published', 'default_points' => '1'], self::AJAX)
            ->assertCreated();

        return (int) DB::table('core_assessment_questions')->max('id');
    }

    private function quiz(array $questionIds, array $settings = []): int
    {
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/quizzes', $settings + ['title' => 'Đề '.uniqid(), 'assessment_type' => 'exam', 'duration_minutes' => '60',
            'max_attempts' => '1', 'show_result_mode' => 'after_grading'], self::AJAX)->assertCreated();
        $quiz = (int) DB::table('core_assessment_quizzes')->max('id');
        $section = (int) DB::table('core_assessment_quiz_sections')->where('quiz_id', $quiz)->value('id');
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/quizzes/'.$quiz.'/questions', ['quiz_section_id' => $section, 'question_ids' => $questionIds], self::AJAX)->assertCreated();
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$quiz.'/publish')->assertSessionHasNoErrors();

        return $quiz;
    }

    private function register(int $quizId): int
    {
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/assignments', $this->closingFor($quizId) + ['quiz_id' => $quizId, 'target_type' => 'students', 'student_ids' => [$this->student->id]], self::AJAX)
            ->assertCreated();

        return (int) DB::table('core_assessment_quiz_registrations')->max('id');
    }

    private function start(int $registrationId): int
    {
        $this->actingAs($this->student)->post(self::SITE.'/assessments/registrations/'.$registrationId.'/start')->assertRedirect();

        return (int) DB::table('core_assessment_attempts')->where('quiz_registration_id', $registrationId)->max('id');
    }

    private function createUser(string $role): User
    {
        return User::forceCreate([
            'customer_id' => $this->customerId, 'name' => ucfirst($role).' '.uniqid(), 'email' => $role.'-'.uniqid().'@example.test',
            'password' => Hash::make('password123'), 'role' => $role, 'status' => 'active', 'email_verified_at' => now(),
        ]);
    }
}
