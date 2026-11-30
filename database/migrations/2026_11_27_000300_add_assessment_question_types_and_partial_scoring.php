<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ADR-0036 D8, D9 (đợt 2), Amendment 2026-11-27 (D8–D9) of core_assessment_questions, question_options,
 * quiz_version_questions and answers: three new question types (fill_blank, matching, ordering), a scoring method per
 * question and per version question, the cognitive level, the tolerance of a number answer, a role for every option
 * row, and structured answers. Đúng / Sai questions written before become one statement without text.
 */
return new class extends Migration
{
    private const OLD_TYPES = "'single_choice','multiple_choice','true_false','short_answer','essay','speaking'";

    private const NEW_TYPES = "'single_choice','multiple_choice','true_false','short_answer','fill_blank','matching','ordering','essay','speaking'";

    private const SCORING = "'all_or_nothing','per_part','thpt_true_false'";

    private const PARTIAL_TYPES = "'multiple_choice','true_false','fill_blank','matching','ordering'";

    public function up(): void
    {
        Schema::table('core_assessment_questions', function (Blueprint $table): void {
            $table->string('cognitive_level', 20)->nullable()->after('difficulty_level');
            $table->string('scoring_method', 30)->default('all_or_nothing')->after('default_points');
            $table->decimal('numeric_tolerance', 12, 4)->nullable()->after('scoring_method');
            $table->index(['customer_id', 'cognitive_level'], 'idx_asm_q_cognitive');
        });
        Schema::table('core_assessment_question_options', function (Blueprint $table): void {
            $table->string('option_role', 20)->default('choice')->after('locale');
            $table->unsignedSmallInteger('group_no')->nullable()->after('option_role');
        });
        Schema::table('core_assessment_quiz_version_questions', function (Blueprint $table): void {
            $table->string('scoring_method', 30)->default('all_or_nothing')->after('points');
        });
        Schema::table('core_assessment_answers', function (Blueprint $table): void {
            $table->json('response_data')->nullable()->after('answer_text');
        });

        DB::transaction(function (): void {
            $this->convertTrueFalseToStatements();
            DB::table('core_assessment_question_options')
                ->whereIn('question_id', DB::table('core_assessment_questions')->where('question_type', 'short_answer')->select('id'))
                ->update(['option_role' => 'accepted']);
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $types = self::NEW_TYPES;
            $scoring = self::SCORING;
            $partial = self::PARTIAL_TYPES;
            DB::statement('ALTER TABLE core_assessment_questions DROP CONSTRAINT chk_asm_q_type');
            DB::statement("ALTER TABLE core_assessment_questions
                ADD CONSTRAINT chk_asm_q_type CHECK (question_type IN ({$types})),
                ADD CONSTRAINT chk_asm_q_scoring CHECK (scoring_method IN ({$scoring})),
                ADD CONSTRAINT chk_asm_q_scoring_type CHECK (scoring_method = 'all_or_nothing' OR question_type IN ({$partial})),
                ADD CONSTRAINT chk_asm_q_scoring_thpt CHECK (scoring_method <> 'thpt_true_false' OR question_type = 'true_false'),
                ADD CONSTRAINT chk_asm_q_cognitive CHECK (cognitive_level IS NULL OR cognitive_level IN ('recognition','comprehension','application','advanced_application')),
                ADD CONSTRAINT chk_asm_q_tolerance CHECK (numeric_tolerance IS NULL OR (numeric_tolerance >= 0 AND question_type = 'short_answer'))");
            DB::statement("ALTER TABLE core_assessment_question_options
                ADD CONSTRAINT chk_asm_qo_role CHECK (option_role IN ('choice','statement','accepted','accepted_number','blank_accepted','blank_choice','match_left','match_right','order_item')),
                ADD CONSTRAINT chk_asm_qo_group_role CHECK (group_no IS NULL OR option_role IN ('blank_accepted','blank_choice','match_left','match_right')),
                ADD CONSTRAINT chk_asm_qo_group_needed CHECK (group_no IS NOT NULL OR option_role NOT IN ('blank_accepted','blank_choice','match_left')),
                ADD CONSTRAINT chk_asm_qo_group_min CHECK (group_no IS NULL OR group_no >= 1),
                ADD CONSTRAINT chk_asm_qo_media_role CHECK (media_file_id IS NULL OR option_role = 'choice')");
            DB::statement('ALTER TABLE core_assessment_quiz_version_questions DROP CONSTRAINT chk_asm_qzvq_type');
            DB::statement("ALTER TABLE core_assessment_quiz_version_questions
                ADD CONSTRAINT chk_asm_qzvq_type CHECK (question_type IN ({$types})),
                ADD CONSTRAINT chk_asm_qzvq_scoring CHECK (scoring_method IN ({$scoring})),
                ADD CONSTRAINT chk_asm_qzvq_scoring_type CHECK (scoring_method = 'all_or_nothing' OR question_type IN ({$partial})),
                ADD CONSTRAINT chk_asm_qzvq_scoring_thpt CHECK (scoring_method <> 'thpt_true_false' OR question_type = 'true_false')");
            DB::statement('ALTER TABLE core_assessment_answers DROP CONSTRAINT chk_asm_ans_type');
            DB::statement("ALTER TABLE core_assessment_answers
                ADD CONSTRAINT chk_asm_ans_type CHECK (answer_type IN ('option','text','audio','structured')),
                ADD CONSTRAINT chk_asm_ans_response CHECK (response_data IS NULL OR answer_type = 'structured')");
        }
    }

    public function down(): void
    {
        $this->refuseWhatTheOldSchemaCannotHold();

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $types = self::OLD_TYPES;
            DB::statement('ALTER TABLE core_assessment_answers DROP CONSTRAINT chk_asm_ans_response, DROP CONSTRAINT chk_asm_ans_type');
            DB::statement("ALTER TABLE core_assessment_answers ADD CONSTRAINT chk_asm_ans_type CHECK (answer_type IN ('option','text','audio'))");
            DB::statement('ALTER TABLE core_assessment_quiz_version_questions DROP CONSTRAINT chk_asm_qzvq_scoring_thpt,
                DROP CONSTRAINT chk_asm_qzvq_scoring_type, DROP CONSTRAINT chk_asm_qzvq_scoring, DROP CONSTRAINT chk_asm_qzvq_type');
            DB::statement("ALTER TABLE core_assessment_quiz_version_questions ADD CONSTRAINT chk_asm_qzvq_type CHECK (question_type IN ({$types}))");
            DB::statement('ALTER TABLE core_assessment_question_options DROP CONSTRAINT chk_asm_qo_media_role, DROP CONSTRAINT chk_asm_qo_group_min,
                DROP CONSTRAINT chk_asm_qo_group_needed, DROP CONSTRAINT chk_asm_qo_group_role, DROP CONSTRAINT chk_asm_qo_role');
            DB::statement('ALTER TABLE core_assessment_questions DROP CONSTRAINT chk_asm_q_tolerance, DROP CONSTRAINT chk_asm_q_cognitive,
                DROP CONSTRAINT chk_asm_q_scoring_thpt, DROP CONSTRAINT chk_asm_q_scoring_type, DROP CONSTRAINT chk_asm_q_scoring, DROP CONSTRAINT chk_asm_q_type');
            DB::statement("ALTER TABLE core_assessment_questions ADD CONSTRAINT chk_asm_q_type CHECK (question_type IN ({$types}))");
        }

        DB::transaction(fn () => $this->convertStatementsToTrueFalse());

        Schema::table('core_assessment_answers', function (Blueprint $table): void {
            $table->dropColumn('response_data');
        });
        Schema::table('core_assessment_quiz_version_questions', function (Blueprint $table): void {
            $table->dropColumn('scoring_method');
        });
        Schema::table('core_assessment_question_options', function (Blueprint $table): void {
            $table->dropColumn(['option_role', 'group_no']);
        });
        Schema::table('core_assessment_questions', function (Blueprint $table): void {
            $table->dropIndex('idx_asm_q_cognitive');
            $table->dropColumn(['cognitive_level', 'scoring_method', 'numeric_tolerance']);
        });
    }

    /** Two fixed rows (Đúng first, then Sai; the correct one is the answer) become one statement without text. */
    private function convertTrueFalseToStatements(): void
    {
        $rows = DB::table('core_assessment_question_options as o')
            ->join('core_assessment_questions as q', 'q.id', '=', 'o.question_id')
            ->where('q.question_type', 'true_false')
            ->orderBy('o.question_id')->orderBy('o.locale')->orderBy('o.sort_order')
            ->get(['o.id', 'o.question_id', 'o.locale', 'o.sort_order', 'o.is_correct']);

        foreach ($rows->groupBy(fn ($row) => $row->question_id.'|'.$row->locale) as $options) {
            $true = $options->firstWhere('sort_order', 1);
            $answered = $options->contains(fn ($row) => (bool) $row->is_correct);
            $keep = $answered && $true !== null ? (int) $true->id : null;

            DB::table('core_assessment_question_options')->whereIn('id', $options->pluck('id'))->when($keep !== null, fn ($q) => $q->where('id', '<>', $keep))->delete();
            if ($keep !== null) {
                DB::table('core_assessment_question_options')->where('id', $keep)->update([
                    'option_role' => 'statement', 'option_text' => '', 'sort_order' => 1, 'updated_at' => now(),
                ]);
            }
        }
    }

    /** One statement without text goes back to the two fixed rows; the row keeps whether the statement is true. */
    private function convertStatementsToTrueFalse(): void
    {
        $statements = DB::table('core_assessment_question_options')->where('option_role', 'statement')->get();
        foreach ($statements as $row) {
            DB::table('core_assessment_question_options')->where('id', $row->id)->update([
                'option_text' => __('lf.LF_assessment_question_true', [], $row->locale), 'sort_order' => 1, 'updated_at' => now(),
            ]);
            DB::table('core_assessment_question_options')->insert([
                'customer_id' => $row->customer_id, 'question_id' => $row->question_id, 'locale' => $row->locale,
                'option_role' => 'statement', 'option_text' => __('lf.LF_assessment_question_false', [], $row->locale),
                'is_correct' => ! (bool) $row->is_correct, 'sort_order' => 2, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    /** The old columns cannot say any of these; rolling back would lose questions, versions or answers. */
    private function refuseWhatTheOldSchemaCannotHold(): void
    {
        $newTypes = ['fill_blank', 'matching', 'ordering'];
        $lost = [
            'questions of a new type' => DB::table('core_assessment_questions')->whereIn('question_type', $newTypes)->exists(),
            'version questions of a new type' => DB::table('core_assessment_quiz_version_questions')->whereIn('question_type', $newTypes)->exists(),
            'structured answers' => DB::table('core_assessment_answers')->where('answer_type', 'structured')->exists(),
            'option rows of a new role' => DB::table('core_assessment_question_options')->whereNotIn('option_role', ['choice', 'statement', 'accepted'])->exists(),
            'Đúng / Sai with several or written statements' => DB::table('core_assessment_question_options')->where('option_role', 'statement')
                ->where(fn ($q) => $q->where('option_text', '<>', '')->orWhere('sort_order', '>', 1))->exists(),
            'versions frozen with statements or partial scoring' => DB::table('core_assessment_quiz_version_questions')
                ->where(fn ($q) => $q->where('scoring_method', '<>', 'all_or_nothing')->orWhere('correct_answer_snapshot', 'like', '%"statements"%')
                    ->orWhere('correct_answer_snapshot', 'like', '%"numbers"%'))->exists(),
        ];
        foreach ($lost as $what => $exists) {
            if ($exists) {
                throw new RuntimeException("Cannot roll back ADR-0036 đợt 2: {$what} exist.");
            }
        }
    }
};
