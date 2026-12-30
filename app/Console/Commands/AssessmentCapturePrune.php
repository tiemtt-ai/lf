<?php

namespace App\Console\Commands;

use App\Services\Assessment\Capture\AssessmentCaptureService;
use App\Services\Assessment\Capture\CaptureFiles;
use Illuminate\Console\Command;

/** Deletes what question captures keep after 7 days and stops the ones a worker dropped (ADR-0046 D7.2). */
class AssessmentCapturePrune extends Command
{
    protected $signature = 'assessment:capture-prune';

    protected $description = 'Purge expired question captures and stop interrupted ones.';

    public function handle(AssessmentCaptureService $captures): int
    {
        $result = $captures->prune();
        $folders = CaptureFiles::sweepWorkspaces();
        $this->info("Stopped {$result['stopped']}, purged {$result['purged']}, removed {$folders} folder(s).");

        return self::SUCCESS;
    }
}
