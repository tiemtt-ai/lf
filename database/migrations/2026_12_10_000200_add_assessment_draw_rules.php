<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ADR-0039 (D7): Bốc câu mỗi lượt. A quiz (and its published version) may carry draw rules instead of a fixed list; the
 * version's pool questions keep the rule line they belong to. An attempt's drawn set lives in its existing paper_order.
 * Existing rows stay NULL: every quiz keeps its fixed questions. The JSON shape is checked by the application
 * (`AssessmentDrawRules`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('core_assessment_quizzes', function (Blueprint $blueprint): void {
            $blueprint->json('draw_rules')->nullable()->after('grade_scale');
        });
        Schema::table('core_assessment_quiz_versions', function (Blueprint $blueprint): void {
            $blueprint->json('draw_rules')->nullable()->after('grade_scale');
        });
        Schema::table('core_assessment_quiz_version_questions', function (Blueprint $blueprint): void {
            $blueprint->unsignedSmallInteger('draw_line')->nullable()->after('sort_order');
        });

        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE core_assessment_quiz_version_questions
                ADD CONSTRAINT chk_asm_qvq_draw_line CHECK (draw_line IS NULL OR draw_line BETWEEN 1 AND 20)');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE core_assessment_quiz_version_questions DROP CONSTRAINT chk_asm_qvq_draw_line');
        }
        Schema::table('core_assessment_quiz_version_questions', fn (Blueprint $blueprint) => $blueprint->dropColumn('draw_line'));
        Schema::table('core_assessment_quiz_versions', fn (Blueprint $blueprint) => $blueprint->dropColumn('draw_rules'));
        Schema::table('core_assessment_quizzes', fn (Blueprint $blueprint) => $blueprint->dropColumn('draw_rules'));
    }
};
