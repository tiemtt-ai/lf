<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ADR-0041 Amendment 1.1 (D7, đợt 2): a quiz and a rubric take the three sharing levels too. `is_shared` is Cả trung tâm;
 * rows of core_assessment_shares with `quiz_id` or `rubric_id` are Người được chọn. Existing data keeps today's reach: an
 * admin's published single quiz and an admin's rubric become Cả trung tâm, a teacher's stay Chỉ mình tôi.
 */
return new class extends Migration
{
    private const TARGETS = [
        'core_assessment_quizzes' => ['qz', 'quizzes', 'quiz'],
        'core_assessment_rubrics' => ['rb', 'rubrics', 'rubric'],
    ];

    public function up(): void
    {
        foreach (self::TARGETS as $table => [$short, $plural]) {
            Schema::table($table, function (Blueprint $blueprint) use ($short, $plural): void {
                $blueprint->boolean('is_shared')->default(false)->after('status');
                $blueprint->unsignedBigInteger('shared_by')->nullable()->after('is_shared');
                $blueprint->timestamp('shared_at')->nullable()->after('shared_by');
                $blueprint->index(['customer_id', 'is_shared', 'status'], 'idx_asm_'.$plural.'_shared');
                $blueprint->foreign('shared_by', 'fk_asm_'.$short.'_shared_by')->references('id')->on('users')->restrictOnDelete();
            });
        }

        Schema::table('core_assessment_shares', function (Blueprint $table): void {
            $table->unsignedBigInteger('quiz_id')->nullable()->after('passage_id');
            $table->unsignedBigInteger('rubric_id')->nullable()->after('quiz_id');
            $table->unique(['customer_id', 'quiz_id', 'user_id'], 'uk_asm_sh_quiz');
            $table->unique(['customer_id', 'rubric_id', 'user_id'], 'uk_asm_sh_rubric');
            $table->foreign(['quiz_id', 'customer_id'], 'fk_asm_sh_quiz')
                ->references(['id', 'customer_id'])->on('core_assessment_quizzes')->cascadeOnDelete();
            $table->foreign(['rubric_id', 'customer_id'], 'fk_asm_sh_rubric')
                ->references(['id', 'customer_id'])->on('core_assessment_rubrics')->cascadeOnDelete();
        });

        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE core_assessment_shares DROP CONSTRAINT chk_asm_sh_target');
            DB::statement('ALTER TABLE core_assessment_shares ADD CONSTRAINT chk_asm_sh_target CHECK (
                (question_id IS NOT NULL) + (passage_id IS NOT NULL) + (quiz_id IS NOT NULL) + (rubric_id IS NOT NULL) = 1)');
            foreach (self::TARGETS as $table => [, , $singular]) {
                DB::statement('ALTER TABLE '.$table.' ADD CONSTRAINT chk_asm_'.$singular.'_shared_stamp
                    CHECK ((is_shared = true) = (shared_at IS NOT NULL) AND (shared_at IS NULL) = (shared_by IS NULL))');
            }
        }

        // D7.2: what teachers reach today stays reachable. A Bài thi tổ hợp keeps its own rule (out of ADR-0041).
        // A creator is a user of the row's own tenant, so their role alone says whether an admin made it.
        $admins = DB::table('users')->select('id')->where('role', 'customer_admin');
        $now = now();
        DB::table('core_assessment_quizzes')->where('quiz_kind', 'single')->where('status', 'published')
            ->whereIn('created_by', $admins)->update(['is_shared' => true, 'shared_by' => DB::raw('created_by'), 'shared_at' => $now]);
        DB::table('core_assessment_rubrics')
            ->whereIn('created_by', $admins)->update(['is_shared' => true, 'shared_by' => DB::raw('created_by'), 'shared_at' => $now]);
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE core_assessment_shares DROP CONSTRAINT chk_asm_sh_target');
            foreach (self::TARGETS as $table => [, , $singular]) {
                DB::statement('ALTER TABLE '.$table.' DROP CONSTRAINT chk_asm_'.$singular.'_shared_stamp');
            }
        }
        DB::table('core_assessment_shares')->whereNotNull('quiz_id')->orWhereNotNull('rubric_id')->delete();
        Schema::table('core_assessment_shares', function (Blueprint $table): void {
            $table->dropForeign('fk_asm_sh_quiz');
            $table->dropForeign('fk_asm_sh_rubric');
            $table->dropUnique('uk_asm_sh_quiz');
            $table->dropUnique('uk_asm_sh_rubric');
            $table->dropColumn(['quiz_id', 'rubric_id']);
        });
        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE core_assessment_shares
                ADD CONSTRAINT chk_asm_sh_target CHECK ((question_id IS NULL) <> (passage_id IS NULL))');
        }
        foreach (self::TARGETS as $table => [$short, $plural]) {
            Schema::table($table, function (Blueprint $blueprint) use ($short, $plural): void {
                $blueprint->dropForeign('fk_asm_'.$short.'_shared_by');
                $blueprint->dropIndex('idx_asm_'.$plural.'_shared');
                $blueprint->dropColumn(['is_shared', 'shared_by', 'shared_at']);
            });
        }
    }
};
