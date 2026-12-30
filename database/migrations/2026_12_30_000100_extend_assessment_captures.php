<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Soạn câu mới, Câu tương tự (ADR-0046 Amendment 1.1): two more tasks with the author's choices, and items that come from
 * a bank question instead of a page.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('core_assessment_captures', function (Blueprint $table): void {
            $table->json('options')->nullable()->after('task');
        });
        $this->checks("'transcribe','compose','variant'", 'page_no IS NULL OR page_no BETWEEN 1 AND 20', function (): void {
            Schema::table('core_assessment_capture_items', function (Blueprint $table): void {
                $table->unsignedSmallInteger('page_no')->nullable()->change();
                $table->unsignedBigInteger('source_question_id')->nullable()->after('page_no');
                $table->foreign('source_question_id', 'fk_asm_ci_source_question')->references('id')->on('core_assessment_questions')->nullOnDelete();
            });
        });
    }

    public function down(): void
    {
        // Their items go with them; questions already accepted stay.
        DB::table('core_assessment_captures')->where('task', '<>', 'transcribe')->delete();
        $this->checks("'transcribe'", 'page_no BETWEEN 1 AND 20', function (): void {
            Schema::table('core_assessment_capture_items', function (Blueprint $table): void {
                $table->dropForeign('fk_asm_ci_source_question');
                $table->dropColumn('source_question_id');
                $table->unsignedSmallInteger('page_no')->nullable(false)->change();
            });
        });
        Schema::table('core_assessment_captures', function (Blueprint $table): void {
            $table->dropColumn('options');
        });
    }

    /** SQLite has neither check: it takes the change of columns only. */
    private function checks(string $tasks, string $page, Closure $change): void
    {
        $checked = DB::getDriverName() !== 'sqlite';
        if ($checked) {
            DB::statement('ALTER TABLE core_assessment_captures DROP CONSTRAINT chk_asm_cap_task');
            DB::statement('ALTER TABLE core_assessment_capture_items DROP CONSTRAINT chk_asm_ci_page');
        }
        $change();
        if ($checked) {
            DB::statement("ALTER TABLE core_assessment_captures ADD CONSTRAINT chk_asm_cap_task CHECK (task IN ({$tasks}))");
            DB::statement("ALTER TABLE core_assessment_capture_items ADD CONSTRAINT chk_asm_ci_page CHECK ({$page})");
        }
    }
};
