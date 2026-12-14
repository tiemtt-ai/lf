<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * ADR-0036 Amendment 1.26 (D10.5.1): "Kiểm tra" of a Tự luận in Luyện tập locks the answer and leaves it Chờ chấm, and
 * its teacher grades it after submit. A checked answer typed in words (`answer_type = text`) may then be pending without
 * a score, or graded with one; every other checked answer still holds a score the system gave. No column changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        DB::statement('ALTER TABLE core_assessment_answers DROP CONSTRAINT chk_asm_ans_checked');
        DB::statement("ALTER TABLE core_assessment_answers
            ADD CONSTRAINT chk_asm_ans_checked CHECK (checked_at IS NULL OR (answered_at IS NOT NULL AND (
                (grading_status = 'not_required' AND score IS NOT NULL)
                OR (answer_type = 'text' AND grading_status = 'pending' AND score IS NULL)
                OR (answer_type = 'text' AND grading_status = 'graded' AND score IS NOT NULL))))");
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        // The old rule holds only answers the system graded; a checked Tự luận or a regraded one would break it.
        $kept = DB::table('core_assessment_answers')->whereNotNull('checked_at')->where('grading_status', '!=', 'not_required')->count();
        if ($kept > 0) {
            throw new RuntimeException("{$kept} checked answers wait for or have a teacher's grade; the old chk_asm_ans_checked cannot hold them.");
        }

        DB::statement('ALTER TABLE core_assessment_answers DROP CONSTRAINT chk_asm_ans_checked');
        DB::statement("ALTER TABLE core_assessment_answers
            ADD CONSTRAINT chk_asm_ans_checked CHECK (checked_at IS NULL
                OR (answered_at IS NOT NULL AND score IS NOT NULL AND grading_status = 'not_required'))");
    }
};
