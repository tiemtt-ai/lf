<?php

namespace App\Services\Assessment;

use App\Services\Assessment\QuestionTypes\Scoring;
use InvalidArgumentException;

/**
 * Mẫu cấu trúc đề (ADR-0036 D11): system data in code, like Frameworks. A template fills a new quiz's settings and
 * its sections with quotas (số câu, dạng câu, điểm mỗi câu, cách tính điểm); it creates no question, and the quiz is
 * free once made (D11.3): it does not remember its template.
 *
 * Exam templates follow the published structures: Tốt nghiệp THPT from 2025 by Quyết định 764/QĐ-BGDĐT (Phần I
 * multiple choice 0,25 điểm a question; Phần II Đúng / Sai, 4 statements, up to 1 điểm on the Thang THPT; Phần III
 * short answer, 0,5 điểm in Toán and 0,25 elsewhere), and the paper TOPIK I (Nghe 30 questions in 40 minutes, Đọc 40
 * in 60, 100 points each; points differ per question, so the sections set none). Đánh giá năng lực kiểu HSA needs
 * Bài thi tổ hợp (D5) and comes with it.
 */
final class QuizTemplates
{
    public const BLANK = 'blank';

    /** @var array<string, array<string, mixed>>|null */
    private static ?array $templates = null;

    /** @return array<string, array<string, mixed>> */
    public static function all(): array
    {
        return self::$templates ??= self::build();
    }

    public static function exists(?string $key): bool
    {
        return $key !== null && isset(self::all()[$key]);
    }

    /** @return array<string, mixed> */
    public static function get(string $key): array
    {
        return self::all()[$key] ?? throw new InvalidArgumentException("Unknown quiz template [$key].");
    }

    /**
     * The templates "Tạo đề" offers for a framework, Đề trống first. Tổng quát offers every template, as it offers
     * every question type.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function forFramework(string $framework): array
    {
        return array_filter(self::all(), fn (array $template) => $framework === Frameworks::DEFAULT
            || $template['frameworks'] === null || in_array($framework, $template['frameworks'], true));
    }

    /**
     * What the quiz dialog and AssessmentQuizService::save() take from a template: the settings, and the sections
     * with their quotas.
     *
     * @return array{key: string, assessment_type: string, duration_minutes: int|null, sections: list<array<string, mixed>>}
     */
    public static function forQuiz(string $key): array
    {
        $template = self::get($key);

        return [
            'key' => $key,
            'title' => $key === self::BLANK ? null : __('lf.LF_assessment_quiz_template_'.$key),
            'assessment_type' => $template['assessment_type'],
            'duration_minutes' => $template['duration_minutes'],
            'sections' => array_map(fn (array $section) => [
                'title' => __('lf.LF_assessment_quiz_template_section_'.$section['title']),
                'skill_type' => $section['skill_type'] ?? null,
                'quota_question_count' => $section['count'] ?? null,
                'quota_question_type' => $section['type'] ?? null,
                'quota_points' => $section['points'] ?? null,
                'quota_scoring_method' => $section['scoring'] ?? null,
            ], $template['sections']),
        ];
    }

    /** "18 câu · 50 phút" for the chooser. */
    public static function summary(string $key): string
    {
        $template = self::get($key);
        $count = array_sum(array_map(fn (array $section) => (int) ($section['count'] ?? 0), $template['sections']));
        $parts = [];
        if ($count > 0) {
            $parts[] = trans_choice('lf.LF_assessment_quiz_template_questions', $count, ['count' => $count]);
        }
        if ($template['duration_minutes'] !== null) {
            $parts[] = __('lf.LF_assessment_quiz_template_minutes', ['count' => $template['duration_minutes']]);
        }
        $parts[] = __('lf.LF_assessment_quiz_type_'.$template['assessment_type']);

        return implode(' · ', $parts);
    }

