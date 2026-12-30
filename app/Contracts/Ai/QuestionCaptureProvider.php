<?php

namespace App\Contracts\Ai;

use App\Support\Ai\CapturePage;

/**
 * Reads exam pages into the shape of App\Support\Ai\QuestionCaptureContract (ADR-0046 D4). Assessment only knows this
 * port: another provider means another implementation, no change of schema or screens.
 *
 * Implementations resolve their credential at call time, after the gate returned `allowed`, and throw
 * App\Exceptions\QuestionCaptureFailure with a code of its closed list; the message of a provider never leaves them.
 */
interface QuestionCaptureProvider
{
    public function provider(): string;

    public function supportsModel(string $model): bool;

    /**
     * @param  list<CapturePage>  $pages  the images the instructions refer to; may be empty
     * @param  array<string, mixed>  $schema  JSON Schema of the answer
     * @return array{data: array<string, mixed>, input_tokens: int, output_tokens: int}
     */
    public function answer(string $model, string $instructions, array $pages, string $schemaName, array $schema): array;
}
