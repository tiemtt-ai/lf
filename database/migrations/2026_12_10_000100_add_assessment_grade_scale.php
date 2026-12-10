<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ADR-0036 Amendment 1.22 (D9.8): Xếp loại. A quiz (and its published version) may carry a grade scale, rows "Từ điểm →
 * Xếp loại"; a graded attempt keeps the label its total reached. Existing rows stay NULL: no scale, no label, nothing
 * counted again. The JSON shape and its rules are checked by the application (CompositeScoring-like `GradeScale`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('core_assessment_quizzes', function (Blueprint $blueprint): void {
            $blueprint->json('grade_scale')->nullable()->after('total_rounding');
        });
        Schema::table('core_assessment_quiz_versions', function (Blueprint $blueprint): void {
            $blueprint->json('grade_scale')->nullable()->after('total_rounding');
        });
        Schema::table('core_assessment_attempts', function (Blueprint $blueprint): void {
            $blueprint->string('grade_label', 50)->nullable()->after('passed');
        });
    }

    public function down(): void
    {
        Schema::table('core_assessment_attempts', fn (Blueprint $blueprint) => $blueprint->dropColumn('grade_label'));
        Schema::table('core_assessment_quiz_versions', fn (Blueprint $blueprint) => $blueprint->dropColumn('grade_scale'));
        Schema::table('core_assessment_quizzes', fn (Blueprint $blueprint) => $blueprint->dropColumn('grade_scale'));
    }
};
