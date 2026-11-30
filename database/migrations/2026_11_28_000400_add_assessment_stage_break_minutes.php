<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ADR-0036 Amendment 1.5, D5.9 (đợt 3D-1): giờ nghỉ sau từng chặng of a Bài thi tổ hợp, on the draft stages and the
 * frozen version stages. Existing rows get 0: no break, nothing changes for attempts already made.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('core_assessment_quiz_stages', function (Blueprint $table): void {
            $table->unsignedSmallInteger('break_minutes')->default(0)->after('duration_minutes');
        });
        Schema::table('core_assessment_quiz_version_stages', function (Blueprint $table): void {
            $table->unsignedSmallInteger('break_minutes')->default(0)->after('duration_minutes');
        });

        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        DB::statement('ALTER TABLE core_assessment_quiz_stages ADD CONSTRAINT chk_asm_qs_break CHECK (break_minutes BETWEEN 0 AND 60)');
        DB::statement('ALTER TABLE core_assessment_quiz_version_stages ADD CONSTRAINT chk_asm_qvs_break CHECK (break_minutes BETWEEN 0 AND 60)');
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE core_assessment_quiz_stages DROP CONSTRAINT chk_asm_qs_break');
            DB::statement('ALTER TABLE core_assessment_quiz_version_stages DROP CONSTRAINT chk_asm_qvs_break');
        }
        Schema::table('core_assessment_quiz_stages', fn (Blueprint $table) => $table->dropColumn('break_minutes'));
        Schema::table('core_assessment_quiz_version_stages', fn (Blueprint $table) => $table->dropColumn('break_minutes'));
    }
};
