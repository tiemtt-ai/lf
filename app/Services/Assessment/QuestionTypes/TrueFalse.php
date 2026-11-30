<?php

namespace App\Services\Assessment\QuestionTypes;

use Closure;
use Illuminate\Support\Collection;

/**
 * Đúng / Sai (ADR-0036 D8.1): 1–6 statements (ý), each Đúng or Sai, stored as `statement` rows with `is_correct` =
 * the statement is true. A single statement may have no text: the prompt is then the statement itself, as before D8.
 * Versions frozen before D8 (two choices Đúng, Sai) are handed to LegacyTrueFalse.
 */
final class TrueFalse extends StructuredType
{
    public const MAX_STATEMENTS = 6;

    public function key(): string
    {
        return 'true_false';
    }

    public function scoringMethods(): array
    {
        return [Scoring::PER_PART, Scoring::ALL_OR_NOTHING, Scoring::THPT_TRUE_FALSE];
    }

    /**
     * Editor data: `statements` [{text, answer: 'true'|'false'|''}], or (Excel, older clients) `true_false_answer`
     * for one statement without text. A question whose only statement has neither text nor answer stores no rows.
     */
    public function optionsFrom(array $data): array
    {
        $statements = $data['statements'] ?? [['text' => '', 'answer' => $data['true_false_answer'] ?? null]];
        $options = [];
        foreach (array_values($statements) as $statement) {
            $answer = $statement['answer'] ?? null;
            $options[] = [
                'text' => trim((string) ($statement['text'] ?? '')),
                'correct' => $answer === 'true' || $answer === true,
                'role' => 'statement',
                'answered' => in_array($answer, ['true', 'false', true, false], true),
            ];
        }
        if (count($options) === 1 && $options[0]['text'] === '' && ! $options[0]['answered']) {
            return [];
        }

        return $options;
    }

    public function draftProblem(array $options, array $question = []): ?string
    {
        if (count($options) > self::MAX_STATEMENTS) {
            return 'true_false_statements';
        }

        return collect($options)->contains(fn (array $option) => ($option['answered'] ?? true) === false) ? 'true_false' : null;
    }

    public function answerProblem(array $options, array $question = []): ?string
    {
        $statements = array_values(array_filter($options, fn (array $option) => $option['role'] === 'statement'));
        if ($statements === []) {
            return 'true_false';
        }
        if (count($statements) > self::MAX_STATEMENTS
            || (count($statements) > 1 && collect($statements)->contains(fn (array $option) => trim($option['text']) === ''))) {
            return 'true_false_statements';
        }
        if (($question['scoring_method'] ?? null) === Scoring::THPT_TRUE_FALSE && count($statements) !== 4) {
            return 'true_false_thpt';
        }

        return null;
    }

    public function editorState(Collection $options, ?object $question = null): array
    {
        return ['trueFalseStatements' => $options->isEmpty()
            ? collect([['text' => '', 'answer' => '']])
            : $options->map(fn (object $option) => ['text' => (string) $option->option_text, 'answer' => $option->is_correct ? 'true' : 'false'])->values()];
    }

    protected function optionsSnapshot(Collection $rows): ?array
    {
        return $rows->values()->map(fn (object $row, int $n) => ['key' => $n + 1, 'label' => chr(97 + $n), 'text' => (string) $row->option_text])->all();
    }

    protected function correctAnswerSnapshot(Collection $rows): ?array
    {
        $statements = [];
        foreach ($rows->values() as $n => $row) {
            $statements[(string) ($n + 1)] = (bool) $row->is_correct;
        }

        return ['statements' => (object) $statements];
    }

    /** Snapshots without `statements` were frozen before D8. */
    private function legacy(?object $versionQuestion): bool
    {
        return $versionQuestion !== null && ! array_key_exists('statements', self::decode($versionQuestion->correct_answer_snapshot));
    }

    private function old(): LegacyTrueFalse
    {
        return new LegacyTrueFalse;
    }

    public function answerType(?object $versionQuestion = null): string
    {
        return $this->legacy($versionQuestion) ? 'option' : 'structured';
    }

    public function answerValues(object $versionQuestion, array $answer): array
    {
        if ($this->legacy($versionQuestion)) {
            return $this->old()->answerValues($versionQuestion, $answer);
        }
        $keys = collect(self::decode($versionQuestion->options_snapshot))->pluck('key')->map(fn ($k) => (string) $k);
        $response = [];
        foreach ((array) ($answer['response'] ?? []) as $key => $value) {
            $value = match (true) {
                in_array($value, [true, 'true', '1', 1], true) => true,
                in_array($value, [false, 'false', '0', 0], true) => false,
                default => null,
            };
            if ($value !== null && $keys->contains((string) $key)) {
                $response[(string) $key] = $value;
            }
        }
        ksort($response);

        return self::response($response === [] ? null : (object) $response);
    }

    public function answerContent(?object $answer, object $versionQuestion): string
    {
        return $this->legacy($versionQuestion) ? $this->old()->answerContent($answer, $versionQuestion) : parent::answerContent($answer, $versionQuestion);
    }

    public function answered(?object $answer, Closure $hasFile): bool
    {
        // A legacy answer has option keys and no response; either one being set means answered.
        return $answer !== null && (self::given($answer) !== [] || $this->old()->answered($answer, $hasFile));
    }

    /** A version frozen before D8 keeps its old single answer: it takes "Cho điểm tất cả" only. */
    public function keyCorrectionView(object $versionQuestion): ?string
    {
        return $this->legacy($versionQuestion) ? null : 'assessments.results.corrections.true_false';
    }

