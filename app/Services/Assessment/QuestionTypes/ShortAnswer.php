<?php

namespace App\Services\Assessment\QuestionTypes;

use App\Services\Assessment\AssessmentKeyCorrectionService;
use Closure;
use Illuminate\Support\Collection;
use Normalizer;

/**
 * Đáp án ngắn: one or more accepted answers, a typed answer matching one is right. Kiểu chữ (`accepted` rows) compares
 * text; kiểu số (`accepted_number` rows, ADR-0036 D8.2) compares numbers exactly, within the question's
 * `numeric_tolerance`. A question never mixes the two; its kind is the role of its rows.
 */
final class ShortAnswer extends QuestionType
{
    public const KIND_TEXT = 'text';

    public const KIND_NUMBER = 'number';

    /** numeric_tolerance is DECIMAL(12,4). */
    private const TOLERANCE_PATTERN = '/^\d{1,8}(\.\d{1,4})?$/';

    public function key(): string
    {
        return 'short_answer';
    }

    public function answerType(?object $versionQuestion = null): string
    {
        return 'text';
    }

    public function allowsScoreOverride(): bool
    {
        return true;
    }

    private static function kind(array $data): string
    {
        return ($data['answer_kind'] ?? null) === self::KIND_NUMBER ? self::KIND_NUMBER : self::KIND_TEXT;
    }

    public function questionValues(array $data): array
    {
        $tolerance = self::kind($data) === self::KIND_NUMBER ? Numbers::normalize((string) ($data['numeric_tolerance'] ?? '')) : null;

        return ['numeric_tolerance' => $tolerance !== null && preg_match(self::TOLERANCE_PATTERN, $tolerance) && (float) $tolerance > 0 ? $tolerance : null];
    }

    /** Numbers are stored in their normal form; one that is not a number is kept as typed for draftProblem() to refuse. */
    public function optionsFrom(array $data): array
    {
        $number = self::kind($data) === self::KIND_NUMBER;

        return array_map(fn (string $text) => [
            'text' => $number ? (Numbers::normalize($text) ?? $text) : $text,
            'correct' => true,
            'role' => $number ? 'accepted_number' : 'accepted',
        ], array_values(array_filter(array_map('trim', $data['accepted_answers'] ?? []), fn (string $text) => $text !== '')));
    }

    public function draftProblem(array $options, array $question = []): ?string
    {
        if (collect($options)->contains(fn (array $option) => $option['role'] === 'accepted_number' && Numbers::normalize($option['text']) === null)) {
            return 'short_answer_number';
        }
        $tolerance = trim((string) ($question['numeric_tolerance'] ?? ''));
        if ($tolerance !== '' && (($normal = Numbers::normalize($tolerance)) === null || ! preg_match(self::TOLERANCE_PATTERN, $normal))) {
            return 'short_answer_tolerance';
        }

        return null;
    }

    public function answerProblem(array $options, array $question = []): ?string
    {
        return count($options) < 1 ? 'short_answer' : $this->draftProblem($options, $question);
    }

    public function editorState(Collection $options, ?object $question = null): array
    {
        $number = $options->contains(fn (object $option) => ($option->option_role ?? 'accepted') === 'accepted_number');

        return $options->isNotEmpty() ? [
            'acceptedAnswers' => $options->map(fn (object $option) => $number ? Numbers::display($option->option_text) : (string) $option->option_text)->values(),
            'answerKind' => $number ? self::KIND_NUMBER : self::KIND_TEXT,
            'numericTolerance' => $number && $question?->numeric_tolerance !== null ? Numbers::display(Numbers::normalize((string) $question->numeric_tolerance)) : '',
        ] : [];
    }

