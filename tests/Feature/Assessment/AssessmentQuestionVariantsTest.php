<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use App\Services\Assessment\AssessmentAttemptService;
use App\Services\Assessment\AssessmentPaperOrder;
use App\Services\Assessment\AssessmentPassageVariantService;
use App\Services\Assessment\AssessmentQuestionImportService;
use App\Services\Assessment\AssessmentQuestionService;
use App\Services\Assessment\AssessmentQuizPublishService;
use App\Services\Assessment\AssessmentStatisticsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Câu tương đương (ADR-0042): a group of equivalent questions in the bank, frozen with a practice or exercise version,
 * one question of each group on each attempt's paper (those not met first), the originals for an exam; the same for
 * equivalent passages.
 */
class AssessmentQuestionVariantsTest extends TestCase
{
    use RefreshDatabase;

    private const SITE = 'https://tenant-a.localhost';

    private const ADMIN = 'https://tenant-a.localhost/admin/assessments';

    private const TEACHER = 'https://tenant-a.localhost/teacher/assessments';

    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];

    private int $customerId;

    private User $admin;

    private User $teacher;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'https://localhost', 'app.base_domain' => 'localhost', 'app.tenant_scheme' => 'https', 'media.disk' => 'media_local']);
        Storage::fake('media_local');

        $this->customerId = $this->createTenant('tenant-a');
        $this->admin = $this->createUser($this->customerId, 'customer_admin', 'Quản trị An');
        $this->teacher = $this->createUser($this->customerId, 'teacher', 'Cô Bình');
        $this->student = $this->createUser($this->customerId, 'student', 'Học viên Lan');
    }

    public function test_the_bank_makes_attaches_detaches_and_deletes_a_group(): void
    {
        $original = $this->question($this->admin, 'Gốc 2 + 3');
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/questions/'.$original.'/variants', [], self::AJAX)->assertCreated()
            ->assertJson(['redirect' => self::ADMIN.'/questions?variant_of='.$original]);
        $variant = (int) DB::table('core_assessment_questions')->max('id');
        $row = DB::table('core_assessment_questions')->find($variant);
        $this->assertSame([$original, 'draft', 'single_choice'], [(int) $row->variant_of_id, $row->status, $row->question_type]);
        $this->assertSame(2, DB::table('core_assessment_question_options')->where('question_id', $variant)->count());
        DB::table('core_assessment_question_contents')->where('question_id', $variant)->update(['prompt' => 'Câu '.$variant.' Tương đương 4 + 5']);

        // The list shows the original with its count; its group shows both.
        $this->actingAs($this->admin)->get(self::ADMIN.'/questions')->assertOk()
            ->assertSeeText('Gốc 2 + 3')->assertDontSeeText('Tương đương 4 + 5')
            ->assertSeeText(trans_choice('lf.LF_assessment_variant_count', 1, ['count' => 1]));
        $this->actingAs($this->admin)->get(self::ADMIN.'/questions?variant_of='.$original)->assertOk()
            ->assertSee('data-variant-group="'.$original.'"', false)
            ->assertSeeText(['Gốc 2 + 3', 'Tương đương 4 + 5'])->assertSee(self::ADMIN.'/questions/'.$variant.'/detach', false);
        $this->actingAs($this->admin)->get(self::ADMIN.'/questions?variant_of='.$variant)->assertNotFound();

        // One level, one type.
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/questions/'.$variant.'/variants', [], self::AJAX)->assertNotFound();
        $this->actingAs($this->admin)->putJson(self::ADMIN.'/questions/'.$variant, $this->payload('Đổi dạng', ['question_type' => 'multiple_choice']), self::AJAX)
            ->assertStatus(422)->assertJsonValidationErrors('question_type');
        $this->actingAs($this->admin)->putJson(self::ADMIN.'/questions/'.$original, $this->payload('Đổi dạng', ['question_type' => 'multiple_choice']), self::AJAX)
            ->assertStatus(422)->assertJsonValidationErrors('question_type');
        $this->actingAs($this->admin)->get(self::ADMIN.'/questions/'.$variant.'/edit', self::AJAX)->assertOk()
            ->assertSeeText(__('lf.LF_assessment_variant_of', ['id' => $original]))
            ->assertDontSee('<option value="multiple_choice"', false);

        // Gắn câu có sẵn: a lone question of the same type, not one of another type, in a group or in a quiz draft.
        $loose = $this->question($this->admin, 'Câu lẻ cùng dạng', shared: true);
        $essay = $this->question($this->admin, 'Câu tự luận', type: 'essay');
        $inQuiz = $this->question($this->admin, 'Câu trong đề');
        $quiz = $this->quiz('Đề nháp');
        $this->add($quiz, [$inQuiz]);
        $this->actingAs($this->admin)->get(self::ADMIN.'/questions/'.$original.'/variants/attach', self::AJAX)->assertOk()
            ->assertSee('value="'.$loose.'"', false)->assertDontSee('value="'.$essay.'"', false)->assertDontSee('value="'.$inQuiz.'"', false);
        foreach ([[$essay, 'type'], [$inQuiz, 'in_quiz'], [$variant, 'grouped']] as [$id, $problem]) {
            $this->actingAs($this->admin)->postJson(self::ADMIN.'/questions/'.$original.'/variants/attach', ['ids' => [$id]], self::AJAX)
                ->assertStatus(422)->assertJsonValidationErrors(['ids' => __('lf.LF_assessment_variant_error_attach_'.$problem, ['id' => $id])]);
        }
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/questions/'.$original.'/variants/attach', ['ids' => [$loose]], self::AJAX)->assertOk();
        // Its own sharing goes: the group follows the original.
        $this->assertSame([$original, 0], [(int) DB::table('core_assessment_questions')->where('id', $loose)->value('variant_of_id'),
            (int) DB::table('core_assessment_questions')->where('id', $loose)->value('is_shared')]);
        $this->assertSame(0, DB::table('core_assessment_shares')->where('question_id', $loose)->count());

        // Tách khỏi nhóm.
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/questions/'.$loose.'/detach', [], self::AJAX)->assertOk();
        $this->assertNull(DB::table('core_assessment_questions')->where('id', $loose)->value('variant_of_id'));
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/questions/'.$loose.'/detach', [], self::AJAX)->assertNotFound();

        // At most 20 a group.
        for ($i = 2; $i <= 19; $i++) {
            $this->actingAs($this->admin)->postJson(self::ADMIN.'/questions/'.$original.'/variants', [], self::AJAX)->assertCreated();
        }
        $this->assertSame(19, app(AssessmentQuestionService::class)->variantCount($this->customerId, $original));
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/questions/'.$original.'/variants', [], self::AJAX)
            ->assertStatus(422)->assertJsonValidationErrors(['variant' => __('lf.LF_assessment_variant_error_full', ['max' => 20])]);

        // Nhân bản of an equivalent is a lone question; deleting the original deletes the group, equivalents first.
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/questions/'.$variant.'/copy', [], self::AJAX)->assertCreated();
        $this->assertNull(DB::table('core_assessment_questions')->where('id', DB::table('core_assessment_questions')->max('id'))->value('variant_of_id'));
        $this->actingAs($this->admin)->deleteJson(self::ADMIN.'/questions', ['ids' => [$original]], self::AJAX)->assertOk();
        $this->assertSame(0, DB::table('core_assessment_questions')->where('id', $original)->orWhere('variant_of_id', $original)->count());
    }

    public function test_the_group_follows_its_original_for_teachers(): void
    {
        $shared = $this->question($this->admin, 'Câu chung', shared: true);
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/questions/'.$shared.'/variants', [], self::AJAX)->assertCreated();
        $variant = (int) DB::table('core_assessment_questions')->max('id');

        // The teacher uses the group but changes none of it.
        $this->actingAs($this->teacher)->get(self::TEACHER.'/questions?variant_of='.$shared)->assertOk()
            ->assertDontSeeText(__('lf.LF_assessment_variant_create'));
        $this->actingAs($this->teacher)->postJson(self::TEACHER.'/questions/'.$shared.'/variants', [], self::AJAX)->assertNotFound();
        $this->actingAs($this->teacher)->postJson(self::TEACHER.'/questions/'.$variant.'/detach', [], self::AJAX)->assertNotFound();
        $this->actingAs($this->teacher)->putJson(self::TEACHER.'/questions/'.$variant, $this->payload('Sửa trộm'), self::AJAX)->assertNotFound();
        // An equivalent is never shared nor picked on its own.
        $this->actingAs($this->admin)->putJson(self::ADMIN.'/questions/share', ['scope' => 'selected', 'share_scope' => 'all_teachers', 'ids' => [$variant]], self::AJAX)
            ->assertOk()->assertJson(['message' => trans_choice('lf.LF_assessment_share_done_question', 0, ['count' => 0])]);
        $quiz = $this->quiz('Đề của cô Bình', $this->teacher);
        $this->actingAs($this->teacher)->postJson(self::TEACHER.'/quizzes/'.$quiz.'/questions',
            ['quiz_section_id' => $this->section($quiz), 'question_ids' => [$variant]], self::AJAX)->assertNotFound();

        // The teacher's own original: the group is theirs to change.
        $own = $this->question($this->teacher, 'Câu của cô Bình');
        $this->actingAs($this->teacher)->postJson(self::TEACHER.'/questions/'.$own.'/variants', [], self::AJAX)->assertCreated();
        $ownVariant = (int) DB::table('core_assessment_questions')->max('id');
        $this->actingAs($this->teacher)->get(self::TEACHER.'/questions/'.$ownVariant.'/edit', self::AJAX)->assertOk()
            ->assertSee('name="_method" value="PUT"', false);
    }

    public function test_a_practice_version_freezes_the_group_and_each_attempt_takes_one_per_position(): void
    {
        $first = $this->question($this->admin, 'Vị trí 1 gốc');
        $equivalents = [$this->equivalent($first, 'Vị trí 1 bản A'), $this->equivalent($first, 'Vị trí 1 bản B')];
        $this->equivalent($first, 'Vị trí 1 nháp', publish: false);
        $second = $this->question($this->admin, 'Vị trí 2 không nhóm');
        $quiz = $this->quiz('Luyện tập');
        $this->add($quiz, [$first, $second]);
        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/'.$quiz.'?tab=questions')->assertOk()
            ->assertSeeText(__('lf.LF_assessment_variant_quiz_note', ['count' => 1, 'total' => 2]));
        // The question list folds the filters that do not fit on one row.
        $this->actingAs($this->admin)->get(self::ADMIN.'/questions')->assertOk()
            ->assertSee('mk-tablebar mk-tablebar--filters mk-tablebar--fold', false)->assertSee('data-ui-filter-more', false);
        // The question list filters on it: originals with a group, lone questions without one.
        $this->actingAs($this->admin)->get(self::ADMIN.'/questions?variants=with')->assertOk()->assertSeeText('Vị trí 1 gốc')->assertDontSeeText('Vị trí 2 không nhóm');
        $this->actingAs($this->admin)->get(self::ADMIN.'/questions?variants=without')->assertOk()->assertSeeText('Vị trí 2 không nhóm')->assertDontSeeText('Vị trí 1');
        // The list says so too; a quiz without equivalents says nothing.
        $plain = $this->quiz('Không nhóm');
        $this->add($plain, [$second]);
        $list = $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes')->assertOk()->assertSeeText('Không nhóm')
            ->assertSeeText(__('lf.LF_assessment_variant_quiz_list', ['count' => 1, 'total' => 2]))->getContent();
        $this->assertSame(1, substr_count($list, 'vị trí có câu tương đương'));
        $url = fn (int $id) => self::ADMIN.'/quizzes/'.$id.'"';
        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes?variants=with')->assertOk()->assertSee($url($quiz), false)->assertDontSee($url($plain), false);
        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes?variants=without')->assertOk()->assertSee($url($plain), false)->assertDontSee($url($quiz), false);
        // D5.3: the Publish tab says, position by position, what publishing now keeps and leaves out and why.
        $this->assertSame([['positions' => [1], 'passage' => null, 'kept' => 2, 'skipped' => ['not_ready' => 1]]],
            app(AssessmentQuizPublishService::class)->variantReport($this->customerId, DB::table('core_assessment_quizzes')->where('id', $quiz)->first()));
        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/'.$quiz.'?tab=publish')->assertOk()
            ->assertSee('data-variant-report-line="1"', false)
            ->assertSeeText(__('lf.LF_assessment_variant_report_kept', ['count' => 2]))
            ->assertSeeText(__('lf.LF_assessment_variant_report_skipped', ['reasons' => __('lf.LF_assessment_variant_skip_not_ready', ['count' => 1])]));
        $this->publish($quiz);

        // Two positions; the ready equivalents after them, with the position and its points; the draft stays out.
        $version = DB::table('core_assessment_quiz_versions')->where('quiz_id', $quiz)->sole();
        $this->assertSame([2, '2.00'], [(int) $version->question_count, number_format((float) $version->total_points, 2, '.', '')]);
        $rows = DB::table('core_assessment_quiz_version_questions')->where('quiz_version_id', $version->id)->orderBy('sort_order')->get();
        $this->assertSame([[$first, 1, 1], [$second, 2, null], [$equivalents[0], 3, 1], [$equivalents[1], 4, 1]],
            $rows->map(fn ($row) => [(int) $row->question_id, (int) $row->sort_order, $row->variant_slot === null ? null : (int) $row->variant_slot])->all());
        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/'.$quiz.'?tab=publish')->assertOk()
            ->assertSeeText(__('lf.LF_assessment_variant_publish_note', ['count' => 2]));

        // Three attempts meet the three questions of position 1, one each; position 2 is always its question.
        $registration = $this->register($quiz);
        $met = [];
        for ($i = 0; $i < 3; $i++) {
            $attempt = $this->start($registration);
            $paper = $this->paper($attempt);
            $this->assertCount(2, $paper);
            $this->assertSame($second, (int) $paper->last()->question_id);
            $met[] = (int) $paper->first()->question_id;
            if ($i === 0) {
                // Only the paper's questions: another of the group is refused; the page shows its own.
                $other = $rows->first(fn ($row) => (int) $row->variant_slot === 1 && (int) $row->id !== (int) $paper->first()->id);
                $this->actingAs($this->student)->postJson(self::SITE.'/assessments/attempts/'.$attempt.'/answers', ['question' => $other->id, 'option_keys' => [2]])->assertNotFound();
                $this->actingAs($this->student)->get(self::SITE.'/assessments/attempts/'.$attempt)->assertOk()
                    ->assertSee('Câu '.$paper->first()->question_id.' ', false)->assertDontSee('Câu '.$other->question_id.' ', false);
                $this->actingAs($this->student)->get(self::SITE.'/assessments')->assertOk()->assertSeeText(__('lf.LF_assessment_variant_learner_note'));
            }
            $this->actingAs($this->student)->post(self::SITE.'/assessments/attempts/'.$attempt.'/submit', ['answers' => $paper->mapWithKeys(fn ($question) => [
                $question->id => ['present' => '1', 'option_keys' => ['2']]])->all()])->assertRedirect();
            $this->assertSame('2.00', number_format((float) DB::table('core_assessment_attempts')->where('id', $attempt)->value('max_score'), 2, '.', ''));
            DB::table('core_assessment_attempts')->where('id', $attempt)->update(['started_at' => now()->subMinutes(10 - $i)]);
        }
        $this->assertEqualsCanonicalizing([$first, ...$equivalents], $met);
        // All met: the one met longest ago comes back.
        $fourth = $this->start($registration);
        $this->assertSame($met[0], (int) $this->paper($fourth)->first()->question_id);
        $this->assertSame($this->paper($fourth)->pluck('id')->all(), $this->paper($fourth)->pluck('id')->all());

        // Thống kê (official attempts: one a learner): by position, and only the questions met, an equivalent labelled.
        $stats = app(AssessmentStatisticsService::class)->forQuiz($this->customerId, $this->admin, $quiz);
        $this->assertSame([[1, 3, 1, 100.0]], array_map(fn ($p) => [$p['position'], $p['candidates'], $p['seen'], $p['rate']], $stats['variants']['positions']));
        // D7.5: opening the position shows its three questions, the original first, each on the attempts that showed it.
        $each = $stats['variants']['positions'][0]['questions'];
        $this->assertSame([true, false, false], array_column($each, 'original'));
        $this->assertStringEndsWith('Vị trí 1 gốc', $each[0]['prompt']);
        $this->assertSame(1, array_sum(array_column($each, 'seen')));
        $listed = $stats['questions']->pluck('variant_of_position', 'question_id');
        $this->assertCount(2, $listed);
        $this->assertSame(in_array($met[0], $equivalents, true) ? 1 : null, $listed[$met[0]]);
        $this->assertNull($listed[$second]);
        $this->actingAs($this->admin)->get(self::ADMIN.'/results/statistics?quiz_id='.$quiz)->assertOk()
            ->assertSee('data-statistics-variants', false)->assertSee('data-variant-position="1"', false)
            ->assertSee('data-variant-position-questions', false)->assertSeeText('Vị trí 1 bản B');

        // Xem thử takes a set each opening, with Đổi bộ câu.
        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/'.$quiz.'/preview')->assertOk()
            ->assertSee('data-preview-variants', false);
    }

    /** ADR-0042 D3.4: an equivalent passage made by an admin is still the original author's to change, its questions too. */
    public function test_the_author_of_a_passage_edits_the_questions_of_its_equivalents(): void
    {
        ['passage' => $original] = $this->passage('Gốc của giáo viên', 1);
        ['passage' => $equivalent, 'children' => [$child]] = $this->passage('Tương đương của quản trị', 1);
        DB::table('core_assessment_passages')->where('id', $original)->update(['created_by' => $this->teacher->id]);
        $edit = fn () => $this->actingAs($this->teacher)->get(self::TEACHER.'/questions/'.$child.'/edit', self::AJAX);
        $edit()->assertNotFound();
        DB::table('core_assessment_passages')->where('id', $equivalent)->update(['variant_of_id' => $original]);

        $edit()->assertOk()->assertSee('name="_method" value="PUT"', false);
        $this->actingAs($this->teacher)->get(self::TEACHER.'/questions?keyword='.urlencode('Tương đương của quản trị'))->assertOk()
            ->assertViewHas('questions', fn ($questions) => $questions->firstWhere('id', $child)?->can_edit === true);
        $this->actingAs($this->teacher)->putJson(self::TEACHER.'/questions/'.$child, $this->payload('Đã sửa'), self::AJAX)->assertSuccessful();
    }

    /** Xuất Excel holds what the list shows (guide 6.5), the Câu tương đương filter included. */
    public function test_the_export_follows_the_equivalents_filter(): void
    {
        $original = $this->question($this->admin, 'Có nhóm');
        $this->equivalent($original, 'Bản tương đương');
        $alone = $this->question($this->admin, 'Không nhóm');
        $this->passage('Ngữ liệu', 1);
        $rows = fn (?string $variants) => collect(app(AssessmentQuestionImportService::class)->exportRows($this->customerId, $this->admin,
            ['keyword' => '', 'category_id' => null, 'question_type' => null, 'status' => null, 'variants' => $variants]))->flatten()->implode("\n");
        $this->assertStringContainsString('Có nhóm', $rows('with'));
        $this->assertStringNotContainsString('Không nhóm', $rows('with'));
        $this->assertStringContainsString('Không nhóm', $rows('without'));
        $this->assertStringNotContainsString('Có nhóm', $rows('without'));
        $this->assertStringNotContainsString('Câu con', $rows('without'));
        $this->assertStringContainsString('Câu con', $rows(null));

        // The request passes it on.
        $size = fn (string $query) => strlen($this->actingAs($this->admin)->get(self::ADMIN.'/questions/export'.$query)->assertOk()->getContent());
        $this->assertGreaterThan($size('?variants=with'), $size(''));
    }

    /** Equivalents are frozen after every position, so a section met only through them must not fall behind the others. */
    public function test_sections_keep_their_order_when_the_first_is_met_only_through_equivalents(): void
    {
        $first = $this->question($this->admin, 'Phần 1 gốc');
        $equivalent = $this->equivalent($first, 'Phần 1 tương đương');
        [$second, $third] = [$this->question($this->admin, 'Phần 2 câu A'), $this->question($this->admin, 'Phần 2 câu B')];
        $quiz = $this->quiz('Hai phần');
        $this->add($quiz, [$first]);
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/quizzes/'.$quiz.'/sections', ['title' => 'Phần hai'], self::AJAX)->assertSuccessful();
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/quizzes/'.$quiz.'/questions', [
            'quiz_section_id' => (int) DB::table('core_assessment_quiz_sections')->where('quiz_id', $quiz)->max('id'),
            'question_ids' => [$second, $third]], self::AJAX)->assertSuccessful();
        $this->publish($quiz);

        // Two attempts meet both questions of position 1; either way Phần 1 comes first and the numbers follow.
        $registration = $this->register($quiz);
        $met = [];
        for ($i = 0; $i < 2; $i++) {
            $attempt = $this->start($registration);
            $shown = app(AssessmentAttemptService::class)->paperQuestions($this->customerId, DB::table('core_assessment_attempts')->find($attempt));
            $met[] = (int) $shown[0]->question_id;
            $this->assertSame([$met[$i], $second, $third], $shown->map(fn ($question) => (int) $question->question_id)->all());
            $this->assertSame([1, 2, 3], $shown->pluck('sort_order')->all());
            $this->actingAs($this->student)->post(self::SITE.'/assessments/attempts/'.$attempt.'/submit', ['answers' => []])->assertRedirect();
        }
        $this->assertEqualsCanonicalizing([$first, $equivalent], $met);
    }

    public function test_an_exam_version_and_a_paper_without_order_keep_the_originals(): void
    {
        $first = $this->question($this->admin, 'Đề thi gốc');
        $equivalent = $this->equivalent($first, 'Đề thi bản A');
        $quiz = $this->quiz('Đề thi', overrides: ['assessment_type' => 'exam', 'duration_minutes' => '30']);
        $this->add($quiz, [$first]);
        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/'.$quiz.'?tab=questions')->assertOk()
            ->assertSeeText(__('lf.LF_assessment_variant_quiz_exam'));
        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes')->assertOk()->assertSeeText('Đề thi')
            ->assertDontSeeText(__('lf.LF_assessment_variant_quiz_list', ['count' => 1, 'total' => 1]));
        // An exam never draws from equivalents: the filter leaves it out both ways.
        foreach (['with', 'without'] as $filter) {
            $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes?variants='.$filter)->assertOk()->assertDontSee(self::ADMIN.'/quizzes/'.$quiz.'"', false);
        }
        $this->publish($quiz);
        $version = DB::table('core_assessment_quiz_versions')->where('quiz_id', $quiz)->sole();
        $this->assertSame([[$first, null]], DB::table('core_assessment_quiz_version_questions')->where('quiz_version_id', $version->id)->get()
            ->map(fn ($row) => [(int) $row->question_id, $row->variant_slot])->all());

        // A row set with an equivalent but no paper reads the original only (ADR-0042 D8.4).
        $rows = collect([
            (object) ['id' => 10, 'sort_order' => 1, 'variant_slot' => 1, 'draw_line' => null, 'section_key' => 1, 'passage_id' => null, 'question_type' => 'essay', 'question_snapshot' => '{}'],
            (object) ['id' => 11, 'sort_order' => 2, 'variant_slot' => 1, 'draw_line' => null, 'section_key' => 1, 'passage_id' => null, 'question_type' => 'essay', 'question_snapshot' => '{}'],
        ]);
        $this->assertSame([10], AssessmentPaperOrder::apply($rows, null)->pluck('id')->all());
        $attempt = (object) ['paper_order' => null];
        $this->assertTrue(AssessmentAttemptService::onPaper($attempt, $rows[0]));
        $this->assertFalse(AssessmentAttemptService::onPaper($attempt, $rows[1]));
        $this->assertSame([11], AssessmentPaperOrder::apply($rows, json_encode(['questions' => [11], 'options' => (object) []]))->pluck('id')->all());
        $this->assertSame([1], AssessmentPaperOrder::apply($rows, json_encode(['questions' => [11], 'options' => (object) []]))->pluck('variant_of_position')->all());
        $this->assertNotNull($equivalent);
    }

    public function test_an_equivalent_passage_comes_whole_when_it_matches(): void
    {
        ['passage' => $passage, 'children' => $children] = $this->passage('Bài đọc gốc', 2);
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/passages/'.$passage.'/variants', [], self::AJAX)->assertCreated();
        $matching = (int) DB::table('core_assessment_passages')->max('id');
        $this->assertSame([$passage, 'draft', 2], [(int) DB::table('core_assessment_passages')->where('id', $matching)->value('variant_of_id'),
            DB::table('core_assessment_passages')->where('id', $matching)->value('status'),
            DB::table('core_assessment_questions')->where('passage_id', $matching)->count()]);
        DB::table('core_assessment_passages')->where('id', $matching)->update(['status' => 'published', 'title' => 'Bài đọc khớp']);

        // One that does not match: an essay where the original has a choice question.
        ['passage' => $other] = $this->passage('Bài đọc lệch', 1, ['essay']);
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/passages/'.$passage.'/variants/attach', ['ids' => [$other]], self::AJAX)->assertOk();
        $this->actingAs($this->admin)->get(self::ADMIN.'/passages/'.$passage)->assertOk()
            ->assertSee('data-passage-variant="'.$matching.'"', false)->assertSeeText(['Bài đọc khớp', 'Bài đọc lệch',
                __('lf.LF_assessment_variant_passage_match'), __('lf.LF_assessment_variant_passage_mismatch')]);
        // D2.3: the page says where it does not match.
        $this->actingAs($this->admin)->get(self::ADMIN.'/passages/'.$passage)->assertOk()
            ->assertSeeText(__('lf.LF_assessment_variant_mismatch_count', ['expected' => 2, 'actual' => 1]));
        $this->actingAs($this->admin)->get(self::ADMIN.'/passages/'.$other)->assertOk()->assertSee('data-variant-mismatch', false);
        $this->assertSame(__('lf.LF_assessment_variant_mismatch_type', ['number' => 2, 'actual' => __('lf.LF_assessment_question_type_essay'),
            'expected' => __('lf.LF_assessment_question_type_single_choice')]),
            AssessmentPassageVariantService::mismatch(['single_choice', 'single_choice'], ['single_choice', 'essay']));
        $this->assertNull(AssessmentPassageVariantService::mismatch(['essay'], ['essay']));
        $this->assertSame(__('lf.LF_assessment_variant_mismatch_empty'), AssessmentPassageVariantService::mismatch([], []));
        // The question list tells the two passages' questions apart; they have no equivalents of their own to filter by.
        $this->actingAs($this->admin)->get(self::ADMIN.'/questions')->assertOk()
            ->assertSeeText([__('lf.LF_assessment_variant_in_passage', ['title' => 'Bài đọc khớp']), __('lf.LF_assessment_question_in_passage', ['title' => 'Bài đọc gốc'])]);
        foreach (['with', 'without'] as $filter) {
            $this->actingAs($this->admin)->get(self::ADMIN.'/questions?variants='.$filter)->assertOk()->assertDontSeeText('Bài đọc');
        }
        $this->actingAs($this->admin)->get(self::ADMIN.'/passages')->assertOk()
            ->assertSeeText('Bài đọc gốc')->assertDontSeeText('Bài đọc khớp')
            ->assertSee('mk-tablebar mk-tablebar--filters mk-tablebar--fold', false)->assertSee('data-ui-filter-more', false);
        // The passage list filters on it too, and the bulk share by filter follows the same rows.
        $this->passage('Bài đọc lẻ', 1);
        $this->actingAs($this->admin)->get(self::ADMIN.'/passages?variants=with')->assertOk()
            ->assertSeeText('Bài đọc gốc')->assertDontSeeText('Bài đọc lẻ')->assertDontSeeText('Bài đọc khớp');
        $this->actingAs($this->admin)->get(self::ADMIN.'/passages?variants=without')->assertOk()
            ->assertSeeText('Bài đọc lẻ')->assertDontSeeText('Bài đọc gốc')->assertDontSeeText('Bài đọc khớp');
        $this->actingAs($this->admin)->get(self::ADMIN.'/passages/share?variants=with', self::AJAX)->assertOk()->assertViewHas('filterCount', 1);

        $quiz = $this->quiz('Đọc hiểu');
        $this->add($quiz, [], [$passage]);
        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes')->assertOk()
            ->assertSeeText(__('lf.LF_assessment_variant_quiz_list', ['count' => 2, 'total' => 2]));
        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes?variants=with')->assertOk()->assertSee(self::ADMIN.'/quizzes/'.$quiz.'"', false);
        $this->assertSame([['positions' => [1, 2], 'passage' => 'Bài đọc gốc', 'kept' => 1, 'skipped' => ['mismatch' => 1]]],
            app(AssessmentQuizPublishService::class)->variantReport($this->customerId, DB::table('core_assessment_quizzes')->where('id', $quiz)->first()));
        $this->publish($quiz);
        $version = DB::table('core_assessment_quiz_versions')->where('quiz_id', $quiz)->sole();
        $rows = DB::table('core_assessment_quiz_version_questions')->where('quiz_version_id', $version->id)->orderBy('sort_order')->get();
        $copies = DB::table('core_assessment_questions')->where('passage_id', $matching)->orderBy('passage_sort_order')->pluck('id')->map(fn ($id) => (int) $id)->all();
        $this->assertSame([[...$children, ...$copies], [1, 2, 1, 2]],
            [$rows->pluck('question_id')->map(fn ($id) => (int) $id)->all(), $rows->pluck('variant_slot')->map(fn ($slot) => (int) $slot)->all()]);
        $this->assertSame(2, (int) $version->question_count);

        // Each attempt takes one passage with both its questions.
        $registration = $this->register($quiz);
        $papers = [];
        for ($i = 0; $i < 2; $i++) {
            $paper = $this->paper($this->start($registration));
            $papers[] = $paper->pluck('passage_id')->unique()->map(fn ($id) => (int) $id)->all();
            $this->assertCount(2, $paper);
            $this->actingAs($this->student)->post(self::SITE.'/assessments/attempts/'.$paper->first()->attempt_id.'/submit', ['answers' => []])->assertRedirect();
        }
        $this->assertEqualsCanonicalizing([[$passage], [$matching]], $papers);
    }

    /** @return array{passage: int, children: list<int>} */
    private function passage(string $title, int $count, array $types = []): array
    {
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/passages', ['title' => $title, 'content' => 'Nội dung '.$title, 'status' => 'published'], self::AJAX)->assertCreated();
        $passage = (int) DB::table('core_assessment_passages')->max('id');
        $children = [];
        for ($i = 0; $i < $count; $i++) {
            $type = $types[$i] ?? 'single_choice';
            $this->actingAs($this->admin)->postJson(self::ADMIN.'/questions', $this->payload('Câu con '.$i.' của '.$title, ['passage_id' => $passage, 'question_type' => $type]), self::AJAX)->assertCreated();
            $children[] = (int) DB::table('core_assessment_questions')->max('id');
        }

        return ['passage' => $passage, 'children' => $children];
    }

    private function equivalent(int $original, string $prompt, bool $publish = true): int
    {
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/questions/'.$original.'/variants', [], self::AJAX)->assertCreated();
        $id = (int) DB::table('core_assessment_questions')->max('id');
        DB::table('core_assessment_question_contents')->where('question_id', $id)->update(['prompt' => 'Câu '.$id.' '.$prompt]);
        if ($publish) {
            DB::table('core_assessment_questions')->where('id', $id)->update(['status' => 'published']);
        }

        return $id;
    }

    /** A published question whose prompt starts "Câu <id> …"; a choice question has its second choice right. */
    private function question(User $author, string $prompt, bool $shared = false, string $type = 'single_choice'): int
    {
        $base = $author->role === 'customer_admin' ? self::ADMIN : self::TEACHER;
        $this->actingAs($author)->postJson($base.'/questions', $this->payload($prompt, ['question_type' => $type]), self::AJAX)->assertCreated();
        $id = (int) DB::table('core_assessment_questions')->max('id');
        DB::table('core_assessment_question_contents')->where('question_id', $id)->update(['prompt' => 'Câu '.$id.' '.$prompt]);
        if ($shared) {
            $this->actingAs($author)->putJson($base.'/questions/share', ['scope' => 'selected', 'share_scope' => 'all_teachers', 'ids' => [$id]], self::AJAX)->assertOk();
        }

        return $id;
    }

    /** @return array<string, mixed> */
    private function payload(string $prompt, array $overrides = []): array
    {
        $type = $overrides['question_type'] ?? 'single_choice';

        return $overrides + ['question_type' => $type, 'prompt' => $prompt, 'status' => 'published', 'default_points' => '1',
            'options' => $type === 'essay' ? [] : [['text' => 'Sai', 'correct' => 0], ['text' => 'Đúng', 'correct' => 1]]];
    }

    private function quiz(string $title, ?User $author = null, array $overrides = []): int
    {
        $author ??= $this->admin;
        $base = $author->role === 'customer_admin' ? self::ADMIN : self::TEACHER;
        $this->actingAs($author)->postJson($base.'/quizzes', $overrides + ['title' => $title, 'assessment_type' => 'practice', 'duration_minutes' => '',
            'max_attempts' => '', 'pass_score_percentage' => '', 'show_result_mode' => 'immediately'], self::AJAX)->assertCreated();

        return (int) DB::table('core_assessment_quizzes')->max('id');
    }

    private function section(int $quizId): int
    {
        return (int) DB::table('core_assessment_quiz_sections')->where('quiz_id', $quizId)->orderBy('sort_order')->value('id');
    }

    private function add(int $quizId, array $questionIds, array $passageIds = []): void
    {
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/quizzes/'.$quizId.'/questions',
            ['quiz_section_id' => $this->section($quizId), 'question_ids' => $questionIds, 'passage_ids' => $passageIds], self::AJAX)->assertSuccessful();
    }

    private function publish(int $quizId): void
    {
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$quizId.'/publish')->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$quizId.'/registration', ['open' => '1'])->assertSessionHasNoErrors();
    }

    private function register(int $quizId): int
    {
        $this->actingAs($this->student)->post(self::SITE.'/assessments/'.$quizId.'/register')->assertSessionHasNoErrors();

        return (int) DB::table('core_assessment_quiz_registrations')->where('quiz_id', $quizId)->where('status', 'active')->value('id');
    }

    private function start(int $registrationId): int
    {
        $this->actingAs($this->student)->post(self::SITE.'/assessments/registrations/'.$registrationId.'/start')->assertRedirect();

        return (int) DB::table('core_assessment_attempts')->where('quiz_registration_id', $registrationId)->max('id');
    }

    /** The attempt's paper: the version questions its order names, in that order, each with `attempt_id`. */
    private function paper(int $attemptId)
    {
        $attempt = DB::table('core_assessment_attempts')->find($attemptId);
        $ids = json_decode((string) $attempt->paper_order, true)['questions'];
        $rows = DB::table('core_assessment_quiz_version_questions')->whereIn('id', $ids)->get()->keyBy('id');

        return collect($ids)->map(fn ($id) => (object) ((array) $rows[$id] + ['attempt_id' => $attemptId]));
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
