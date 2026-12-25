<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AuditLog
{
    public static function record(
        Request $request,
        int $customerId,
        string $action,
        ?int $targetUserId,
        ?array $before = null,
        ?array $after = null
    ): void {
        self::write($customerId, $action, $targetUserId, $before, $after, $request->user()?->id, $request->ip());
    }

    /** An action of LearnForge itself, for example a scheduled command: no actor and no address. */
    public static function system(int $customerId, string $action, ?int $targetUserId, ?array $before = null, ?array $after = null): void
    {
        self::write($customerId, $action, $targetUserId, $before, $after, null, null);
    }

    private static function write(int $customerId, string $action, ?int $targetUserId, ?array $before, ?array $after, ?int $actorId, ?string $ip): void
    {
        DB::table('saas_audit_logs')->insert([
            'customer_id' => $customerId,
            'actor_id' => $actorId,
            'target_user_id' => $targetUserId,
            'action' => $action,
            'before' => $before === null ? null : json_encode($before, JSON_THROW_ON_ERROR),
            'after' => $after === null ? null : json_encode($after, JSON_THROW_ON_ERROR),
            'ip_address' => $ip,
            'created_at' => now(),
        ]);
    }
}
