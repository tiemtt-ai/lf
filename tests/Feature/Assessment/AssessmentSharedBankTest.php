<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use App\Services\Assessment\AssessmentDrawService;
use App\Services\Assessment\AssessmentQuestionImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Ngân hàng chung của trung tâm (ADR-0040): shared lone questions and passages are used by every teacher of the tenant
 * (lists, quizzes, Ghép tự động, Bốc câu, Nhân bản) and changed only by their author or an admin.
 */
class AssessmentSharedBankTest extends TestCase
{
    use RefreshDatabase;

    private const ADMIN = 'https://tenant-a.localhost/admin/assessments';

    private const TEACHER = 'https://tenant-a.localhost/teacher/assessments';

    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];

    private int $customerId;

    private User $admin;

    private User $teacher;

    private User $colleague;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'https://localhost', 'app.base_domain' => 'localhost', 'app.tenant_scheme' => 'https', 'media.disk' => 'media_local']);
        Storage::fake('media_local');

        $this->customerId = $this->createTenant('tenant-a');
        $this->admin = $this->createUser($this->customerId, 'customer_admin', 'Quản trị An');
        $this->teacher = $this->createUser($this->customerId, 'teacher', 'Cô Bình');
        $this->colleague = $this->createUser($this->customerId, 'teacher', 'Thầy Cường');
    }

    public function test_a_teacher_uses_shared_content_but_changes_only_their_own(): void
    {
        $shared = $this->question($this->admin, 'Câu chung của quản trị', shared: true);
        $private = $this->question($this->admin, 'Câu riêng của quản trị');
        $colleagues = $this->question($this->colleague, 'Câu chung của thầy Cường', shared: true);
        $mine = $this->question($this->teacher, 'Câu riêng của cô Bình');
        ['passage' => $passage, 'child' => $child] = $this->passage($this->admin, 'Bài đọc chung', shared: true);

        // Who turned it on and when are kept; a child has no switch of its own.
        $row = DB::table('core_assessment_questions')->find($shared);
        $this->assertSame([1, (int) $this->admin->id], [(int) $row->is_shared, (int) $row->shared_by]);
        $this->assertNotNull($row->shared_at);
        $this->assertSame(0, (int) DB::table('core_assessment_questions')->where('id', $child)->value('is_shared'));
        $this->assertSame(0, (int) DB::table('core_assessment_questions')->where('id', $private)->value('is_shared'));

        // The list: what the teacher may use, with Nguồn; others' rows can be opened only to view.
        $this->actingAs($this->teacher)->get(self::TEACHER.'/questions')->assertOk()
            ->assertSeeText(['Câu chung của quản trị', 'Câu chung của thầy Cường', 'Câu riêng của cô Bình', 'Câu con của Bài đọc chung'])
            ->assertDontSeeText('Câu riêng của quản trị')
            ->assertSeeText(__('lf.LF_assessment_share_badge'))
            ->assertSee(self::TEACHER.'/questions/share', false);
        $this->actingAs($this->teacher)->get(self::TEACHER.'/questions?source=mine')->assertOk()
            ->assertSeeText('Câu riêng của cô Bình')->assertDontSeeText('Câu chung của quản trị');
        $this->actingAs($this->teacher)->get(self::TEACHER.'/questions?source=shared')->assertOk()
            ->assertSeeText(['Câu chung của quản trị', 'Câu con của Bài đọc chung'])->assertDontSeeText('Câu riêng của cô Bình');

        $this->actingAs($this->teacher)->get(self::TEACHER.'/questions/'.$shared.'/edit', self::AJAX)->assertOk()
            ->assertSeeText(__('lf.LF_assessment_question_view_shared', ['name' => 'Quản trị An']))
            ->assertSee(self::TEACHER.'/questions/'.$shared.'/copy', false)
            ->assertDontSee('name="_method" value="PUT"', false);
        $this->actingAs($this->teacher)->get(self::TEACHER.'/questions/'.$private.'/edit', self::AJAX)->assertNotFound();
        $this->actingAs($this->teacher)->get(self::TEACHER.'/questions/'.$mine.'/edit', self::AJAX)->assertOk()
            ->assertSeeText(__('lf.LF_assessment_share_switch'));

        // No change of any kind to another person's content.
        $this->actingAs($this->teacher)->putJson(self::TEACHER.'/questions/'.$shared, $this->questionPayload('Sửa trộm'), self::AJAX)->assertNotFound();
        $this->actingAs($this->teacher)->deleteJson(self::TEACHER.'/questions', ['ids' => [$shared]], self::AJAX)->assertNotFound();
        $this->actingAs($this->teacher)->putJson(self::TEACHER.'/questions/share', ['scope' => 'selected', 'shared' => '0', 'ids' => [$shared, $colleagues]], self::AJAX)
            ->assertOk()->assertJson(['message' => trans_choice('lf.LF_assessment_share_done_off_question', 0, ['count' => 0])]);
        $this->assertSame(2, DB::table('core_assessment_questions')->whereIn('id', [$shared, $colleagues])->where('is_shared', true)->count());
        $this->actingAs($this->teacher)->postJson(self::TEACHER.'/questions', $this->questionPayload('Câu con lén', ['passage_id' => $passage]), self::AJAX)->assertNotFound();
        // Xuất Excel holds only the teacher's own questions.
        $exported = collect(app(AssessmentQuestionImportService::class)->exportRows($this->customerId, $this->teacher,
            ['keyword' => '', 'category_id' => null, 'question_type' => null, 'status' => null]))->flatten()->all();
        $this->assertContains('Câu riêng của cô Bình', $exported);
        $this->assertNotContains('Câu chung của quản trị', $exported);

        // The passage page of a shared passage is read-only.
        $this->actingAs($this->teacher)->get(self::TEACHER.'/passages')->assertOk()->assertSeeText('Bài đọc chung');
        $this->actingAs($this->teacher)->get(self::TEACHER.'/passages/'.$passage)->assertOk()
            ->assertSeeText(__('lf.LF_assessment_passage_view_shared', ['name' => 'Quản trị An']))
            ->assertDontSee(self::TEACHER.'/passages/'.$passage.'/edit', false)
            ->assertDontSeeText(__('lf.LF_assessment_passage_add_question'));
        $this->actingAs($this->teacher)->get(self::TEACHER.'/passages/'.$passage.'/edit', self::AJAX)->assertNotFound();

        // Into a quiz: the shared lone questions and the shared passage; never the private one.
        $quiz = $this->quiz($this->teacher, 'Đề của cô Bình');
        $section = $this->section($quiz);
        $this->actingAs($this->teacher)->postJson(self::TEACHER.'/quizzes/'.$quiz.'/questions',
            ['quiz_section_id' => $section, 'question_ids' => [$shared, $colleagues], 'passage_ids' => [$passage]], self::AJAX)->assertSuccessful();
        $this->assertEqualsCanonicalizing([$shared, $colleagues, $child], DB::table('core_assessment_quiz_questions')->where('quiz_id', $quiz)->pluck('question_id')->map(fn ($id) => (int) $id)->all());
        $this->actingAs($this->teacher)->postJson(self::TEACHER.'/quizzes/'.$quiz.'/questions', ['quiz_section_id' => $section, 'question_ids' => [$private]], self::AJAX)->assertNotFound();
        $this->actingAs($this->teacher)->get(self::TEACHER.'/quizzes/'.$quiz.'?tab=questions')->assertOk()
            ->assertSee('class="ui-shared-badge"', false);

        // Another centre sees none of it.
        $other = $this->createTenant('tenant-b');
        $stranger = $this->createUser($other, 'teacher');
        $this->actingAs($stranger)->get('https://tenant-b.localhost/teacher/assessments/questions?source=shared')->assertOk()
            ->assertDontSeeText('Câu chung của quản trị');
        $this->actingAs($stranger)->get('https://tenant-b.localhost/teacher/assessments/questions/'.$shared.'/edit', self::AJAX)->assertNotFound();
    }

    public function test_sharing_in_bulk_and_turning_it_off_keeps_what_quizzes_hold(): void
    {
        $first = $this->question($this->admin, 'Ngữ pháp 1');
        $second = $this->question($this->admin, 'Ngữ pháp 2');
        $this->question($this->admin, 'Từ vựng 1');
        ['child' => $child] = $this->passage($this->admin, 'Bài nghe');

        // Every row of the filters, counted in the popup: lone questions only.
        $this->actingAs($this->admin)->get(self::ADMIN.'/questions/share?keyword=Ng%E1%BB%AF+ph%C3%A1p&ids[]='.$first.'&ids[]='.$child, self::AJAX)->assertOk()
            ->assertSeeText(trans_choice('lf.LF_assessment_share_scope_selected_question', 1, ['count' => 1]))
            ->assertSeeText(trans_choice('lf.LF_assessment_share_scope_filter_question', 2, ['count' => 2]));
        $this->actingAs($this->admin)->putJson(self::ADMIN.'/questions/share', ['scope' => 'filter', 'shared' => '1', 'keyword' => 'Ngữ pháp'], self::AJAX)
            ->assertOk()->assertJson(['message' => trans_choice('lf.LF_assessment_share_done_on_question', 2, ['count' => 2])]);
        $this->assertSame([$first, $second], DB::table('core_assessment_questions')->where('is_shared', true)->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all());

        // A teacher puts one in a quiz and publishes it.
        $quiz = $this->quiz($this->teacher, 'Đề ngữ pháp');
        $this->actingAs($this->teacher)->postJson(self::TEACHER.'/quizzes/'.$quiz.'/questions', ['quiz_section_id' => $this->section($quiz), 'question_ids' => [$first]], self::AJAX)->assertSuccessful();

        // Ghép tự động and Bốc câu reach shared questions.
        $auto = $this->actingAs($this->teacher)->postJson(self::TEACHER.'/quizzes/'.$quiz.'/questions/auto/preview', ['counts' => ['none' => ['none' => 5]]], self::AJAX)->assertOk();
        $this->assertSame([$second], collect($auto->json('questions'))->pluck('id')->all());
        $lines = [['category_id' => null, 'difficulty' => null, 'skill' => null, 'count' => 1, 'points' => '1.00']];
        $this->assertEqualsCanonicalizing([$first, $second], app(AssessmentDrawService::class)->lineIds($this->customerId, $this->teacher, $lines)[1]);

        // Turned off: the quiz keeps its question and still publishes; the teacher adds no new one; the message counts.
        $this->actingAs($this->admin)->putJson(self::ADMIN.'/questions/share', ['scope' => 'selected', 'shared' => '0', 'ids' => [$first, $second]], self::AJAX)
            ->assertOk()->assertJson(['message' => trans_choice('lf.LF_assessment_share_done_off_question', 2, ['count' => 2])
                .' '.trans_choice('lf.LF_assessment_share_still_used', 1, ['count' => 1])]);
        $row = DB::table('core_assessment_questions')->find($first);
        $this->assertSame([0, null, null], [(int) $row->is_shared, $row->shared_by, $row->shared_at]);
        $this->assertTrue(DB::table('core_assessment_quiz_questions')->where('quiz_id', $quiz)->where('question_id', $first)->exists());
        $this->actingAs($this->teacher)->post(self::TEACHER.'/quizzes/'.$quiz.'/publish')->assertSessionHasNoErrors();
        $this->assertNotNull(DB::table('core_assessment_quizzes')->where('id', $quiz)->value('current_version_id'));
        $other = $this->quiz($this->teacher, 'Đề khác');
        $this->actingAs($this->teacher)->postJson(self::TEACHER.'/quizzes/'.$other.'/questions', ['quiz_section_id' => $this->section($other), 'question_ids' => [$second]], self::AJAX)->assertNotFound();
        $this->assertSame([], app(AssessmentDrawService::class)->lineIds($this->customerId, $this->teacher, $lines)[1]);
    }

    public function test_a_teacher_copies_a_shared_question_and_a_common_quiz(): void
    {
        $shared = $this->question($this->admin, 'Câu chung để chép', shared: true);
        $private = $this->question($this->admin, 'Câu riêng không chép được');
        $archived = $this->question($this->admin, 'Câu chung đã lưu trữ', shared: true);
        DB::table('core_assessment_questions')->where('id', $archived)->update(['status' => 'archived']);
        ['child' => $child] = $this->passage($this->admin, 'Bài đọc chép', shared: true);

        // Nhân bản câu: a lone question of the teacher, same content and answers, not shared; Lưu trữ becomes Nháp.
        $this->actingAs($this->teacher)->postJson(self::TEACHER.'/questions/'.$shared.'/copy', [], self::AJAX)
            ->assertCreated()->assertJson(['message' => __('lf.LF_assessment_question_copied')]);
        $copy = DB::table('core_assessment_questions')->where('created_by', $this->teacher->id)->orderByDesc('id')->first();
        $this->assertSame(['published', 0, null], [$copy->status, (int) $copy->is_shared, $copy->shared_by]);
        $this->assertSame('Câu chung để chép', DB::table('core_assessment_question_contents')->where('question_id', $copy->id)->value('prompt'));
        $this->assertSame(
            DB::table('core_assessment_question_options')->where('question_id', $shared)->orderBy('sort_order')->get(['option_text', 'is_correct'])->map(fn ($o) => [$o->option_text, (int) $o->is_correct])->all(),
            DB::table('core_assessment_question_options')->where('question_id', $copy->id)->orderBy('sort_order')->get(['option_text', 'is_correct'])->map(fn ($o) => [$o->option_text, (int) $o->is_correct])->all(),
        );
        $this->actingAs($this->teacher)->putJson(self::TEACHER.'/questions/'.$copy->id, $this->questionPayload('Câu đã chép, đã sửa'), self::AJAX)->assertOk();
        $this->actingAs($this->teacher)->postJson(self::TEACHER.'/questions/'.$archived.'/copy', [], self::AJAX)->assertCreated();
        $this->assertSame('draft', DB::table('core_assessment_questions')->where('created_by', $this->teacher->id)->orderByDesc('id')->value('status'));
        $this->actingAs($this->teacher)->postJson(self::TEACHER.'/questions/'.$private.'/copy', [], self::AJAX)->assertNotFound();
        $this->actingAs($this->teacher)->postJson(self::TEACHER.'/questions/'.$child.'/copy', [], self::AJAX)->assertNotFound();

        // Đề chung: the admin's published quiz, listed under Nguồn, tried and copied; what the teacher may not use is left out.
        $common = $this->quiz($this->admin, 'Đề chung của trung tâm');
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/quizzes/'.$common.'/questions', ['quiz_section_id' => $this->section($common), 'question_ids' => [$shared, $private]], self::AJAX)->assertSuccessful();
        $draft = $this->quiz($this->admin, 'Đề nháp của quản trị');
        $this->actingAs($this->teacher)->get(self::TEACHER.'/quizzes/'.$common.'/duplicate', self::AJAX)->assertNotFound();
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$common.'/publish')->assertSessionHasNoErrors();

        $this->actingAs($this->teacher)->get(self::TEACHER.'/quizzes')->assertOk()->assertDontSeeText('Đề chung của trung tâm');
        $this->actingAs($this->teacher)->get(self::TEACHER.'/quizzes?source=common')->assertOk()
            ->assertSeeText('Đề chung của trung tâm')->assertDontSeeText('Đề nháp của quản trị')
            ->assertSee(self::TEACHER.'/quizzes/'.$common.'/preview', false)
            ->assertDontSee(self::TEACHER.'/quizzes/'.$common.'/edit', false);
        $this->actingAs($this->teacher)->get(self::TEACHER.'/quizzes/'.$common.'/duplicate', self::AJAX)->assertOk()
            ->assertSeeText(trans_choice('lf.LF_assessment_quiz_duplicate_will_skip', 1, ['count' => 1]));
        $this->actingAs($this->teacher)->postJson(self::TEACHER.'/quizzes/'.$common.'/duplicate', ['content' => 'with_questions'], self::AJAX)
            ->assertCreated()->assertJson(['message' => trans_choice('lf.LF_assessment_quiz_duplicated_skipped', 1, ['count' => 1])]);
        $copyQuiz = DB::table('core_assessment_quizzes')->orderByDesc('id')->first();
        $this->assertSame([(int) $this->teacher->id, 'draft'], [(int) $copyQuiz->created_by, $copyQuiz->status]);
        $this->assertSame([$shared], DB::table('core_assessment_quiz_questions')->where('quiz_id', $copyQuiz->id)->pluck('question_id')->map(fn ($id) => (int) $id)->all());
        $this->actingAs($this->teacher)->get(self::TEACHER.'/quizzes/'.$draft.'/duplicate', self::AJAX)->assertNotFound();
        $this->actingAs($this->teacher)->get(self::TEACHER.'/quizzes/'.$common.'/edit', self::AJAX)->assertNotFound();
    }

    public function test_the_author_shares_from_the_forms_and_a_passage_in_bulk(): void
    {
        $mine = $this->question($this->teacher, 'Câu của cô Bình');
        $this->actingAs($this->teacher)->putJson(self::TEACHER.'/questions/'.$mine, $this->questionPayload('Câu của cô Bình', ['is_shared' => '1']), self::AJAX)->assertOk();
        $this->assertSame((int) $this->teacher->id, (int) DB::table('core_assessment_questions')->where('id', $mine)->value('shared_by'));
        $stamp = DB::table('core_assessment_questions')->where('id', $mine)->value('shared_at');
        // A save without the switch (Excel) keeps it; saving it on again keeps who and when.
        $this->actingAs($this->teacher)->putJson(self::TEACHER.'/questions/'.$mine, $this->questionPayload('Câu của cô Bình', ['is_shared' => '1']), self::AJAX)->assertOk();
        $this->assertSame($stamp, DB::table('core_assessment_questions')->where('id', $mine)->value('shared_at'));
        $this->actingAs($this->colleague)->get(self::TEACHER.'/questions?source=shared')->assertSeeText('Câu của cô Bình');
        $this->actingAs($this->teacher)->putJson(self::TEACHER.'/questions/'.$mine, $this->questionPayload('Câu của cô Bình', ['is_shared' => '0']), self::AJAX)->assertOk();
        $this->assertSame([0, null], [(int) DB::table('core_assessment_questions')->where('id', $mine)->value('is_shared'), DB::table('core_assessment_questions')->where('id', $mine)->value('shared_at')]);

        // A passage: on the form, then off for every passage of the filters; the admin may switch a teacher's.
        ['passage' => $passage, 'child' => $child] = $this->passage($this->teacher, 'Bài đọc của cô Bình', shared: true);
        $this->assertSame(1, (int) DB::table('core_assessment_passages')->where('id', $passage)->value('is_shared'));
        $this->actingAs($this->colleague)->get(self::TEACHER.'/questions/'.$child.'/edit', self::AJAX)->assertOk()
            ->assertSeeText(__('lf.LF_assessment_question_view_shared_child', ['name' => 'Cô Bình']))
            ->assertDontSee('/copy', false);
        $this->actingAs($this->colleague)->putJson(self::TEACHER.'/passages/share', ['scope' => 'selected', 'shared' => '0', 'ids' => [$passage]], self::AJAX)
            ->assertOk()->assertJson(['message' => trans_choice('lf.LF_assessment_share_done_off_passage', 0, ['count' => 0])]);
        $this->actingAs($this->admin)->putJson(self::ADMIN.'/passages/share', ['scope' => 'filter', 'shared' => '0', 'keyword' => 'cô Bình'], self::AJAX)
            ->assertOk()->assertJson(['message' => trans_choice('lf.LF_assessment_share_done_off_passage', 1, ['count' => 1])]);
        $this->actingAs($this->colleague)->get(self::TEACHER.'/questions/'.$child.'/edit', self::AJAX)->assertNotFound();
        $this->actingAs($this->colleague)->get(self::TEACHER.'/passages/'.$passage)->assertNotFound();
    }

    public function test_the_add_questions_popup_marks_and_filters_shared_content(): void
    {
        $this->question($this->admin, 'Câu chung của quản trị', shared: true);
        $this->question($this->admin, 'Câu riêng của quản trị');
        $this->question($this->teacher, 'Câu riêng của cô Bình');
        $this->passage($this->admin, 'Bài đọc chung', shared: true);
        $this->passage($this->teacher, 'Bài đọc của cô Bình');
        $quiz = $this->quiz($this->teacher, 'Đề của cô Bình');
        $pick = self::TEACHER.'/quizzes/'.$quiz.'/questions/pick';

        // Every row says whose it is, a shared one has the badge; the chips Tất cả / Của tôi / Dùng chung filter them.
        $page = $this->actingAs($this->teacher)->get($pick, self::AJAX)->assertOk()
            ->assertSeeText(['Câu chung của quản trị', 'Câu riêng của cô Bình', 'Bài đọc chung', 'Bài đọc của cô Bình', __('lf.LF_assessment_quiz_picker_owner')])
            ->assertDontSeeText('Câu riêng của quản trị');
        $this->assertSame(2, substr_count($page->getContent(), 'data-shared="1"'));
        $this->assertSame(2, substr_count($page->getContent(), 'class="ui-shared-badge"'));
        $this->assertSame(2, substr_count($page->getContent(), 'data-mine="1"'));

        // A cut list asks for one source alone.
        $shared = $this->actingAs($this->teacher)->getJson($pick.'?q=&source=shared', self::AJAX)->assertOk()->json();
        $this->assertStringContainsString('Câu chung của quản trị', $shared['questions']);
        $this->assertStringNotContainsString('Câu riêng của cô Bình', $shared['questions']);
        $this->assertStringContainsString('Bài đọc chung', $shared['passages']);
        $this->assertStringNotContainsString('Bài đọc của cô Bình', $shared['passages']);
        $mine = $this->actingAs($this->teacher)->getJson($pick.'?q=&source=mine', self::AJAX)->assertOk()->json();
        $this->assertStringContainsString('Câu riêng của cô Bình', $mine['questions']);
        $this->assertStringNotContainsString('Câu chung của quản trị', $mine['questions']);
        $this->assertStringContainsString('Bài đọc của cô Bình', $mine['passages']);
        $this->assertStringNotContainsString('Bài đọc chung', $mine['passages']);
    }

    private function questionPayload(string $prompt, array $extra = []): array
    {
        return $extra + ['question_type' => 'single_choice', 'prompt' => $prompt, 'status' => 'published', 'default_points' => '1',
            'options' => [['text' => 'Sai', 'correct' => 0], ['text' => 'Đúng', 'correct' => 1]]];
    }

    private function question(User $author, string $prompt, bool $shared = false): int
    {
        $base = $author->role === 'customer_admin' ? self::ADMIN : self::TEACHER;
        $this->actingAs($author)->postJson($base.'/questions', $this->questionPayload($prompt, $shared ? ['is_shared' => '1'] : []), self::AJAX)->assertCreated();

        return (int) DB::table('core_assessment_questions')->max('id');
    }

    /** @return array{passage: int, child: int} a published passage with one ready child question */
    private function passage(User $author, string $title, bool $shared = false): array
    {
        $base = $author->role === 'customer_admin' ? self::ADMIN : self::TEACHER;
        $this->actingAs($author)->postJson($base.'/passages', ['title' => $title, 'content' => 'Nội dung '.$title, 'status' => 'published']
            + ($shared ? ['is_shared' => '1'] : []), self::AJAX)->assertCreated();
        $passage = (int) DB::table('core_assessment_passages')->max('id');
        $this->actingAs($author)->postJson($base.'/questions', $this->questionPayload('Câu con của '.$title, ['passage_id' => $passage]), self::AJAX)->assertCreated();

        return ['passage' => $passage, 'child' => (int) DB::table('core_assessment_questions')->max('id')];
    }

    private function quiz(User $author, string $title): int
    {
        $base = $author->role === 'customer_admin' ? self::ADMIN : self::TEACHER;
        $this->actingAs($author)->postJson($base.'/quizzes', ['title' => $title, 'assessment_type' => 'practice', 'duration_minutes' => '', 'max_attempts' => '',
            'pass_score_percentage' => '', 'show_result_mode' => 'immediately'], self::AJAX)->assertCreated();

        return (int) DB::table('core_assessment_quizzes')->max('id');
    }

    private function section(int $quiz): int
    {
        return (int) DB::table('core_assessment_quiz_sections')->where('quiz_id', $quiz)->value('id');
    }

    private function createTenant(string $slug): int
    {
        return DB::table('saas_customers')->insertGetId([
            'name' => $slug, 'slug' => $slug, 'subdomain' => $slug, 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function createUser(int $customerId, string $role, ?string $name = null): User
    {
        return User::forceCreate([
            'customer_id' => $customerId,
            'name' => $name ?? ucfirst(str_replace('_', ' ', $role)).' '.uniqid(),
            'email' => $role.'-'.$customerId.'-'.uniqid().'@example.test',
            'password' => Hash::make('password123'),
            'role' => $role,
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
    }
}
