<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tạo đề từ ảnh, PDF, DOCX (ADR-0046): one upload and the questions read from it, waiting for their author. References
 * that go back to NULL (category, quiz, question, passage) are single-column keys: SET NULL cannot reach a composite one
 * whose customer_id is NOT NULL; the application checks the tenant.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('core_assessment_captures', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('customer_id');
            $table->char('capture_uuid', 36);
            $table->string('title');
            $table->unsignedBigInteger('category_id')->nullable();
            $table->string('task', 30)->default('transcribe');
            $table->string('status', 30)->default('queued');
            $table->string('error_code', 60)->nullable();
            $table->unsignedSmallInteger('attempt_no')->default(1);
            $table->unsignedSmallInteger('page_count')->default(0);
            $table->json('sources')->nullable();
            $table->json('pages')->nullable();
            $table->char('read_run_uuid', 36)->nullable();
            $table->char('check_run_uuid', 36)->nullable();
            $table->unsignedBigInteger('quiz_id')->nullable();
            $table->unsignedBigInteger('created_by');
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('purged_at')->nullable();
            $table->timestamps();

            $table->unique(['id', 'customer_id'], 'uk_asm_cap_tenant');
            $table->unique(['customer_id', 'capture_uuid'], 'uk_asm_cap_uuid');
            $table->index(['customer_id', 'created_by', 'created_at'], 'idx_asm_cap_author');
            $table->index(['purged_at', 'expires_at'], 'idx_asm_cap_expires');
            $table->foreign('customer_id', 'fk_asm_cap_customer')->references('id')->on('saas_customers')->restrictOnDelete();
            $table->foreign('created_by', 'fk_asm_cap_author')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('category_id', 'fk_asm_cap_category')->references('id')->on('core_assessment_categories')->nullOnDelete();
            $table->foreign('quiz_id', 'fk_asm_cap_quiz')->references('id')->on('core_assessment_quizzes')->nullOnDelete();
        });

        Schema::create('core_assessment_capture_items', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('capture_id');
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->string('item_kind', 20);
            $table->unsignedSmallInteger('sort_order');
            $table->unsignedSmallInteger('page_no');
            $table->string('section_title')->nullable();
            $table->json('content')->nullable();
            $table->json('figures')->nullable();
            $table->string('answer_source', 20)->nullable();
            $table->json('flags')->nullable();
            $table->string('status', 20)->default('pending');
            $table->unsignedBigInteger('question_id')->nullable();
            $table->unsignedBigInteger('passage_id')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->unique(['id', 'customer_id'], 'uk_asm_ci_tenant');
            $table->unique(['customer_id', 'capture_id', 'sort_order'], 'uk_asm_ci_order');
            $table->foreign('customer_id', 'fk_asm_ci_customer')->references('id')->on('saas_customers')->restrictOnDelete();
            $table->foreign(['capture_id', 'customer_id'], 'fk_asm_ci_capture')
                ->references(['id', 'customer_id'])->on('core_assessment_captures')->cascadeOnDelete();
            $table->foreign(['parent_id', 'customer_id'], 'fk_asm_ci_parent')
                ->references(['id', 'customer_id'])->on('core_assessment_capture_items')->cascadeOnDelete();
            $table->foreign('question_id', 'fk_asm_ci_question')->references('id')->on('core_assessment_questions')->nullOnDelete();
            $table->foreign('passage_id', 'fk_asm_ci_passage')->references('id')->on('core_assessment_passages')->nullOnDelete();
        });

        if (DB::getDriverName() !== 'sqlite') {
            DB::statement("ALTER TABLE core_assessment_captures
                ADD CONSTRAINT chk_asm_cap_task CHECK (task IN ('transcribe')),
                ADD CONSTRAINT chk_asm_cap_status CHECK (status IN ('queued','preparing','reading','checking','review','completed','failed')),
                ADD CONSTRAINT chk_asm_cap_error CHECK ((status = 'failed') = (error_code IS NOT NULL)),
                ADD CONSTRAINT chk_asm_cap_pages CHECK (page_count <= 20)");
            DB::statement("ALTER TABLE core_assessment_capture_items
                ADD CONSTRAINT chk_asm_ci_kind CHECK (item_kind IN ('question','passage')),
                ADD CONSTRAINT chk_asm_ci_parent CHECK (item_kind = 'question' OR parent_id IS NULL),
                ADD CONSTRAINT chk_asm_ci_status CHECK (status IN ('pending','accepted','dismissed')),
                ADD CONSTRAINT chk_asm_ci_source CHECK (answer_source IS NULL OR answer_source IN ('document','ai','none')),
                ADD CONSTRAINT chk_asm_ci_page CHECK (page_no BETWEEN 1 AND 20)");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('core_assessment_capture_items');
        Schema::dropIfExists('core_assessment_captures');
    }
};
