<?php

namespace App\Console\Commands;

use App\Services\Assessment\Capture\CaptureGate;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Turns Tạo đề từ ảnh, tệp and AI tạo câu tương tự on or off for one centre (ADR-0046, Bật cho một trung tâm): the centre's consent to the provider
 * (ADR-0018) and its monthly pages. Until a plan sells the feature, this operator grant is the only source of the right.
 */
class AssessmentCaptureEnable extends Command
{
    protected $signature = 'assessment:capture-enable {customer : saas_customers.id}
        {--pages= : Pages per month}
        {--accept-retention : The centre accepts that the provider keeps its logs for up to 30 days}
        {--off : Turn it off}';

    protected $description = 'Turn question capture (ADR-0046) on or off for one tenant.';

    public function handle(): int
    {
        $customer = DB::table('saas_customers')->where('id', (int) $this->argument('customer'))->first(['id', 'name']);
        if ($customer === null) {
            $this->error('No such customer.');

            return self::FAILURE;
        }
        $off = (bool) $this->option('off');
        $pages = (int) $this->option('pages');
        $provider = (string) config('ai.question_capture.provider');
        if ($provider === '') {
            $this->error('AI_CAPTURE_PROVIDER is empty: no provider is configured on this server.');

            return self::FAILURE;
        }
        if (! $off && ($pages < 1 || ! $this->option('accept-retention'))) {
            $this->error('--pages (at least 1) and --accept-retention are both needed.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($customer, $off, $pages, $provider): void {
            DB::table('saas_customers')->where('id', $customer->id)->lockForUpdate()->first(['id']);
            $now = now()->utc();
            foreach (CaptureGate::PURPOSES as $purpose) {
                DB::table('saas_customer_settings')->updateOrInsert(
                    ['customer_id' => $customer->id, 'setting_group' => 'ai', 'setting_key' => "ai.external_processing.{$provider}.{$purpose}"],
                    ['value_type' => 'json', 'is_public' => false, 'updated_at' => $now, 'setting_value' => json_encode([
                        'approved' => ! $off,
                        'data_classes' => (array) config('ai.question_capture.data_classes.'.$purpose),
                        'execution_regions' => [config('ai.question_capture.execution_region')],
                        'retention_classes' => [config('ai.question_capture.retention_class')],
                        ($off ? 'withdrawn_at' : 'approved_at') => $now->toIso8601String(),
                    ], JSON_THROW_ON_ERROR)],
                );
            }
            DB::table('saas_customer_settings')->where('customer_id', $customer->id)->whereNull('created_at')->update(['created_at' => $now]);

            // A right is closed, never rewritten: usage of the past months points at it.
            $feature = (string) config('ai.usage_feature_keys.'.CaptureGate::PURPOSE);
            $active = DB::table('saas_entitlements')->where('customer_id', $customer->id)->where('feature_key', $feature)->where('status', 'active')->lockForUpdate()->get();
            if (! $off && $active->count() === 1 && $active[0]->entitlement_value === (string) $pages && $active[0]->effective_to === null) {
                return;
            }
            DB::table('saas_entitlements')->whereIn('id', $active->pluck('id'))->update(['status' => 'inactive', 'effective_to' => $now, 'updated_at' => $now]);
            if (! $off) {
                DB::table('saas_entitlements')->insert([
                    'customer_id' => $customer->id, 'feature_key' => $feature, 'entitlement_type' => 'integer', 'entitlement_value' => (string) $pages,
                    'quota_unit' => CaptureGate::UNIT, 'quota_period_type' => 'monthly', 'quota_timezone' => 'Asia/Ho_Chi_Minh',
                    'source_type' => 'plan_feature', 'source_id' => 0, 'effective_from' => $now, 'status' => 'active',
                    'metadata' => json_encode(['granted_by' => 'operator', 'adr' => 'ADR-0046']), 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        });
        $this->info($off ? "Off for {$customer->name}." : "On for {$customer->name}: {$pages} pages a month.");

        return self::SUCCESS;
    }
}
