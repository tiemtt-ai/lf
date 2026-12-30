<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** docs/database/saas/saas_customer_settings.md; first used by the tenant's external AI approval (ADR-0018, ADR-0046). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saas_customer_settings', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('customer_id');
            $table->string('setting_group', 100);
            $table->string('setting_key', 100);
            $table->longText('setting_value')->nullable();
            $table->string('value_type', 30)->default('string');
            $table->boolean('is_public')->default(false);
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index('customer_id', 'idx_scs_customer');
            $table->unique(['customer_id', 'setting_group', 'setting_key'], 'uk_scs_key');
            $table->foreign('customer_id', 'fk_scs_customer')->references('id')->on('saas_customers')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saas_customer_settings');
    }
};
