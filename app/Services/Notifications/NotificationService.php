<?php

namespace App\Services\Notifications;

use App\Support\Notifications\NotificationTypes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Hộp thư thông báo trong web (ADR-0037, notification_inbox): sending to many people at once, the bell's unread count
 * and latest rows, marking read and pruning. Every read is the signed-in person's own rows of the current tenant.
 */
final class NotificationService
{
    public const TABLE = 'notification_inbox';

    /** Rows kept, in days (D6). */
    public const KEEP_DAYS = 90;

    /** Rows in the bell (D3.2). */
    public const LIST_LIMIT = 30;

    private const CHUNK = 500;

    /**
     * Sends one notification to each person (D5.1): bulk inserts; with a dedupe key a person who already has it is
     * skipped (D2.4). Returns how many rows were added.
     *
     * @param  list<int>  $userIds  people of this tenant
     * @param  array<string, mixed>  $data
     */
    public function send(int $customerId, string $type, array $userIds, array $data, ?string $subjectType = null, ?int $subjectId = null,
        ?int $actorId = null, ?string $dedupeKey = null): int
    {
        $now = now();
        $payload = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $added = 0;
        foreach (array_chunk(array_values(array_unique($userIds)), self::CHUNK) as $chunk) {
            $added += DB::table(self::TABLE)->insertOrIgnore(array_map(fn (int $userId) => [
                'customer_id' => $customerId,
                'user_id' => $userId,
                'type' => $type,
                'subject_type' => $subjectType,
                'subject_id' => $subjectId,
                'actor_id' => $actorId,
                'data' => $payload,
                'dedupe_key' => $dedupeKey,
                'created_at' => $now,
            ], $chunk));
        }

        return $added;
    }

    public function unreadCount(int $customerId, int $userId): int
    {
        return DB::table(self::TABLE)->where('customer_id', $customerId)->where('user_id', $userId)->whereNull('read_at')->count();
    }

    /**
     * The bell's rows, newest first, with their sentence and time.
     *
     * @return list<array{id: int, text: string, icon: string, read: bool, time: string, at: string}>
     */
    public function latest(int $customerId, int $userId): array
    {
        $now = now();

        return DB::table(self::TABLE)->where('customer_id', $customerId)->where('user_id', $userId)
            ->orderByDesc('id')->limit(self::LIST_LIMIT)->get()
            ->map(function (object $row) use ($now): array {
                $created = Carbon::parse($row->created_at);

                return NotificationTypes::present($row) + [
                    'id' => (int) $row->id,
                    'read' => $row->read_at !== null,
                    // "5 phút trước"; past a week the date itself (D3.2).
                    'time' => $created->gt($now->copy()->subDays(7)) ? $created->diffForHumans($now) : $created->format('H:i d/m/Y'),
                    'at' => $created->toIso8601String(),
                ];
            })->all();
    }

    /** Opens a row of this person: marks it read and returns where it leads (null: nowhere). */
    public function open(int $customerId, int $userId, int $id): ?string
    {
        $row = DB::table(self::TABLE)->where('customer_id', $customerId)->where('user_id', $userId)->where('id', $id)->first();
        abort_if(! $row, 404);
        if ($row->read_at === null) {
            DB::table(self::TABLE)->where('id', $id)->whereNull('read_at')->update(['read_at' => now()]);
        }

        return NotificationTypes::url($row);
    }

    public function markAllRead(int $customerId, int $userId): void
    {
        DB::table(self::TABLE)->where('customer_id', $customerId)->where('user_id', $userId)->whereNull('read_at')->update(['read_at' => now()]);
    }

    /** Deletes rows older than KEEP_DAYS, of every tenant (D6). Returns how many. */
    public function prune(?Carbon $now = null): int
    {
        $before = ($now ?? now())->copy()->subDays(self::KEEP_DAYS);
        $deleted = 0;
        do {
            $ids = DB::table(self::TABLE)->where('created_at', '<', $before)->orderBy('id')->limit(1000)->pluck('id');
            $deleted += $ids->isEmpty() ? 0 : DB::table(self::TABLE)->whereIn('id', $ids)->delete();
        } while ($ids->count() === 1000);

        return $deleted;
    }
}
