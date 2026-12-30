<?php

namespace App\Services\Ai;

use App\Contracts\Ai\QuestionCaptureProvider;
use App\Exceptions\QuestionCaptureFailure;

/** The bound default while no provider is configured: it supports no model, so the gate refuses it before any call. */
final class UnavailableQuestionCaptureProvider implements QuestionCaptureProvider
{
    public function provider(): string
    {
        return 'unconfigured';
    }

    public function supportsModel(string $model): bool
    {
        return false;
    }

    public function answer(string $model, string $instructions, array $pages, string $schemaName, array $schema): array
    {
        throw new QuestionCaptureFailure('not_enabled');
    }
}
