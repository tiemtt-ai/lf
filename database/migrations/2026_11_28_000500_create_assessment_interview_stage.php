<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ADR-0038 (đợt 3D-3 of ADR-0036): chặng Nói hẹn giờ of a Bài thi tổ hợp. A stage is `timed` (as before) or
 * `interview`; an attempt's interview stage has its own due time; ca hỏi thi and the bookings of students in them.
 * Docs: core_assessment_quiz_stages.md, core_assessment_quiz_version_stages.md, core_assessment_attempt_stages.md
 * (Amendment ADR-0038), core_assessment_interview_slots.md, core_assessment_interview_bookings.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['core_assessment_quiz_stages', 'core_assessment_quiz_version_stages'] as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->string('stage_mode', 20)->default('timed')->after('break_minutes');
                $table->unsignedTinyInteger('interview_due_days')->nullable()->after('stage_mode');
            });
        }
        Schema::table('core_assessment_attempt_stages', function (Blueprint $table): void {
            $table->timestamp('interview_due_at')->nullable()->after('deadline_at');
            $table->index(['customer_id', 'status', 'interview_due_at'], 'idx_asm_ats_interview_due');
        });

        Schema::create('core_assessment_interview_slots', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('quiz_id');
            $table->unsignedBigInteger('examiner_id');
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->unsignedSmallInteger('capacity')->default(1);
            $table->string('place_type', 20);
            $table->string('place', 255)->nullable();
            $table->string('meeting_url', 500)->nullable();
            $table->string('note', 500)->nullable();
            $table->string('status', 20)->default('open');
            $table->timestamp('cancelled_at')->nullable();
            $table->unsignedBigInteger('cancelled_by')->nullable();
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            $table->unique(['id', 'customer_id'], 'uk_asm_is_tenant');
            $table->index(['customer_id', 'quiz_id', 'status', 'starts_at'], 'idx_asm_is_quiz');
            $table->index(['customer_id', 'examiner_id', 'starts_at'], 'idx_asm_is_examiner');
            $table->index(['status', 'starts_at'], 'idx_asm_is_starts');
            $table->foreign('customer_id', 'fk_asm_is_customer')->references('id')->on('saas_customers')->restrictOnDelete();
            $table->foreign(['quiz_id', 'customer_id'], 'fk_asm_is_quiz')
                ->references(['id', 'customer_id'])->on('core_assessment_quizzes')->restrictOnDelete();
            $table->foreign('examiner_id', 'fk_asm_is_examiner')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('cancelled_by', 'fk_asm_is_cancelled_by')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('created_by', 'fk_asm_is_created_by')->references('id')->on('users')->restrictOnDelete();
        });

        Schema::create('core_assessment_interview_bookings', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('slot_id');
            $table->unsignedBigInteger('attempt_stage_id');
            $table->unsignedBigInteger('student_id');
            $table->string('status', 20)->default('booked');
            // One booked row per stage (uk_asm_ib_active); NULL for the others, which never clash.
            $table->unsignedTinyInteger('active_flag')->nullable()->storedAs("CASE WHEN status = 'booked' THEN 1 ELSE NULL END");
            $table->timestamp('booked_at');
            $table->unsignedBigInteger('booked_by');
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 30)->nullable();
            $table->timestamp('recorded_at')->nullable();
            $table->unsignedBigInteger('recorded_by')->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();

            $table->unique(['id', 'customer_id'], 'uk_asm_ib_tenant');
            $table->unique(['customer_id', 'attempt_stage_id', 'active_flag'], 'uk_asm_ib_active');
            $table->index(['customer_id', 'slot_id', 'status'], 'idx_asm_ib_slot');
            $table->index(['customer_id', 'student_id', 'status'], 'idx_asm_ib_student');
            $table->index(['status', 'reminded_at'], 'idx_asm_ib_remind');
            $table->foreign('customer_id', 'fk_asm_ib_customer')->references('id')->on('saas_customers')->restrictOnDelete();
            $table->foreign(['slot_id', 'customer_id'], 'fk_asm_ib_slot')
                ->references(['id', 'customer_id'])->on('core_assessment_interview_slots')->restrictOnDelete();
            $table->foreign(['attempt_stage_id', 'customer_id'], 'fk_asm_ib_stage')
                ->references(['id', 'customer_id'])->on('core_assessment_attempt_stages')->restrictOnDelete();
            $table->foreign('student_id', 'fk_asm_ib_student')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('booked_by', 'fk_asm_ib_booked_by')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('recorded_by', 'fk_asm_ib_recorded_by')->references('id')->on('users')->restrictOnDelete();
        });

        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        foreach (['core_assessment_quiz_stages' => 'chk_asm_qs', 'core_assessment_quiz_version_stages' => 'chk_asm_qvs'] as $table => $prefix) {
            DB::statement("ALTER TABLE {$table}
                ADD CONSTRAINT {$prefix}_mode CHECK (stage_mode IN ('timed','interview')),
                ADD CONSTRAINT {$prefix}_interview CHECK ((stage_mode = 'interview') = (interview_due_days IS NOT NULL)),
                ADD CONSTRAINT {$prefix}_due_days CHECK (interview_due_days IS NULL OR interview_due_days BETWEEN 1 AND 60),
                ADD CONSTRAINT {$prefix}_interview_shape CHECK (stage_mode = 'timed' OR (choose_count IS NULL AND break_minutes = 0 AND duration_minutes <= 120))");
        }
        DB::statement('ALTER TABLE core_assessment_attempt_stages DROP CONSTRAINT chk_asm_ats_reason');
        DB::statement("ALTER TABLE core_assessment_attempt_stages ADD CONSTRAINT chk_asm_ats_reason
            CHECK (submit_reason IS NULL OR submit_reason IN ('student','timeout','enrollment_cancelled','examiner','absent'))");
        DB::statement("ALTER TABLE core_assessment_interview_slots
            ADD CONSTRAINT chk_asm_is_time CHECK (ends_at > starts_at),
            ADD CONSTRAINT chk_asm_is_capacity CHECK (capacity BETWEEN 1 AND 50),
            ADD CONSTRAINT chk_asm_is_place_type CHECK (place_type IN ('center','online')),
            ADD CONSTRAINT chk_asm_is_place CHECK ((place_type = 'center' AND place IS NOT NULL) OR (place_type = 'online' AND meeting_url IS NOT NULL)),
            ADD CONSTRAINT chk_asm_is_status CHECK (status IN ('open','cancelled')),
            ADD CONSTRAINT chk_asm_is_cancelled CHECK ((status = 'cancelled') = (cancelled_at IS NOT NULL))");
        DB::statement("ALTER TABLE core_assessment_interview_bookings
            ADD CONSTRAINT chk_asm_ib_status CHECK (status IN ('booked','cancelled','done','absent')),
            ADD CONSTRAINT chk_asm_ib_cancelled CHECK ((status = 'cancelled') = (cancelled_at IS NOT NULL)),
            ADD CONSTRAINT chk_asm_ib_reason CHECK (cancel_reason IS NULL OR cancel_reason IN ('student','staff','slot_cancelled','enrollment_cancelled')),
            ADD CONSTRAINT chk_asm_ib_recorded CHECK ((status IN ('done','absent')) = (recorded_at IS NOT NULL))");
    }

    public function down(): void
    {
        Schema::dropIfExists('core_assessment_interview_bookings');
        Schema::dropIfExists('core_assessment_interview_slots');

        $sqlite = DB::getDriverName() === 'sqlite';
        if (! $sqlite) {
            DB::statement('ALTER TABLE core_assessment_attempt_stages DROP CONSTRAINT chk_asm_ats_reason');
            DB::statement("ALTER TABLE core_assessment_attempt_stages ADD CONSTRAINT chk_asm_ats_reason
                CHECK (submit_reason IS NULL OR submit_reason IN ('student','timeout','enrollment_cancelled'))");
            foreach (['core_assessment_quiz_stages' => 'chk_asm_qs', 'core_assessment_quiz_version_stages' => 'chk_asm_qvs'] as $table => $prefix) {
                DB::statement("ALTER TABLE {$table} DROP CONSTRAINT {$prefix}_mode, DROP CONSTRAINT {$prefix}_interview,
                    DROP CONSTRAINT {$prefix}_due_days, DROP CONSTRAINT {$prefix}_interview_shape");
            }
        }
        Schema::table('core_assessment_attempt_stages', function (Blueprint $table): void {
            $table->dropIndex('idx_asm_ats_interview_due');
            $table->dropColumn('interview_due_at');
        });
        foreach (['core_assessment_quiz_stages', 'core_assessment_quiz_version_stages'] as $table) {
            Schema::table($table, fn (Blueprint $table) => $table->dropColumn(['stage_mode', 'interview_due_days']));
        }
    }
};
