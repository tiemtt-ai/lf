<?php

namespace App\Services\Assessment;

use App\Services\Assessment\QuestionTypes\QuestionTypes;
use App\Services\Assessment\QuestionTypes\Scoring;

/**
 * Bộ khung (ADR-0036 D6): system data in code, like QuestionTypes; a centre does not make its own yet (D1 rule 5).
 * A framework only shapes authoring: which question types come first, which classification fields show, which tools
 * open by default, which quiz templates are suggested, and the default scoring of a new question. Taking, grading and
 * statistics never branch on it (D1 rule 1).
 */
final class Frameworks
{
    /** Registry order: the first-run chooser, the "Đang soạn cho" switcher and the default pick follow it. */
    public const KEYS = ['language', 'primary', 'lower_secondary', 'upper_secondary', 'general'];

    public const DEFAULT = 'general';

    /** Classification fields of a question (and of the list filters). */
    public const FIELDS = ['skill_type', 'difficulty_level', 'cognitive_level'];

    private const FEATURED_TYPES = [
        'language' => ['single_choice', 'fill_blank', 'speaking', 'essay'],
        'primary' => ['matching', 'ordering', 'fill_blank', 'single_choice'],
        'lower_secondary' => ['single_choice', 'fill_blank', 'essay'],
        'upper_secondary' => ['single_choice', 'true_false', 'short_answer', 'essay'],
    ];

    /*
     * Tổng quát shows every field: rows migrated from before D6 are Tổng quát and keep the skill and cognitive level
     * they were sorted by (Ghép tự động uses the skill axis).
     */
    private const SHOWN_FIELDS = [
        'language' => ['skill_type', 'difficulty_level'],
        'primary' => ['difficulty_level'],
        'lower_secondary' => ['cognitive_level'],
        'upper_secondary' => ['cognitive_level'],
    ];

    /** Tools open by default: Số lần nghe in the quiz form; Tổng quát has all of them. */
    private const TOOLS = [
        'language' => ['listen_limit', 'recording'],
        'primary' => ['option_images'],
        'lower_secondary' => ['formula'],
        'upper_secondary' => ['formula'],
    ];

    /*
     * Ghép tự động: the field of the table rows (null: a single row) and of its columns. Ngoại ngữ and Tổng quát keep
     * kỹ năng × độ khó (D6 table, Owner 2026-11-27); THCS and THPT pick by mức độ nhận thức, Tiểu học by độ khó.
     */
    private const AUTO_AXES = [
        'primary' => [null, 'difficulty_level'],
        'lower_secondary' => [null, 'cognitive_level'],
        'upper_secondary' => [null, 'cognitive_level'],
    ];

    public static function exists(?string $key): bool
    {
        return $key !== null && in_array($key, self::KEYS, true);
    }

    public static function label(string $key): string
    {
        return __('lf.LF_assessment_framework_'.$key);
    }

    /**
     * Every question type, the framework's own first; `featured` says which ones the form offers before "Hiện tất cả
     * dạng".
     *
     * @return array{order: list<string>, featured: list<string>}
     */
    public static function types(string $key): array
    {
        $featured = self::FEATURED_TYPES[$key] ?? QuestionTypes::keys();

        return [
            'order' => array_values(array_unique([...$featured, ...QuestionTypes::keys()])),
            'featured' => $featured,
        ];
    }

    /** @return list<string> */
    public static function fields(string $key): array
    {
        return self::SHOWN_FIELDS[$key] ?? self::FIELDS;
    }

    /** @return array{rows: string|null, columns: string} */
    public static function autoAxes(string $key): array
    {
        [$rows, $columns] = self::AUTO_AXES[$key] ?? ['skill_type', 'difficulty_level'];

        return ['rows' => $rows, 'columns' => $columns];
    }

    public static function hasTool(string $key, string $tool): bool
    {
        return ! isset(self::TOOLS[$key]) || in_array($tool, self::TOOLS[$key], true);
    }

    /** Cách tính điểm a new question of the type starts with: THPT Đúng / Sai uses Thang THPT, the rest the type's own. */
    public static function defaultScoring(string $key): ?string
    {
        return $key === 'upper_secondary' ? Scoring::THPT_TRUE_FALSE : null;
    }
}
