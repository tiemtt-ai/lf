<?php

namespace App\Console\Commands;

use App\Services\Assessment\AssessmentQuestionImportService;
use Illuminate\Console\Command;

/**
 * Nhập Excel kèm .zip (ADR-0036 Amendment 1.23): an import unpacks into storage/app/tmp and deletes the folder when
 * done; a fatal error (memory, time limit) skips that, so folders older than an hour are swept here. Local disk only.
 */
class AssessmentPruneImportTemp extends Command
{
    protected $signature = 'assessment:prune-import-temp';

    protected $description = 'Delete unpacked question-import .zip folders older than an hour.';

    public function handle(AssessmentQuestionImportService $import): int
    {
        $deleted = $import->pruneTemp();
        $this->info("Deleted {$deleted} folder(s).");

        return self::SUCCESS;
    }
}
