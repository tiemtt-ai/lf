<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ADR-0042 (D8): Câu tương đương. A lone question (or a passage) may have equivalents that point at their original in the
 * same tenant; a practice or exercise version freezes them with the position (`variant_slot`, the original's sort_order)
 * they stand in for, and each attempt keeps one per position in its existing paper_order. Existing rows stay NULL.
 *
 * No "not itself" CHECK: MariaDB refuses a CHECK on an AUTO_INCREMENT column (error 1901, architecture review
 * 2026-12-16); the one-level rule of the application already rules a self reference out.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('core_assessment_questions', function (Blueprint $blueprint): void {
            $blueprint->unsignedBigInteger('variant_of_id')->nullable()->after('passage_sort_order');
            $blueprint->index(['customer_id', 'variant_of_id'], 'idx_asm_questions_variant');
            $blueprint->foreign(['variant_of_id', 'customer_id'], 'fk_asm_questions_variant')
                ->references(['id', 'customer_id'])->on('core_assessment_questions')->restrictOnDelete();
        });
        Schema::table('core_assessment_passages', function (Blueprint $blueprint): void {
            $blueprint->unsignedBigInteger('variant_of_id')->nullable()->after('status');
            $blueprint->index(['customer_id', 'variant_of_id'], 'idx_asm_passages_variant');
            $blueprint->foreign(['variant_of_id', 'customer_id'], 'fk_asm_passages_variant')
                ->references(['id', 'customer_id'])->on('core_assessment_passages')->restrictOnDelete();
        });
        Schema::table('core_assessment_quiz_version_questions', function (Blueprint $blueprint): void {
            $blueprint->unsignedInteger('variant_slot')->nullable()->after('draw_line');
            $blueprint->index(['customer_id', 'quiz_version_id', 'variant_slot'], 'idx_asm_qvq_variant_slot');
        });

        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE core_assessment_questions
                ADD CONSTRAINT chk_asm_question_variant_lone CHECK (variant_of_id IS NULL OR passage_id IS NULL),
                ADD CONSTRAINT chk_asm_question_variant_unshared CHECK (variant_of_id IS NULL OR is_shared = false)');
            DB::statement('ALTER TABLE core_assessment_passages
                ADD CONSTRAINT chk_asm_passage_variant_unshared CHECK (variant_of_id IS NULL OR is_shared = false)');
            DB::statement('ALTER TABLE core_assessment_quiz_version_questions
                ADD CONSTRAINT chk_asm_qvq_variant_slot CHECK (variant_slot IS NULL OR variant_slot BETWEEN 1 AND sort_order),
                ADD CONSTRAINT chk_asm_qvq_variant_or_draw CHECK (variant_slot IS NULL OR draw_line IS NULL)');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE core_assessment_quiz_version_questions DROP CONSTRAINT chk_asm_qvq_variant_slot, DROP CONSTRAINT chk_asm_qvq_variant_or_draw');
            DB::statement('ALTER TABLE core_assessment_passages DROP CONSTRAINT chk_asm_passage_variant_unshared');
            DB::statement('ALTER TABLE core_assessment_questions DROP CONSTRAINT chk_asm_question_variant_lone, DROP CONSTRAINT chk_asm_question_variant_unshared');
        }
        Schema::table('core_assessment_quiz_version_questions', function (Blueprint $blueprint): void {
            $blueprint->dropIndex('idx_asm_qvq_variant_slot');
            $blueprint->dropColumn('variant_slot');
        });
        Schema::table('core_assessment_passages', function (Blueprint $blueprint): void {
            $blueprint->dropForeign('fk_asm_passages_variant');
            $blueprint->dropIndex('idx_asm_passages_variant');
            $blueprint->dropColumn('variant_of_id');
        });
        Schema::table('core_assessment_questions', function (Blueprint $blueprint): void {
            $blueprint->dropForeign('fk_asm_questions_variant');
            $blueprint->dropIndex('idx_asm_questions_variant');
            $blueprint->dropColumn('variant_of_id');
        });
    }
};
