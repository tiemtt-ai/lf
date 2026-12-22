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
 * Ngân hàng chung của trung tâm (ADR-0040) and Chia sẻ ba mức (ADR-0041): shared lone questions and passages are used by
 * every teacher of the tenant, or by the teachers chosen (lists, quizzes, Ghép tự động, Bốc câu, Nhân bản), and changed only
 * by their author or an admin.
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
            ->assertSeeText(__('lf.LF_assessment_share_badge_with_me'))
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
            ->assertSee('name="_method" value="PUT"', false)->assertDontSee('name="share_scope"', false);

        // No change of any kind to another person's content.
        $this->actingAs($this->teacher)->putJson(self::TEACHER.'/questions/'.$shared, $this->questionPayload('Sửa trộm'), self::AJAX)->assertNotFound();
        $this->actingAs($this->teacher)->deleteJson(self::TEACHER.'/questions', ['ids' => [$shared]], self::AJAX)->assertNotFound();
        $this->actingAs($this->teacher)->putJson(self::TEACHER.'/questions/share', ['scope' => 'selected', 'share_scope' => 'private', 'ids' => [$shared, $colleagues]], self::AJAX)
            ->assertOk()->assertJson(['message' => trans_choice('lf.LF_assessment_share_done_question', 0, ['count' => 0])]);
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
        ['passage' => $listening, 'child' => $child] = $this->passage($this->admin, 'Bài nghe');

        // Every row of the filters, counted in the popup: lone questions only.
        $this->actingAs($this->admin)->get(self::ADMIN.'/questions/share?keyword=Ng%E1%BB%AF+ph%C3%A1p&ids[]='.$first.'&ids[]='.$child, self::AJAX)->assertOk()
            ->assertSeeText([__('lf.LF_assessment_share_scope_selected_question'), trans_choice('lf.LF_assessment_share_count_question', 1, ['count' => 1])])
            ->assertSeeText([__('lf.LF_assessment_share_scope_filter'), trans_choice('lf.LF_assessment_share_count_question', 2, ['count' => 2])])
            ->assertSeeText(__('lf.LF_assessment_share_apply', ['count' => trans_choice('lf.LF_assessment_share_count_question', 1, ['count' => 1])]));
        // A passage counts the questions that go with it.
        $this->actingAs($this->admin)->get(self::ADMIN.'/passages/share?ids[]='.$listening, self::AJAX)->assertOk()
            ->assertSeeText(__('lf.LF_assessment_share_count_with', [
                'items' => trans_choice('lf.LF_assessment_share_count_passage', 1, ['count' => 1]),
                'extra' => trans_choice('lf.LF_assessment_share_count_question', 1, ['count' => 1]),
            ]));
        // Many rows open with no level chosen, so Áp dụng cannot reset them to Chỉ mình tôi by default.
        $this->actingAs($this->admin)->get(self::ADMIN.'/questions/share?ids[]='.$first.'&ids[]='.$second, self::AJAX)->assertOk()
            ->assertSee('level: null', false)->assertSee('scope: null', false);
        $this->actingAs($this->admin)->putJson(self::ADMIN.'/questions/share', ['scope' => 'filter', 'share_scope' => 'all_teachers', 'keyword' => 'Ngữ pháp'], self::AJAX)
            ->assertOk()->assertJson(['message' => trans_choice('lf.LF_assessment_share_done_question', 2, ['count' => 2])]);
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
        $this->actingAs($this->admin)->putJson(self::ADMIN.'/questions/share', ['scope' => 'selected', 'share_scope' => 'private', 'ids' => [$first, $second]], self::AJAX)
            ->assertOk()->assertJson(['message' => trans_choice('lf.LF_assessment_share_done_question', 2, ['count' => 2])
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
        // A published quiz reaches teachers once shared (ADR-0041 D9); a shared draft does not.
        $this->actingAs($this->teacher)->get(self::TEACHER.'/quizzes/'.$common.'/duplicate', self::AJAX)->assertNotFound();
        // The popup counts the quizzes recipients will not see yet.
        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/share?ids[]='.$common.'&ids[]='.$draft, self::AJAX)->assertOk()
            ->assertSeeText(__('lf.LF_assessment_share_count_with', [
                'items' => trans_choice('lf.LF_assessment_share_count_quiz', 2, ['count' => 2]),
                'extra' => trans_choice('lf.LF_assessment_share_count_unpublished', 1, ['count' => 1]),
            ]));
        $this->actingAs($this->admin)->putJson(self::ADMIN.'/quizzes/share', ['scope' => 'selected', 'ids' => [$common, $draft], 'share_scope' => 'all_teachers'], self::AJAX)
            ->assertOk()->assertJson(['message' => trans_choice('lf.LF_assessment_share_done_quiz', 2, ['count' => 2])]);

        $this->actingAs($this->teacher)->get(self::TEACHER.'/quizzes')->assertOk()->assertDontSeeText('Đề chung của trung tâm');
        $this->actingAs($this->teacher)->get(self::TEACHER.'/quizzes?source=shared')->assertOk()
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

    public function test_the_level_is_set_from_the_list_only_and_a_passage_in_bulk(): void
    {
        // The forms carry no Chia sẻ (ADR-0041 Amendment 1.3): the list's Chia sẻ is the one place.
        $mine = $this->question($this->teacher, 'Câu của cô Bình');
        $passageForm = $this->passage($this->teacher, 'Bài đọc riêng')['passage'];
        $quizForm = $this->quiz($this->teacher, 'Đề riêng');
        $this->actingAs($this->teacher)->postJson(self::TEACHER.'/rubrics', ['title' => 'Tiêu chí riêng', 'status' => 'active', 'items' => [['title' => 'Ý', 'max_points' => '5']]], self::AJAX)->assertCreated();
        $rubricForm = (int) DB::table('core_assessment_rubrics')->max('id');
        foreach (['questions/'.$mine, 'passages/'.$passageForm, 'quizzes/'.$quizForm, 'rubrics/'.$rubricForm] as $form) {
            $this->actingAs($this->teacher)->get(self::TEACHER.'/'.$form.'/edit', self::AJAX)->assertOk()->assertDontSee('name="share_scope"', false);
        }
        foreach (['questions/create', 'passages/create', 'quizzes/create', 'quizzes/create?kind=composite', 'rubrics/create'] as $form) {
            $this->actingAs($this->admin)->get(self::ADMIN.'/'.$form, self::AJAX)->assertOk()->assertDontSee('name="share_scope"', false);
        }

        $this->share($this->teacher, 'questions', $mine, 'all_teachers');
        $this->assertSame((int) $this->teacher->id, (int) DB::table('core_assessment_questions')->where('id', $mine)->value('shared_by'));
        $stamp = DB::table('core_assessment_questions')->where('id', $mine)->value('shared_at');
        // A form save keeps the level, even one that still sends the old fields; sharing it again keeps who and when.
        $this->actingAs($this->teacher)->putJson(self::TEACHER.'/questions/'.$mine, $this->questionPayload('Câu của cô Bình', ['share_scope' => 'private']), self::AJAX)->assertOk();
        $this->share($this->teacher, 'questions', $mine, 'all_teachers');
        $this->assertSame([1, $stamp], [(int) DB::table('core_assessment_questions')->where('id', $mine)->value('is_shared'), DB::table('core_assessment_questions')->where('id', $mine)->value('shared_at')]);
        $this->actingAs($this->colleague)->get(self::TEACHER.'/questions?source=shared')->assertSeeText('Câu của cô Bình');
        $this->share($this->teacher, 'questions', $mine, 'private');
        $this->assertSame([0, null], [(int) DB::table('core_assessment_questions')->where('id', $mine)->value('is_shared'), DB::table('core_assessment_questions')->where('id', $mine)->value('shared_at')]);

        // Quiz and rubric forms keep the level too.
        $this->share($this->teacher, 'quizzes', $quizForm, 'teachers', [$this->colleague->id]);
        $this->actingAs($this->teacher)->putJson(self::TEACHER.'/quizzes/'.$quizForm, ['title' => 'Đề riêng', 'assessment_type' => 'practice', 'duration_minutes' => '',
            'max_attempts' => '', 'pass_score_percentage' => '', 'show_result_mode' => 'immediately', 'share_scope' => 'all_teachers'], self::AJAX)->assertOk();
        $this->share($this->teacher, 'rubrics', $rubricForm, 'all_teachers');
        $this->actingAs($this->teacher)->putJson(self::TEACHER.'/rubrics/'.$rubricForm, ['title' => 'Tiêu chí riêng', 'status' => 'active',
            'items' => [['title' => 'Ý', 'max_points' => '5']], 'share_scope' => 'private'], self::AJAX)->assertOk();
        $this->assertSame([0, 1, [(int) $this->colleague->id]], [(int) DB::table('core_assessment_quizzes')->where('id', $quizForm)->value('is_shared'),
            (int) DB::table('core_assessment_rubrics')->where('id', $rubricForm)->value('is_shared'),
            DB::table('core_assessment_shares')->where('quiz_id', $quizForm)->pluck('user_id')->map(fn ($id) => (int) $id)->all()]);

        // A passage: on from the list, then off for every passage of the filters; the admin may switch a teacher's.
        ['passage' => $passage, 'child' => $child] = $this->passage($this->teacher, 'Bài đọc của cô Bình', shared: true);
        $this->assertSame(1, (int) DB::table('core_assessment_passages')->where('id', $passage)->value('is_shared'));
        $this->actingAs($this->colleague)->get(self::TEACHER.'/questions/'.$child.'/edit', self::AJAX)->assertOk()
            ->assertSeeText(__('lf.LF_assessment_question_view_shared_child', ['name' => 'Cô Bình']))
            ->assertDontSee('/copy', false);
        $this->actingAs($this->colleague)->putJson(self::TEACHER.'/passages/share', ['scope' => 'selected', 'share_scope' => 'private', 'ids' => [$passage]], self::AJAX)
            ->assertOk()->assertJson(['message' => trans_choice('lf.LF_assessment_share_done_passage', 0, ['count' => 0])]);
        $this->actingAs($this->admin)->putJson(self::ADMIN.'/passages/share', ['scope' => 'filter', 'share_scope' => 'private', 'keyword' => 'cô Bình'], self::AJAX)
            ->assertOk()->assertJson(['message' => trans_choice('lf.LF_assessment_share_done_passage', 1, ['count' => 1])]);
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

    public function test_chosen_teachers_use_what_is_shared_with_them(): void
    {
        $other = $this->createUser($this->customerId, 'teacher', 'Cô Dung');
        $stranger = $this->createUser($this->createTenant('tenant-b'), 'teacher', 'Thầy Ngoài');

        $question = $this->question($this->teacher, 'Câu cho thầy Cường');
        // Người được chọn needs teachers of the centre: none, an admin or a stranger is refused (ADR-0041 D3).
        foreach ([[], [$this->admin->id], [$stranger->id]] as $people) {
            $this->actingAs($this->teacher)->putJson(self::TEACHER.'/questions/share', ['scope' => 'selected', 'ids' => [$question],
                'share_scope' => 'teachers', 'share_user_ids' => $people], self::AJAX)->assertUnprocessable()->assertJsonValidationErrors('share_user_ids');
        }
        // The author is never a row of their own question.
        $this->share($this->teacher, 'questions', $question, 'teachers', [$this->colleague->id, $this->teacher->id]);
        $this->assertSame([(int) $this->colleague->id], DB::table('core_assessment_shares')->where('question_id', $question)->pluck('user_id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame(0, (int) DB::table('core_assessment_questions')->where('id', $question)->value('is_shared'));

        // The author sees the level on the list.
        $this->actingAs($this->teacher)->get(self::TEACHER.'/questions')->assertOk()
            ->assertSeeText(trans_choice('lf.LF_assessment_share_badge_people', 1, ['count' => 1]));

        // The chosen teacher uses it read-only; another teacher does not see it.
        $this->actingAs($this->colleague)->get(self::TEACHER.'/questions?source=shared')->assertOk()
            ->assertSeeText(['Câu cho thầy Cường', __('lf.LF_assessment_share_badge_with_me')]);
        $this->actingAs($this->colleague)->get(self::TEACHER.'/questions/'.$question.'/edit', self::AJAX)->assertOk()
            ->assertDontSee('name="_method" value="PUT"', false);
        $this->actingAs($other)->get(self::TEACHER.'/questions')->assertOk()->assertDontSeeText('Câu cho thầy Cường');
        $this->actingAs($other)->get(self::TEACHER.'/questions/'.$question.'/edit', self::AJAX)->assertNotFound();
        $quiz = $this->quiz($this->colleague, 'Đề của thầy Cường');
        $this->actingAs($this->colleague)->postJson(self::TEACHER.'/quizzes/'.$quiz.'/questions', ['quiz_section_id' => $this->section($quiz), 'question_ids' => [$question]], self::AJAX)->assertSuccessful();

        // In bulk, one row checked opens on its level; choosing someone else takes it from Thầy Cường, whose quiz keeps it.
        $this->actingAs($this->teacher)->get(self::TEACHER.'/questions/share?ids[]='.$question, self::AJAX)->assertOk()->assertSee("scope: 'teachers'", false);
        $this->actingAs($this->teacher)->putJson(self::TEACHER.'/questions/share', ['scope' => 'selected', 'ids' => [$question],
            'share_scope' => 'teachers', 'share_user_ids' => [$other->id]], self::AJAX)
            ->assertOk()->assertJson(['message' => trans_choice('lf.LF_assessment_share_done_question', 1, ['count' => 1])
                .' '.trans_choice('lf.LF_assessment_share_still_used', 1, ['count' => 1])]);
        $this->assertTrue(DB::table('core_assessment_quiz_questions')->where('quiz_id', $quiz)->where('question_id', $question)->exists());
        $next = $this->quiz($this->colleague, 'Đề khác');
        $this->actingAs($this->colleague)->postJson(self::TEACHER.'/quizzes/'.$next.'/questions', ['quiz_section_id' => $this->section($next), 'question_ids' => [$question]], self::AJAX)->assertNotFound();
        $this->actingAs($other)->get(self::TEACHER.'/questions/'.$question.'/edit', self::AJAX)->assertOk();

        // Cả trung tâm and Chỉ mình tôi keep no chosen rows.
        $this->actingAs($this->teacher)->putJson(self::TEACHER.'/questions/share', ['scope' => 'selected', 'ids' => [$question], 'share_scope' => 'all_teachers'], self::AJAX)->assertOk();
        $this->assertSame([1, 0], [(int) DB::table('core_assessment_questions')->where('id', $question)->value('is_shared'), DB::table('core_assessment_shares')->count()]);
        $this->share($this->teacher, 'questions', $question, 'teachers', [$other->id]);
        $this->assertSame([0, 1], [(int) DB::table('core_assessment_questions')->where('id', $question)->value('is_shared'), DB::table('core_assessment_shares')->count()]);
        $this->share($this->teacher, 'questions', $question, 'private');
        $this->assertSame(0, DB::table('core_assessment_shares')->count());
    }

    public function test_a_passage_shared_with_chosen_teachers_brings_its_questions(): void
    {
        $other = $this->createUser($this->customerId, 'teacher', 'Cô Dung');
        ['passage' => $passage, 'child' => $child] = $this->passage($this->teacher, 'Bài đọc của cô Bình');
        $this->actingAs($this->teacher)->putJson(self::TEACHER.'/passages/share', ['scope' => 'selected', 'ids' => [$passage],
            'share_scope' => 'teachers', 'share_user_ids' => [$this->colleague->id]], self::AJAX)
            ->assertOk()->assertJson(['message' => trans_choice('lf.LF_assessment_share_done_passage', 1, ['count' => 1])]);

        $this->actingAs($this->colleague)->get(self::TEACHER.'/passages/'.$passage)->assertOk()->assertSeeText(__('lf.LF_assessment_share_badge_with_me'));
        $this->actingAs($this->colleague)->get(self::TEACHER.'/questions/'.$child.'/edit', self::AJAX)->assertOk();
        $this->actingAs($other)->get(self::TEACHER.'/passages/'.$passage)->assertNotFound();
        $this->actingAs($this->teacher)->get(self::TEACHER.'/passages/'.$passage)->assertOk()
            ->assertSeeText(trans_choice('lf.LF_assessment_share_badge_people', 1, ['count' => 1]));

        // An admin's Đang chia sẻ holds what reaches anyone.
        $this->actingAs($this->admin)->get(self::ADMIN.'/passages?source=shared')->assertOk()
            ->assertSeeText(['Bài đọc của cô Bình', __('lf.LF_assessment_share_source_shared_admin')]);
        $this->actingAs($this->admin)->get(self::ADMIN.'/questions?source=shared')->assertOk()->assertSeeText('Câu con của Bài đọc của cô Bình');

        // Deleting the passage takes its rows with it.
        $this->actingAs($this->teacher)->deleteJson(self::TEACHER.'/passages', ['ids' => [$passage]], self::AJAX)->assertOk();
        $this->assertSame(0, DB::table('core_assessment_shares')->count());
    }

    public function test_a_teacher_shares_a_quiz_with_chosen_teachers_who_try_and_copy_it_once_published(): void
    {
        $other = $this->createUser($this->customerId, 'teacher', 'Cô Dung');
        $question = $this->question($this->teacher, 'Câu trong đề của cô Bình');
        $quiz = $this->quiz($this->teacher, 'Đề của cô Bình');
        $this->actingAs($this->teacher)->postJson(self::TEACHER.'/quizzes/'.$quiz.'/questions', ['quiz_section_id' => $this->section($quiz), 'question_ids' => [$question]], self::AJAX)->assertSuccessful();

        // Người được chọn from the list (ADR-0041 D9); its dialog opens on it.
        $this->share($this->teacher, 'quizzes', $quiz, 'teachers', [$this->colleague->id]);
        $this->assertSame([(int) $this->colleague->id], DB::table('core_assessment_shares')->where('quiz_id', $quiz)->pluck('user_id')->map(fn ($id) => (int) $id)->all());
        $this->actingAs($this->teacher)->get(self::TEACHER.'/quizzes/share?ids[]='.$quiz, self::AJAX)->assertOk()->assertSee("scope: 'teachers'", false);
        $this->actingAs($this->teacher)->get(self::TEACHER.'/quizzes')->assertOk()
            ->assertSeeText(trans_choice('lf.LF_assessment_share_badge_people', 1, ['count' => 1]));

        // A draft reaches no one yet.
        $this->actingAs($this->colleague)->get(self::TEACHER.'/quizzes?source=shared')->assertOk()->assertDontSeeText('Đề của cô Bình');
        $this->actingAs($this->colleague)->get(self::TEACHER.'/quizzes/'.$quiz.'/preview')->assertNotFound();

        // Published: the chosen teacher tries and copies it, never edits it; another teacher sees nothing.
        $this->actingAs($this->teacher)->post(self::TEACHER.'/quizzes/'.$quiz.'/publish')->assertSessionHasNoErrors();
        $this->actingAs($this->colleague)->get(self::TEACHER.'/quizzes?source=shared')->assertOk()
            ->assertSeeText(['Đề của cô Bình', __('lf.LF_assessment_share_badge_with_me')])
            ->assertSee(self::TEACHER.'/quizzes/'.$quiz.'/preview', false)
            ->assertDontSee(self::TEACHER.'/quizzes/'.$quiz.'/edit', false);
        $this->actingAs($this->colleague)->get(self::TEACHER.'/quizzes?source=all')->assertOk()->assertSeeText('Đề của cô Bình');
        $this->actingAs($this->colleague)->get(self::TEACHER.'/quizzes/'.$quiz.'/preview')->assertOk();
        $this->actingAs($this->colleague)->get(self::TEACHER.'/quizzes/'.$quiz.'/edit', self::AJAX)->assertNotFound();
        // Sharing the quiz does not open its private question: the copy leaves it out (D7.3).
        $this->actingAs($this->colleague)->get(self::TEACHER.'/quizzes/'.$quiz.'/duplicate', self::AJAX)->assertOk()
            ->assertSeeText(trans_choice('lf.LF_assessment_quiz_duplicate_will_skip', 1, ['count' => 1]));
        $this->actingAs($this->colleague)->postJson(self::TEACHER.'/quizzes/'.$quiz.'/duplicate', ['content' => 'with_questions'], self::AJAX)->assertCreated();
        $copy = (int) DB::table('core_assessment_quizzes')->max('id');
        $this->assertSame([0, 0], [(int) DB::table('core_assessment_quizzes')->where('id', $copy)->value('is_shared'), DB::table('core_assessment_shares')->where('quiz_id', $copy)->count()]);
        $this->actingAs($other)->get(self::TEACHER.'/quizzes?source=shared')->assertOk()->assertDontSeeText('Đề của cô Bình');
        $this->actingAs($other)->get(self::TEACHER.'/quizzes/'.$quiz.'/preview')->assertNotFound();

        // An admin's Đang chia sẻ holds it; taking it back (always allowed) closes it to the colleague.
        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes?source=shared')->assertOk()->assertSeeText('Đề của cô Bình');
        $this->actingAs($this->teacher)->get(self::TEACHER.'/quizzes/share?ids[]='.$quiz, self::AJAX)->assertOk()->assertSee("scope: 'teachers'", false);
        $this->actingAs($this->teacher)->putJson(self::TEACHER.'/quizzes/share', ['scope' => 'selected', 'ids' => [$quiz], 'share_scope' => 'private'], self::AJAX)
            ->assertOk()->assertJson(['message' => trans_choice('lf.LF_assessment_share_done_quiz', 1, ['count' => 1])]);
        $this->actingAs($this->colleague)->get(self::TEACHER.'/quizzes/'.$quiz.'/preview')->assertNotFound();
        $this->assertSame(0, DB::table('core_assessment_shares')->count());
        // A teacher changes only their own quizzes.
        $this->actingAs($this->colleague)->putJson(self::TEACHER.'/quizzes/share', ['scope' => 'selected', 'ids' => [$quiz], 'share_scope' => 'all_teachers'], self::AJAX)
            ->assertOk()->assertJson(['message' => trans_choice('lf.LF_assessment_share_done_quiz', 0, ['count' => 0])]);
    }

    /** A recipient's list describes the paper they give, not what its author is changing (ADR-0041 D9). */
    public function test_a_shared_quiz_is_listed_and_filtered_by_its_published_version(): void
    {
        $quiz = $this->quiz($this->admin, 'Bản đã xuất bản', 'exercise');
        $add = fn (string $prompt) => $this->actingAs($this->admin)->postJson(self::ADMIN.'/quizzes/'.$quiz.'/questions',
            ['quiz_section_id' => $this->section($quiz), 'question_ids' => [$this->question($this->admin, $prompt)]], self::AJAX)->assertSuccessful();
        $add('Câu một');
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$quiz.'/publish')->assertSessionHasNoErrors();
        $this->share($this->admin, 'quizzes', $quiz, 'all_teachers');
        $add('Câu hai');
        DB::table('core_assessment_quizzes')->where('id', $quiz)->update(['title' => 'Bản nháp đang sửa', 'assessment_type' => 'practice', 'duration_minutes' => 45]);

        $list = fn (User $user, string $query) => $this->actingAs($user)->get(($user->role === 'teacher' ? self::TEACHER : self::ADMIN).'/quizzes?'.$query)->assertOk();
        foreach (['source=shared', 'source=all'] as $source) {
            $list($this->teacher, $source)->assertSeeText('Bản đã xuất bản')->assertDontSeeText('Bản nháp đang sửa')
                ->assertViewHas('quizzes', fn ($quizzes) => (int) $quizzes->firstWhere('id', $quiz)->question_count === 1
                    && $quizzes->firstWhere('id', $quiz)->assessment_type === 'exercise' && $quizzes->firstWhere('id', $quiz)->duration_minutes === null);
            foreach (['keyword='.urlencode('đã xuất bản') => true, 'keyword='.urlencode('đang sửa') => false, 'assessment_type=exercise' => true,
                'assessment_type=practice' => false, 'question_type=single_choice' => true, 'question_type=essay' => false, 'question_type=manual' => false,
                'variants=with' => false, 'variants=without' => true] as $filter => $found) {
                $page = $list($this->teacher, $source.'&'.$filter);
                $this->assertSame($found, $page->viewData('quizzes')->contains('id', $quiz), $source.'&'.$filter);
            }
        }
        // Its own maker sees the draft.
        $list($this->admin, 'source=shared')->assertSeeText('Bản nháp đang sửa')->assertDontSeeText('Bản đã xuất bản');
    }

    /** Theo bộ lọc hiện tại never reaches quizzes the list does not show: under Được chia sẻ với tôi, none are the teacher's. */
    public function test_sharing_by_filter_from_the_shared_with_me_list_touches_none_of_the_teachers_own_quizzes(): void
    {
        $own = $this->quiz($this->teacher, 'Đề riêng của cô Bình');
        $share = fn (string $source) => $this->actingAs($this->teacher)->putJson(self::TEACHER.'/quizzes/share',
            ['scope' => 'filter', 'source' => $source, 'share_scope' => 'all_teachers'], self::AJAX)->assertOk();
        $count = fn (string $source): int => $this->actingAs($this->teacher)
            ->get(self::TEACHER.'/quizzes/share?source='.$source, self::AJAX)->assertOk()->viewData('filterCount');

        $this->assertSame(0, $count('shared'));
        $share('shared')->assertJson(['message' => trans_choice('lf.LF_assessment_share_done_quiz', 0, ['count' => 0])]);
        $this->assertSame(0, (int) DB::table('core_assessment_quizzes')->where('id', $own)->value('is_shared'));

        // Mọi nguồn shows their own rows too: those are the target.
        $this->assertSame(1, $count('all'));
        $share('all')->assertJson(['message' => trans_choice('lf.LF_assessment_share_done_quiz', 1, ['count' => 1])]);
        $this->assertSame(1, (int) DB::table('core_assessment_quizzes')->where('id', $own)->value('is_shared'));
    }

    public function test_an_admin_quiz_is_private_until_shared(): void
    {
        $exam = $this->quiz($this->admin, 'Đề thi thật', 'exam');
        $question = $this->question($this->admin, 'Câu của đề thi');
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/quizzes/'.$exam.'/questions', ['quiz_section_id' => $this->section($exam), 'question_ids' => [$question]], self::AJAX)->assertSuccessful();
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$exam.'/publish')->assertSessionHasNoErrors();

        // New quizzes start as Chỉ mình tôi (D1.1): no teacher reaches a published admin quiz until it is shared.
        $this->actingAs($this->teacher)->get(self::TEACHER.'/quizzes/'.$exam.'/preview')->assertNotFound();

        $this->actingAs($this->admin)->putJson(self::ADMIN.'/quizzes/share', ['scope' => 'filter', 'assessment_type' => 'exam', 'share_scope' => 'all_teachers'], self::AJAX)->assertOk();
        $this->actingAs($this->teacher)->get(self::TEACHER.'/quizzes/'.$exam.'/preview')->assertOk();
        // The list shows the level on the row; the D9.7 reminder line was removed (Owner 2026-12-14).
        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes')->assertOk()
            ->assertSeeText(__('lf.LF_assessment_share_badge_all'))
            ->assertDontSee('ui-asm-share-reminder', false);
    }

    public function test_a_combined_exam_takes_the_three_levels_and_is_given_not_tried(): void
    {
        // A Bài thi tổ hợp shares like a single quiz (ADR-0041 Amendment 1.2): new ones are private, the form sets the level.
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/quizzes', ['title' => 'Bài thi tổ hợp HSA', 'assessment_type' => 'exam', 'quiz_kind' => 'composite',
            'max_attempts' => '1', 'show_result_mode' => 'after_grading'], self::AJAX)->assertCreated();
        $exam = (int) DB::table('core_assessment_quizzes')->max('id');
        // A real publish: one fixed stage holding a published exam.
        $part = $this->quiz($this->admin, 'Phần Đọc', 'exam');
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/quizzes/'.$part.'/questions', ['quiz_section_id' => $this->section($part),
            'question_ids' => [$this->question($this->admin, 'Câu của phần Đọc')]], self::AJAX)->assertSuccessful();
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$part.'/publish')->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/quizzes/'.$exam.'/stages', ['title' => 'Đọc', 'duration_minutes' => '30', 'stage_type' => 'fixed'], self::AJAX)->assertCreated();
        $stage = (int) DB::table('core_assessment_quiz_stages')->max('id');
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/quizzes/'.$exam.'/stages/'.$stage.'/quizzes', ['quiz_ids' => [$part]], self::AJAX)->assertCreated();
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$exam.'/publish')->assertSessionHasNoErrors();
        $this->assertSame('published', DB::table('core_assessment_quizzes')->where('id', $exam)->value('status'));
        $this->actingAs($this->teacher)->get(self::TEACHER.'/quizzes?source=shared')->assertOk()->assertDontSeeText('Bài thi tổ hợp HSA');

        $this->actingAs($this->admin)->putJson(self::ADMIN.'/quizzes/share', ['scope' => 'selected', 'ids' => [$exam], 'share_scope' => 'teachers',
            'share_user_ids' => [$this->teacher->id]], self::AJAX)->assertOk()->assertJson(['message' => trans_choice('lf.LF_assessment_share_done_quiz', 1, ['count' => 1])]);

        // The chosen teacher finds it under Nguồn and gives it from Giao bài; it is neither tried nor copied from the list.
        $this->actingAs($this->teacher)->get(self::TEACHER.'/quizzes?source=shared')->assertOk()
            ->assertSeeText(['Bài thi tổ hợp HSA', __('lf.LF_assessment_share_badge_with_me')])
            ->assertSee(__('lf.LF_assessment_quiz_shared_composite_tip'), false)
            ->assertDontSee(self::TEACHER.'/quizzes/'.$exam.'/preview', false)
            ->assertDontSee(self::TEACHER.'/quizzes/'.$exam.'/duplicate', false);
        $this->actingAs($this->colleague)->get(self::TEACHER.'/quizzes?source=shared')->assertOk()->assertDontSeeText('Bài thi tổ hợp HSA');

        // At Cả trung tâm every teacher finds it.
        $this->actingAs($this->admin)->putJson(self::ADMIN.'/quizzes/share', ['scope' => 'selected', 'ids' => [$exam], 'share_scope' => 'all_teachers'], self::AJAX)->assertOk();
        $this->actingAs($this->colleague)->get(self::TEACHER.'/quizzes?source=shared')->assertOk()->assertSeeText('Bài thi tổ hợp HSA');
    }

    public function test_a_recipient_copies_the_published_quiz_not_the_draft(): void
    {
        $first = $this->question($this->admin, 'Câu đã xuất bản', true);
        $later = $this->question($this->admin, 'Câu thêm vào nháp', true);
        $quiz = $this->quiz($this->admin, 'Đề chung');
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/quizzes/'.$quiz.'/questions', ['quiz_section_id' => $this->section($quiz), 'question_ids' => [$first]], self::AJAX)->assertSuccessful();
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$quiz.'/publish')->assertSessionHasNoErrors();
        $this->share($this->admin, 'quizzes', $quiz, 'all_teachers');
        // The admin goes on editing the draft without publishing again.
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/quizzes/'.$quiz.'/questions', ['quiz_section_id' => $this->section($quiz), 'question_ids' => [$later]], self::AJAX)->assertSuccessful();
        $copied = fn () => DB::table('core_assessment_quiz_questions')->where('quiz_id', DB::table('core_assessment_quizzes')->max('id'))->pluck('question_id')->map(fn ($id) => (int) $id)->all();

        // A recipient copies what they try and give: the published version (ADR-0041 D9.3).
        $this->actingAs($this->teacher)->postJson(self::TEACHER.'/quizzes/'.$quiz.'/duplicate', ['content' => 'with_questions'], self::AJAX)->assertCreated();
        $this->assertSame([$first], $copied());
        $this->assertSame(1, DB::table('core_assessment_quiz_sections')->where('quiz_id', DB::table('core_assessment_quizzes')->max('id'))->count());
        // The author copies the draft.
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/quizzes/'.$quiz.'/duplicate', ['content' => 'with_questions'], self::AJAX)->assertCreated();
        $this->assertSame([$first, $later], $copied());
    }

    public function test_a_question_copy_drops_a_rubric_the_copier_may_not_use(): void
    {
        $this->actingAs($this->teacher)->postJson(self::TEACHER.'/rubrics', ['title' => 'Tiêu chí riêng', 'status' => 'active', 'items' => [['title' => 'Ý', 'max_points' => '5']]], self::AJAX)->assertCreated();
        $rubric = (int) DB::table('core_assessment_rubrics')->max('id');
        $this->actingAs($this->teacher)->postJson(self::TEACHER.'/questions', ['question_type' => 'essay', 'prompt' => 'Viết đoạn văn', 'status' => 'published',
            'default_points' => '5', 'rubric_id' => $rubric], self::AJAX)->assertCreated();
        $essay = (int) DB::table('core_assessment_questions')->max('id');
        $this->assertSame($rubric, (int) DB::table('core_assessment_questions')->where('id', $essay)->value('rubric_id'));
        $this->share($this->teacher, 'questions', $essay, 'all_teachers');
        $copyRubric = fn () => DB::table('core_assessment_questions')->orderByDesc('id')->value('rubric_id');

        // The question is shared, the rubric is not: the colleague's copy has no rubric.
        $this->actingAs($this->colleague)->postJson(self::TEACHER.'/questions/'.$essay.'/copy', [], self::AJAX)->assertCreated();
        $this->assertNull($copyRubric());
        // Once the rubric is shared too, it comes along.
        $this->share($this->teacher, 'rubrics', $rubric, 'all_teachers');
        $this->actingAs($this->colleague)->postJson(self::TEACHER.'/questions/'.$essay.'/copy', [], self::AJAX)->assertCreated();
        $this->assertSame($rubric, (int) $copyRubric());
    }

    public function test_rubrics_take_the_three_levels(): void
    {
        $other = $this->createUser($this->customerId, 'teacher', 'Cô Dung');
        $items = [['title' => 'Nội dung', 'max_points' => '5']];
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/rubrics', ['title' => 'Tiêu chí riêng của quản trị', 'status' => 'active', 'items' => $items], self::AJAX)->assertCreated();
        $this->actingAs($this->teacher)->postJson(self::TEACHER.'/rubrics', ['title' => 'Tiêu chí của cô Bình', 'status' => 'active', 'items' => $items], self::AJAX)->assertCreated();
        $rubric = (int) DB::table('core_assessment_rubrics')->max('id');
        $this->share($this->teacher, 'rubrics', $rubric, 'teachers', [$this->colleague->id]);

        // An admin's rubric is private now too; the chosen teacher views and picks Cô Bình's, never edits it.
        $this->actingAs($this->colleague)->get(self::TEACHER.'/rubrics')->assertOk()
            ->assertSeeText(['Tiêu chí của cô Bình', __('lf.LF_assessment_share_badge_with_me')])->assertDontSeeText('Tiêu chí riêng của quản trị');
        $this->actingAs($this->colleague)->get(self::TEACHER.'/rubrics/'.$rubric, self::AJAX)->assertOk();
        $this->actingAs($this->colleague)->get(self::TEACHER.'/rubrics/'.$rubric.'/edit', self::AJAX)->assertNotFound();
        $this->actingAs($this->colleague)->get(self::TEACHER.'/questions/create', self::AJAX)->assertOk()->assertSee('Tiêu chí của cô Bình');
        $this->actingAs($other)->get(self::TEACHER.'/rubrics')->assertOk()->assertDontSeeText('Tiêu chí của cô Bình');
        $this->actingAs($other)->get(self::TEACHER.'/rubrics/'.$rubric, self::AJAX)->assertNotFound();
        $this->actingAs($this->teacher)->get(self::TEACHER.'/rubrics?source=mine')->assertOk()
            ->assertSeeText(trans_choice('lf.LF_assessment_share_badge_people', 1, ['count' => 1]));
        $this->actingAs($this->admin)->get(self::ADMIN.'/rubrics?source=shared')->assertOk()
            ->assertSeeText('Tiêu chí của cô Bình')->assertDontSeeText('Tiêu chí riêng của quản trị');

        // Cả trung tâm from the list reaches every teacher and keeps no chosen rows.
        $this->actingAs($this->teacher)->putJson(self::TEACHER.'/rubrics/share', ['scope' => 'selected', 'ids' => [$rubric], 'share_scope' => 'all_teachers'], self::AJAX)
            ->assertOk()->assertJson(['message' => trans_choice('lf.LF_assessment_share_done_rubric', 1, ['count' => 1])]);
        $this->assertSame(0, DB::table('core_assessment_shares')->count());
        $this->actingAs($other)->get(self::TEACHER.'/rubrics/'.$rubric, self::AJAX)->assertOk();
        // Deleting the rubric takes its rows with it.
        $this->share($this->teacher, 'rubrics', $rubric, 'teachers', [$other->id]);
        $this->assertSame([0, 1], [(int) DB::table('core_assessment_rubrics')->where('id', $rubric)->value('is_shared'), DB::table('core_assessment_shares')->count()]);
        $this->actingAs($this->teacher)->deleteJson(self::TEACHER.'/rubrics', ['ids' => [$rubric]], self::AJAX)->assertOk();
        $this->assertSame(0, DB::table('core_assessment_shares')->count());
    }

    private function questionPayload(string $prompt, array $extra = []): array
    {
        return $extra + ['question_type' => 'single_choice', 'prompt' => $prompt, 'status' => 'published', 'default_points' => '1',
            'options' => [['text' => 'Sai', 'correct' => 0], ['text' => 'Đúng', 'correct' => 1]]];
    }

    private function question(User $author, string $prompt, bool $shared = false): int
    {
        $base = $author->role === 'customer_admin' ? self::ADMIN : self::TEACHER;
        $this->actingAs($author)->postJson($base.'/questions', $this->questionPayload($prompt), self::AJAX)->assertCreated();
        $id = (int) DB::table('core_assessment_questions')->max('id');
        if ($shared) {
            $this->share($author, 'questions', $id, 'all_teachers');
        }

        return $id;
    }

    /** @return array{passage: int, child: int} a published passage with one ready child question */
    private function passage(User $author, string $title, bool $shared = false): array
    {
        $base = $author->role === 'customer_admin' ? self::ADMIN : self::TEACHER;
        $this->actingAs($author)->postJson($base.'/passages', ['title' => $title, 'content' => 'Nội dung '.$title, 'status' => 'published'], self::AJAX)->assertCreated();
        $passage = (int) DB::table('core_assessment_passages')->max('id');
        if ($shared) {
            $this->share($author, 'passages', $passage, 'all_teachers');
        }
        $this->actingAs($author)->postJson($base.'/questions', $this->questionPayload('Câu con của '.$title, ['passage_id' => $passage]), self::AJAX)->assertCreated();

        return ['passage' => $passage, 'child' => (int) DB::table('core_assessment_questions')->max('id')];
    }

    /**
     * Chia sẻ from the list (ADR-0041 Amendment 1.3): the one place a level is set.
     *
     * @param  list<int>  $people
     */
    private function share(User $user, string $resource, int $id, string $scope, array $people = [])
    {
        $base = $user->role === 'customer_admin' ? self::ADMIN : self::TEACHER;

        return $this->actingAs($user)->putJson($base.'/'.$resource.'/share', ['scope' => 'selected', 'ids' => [$id], 'share_scope' => $scope]
            + ($people === [] ? [] : ['share_user_ids' => $people]), self::AJAX)->assertOk();
    }

    private function quiz(User $author, string $title, string $type = 'practice'): int
    {
        $base = $author->role === 'customer_admin' ? self::ADMIN : self::TEACHER;
        $this->actingAs($author)->postJson($base.'/quizzes', ['title' => $title, 'assessment_type' => $type, 'duration_minutes' => $type === 'exam' ? '60' : '',
            'max_attempts' => $type === 'exam' ? '1' : '', 'pass_score_percentage' => '', 'show_result_mode' => 'immediately'], self::AJAX)->assertCreated();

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
