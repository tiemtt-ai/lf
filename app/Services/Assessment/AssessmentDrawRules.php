<?php

namespace App\Services\Assessment;

use App\Services\Assessment\QuestionTypes\QuestionTypes;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Bốc câu mỗi lượt (ADR-0039): a quiz's draw rules, lines "lấy bao nhiêu câu, từ đâu", and the set one attempt draws
 * from its version's pool. Pure functions, shared by authoring, publishing, starting and Xem thử, as GradeScale is.
 *
 * A line: {category_id: int|null, difficulty: string|null, skill: string|null, count: int, points: string}.
 */
final class AssessmentDrawRules
{
    public const MAX_LINES = 20;

    /** Questions in one attempt, as Ghép tự động (ADR-0025 D6a). */
    public const MAX_PER_ATTEMPT = AssessmentQuizDraftService::AUTO_MAX;

    /** Questions a version's pool freezes at most (D3.3). */
    public const MAX_POOL = 2000;

    public const MAX_POINTS = 1000;

    public const FIELD = 'draw_rules';

    /** @return list<array{category_id: int|null, difficulty: string|null, skill: string|null, count: int, points: string}>|null null: Câu cố định */
    public static function decode(mixed $json): ?array
    {
        if ($json === null || $json === '') {
            return null;
        }
        $lines = is_array($json) ? $json : json_decode((string) $json, true);
        if (! is_array($lines)) {
            return null;
        }

        // Lenient: the counts the editor asks for while a line is half filled read through here too.
        return array_values(array_map(fn (array $line) => [
            'category_id' => filled($line['category_id'] ?? null) ? (int) $line['category_id'] : null,
            'difficulty' => filled($line['difficulty'] ?? null) ? (string) $line['difficulty'] : null,
            'skill' => filled($line['skill'] ?? null) ? (string) $line['skill'] : null,
            'count' => (int) ($line['count'] ?? 0),
            'points' => number_format((float) ($line['points'] ?? 0), 2, '.', ''),
        ], array_filter($lines, 'is_array')));
    }

    public static function encode(array $lines): string
    {
        return json_encode(array_values($lines), JSON_UNESCAPED_UNICODE);
    }

    /** The question types a line may draw: those the system grades (D2.3), Tự luận and Nói left out. */
    public static function types(): array
    {
        return array_values(array_diff(QuestionTypes::keys(), QuestionTypes::gradedByHand()));
    }

    /**
     * The lines as the form sends them (`draw_rules[i][field]`), checked by D2: up to 20 lines, a count of 1–200 each and 200 in
     * all, points above 0 with two decimals at most. Errors name the field of the line.
     *
     * @param  array<int, array<string, mixed>>  $input
     * @return list<array{category_id: int|null, difficulty: string|null, skill: string|null, count: int, points: string}>
     */
    public static function fromInput(array $input): array
    {
        $lines = [];
        $errors = [];
        foreach (array_values($input) as $i => $row) {
            $row = is_array($row) ? $row : [];
            $key = self::FIELD.'.'.$i;
            $count = filter_var($row['count'] ?? null, FILTER_VALIDATE_INT);
            $points = CompositeScoring::number((string) ($row['points'] ?? ''));
            $difficulty = filled($row['difficulty'] ?? null) ? (string) $row['difficulty'] : null;
            $skill = filled($row['skill'] ?? null) ? (string) $row['skill'] : null;
            if ($count === false || $count < 1 || $count > self::MAX_PER_ATTEMPT) {
                $errors[$key.'.count'] = __('lf.LF_assessment_draw_error_count', ['line' => $i + 1, 'max' => self::MAX_PER_ATTEMPT]);
            }
            if ($points === null || $points <= 0 || $points > self::MAX_POINTS || round($points, 2) !== $points) {
                $errors[$key.'.points'] = __('lf.LF_assessment_draw_error_points', ['line' => $i + 1]);
            }
            if ($difficulty !== null && ! in_array($difficulty, AssessmentQuestionService::LEVELS, true)) {
                $errors[$key.'.difficulty'] = __('lf.LF_assessment_draw_error_line', ['line' => $i + 1]);
            }
            if ($skill !== null && ! in_array($skill, AssessmentQuestionService::SKILLS, true)) {
                $errors[$key.'.skill'] = __('lf.LF_assessment_draw_error_line', ['line' => $i + 1]);
            }
            $lines[] = [
                'category_id' => filled($row['category_id'] ?? null) ? (int) $row['category_id'] : null,
                'difficulty' => $difficulty,
                'skill' => $skill,
                'count' => $count === false ? 0 : (int) $count,
                'points' => number_format((float) $points, 2, '.', ''),
            ];
        }
        // No line at all is allowed: it lets the author go back to Câu cố định (D1.2); publishing refuses it.
        if (count($lines) > self::MAX_LINES) {
            $errors[self::FIELD] = __('lf.LF_assessment_draw_error_lines', ['max' => self::MAX_LINES]);
        } elseif ($errors === [] && self::count($lines) > self::MAX_PER_ATTEMPT) {
            $errors[self::FIELD] = __('lf.LF_assessment_draw_error_total', ['max' => self::MAX_PER_ATTEMPT]);
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $lines;
    }

    /** Questions in one attempt. */
    public static function count(array $lines): int
    {
        return array_sum(array_column($lines, 'count'));
    }

    /** Points of one attempt: Σ count × points (D3.5). */
    public static function points(array $lines): float
    {
        return round(array_sum(array_map(fn (array $line) => $line['count'] * (float) $line['points'], $lines)), 2);
    }

    /**
     * One attempt's set (D4): for each line, its pool questions in random order, those the learner has not met first,
     * as many as the line counts; the lines in order. Each item needs `draw_line` and `question_id`.
     *
     * @param  Collection<int, object>  $pool
     * @param  array<int, true>  $seen  source question ids met in earlier attempts
     * @return Collection<int, object>
     */
    public static function pick(Collection $pool, array $lines, array $seen = []): Collection
    {
        $byLine = $pool->groupBy(fn (object $question) => (int) $question->draw_line);

        return collect($lines)->values()->flatMap(function (array $line, int $i) use ($byLine, $seen) {
            $candidates = $byLine->get($i + 1, collect())->shuffle();
            [$fresh, $met] = $candidates->partition(fn (object $question) => ! isset($seen[(int) $question->question_id]));

            return $fresh->concat($met)->take($line['count'])->values();
        })->values();
    }

    /**
     * A line in words for the page and the errors: "Toán 10 › Chương 1 · Khó · Đọc"; an empty field reads "Tất cả".
     *
     * @param  array<int, string>  $categoryNames
     */
    public static function label(array $line, array $categoryNames): string
    {
        $all = __('lf.LF_assessment_draw_all');

        return implode(' · ', [
            $line['category_id'] === null ? __('lf.LF_assessment_draw_all_categories') : ($categoryNames[$line['category_id']] ?? '#'.$line['category_id']),
            $line['difficulty'] === null ? $all : __('lf.LF_assessment_question_level_'.$line['difficulty']),
            $line['skill'] === null ? $all : __('lf.LF_assessment_question_skill_'.$line['skill']),
        ]);
    }
}
