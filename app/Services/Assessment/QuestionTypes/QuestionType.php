<?php

namespace App\Services\Assessment\QuestionTypes;

use App\Services\Assessment\AssessmentMarkup;
use Closure;
use Illuminate\Support\Collection;

/**
 * One question type as a self-contained block (ADR-0036 D1 rule 2): what the editor stores, when a question of the
 * type is complete, what a published version freezes, how an answer is kept, scored and shown again, the Excel answer
 * cell, and the take page partial. The core asks the type; it never branches on the type key itself.
 *
 * "Options" are rows of core_assessment_question_options in the form `{text, correct, role, group?, media_file_id?}`
 * (core_assessment_question_options Amendment D8–D9). The `$question` context of the checks holds `prompt` and
 * `scoring_method`.
 */
abstract class QuestionType
{
    /** Excel columns for choices (Phương án A–F). */
    public const OPTION_LETTERS = ['A', 'B', 'C', 'D', 'E', 'F'];

    abstract public function key(): string;

    /**
     * `answer_type` of core_assessment_answers: option, text, audio or structured. A type whose older versions were
     * frozen differently (Đúng / Sai) answers by the version question it is asked about.
     */
    abstract public function answerType(?object $versionQuestion = null): string;

    /** Answered by picking option keys; the version freezes options and the correct keys. */
    public function answersWithOptions(?object $versionQuestion = null): bool
    {
        return $this->answerType($versionQuestion) === 'option';
    }

    /** Graded by a teacher, with a rubric and a reference answer (ADR-0026 D3); never auto-graded. */
    public function gradedByHand(): bool
    {
        return false;
    }

    /** Whether Cho nộp tệp can be turned on (ADR-0027 D5). */
    public function allowsFileAnswer(): bool
    {
        return false;
    }

    /** A teacher may change the score the system gave (D8.5): typed answers only. */
    public function allowsScoreOverride(): bool
    {
        return false;
    }

    /**
     * Cách tính điểm the type offers (D9); the first is what a new question starts with. All or nothing is always
     * among them: it is how every question written before D9 is scored.
     *
     * @return list<string>
     */
    public function scoringMethods(): array
    {
        return [Scoring::ALL_OR_NOTHING];
    }

    /** The scoring method to store: the asked one when the type offers it, otherwise all or nothing. */
    public function scoringMethod(?string $asked): string
    {
        return in_array($asked, $this->scoringMethods(), true) ? $asked : Scoring::ALL_OR_NOTHING;
    }

    /**
     * Question columns the type owns besides its options (core_assessment_questions Amendment D8–D9).
     *
     * @return array{numeric_tolerance: string|null}
     */
    public function questionValues(array $data): array
    {
        return ['numeric_tolerance' => null];
    }

    /**
     * Options to store, from the editor (or import) data.
     *
     * @return list<array{text: string, correct: bool, role: string, group?: int|null, media_file_id?: int|null}>
     */
    public function optionsFrom(array $data): array
    {
        return [];
    }

    /**
     * What the editor form refuses even in a draft (a lang key suffix of LF_assessment_question_error_publish_), or null.
     *
     * @param  list<array<string, mixed>>  $options
     * @param  array{prompt?: string|null, scoring_method?: string|null}  $question
     */
    public function draftProblem(array $options, array $question = []): ?string
    {
        return null;
    }

    /**
     * What keeps a question of the type from being used, or null: the answer rules a published question and a
     * published quiz version both rely on (a lang key suffix of LF_assessment_question_error_publish_).
     *
     * @param  list<array<string, mixed>>  $options
     * @param  array{prompt?: string|null, scoring_method?: string|null}  $question
     */
    public function answerProblem(array $options, array $question = []): ?string
    {
        return null;
    }

    /**
     * Stored option rows as the arrays the checks read.
     *
     * @param  iterable<object>  $rows
     * @return list<array{text: string, correct: bool, role: string, group: int|null, media_file_id: int|null}>
     */
    public static function optionArrays(iterable $rows): array
    {
        $options = [];
        foreach ($rows as $row) {
            $options[] = [
                'text' => (string) $row->option_text,
                'correct' => (bool) $row->is_correct,
                'role' => (string) ($row->option_role ?? 'choice'),
                'group' => isset($row->group_no) ? (int) $row->group_no : null,
                'media_file_id' => isset($row->media_file_id) ? (int) $row->media_file_id : null,
                'label' => isset($row->option_label) && $row->option_label !== '' ? (string) $row->option_label : null,
            ];
        }

        return $options;
    }

    /**
     * Editor state for the stored options, over QuestionTypes::editorState()'s blank form.
     *
     * @param  Collection<int, object>  $options
     * @return array<string, mixed>
     */
    public function editorState(Collection $options, ?object $question = null): array
    {
        return [];
    }