    /** `statements`: key => 'true' | 'false', one for every frozen statement. */
    public function correctedKey(object $versionQuestion, array $input): ?array
    {
        if ($this->legacy($versionQuestion)) {
            return null;
        }
        $statements = [];
        foreach (self::decode($versionQuestion->options_snapshot) as $option) {
            $value = ((array) ($input['statements'] ?? []))[(string) $option['key']] ?? null;
            if (! in_array($value, ['true', 'false'], true)) {
                return null;
            }
            $statements[(string) $option['key']] = $value === 'true';
        }

        return $statements === [] ? null : ['statements' => (object) $statements];
    }

    public function ratio(object $versionQuestion, ?object $answer): float
    {
        if ($this->legacy($versionQuestion)) {
            return $this->old()->ratio($versionQuestion, $answer);
        }
        $expected = (array) (self::decode($versionQuestion->correct_answer_snapshot)['statements'] ?? []);
        $given = self::given($answer);
        $right = count(array_filter($expected, fn ($truth, $key) => array_key_exists((string) $key, $given) && $given[(string) $key] === (bool) $truth, ARRAY_FILTER_USE_BOTH));

        return Scoring::ratio($versionQuestion->scoring_method ?? null, $right, count($expected));
    }

    public function review(object $versionQuestion, ?object $answer, bool $reveal): ?array
    {
        if ($this->legacy($versionQuestion)) {
            return null;
        }
        $expected = (array) (self::decode($versionQuestion->correct_answer_snapshot)['statements'] ?? []);
        $given = self::given($answer);
        $word = fn (?bool $value) => $value === null ? null : __($value ? 'lf.LF_assessment_question_true' : 'lf.LF_assessment_question_false');

        return collect(self::decode($versionQuestion->options_snapshot))->map(function (array $statement) use ($expected, $given, $reveal, $word) {
            $key = (string) $statement['key'];
            $truth = array_key_exists($key, $expected) ? (bool) $expected[$key] : null;
            $value = array_key_exists($key, $given) ? (bool) $given[$key] : null;

            return [
                'label' => (string) $statement['label'],
                'text' => (string) $statement['text'],
                'given' => $word($value),
                'expected' => $reveal ? $word($truth) : null,
                'right' => $value !== null && $value === $truth,
            ];
        })->values()->all();
    }

    /** One statement without text: Đúng / Sai; several: Đ or S per statement in order (`Đ,S,Đ,S`). */
    public function exportCells(Collection $options, object $question): ?array
    {
        $options = $options->values();
        if ($options->count() === 1 && trim((string) $options[0]->option_text) === '') {
            return ['choices' => [], 'answer' => __($options[0]->is_correct ? 'lf.LF_assessment_question_true' : 'lf.LF_assessment_question_false')];
        }

        return [
            'choices' => $options->take(count(self::OPTION_LETTERS))->map(fn (object $option) => (string) $option->option_text)->all(),
            'answer' => $options->map(fn (object $option) => $option->is_correct ? 'Đ' : 'S')->implode(','),
        ];
    }

    /**
     * Phương án A–F empty: one statement, the answer Đúng / Sai in either language or a short form (empty leaves it
     * unset). Phương án filled: those are the statements, the answer is Đ / S per statement in order.
     */
    public function importFields(array $item, Closure $fail): array
    {
        $texts = [];
        foreach (self::OPTION_LETTERS as $letter) {
            $text = $item['option_'.strtolower($letter)];
            if ($text !== '') {
                if (mb_strlen($text) > 2000) {
                    $fail('too_long');
                }
                $texts[] = $text;
            }
        }
        if ($texts === []) {
            $value = self::truth($item['answer']);
            if ($item['answer'] !== '' && $value === null) {
                $fail('answer_true_false', ['value' => $item['answer']]);
            }

            return ['statements' => [['text' => '', 'answer' => $value]]];
        }
        $answers = $item['answer'] === '' ? [] : array_map('trim', preg_split('/[,;]+/u', $item['answer']) ?: []);
        if ($answers !== [] && count($answers) !== count($texts)) {
            $fail('answer_statements', ['count' => count($texts)]);
        }
        $statements = [];
        foreach ($texts as $n => $text) {
            $value = isset($answers[$n]) ? self::truth($answers[$n]) : null;
            if (isset($answers[$n]) && $value === null) {
                $fail('answer_true_false', ['value' => $answers[$n]]);
            }
            $statements[] = ['text' => $text, 'answer' => $value];
        }

        return ['statements' => $statements];
    }

    private static function truth(string $answer): ?string
    {
        $normalized = mb_strtolower(trim($answer));
        $trueWords = array_map('mb_strtolower', ['true', 'đúng', 'dung', 'đ', 'd', __('lf.LF_assessment_question_true', [], 'vi'), __('lf.LF_assessment_question_true', [], 'en')]);
        $falseWords = array_map('mb_strtolower', ['false', 'sai', 's', 'f', __('lf.LF_assessment_question_false', [], 'vi'), __('lf.LF_assessment_question_false', [], 'en')]);

        return in_array($normalized, $trueWords, true) ? 'true' : (in_array($normalized, $falseWords, true) ? 'false' : null);
    }

    public function takeView(?object $versionQuestion = null): string
    {
        return $this->legacy($versionQuestion) ? $this->old()->takeView($versionQuestion) : 'tenant.assessments.answers.true_false';
    }
}
