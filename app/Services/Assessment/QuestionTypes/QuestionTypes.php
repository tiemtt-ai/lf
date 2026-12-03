<?php

namespace App\Services\Assessment\QuestionTypes;

use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * The question types of the Kiểm tra module, in the order lists and filters show them (ADR-0036 D1 rule 2). A new type
 * is one class here plus its take page partial; services ask the type instead of listing type keys.
 */
final class QuestionTypes
{
    /** @var array<string, QuestionType>|null */
    private static ?array $types = null;

    /** @return array<string, QuestionType> */
    public static function all(): array
    {
        if (self::$types === null) {
            self::$types = [];
            foreach ([new SingleChoice, new MultipleChoice, new TrueFalse, new ShortAnswer, new FillBlank, new Matching, new Ordering, new Essay, new Speaking] as $type) {
                self::$types[$type->key()] = $type;
            }
        }

        return self::$types;
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::all());
    }

    public static function get(string $key): QuestionType
    {
        return self::all()[$key] ?? throw new InvalidArgumentException("Unknown question type [$key].");
    }

    public static function exists(?string $key): bool
    {
        return $key !== null && isset(self::all()[$key]);
    }

    /** @return list<string> types answered by picking options */
    public static function withOptions(): array
    {
        return array_keys(array_filter(self::all(), fn (QuestionType $type) => $type->answersWithOptions()));
    }

    /** @return list<string> types a teacher grades */
    public static function gradedByHand(): array
    {
        return array_keys(array_filter(self::all(), fn (QuestionType $type) => $type->gradedByHand()));
    }

    /** @return list<string> types that can take files as an answer (Cho nộp tệp) */
    public static function allowingFiles(): array
    {
        return array_keys(array_filter(self::all(), fn (QuestionType $type) => $type->allowsFileAnswer()));
    }

    /** @return list<string> types written only in the form, left out of Excel files (Nối cặp, Sắp xếp) */
    public static function formOnly(): array
    {
        return array_keys(array_filter(self::all(), fn (QuestionType $type) => ! $type->inExcel()));
    }

    /** @return list<string> types whose score a teacher may change after the system graded them (D8.5) */
    public static function allowingScoreOverride(): array
    {
        return array_keys(array_filter(self::all(), fn (QuestionType $type) => $type->allowsScoreOverride()));
    }

    /**
     * The editor's answer fields for a question (a new one starts as single_choice): every type's blank form, with
     * the question's own type filled from its stored options.
     *
     * @param  Collection<int, object>  $options
     * @return array<string, mixed>
     */
    public static function editorState(?string $key, Collection $options, ?object $question = null): array
    {
        return self::get($key ?? 'single_choice')->editorState($options, $question) + [
            'choiceOptions' => collect()->pad(2, ['text' => '', 'correct' => false, 'media_id' => null]),
            'choiceNumbering' => 'letter',
            'acceptedAnswers' => collect(['']),
            'answerKind' => ShortAnswer::KIND_TEXT,
            'numericTolerance' => '',
            'trueFalseStatements' => collect([['text' => '', 'answer' => '']]),
            'fillBlanks' => collect(),
            'matchPairs' => collect()->pad(2, ['left' => '', 'right' => '']),
            'matchDistractors' => collect(),
            'orderItems' => collect()->pad(2, ''),
        ];
    }

    /**
     * The scoring method a question of the type starts with, and every type's choices, for the editor (D9: a new
     * multi-part question starts with Chia đều).
     *
     * @return array<string, list<string>>
     */
    public static function scoringMethods(): array
    {
        return array_map(fn (QuestionType $type) => $type->scoringMethods(), self::all());
    }
}
