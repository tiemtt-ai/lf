<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ADR-0040 (D6): Ngân hàng chung của trung tâm. A lone question or a passage (with its child questions) may be shared
 * with every teacher of the tenant; who turned it on and when are kept while it is shared. Existing rows stay private.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['core_assessment_questions' => ['q', 'questions'], 'core_assessment_passages' => ['p', 'passages']] as $table => [$short, $plural]) {
            Schema::table($table, function (Blueprint $blueprint) use ($short, $plural): void {
                $blueprint->boolean('is_shared')->default(false)->after('status');
                $blueprint->unsignedBigInteger('shared_by')->nullable()->after('is_shared');
                $blueprint->timestamp('shared_at')->nullable()->after('shared_by');
                $blueprint->index(['customer_id', 'is_shared', 'status'], 'idx_asm_'.$plural.'_shared');
                $blueprint->foreign('shared_by', 'fk_asm_'.$short.'_shared_by')->references('id')->on('users')->restrictOnDelete();
            });
        }

        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE core_assessment_questions
                ADD CONSTRAINT chk_asm_question_shared_lone CHECK (is_shared = false OR passage_id IS NULL),
                ADD CONSTRAINT chk_asm_question_shared_stamp CHECK ((is_shared = true) = (shared_at IS NOT NULL) AND (shared_at IS NULL) = (shared_by IS NULL))');
            DB::statement('ALTER TABLE core_assessment_passages
                ADD CONSTRAINT chk_asm_passage_shared_stamp CHECK ((is_shared = true) = (shared_at IS NOT NULL) AND (shared_at IS NULL) = (shared_by IS NULL))');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE core_assessment_questions DROP CONSTRAINT chk_asm_question_shared_lone, DROP CONSTRAINT chk_asm_question_shared_stamp');
            DB::statement('ALTER TABLE core_assessment_passages DROP CONSTRAINT chk_asm_passage_shared_stamp');
        }
        foreach (['core_assessment_questions' => ['q', 'questions'], 'core_assessment_passages' => ['p', 'passages']] as $table => [$short, $plural]) {
            Schema::table($table, function (Blueprint $blueprint) use ($short, $plural): void {
                $blueprint->dropForeign('fk_asm_'.$short.'_shared_by');
                $blueprint->dropIndex('idx_asm_'.$plural.'_shared');
                $blueprint->dropColumn(['is_shared', 'shared_by', 'shared_at']);
            });
        }
    }
};
