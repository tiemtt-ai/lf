<?php

namespace App\Console\Commands;

use App\Services\Assessment\AssessmentAssignmentNotifier;
use Illuminate\Console\Command;

/**
 * Nhắc Lượt giao (ADR-0037 D4): sends "Bài đã mở" and "Sắp hết hạn" whose time has come, missed ones while still in
 * time. Local database only.
 */
class AssessmentNotifyAssignments extends Command
{
    protected $signature = 'assessment:notify-assignments';

    protected $description = 'Send the opened and due-soon notifications of quiz assignments whose time has come.';

    public function handle(AssessmentAssignmentNotifier $notifier): int
    {
        $sent = $notifier->run();
        $this->info("Sent {$sent} notification(s).");

        return self::SUCCESS;
    }
}
