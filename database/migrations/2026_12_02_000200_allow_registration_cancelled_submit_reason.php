<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ADR-0036 Amendment 1.13 (D4.15), core_assessment_attempts and core_assessment_attempt_stages Amendment 2026-12-02: an
 * attempt (and a stage of a Bài thi tổ hợp) still open when its registration is cancelled, alone or with its Lượt
 * giao, ends with `submit_reason = registration_cancelled`. The two CHECKs widen, and so does the attempt's column
 * (VARCHAR 20 → 30, as the stage's): the new value has 22 characters.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('core_assessment_attempts', function (Blueprint $table): void {
            $table->string('submit_reason', 30)->nullable()->change();
        });
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }
        DB::unprepared('ALTER TABLE core_assessment_attempts DROP CONSTRAINT chk_asm_att_reason');
        DB::unprepared("ALTER TABLE core_assessment_attempts ADD CONSTRAINT chk_asm_att_reason
            CHECK (submit_reason IS NULL OR submit_reason IN ('student','timeout','enrollment_cancelled','registration_cancelled'))");
        DB::unprepared('ALTER TABLE core_assessment_attempt_stages DROP CONSTRAINT chk_asm_ats_reason');
        DB::unprepared("ALTER TABLE core_assessment_attempt_stages ADD CONSTRAINT chk_asm_ats_reason
            CHECK (submit_reason IS NULL OR submit_reason IN ('student','timeout','enrollment_cancelled','examiner','absent','registration_cancelled'))");
    }

    public function down(): void
    {
        DB::table('core_assessment_attempts')->where('submit_reason', 'registration_cancelled')->update(['submit_reason' => 'student']);
        DB::table('core_assessment_attempt_stages')->where('submit_reason', 'registration_cancelled')->update(['submit_reason' => 'student']);
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::unprepared('ALTER TABLE core_assessment_attempts DROP CONSTRAINT chk_asm_att_reason');
            DB::unprepared("ALTER TABLE core_assessment_attempts ADD CONSTRAINT chk_asm_att_reason
                CHECK (submit_reason IS NULL OR submit_reason IN ('student','timeout','enrollment_cancelled'))");
            DB::unprepared('ALTER TABLE core_assessment_attempt_stages DROP CONSTRAINT chk_asm_ats_reason');
            DB::unprepared("ALTER TABLE core_assessment_attempt_stages ADD CONSTRAINT chk_asm_ats_reason
                CHECK (submit_reason IS NULL OR submit_reason IN ('student','timeout','enrollment_cancelled','examiner','absent'))");
        }
        Schema::table('core_assessment_attempts', function (Blueprint $table): void {
            $table->string('submit_reason', 20)->nullable()->change();
        });
    }
};
