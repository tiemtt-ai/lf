<?php

namespace App\Console\Commands;

use App\Support\AuditLog;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * A registration whose owner never proved the email gives its address and email back after seven days
 * (LF-Core-Auth § Tenant Registration). Nothing is deleted: tenant and account stay, inactive, under other names.
 */
class ReleaseUnverifiedTenants extends Command
{
    private const DAYS = 7;

    protected $signature = 'tenant:release-unverified {--dry-run : List them, change nothing}';

    protected $description = 'Release the address and email of tenants whose owner never verified the email.';

    public function handle(): int
    {
        $released = 0;
        foreach ($this->abandoned()->orderBy('customers.id')->pluck('customers.id') as $customerId) {
            if ($this->option('dry-run')) {
                $this->line('Tenant '.$customerId);

                continue;
            }

            $released += (int) DB::transaction(fn (): bool => $this->release((int) $customerId));
        }

        $this->info('Released: '.$released);

        return self::SUCCESS;
    }

    /**
     * Never used: the owner is the only account, has not been changed since registration and never verified, and the tenant
     * did nothing but sign in. An owner who verified once and later changed email fails the `updated_at` and audit checks.
     */
    private function abandoned(): Builder
    {
        return DB::table('saas_customers as customers')
            ->join('users as owners', fn ($join) => $join
                ->on('owners.id', '=', 'customers.owner_user_id')
                ->on('owners.customer_id', '=', 'customers.id'))
            ->where('customers.status', 'active')
            ->whereNull('customers.custom_domain')
            ->where('customers.created_at', '<', now()->subDays(self::DAYS))
            ->whereNull('owners.email_verified_at')
            ->whereColumn('owners.updated_at', 'owners.created_at')
            ->whereNotExists(fn (Builder $query) => $query->from('users')
                ->whereColumn('users.customer_id', 'customers.id')
                ->whereColumn('users.id', '!=', 'owners.id'))
            // The registration itself is on record; without that record nothing is known about the tenant, so it is left alone.
            ->whereExists(fn (Builder $query) => $query->from('saas_audit_logs as logs')
                ->whereColumn('logs.customer_id', 'customers.id')
                ->whereColumn('logs.target_user_id', 'owners.id')
                ->where('logs.action', 'user.created'))
            ->whereNotExists(fn (Builder $query) => $query->from('saas_audit_logs as logs')
                ->whereColumn('logs.customer_id', 'customers.id')
                ->whereNotIn('logs.action', ['user.created', 'auth.login', 'auth.login_limited']));
    }

    private function release(int $customerId): bool
    {
        // Asked again under the lock: the owner may have verified since the list was read.
        $customer = $this->abandoned()->where('customers.id', $customerId)->lockForUpdate()
            ->first(['customers.id', 'customers.slug', 'customers.owner_user_id']);

        if (! $customer) {
            return false;
        }

        DB::table('users')->where('customer_id', $customerId)->where('id', $customer->owner_user_id)->update([
            'email' => 'released-'.$customer->owner_user_id.'@released.invalid',
            'status' => 'inactive',
            'updated_at' => now(),
        ]);
        DB::table('saas_customers')->where('id', $customerId)->update([
            'slug' => $customer->slug.'-released-'.$customerId,
            'subdomain' => null,
            'status' => 'inactive',
            'updated_at' => now(),
        ]);
        AuditLog::system($customerId, 'customer.registration_released', (int) $customer->owner_user_id, ['slug' => $customer->slug]);

        return true;
    }
}
