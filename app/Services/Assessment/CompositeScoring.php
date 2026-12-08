<?php

namespace App\Services\Assessment;

use Illuminate\Validation\ValidationException;

/**
 * How a Bài thi tổ hợp counts its points (ADR-0036 Amendment 1.20): a stage by its raw points, a proportional conversion
 * or a conversion table (D5.11), the total by adding or averaging the stages and rounding (D5.12), and the failing mark
 * of a stage (D5.13). Pure functions, shared by authoring, publishing and grading.
 */
final class CompositeScoring
{
    public const METHODS = ['raw', 'proportional', 'table'];

    public const TOTAL_METHODS = ['sum', 'average'];

    /** Làm tròn tổng: to a multiple of one of these, the half up. */
    public const ROUNDINGS = ['0.25', '0.50', '1.00'];

    public const MIN_TABLE_ROWS = 2;

    public const MAX_TABLE_ROWS = 201;

    public const MAX_VALUE = 999999;

    /**
     * The rows of a conversion table typed or pasted from Excel: one row a line, "điểm gốc" then "điểm chặng", apart by a
     * tab, a semicolon or spaces; a decimal comma or point. Blank lines are skipped. Errors name the line.
     *
     * @return list<array{from: float, score: float}>
     */
    public static function parseTable(string $text, string $field = 'score_table'): array
    {
        $rows = [];
        foreach (preg_split('/\R/u', $text) ?: [] as $index => $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $parts = preg_split('/\s*[\t;]\s*|\s+/u', $line) ?: [];
            $values = array_map(fn (string $part) => self::number($part), $parts);
            if (count($values) !== 2 || in_array(null, $values, true)) {
                self::fail($field, __('lf.LF_assessment_composite_table_error_line', ['line' => $index + 1]));
            }
            $rows[] = ['from' => $values[0], 'score' => $values[1]];
        }
        self::assertTable($rows, $field);

        return $rows;
    }

    /**
     * The rules of D5.11.3: 2–201 rows, the first from 0, "from" rising, scores never falling, all ≥ 0.
     *
     * @param  list<array{from: float, score: float}>  $rows
     */
    public static function assertTable(array $rows, string $field = 'score_table'): void
    {
        if (count($rows) < self::MIN_TABLE_ROWS || count($rows) > self::MAX_TABLE_ROWS) {
            self::fail($field, __('lf.LF_assessment_composite_table_error_rows', ['min' => self::MIN_TABLE_ROWS, 'max' => self::MAX_TABLE_ROWS]));
        }
        if ($rows[0]['from'] != 0.0) {
            self::fail($field, __('lf.LF_assessment_composite_table_error_first'));
        }
        foreach ($rows as $i => $row) {
            if ($row['from'] < 0 || $row['score'] < 0 || $row['from'] > self::MAX_VALUE || $row['score'] > self::MAX_VALUE) {
                self::fail($field, __('lf.LF_assessment_composite_table_error_range', ['line' => $i + 1, 'max' => self::MAX_VALUE]));
            }
            if ($i > 0 && $row['from'] <= $rows[$i - 1]['from']) {
                self::fail($field, __('lf.LF_assessment_composite_table_error_rising', ['line' => $i + 1]));
            }
            if ($i > 0 && $row['score'] < $rows[$i - 1]['score']) {
                self::fail($field, __('lf.LF_assessment_composite_table_error_falling', ['line' => $i + 1]));
            }
        }
    }

    /** @param  list<array{from: float, score: float}>  $rows */
    public static function encode(array $rows): string
    {
        return json_encode(array_map(fn (array $row) => ['from' => $row['from'], 'score' => $row['score']], $rows));
    }

    /** @return list<array{from: float, score: float}> */
    public static function decode(mixed $json): array
    {
        $rows = is_string($json) ? json_decode($json, true) : $json;

        return array_values(array_map(fn (array $row) => ['from' => (float) $row['from'], 'score' => (float) $row['score']], is_array($rows) ? $rows : []));
    }

    /** The table as the form shows it: one row a line, a tab between, a decimal comma. */
    public static function text(mixed $json): string
    {
        return implode("\n", array_map(fn (array $row) => self::show($row['from'])."\t".self::show($row['score']), self::decode($json)));
    }

    /**
     * The score of the row with the largest "from" not above the raw points (D5.11.2).
     *
     * @param  list<array{from: float, score: float}>  $rows
     */
    public static function lookup(array $rows, float $raw): float
    {
        $score = 0.0;
        foreach ($rows as $row) {
            // A little room for decimal noise: 29.999999 raw points still reach the row "from 30".
            if ($row['from'] <= $raw + 0.000001) {
                $score = $row['score'];
            }
        }

        return $score;
    }

    /** The most a stage gives: the converted points, the table's last score, or the component's own total. */
    public static function stageMax(object $stage, float $componentTotal): float
    {
        return match ($stage->score_method ?? ($stage->converted_points !== null ? 'proportional' : 'raw')) {
            'proportional' => (float) $stage->converted_points,
            'table' => (float) (collect(self::decode($stage->score_table))->last()['score'] ?? 0),
            default => $componentTotal,
        };
    }

    /** The points a stage counts from its raw points (D5.11), at most its maximum. */
    public static function stageScore(object $versionStage, float $raw, float $rawMax, float $max): float
    {
        $score = match ($versionStage->score_method ?? 'raw') {
            'proportional' => $rawMax > 0 ? $raw / $rawMax * (float) $versionStage->converted_points : 0.0,
            'table' => self::lookup(self::decode($versionStage->score_table), $raw),
            default => $raw,
        };

        return min($score, $max);
    }

    /**
     * The total of the stage scores (D5.12): their sum or their average, then rounded.
     *
     * @param  list<float>  $scores
     */
    public static function total(array $scores, ?string $method, mixed $rounding): float
    {
        $total = ($method ?? 'sum') === 'average'
            ? ($scores === [] ? 0.0 : array_sum($scores) / count($scores))
            : array_sum($scores);

        return self::round($total, $rounding);
    }

    /** To the nearest multiple of the step, the half up (IELTS: 6,25 → 6,5; 6,75 → 7; 6,125 → 6). */
    public static function round(float $value, mixed $rounding): float
    {
        $step = (float) ($rounding ?? 0);
        if ($step <= 0) {
            return $value;
        }

        return floor(round($value / $step, 6) + 0.5) * $step;
    }

    /** The most the exam gives: the sum or the average of the stages' maximums. */
    public static function totalMax(array $stageMaxes, ?string $method): float
    {
        if (($method ?? 'sum') === 'average') {
            return $stageMaxes === [] ? 0.0 : array_sum($stageMaxes) / count($stageMaxes);
        }

        return array_sum($stageMaxes);
    }

    /** A number as people type it: "6,5", "6.5", "40". */
    public static function number(string $text): ?float
    {
        $text = str_replace(',', '.', trim($text));

        return preg_match('/^\d{1,6}(\.\d{1,2})?$/', $text) === 1 ? (float) $text : null;
    }

    /** 7 → "7", 6.5 → "6,5" (a Vietnamese decimal comma, as the form reads it back). */
    public static function show(float $value): string
    {
        return str_replace('.', ',', rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.'));
    }

    private static function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
