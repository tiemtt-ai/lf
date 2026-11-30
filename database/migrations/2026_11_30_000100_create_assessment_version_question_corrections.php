<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ADR-0036 Amendment 1.8 (D9.6): sửa đáp án của một câu trong phiên bản đề — the new table
 * core_assessment_version_question_corrections (the correction stands beside the frozen snapshot, which never
 * changes) and, on core_assessment_gradings, the type `key_correction` with `correction_id` for the scores it changed.
 * Existing gradings satisfy the new CHECKs as they are.
 */
return new class extends Migration
{
    public function up(): void
    {
        $sqlite = DB::getDriverName() === 'sqlite';

        Schema::create('core_assessment_version_question_corrections', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('quiz_version_id');
            $table->unsignedBigInteger('quiz_version_question_id');
            $table->string('correction_type', 20);
            $table->json('correct_answer')->nullable();
            $table->string('reason', 500);
            $table->boolean('is_current')->default(true);
            $table->unsignedTinyInteger('current_flag')->nullable()->storedAs('CASE WHEN is_current = 1 THEN 1 END');
            $table->timestamp('applied_at')->nullable();
            $table->unsignedInteger('changed_count')->default(0);
            $table->unsignedInteger('kept_count')->default(0);
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            $table->unique(['customer_id', 'quiz_version_question_id', 'current_flag'], 'uk_asm_vqc_current');
            $table->index(['customer_id', 'quiz_version_id'], 'idx_asm_vqc_version');
            $table->unique(['id', 'customer_id'], 'uk_asm_vqc_tenant');
            $table->foreign('customer_id', 'fk_asm_vqc_customer')->references('id')->on('saas_customers')->restrictOnDelete();
            $table->foreign(['quiz_version_id', 'customer_id'], 'fk_asm_vqc_version')
                ->references(['id', 'customer_id'])->on('core_assessment_quiz_versions')->restrictOnDelete();
            $table->foreign(['quiz_version_question_id', 'customer_id'], 'fk_asm_vqc_question')
                ->references(['id', 'customer_id'])->on('core_assessment_quiz_version_questions')->restrictOnDelete();
            $table->foreign('created_by', 'fk_asm_vqc_creator')->references('id')->on('users')->restrictOnDelete();
        });

        Schema::table('core_assessment_gradings', function (Blueprint $table): void {
            $table->unsignedBigInteger('correction_id')->nullable()->after('grader_user_id');
            $table->index(['customer_id', 'correction_id'], 'idx_asm_grd_correction');
        });

        if ($sqlite) {
            return;
        }

        Schema::table('core_assessment_gradings', function (Blueprint $table): void {
            $table->foreign(['correction_id', 'customer_id'], 'fk_asm_grd_correction')
                ->references(['id', 'customer_id'])->on('core_assessment_version_question_corrections')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE core_assessment_version_question_corrections
            ADD CONSTRAINT chk_asm_vqc_type CHECK (correction_type IN ('full_credit','answer_key')),
            ADD CONSTRAINT chk_asm_vqc_answer CHECK ((correction_type = 'answer_key') = (correct_answer IS NOT NULL)),
            ADD CONSTRAINT chk_asm_vqc_reason CHECK (CHAR_LENGTH(reason) >= 5)");
        DB::statement('ALTER TABLE core_assessment_gradings DROP CONSTRAINT chk_asm_grd_type, DROP CONSTRAINT chk_asm_grd_grader');
        DB::statement("ALTER TABLE core_assessment_gradings
            ADD CONSTRAINT chk_asm_grd_type CHECK (grading_type IN ('teacher','system_auto','key_correction')),
            ADD CONSTRAINT chk_asm_grd_grader CHECK ((grading_type = 'system_auto') = (grader_user_id IS NULL)),
            ADD CONSTRAINT chk_asm_grd_correction CHECK ((grading_type = 'key_correction') = (correction_id IS NOT NULL))");
    }

    public function down(): void
    {
        if (DB::table('core_assessment_version_question_corrections')->exists()) {
            throw new RuntimeException('Rollback refused: answer key corrections exist; the scores they changed have no place in the old schema.');
        }

        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE core_assessment_gradings
                DROP CONSTRAINT chk_asm_grd_correction, DROP CONSTRAINT chk_asm_grd_type, DROP CONSTRAINT chk_asm_grd_grader');
            DB::statement("ALTER TABLE core_assessment_gradings
                ADD CONSTRAINT chk_asm_grd_type CHECK (grading_type IN ('teacher','system_auto')),
                ADD CONSTRAINT chk_asm_grd_grader CHECK ((grading_type = 'teacher') = (grader_user_id IS NOT NULL))");
            Schema::table('core_assessment_gradings', fn (Blueprint $table) => $table->dropForeign('fk_asm_grd_correction'));
        }
        Schema::table('core_assessment_gradings', function (Blueprint $table): void {
            $table->dropIndex('idx_asm_grd_correction');
            $table->dropColumn('correction_id');
        });
        Schema::dropIfExists('core_assessment_version_question_corrections');
    }
};
