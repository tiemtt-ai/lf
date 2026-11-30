<?php

namespace App\Console\Commands;

use App\Services\Notifications\NotificationService;
use Illuminate\Console\Command;

/**
 * Giữ và dọn (ADR-0037 D6): deletes notifications older than 90 days, of every tenant. Local database only.
 */
class NotificationsPrune extends Command
{
    protected $signature = 'notifications:prune';

    protected $description = 'Delete web notifications older than 90 days.';

    public function handle(NotificationService $notifications): int
    {
        $deleted = $notifications->prune();
        $this->info("Deleted {$deleted} notification(s).");

        return self::SUCCESS;
    }
}
