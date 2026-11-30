<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ADR-0036 Amendment 1.2 (đợt 3A): trộn thứ tự câu và lựa chọn (D10.6) — `shuffle_questions`, `shuffle_options` on
 * core_assessment_quizzes and _quiz_versions, `keep_option_order` on _questions, `paper_order` on _attempts — and rời
 * trang khi thi (D10.7), the new table core_assessment_attempt_leaves. Existing quizzes, versions and attempts get 0 /
 * NULL: nothing they show changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['core_assessment_quizzes', 'core_assessment_quiz_versions'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->boolean('shuffle_questions')->default(false)->after('listen_limit');
                $table->boolean('shuffle_options')->default(false)->after('shuffle_questions');
            });
        }

        Schema::table('core_assessment_questions', function (Blueprint $table): void {
            $table->boolean('keep_option_order')->default(false)->after('recording_max_seconds');
        });

        Schema::table('core_assessment_attempts', function (Blueprint $table): void {
            $table->json('paper_order')->nullable()->after('passed');
        });

        Schema::create('core_assessment_attempt_leaves', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('attempt_id');
            $table->timestamp('left_at');
            $table->timestamp('returned_at')->nullable();
            $table->unsignedTinyInteger('open_flag')->nullable()->storedAs('CASE WHEN returned_at IS NULL THEN 1 END');
            $table->timestamps();

            $table->unique(['customer_id', 'attempt_id', 'open_flag'], 'uk_asm_alv_open');
            $table->index(['customer_id', 'attempt_id', 'left_at'], 'idx_asm_alv_attempt');
            $table->foreign('customer_id', 'fk_asm_alv_customer')->references('id')->on('saas_customers')->restrictOnDelete();
            $table->foreign(['attempt_id', 'customer_id'], 'fk_asm_alv_attempt')
                ->references(['id', 'customer_id'])->on('core_assessment_attempts')->restrictOnDelete();
        });

        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        foreach (['core_assessment_quizzes' => 'quiz', 'core_assessment_quiz_versions' => 'qv'] as $name => $prefix) {
            DB::statement("ALTER TABLE {$name}
                ADD CONSTRAINT chk_asm_{$prefix}_shuffle_questions CHECK (shuffle_questions IN (0,1)),
                ADD CONSTRAINT chk_asm_{$prefix}_shuffle_options CHECK (shuffle_options IN (0,1))");
        }
        DB::statement("ALTER TABLE core_assessment_questions
            ADD CONSTRAINT chk_asm_q_keep_order_flag CHECK (keep_option_order IN (0,1)),
            ADD CONSTRAINT chk_asm_q_keep_order_type CHECK (keep_option_order = 0 OR question_type IN ('single_choice','multiple_choice'))");
        DB::statement('ALTER TABLE core_assessment_attempt_leaves
            ADD CONSTRAINT chk_asm_alv_returned CHECK (returned_at IS NULL OR returned_at >= left_at)');
    }

    public function down(): void
    {
        Schema::dropIfExists('core_assessment_attempt_leaves');

        if (DB::getDriverName() !== 'sqlite') {
            foreach (['core_assessment_quizzes' => 'quiz', 'core_assessment_quiz_versions' => 'qv'] as $name => $prefix) {
                DB::statement("ALTER TABLE {$name} DROP CONSTRAINT chk_asm_{$prefix}_shuffle_questions, DROP CONSTRAINT chk_asm_{$prefix}_shuffle_options");
            }
            DB::statement('ALTER TABLE core_assessment_questions DROP CONSTRAINT chk_asm_q_keep_order_flag, DROP CONSTRAINT chk_asm_q_keep_order_type');
        }

        Schema::table('core_assessment_attempts', function (Blueprint $table): void {
            $table->dropColumn('paper_order');
        });
        Schema::table('core_assessment_questions', function (Blueprint $table): void {
            $table->dropColumn('keep_option_order');
        });
        foreach (['core_assessment_quizzes', 'core_assessment_quiz_versions'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->dropColumn(['shuffle_questions', 'shuffle_options']);
            });
        }
    }
};
