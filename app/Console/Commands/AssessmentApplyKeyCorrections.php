<?php

namespace App\Console\Commands;

use App\Services\Assessment\AssessmentKeyCorrectionService;
use Illuminate\Console\Command;
use Throwable;

/**
 * Sửa đáp án (ADR-0036 Amendment 1.8, D9.6.5): finishes grading the attempts again for corrections whose save ran out
 * of time or died. Grading again is safe to repeat, so each one simply runs from the start. Local database only.
 */
class AssessmentApplyKeyCorrections extends Command
{
    protected $signature = 'assessment:apply-key-corrections';

    protected $description = 'Finish grading attempts again for answer key corrections not applied yet.';

    public function handle(AssessmentKeyCorrectionService $corrections): int
    {
        $done = 0;
        foreach ($corrections->unfinished() as $correction) {
            try {
                $done += (int) $corrections->apply((int) $correction->customer_id, (int) $correction->id);
            } catch (Throwable $e) {
                // One failing does not stop the rest; it is tried again next minute.
                report($e);
            }
        }
        $this->info("Applied {$done} correction(s).");

        return self::SUCCESS;
    }
}
