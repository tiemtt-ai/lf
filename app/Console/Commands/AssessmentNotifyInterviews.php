<?php

namespace App\Console\Commands;

use App\Services\Assessment\AssessmentInterviewService;
use Illuminate\Console\Command;

/**
 * "Sắp đến giờ thi Nói" (ADR-0038 D6.1): tells each student 24 hours before their ca of a chặng Nói hẹn giờ. A booking
 * made within 24 hours of its ca is marked at booking and never told. Local database only.
 */
class AssessmentNotifyInterviews extends Command
{
    protected $signature = 'assessment:notify-interviews';

    protected $description = 'Remind students of their speaking interview 24 hours before its time.';

    public function handle(AssessmentInterviewService $interviews): int
    {
        $sent = $interviews->remind();
        $this->info("Sent {$sent} notification(s).");

        return self::SUCCESS;
    }
}
