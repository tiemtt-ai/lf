<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ADR-0036 D3, D6, D10, D11 (đợt 3), Amendment 2026-11-27 (D3–D11) of the assessment tables: the practice mode,
 * unlimited attempts and a listen limit on quizzes and versions, the framework of a root category, the quotas a quiz
 * template writes on sections, transcripts, essay length and recording limits, the "Kiểm tra" time of a practice
 * answer, the listen counts of an attempt and the framework each author is writing for. Existing root categories
 * become `general`; every other existing row keeps its values.
 */
return new class extends Migration
{
    private const FRAMEWORKS = "'language','primary','lower_secondary','upper_secondary','general'";

    private const TYPES = "'single_choice','multiple_choice','true_false','short_answer','fill_blank','matching','ordering','essay','speaking'";

    public function up(): void
    {
        Schema::table('core_assessment_categories', function (Blueprint $table): void {
            $table->string('framework', 30)->nullable()->after('parent_id');
            $table->index(['customer_id', 'framework', 'status'], 'idx_asm_cat_framework');
        });
        DB::table('core_assessment_categories')->whereNull('parent_id')->update(['framework' => 'general']);

        $this->dropChecks('core_assessment_quizzes', ['chk_asm_qz_type', 'chk_asm_qz_attempts']);
        $this->dropChecks('core_assessment_quiz_versions', ['chk_asm_qzv_type', 'chk_asm_qzv_attempts']);
        Schema::table('core_assessment_quizzes', function (Blueprint $table): void {
            $table->unsignedInteger('max_attempts')->nullable()->default(1)->change();
            $table->unsignedTinyInteger('listen_limit')->nullable()->after('max_attempts');
        });
        Schema::table('core_assessment_quiz_versions', function (Blueprint $table): void {
            $table->unsignedInteger('max_attempts')->nullable()->change();
            $table->unsignedTinyInteger('listen_limit')->nullable()->after('max_attempts');
        });

        Schema::table('core_assessment_quiz_sections', function (Blueprint $table): void {
            $table->unsignedSmallInteger('quota_question_count')->nullable()->after('sort_order');
            $table->string('quota_question_type', 30)->nullable()->after('quota_question_count');
            $table->decimal('quota_points', 8, 2)->nullable()->after('quota_question_type');
            $table->string('quota_scoring_method', 30)->nullable()->after('quota_points');
        });

        Schema::table('core_assessment_passages', function (Blueprint $table): void {
            $table->longText('transcript')->nullable()->after('content');
        });
        Schema::table('core_assessment_question_contents', function (Blueprint $table): void {
            $table->longText('transcript')->nullable()->after('prompt');
        });

        Schema::table('core_assessment_questions', function (Blueprint $table): void {
            $table->string('answer_length_unit', 20)->nullable()->after('allow_file_answer');
            $table->unsignedInteger('answer_min_length')->nullable()->after('answer_length_unit');
            $table->unsignedInteger('answer_max_length')->nullable()->after('answer_min_length');
            $table->unsignedSmallInteger('recording_max_seconds')->nullable()->after('answer_max_length');
        });

        Schema::table('core_assessment_answers', function (Blueprint $table): void {
            $table->timestamp('checked_at')->nullable()->after('answered_at');
        });

        Schema::create('core_assessment_attempt_media_plays', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('attempt_id');
            $table->unsignedBigInteger('media_file_id');
            $table->unsignedSmallInteger('play_count');
            $table->timestamp('last_played_at');
            $table->timestamps();

            $table->unique(['customer_id', 'attempt_id', 'media_file_id'], 'uk_asm_amp_play');
            $table->foreign('customer_id', 'fk_asm_amp_customer')->references('id')->on('saas_customers')->restrictOnDelete();
            $table->foreign(['attempt_id', 'customer_id'], 'fk_asm_amp_attempt')
                ->references(['id', 'customer_id'])->on('core_assessment_attempts')->restrictOnDelete();
            $table->foreign('media_file_id', 'fk_asm_amp_media')->references('id')->on('media_files')->restrictOnDelete();
        });

        Schema::create('core_assessment_user_preferences', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('user_id');
            $table->string('current_framework', 30);
            $table->timestamps();

            $table->unique(['customer_id', 'user_id'], 'uk_asm_up_user');
            $table->foreign('customer_id', 'fk_asm_up_customer')->references('id')->on('saas_customers')->restrictOnDelete();
            $table->foreign('user_id', 'fk_asm_up_user')->references('id')->on('users')->cascadeOnDelete();
        });

        if (! $this->mysql()) {
            return;
        }

        $frameworks = self::FRAMEWORKS;
        $types = self::TYPES;
        DB::statement("ALTER TABLE core_assessment_categories
            ADD CONSTRAINT chk_asm_cat_framework CHECK (framework IS NULL OR framework IN ({$frameworks})),
            ADD CONSTRAINT chk_asm_cat_framework_root CHECK ((parent_id IS NULL) = (framework IS NOT NULL))");
        DB::statement("ALTER TABLE core_assessment_quizzes
            ADD CONSTRAINT chk_asm_qz_type CHECK (assessment_type IN ('exercise','exam','practice')),
            ADD CONSTRAINT chk_asm_qz_attempts CHECK (max_attempts IS NULL OR max_attempts >= 1),
            ADD CONSTRAINT chk_asm_qz_listen CHECK (listen_limit IS NULL OR listen_limit BETWEEN 1 AND 10)");
        DB::statement("ALTER TABLE core_assessment_quiz_versions
            ADD CONSTRAINT chk_asm_qzv_type CHECK (assessment_type IN ('exercise','exam','practice')),
            ADD CONSTRAINT chk_asm_qzv_attempts CHECK (max_attempts IS NULL OR max_attempts >= 1),
            ADD CONSTRAINT chk_asm_qzv_listen CHECK (listen_limit IS NULL OR listen_limit BETWEEN 1 AND 10)");
        DB::statement("ALTER TABLE core_assessment_quiz_sections
            ADD CONSTRAINT chk_asm_qzs_quota_count CHECK (quota_question_count IS NULL OR quota_question_count BETWEEN 1 AND 500),
            ADD CONSTRAINT chk_asm_qzs_quota_type CHECK (quota_question_type IS NULL OR quota_question_type IN ({$types})),
            ADD CONSTRAINT chk_asm_qzs_quota_points CHECK (quota_points IS NULL OR quota_points >= 0),
            ADD CONSTRAINT chk_asm_qzs_quota_scoring CHECK (quota_scoring_method IS NULL OR quota_scoring_method IN ('all_or_nothing','per_part','thpt_true_false')),
            ADD CONSTRAINT chk_asm_qzs_quota_needed CHECK (quota_question_count IS NOT NULL
                OR (quota_question_type IS NULL AND quota_points IS NULL AND quota_scoring_method IS NULL))");
        DB::statement("ALTER TABLE core_assessment_questions
            ADD CONSTRAINT chk_asm_q_length_unit CHECK (answer_length_unit IS NULL OR answer_length_unit IN ('words','characters')),
            ADD CONSTRAINT chk_asm_q_length_set CHECK ((answer_length_unit IS NULL) = (answer_min_length IS NULL AND answer_max_length IS NULL)),
            ADD CONSTRAINT chk_asm_q_length_type CHECK (answer_length_unit IS NULL OR question_type = 'essay'),
            ADD CONSTRAINT chk_asm_q_length_order CHECK (answer_min_length IS NULL OR answer_max_length IS NULL OR answer_min_length <= answer_max_length),
            ADD CONSTRAINT chk_asm_q_length_max CHECK (answer_max_length IS NULL OR answer_max_length >= 1),
            ADD CONSTRAINT chk_asm_q_recording CHECK (recording_max_seconds IS NULL OR (recording_max_seconds BETWEEN 10 AND 1800 AND question_type = 'speaking'))");
        DB::statement("ALTER TABLE core_assessment_answers
            ADD CONSTRAINT chk_asm_ans_checked CHECK (checked_at IS NULL
                OR (answered_at IS NOT NULL AND score IS NOT NULL AND grading_status = 'not_required'))");
        DB::statement('ALTER TABLE core_assessment_attempt_media_plays ADD CONSTRAINT chk_asm_amp_count CHECK (play_count >= 1)');
        DB::statement("ALTER TABLE core_assessment_user_preferences
            ADD CONSTRAINT chk_asm_up_framework CHECK (current_framework IN ({$frameworks}))");
    }

    public function down(): void
    {
        $this->refuseWhatTheOldSchemaCannotHold();

        if ($this->mysql()) {
            DB::statement('ALTER TABLE core_assessment_answers DROP CONSTRAINT chk_asm_ans_checked');
            DB::statement('ALTER TABLE core_assessment_questions DROP CONSTRAINT chk_asm_q_recording, DROP CONSTRAINT chk_asm_q_length_max,
                DROP CONSTRAINT chk_asm_q_length_order, DROP CONSTRAINT chk_asm_q_length_type, DROP CONSTRAINT chk_asm_q_length_set,
                DROP CONSTRAINT chk_asm_q_length_unit');
            DB::statement('ALTER TABLE core_assessment_quiz_sections DROP CONSTRAINT chk_asm_qzs_quota_needed, DROP CONSTRAINT chk_asm_qzs_quota_scoring,
                DROP CONSTRAINT chk_asm_qzs_quota_points, DROP CONSTRAINT chk_asm_qzs_quota_type, DROP CONSTRAINT chk_asm_qzs_quota_count');
            DB::statement('ALTER TABLE core_assessment_quiz_versions DROP CONSTRAINT chk_asm_qzv_listen, DROP CONSTRAINT chk_asm_qzv_attempts, DROP CONSTRAINT chk_asm_qzv_type');
            DB::statement('ALTER TABLE core_assessment_quizzes DROP CONSTRAINT chk_asm_qz_listen, DROP CONSTRAINT chk_asm_qz_attempts, DROP CONSTRAINT chk_asm_qz_type');
            DB::statement('ALTER TABLE core_assessment_categories DROP CONSTRAINT chk_asm_cat_framework_root, DROP CONSTRAINT chk_asm_cat_framework');
        }

        Schema::dropIfExists('core_assessment_user_preferences');
        Schema::dropIfExists('core_assessment_attempt_media_plays');
        Schema::table('core_assessment_answers', fn (Blueprint $table) => $table->dropColumn('checked_at'));
        Schema::table('core_assessment_questions', fn (Blueprint $table) => $table->dropColumn([
            'answer_length_unit', 'answer_min_length', 'answer_max_length', 'recording_max_seconds',
        ]));
        Schema::table('core_assessment_question_contents', fn (Blueprint $table) => $table->dropColumn('transcript'));
        Schema::table('core_assessment_passages', fn (Blueprint $table) => $table->dropColumn('transcript'));
        Schema::table('core_assessment_quiz_sections', fn (Blueprint $table) => $table->dropColumn([
            'quota_question_count', 'quota_question_type', 'quota_points', 'quota_scoring_method',
        ]));
        Schema::table('core_assessment_quiz_versions', function (Blueprint $table): void {
            $table->dropColumn('listen_limit');
            $table->unsignedInteger('max_attempts')->nullable(false)->change();
        });
        Schema::table('core_assessment_quizzes', function (Blueprint $table): void {
            $table->dropColumn('listen_limit');
            $table->unsignedInteger('max_attempts')->nullable(false)->default(1)->change();
        });
        Schema::table('core_assessment_categories', function (Blueprint $table): void {
            $table->dropIndex('idx_asm_cat_framework');
            $table->dropColumn('framework');
        });

        if ($this->mysql()) {
            DB::statement("ALTER TABLE core_assessment_quizzes
                ADD CONSTRAINT chk_asm_qz_type CHECK (assessment_type IN ('exercise','exam')),
                ADD CONSTRAINT chk_asm_qz_attempts CHECK (max_attempts >= 1)");
            DB::statement("ALTER TABLE core_assessment_quiz_versions
                ADD CONSTRAINT chk_asm_qzv_type CHECK (assessment_type IN ('exercise','exam')),
                ADD CONSTRAINT chk_asm_qzv_attempts CHECK (max_attempts >= 1)");
        }
    }

    /** Practice quizzes, unlimited attempts and checked answers have no place in the old schema. */
    private function refuseWhatTheOldSchemaCannotHold(): void
    {
        foreach (['core_assessment_quizzes', 'core_assessment_quiz_versions'] as $table) {
            if (DB::table($table)->where('assessment_type', 'practice')->orWhereNull('max_attempts')->exists()) {
                throw new RuntimeException("{$table} has practice or unlimited rows; change them before rolling back.");
            }
        }
        if (DB::table('core_assessment_answers')->whereNotNull('checked_at')->exists()
            || DB::table('core_assessment_attempt_media_plays')->exists()) {
            throw new RuntimeException('Practice checks or listen counts exist; they would be lost by rolling back.');
        }
    }

    /** @param  list<string>  $names */
    private function dropChecks(string $table, array $names): void
    {
        if ($this->mysql()) {
            DB::statement("ALTER TABLE {$table} ".implode(', ', array_map(fn ($name) => "DROP CONSTRAINT {$name}", $names)));
        }
    }

    private function mysql(): bool
    {
        return in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);
    }
};
