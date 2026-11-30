<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ADR-0036 D4 (đợt 4), Lượt giao: core_assessment_quiz_assignments.md, and Amendment D4 of
 * core_assessment_quiz_registrations.md (source `assigned`, `assignment_id`, one active registration per quiz counted
 * apart for each assignment). Existing registrations keep their values; `granted` stays for them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('core_assessment_quiz_assignments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('quiz_id');
            $table->unsignedBigInteger('quiz_version_id');
            $table->string('target_type', 20);
            $table->unsignedBigInteger('cohort_id')->nullable();
            $table->timestamp('opens_at');
            $table->timestamp('due_at')->nullable();
            $table->boolean('lock_after_due')->default(false);
            $table->string('status', 20)->default('active');
            $table->unsignedBigInteger('assigned_by');
            $table->timestamp('cancelled_at')->nullable();
            $table->unsignedBigInteger('cancelled_by')->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamps();

            $table->unique(['id', 'customer_id'], 'uk_asm_qa_tenant');
            $table->index(['customer_id', 'quiz_id', 'status'], 'idx_asm_qa_quiz');
            $table->index(['customer_id', 'cohort_id', 'status'], 'idx_asm_qa_cohort');
            $table->index(['customer_id', 'assigned_by'], 'idx_asm_qa_assigned_by');
            $table->foreign('customer_id', 'fk_asm_qa_customer')->references('id')->on('saas_customers')->restrictOnDelete();
            $table->foreign(['quiz_id', 'customer_id'], 'fk_asm_qa_quiz')
                ->references(['id', 'customer_id'])->on('core_assessment_quizzes')->restrictOnDelete();
            $table->foreign(['quiz_version_id', 'customer_id'], 'fk_asm_qa_version')
                ->references(['id', 'customer_id'])->on('core_assessment_quiz_versions')->restrictOnDelete();
            $table->foreign(['cohort_id', 'customer_id'], 'fk_asm_qa_cohort')
                ->references(['id', 'customer_id'])->on('core_course_cohorts')->restrictOnDelete();
            $table->foreign('assigned_by', 'fk_asm_qa_assigned_by')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('cancelled_by', 'fk_asm_qa_cancelled_by')->references('id')->on('users')->restrictOnDelete();
        });

        $sqlite = DB::getDriverName() === 'sqlite';
        Schema::table('core_assessment_quiz_registrations', function (Blueprint $table) use ($sqlite): void {
            $table->unsignedBigInteger('assignment_id')->nullable()->after('granted_by');
            // SQLite cannot add a stored generated column to an existing table; a virtual one indexes the same.
            $sqlite
                ? $table->unsignedBigInteger('assignment_key')->virtualAs('COALESCE(assignment_id, 0)')
                : $table->unsignedBigInteger('assignment_key')->storedAs('COALESCE(assignment_id, 0)')->after('active_flag');
        });
        Schema::table('core_assessment_quiz_registrations', function (Blueprint $table): void {
            $table->dropUnique('uk_asm_reg_active');
        });
        Schema::table('core_assessment_quiz_registrations', function (Blueprint $table): void {
            $table->unique(['customer_id', 'quiz_id', 'student_id', 'assignment_key', 'active_flag'], 'uk_asm_reg_active');
            $table->index(['customer_id', 'assignment_id', 'status'], 'idx_asm_reg_assignment');
        });

        if ($sqlite) {
            return;
        }

        Schema::table('core_assessment_quiz_registrations', function (Blueprint $table): void {
            $table->foreign(['assignment_id', 'customer_id'], 'fk_asm_reg_assignment')
                ->references(['id', 'customer_id'])->on('core_assessment_quiz_assignments')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE core_assessment_quiz_assignments
            ADD CONSTRAINT chk_asm_qa_target CHECK (target_type IN ('cohort','students')),
            ADD CONSTRAINT chk_asm_qa_cohort CHECK ((target_type = 'cohort') = (cohort_id IS NOT NULL)),
            ADD CONSTRAINT chk_asm_qa_window CHECK (due_at IS NULL OR due_at > opens_at),
            ADD CONSTRAINT chk_asm_qa_lock CHECK (lock_after_due = 0 OR due_at IS NOT NULL),
            ADD CONSTRAINT chk_asm_qa_status CHECK (status IN ('active','cancelled')),
            ADD CONSTRAINT chk_asm_qa_cancelled CHECK ((status = 'cancelled') = (cancelled_at IS NOT NULL))");
        DB::statement("ALTER TABLE core_assessment_quiz_registrations
            DROP CONSTRAINT chk_asm_reg_source,
            ADD CONSTRAINT chk_asm_reg_source CHECK (source IN ('self_registered','granted','assigned')),
            ADD CONSTRAINT chk_asm_reg_assigned CHECK ((source = 'assigned') = (assignment_id IS NOT NULL))");
    }

    public function down(): void
    {
        if (DB::table('core_assessment_quiz_registrations')->whereNotNull('assignment_id')->exists()
            || DB::table('core_assessment_quiz_assignments')->exists()) {
            throw new RuntimeException('Rollback refused: assignments (Lượt giao) exist; their registrations have no place in the old schema.');
        }

        $sqlite = DB::getDriverName() === 'sqlite';
        if (! $sqlite) {
            DB::statement("ALTER TABLE core_assessment_quiz_registrations
                DROP CONSTRAINT chk_asm_reg_assigned,
                DROP CONSTRAINT chk_asm_reg_source,
                ADD CONSTRAINT chk_asm_reg_source CHECK (source IN ('self_registered','granted'))");
            Schema::table('core_assessment_quiz_registrations', function (Blueprint $table): void {
                $table->dropForeign('fk_asm_reg_assignment');
                $table->dropIndex('fk_asm_reg_assignment');
            });
        }
        Schema::table('core_assessment_quiz_registrations', function (Blueprint $table): void {
            $table->dropIndex('idx_asm_reg_assignment');
            $table->dropUnique('uk_asm_reg_active');
        });
        Schema::table('core_assessment_quiz_registrations', function (Blueprint $table): void {
            $table->unique(['customer_id', 'quiz_id', 'student_id', 'active_flag'], 'uk_asm_reg_active');
        });
        Schema::table('core_assessment_quiz_registrations', function (Blueprint $table): void {
            $table->dropColumn(['assignment_key', 'assignment_id']);
        });
        Schema::dropIfExists('core_assessment_quiz_assignments');
    }
};
