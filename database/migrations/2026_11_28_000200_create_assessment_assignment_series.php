<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ADR-0036 Amendment 1.4 (đợt 3C-1), giao lặp lại theo tuần (D4.7): core_assessment_assignment_series.md, and
 * `series_id` / `series_date` of core_assessment_quiz_assignments (Amendment D4.7). Existing assignments get NULL.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('core_assessment_assignment_series', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('quiz_id');
            $table->unsignedBigInteger('cohort_id');
            $table->unsignedTinyInteger('weekdays');
            $table->time('open_time');
            $table->unsignedInteger('due_after_minutes')->nullable();
            $table->boolean('lock_after_due')->default(false);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->timestamp('next_opens_at')->nullable();
            $table->string('status', 20)->default('active');
            $table->string('stop_reason', 30)->nullable();
            $table->string('note', 500)->nullable();
            $table->unsignedBigInteger('created_by');
            $table->timestamp('stopped_at')->nullable();
            $table->unsignedBigInteger('stopped_by')->nullable();
            $table->timestamps();

            $table->unique(['id', 'customer_id'], 'uk_asm_as_tenant');
            $table->index(['status', 'next_opens_at'], 'idx_asm_as_due');
            $table->index(['customer_id', 'quiz_id', 'status'], 'idx_asm_as_quiz');
            $table->index(['customer_id', 'cohort_id', 'status'], 'idx_asm_as_cohort');
            $table->foreign('customer_id', 'fk_asm_as_customer')->references('id')->on('saas_customers')->restrictOnDelete();
            $table->foreign(['quiz_id', 'customer_id'], 'fk_asm_as_quiz')
                ->references(['id', 'customer_id'])->on('core_assessment_quizzes')->restrictOnDelete();
            $table->foreign(['cohort_id', 'customer_id'], 'fk_asm_as_cohort')
                ->references(['id', 'customer_id'])->on('core_course_cohorts')->restrictOnDelete();
            $table->foreign('created_by', 'fk_asm_as_created_by')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('stopped_by', 'fk_asm_as_stopped_by')->references('id')->on('users')->restrictOnDelete();
        });

        Schema::table('core_assessment_quiz_assignments', function (Blueprint $table): void {
            $table->unsignedBigInteger('series_id')->nullable()->after('note');
            $table->date('series_date')->nullable()->after('series_id');
            $table->unique(['customer_id', 'series_id', 'series_date'], 'uk_asm_qa_series');
        });

        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        Schema::table('core_assessment_quiz_assignments', function (Blueprint $table): void {
            $table->foreign(['series_id', 'customer_id'], 'fk_asm_qa_series')
                ->references(['id', 'customer_id'])->on('core_assessment_assignment_series')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE core_assessment_assignment_series
            ADD CONSTRAINT chk_asm_as_weekdays CHECK (weekdays BETWEEN 1 AND 127),
            ADD CONSTRAINT chk_asm_as_due CHECK (due_after_minutes IS NULL OR due_after_minutes BETWEEN 15 AND 43200),
            ADD CONSTRAINT chk_asm_as_lock CHECK (lock_after_due = 0 OR due_after_minutes IS NOT NULL),
            ADD CONSTRAINT chk_asm_as_dates CHECK (ends_on >= starts_on AND DATEDIFF(ends_on, starts_on) <= 366),
            ADD CONSTRAINT chk_asm_as_status CHECK (status IN ('active','stopped','finished')),
            ADD CONSTRAINT chk_asm_as_next CHECK ((status = 'active') = (next_opens_at IS NOT NULL)),
            ADD CONSTRAINT chk_asm_as_stopped CHECK ((status = 'stopped') = (stopped_at IS NOT NULL AND stop_reason IS NOT NULL)),
            ADD CONSTRAINT chk_asm_as_reason CHECK (stop_reason IS NULL OR stop_reason IN ('manual','quiz_unavailable','cohort_inactive','no_permission','invalid_window')),
            ADD CONSTRAINT chk_asm_as_stopped_by CHECK (stopped_by IS NULL OR stop_reason = 'manual')");
        DB::statement("ALTER TABLE core_assessment_quiz_assignments
            ADD CONSTRAINT chk_asm_qa_series CHECK ((series_id IS NULL) = (series_date IS NULL)),
            ADD CONSTRAINT chk_asm_qa_series_target CHECK (series_id IS NULL OR target_type = 'cohort')");
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE core_assessment_quiz_assignments DROP CONSTRAINT chk_asm_qa_series, DROP CONSTRAINT chk_asm_qa_series_target');
            Schema::table('core_assessment_quiz_assignments', function (Blueprint $table): void {
                $table->dropForeign('fk_asm_qa_series');
            });
        }
        Schema::table('core_assessment_quiz_assignments', function (Blueprint $table): void {
            $table->dropUnique('uk_asm_qa_series');
            $table->dropColumn(['series_id', 'series_date']);
        });
        Schema::dropIfExists('core_assessment_assignment_series');
    }
};
