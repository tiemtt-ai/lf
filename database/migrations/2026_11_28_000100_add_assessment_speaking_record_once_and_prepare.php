<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ADR-0036 Amendment 1.3 (đợt 3B), thi Nói: chỉ ghi âm một lần (D10.8) — `record_once` on core_assessment_quizzes and
 * _quiz_versions — and thời gian chuẩn bị (D10.9) — `prepare_seconds` on _questions, `prepare_started_at` on _answers.
 * Existing quizzes, versions and questions get 0 / NULL: nothing they do changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['core_assessment_quizzes', 'core_assessment_quiz_versions'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->boolean('record_once')->default(false)->after('shuffle_options');
            });
        }

        Schema::table('core_assessment_questions', function (Blueprint $table): void {
            $table->unsignedSmallInteger('prepare_seconds')->nullable()->after('keep_option_order');
        });

        Schema::table('core_assessment_answers', function (Blueprint $table): void {
            $table->timestamp('prepare_started_at')->nullable()->after('checked_at');
        });

        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        foreach (['core_assessment_quizzes' => 'quiz', 'core_assessment_quiz_versions' => 'qv'] as $name => $prefix) {
            DB::statement("ALTER TABLE {$name} ADD CONSTRAINT chk_asm_{$prefix}_record_once CHECK (record_once IN (0,1))");
        }
        DB::statement("ALTER TABLE core_assessment_questions
            ADD CONSTRAINT chk_asm_q_prepare CHECK (prepare_seconds IS NULL OR (prepare_seconds BETWEEN 5 AND 600 AND question_type = 'speaking'))");
        DB::statement("ALTER TABLE core_assessment_answers
            ADD CONSTRAINT chk_asm_ans_prepare CHECK (prepare_started_at IS NULL OR answer_type = 'audio')");
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE core_assessment_answers DROP CONSTRAINT chk_asm_ans_prepare');
            DB::statement('ALTER TABLE core_assessment_questions DROP CONSTRAINT chk_asm_q_prepare');
            foreach (['core_assessment_quizzes' => 'quiz', 'core_assessment_quiz_versions' => 'qv'] as $name => $prefix) {
                DB::statement("ALTER TABLE {$name} DROP CONSTRAINT chk_asm_{$prefix}_record_once");
            }
        }

        Schema::table('core_assessment_answers', function (Blueprint $table): void {
            $table->dropColumn('prepare_started_at');
        });
        Schema::table('core_assessment_questions', function (Blueprint $table): void {
            $table->dropColumn('prepare_seconds');
        });
        foreach (['core_assessment_quizzes', 'core_assessment_quiz_versions'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->dropColumn('record_once');
            });
        }
    }
};
