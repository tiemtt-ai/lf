<?php

namespace App\Services\Assessment\Capture;

use App\Contracts\Ai\UsageReconciliationEvidenceReader;
use App\Support\Ai\QuotaReservationHandle;
use App\Support\Ai\UsageReconciliationEvidence;
use Illuminate\Support\Facades\DB;

/**
 * What LF knows about a capture call whose pages are still held (ADR-0046 D5.5): a call that left no answer used no page.
 * Two facts prove it, neither is elapsed time: the gate recorded that the adapter threw, or the attempt that made the call
 * is closed while its run never finished (its worker died). Anything else stays unknown and stays held.
 */
final class CaptureUsageEvidence implements UsageReconciliationEvidenceReader
{
    public function read(QuotaReservationHandle $handle): ?UsageReconciliationEvidence
    {
        if ($handle->usageType !== CaptureGate::USAGE_TYPE || $handle->unit !== CaptureGate::UNIT) {
            return null;
        }
        $run = DB::table('ai_model_runs')->where('customer_id', $handle->customerId)->where('run_uuid', $handle->runUuid)
            ->whereIn('purpose', CaptureGate::PURPOSES)->first(['status', 'error_code', 'correlation_id', 'user_id']);
        $proof = match (true) {
            $run === null => null,
            $run->status === 'failed' && $run->error_code === 'AI_PROVIDER_CALL_FAILED' => 'no_answer',
            in_array($run->status, ['queued', 'running'], true) && $this->abandoned($handle->customerId, $run) => 'abandoned',
            default => null,
        };

        return $proof === null ? null : new UsageReconciliationEvidence($handle->customerId, $handle->reservationId, $handle->runUuid,
            $handle->usageType, $handle->unit, 0.0, now()->utc()->toDateTimeImmutable(), hash('sha256', $handle->runUuid.'|'.$proof));
    }

    /** The run belongs to an attempt of one of its author's captures that is no longer being worked on. */
    private function abandoned(int $customerId, object $run): bool
    {
        if ($run->correlation_id === null || $run->user_id === null) {
            return false;
        }
        $captures = DB::table(AssessmentCaptureService::TABLE)->where('customer_id', $customerId)->where('created_by', $run->user_id)
            ->orderByDesc('id')->limit(500)->get(['capture_uuid', 'attempt_no', 'status']);
        foreach ($captures as $capture) {
            for ($attempt = (int) $capture->attempt_no; $attempt >= 1; $attempt--) {
                foreach (CaptureGate::STEPS as $step) {
                    if (CaptureGate::correlation($capture->capture_uuid, $attempt, $step) === $run->correlation_id) {
                        return $attempt < (int) $capture->attempt_no || ! in_array($capture->status, AssessmentCaptureService::RUNNING, true);
                    }
                }
            }
        }

        return false;
    }
}
