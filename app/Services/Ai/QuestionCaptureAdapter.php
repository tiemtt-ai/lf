<?php

namespace App\Services\Ai;

use App\Contracts\Ai\AiProviderAdapter;
use App\Contracts\Ai\QuestionCaptureProvider;
use App\Exceptions\QuestionCaptureFailure;
use App\Support\Ai\AllowedExecution;
use Closure;
use Throwable;

/**
 * One capture call behind the gate (ADR-0046 D5). The answer is checked inside execute(), so an unusable one leaves a
 * `failed` run; the gate hides the exception, so its safe code is kept in failure() for the author's message.
 */
final class QuestionCaptureAdapter implements AiProviderAdapter
{
    private ?array $data = null;

    private ?string $failure = null;

    /**
     * @param  Closure(QuestionCaptureProvider, string): array{data: array<string, mixed>, input_tokens: int, output_tokens: int}  $call
     * @param  Closure(array<string, mixed>): void  $assert  throws QuestionCaptureFailure when the answer cannot be used
     * @param  float  $charge  pages settled against the tenant's quota
     */
    public function __construct(
        private readonly QuestionCaptureProvider $provider,
        private readonly Closure $call,
        private readonly Closure $assert,
        private readonly float $charge,
    ) {}

    public function provider(): string
    {
        return $this->provider->provider();
    }

    public function supportsModel(string $model): bool
    {
        return $this->provider->supportsModel($model);
    }

    /** @return array<string, mixed>|null the checked answer; null until execute() succeeded */
    public function data(): ?array
    {
        return $this->data;
    }

    public function failure(): ?string
    {
        return $this->failure;
    }

    public function execute(AllowedExecution $execution): array
    {
        $model = $execution->request->model;
        $started = hrtime(true);
        try {
            $answer = ($this->call)($this->provider, $model);
            ($this->assert)($answer['data']);
        } catch (Throwable $exception) {
            $this->failure = $exception instanceof QuestionCaptureFailure ? $exception->errorCode : 'provider_failed';

            throw $exception;
        }
        $this->data = $answer['data'];
        // Not a config path: a model name has dots of its own.
        $price = config('ai.question_capture.prices')[$model] ?? null;

        return [
            'quota_quantity' => $this->charge,
            'input_tokens' => $answer['input_tokens'],
            'output_tokens' => $answer['output_tokens'],
            'total_tokens' => $answer['input_tokens'] + $answer['output_tokens'],
            'latency_ms' => (int) ((hrtime(true) - $started) / 1_000_000),
            ...(is_array($price) ? [
                'estimated_cost' => round(($answer['input_tokens'] * $price['input'] + $answer['output_tokens'] * $price['output']) / 1_000_000, 6),
                'currency' => 'USD',
            ] : []),
        ];
    }
}
