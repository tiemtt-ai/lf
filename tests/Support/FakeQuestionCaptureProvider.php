<?php

namespace Tests\Support;

use App\Contracts\Ai\QuestionCaptureProvider;
use Throwable;

/** Answers with what the test put in, and keeps what it was sent. */
final class FakeQuestionCaptureProvider implements QuestionCaptureProvider
{
    /** @var list<array{instructions: string, pages: list<int>, texts: list<string|null>, schema: string}> */
    public array $calls = [];

    /** @param  array<string, array<string, mixed>|callable|Throwable>  $answers  schema name => answer */
    public function __construct(public array $answers = []) {}

    public function provider(): string
    {
        return 'openai';
    }

    public function supportsModel(string $model): bool
    {
        return in_array($model, (array) config('ai.providers.openai.models'), true);
    }

    public function answer(string $model, string $instructions, array $pages, string $schemaName, array $schema): array
    {
        $this->calls[] = ['instructions' => $instructions, 'schema' => $schemaName,
            'pages' => array_map(fn ($page) => $page->number, $pages), 'texts' => array_map(fn ($page) => $page->text, $pages)];
        $answer = $this->answers[$schemaName] ?? ['results' => []];
        if ($answer instanceof Throwable) {
            throw $answer;
        }

        return ['data' => is_callable($answer) ? $answer($instructions) : $answer, 'input_tokens' => 1000, 'output_tokens' => 500];
    }

    /** A question as the schema requires it. */
    public static function question(array $values): array
    {
        return $values + [
            'number' => '1', 'page' => 1, 'section' => '', 'passage_key' => '', 'instruction' => '', 'type' => 'single_choice', 'prompt' => 'Câu hỏi',
            'figures' => [], 'options' => [], 'statements' => [], 'accepted_answers' => [], 'blanks' => [], 'pairs' => [], 'distractors' => [], 'order_items' => [],
            'reference_answer' => '', 'explanation' => '', 'answer_source' => 'document', 'points' => 0, 'needs_audio' => false, 'unsure' => '', 'print_error' => '',
        ];
    }

    /** @return list<array{label: string, text: string, correct: bool}> */
    public static function options(string $correct, string ...$texts): array
    {
        return array_map(fn (string $text, int $i) => ['label' => chr(65 + $i), 'text' => $text, 'correct' => str_contains($correct, chr(65 + $i))], $texts, array_keys($texts));
    }
}
