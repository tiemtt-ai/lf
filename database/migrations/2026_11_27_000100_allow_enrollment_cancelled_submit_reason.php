<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * core_assessment_attempts Amendment 2026-11-27: a course attempt left open when its Enrollment is cancelled ends with
 * `submit_reason = enrollment_cancelled` (untimed attempts never reached a timeout). Only the CHECK widens.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }
        DB::unprepared('ALTER TABLE core_assessment_attempts DROP CONSTRAINT chk_asm_att_reason');
        DB::unprepared("ALTER TABLE core_assessment_attempts ADD CONSTRAINT chk_asm_att_reason
            CHECK (submit_reason IS NULL OR submit_reason IN ('student','timeout','enrollment_cancelled'))");
    }

    public function down(): void
    {
        DB::table('core_assessment_attempts')->where('submit_reason', 'enrollment_cancelled')->update(['submit_reason' => 'student']);
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }
        DB::unprepared('ALTER TABLE core_assessment_attempts DROP CONSTRAINT chk_asm_att_reason');
        DB::unprepared("ALTER TABLE core_assessment_attempts ADD CONSTRAINT chk_asm_att_reason
            CHECK (submit_reason IS NULL OR submit_reason IN ('student','timeout'))");
    }
};
