<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ADR-0036 D7, Amendment 2026-11-27 of core_assessment_question_contents, passages, question_options and
 * question_media: content written with marks (`content_format`, old rows `plain`), an image per choice, and up to
 * five prompt images per question kept in a fixed order.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Two media rows of one owner, role and position would break the new order keys; none exist today, but say so.
        foreach (['question_id', 'passage_id'] as $column) {
            $clash = DB::table('core_assessment_question_media')->whereNotNull($column)
                ->groupBy('customer_id', $column, 'media_role', 'sort_order')->havingRaw('COUNT(*) > 1')->exists();
            if ($clash) {
                throw new RuntimeException("core_assessment_question_media has rows sharing {$column}, media_role and sort_order.");
            }
        }

        Schema::table('core_assessment_question_contents', function (Blueprint $table): void {
            $table->string('content_format', 20)->default('plain')->after('reference_answer');
        });
        Schema::table('core_assessment_passages', function (Blueprint $table): void {
            $table->string('content_format', 20)->default('plain')->after('content');
        });
        Schema::table('core_assessment_question_options', function (Blueprint $table): void {
            $table->unsignedBigInteger('media_file_id')->nullable()->after('option_label');
            $table->index(['customer_id', 'media_file_id'], 'idx_asm_qo_media');
            $table->foreign(['media_file_id', 'customer_id'], 'fk_asm_qo_media')
                ->references(['id', 'customer_id'])->on('media_files')->restrictOnDelete();
        });
        Schema::table('core_assessment_question_media', function (Blueprint $table): void {
            $table->unique(['customer_id', 'question_id', 'media_role', 'sort_order'], 'uk_asm_qm_question_order');
            $table->unique(['customer_id', 'passage_id', 'media_role', 'sort_order'], 'uk_asm_qm_passage_order');
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE core_assessment_question_contents
                ADD CONSTRAINT chk_asm_qc_format CHECK (content_format IN ('plain','markup'))");
            DB::statement("ALTER TABLE core_assessment_passages
                ADD CONSTRAINT chk_asm_psg_format CHECK (content_format IN ('plain','markup'))");
        }
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE core_assessment_question_contents DROP CONSTRAINT chk_asm_qc_format');
            DB::statement('ALTER TABLE core_assessment_passages DROP CONSTRAINT chk_asm_psg_format');
        }

        Schema::table('core_assessment_question_media', function (Blueprint $table): void {
            $table->dropUnique('uk_asm_qm_question_order');
            $table->dropUnique('uk_asm_qm_passage_order');
        });
        Schema::table('core_assessment_question_options', function (Blueprint $table): void {
            $table->dropForeign('fk_asm_qo_media');
            $table->dropIndex('idx_asm_qo_media');
            $table->dropColumn('media_file_id');
        });
        Schema::table('core_assessment_passages', function (Blueprint $table): void {
            $table->dropColumn('content_format');
        });
        Schema::table('core_assessment_question_contents', function (Blueprint $table): void {
            $table->dropColumn('content_format');
        });
    }
};
