<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ADR-0037 (đợt 3C-2 of ADR-0036): the web inbox notification_inbox.md, and the reminder marks `open_notified_at` /
 * `due_notified_at` of core_assessment_quiz_assignments (Amendment ADR-0037 D4). Existing assignments are marked as
 * handled now, so nothing is sent for them (D4.7).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_inbox', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('user_id');
            $table->string('type', 60);
            $table->string('subject_type', 40)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->json('data');
            $table->string('dedupe_key', 120)->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['id', 'customer_id'], 'uk_ntf_tenant');
            $table->unique(['customer_id', 'user_id', 'dedupe_key'], 'uk_ntf_dedupe');
            $table->index(['customer_id', 'user_id', 'read_at', 'id'], 'idx_ntf_inbox');
            $table->index(['customer_id', 'subject_type', 'subject_id', 'type', 'created_at'], 'idx_ntf_subject');
            $table->index('created_at', 'idx_ntf_created');
            $table->foreign('customer_id', 'fk_ntf_customer')->references('id')->on('saas_customers')->restrictOnDelete();
            $table->foreign(['user_id', 'customer_id'], 'fk_ntf_user')->references(['id', 'customer_id'])->on('users')->cascadeOnDelete();
            $table->foreign('actor_id', 'fk_ntf_actor')->references('id')->on('users')->nullOnDelete();
        });

        Schema::table('core_assessment_quiz_assignments', function (Blueprint $table): void {
            $table->timestamp('open_notified_at')->nullable()->after('series_date');
            $table->timestamp('due_notified_at')->nullable()->after('open_notified_at');
            $table->index(['status', 'open_notified_at', 'opens_at'], 'idx_asm_qa_notify_open');
            $table->index(['status', 'due_notified_at', 'due_at'], 'idx_asm_qa_notify_due');
        });

        $now = now();
        DB::table('core_assessment_quiz_assignments')->update(['open_notified_at' => $now]);
        DB::table('core_assessment_quiz_assignments')->whereNotNull('due_at')->update(['due_notified_at' => $now]);

        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        DB::statement("ALTER TABLE notification_inbox
            ADD CONSTRAINT chk_ntf_type CHECK (type REGEXP '^[a-z][a-z_]*\\\\.[a-z][a-z_]*$'),
            ADD CONSTRAINT chk_ntf_subject CHECK ((subject_type IS NULL) = (subject_id IS NULL)),
            ADD CONSTRAINT chk_ntf_data CHECK (JSON_VALID(data) AND JSON_TYPE(data) = 'OBJECT'),
            ADD CONSTRAINT chk_ntf_dedupe CHECK (dedupe_key IS NULL OR CHAR_LENGTH(dedupe_key) > 0)");
        DB::statement('ALTER TABLE core_assessment_quiz_assignments
            ADD CONSTRAINT chk_asm_qa_due_notified CHECK (due_notified_at IS NULL OR due_at IS NOT NULL)');
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE core_assessment_quiz_assignments DROP CONSTRAINT chk_asm_qa_due_notified');
        }
        Schema::table('core_assessment_quiz_assignments', function (Blueprint $table): void {
            $table->dropIndex('idx_asm_qa_notify_open');
            $table->dropIndex('idx_asm_qa_notify_due');
            $table->dropColumn(['open_notified_at', 'due_notified_at']);
        });
        Schema::dropIfExists('notification_inbox');
    }
};