    /** @return array<string, array<string, mixed>> */
    private static function build(): array
    {
        $choice = fn (int $count): array => ['title' => 'part_1', 'count' => $count, 'type' => 'single_choice', 'points' => '0.25'];
        $trueFalse = ['title' => 'part_2', 'count' => 4, 'type' => 'true_false', 'points' => '1', 'scoring' => Scoring::THPT_TRUE_FALSE];
        $short = fn (string $points): array => ['title' => 'part_3', 'count' => 6, 'type' => 'short_answer', 'points' => $points];
        $graduation = fn (int $minutes, array $sections): array => [
            'frameworks' => ['upper_secondary'], 'assessment_type' => 'exam', 'duration_minutes' => $minutes, 'sections' => $sections,
        ];
        $schoolTest = fn (int $minutes, array $sections): array => [
            'frameworks' => ['lower_secondary', 'upper_secondary'], 'assessment_type' => 'exam', 'duration_minutes' => $minutes, 'sections' => $sections,
        ];

        return [
            self::BLANK => ['frameworks' => null, 'assessment_type' => 'exercise', 'duration_minutes' => null, 'sections' => [['title' => 'default']]],

            // Ngoại ngữ
            'topik_1' => ['frameworks' => ['language'], 'assessment_type' => 'exam', 'duration_minutes' => 100, 'sections' => [
                ['title' => 'listening', 'skill_type' => 'listening', 'count' => 30, 'type' => 'single_choice'],
                ['title' => 'reading', 'skill_type' => 'reading', 'count' => 40, 'type' => 'single_choice'],
            ]],
            'language_skills' => ['frameworks' => ['language'], 'assessment_type' => 'exercise', 'duration_minutes' => null, 'sections' => [
                ['title' => 'listening', 'skill_type' => 'listening'],
                ['title' => 'speaking', 'skill_type' => 'speaking'],
                ['title' => 'reading', 'skill_type' => 'reading'],
                ['title' => 'writing', 'skill_type' => 'writing'],
            ]],

            // Tiểu học
            'worksheet' => ['frameworks' => ['primary'], 'assessment_type' => 'exercise', 'duration_minutes' => null, 'sections' => [['title' => 'default']]],

            // THCS, THPT
            'quick_15' => $schoolTest(15, [['title' => 'default']]),
            'term_test' => $schoolTest(45, [['title' => 'objective', 'type' => 'single_choice'], ['title' => 'essay', 'type' => 'essay']]),

            // Tốt nghiệp THPT (Quyết định 764/QĐ-BGDĐT)
            'thpt_math' => $graduation(90, [$choice(12), $trueFalse, $short('0.5')]),
            'thpt_literature' => $graduation(120, [
                // Đọc hiểu is 4 of the 10 points: 0.8 each keeps the paper at 10 until the author sets each question's own.
                ['title' => 'reading_comprehension', 'count' => 5, 'type' => 'essay', 'points' => '0.8'],
                ['title' => 'writing_paragraph', 'count' => 1, 'type' => 'essay', 'points' => '2'],
                ['title' => 'writing_essay', 'count' => 1, 'type' => 'essay', 'points' => '4'],
            ]),
            'thpt_english' => $graduation(50, [['title' => 'default', 'count' => 40, 'type' => 'single_choice', 'points' => '0.25']]),
            'thpt_physics' => $graduation(50, [$choice(18), $trueFalse, $short('0.25')]),
            'thpt_chemistry' => $graduation(50, [$choice(18), $trueFalse, $short('0.25')]),
            'thpt_biology' => $graduation(50, [$choice(18), $trueFalse, $short('0.25')]),
            'thpt_geography' => $graduation(50, [$choice(18), $trueFalse, $short('0.25')]),
            'thpt_history' => $graduation(50, [$choice(24), $trueFalse]),
            'thpt_civics' => $graduation(50, [$choice(24), $trueFalse]),
            'thpt_informatics' => $graduation(50, [$choice(24), $trueFalse]),
            'thpt_technology' => $graduation(50, [$choice(24), $trueFalse]),
        ];
    }
}