    /**
     * What the version freezes: options for the take page (no correctness) and the correct answer, either null. A type
     * that shuffles freezes both from the same shuffle.
     *
     * @param  Collection<int, object>  $rows  stored options in order
     * @return array{options: array<mixed>|null, correct: array<mixed>|null}
     */
    public function snapshot(Collection $rows, object $question): array
    {
        return ['options' => $this->optionsSnapshot($rows), 'correct' => $this->correctAnswerSnapshot($rows)];
    }

    /** @param  Collection<int, object>  $rows */
    protected function optionsSnapshot(Collection $rows): ?array
    {
        return null;
    }

    /** @param  Collection<int, object>  $rows */
    protected function correctAnswerSnapshot(Collection $rows): ?array
    {
        return null;
    }

    /**
     * Answer columns to store from what the page sent: the chosen option keys, the text, or the structured response.
     *
     * @param  array{option_keys?: list<int>, text?: string|null, response?: array<mixed>|null}  $answer
     * @return array<string, mixed>
     */
    public function answerValues(object $versionQuestion, array $answer): array
    {
        return ['answer_text' => isset($answer['text']) ? trim((string) $answer['text']) : null];
    }

    /** The answer's content in one string, the same for a stored answer and for answerValues() (fingerprints). */
    public function answerContent(?object $answer, object $versionQuestion): string
    {
        return 't:'.(string) ($answer?->answer_text ?? '');
    }

    /** Whether an answer was given. `$hasFile` tells, when asked, whether the answer has a file. */
    public function answered(?object $answer, Closure $hasFile): bool
    {
        return $answer !== null && filled($answer->answer_text);
    }

    /**
     * The share of the points the answer earns (0…1) against the frozen correct answer and the version question's
     * scoring method. Hand-graded types earn nothing by themselves.
     */
    public function ratio(object $versionQuestion, ?object $answer): float
    {
        return 0.0;
    }

    /**
     * The answer part by part for the result pages, or null when the page shows the type as before (choices, text,
     * recording). Each row: label, text (in the question's format), what was given, the expected answer when
     * `$reveal`, and whether the part is right.
     *
     * @return list<array{label: string, text: string|null, given: string|null, expected: string|null, right: bool}>|null
     */
    public function review(object $versionQuestion, ?object $answer, bool $reveal): ?array
    {
        return null;
    }

    /** Whether the type is written in Excel files too; Nối cặp and Sắp xếp are written only in the form. */
    public function inExcel(): bool
    {
        return true;
    }

    /**
     * The Excel cells of a stored question: choice texts by index (Phương án A–F) and the answer cell. Null when the
     * type is written only in the form (Nối cặp, Sắp xếp).
     *
     * @param  Collection<int, object>  $options  stored options in order
     * @return array{choices: array<int, string>, answer: string}|null
     */
    public function exportCells(Collection $options, object $question): ?array
    {
        return ['choices' => [], 'answer' => ''];
    }

    /**
     * Reads the answer columns of an Excel row into editor data. `$fail(key, replace)` throws the row error
     * LF_assessment_question_import_error_{key}.
     *
     * @param  array<string, string>  $item
     * @return array<string, mixed>
     */
    public function importFields(array $item, Closure $fail): array
    {
        return [];
    }

    /** Whether the take page draws the prompt itself (Điền chỗ trống puts its blanks in the prompt). */
    public function drawsPrompt(): bool
    {
        return false;
    }

    /**
     * Sửa đáp án (ADR-0036 Amendment 1.8, D9.6.4): the partial of the "Đổi đáp án đúng" form for this frozen question,
     * or null when the type takes no new key (it still takes "Cho điểm tất cả").
     */
    public function keyCorrectionView(object $versionQuestion): ?string
    {
        return null;
    }

    /**
     * The answer key that replaces the one in force, in the shape of `correct_answer_snapshot`, built from what the
     * correction form sent and checked against the frozen question; null when the form asks for nothing valid.
     * `$versionQuestion` carries the key in force (the frozen one, or the correction before this one).
     *
     * @param  array<string, mixed>  $input
     */
    public function correctedKey(object $versionQuestion, array $input): ?array
    {
        return null;
    }

    /**
     * A translation key the take page shows under the answer field to say how to type the answer, or null. It may
     * tell the kind of answer expected, never the answer.
     */
    public function answerHint(object $versionQuestion): ?string
    {
        return null;
    }

    /** The take page partial that draws the answer area. */
    abstract public function takeView(?object $versionQuestion = null): string;

    /** @param  string|null  $json  a JSON column */
    protected static function decode(?string $json): array
    {
        $value = json_decode((string) $json, true);

        return is_array($value) ? $value : [];
    }

    /** A frozen choice or item as text, in the version question's content format (review rows are plain text). */
    protected static function plainText(object $versionQuestion, ?string $text): string
    {
        return AssessmentMarkup::plain($text, self::decode($versionQuestion->question_snapshot ?? null)['content_format'] ?? null);
    }
}
