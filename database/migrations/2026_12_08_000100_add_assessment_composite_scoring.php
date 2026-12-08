<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ADR-0036 Amendment 1.20 (D5.11–D5.13, đợt 3F): how a Bài thi tổ hợp counts its points. Each stage scores by its raw
 * points, a proportional conversion or a conversion table, and may have a failing mark (điểm liệt); the composite adds
 * or averages its stages and may round the total. Existing rows keep their results: a stage with converted points is
 * proportional, any other raw; composites add without rounding; no attempt is counted again.
 */
return new class extends Migration
{
    private const STAGE_TABLES = ['core_assessment_quiz_stages' => 'qs', 'core_assessment_quiz_version_stages' => 'qvs'];

    private const QUIZ_TABLES = ['core_assessment_quizzes' => 'quiz', 'core_assessment_quiz_versions' => 'qv'];

    public function up(): void
    {
        foreach (array_keys(self::STAGE_TABLES) as $table) {
            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->string('score_method', 20)->default('raw')->after('converted_points');
                $blueprint->json('score_table')->nullable()->after('score_method');
                $blueprint->decimal('eliminatory_score', 10, 2)->nullable()->after('score_table');
            });
            DB::table($table)->whereNotNull('converted_points')->update(['score_method' => 'proportional']);
        }
        Schema::table('core_assessment_quizzes', function (Blueprint $blueprint): void {
            $blueprint->string('total_method', 20)->nullable()->after('quiz_kind');
            $blueprint->decimal('total_rounding', 3, 2)->nullable()->after('total_method');
        });
        Schema::table('core_assessment_quiz_versions', function (Blueprint $blueprint): void {
            $blueprint->string('total_method', 20)->nullable()->after('total_points');
            $blueprint->decimal('total_rounding', 3, 2)->nullable()->after('total_method');
        });
        DB::table('core_assessment_quizzes')->where('quiz_kind', 'composite')->update(['total_method' => 'sum']);
        DB::table('core_assessment_quiz_versions')
            ->whereIn('quiz_id', DB::table('core_assessment_quizzes')->where('quiz_kind', 'composite')->select('id'))
            ->update(['total_method' => 'sum']);
        Schema::table('core_assessment_attempt_stages', function (Blueprint $blueprint): void {
            $blueprint->boolean('is_eliminated')->nullable()->after('max_score');
        });

        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        foreach (self::STAGE_TABLES as $table => $alias) {
            DB::statement("ALTER TABLE {$table} DROP CONSTRAINT chk_asm_{$alias}_elective_points");
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT chk_asm_{$alias}_score_method CHECK (score_method IN ('raw','proportional','table'))");
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT chk_asm_{$alias}_method_points CHECK ((score_method = 'proportional') = (converted_points IS NOT NULL))");
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT chk_asm_{$alias}_method_table CHECK ((score_method = 'table') = (score_table IS NOT NULL))");
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT chk_asm_{$alias}_elective_method CHECK (choose_count IS NULL OR score_method <> 'raw')");
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT chk_asm_{$alias}_eliminatory CHECK (eliminatory_score IS NULL OR eliminatory_score >= 0)");
        }
        foreach (self::QUIZ_TABLES as $table => $alias) {
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT chk_asm_{$alias}_total_method CHECK (total_method IS NULL OR total_method IN ('sum','average'))");
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT chk_asm_{$alias}_total_rounding CHECK (total_rounding IS NULL OR total_rounding IN (0.25, 0.50, 1.00))");
        }
        DB::statement('ALTER TABLE core_assessment_attempt_stages ADD CONSTRAINT chk_asm_ats_eliminated CHECK (is_eliminated IS NULL OR is_eliminated IN (0,1))');
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE core_assessment_attempt_stages DROP CONSTRAINT chk_asm_ats_eliminated');
            foreach (self::QUIZ_TABLES as $table => $alias) {
                DB::statement("ALTER TABLE {$table} DROP CONSTRAINT chk_asm_{$alias}_total_method");
                DB::statement("ALTER TABLE {$table} DROP CONSTRAINT chk_asm_{$alias}_total_rounding");
            }
            foreach (self::STAGE_TABLES as $table => $alias) {
                foreach (['score_method', 'method_points', 'method_table', 'elective_method', 'eliminatory'] as $check) {
                    DB::statement("ALTER TABLE {$table} DROP CONSTRAINT chk_asm_{$alias}_{$check}");
                }
            }
        }
        // A table stage has no converted points to fall back on: the old rule needs them on an elective stage.
        foreach (array_keys(self::STAGE_TABLES) as $table) {
            DB::table($table)->whereNotNull('choose_count')->whereNull('converted_points')->update(['converted_points' => 1]);
        }
        Schema::table('core_assessment_attempt_stages', fn (Blueprint $blueprint) => $blueprint->dropColumn('is_eliminated'));
        Schema::table('core_assessment_quiz_versions', fn (Blueprint $blueprint) => $blueprint->dropColumn(['total_method', 'total_rounding']));
        Schema::table('core_assessment_quizzes', fn (Blueprint $blueprint) => $blueprint->dropColumn(['total_method', 'total_rounding']));
        foreach (array_keys(self::STAGE_TABLES) as $table) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropColumn(['score_method', 'score_table', 'eliminatory_score']));
        }
        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE core_assessment_quiz_stages ADD CONSTRAINT chk_asm_qs_elective_points CHECK (choose_count IS NULL OR converted_points IS NOT NULL)');
            DB::statement('ALTER TABLE core_assessment_quiz_version_stages ADD CONSTRAINT chk_asm_qvs_elective_points CHECK (choose_count IS NULL OR converted_points IS NOT NULL)');
        }
    }
};
