<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Two CHECKs narrower than what the module already does, found by the Kiểm tra review of 2026-12-22. No column changes.
 *
 * `chk_asm_ans_checked`: a teacher may change the score of a Điền chỗ trống (`answer_type = structured`) the student had
 * checked in Luyện tập, as they already may for Đáp án ngắn (ADR-0036 D8.5, D10.5).
 * `chk_asm_q_keep_order_type`: "Không đảo thứ tự" also covers the lists of a Điền chỗ trống, shuffled since 2026-12-03.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        $this->checkedAnswers("answer_type IN ('text','structured')");
        $this->keepOrder("'single_choice','multiple_choice','fill_blank'");
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        $answers = DB::table('core_assessment_answers')->whereNotNull('checked_at')
            ->where('answer_type', 'structured')->where('grading_status', 'graded')->count();
        $questions = DB::table('core_assessment_questions')->where('question_type', 'fill_blank')->where('keep_option_order', 1)->count();
        if ($answers + $questions > 0) {
            throw new RuntimeException("{$answers} checked answers regraded by a teacher and {$questions} fill-in questions keeping their list order; the old CHECKs cannot hold them.");
        }

        $this->checkedAnswers("answer_type = 'text'");
        $this->keepOrder("'single_choice','multiple_choice'");
    }

    /** @param  string  $regradable  which checked answers may hold a teacher's score */
    private function checkedAnswers(string $regradable): void
    {
        DB::statement('ALTER TABLE core_assessment_answers DROP CONSTRAINT chk_asm_ans_checked');
        DB::statement("ALTER TABLE core_assessment_answers
            ADD CONSTRAINT chk_asm_ans_checked CHECK (checked_at IS NULL OR (answered_at IS NOT NULL AND (
                (grading_status = 'not_required' AND score IS NOT NULL)
                OR (answer_type = 'text' AND grading_status = 'pending' AND score IS NULL)
                OR ({$regradable} AND grading_status = 'graded' AND score IS NOT NULL))))");
    }

    private function keepOrder(string $types): void
    {
        DB::statement('ALTER TABLE core_assessment_questions DROP CONSTRAINT chk_asm_q_keep_order_type');
        DB::statement("ALTER TABLE core_assessment_questions
            ADD CONSTRAINT chk_asm_q_keep_order_type CHECK (keep_option_order = 0 OR question_type IN ({$types}))");
    }
};
