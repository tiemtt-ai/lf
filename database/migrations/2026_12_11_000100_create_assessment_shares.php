<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ADR-0041 (D8): the Người được chọn level of a lone question or a passage. One row per chosen teacher; `is_shared` on
 * the question or passage stays the Cả trung tâm level. Existing rows keep their level.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('core_assessment_shares', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('question_id')->nullable();
            $table->unsignedBigInteger('passage_id')->nullable();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('shared_by');
            $table->timestamps();

            $table->unique(['customer_id', 'question_id', 'user_id'], 'uk_asm_sh_question');
            $table->unique(['customer_id', 'passage_id', 'user_id'], 'uk_asm_sh_passage');
            $table->index(['customer_id', 'user_id'], 'idx_asm_sh_user');
            $table->foreign('customer_id', 'fk_asm_sh_customer')->references('id')->on('saas_customers')->restrictOnDelete();
            $table->foreign(['question_id', 'customer_id'], 'fk_asm_sh_question')
                ->references(['id', 'customer_id'])->on('core_assessment_questions')->cascadeOnDelete();
            $table->foreign(['passage_id', 'customer_id'], 'fk_asm_sh_passage')
                ->references(['id', 'customer_id'])->on('core_assessment_passages')->cascadeOnDelete();
            $table->foreign('user_id', 'fk_asm_sh_user')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('shared_by', 'fk_asm_sh_shared_by')->references('id')->on('users')->restrictOnDelete();
        });

        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE core_assessment_shares
                ADD CONSTRAINT chk_asm_sh_target CHECK ((question_id IS NULL) <> (passage_id IS NULL))');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('core_assessment_shares');
    }
};