    public function snapshot(Collection $rows, object $question): array
    {
        if ($rows->contains(fn (object $row) => ($row->option_role ?? 'accepted') === 'accepted_number')) {
            $tolerance = isset($question->numeric_tolerance) ? Numbers::normalize((string) $question->numeric_tolerance) : null;

            return ['options' => null, 'correct' => [
                'numbers' => $rows->pluck('option_text')->map(fn ($n) => (string) $n)->values()->all(),
                'tolerance' => $tolerance === '0' ? null : $tolerance,
            ]];
        }

        return ['options' => null, 'correct' => ['accepted' => $rows->pluck('option_text')->values()->all()]];
    }

    public function keyCorrectionView(object $versionQuestion): ?string
    {
        return 'assessments.results.corrections.short_answer';
    }

    /**
     * `extra_answers`: one more accepted answer per line, added to those in force (none is taken away, so nobody right
     * so far turns wrong). A number question takes numbers only and keeps its tolerance.
     */
    public function correctedKey(object $versionQuestion, array $input): ?array
    {
        $correct = self::decode($versionQuestion->correct_answer_snapshot);
        $number = array_key_exists('numbers', $correct);
        // Ending a "Cho điểm tất cả" may keep the key as it is (D9.6): nothing new is needed then.
        $extra = self::extraAnswers($input['extra_answers'] ?? null, $number, $number ? $correct['numbers'] : ($correct['accepted'] ?? []),
            AssessmentKeyCorrectionService::fullCredit($versionQuestion));
        if ($extra === null) {
            return null;
        }

        return $number
            ? ['numbers' => $extra, 'tolerance' => $correct['tolerance'] ?? null]
            : ['accepted' => $extra];
    }

    /**
     * The accepted answers in force followed by the new ones typed one per line (at most 20 lines, 500 characters
     * each; one already accepted is left out). Null when a line is not valid or nothing new is left, unless `$asIs`
     * lets the answers in force stand.
     *
     * @param  list<string>  $accepted
     * @return list<string>|null
     */
    public static function extraAnswers(mixed $text, bool $number, array $accepted, bool $asIs = false): ?array
    {
        $lines = array_values(array_filter(array_map('trim', preg_split('/\R/u', (string) (is_string($text) ? $text : '')) ?: []), fn (string $line) => $line !== ''));
        if (count($lines) > 20 || ($lines === [] && ! $asIs)) {
            return null;
        }
        $accepted = array_values(array_map('strval', $accepted));
        $known = array_map(fn (string $value) => $number ? $value : self::comparableText($value), $accepted);
        $added = 0;
        foreach ($lines as $line) {
            $value = $number ? Numbers::normalize($line) : $line;
            if ($value === null || mb_strlen($value) > 500) {
                return null;
            }
            $comparable = $number ? $value : self::comparableText($value);
            if (! in_array($comparable, $known, true)) {
                $accepted[] = $value;
                $known[] = $comparable;
                $added++;
            }
        }

        return $added === 0 && ! $asIs ? null : $accepted;
    }

    public function ratio(object $versionQuestion, ?object $answer): float
    {
        $correct = self::decode($versionQuestion->correct_answer_snapshot);
        if (array_key_exists('numbers', $correct)) {
            $tolerance = isset($correct['tolerance']) ? (string) $correct['tolerance'] : null;

            return (float) collect($correct['numbers'])->contains(fn ($number) => Numbers::matches($answer?->answer_text, (string) $number, $tolerance));
        }
        $given = self::comparableText($answer?->answer_text);

        return (float) ($given !== '' && collect($correct['accepted'] ?? [])->contains(fn ($accepted) => self::comparableText((string) $accepted) === $given));
    }

    /** The accepted answers as the result pages show them: text as written, numbers with a decimal comma and ± tolerance. */
    public static function acceptedText(object $versionQuestion): string
    {
        $correct = self::decode($versionQuestion->correct_answer_snapshot);
        if (array_key_exists('numbers', $correct)) {
            return collect($correct['numbers'])->map(fn ($n) => Numbers::display((string) $n))->implode(' / ')
                .(isset($correct['tolerance']) ? ' ± '.Numbers::display((string) $correct['tolerance']) : '');
        }

        return collect($correct['accepted'] ?? [])->implode(' / ');
    }

