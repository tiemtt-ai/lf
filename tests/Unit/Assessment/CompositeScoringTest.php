<?php

namespace Tests\Unit\Assessment;

use App\Services\Assessment\CompositeScoring;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** ADR-0036 Amendment 1.20: bảng quy đổi, cách tính tổng, làm tròn của Bài thi tổ hợp. */
class CompositeScoringTest extends TestCase
{
    public function test_a_table_pasted_from_excel_is_read_and_looked_up_by_the_largest_row_not_above(): void
    {
        $rows = CompositeScoring::parseTable("0\t0\n\n16\t5\r\n23;6\n30  7\n32\t7,5\n39\t9");
        $this->assertSame([0.0, 16.0, 23.0, 30.0, 32.0, 39.0], array_column($rows, 'from'));
        $this->assertSame([0.0, 5.0, 6.0, 7.0, 7.5, 9.0], array_column($rows, 'score'));
        $this->assertSame(0.0, CompositeScoring::lookup($rows, 15.5));
        $this->assertSame(7.0, CompositeScoring::lookup($rows, 31));
        $this->assertSame(7.0, CompositeScoring::lookup($rows, 29.9999999));
        $this->assertSame(9.0, CompositeScoring::lookup($rows, 40));
        // Read back as the form shows it, a decimal comma.
        $this->assertSame("0\t0\n16\t5\n23\t6\n30\t7\n32\t7,5\n39\t9", CompositeScoring::text(CompositeScoring::encode($rows)));
    }

    public function test_a_table_breaking_a_rule_names_the_line(): void
    {
        $cases = [
            "0\t0\nabc\t5" => __('lf.LF_assessment_composite_table_error_line', ['line' => 2]),
            "0\t0" => __('lf.LF_assessment_composite_table_error_rows', ['min' => 2, 'max' => 201]),
            "1\t0\n2\t5" => __('lf.LF_assessment_composite_table_error_first'),
            "0\t0\n10\t5\n10\t6" => __('lf.LF_assessment_composite_table_error_rising', ['line' => 3]),
            "0\t0\n10\t5\n20\t4" => __('lf.LF_assessment_composite_table_error_falling', ['line' => 3]),
            "0\t0\n10\t5,555" => __('lf.LF_assessment_composite_table_error_line', ['line' => 2]),
        ];
        foreach ($cases as $text => $message) {
            try {
                CompositeScoring::parseTable($text);
                $this->fail('Accepted: '.$text);
            } catch (ValidationException $exception) {
                $this->assertSame($message, $exception->errors()['score_table'][0], $text);
            }
        }
    }

    public function test_the_total_adds_or_averages_and_rounds_the_half_up(): void
    {
        $this->assertSame(17.0, CompositeScoring::total([7.0, 4.0, 6.0], 'sum', null));
        $this->assertEqualsWithDelta(5.6667, CompositeScoring::total([7.0, 4.0, 6.0], 'average', null), 0.0001);
        // IELTS: 6,25 → 6,5; 6,75 → 7; 6,125 → 6; 6,375 → 6,5.
        foreach ([[6.25, 6.5], [6.75, 7.0], [6.125, 6.0], [6.375, 6.5], [6.625, 6.5], [6.875, 7.0]] as [$value, $rounded]) {
            $this->assertSame($rounded, CompositeScoring::round($value, '0.50'), (string) $value);
        }
        $this->assertSame(7.25, CompositeScoring::round(7.125, '0.25'));
        $this->assertSame(8.0, CompositeScoring::round(7.5, '1.00'));
        $this->assertSame(7.4, CompositeScoring::round(7.4, null));
        $this->assertSame(9.0, CompositeScoring::totalMax([9.0, 9.0, 9.0], 'average'));
        $this->assertSame(27.0, CompositeScoring::totalMax([9.0, 9.0, 9.0], 'sum'));
    }

    public function test_a_stage_scores_by_its_method_at_most_its_maximum(): void
    {
        $table = CompositeScoring::encode(CompositeScoring::parseTable("0\t0\n3\t7\n4\t9"));
        $this->assertSame(7.0, CompositeScoring::stageScore((object) ['score_method' => 'table', 'score_table' => $table], 3.5, 4, 9));
        $this->assertSame(5.0, CompositeScoring::stageScore((object) ['score_method' => 'proportional', 'converted_points' => '10'], 2, 4, 10));
        $this->assertSame(4.0, CompositeScoring::stageScore((object) ['score_method' => 'raw'], 6, 6, 4));
        $this->assertSame(9.0, CompositeScoring::stageMax((object) ['score_method' => 'table', 'score_table' => $table, 'converted_points' => null], 4));
        $this->assertSame(4.0, CompositeScoring::stageMax((object) ['score_method' => 'raw', 'converted_points' => null], 4));
    }
}
