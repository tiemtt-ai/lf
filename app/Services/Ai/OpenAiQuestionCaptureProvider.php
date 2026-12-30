<?php

namespace App\Services\Ai;

use App\Contracts\Ai\QuestionCaptureProvider;
use App\Exceptions\QuestionCaptureFailure;
use App\Support\Ai\CapturePage;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * OpenAI Responses API for reading exam pages (ADR-0046 D3): `store: false`, no tools, an answer bound to a strict JSON
 * schema. Only the page images, their text layer and the instructions are sent — no tenant, author or learner data.
 */
final class OpenAiQuestionCaptureProvider implements QuestionCaptureProvider
{
    private const ENDPOINT = 'https://api.openai.com/v1/responses';

    public function provider(): string
    {
        return 'openai';
    }

    public function supportsModel(string $model): bool
    {
        return in_array($model, (array) config('ai.providers.openai.models', []), true);
    }

    public function answer(string $model, string $instructions, array $pages, string $schemaName, array $schema): array
    {
        $key = (string) config('services.openai.key');
        if ($key === '') {
            throw new QuestionCaptureFailure('not_enabled');
        }

        $content = [['type' => 'input_text', 'text' => $instructions]];
        foreach ($pages as $page) {
            $content[] = ['type' => 'input_text', 'text' => self::pageLabel($page)];
            $content[] = ['type' => 'input_image', 'detail' => 'high',
                'image_url' => 'data:'.$page->mimeType.';base64,'.base64_encode((string) file_get_contents($page->path))];
        }

        try {
            $response = Http::withToken($key)->acceptJson()->connectTimeout(20)
                ->timeout((int) config('ai.question_capture.timeout_seconds', 900))
                ->post(self::ENDPOINT, [
                    'model' => $model,
                    'store' => false,
                    'reasoning' => ['effort' => (string) config('ai.question_capture.effort', 'medium')],
                    'max_output_tokens' => (int) config('ai.question_capture.max_output_tokens', 64000),
                    'input' => [['role' => 'user', 'content' => $content]],
                    'text' => ['format' => ['type' => 'json_schema', 'name' => $schemaName, 'strict' => true, 'schema' => $schema]],
                ]);
        } catch (ConnectionException) {
            throw new QuestionCaptureFailure('provider_busy');
        }

        if ($response->failed()) {
            // The provider's code only: its message may quote the request.
            $code = $response->json('error.code') ?? $response->json('error.type');
            Log::warning('OpenAI question capture call failed.', ['status' => $response->status(),
                'code' => is_string($code) && preg_match('/^[a-z0-9_.]{1,60}$/', $code) ? $code : null]);

            throw new QuestionCaptureFailure($response->status() === 429 || $response->serverError() ? 'provider_busy' : 'provider_failed');
        }

        $body = (array) $response->json();
        if (($body['status'] ?? null) !== 'completed') {
            throw new QuestionCaptureFailure(($body['incomplete_details']['reason'] ?? null) === 'max_output_tokens' ? 'output_too_long' : 'refused');
        }
        $parts = collect($body['output'] ?? [])->flatMap(fn ($item) => is_array($item) ? ($item['content'] ?? []) : [])->filter(fn ($part) => is_array($part));
        if ($parts->contains(fn (array $part) => ($part['type'] ?? null) === 'refusal')) {
            throw new QuestionCaptureFailure('refused');
        }
        $data = json_decode($parts->where('type', 'output_text')->pluck('text')->implode(''), true);
        if (! is_array($data)) {
            throw new QuestionCaptureFailure('provider_failed');
        }

        return [
            'data' => $data,
            'input_tokens' => (int) ($body['usage']['input_tokens'] ?? 0),
            'output_tokens' => (int) ($body['usage']['output_tokens'] ?? 0),
        ];
    }

    private static function pageLabel(CapturePage $page): string
    {
        $text = trim((string) $page->text);

        return "Trang {$page->number}".($text === '' ? ':' : ". Lớp chữ của trang (đối chiếu dấu tiếng Việt, ảnh là căn cứ):\n<<<\n{$text}\n>>>");
    }
}