    /**
     * A short answer as it is compared: one canonical form of each accented letter (Vietnamese typed with combining
     * marks equals the precomposed text), full-width letters and digits as ASCII, the tone of a word-final oa / oe /
     * uy on one vowel (`hòa` = `hoà`, Amendment 1.17), any run of spaces (also no-break and full-width spaces from
     * IMEs) as one space, trimmed, lower case. Other letters are kept, so `x²` still differs from `x2`.
     */
    public static function comparableText(?string $text): string
    {
        $text = TypedText::halfWidth((string) $text);
        if (class_exists(Normalizer::class)) {
            $text = Normalizer::normalize($text, Normalizer::FORM_C) ?: $text;
        }

        return TypedText::toneOnSecondVowel(mb_strtolower(trim((string) preg_replace('/[\s\p{Z}]+/u', ' ', $text))));
    }

    /** Text: accepted answers joined by `|`. Numbers: the type cell says Đáp án số, the answer `2,5 | 3 ± 0,05`. */
    public function exportCells(Collection $options, object $question): ?array
    {
        if ($options->contains(fn (object $option) => ($option->option_role ?? 'accepted') === 'accepted_number')) {
            $tolerance = isset($question->numeric_tolerance) ? Numbers::normalize((string) $question->numeric_tolerance) : null;

            return ['choices' => [], 'kind' => self::KIND_NUMBER, 'answer' => $options->map(fn ($option) => Numbers::display($option->option_text))->implode(' | ')
                .($tolerance !== null && $tolerance !== '0' ? ' ± '.Numbers::display($tolerance) : '')];
        }

        return ['choices' => [], 'answer' => $options->pluck('option_text')->implode(' | ')];
    }

    /**
     * Accepted answers separated by `|`, the same answer twice (any case) kept once. With `answer_kind` number (the
     * type cell said Đáp án số) each is a number and `± x` at the end is the tolerance.
     */
    public function importFields(array $item, Closure $fail): array
    {
        $answer = $item['answer'];
        $kind = ($item['answer_kind'] ?? null) === self::KIND_NUMBER ? self::KIND_NUMBER : self::KIND_TEXT;
        $tolerance = null;
        if ($kind === self::KIND_NUMBER && preg_match('/^(.*?)(?:±|\+\/-|\+-)\s*([^|]+)$/u', $answer, $m)) {
            [$answer, $tolerance] = [trim($m[1]), trim($m[2])];
            $normal = Numbers::normalize($tolerance);
            if ($normal === null || ! preg_match(self::TOLERANCE_PATTERN, $normal)) {
                $fail('answer_tolerance', ['value' => $tolerance]);
            }
        }
        $accepted = collect(explode('|', $answer))->map(fn ($text) => trim($text))->filter(fn ($text) => $text !== '')
            ->unique(fn ($text) => $kind === self::KIND_NUMBER ? (Numbers::normalize($text) ?? $text) : mb_strtolower($text))->values()->all();
        if (collect($accepted)->contains(fn ($text) => mb_strlen($text) > 500)) {
            $fail('too_long');
        }
        if ($kind === self::KIND_NUMBER) {
            foreach ($accepted as $text) {
                if (Numbers::normalize($text) === null) {
                    $fail('answer_number', ['value' => $text]);
                }
            }
        }

        return ['answer_kind' => $kind, 'accepted_answers' => $accepted, 'numeric_tolerance' => $tolerance];
    }

    /**
     * Đáp án số reads "1.200" as 1,2 (Numbers), while learners in Vietnam write one thousand two hundred that way:
     * the learner is told what the author is told, that a thousands separator is not a number here.
     */
    public function answerHint(object $versionQuestion): ?string
    {
        return array_key_exists('numbers', self::decode($versionQuestion->correct_answer_snapshot)) ? 'lf.LF_assessment_learner_number_hint' : null;
    }

    public function takeView(?object $versionQuestion = null): string
    {
        return 'tenant.assessments.answers.short_answer';
    }
}
