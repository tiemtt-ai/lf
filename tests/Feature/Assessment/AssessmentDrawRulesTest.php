<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use App\Services\Assessment\AssessmentCompositeService;
use App\Services\Assessment\AssessmentDrawRules;
use App\Services\Assessment\AssessmentStatisticsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Bốc câu mỗi lượt (ADR-0039): rule lines on the quiz, the pool frozen by publishing, a set drawn for each attempt
 * (questions not met first), only that set taken, graded and counted.
 */
class AssessmentDrawRulesTest extends TestCase
{
    use RefreshDatabase;

    private const SITE = 'https://tenant-a.localhost';

    private const ADMIN = 'https://tenant-a.localhost/admin/assessments';

    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];

    private int $customerId;

    private User $admin;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'https://localhost', 'app.base_domain' => 'localhost', 'app.tenant_scheme' => 'https', 'media.disk' => 'media_local']);
        Storage::fake('media_local');

        $this->customerId = $this->createTenant('tenant-a');
        $this->admin = $this->createUser($this->customerId, 'customer_admin');
        $this->student = $this->createUser($this->customerId, 'student', 'Học viên Lan');
    }

    public function test_the_rules_are_checked_and_a_set_prefers_questions_not_met(): void
    {
        $lines = AssessmentDrawRules::fromInput([
            ['category_id' => '', 'difficulty' => 'easy', 'skill' => '', 'count' => '3', 'points' => '1'],
            ['category_id' => '7', 'difficulty' => '', 'skill' => 'reading', 'count' => '2', 'points' => '1,5'],
        ]);
        $this->assertSame([
            ['category_id' => null, 'difficulty' => 'easy', 'skill' => null, 'count' => 3, 'points' => '1.00'],
            ['category_id' => 7, 'difficulty' => null, 'skill' => 'reading', 'count' => 2, 'points' => '1.50'],
        ], $lines);
        $this->assertSame([5, 6.0], [AssessmentDrawRules::count($lines), AssessmentDrawRules::points($lines)]);
        $this->assertSame($lines, AssessmentDrawRules::decode(AssessmentDrawRules::encode($lines)));
        $this->assertNull(AssessmentDrawRules::decode(null));
        $this->assertSame([], AssessmentDrawRules::fromInput([]));
        $this->assertNotContains('essay', AssessmentDrawRules::types());
        $this->assertNotContains('speaking', AssessmentDrawRules::types());

        foreach ([
            [['count' => '0', 'points' => '1'], 'draw_rules.0.count'],
            [['count' => '201', 'points' => '1'], 'draw_rules.0.count'],
            [['count' => '2', 'points' => '0'], 'draw_rules.0.points'],
            [['count' => '2', 'points' => '1,255'], 'draw_rules.0.points'],
            [['count' => '2', 'points' => '1', 'difficulty' => 'brutal'], 'draw_rules.0.difficulty'],
        ] as [$row, $field]) {
            try {
                AssessmentDrawRules::fromInput([$row]);
                $this->fail('Accepted: '.json_encode($row));
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey($field, $exception->errors());
            }
        }
        try {
            AssessmentDrawRules::fromInput([['count' => '150', 'points' => '1'], ['count' => '51', 'points' => '1']]);
            $this->fail('More than 200 questions an attempt accepted.');
        } catch (ValidationException $exception) {
            $this->assertSame([__('lf.LF_assessment_draw_error_total', ['max' => 200])], $exception->errors()['draw_rules']);
        }

        // Each line takes its count; the questions not met come first, then met ones fill up.
        $pool = collect([1, 2, 3, 4, 5])->map(fn ($id) => (object) ['id' => 100 + $id, 'question_id' => $id, 'draw_line' => $id <= 3 ? 1 : 2]);
        $rules = [['count' => 2], ['count' => 2]];
        for ($i = 0; $i < 20; $i++) {
            $set = AssessmentDrawRules::pick($pool, $rules, [1 => true, 4 => true]);
            $this->assertSame([2, 3], $set->take(2)->pluck('question_id')->sort()->values()->all());
            $this->assertSame([4, 5], $set->slice(2)->pluck('question_id')->sort()->values()->all());
        }
    }

    public function test_authoring_switches_the_way_saves_rules_and_publishes_the_pool(): void
    {
        ['quiz' => $quiz, 'easy' => $easy, 'hard' => $hard] = $this->drawQuiz(publish: false);

        // Each line counts what it may draw: the second line, "every level", is left the hard ones the first did not take.
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/quizzes/'.$quiz.'/draw-rules/counts', ['draw_rules' => $this->rules()], self::AJAX)
            ->assertOk()->assertExactJson(['counts' => [5, 3]]);
        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/'.$quiz.'?tab=questions')->assertOk()
            ->assertSee('data-assessment-draw-rules', false)
            ->assertSeeText(__('lf.LF_assessment_draw_per_attempt', ['count' => 5, 'points' => '7']))
            ->assertSeeText(__('lf.LF_assessment_draw_kinds'))
            ->assertSeeText(__('lf.LF_assessment_draw_error_has_rules'))
            ->assertSeeText(__('lf.LF_assessment_draw_bank_count', ['count' => 5]));
        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/'.$quiz.'/draw-rules/edit', self::AJAX)->assertOk()
            ->assertSee("'draw_rules[' + index + '][count]'", false)->assertSeeText(__('lf.LF_assessment_draw_unseen_note'));

        // No list on a quiz that draws; no way back to a list while it has lines; no exam.
        $section = (int) DB::table('core_assessment_quiz_sections')->where('quiz_id', $quiz)->value('id');
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/quizzes/'.$quiz.'/questions', ['quiz_section_id' => $section, 'question_ids' => [$easy[0]]], self::AJAX)
            ->assertStatus(422)->assertJsonValidationErrors('question_ids');
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$quiz.'/draw-mode', ['mode' => 'fixed'])
            ->assertSessionHasErrors(['mode' => __('lf.LF_assessment_draw_error_has_rules')]);
        $this->actingAs($this->admin)->putJson(self::ADMIN.'/quizzes/'.$quiz, $this->settings(['assessment_type' => 'exam', 'duration_minutes' => '30']), self::AJAX)
            ->assertStatus(422)->assertJsonValidationErrors('assessment_type');

        // A line short of questions blocks publishing and says which, how many, how to fix.
        $short = $this->rules();
        $short[1]['count'] = '4';
        $this->actingAs($this->admin)->putJson(self::ADMIN.'/quizzes/'.$quiz.'/draw-rules', ['draw_rules' => $short], self::AJAX)->assertOk();
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$quiz.'/publish')->assertSessionHasErrors(['publish' => __('lf.LF_assessment_draw_error_short', [
            'line' => 2, 'rule' => 'Toán · '.__('lf.LF_assessment_draw_all').' · '.__('lf.LF_assessment_draw_all'), 'wanted' => 4, 'found' => 3])]);

        $this->actingAs($this->admin)->putJson(self::ADMIN.'/quizzes/'.$quiz.'/draw-rules', ['draw_rules' => $this->rules()], self::AJAX)->assertOk();
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$quiz.'/publish')->assertSessionHasNoErrors();
        $version = DB::table('core_assessment_quiz_versions')->where('quiz_id', $quiz)->sole();
        $this->assertSame([5, '7.00'], [(int) $version->question_count, number_format((float) $version->total_points, 2, '.', '')]);
        $this->assertSame(AssessmentDrawRules::decode(AssessmentDrawRules::encode(AssessmentDrawRules::fromInput($this->rules()))), AssessmentDrawRules::decode($version->draw_rules));
        // The pool: 5 easy on line 1 at 1 point, 3 hard on line 2 at 2 points; the essay, the draft and the other subject stay out.
        $pool = DB::table('core_assessment_quiz_version_questions')->where('quiz_version_id', $version->id)->get();
        $this->assertSame([1 => $easy, 2 => $hard], $pool->groupBy('draw_line')->map(fn ($rows) => $rows->pluck('question_id')->map(fn ($id) => (int) $id)->sort()->values()->all())->all());
        $this->assertSame(['1.00', '2.00'], $pool->groupBy('draw_line')->map(fn ($rows) => number_format((float) $rows->first()->points, 2, '.', ''))->values()->all());
        $this->assertSame([1], $pool->pluck('section_key')->unique()->values()->map(fn ($key) => (int) $key)->all());

        // A question added to the bank afterwards comes in only on the next publish; the page says so.
        $this->question('Câu dễ mới', 'easy', $this->category('Chương 1'));
        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/'.$quiz.'?tab=publish')->assertOk()
            ->assertSeeText(__('lf.LF_assessment_draw_publish_note'))
            ->assertSeeText(__('lf.LF_assessment_draw_bank_changed', ['now' => 9, 'version' => 8]));

        // A quiz that draws is no stage's quiz: an exercise is otherwise offered to a Bài thi tổ hợp.
        $this->actingAs($this->admin)->putJson(self::ADMIN.'/quizzes/'.$quiz, $this->settings(['assessment_type' => 'exercise', 'max_attempts' => '3']), self::AJAX)->assertOk();
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$quiz.'/publish')->assertSessionHasNoErrors();
        $available = app(AssessmentCompositeService::class)->available($this->customerId, $this->admin, 0);
        $this->assertFalse($available->contains('id', $quiz));

        // Emptied, the quiz goes back to a fixed list; duplicating copies the rules.
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/quizzes/'.$quiz.'/duplicate', ['content' => 'structure'], self::AJAX)->assertSuccessful();
        $copyId = (int) DB::table('core_assessment_quizzes')->max('id');
        $this->assertNotSame($quiz, $copyId);
        $this->assertSame(AssessmentDrawRules::decode(DB::table('core_assessment_quizzes')->where('id', $quiz)->value('draw_rules')),
            AssessmentDrawRules::decode(DB::table('core_assessment_quizzes')->where('id', $copyId)->value('draw_rules')));
        $this->actingAs($this->admin)->putJson(self::ADMIN.'/quizzes/'.$quiz.'/draw-rules', ['draw_rules' => []], self::AJAX)->assertOk();
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$quiz.'/draw-mode', ['mode' => 'fixed'])->assertSessionHasNoErrors();
        $this->assertNull(DB::table('core_assessment_quizzes')->where('id', $quiz)->value('draw_rules'));
    }

    public function test_each_attempt_draws_its_own_set_and_only_that_set_counts(): void
    {
        ['quiz' => $quiz, 'easy' => $easy, 'hard' => $hard] = $this->drawQuiz();
        $registration = $this->register($quiz);

        $first = $this->start($registration);
        $set = $this->set($first);
        $this->assertCount(5, $set);
        $this->assertCount(3, array_intersect($set->pluck('question_id')->all(), $easy));
        $this->assertCount(2, array_intersect($set->pluck('question_id')->all(), $hard));
        $this->assertSame('7.00', number_format((float) DB::table('core_assessment_attempts')->where('id', $first)->value('max_score'), 2, '.', ''));

        // The page shows the set and nothing else of the pool; the learner card says each attempt is new.
        $notDrawn = DB::table('core_assessment_quiz_version_questions')->where('quiz_version_id', $set->first()->quiz_version_id)
            ->whereNotIn('id', $set->pluck('id'))->first();
        $page = $this->actingAs($this->student)->get(self::SITE.'/assessments/attempts/'.$first)->assertOk();
        foreach ($set as $question) {
            $page->assertSee('Câu '.$question->question_id.' ', false);
        }
        $page->assertDontSee('Câu '.$notDrawn->question_id.' ', false);
        $registration = (int) DB::table('core_assessment_attempts')->where('id', $first)->value('quiz_registration_id');
        $this->actingAs($this->student)->get(self::SITE.'/assessments/registrations/'.$registration.'/history')->assertOk()->assertSeeText(__('lf.LF_assessment_draw_learner_note'));

        // A question of the pool outside the set is refused: saved, checked or submitted.
        $this->actingAs($this->student)->postJson(self::SITE.'/assessments/attempts/'.$first.'/answers', ['question' => $notDrawn->id, 'option_keys' => [2]])->assertNotFound();
        $this->actingAs($this->student)->postJson(self::SITE.'/assessments/attempts/'.$first.'/check', ['question' => $notDrawn->id, 'option_keys' => [2]])->assertNotFound();

        // Every question right: 3 × 1 + 2 × 2 = 7 of 7.
        $this->actingAs($this->student)->post(self::SITE.'/assessments/attempts/'.$first.'/submit', ['answers' => $set->mapWithKeys(fn ($question) => [
            $question->id => ['present' => '1', 'option_keys' => ['2']]])->all()])->assertRedirect();
        $row = DB::table('core_assessment_attempts')->find($first);
        $this->assertSame(['graded', '7.00', '100.00'], [$row->status, number_format((float) $row->score, 2, '.', ''), number_format((float) $row->score_percentage, 2, '.', '')]);
        $this->assertSame($set->pluck('id')->sort()->values()->all(),
            DB::table('core_assessment_answers')->where('attempt_id', $first)->pluck('quiz_version_question_id')->map(fn ($id) => (int) $id)->sort()->values()->all());

        // The next attempt takes the questions not met first: the 2 easy and the 1 hard left, then one of each met.
        $second = $this->start($registration);
        $again = $this->set($second)->pluck('question_id');
        $this->assertEmpty(array_diff(array_diff($easy, $set->pluck('question_id')->all()), $again->all()));
        $this->assertEmpty(array_diff(array_diff($hard, $set->pluck('question_id')->all()), $again->all()));
        $this->assertCount(5, $again->unique());
        // Reloading keeps the same set.
        $this->assertSame($again->all(), $this->set($second)->pluck('question_id')->all());

        // Thống kê: the questions met only, each over the attempts that got it, and the rule lines.
        $this->actingAs($this->admin)->get(self::ADMIN.'/results/statistics?quiz_id='.$quiz)->assertOk()
            ->assertSee('data-statistics-draw', false)
            ->assertSeeText(__('lf.LF_assessment_draw_statistics_note'))
            ->assertSee('data-draw-line="1"', false)->assertSee('data-draw-line="2"', false);
        $stats = app(AssessmentStatisticsService::class)->forQuiz($this->customerId, $this->admin, $quiz);
        $this->assertSame($set->pluck('question_id')->sort()->values()->all(), $stats['questions']->pluck('question_id')->sort()->values()->all());
        $this->assertSame([[3, 100.0], [2, 100.0]], array_map(fn ($line) => [$line['seen'], $line['rate']], $stats['draw']['lines']));

        // The result page of the attempt says it is the attempt's own set.
        $this->actingAs($this->admin)->get(self::ADMIN.'/results/'.$first)->assertOk()
            ->assertSeeText(__('lf.LF_assessment_draw_paper_note', ['version' => 1]));

        // Xem thử draws a sample set of the draft: 5 questions.
        $preview = $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/'.$quiz.'/preview')->assertOk()
            ->assertSeeText(__('lf.LF_assessment_draw_preview_note'));
        $shown = collect(array_merge($easy, $hard))->filter(fn (int $id) => str_contains($preview->getContent(), 'Câu '.$id.' '));
        $this->assertCount(5, $shown);
    }

    public function test_the_grade_scale_hint_reads_the_rules_points(): void
    {
        // The rules are worth 3 × 1 + 2 × 2 = 7 points: the form's "≈ %" reads against them, not the empty draft.
        ['quiz' => $quiz] = $this->drawQuiz(false);
        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/'.$quiz.'/edit', self::AJAX)->assertOk()->assertSee('points: 7', false);
    }

    public function test_fresh_media_links_cover_only_the_drawn_questions(): void
    {
        // Four easy questions with a picture each; every attempt draws one (ADR-0039 D4.4: the rest of the pool stays unseen).
        $toan = $this->category('Toán');
        foreach (range(1, 4) as $i) {
            $this->actingAs($this->admin)->post(self::ADMIN.'/questions', ['question_type' => 'single_choice', 'prompt' => 'Nhìn hình '.$i, 'status' => 'published',
                'default_points' => '1', 'difficulty_level' => 'easy', 'category_id' => $toan, 'prompt_image_file' => UploadedFile::fake()->image('hinh'.$i.'.png', 40 + $i, 30),
                'options' => [['text' => 'Sai', 'correct' => 0], ['text' => 'Đúng', 'correct' => 1]]], self::AJAX)->assertCreated();
        }
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/quizzes', $this->settings(), self::AJAX)->assertCreated();
        $quiz = (int) DB::table('core_assessment_quizzes')->max('id');
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$quiz.'/draw-mode', ['mode' => 'draw'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->putJson(self::ADMIN.'/quizzes/'.$quiz.'/draw-rules', ['draw_rules' => [
            ['category_id' => (string) $toan, 'difficulty' => 'easy', 'skill' => '', 'count' => '1', 'points' => '1'],
        ]], self::AJAX)->assertOk();
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$quiz.'/publish')->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$quiz.'/registration', ['open' => '1'])->assertSessionHasNoErrors();

        $attempt = $this->start($this->register($quiz));
        $drawn = (int) $this->set($attempt)->sole()->question_id;
        $media = (int) DB::table('core_assessment_question_media')->where('question_id', $drawn)->value('media_file_id');
        $this->assertSame(4, DB::table('media_files')->where('status', 'ready')->count());
        $urls = $this->actingAs($this->student)->getJson(self::SITE.'/assessments/attempts/'.$attempt.'/media', self::AJAX)->assertOk()->json('urls');
        $this->assertSame([(string) $media], array_map('strval', array_keys($urls)));
    }

    public function test_a_teacher_draws_from_their_own_questions_and_never_another_tenant(): void
    {
        $chapter = $this->category('Chương 1');
        $this->question('Câu của admin', 'easy', $chapter);
        // Another tenant's ready question in a category of the same name.
        $other = $this->createTenant('tenant-b');
        $otherCategory = DB::table('core_assessment_categories')->insertGetId(['customer_id' => $other, 'name' => 'Chương 1', 'slug' => 'chuong-1', 'framework' => 'general', 'status' => 'active',
            'created_at' => now(), 'updated_at' => now()]);
        DB::table('core_assessment_questions')->insertGetId(['customer_id' => $other, 'category_id' => $otherCategory, 'question_type' => 'single_choice',
            'status' => 'published', 'difficulty_level' => 'easy', 'default_points' => 1, 'created_by' => $this->admin->id, 'created_at' => now(), 'updated_at' => now()]);

        $teacher = $this->createUser($this->customerId, 'teacher');
        $this->actingAs($teacher)->postJson('https://tenant-a.localhost/teacher/assessments/questions', ['question_type' => 'single_choice', 'prompt' => 'Câu của giáo viên',
            'status' => 'published', 'default_points' => '1', 'difficulty_level' => 'easy', 'category_id' => $chapter,
            'options' => [['text' => 'Sai', 'correct' => 0], ['text' => 'Đúng', 'correct' => 1]]], self::AJAX)->assertCreated();
        $mine = (int) DB::table('core_assessment_questions')->where('customer_id', $this->customerId)->max('id');
        $this->actingAs($teacher)->postJson('https://tenant-a.localhost/teacher/assessments/quizzes', $this->settings(), self::AJAX)->assertCreated();
        $quiz = (int) DB::table('core_assessment_quizzes')->max('id');
        $this->actingAs($teacher)->post('https://tenant-a.localhost/teacher/assessments/quizzes/'.$quiz.'/draw-mode', ['mode' => 'draw'])->assertSessionHasNoErrors();
        $rules = [['category_id' => '', 'difficulty' => 'easy', 'skill' => '', 'count' => '1', 'points' => '1']];
        $this->actingAs($teacher)->postJson('https://tenant-a.localhost/teacher/assessments/quizzes/'.$quiz.'/draw-rules/counts', ['draw_rules' => $rules], self::AJAX)
            ->assertExactJson(['counts' => [1]]);
        $this->actingAs($teacher)->putJson('https://tenant-a.localhost/teacher/assessments/quizzes/'.$quiz.'/draw-rules', ['draw_rules' => $rules], self::AJAX)->assertOk();
        $this->actingAs($teacher)->post('https://tenant-a.localhost/teacher/assessments/quizzes/'.$quiz.'/publish')->assertSessionHasNoErrors();
        $this->assertSame([$mine], DB::table('core_assessment_quiz_version_questions')->where('customer_id', $this->customerId)
            ->whereIn('quiz_version_id', DB::table('core_assessment_quiz_versions')->where('quiz_id', $quiz)->pluck('id'))
            ->pluck('question_id')->map(fn ($id) => (int) $id)->all());
        // A category of another tenant is refused in a rule.
        $this->actingAs($teacher)->putJson('https://tenant-a.localhost/teacher/assessments/quizzes/'.$quiz.'/draw-rules', ['draw_rules' => [
            ['category_id' => (string) $otherCategory, 'difficulty' => '', 'skill' => '', 'count' => '1', 'points' => '1']]], self::AJAX)
            ->assertStatus(422)->assertJsonValidationErrors('draw_rules.0.category_id');
        // Another teacher cannot reach the quiz's rules.
        $this->actingAs($this->createUser($this->customerId, 'teacher'))->getJson('https://tenant-a.localhost/teacher/assessments/quizzes/'.$quiz.'/draw-rules/edit', self::AJAX)
            ->assertNotFound();
    }

    // ---- helpers ----

    /** @return list<array<string, string>> 3 easy of Toán at 1 point, then 2 of any level of Toán at 2 points */
    private function rules(): array
    {
        $toan = $this->category('Toán');

        return [
            ['category_id' => (string) $toan, 'difficulty' => 'easy', 'skill' => '', 'count' => '3', 'points' => '1'],
            ['category_id' => (string) $toan, 'difficulty' => '', 'skill' => '', 'count' => '2', 'points' => '2'],
        ];
    }

    /**
     * A practice quiz that draws: Toán › Chương 1 has 5 easy and 3 hard single-choice questions, an essay and a draft
     * (neither drawn); another category has an easy one out of reach of the rules.
     *
     * @return array{quiz: int, easy: list<int>, hard: list<int>}
     */
    private function drawQuiz(bool $publish = true): array
    {
        $toan = $this->category('Toán');
        $chapter = $this->category('Chương 1', $toan);
        $easy = array_map(fn ($i) => $this->question('Câu dễ '.$i, 'easy', $chapter), range(1, 5));
        $hard = array_map(fn ($i) => $this->question('Câu khó '.$i, 'hard', $chapter), range(1, 3));
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/questions', ['question_type' => 'essay', 'prompt' => 'Viết', 'status' => 'published',
            'default_points' => '1', 'difficulty_level' => 'easy', 'category_id' => $chapter], self::AJAX)->assertCreated();
        $this->question('Câu nháp', 'easy', $chapter, 'draft');
        $this->question('Câu môn khác', 'easy', $this->category('Văn'));

        $this->actingAs($this->admin)->postJson(self::ADMIN.'/quizzes', $this->settings(), self::AJAX)->assertCreated();
        $quiz = (int) DB::table('core_assessment_quizzes')->max('id');
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$quiz.'/draw-mode', ['mode' => 'draw'])->assertSessionHasNoErrors();
        $this->assertSame('[]', DB::table('core_assessment_quizzes')->where('id', $quiz)->value('draw_rules'));
        $this->actingAs($this->admin)->putJson(self::ADMIN.'/quizzes/'.$quiz.'/draw-rules', ['draw_rules' => $this->rules()], self::AJAX)->assertOk();
        if ($publish) {
            $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$quiz.'/publish')->assertSessionHasNoErrors();
            $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$quiz.'/registration', ['open' => '1'])->assertSessionHasNoErrors();
        }

        return ['quiz' => $quiz, 'easy' => $easy, 'hard' => $hard];
    }

    private function settings(array $overrides = []): array
    {
        return $overrides + ['title' => 'Luyện Toán chương 1', 'assessment_type' => 'practice', 'duration_minutes' => '', 'max_attempts' => '',
            'pass_score_percentage' => '', 'show_result_mode' => 'immediately'];
    }

    private function category(string $name, ?int $parent = null): int
    {
        $id = DB::table('core_assessment_categories')->where('customer_id', $this->customerId)->where('name', $name)->value('id');
        if ($id) {
            return (int) $id;
        }
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/categories', ['name' => $name, 'status' => 'active', 'parent_id' => $parent], self::AJAX)->assertCreated();

        return (int) DB::table('core_assessment_categories')->where('customer_id', $this->customerId)->where('name', $name)->value('id');
    }

    /** A single-choice question whose prompt starts "Câu <id> …", the second choice right. */
    private function question(string $prompt, string $level, int $category, string $status = 'published'): int
    {
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/questions', ['question_type' => 'single_choice', 'prompt' => $prompt, 'status' => $status,
            'default_points' => '1', 'difficulty_level' => $level, 'category_id' => $category,
            'options' => [['text' => 'Sai', 'correct' => 0], ['text' => 'Đúng', 'correct' => 1]]], self::AJAX)->assertCreated();
        $id = (int) DB::table('core_assessment_questions')->max('id');
        DB::table('core_assessment_question_contents')->where('question_id', $id)->update(['prompt' => 'Câu '.$id.' '.$prompt]);

        return $id;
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

    /** The attempt's set as it reads it: the pool questions named in its paper order, in that order. */
    private function set(int $attemptId)
    {
        $attempt = DB::table('core_assessment_attempts')->find($attemptId);
        $ids = json_decode((string) $attempt->paper_order, true)['questions'];
        $rows = DB::table('core_assessment_quiz_version_questions')->whereIn('id', $ids)->get()->keyBy('id');

        return collect($ids)->map(fn ($id) => $rows[$id]);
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
