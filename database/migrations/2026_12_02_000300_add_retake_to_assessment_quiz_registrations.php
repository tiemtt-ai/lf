<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ADR-0036 Amendment 1.15 (D4.16), core_assessment_quiz_registrations Amendment 2026-12-02: Cho làm lại gives one student
 * of a Lượt giao one more attempt (`extra_attempts`) and, when the assignment has a due / closing time, a later one of
 * their own (`personal_due_at`, only on an assigned registration).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('core_assessment_quiz_registrations', function (Blueprint $table): void {
            $table->unsignedSmallInteger('extra_attempts')->default(0)->after('attempts_used');
            $table->timestamp('personal_due_at')->nullable()->after('extra_attempts');
        });
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::unprepared('ALTER TABLE core_assessment_quiz_registrations ADD CONSTRAINT chk_asm_reg_personal_due
                CHECK (personal_due_at IS NULL OR assignment_id IS NOT NULL)');
        }
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::unprepared('ALTER TABLE core_assessment_quiz_registrations DROP CONSTRAINT chk_asm_reg_personal_due');
        }
        Schema::table('core_assessment_quiz_registrations', function (Blueprint $table): void {
            $table->dropColumn(['extra_attempts', 'personal_due_at']);
        });
    }
};
