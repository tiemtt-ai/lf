<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ADR-0036 D5 (đợt 5), Bài thi tổ hợp: core_assessment_quizzes Amendment D5 (`quiz_kind`), the stage tables
 * (core_assessment_quiz_stages, _quiz_stage_items, _quiz_version_stages, _quiz_version_stage_items,
 * _attempt_stages) and core_assessment_attempts Amendment D5 (`attempt_stage_id`, a third source of an attempt).
 * Existing quizzes become `single`; nothing else changes for them.
 */
return new class extends Migration
{
    public function up(): void
    {
        $sqlite = DB::getDriverName() === 'sqlite';

        Schema::table('core_assessment_quizzes', function (Blueprint $table): void {
            $table->string('quiz_kind', 20)->default('single')->after('assessment_type');
            $table->index(['customer_id', 'quiz_kind', 'status'], 'idx_asm_quiz_kind');
        });

        Schema::create('core_assessment_quiz_stages', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('quiz_id');
            $table->string('title', 255);
            $table->unsignedSmallInteger('sort_order');
            $table->unsignedSmallInteger('duration_minutes');
            $table->unsignedTinyInteger('choose_count')->nullable();
            $table->decimal('converted_points', 8, 2)->nullable();
            $table->timestamps();

            $table->unique(['id', 'customer_id'], 'uk_asm_qs_tenant');
            $table->unique(['customer_id', 'quiz_id', 'sort_order'], 'uk_asm_qs_order');
            $table->foreign('customer_id', 'fk_asm_qs_customer')->references('id')->on('saas_customers')->restrictOnDelete();
            $table->foreign(['quiz_id', 'customer_id'], 'fk_asm_qs_quiz')
                ->references(['id', 'customer_id'])->on('core_assessment_quizzes')->cascadeOnDelete();
        });

        Schema::create('core_assessment_quiz_stage_items', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('stage_id');
            $table->unsignedBigInteger('component_quiz_id');
            $table->unsignedSmallInteger('sort_order');
            $table->timestamps();

            $table->unique(['id', 'customer_id'], 'uk_asm_qsi_tenant');
            $table->unique(['customer_id', 'stage_id', 'component_quiz_id'], 'uk_asm_qsi_quiz');
            $table->unique(['customer_id', 'stage_id', 'sort_order'], 'uk_asm_qsi_order');
            $table->index(['customer_id', 'component_quiz_id'], 'idx_asm_qsi_component');
            $table->foreign('customer_id', 'fk_asm_qsi_customer')->references('id')->on('saas_customers')->restrictOnDelete();
            $table->foreign(['stage_id', 'customer_id'], 'fk_asm_qsi_stage')
                ->references(['id', 'customer_id'])->on('core_assessment_quiz_stages')->cascadeOnDelete();
            $table->foreign(['component_quiz_id', 'customer_id'], 'fk_asm_qsi_component')
                ->references(['id', 'customer_id'])->on('core_assessment_quizzes')->restrictOnDelete();
        });

        Schema::create('core_assessment_quiz_version_stages', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('quiz_version_id');
            $table->unsignedSmallInteger('stage_no');
            $table->string('title', 255);
            $table->unsignedSmallInteger('duration_minutes');
            $table->unsignedTinyInteger('choose_count')->nullable();
            $table->decimal('converted_points', 8, 2)->nullable();
            $table->decimal('max_points', 10, 2);
            $table->timestamps();

            $table->unique(['id', 'customer_id'], 'uk_asm_qvs_tenant');
            $table->unique(['customer_id', 'quiz_version_id', 'stage_no'], 'uk_asm_qvs_no');
            $table->foreign('customer_id', 'fk_asm_qvs_customer')->references('id')->on('saas_customers')->restrictOnDelete();
            $table->foreign(['quiz_version_id', 'customer_id'], 'fk_asm_qvs_version')
                ->references(['id', 'customer_id'])->on('core_assessment_quiz_versions')->restrictOnDelete();
        });

        Schema::create('core_assessment_quiz_version_stage_items', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('version_stage_id');
            $table->unsignedBigInteger('component_quiz_id');
            $table->unsignedBigInteger('component_version_id');
            $table->unsignedSmallInteger('sort_order');
            $table->timestamps();

            $table->unique(['id', 'customer_id'], 'uk_asm_qvsi_tenant');
            $table->unique(['customer_id', 'version_stage_id', 'component_version_id'], 'uk_asm_qvsi_version');
            $table->index(['customer_id', 'component_quiz_id'], 'idx_asm_qvsi_component');
            $table->foreign('customer_id', 'fk_asm_qvsi_customer')->references('id')->on('saas_customers')->restrictOnDelete();
            $table->foreign(['version_stage_id', 'customer_id'], 'fk_asm_qvsi_stage')
                ->references(['id', 'customer_id'])->on('core_assessment_quiz_version_stages')->restrictOnDelete();
            $table->foreign(['component_quiz_id', 'customer_id'], 'fk_asm_qvsi_quiz')
                ->references(['id', 'customer_id'])->on('core_assessment_quizzes')->restrictOnDelete();
            $table->foreign(['component_version_id', 'customer_id'], 'fk_asm_qvsi_version')
                ->references(['id', 'customer_id'])->on('core_assessment_quiz_versions')->restrictOnDelete();
        });

        Schema::create('core_assessment_attempt_stages', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('attempt_id');
            $table->unsignedBigInteger('version_stage_id');
            $table->unsignedSmallInteger('stage_no');
            $table->string('status', 20)->default('pending');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('deadline_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->string('submit_reason', 30)->nullable();
            $table->decimal('raw_score', 10, 2)->nullable();
            $table->decimal('raw_max_score', 10, 2)->nullable();
            $table->decimal('score', 10, 2)->nullable();
            $table->decimal('max_score', 10, 2);
            $table->timestamps();

            $table->unique(['id', 'customer_id'], 'uk_asm_ats_tenant');
            $table->unique(['customer_id', 'attempt_id', 'stage_no'], 'uk_asm_ats_no');
            $table->index(['customer_id', 'status', 'deadline_at'], 'idx_asm_ats_due');
            $table->index(['customer_id', 'version_stage_id'], 'idx_asm_ats_version_stage');
            $table->foreign('customer_id', 'fk_asm_ats_customer')->references('id')->on('saas_customers')->restrictOnDelete();
            $table->foreign(['attempt_id', 'customer_id'], 'fk_asm_ats_attempt')
                ->references(['id', 'customer_id'])->on('core_assessment_attempts')->restrictOnDelete();
            $table->foreign(['version_stage_id', 'customer_id'], 'fk_asm_ats_version_stage')
                ->references(['id', 'customer_id'])->on('core_assessment_quiz_version_stages')->restrictOnDelete();
        });

        Schema::table('core_assessment_attempts', function (Blueprint $table): void {
            $table->unsignedBigInteger('attempt_stage_id')->nullable()->after('quiz_registration_id');
            $table->unique(['customer_id', 'attempt_stage_id', 'quiz_version_id'], 'uk_asm_attempt_stage_version');
        });

        if ($sqlite) {
            return;
        }

        Schema::table('core_assessment_attempts', function (Blueprint $table): void {
            $table->foreign(['attempt_stage_id', 'customer_id'], 'fk_asm_attempt_stage')
                ->references(['id', 'customer_id'])->on('core_assessment_attempt_stages')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE core_assessment_attempts
            DROP CONSTRAINT chk_asm_att_source,
            ADD CONSTRAINT chk_asm_att_source CHECK ((quiz_registration_id IS NOT NULL) + (enrollment_id IS NOT NULL) + (attempt_stage_id IS NOT NULL) = 1)');
        DB::statement("ALTER TABLE core_assessment_quizzes
            ADD CONSTRAINT chk_asm_quiz_kind CHECK (quiz_kind IN ('single','composite')),
            ADD CONSTRAINT chk_asm_quiz_composite CHECK (quiz_kind = 'single' OR (assessment_type = 'exam' AND duration_minutes IS NULL AND listen_limit IS NULL))");
        DB::statement('ALTER TABLE core_assessment_quiz_stages
            ADD CONSTRAINT chk_asm_qs_order CHECK (sort_order >= 1),
            ADD CONSTRAINT chk_asm_qs_duration CHECK (duration_minutes BETWEEN 1 AND 600),
            ADD CONSTRAINT chk_asm_qs_choose CHECK (choose_count IS NULL OR choose_count BETWEEN 1 AND 9),
            ADD CONSTRAINT chk_asm_qs_points CHECK (converted_points IS NULL OR converted_points > 0),
            ADD CONSTRAINT chk_asm_qs_elective_points CHECK (choose_count IS NULL OR converted_points IS NOT NULL)');
        DB::statement('ALTER TABLE core_assessment_quiz_stage_items
            ADD CONSTRAINT chk_asm_qsi_order CHECK (sort_order >= 1)');
        DB::statement('ALTER TABLE core_assessment_quiz_version_stages
            ADD CONSTRAINT chk_asm_qvs_no CHECK (stage_no >= 1),
            ADD CONSTRAINT chk_asm_qvs_duration CHECK (duration_minutes BETWEEN 1 AND 600),
            ADD CONSTRAINT chk_asm_qvs_choose CHECK (choose_count IS NULL OR choose_count BETWEEN 1 AND 9),
            ADD CONSTRAINT chk_asm_qvs_points CHECK (converted_points IS NULL OR converted_points > 0),
            ADD CONSTRAINT chk_asm_qvs_elective_points CHECK (choose_count IS NULL OR converted_points IS NOT NULL),
            ADD CONSTRAINT chk_asm_qvs_max CHECK (max_points >= 0)');
        DB::statement('ALTER TABLE core_assessment_quiz_version_stage_items
            ADD CONSTRAINT chk_asm_qvsi_order CHECK (sort_order >= 1)');
        DB::statement("ALTER TABLE core_assessment_attempt_stages
            ADD CONSTRAINT chk_asm_ats_no CHECK (stage_no >= 1),
            ADD CONSTRAINT chk_asm_ats_status CHECK (status IN ('pending','in_progress','submitted')),
            ADD CONSTRAINT chk_asm_ats_started CHECK ((status = 'pending') = (started_at IS NULL)),
            ADD CONSTRAINT chk_asm_ats_deadline CHECK ((started_at IS NULL) = (deadline_at IS NULL)),
            ADD CONSTRAINT chk_asm_ats_submitted CHECK ((status = 'submitted') = (submitted_at IS NOT NULL)),
            ADD CONSTRAINT chk_asm_ats_reason CHECK (submit_reason IS NULL OR submit_reason IN ('student','timeout','enrollment_cancelled')),
            ADD CONSTRAINT chk_asm_ats_scores CHECK (max_score >= 0 AND (score IS NULL OR score >= 0) AND (raw_score IS NULL OR raw_score >= 0) AND (raw_max_score IS NULL OR raw_max_score >= 0))");
    }

    public function down(): void
    {
        if (DB::table('core_assessment_quizzes')->where('quiz_kind', 'composite')->exists()) {
            throw new RuntimeException('Rollback refused: composite exams (Bài thi tổ hợp) exist; they have no place in the old schema.');
        }

        $sqlite = DB::getDriverName() === 'sqlite';
        if (! $sqlite) {
            DB::statement('ALTER TABLE core_assessment_attempts
                DROP CONSTRAINT chk_asm_att_source,
                ADD CONSTRAINT chk_asm_att_source CHECK ((quiz_registration_id IS NOT NULL) + (enrollment_id IS NOT NULL) = 1)');
            DB::statement('ALTER TABLE core_assessment_quizzes DROP CONSTRAINT chk_asm_quiz_kind, DROP CONSTRAINT chk_asm_quiz_composite');
            Schema::table('core_assessment_attempts', function (Blueprint $table): void {
                $table->dropForeign('fk_asm_attempt_stage');
            });
        }
        Schema::table('core_assessment_attempts', function (Blueprint $table): void {
            $table->dropUnique('uk_asm_attempt_stage_version');
        });
        Schema::table('core_assessment_attempts', function (Blueprint $table): void {
            $table->dropColumn('attempt_stage_id');
        });
        Schema::dropIfExists('core_assessment_attempt_stages');
        Schema::dropIfExists('core_assessment_quiz_version_stage_items');
        Schema::dropIfExists('core_assessment_quiz_version_stages');
        Schema::dropIfExists('core_assessment_quiz_stage_items');
        Schema::dropIfExists('core_assessment_quiz_stages');
        Schema::table('core_assessment_quizzes', function (Blueprint $table): void {
            $table->dropIndex('idx_asm_quiz_kind');
        });
        Schema::table('core_assessment_quizzes', function (Blueprint $table): void {
            $table->dropColumn('quiz_kind');
        });
    }
};
