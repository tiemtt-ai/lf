<?php

namespace App\Services\Assessment;

use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Xếp loại (ADR-0036 Amendment 1.22, D9.8): a quiz's grade scale, rows "Từ điểm → Xếp loại", and the label a total
 * reaches. Pure functions, shared by authoring, publishing and grading, as CompositeScoring is for stage tables.
 */
final class GradeScale
{
    public const MIN_ROWS = 2;

    public const MAX_ROWS = 20;

    public const MAX_LABEL = 50;

    public const FIELD = 'grade_scale';

    /**
     * The rows as the form sends them: one row a line, "từ điểm" then the label, apart by a tab (or a semicolon); a
     * decimal comma or point. Blank lines are skipped; no row at all is no scale (null). Errors name the line.
     *
     * @return list<array{from: float, label: string}>|null
     */
    public static function parse(?string $text): ?array
    {
        $rows = [];
        $line = 0;
        foreach (preg_split('/\R/u', (string) $text) ?: [] as $raw) {
            $line++;
            if (trim($raw) === '') {
                continue;
            }
            $parts = preg_split('/\t|;/u', $raw, 2) ?: [];
            if (count($parts) < 2 && preg_match('/^\s*(\S+)\s+(.+)$/u', $raw, $match) === 1) {
                $parts = [$match[1], $match[2]];
            }
            $from = CompositeScoring::number((string) ($parts[0] ?? ''));
            $label = trim((string) ($parts[1] ?? ''));
            if ($from === null || $label === '') {
                self::fail(__('lf.LF_assessment_grade_scale_error_line', ['line' => $line]));
            }
            $rows[] = ['from' => $from, 'label' => $label];
        }
        if ($rows === []) {
            return null;
        }
        self::assert($rows);

        return $rows;
    }

    /**
     * The rules of D9.8.4: 2–20 rows, the first from 0, "from" rising, labels 1–50 characters and not twice.
     *
     * @param  list<array{from: float, label: string}>  $rows
     */
    public static function assert(array $rows): void
    {
        if (count($rows) < self::MIN_ROWS || count($rows) > self::MAX_ROWS) {
            self::fail(__('lf.LF_assessment_grade_scale_error_rows', ['min' => self::MIN_ROWS, 'max' => self::MAX_ROWS]));
        }
        if ($rows[0]['from'] != 0.0) {
            self::fail(__('lf.LF_assessment_grade_scale_error_first'));
        }
        $seen = [];
        foreach ($rows as $i => $row) {
            if ($row['from'] < 0 || $row['from'] > CompositeScoring::MAX_VALUE) {
                self::fail(__('lf.LF_assessment_grade_scale_error_range', ['line' => $i + 1, 'max' => CompositeScoring::MAX_VALUE]));
            }
            if ($i > 0 && $row['from'] <= $rows[$i - 1]['from']) {
                self::fail(__('lf.LF_assessment_grade_scale_error_rising', ['line' => $i + 1]));
            }
            if (mb_strlen($row['label']) > self::MAX_LABEL) {
                self::fail(__('lf.LF_assessment_grade_scale_error_label', ['line' => $i + 1, 'max' => self::MAX_LABEL]));
            }
            $key = Str::lower($row['label']);
            if (isset($seen[$key])) {
                self::fail(__('lf.LF_assessment_grade_scale_error_duplicate', ['line' => $i + 1, 'label' => $row['label']]));
            }
            $seen[$key] = true;
        }
    }

    /** @param  list<array{from: float, label: string}>|null  $rows */
    public static function encode(?array $rows): ?string
    {
        return $rows === null ? null
            : json_encode(array_map(fn (array $row) => ['from' => $row['from'], 'label' => $row['label']], $rows), JSON_UNESCAPED_UNICODE);
    }

    /** @return list<array{from: float, label: string}> */
    public static function decode(mixed $json): array
    {
        $rows = is_string($json) ? json_decode($json, true) : $json;

        return array_values(array_map(fn (array $row) => ['from' => (float) ($row['from'] ?? 0), 'label' => (string) ($row['label'] ?? '')],
            is_array($rows) ? array_filter($rows, 'is_array') : []));
    }

    /** The scale as the form reads it back: one row a line, a tab between, a decimal comma. */
    public static function text(mixed $json): string
    {
        return implode("\n", array_map(fn (array $row) => CompositeScoring::show($row['from'])."\t".$row['label'], self::decode($json)));
    }

    /** The scale in one line for a settings summary: "Kém từ 0 · Khá từ 6,5 · Giỏi từ 8"; null without one. */
    public static function summary(mixed $json): ?string
    {
        $rows = self::decode($json);

        return $rows === [] ? null : implode(' · ', array_map(fn (array $row) => __('lf.LF_assessment_grade_scale_row',
            ['label' => $row['label'], 'from' => CompositeScoring::show($row['from'])]), $rows));
    }

    /**
     * The label of the row with the largest "from" not above the total (D9.8.3); null without a scale.
     */
    public static function label(mixed $json, float $score): ?string
    {
        $label = null;
        foreach (self::decode($json) as $row) {
            // The same room for decimal noise as the stage tables: 7.999999 points still reach "from 8".
            if ($row['from'] <= $score + 0.000001) {
                $label = $row['label'];
            }
        }

        return $label;
    }

    /** The highest "from" of the scale: publishing checks it is within the version's points (D9.8.6). */
    public static function top(mixed $json): ?float
    {
        $rows = self::decode($json);

        return $rows === [] ? null : end($rows)['from'];
    }

    /** Two scales are the same: the saved JSON may differ in spacing or number form. */
    public static function same(mixed $a, mixed $b): bool
    {
        return self::decode($a) == self::decode($b);
    }

    private static function fail(string $message): never
    {
        throw ValidationException::withMessages([self::FIELD => $message]);
    }
}
