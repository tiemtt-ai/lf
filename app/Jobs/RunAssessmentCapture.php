<?php

namespace App\Jobs;

use App\Services\Assessment\Capture\AssessmentCaptureService;
use App\Services\Assessment\Capture\CaptureRunner;
use App\Support\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Reads one attempt of a capture (ADR-0046). It is never retried by the queue: a second provider call is the author's
 * choice (Thử lại), so what a dropped worker leaves is closed by failed() or by `assessment:capture-prune`.
 */
final class RunAssessmentCapture implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /** Checks for the virus scan every few seconds, for ten minutes. */
    private const SCAN_WAIT_SECONDS = 5;

    private const SCAN_MAX_WAITS = 120;

    public int $tries = 1;

    /** Two provider calls and a conversion; under the queue's retry_after (3900 s). */
    public int $timeout = 2700;

    public function __construct(
        public readonly int $customerId,
        public readonly int $captureId,
        public readonly int $attempt,
        public readonly int $waits = 0,
    ) {
        $this->onQueue((string) config('ai.question_capture.queue', 'default'));
    }

    public function handle(CaptureRunner $runner, AssessmentCaptureService $captures): void
    {
        $customer = DB::table('saas_customers')->where('id', $this->customerId)->first();
        if ($customer === null) {
            return;
        }
        $previous = TenantContext::customer();
        TenantContext::set($customer);
        try {
            if ($customer->status !== 'active') {
                $captures->stop($this->customerId, $this->captureId, $this->attempt, 'not_enabled');
            } elseif (! $runner->run($this->customerId, $this->captureId, $this->attempt)) {
                if ($this->waits >= self::SCAN_MAX_WAITS) {
                    $captures->stop($this->customerId, $this->captureId, $this->attempt, 'scan_timeout');
                } else {
                    self::dispatch($this->customerId, $this->captureId, $this->attempt, $this->waits + 1)->delay(now()->addSeconds(self::SCAN_WAIT_SECONDS));
                }
            }
        } finally {
            TenantContext::set($previous);
        }
    }

    public function failed(?Throwable $exception): void
    {
        app(AssessmentCaptureService::class)->stop($this->customerId, $this->captureId, $this->attempt, 'interrupted');
    }
}
