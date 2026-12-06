<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ADR-0026 Amendment 1.1 (D8.1), core_assessment_rubrics 2.1: a rubric may sit in a Danh mục, next to its Kỹ năng.
 * NULL is a rubric shared by every subject; existing rubrics keep NULL. The category is for sorting and filtering only:
 * it is not frozen into rubric_snapshot and never limits which question may use the rubric.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('core_assessment_rubrics', function (Blueprint $table): void {
            $table->unsignedBigInteger('category_id')->nullable()->after('description');
            $table->index(['customer_id', 'category_id'], 'idx_asm_rb_category');
            $table->foreign(['category_id', 'customer_id'], 'fk_asm_rb_category')
                ->references(['id', 'customer_id'])->on('core_assessment_categories')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('core_assessment_rubrics', function (Blueprint $table): void {
            $table->dropForeign('fk_asm_rb_category');
            $table->dropIndex('idx_asm_rb_category');
            $table->dropColumn('category_id');
        });
    }
};
