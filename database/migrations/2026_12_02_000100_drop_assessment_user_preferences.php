<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ADR-0036 Amendment 1.10 (D6.10–D6.11): the framework comes from the category of what is being written, so there is
 * no "Đang soạn cho" to remember and core_assessment_user_preferences goes. down() puts the empty table back.
 */
return new class extends Migration
{
    private const FRAMEWORKS = ['language', 'primary', 'lower_secondary', 'upper_secondary', 'general'];

    public function up(): void
    {
        Schema::dropIfExists('core_assessment_user_preferences');
    }

    public function down(): void
    {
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

        if (DB::getDriverName() !== 'sqlite') {
            $frameworks = "'".implode("','", self::FRAMEWORKS)."'";
            DB::statement("ALTER TABLE core_assessment_user_preferences
                ADD CONSTRAINT chk_asm_up_framework CHECK (current_framework IN ({$frameworks}))");
        }
    }
};
