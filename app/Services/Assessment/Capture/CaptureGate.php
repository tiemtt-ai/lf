<?php

namespace App\Services\Assessment\Capture;

use App\Contracts\Ai\CommercialEntitlements;
use App\Contracts\Ai\ExternalProcessingApprovals;
use App\Contracts\Ai\QuestionCaptureProvider;
use App\Contracts\Ai\UsageQuotaReserver;
use App\Exceptions\AiProviderGateException;
use App\Exceptions\QuestionCaptureFailure;
use App\Services\Ai\QuestionCaptureAdapter;
use App\Services\AiProviderExecutionGate;
use App\Support\Ai\ProviderGateRequest;
use App\Support\TenantContext;
use Closure;
use Ramsey\Uuid\Uuid;
use Throwable;

/** The only way a capture reaches a provider (ADR-0046 D5): one gated run per call, counted in pages. */
final class CaptureGate
{
    public const PURPOSE = 'assessment_question_capture';

    /** Câu tương tự (D10): sends bank questions instead of pages, counted in the same pages. */
    public const VARIANT = 'assessment_question_variant';

    public const PURPOSES = [self::PURPOSE, self::VARIANT];

    public const UNIT = 'page';

    public const USAGE_TYPE = 'question_capture_page';

    /** The two calls of an attempt. */
    public const STEPS = ['read', 'check'];

    public function __construct(
        private readonly AiProviderExecutionGate $gate,
        private readonly QuestionCaptureProvider $provider,
        private readonly ExternalProcessingApprovals $approvals,
        private readonly CommercialEntitlements $entitlements,
        private readonly UsageQuotaReserver $quota,
    ) {}

    /** Whether the centre has the feature on: buttons and pages show only then. The gate decides again on every call. */
    public function enabled(int $customerId, string $purpose = self::PURPOSE): bool
    {
        return filled(config('ai.question_capture.provider'))
            && $this->provider->provider() === config('ai.question_capture.provider')
            && $this->approvals->approves($customerId, $this->request($purpose, 'availability', null, 1))
            && $this->entitlements->hasActiveEntitlement($customerId, (string) config('ai.usage_feature_keys.'.$purpose));
    }

    /**
     * @param  string  $correlationId  names this attempt of this step: the same one never calls twice
     * @param  Closure(QuestionCaptureProvider, string): array{data: array<string, mixed>, input_tokens: int, output_tokens: int}  $call
     * @param  Closure(array<string, mixed>): void  $assert
     * @return array{data: array<string, mixed>, run_uuid: string}
     */
    public function run(string $purpose, string $correlationId, int $userId, float $hold, float $charge, Closure $call, Closure $assert): array
    {
        $request = $this->request($purpose, $correlationId, $userId, $hold);
        $decision = $this->gate->authorize($request);
        if (! $decision->allowed) {
            throw new QuestionCaptureFailure(self::refusal($decision->errorCode, $decision->blockedStep));
        }
        $adapter = new QuestionCaptureAdapter($this->provider, $call, $assert, $charge);
        try {
            // Authorized again inside, and a refusal there is returned, not thrown.
            $decision = $this->gate->execute($request, static fn (): QuestionCaptureAdapter => $adapter, $decision->execution);
        } catch (AiProviderGateException $exception) {
            // The gate keeps the pages of a call that crossed to the provider; this one left no answer (D5.5).
            $this->settle((int) TenantContext::customerId());
            throw new QuestionCaptureFailure($adapter->failure() ?? ($exception->errorCode === 'AI_RUN_ALREADY_EXECUTED' ? 'interrupted' : 'provider_failed'));
        }
        if (! $decision->allowed) {
            throw new QuestionCaptureFailure(self::refusal($decision->errorCode, $decision->blockedStep));
        }

        return ['data' => $adapter->data() ?? throw new QuestionCaptureFailure('provider_failed'), 'run_uuid' => $decision->runUuid];
    }

    /** Always the same for one step of one attempt, so the gate never calls the provider twice for it. */
    public static function correlation(string $captureUuid, int $attempt, string $step): string
    {
        return Uuid::uuid5($captureUuid, $attempt.':'.$step)->toString();
    }

    /**
     * Gives back the pages held by calls that left no answer (D5.5); CaptureUsageEvidence says which. It never stops the
     * caller: pages still held are only counted against the month.
     */
    public function settle(int $customerId): void
    {
        try {
            $this->quota->reconcileUnsettled($customerId);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    private function request(string $purpose, string $correlationId, ?int $userId, float $hold): ProviderGateRequest
    {
        return new ProviderGateRequest(
            provider: (string) config('ai.question_capture.provider'),
            model: (string) config('ai.question_capture.model'),
            purpose: $purpose,
            dataClasses: (array) config('ai.question_capture.data_classes.'.$purpose),
            executionRegion: (string) config('ai.question_capture.execution_region'),
            retentionClass: (string) config('ai.question_capture.retention_class'),
            correlationId: $correlationId,
            userId: $userId,
            quotaQuantity: $hold,
            quotaUnit: self::UNIT,
            usageType: self::USAGE_TYPE,
        );
    }

    private static function refusal(?string $code, ?string $step): string
    {
        return $code === 'AI_QUOTA_EXCEEDED' && $step !== 'entitlement' ? 'quota' : 'not_enabled';
    }
}
