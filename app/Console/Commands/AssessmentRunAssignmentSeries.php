<?php

namespace App\Console\Commands;

use App\Services\Assessment\AssessmentAssignmentSeriesService;
use Illuminate\Console\Command;

/**
 * Giao lặp lại (ADR-0036 Amendment 1.4, D4.7): makes the assignment of every series date whose opening time has come,
 * missed ones too while still in time. Local database only.
 */
class AssessmentRunAssignmentSeries extends Command
{
    protected $signature = 'assessment:run-assignment-series';

    protected $description = 'Give the quizzes of weekly assignment series whose opening time has come.';

    public function handle(AssessmentAssignmentSeriesService $series): int
    {
        $made = $series->run();
        $this->info("Made {$made} assignment(s).");

        return self::SUCCESS;
    }
}
