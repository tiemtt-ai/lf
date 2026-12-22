<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use App\Services\Assessment\AssessmentStatisticsService;
use App\Services\Assessment\GradeScale;
use App\Support\SimpleXlsx;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Js;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Xếp loại (ADR-0036 Amendment 1.22, D9.8): a grade scale on the quiz, frozen into the version, and the label a graded
 * attempt reaches, shown where its score is.
 */
class AssessmentGradeScaleTest extends TestCase
{
    use RefreshDatabase;

    private const SITE = 'https://tenant-a.localhost';

    private const ADMIN = 'https://tenant-a.localhost/admin/assessments';

    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];

    private const SCALE = "0\tKém\n5\tTrung bình\n8\tGiỏi";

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

    public function test_the_scale_rules_and_the_label_a_total_reaches(): void
    {
        // Pasted from Excel: a tab, a decimal comma, blank lines; typed: a space between.
        $rows = GradeScale::parse("0\tChưa xét bậc\n\n4\tBậc 3\n6 Bậc 4\n8,5;Bậc 5");
        $this->assertSame([[0.0, 'Chưa xét bậc'], [4.0, 'Bậc 3'], [6.0, 'Bậc 4'], [8.5, 'Bậc 5']], array_map(fn ($row) => [$row['from'], $row['label']], $rows));
        $json = GradeScale::encode($rows);
        $this->assertSame(['Chưa xét bậc', 'Bậc 3', 'Bậc 3', 'Bậc 4', 'Bậc 5'], array_map(fn ($score) => GradeScale::label($json, $score), [3.99, 4.0, 5.5, 7.999999, 9.0]));
        $this->assertNull(GradeScale::label(null, 7));
        $this->assertNull(GradeScale::parse("  \n "));
        $this->assertSame("0\tChưa xét bậc\n4\tBậc 3\n6\tBậc 4\n8,5\tBậc 5", GradeScale::text($json));
        $this->assertTrue(GradeScale::same($json, '[{"from":"0.00","label":"Chưa xét bậc"},{"from":4,"label":"Bậc 3"},{"from":6,"label":"Bậc 4"},{"from":8.5,"label":"Bậc 5"}]'));

        foreach ([
            "0\tKém" => __('lf.LF_assessment_grade_scale_error_rows', ['min' => 2, 'max' => 20]),
            "1\tKém\n5\tKhá" => __('lf.LF_assessment_grade_scale_error_first'),
            "0\tKém\n5\tKhá\n5\tGiỏi" => __('lf.LF_assessment_grade_scale_error_rising', ['line' => 3]),
            "0\tKhá\n5\tkhá" => __('lf.LF_assessment_grade_scale_error_duplicate', ['line' => 2, 'label' => 'khá']),
            "0\tKém\nabc\tKhá" => __('lf.LF_assessment_grade_scale_error_line', ['line' => 2]),
            "0\tKém\n5\t".str_repeat('x', 51) => __('lf.LF_assessment_grade_scale_error_label', ['line' => 2, 'max' => 50]),
            implode("\n", array_map(fn ($i) => $i."\tMức ".$i, range(0, 20))) => __('lf.LF_assessment_grade_scale_error_rows', ['min' => 2, 'max' => 20]),
        ] as $text => $message) {
            try {
                GradeScale::parse($text);
                $this->fail('Accepted: '.$text);
            } catch (ValidationException $exception) {
                $this->assertSame([$message], $exception->errors()['grade_scale']);
            }
        }
    }

    public function test_authoring_saves_the_scale_publishing_checks_and_freezes_it(): void
    {
        [$quiz] = $this->quiz(['grade_scale' => "0\tKém\n5\tTrung bình\n12\tXuất sắc"], publish: false);
        $this->assertSame([['from' => 0, 'label' => 'Kém'], ['from' => 5, 'label' => 'Trung bình'], ['from' => 12, 'label' => 'Xuất sắc']],
            json_decode(DB::table('core_assessment_quizzes')->where('id', $quiz)->value('grade_scale'), true));

        // A row out of reach of the quiz's 10 points blocks publishing and names the row.
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$quiz.'/publish')
            ->assertSessionHasErrors(['publish' => __('lf.LF_assessment_grade_scale_publish_error', ['label' => 'Xuất sắc', 'from' => '12', 'max' => '10'])]);
        $this->assertNull(DB::table('core_assessment_quizzes')->where('id', $quiz)->value('current_version_id'));

        // A bad scale is refused under its field; nothing is saved.
        $this->actingAs($this->admin)->putJson(self::ADMIN.'/quizzes/'.$quiz, $this->settings(['grade_scale' => "0\tKém\n5\tKém"]), self::AJAX)
            ->assertStatus(422)->assertJsonValidationErrors('grade_scale');
        $this->actingAs($this->admin)->putJson(self::ADMIN.'/quizzes/'.$quiz, $this->settings(['grade_scale' => self::SCALE]), self::AJAX)->assertOk();
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$quiz.'/publish')->assertSessionHasNoErrors();
        $version = DB::table('core_assessment_quiz_versions')->where('quiz_id', $quiz)->sole();
        $this->assertTrue(GradeScale::same(GradeScale::encode(GradeScale::parse(self::SCALE)), $version->grade_scale));

        // Saving the same scale leaves nothing to publish; changing it does.
        $changedAt = DB::table('core_assessment_quizzes')->where('id', $quiz)->value('content_updated_at');
        $this->travel(5)->minutes();
        $this->actingAs($this->admin)->putJson(self::ADMIN.'/quizzes/'.$quiz, $this->settings(['grade_scale' => "0\tKém\n5,0\tTrung bình\n8\tGiỏi"]), self::AJAX)->assertOk();
        $this->assertSame($changedAt, DB::table('core_assessment_quizzes')->where('id', $quiz)->value('content_updated_at'));
        $this->actingAs($this->admin)->putJson(self::ADMIN.'/quizzes/'.$quiz, $this->settings(['grade_scale' => "0\tKém\n5\tKhá"]), self::AJAX)->assertOk();
        $this->assertNotSame($changedAt, DB::table('core_assessment_quizzes')->where('id', $quiz)->value('content_updated_at'));

        // Thông tin shows the scale; the form shows its rows and the % of the quiz's 10 points.
        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/'.$quiz)->assertOk()
            ->assertSeeText(__('lf.LF_assessment_grade_scale_row', ['label' => 'Kém', 'from' => '0']).' · '.__('lf.LF_assessment_grade_scale_row', ['label' => 'Khá', 'from' => '5']));
        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/'.$quiz.'/edit', self::AJAX)->assertOk()
            ->assertSee('name="grade_scale"', false)->assertSee('rows: '.Js::from([['from' => '0', 'label' => 'Kém'], ['from' => '5', 'label' => 'Khá']]), false)->assertSee('points: 10', false);

        // Another quiz offers this one's scale to copy; the quiz itself does not offer its own; a new quiz starts without one.
        [$other] = $this->quiz([], publish: false);
        $this->assertNull(DB::table('core_assessment_quizzes')->where('id', $other)->value('grade_scale'));
        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/'.$other.'/edit', self::AJAX)->assertOk()
            ->assertSeeText(__('lf.LF_assessment_grade_scale_copy'));
        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/'.$quiz.'/edit', self::AJAX)->assertOk()
            ->assertDontSeeText(__('lf.LF_assessment_grade_scale_copy'));
        // Switched off, the form sends an empty scale: the quiz keeps none.
        $this->actingAs($this->admin)->putJson(self::ADMIN.'/quizzes/'.$quiz, $this->settings(['grade_scale' => '']), self::AJAX)->assertOk();
        $this->assertNull(DB::table('core_assessment_quizzes')->where('id', $quiz)->value('grade_scale'));
    }

    public function test_a_graded_attempt_gets_its_label_where_its_score_shows(): void
    {
        [$quiz] = $this->quiz(['grade_scale' => self::SCALE, 'show_result_mode' => 'after_grading']);
        $attempt = $this->finishedAttempt($this->register($quiz));
        // Waiting for the essay: no label yet.
        $this->assertNull(DB::table('core_assessment_attempts')->where('id', $attempt)->value('grade_label'));
        $this->grade($attempt, '4');
        // single 2 + essay 4 = 6 of 10 → Trung bình.
        $row = DB::table('core_assessment_attempts')->find($attempt);
        $this->assertSame(['graded', '6.00', 'Trung bình'], [$row->status, number_format((float) $row->score, 2, '.', ''), $row->grade_label]);
        // Graded again: 2 + 1 = 3 → Kém.
        $this->grade($attempt, '1');
        $this->assertSame('Kém', DB::table('core_assessment_attempts')->where('id', $attempt)->value('grade_label'));
        $this->grade($attempt, '4');

        // Kết quả: a column, and a filter once the quiz is chosen.
        $this->actingAs($this->admin)->get(self::ADMIN.'/results')->assertOk()
            ->assertSee('data-result-grade', false)->assertSee('ui-result-table--grade', false)->assertDontSee('id="assessment-result-grade"', false);
        $this->actingAs($this->admin)->get(self::ADMIN.'/results?quiz_id='.$quiz)->assertOk()
            ->assertSee('id="assessment-result-grade"', false)->assertSee('<option value="Giỏi"', false);
        $this->actingAs($this->admin)->get(self::ADMIN.'/results?quiz_id='.$quiz.'&grade=Gi%E1%BB%8Fi')->assertOk()
            ->assertSeeText(__('lf.LF_assessment_result_filter_empty'));
        $this->actingAs($this->admin)->get(self::ADMIN.'/results?quiz_id='.$quiz.'&grade=Trung+b%C3%ACnh')->assertOk()
            ->assertSee('data-result-grade', false)->assertSeeText('Học viên Lan');
        $this->actingAs($this->admin)->get(self::ADMIN.'/results/'.$attempt)->assertOk()->assertSee('data-result-grade', false)->assertSeeText('Trung bình');
        // Excel: Xếp loại after Kết quả.
        $path = tempnam(sys_get_temp_dir(), 'exp');
        file_put_contents($path, $this->actingAs($this->admin)->get(self::ADMIN.'/results/export?quiz_id='.$quiz)->assertOk()->getContent());
        $sheet = SimpleXlsx::read($path);
        unlink($path);
        $this->assertSame([__('lf.LF_export_col_result'), __('lf.LF_assessment_grade_label')], [$sheet[0][11], $sheet[0][12]]);
        $this->assertSame([__('lf.LF_assessment_result_passed'), 'Trung bình'], [$sheet[1][11], $sheet[1][12]]);

        // Thống kê: one official attempt, in Trung bình.
        $stats = app(AssessmentStatisticsService::class)->forQuiz($this->customerId, $this->admin, $quiz);
        $this->assertSame([['label' => 'Kém', 'count' => 0], ['label' => 'Trung bình', 'count' => 1], ['label' => 'Giỏi', 'count' => 0]],
            array_map(fn ($grade) => ['label' => $grade['label'], 'count' => $grade['count']], $stats['grades']));
        $this->actingAs($this->admin)->get(self::ADMIN.'/results/statistics?quiz_id='.$quiz)->assertOk()
            ->assertSee('data-statistics-grades', false)->assertSeeText(__('lf.LF_assessment_grade_distribution'));

        // The student reads it beside the score.
        $this->actingAs($this->student)->get(self::SITE.'/assessments/attempts/'.$attempt.'/result')->assertOk()
            ->assertSee('data-exam-grade', false)->assertSeeText('Trung bình');
        $this->actingAs($this->student)->get($this->history($attempt))->assertOk()->assertSee('data-attempt-grade', false);

        // A new scale on the next version leaves the attempt's label as it was.
        $this->actingAs($this->admin)->putJson(self::ADMIN.'/quizzes/'.$quiz, $this->settings(['grade_scale' => "0\tChưa đạt\n5\tĐạt", 'show_result_mode' => 'after_grading']), self::AJAX)->assertOk();
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$quiz.'/publish')->assertSessionHasNoErrors();
        $this->grade($attempt, '4');
        $this->assertSame('Trung bình', DB::table('core_assessment_attempts')->where('id', $attempt)->value('grade_label'));
    }

    /** The Xếp loại filter names no label of a quiz whose attempts the teacher does not see. */
    public function test_the_label_filter_lists_nothing_of_a_quiz_out_of_reach(): void
    {
        [$quiz] = $this->quiz($this->settings(['grade_scale' => "0\tKém\n5\tKhá"]));
        $this->finishedAttempt($this->register($quiz));
        $teacher = $this->createUser($this->customerId, 'teacher');
        $labels = fn (User $user, string $area) => $this->actingAs($user)->get('https://tenant-a.localhost/'.$area.'/assessments/results?quiz_id='.$quiz)->assertOk()->viewData('gradeOptions');
        $this->assertNotSame([], $labels($this->admin, 'admin'));
        $this->assertSame([], $labels($teacher, 'teacher'));
    }

    public function test_a_hidden_score_hides_the_label_and_a_quiz_without_a_scale_has_none(): void
    {
        [$hidden] = $this->quiz(['grade_scale' => self::SCALE, 'show_result_mode' => 'hidden']);
        $attempt = $this->finishedAttempt($this->register($hidden));
        $this->grade($attempt, '4');
        $this->assertSame('Trung bình', DB::table('core_assessment_attempts')->where('id', $attempt)->value('grade_label'));
        $this->actingAs($this->student)->get(self::SITE.'/assessments/attempts/'.$attempt.'/result')->assertOk()
            ->assertDontSee('data-exam-grade', false)->assertDontSeeText('Trung bình');
        $this->actingAs($this->student)->get($this->history($attempt))->assertOk()->assertDontSee('data-attempt-grade', false);

        [$plain] = $this->quiz(['title' => 'Đề không xếp loại']);
        $other = $this->finishedAttempt($this->register($plain));
        $this->grade($other, '4');
        $this->assertNull(DB::table('core_assessment_attempts')->where('id', $other)->value('grade_label'));
        $this->assertSame([], app(AssessmentStatisticsService::class)->forQuiz($this->customerId, $this->admin, $plain)['grades']);
        $this->actingAs($this->admin)->get(self::ADMIN.'/results?quiz_id='.$plain)->assertOk()
            ->assertDontSee('data-result-grade', false)->assertDontSee('ui-result-table--grade', false)->assertDontSee('id="assessment-result-grade"', false);
    }

    public function test_xem_thang_shows_the_frozen_scale_and_edits_only_through_the_quiz(): void
    {
        [$quiz] = $this->quiz(['grade_scale' => self::SCALE, 'show_result_mode' => 'after_grading']);
        $attempt = $this->finishedAttempt($this->register($quiz));
        $this->grade($attempt, '4');
        $edit = self::ADMIN.'/quizzes/'.$quiz.'?tab=info#grade_scale';

        // The attempt page: the version's scale as ranges of its 10 points, this attempt's row marked, and a way to the settings.
        $this->actingAs($this->admin)->get(self::ADMIN.'/results/'.$attempt)->assertOk()
            ->assertSee('data-grade-scale-open', false)->assertSee('data-grade-scale-dialog', false)
            ->assertSeeText(__('lf.LF_assessment_grade_scale_version', ['version' => 1]))
            ->assertSeeTextInOrder([
                __('lf.LF_assessment_grade_scale_range_to', ['from' => '0', 'to' => '5']), 'Kém',
                __('lf.LF_assessment_grade_scale_range_to', ['from' => '5', 'to' => '8']), 'Trung bình', __('lf.LF_assessment_grade_scale_this'), '≈ 50%',
                __('lf.LF_assessment_grade_scale_range_max', ['from' => '8', 'max' => '10']), 'Giỏi',
            ])
            ->assertSee('href="'.$edit.'" data-grade-scale-edit', false);
        $this->assertMatchesRegularExpression('/<tr class="is-current"\s+aria-current="true"\s+data-grade-scale-row>\s*<td>\s*'
            .preg_quote(__('lf.LF_assessment_grade_scale_range_to', ['from' => '5', 'to' => '8']), '/').'/u',
            $this->actingAs($this->admin)->get(self::ADMIN.'/results/'.$attempt)->getContent());
        // The quiz's settings open on the scale from that link.
        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/'.$quiz.'?tab=info')->assertOk()->assertSee('data-ui-dialog-form-hash-open', false);
        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/'.$quiz.'/edit', self::AJAX)->assertOk()->assertSee('data-ui-focus-alias="grade_scale"', false);

        // A new scale on version 2: the attempt keeps showing version 1's; Thống kê shows the newest.
        $this->actingAs($this->admin)->putJson(self::ADMIN.'/quizzes/'.$quiz, $this->settings(['grade_scale' => "0\tChưa đạt\n5\tĐạt", 'show_result_mode' => 'after_grading']), self::AJAX)->assertOk();
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$quiz.'/publish')->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->get(self::ADMIN.'/results/'.$attempt)->assertOk()
            ->assertSeeText(__('lf.LF_assessment_grade_scale_version', ['version' => 1]))->assertDontSeeText('Chưa đạt');
        $this->actingAs($this->admin)->get(self::ADMIN.'/results/statistics?quiz_id='.$quiz)->assertOk()
            ->assertSee('data-grade-scale-open', false)->assertSeeText(__('lf.LF_assessment_grade_scale_version', ['version' => 2]))
            ->assertSeeText(__('lf.LF_assessment_grade_scale_range_max', ['from' => '5', 'max' => '10']))
            ->assertDontSeeText(__('lf.LF_assessment_grade_scale_this'));

        // Lượt giao: its version's scale, by the number of levels.
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$quiz.'/registration', ['open' => '0'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/assignments', ['quiz_id' => $quiz, 'target_type' => 'students', 'student_ids' => [$this->student->id], 'due_at' => now()->addDays(3)->format('Y-m-d\TH:i')], self::AJAX)->assertCreated();
        $assignment = (int) DB::table('core_assessment_quiz_assignments')->max('id');
        $this->actingAs($this->admin)->get(self::ADMIN.'/assignments/'.$assignment)->assertOk()
            ->assertSee('data-assignment-grade-scale', false)->assertSeeText(trans_choice('lf.LF_assessment_grade_scale_levels', 2, ['count' => 2]))
            ->assertSee('href="'.$edit.'" data-grade-scale-edit', false);

        // A teacher who grades the quiz but did not write it reads the scale, without the way to edit it.
        $teacher = $this->createUser($this->customerId, 'teacher', 'Cô Mai');
        $this->actingAs($this->admin)->putJson(self::ADMIN.'/quizzes/graders', ['ids' => [$quiz], 'user_ids' => [$teacher->id], 'mode' => 'add'], self::AJAX)->assertOk();
        $this->actingAs($teacher)->get(self::SITE.'/teacher/assessments/results/'.$attempt)->assertOk()
            ->assertSee('data-grade-scale-dialog', false)->assertDontSee('data-grade-scale-edit', false);
    }

    // ---- fixtures ----

    private function settings(array $overrides = []): array
    {
        return $overrides + ['title' => 'Đề xếp loại', 'assessment_type' => 'exam', 'duration_minutes' => '60', 'max_attempts' => '1',
            'pass_score_percentage' => '60', 'show_result_mode' => 'immediately'];
    }

    /** @return array{0: int, 1: array<string, int>} a quiz with one question of each type (10 points) */
    private function quiz(array $settings, bool $publish = true): array
    {
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/quizzes', $this->settings($settings), self::AJAX)->assertCreated();
        $quiz = (int) DB::table('core_assessment_quizzes')->max('id');
        $make = function (array $payload): int {
            $this->actingAs($this->admin)->postJson(self::ADMIN.'/questions', $payload + ['status' => 'published', 'default_points' => '1'], self::AJAX)->assertCreated();

            return (int) DB::table('core_assessment_questions')->max('id');
        };
        $q = [
            'single' => $make(['question_type' => 'single_choice', 'default_points' => '2', 'prompt' => 'Chọn đáp án đúng',
                'options' => [['text' => 'Sai', 'correct' => 0], ['text' => 'Đúng', 'correct' => 1]]]),
            'multiple' => $make(['question_type' => 'multiple_choice', 'prompt' => 'Chọn các đáp án đúng',
                'options' => [['text' => 'A', 'correct' => 1], ['text' => 'B', 'correct' => 1], ['text' => 'C', 'correct' => 0]]]),
            'true_false' => $make(['question_type' => 'true_false', 'prompt' => 'Seoul là thủ đô', 'true_false_answer' => 'true']),
            'short' => $make(['question_type' => 'short_answer', 'prompt' => 'Thủ đô Hàn Quốc', 'accepted_answers' => ['Seoul']]),
            'essay' => $make(['question_type' => 'essay', 'default_points' => '4', 'prompt' => 'Viết đoạn văn']),
            'speaking' => $make(['question_type' => 'speaking', 'prompt' => 'Giới thiệu bản thân']),
        ];
        $section = (int) DB::table('core_assessment_quiz_sections')->where('quiz_id', $quiz)->value('id');
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/quizzes/'.$quiz.'/questions', ['quiz_section_id' => $section, 'question_ids' => array_values($q)], self::AJAX)->assertCreated();
        if ($publish) {
            $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$quiz.'/publish')->assertSessionHasNoErrors();
            $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$quiz.'/registration', ['open' => '1'])->assertSessionHasNoErrors();
        }

        return [$quiz, $q];
    }

    private function register(int $quizId): int
    {
        $this->actingAs($this->student)->post(self::SITE.'/assessments/'.$quizId.'/register')->assertSessionHasNoErrors();

        return (int) DB::table('core_assessment_quiz_registrations')->where('quiz_id', $quizId)->where('status', 'active')->value('id');
    }

    /** Starts and submits an attempt with the single-choice question right (2 points) and the essay written. */
    private function finishedAttempt(int $registrationId): int
    {
        $this->actingAs($this->student)->post(self::SITE.'/assessments/registrations/'.$registrationId.'/start');
        $attempt = (int) DB::table('core_assessment_attempts')->where('quiz_registration_id', $registrationId)->value('id');
        $question = fn (string $type) => DB::table('core_assessment_quiz_version_questions as vq')
            ->join('core_assessment_attempts as a', 'a.quiz_version_id', '=', 'vq.quiz_version_id')
            ->where('a.id', $attempt)->where('vq.question_type', $type)->value('vq.id');
        $this->actingAs($this->student)->post(self::SITE.'/assessments/attempts/'.$attempt.'/submit', ['answers' => [
            $question('single_choice') => ['present' => '1', 'option_keys' => ['2']],
            $question('essay') => ['present' => '1', 'text' => 'Bài viết'],
        ]])->assertRedirect();

        return $attempt;
    }

    /** Grades the essay; the blank speaking answer the system already gave 0. */
    private function grade(int $attempt, string $score): void
    {
        $essay = DB::table('core_assessment_answers as an')
            ->join('core_assessment_quiz_version_questions as vq', 'vq.id', '=', 'an.quiz_version_question_id')
            ->where('an.attempt_id', $attempt)->where('vq.question_type', 'essay')->value('an.id');
        $this->actingAs($this->admin)->post(self::ADMIN.'/results/'.$attempt.'/answers/'.$essay.'/grade', ['score' => $score])->assertSessionHasNoErrors();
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

    /** Lịch sử làm bài of the attempt's test (rà UI 2026-12-15). */
    private function history(int $attempt): string
    {
        return self::SITE.'/assessments/registrations/'.(int) DB::table('core_assessment_attempts')->where('id', $attempt)->value('quiz_registration_id').'/history';
    }
}
