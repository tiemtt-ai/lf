<?php

namespace App\Services\Assessment;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Nhập / Xuất Excel of Tiêu chí chấm (Owner 2026-12-12). One row is one criterion; the rows with the same rubric name
 * make one rubric, in the order they first appear. The rubric's description and skill are read from its first row.
 * Every rubric goes through AssessmentRubricService::save, so a file obeys the form's rules, and a file with any bad row
 * saves nothing. What the export writes imports back.
 */
final class AssessmentRubricImportService
{
    public const COLUMNS = ['title', 'description', 'skill', 'item', 'item_description', 'points'];

    /** Rows (criteria) a file may hold. */
    public const MAX_ROWS = 500;

    /** Rows an export holds at most. */
    public const EXPORT_MAX_ROWS = 5000;

    public function __construct(
        private readonly AssessmentRubricService $rubrics,
        private readonly AssessmentQuestionImportService $sheets,
    ) {}

    /** @return list<list<string>> header + sample rows, in the current locale */
    public function templateRows(): array
    {
        $skill = fn (string $value) => __('lf.LF_assessment_question_skill_'.$value);

        return [
            $this->header(),
            ['Viết đoạn văn', 'Đoạn văn 5–7 câu về một chủ đề quen thuộc.', $skill('writing'), 'Nội dung', 'Đúng chủ đề, đủ ý.', '4'],
            ['Viết đoạn văn', '', '', 'Ngữ pháp', 'Dùng đúng cấu trúc đã học.', '3'],
            ['Viết đoạn văn', '', '', 'Từ vựng', 'Từ đa dạng, đúng nghĩa.', '3'],
            ['Nói theo chủ đề', 'Nói 1–2 phút.', $skill('speaking'), 'Phát âm', '', '5'],
            ['Nói theo chủ đề', '', '', 'Lưu loát', 'Ít ngập ngừng.', '2,5'],
        ];
    }

    /**
     * Xuất Excel: the rubrics given, in that order, each criterion one row; the rubric's description and skill on its
     * first row. Two rubrics with one name would join in the file: the later ones get (2), (3). A rubric whose rows would
     * pass EXPORT_MAX_ROWS is left out.
     *
     * @param  list<int>  $rubricIds  rubrics the user may change, of their tenant
     * @return list<list<string>>
     */
    public function exportRows(int $customerId, array $rubricIds): array
    {
        $rubrics = DB::table(AssessmentRubricService::TABLE)->where('customer_id', $customerId)->whereIn('id', $rubricIds)
            ->get(['id', 'title', 'description', 'skill_type'])->keyBy('id');
        $items = DB::table(AssessmentRubricService::ITEMS_TABLE)->where('customer_id', $customerId)->whereIn('rubric_id', $rubrics->keys())
            ->orderBy('sort_order')->orderBy('id')->get(['rubric_id', 'title', 'description', 'max_points'])->groupBy('rubric_id');

        $rows = [];
        $seen = [];
        foreach ($rubricIds as $id) {
            if (! $rubrics->has($id)) {
                continue;
            }
            $rubric = $rubrics[$id];
            $title = trim((string) $rubric->title);
            $n = $seen[mb_strtolower($title)] = ($seen[mb_strtolower($title)] ?? 0) + 1;
            $title = $n === 1 ? $title : $title.' ('.$n.')';
            $block = [];
            foreach ($items->get($id, collect())->values() as $index => $item) {
                $block[] = [
                    $title,
                    $index === 0 ? (string) $rubric->description : '',
                    $index === 0 && $rubric->skill_type ? __('lf.LF_assessment_question_skill_'.$rubric->skill_type) : '',
                    (string) $item->title,
                    (string) $item->description,
                    AssessmentRubricService::points((float) $item->max_points),
                ];
            }
            if (count($rows) + count($block) > self::EXPORT_MAX_ROWS) {
                break;
            }
            array_push($rows, ...$block);
        }

        return [$this->header(), ...$rows];
    }

    /**
     * Nhập Excel: every rubric of the file, owned by the importer, with the category and status chosen in the popup.
     *
     * @return int how many rubrics were saved
     */
    public function import(int $customerId, User $user, UploadedFile $file, ?int $categoryId, string $status): int
    {
        $rows = $this->sheets->sheet($file, self::MAX_ROWS);
        $columns = $this->columnsOf($rows[0] ?? []);
        $items = [];
        foreach (array_slice($rows, 1, null, true) as $index => $row) {
            $cells = array_map(fn ($value) => trim((string) $value), $row);
            if (implode('', $cells) === '') {
                continue;
            }
            $item = array_fill_keys(self::COLUMNS, '');
            foreach ($columns as $position => $key) {
                if ($key !== null && $item[$key] === '') {
                    $item[$key] = $cells[$position] ?? '';
                }
            }
            $items[$index + 1] = $item;
        }
        if ($items === []) {
            throw ValidationException::withMessages(['file' => __('lf.LF_assessment_rubric_import_error_empty')]);
        }
        if (count($items) > self::MAX_ROWS) {
            throw ValidationException::withMessages(['file' => __('lf.LF_assessment_rubric_import_error_too_many', ['max' => self::MAX_ROWS])]);
        }

        // Group by name (any case), in the order of first appearance; each row checked as the form checks a criterion.
        $groups = [];
        $errors = [];
        foreach ($items as $line => $item) {
            try {
                $key = mb_strtolower($item['title']);
                $first = ! isset($groups[$key]);
                if ($item['title'] === '') {
                    $this->fail('title');
                }
                if ($first) {
                    if (mb_strlen($item['title']) > 255 || mb_strlen($item['description']) > 5000) {
                        $this->fail('too_long');
                    }
                    $skill = $this->skill($item['skill']);
                    $groups[$key] = ['line' => $line, 'data' => [
                        'title' => $item['title'],
                        'description' => $item['description'] === '' ? null : $item['description'],
                        'category_id' => $categoryId,
                        'skill_type' => $skill,
                        'status' => $status,
                        'items' => [],
                    ]];
                }
                if (count($groups[$key]['data']['items']) >= AssessmentRubricService::MAX_ITEMS) {
                    $this->fail('too_many_items', ['title' => $groups[$key]['data']['title'], 'max' => AssessmentRubricService::MAX_ITEMS]);
                }
                if ($item['item'] === '') {
                    $this->fail('item');
                }
                if (mb_strlen($item['item']) > 255 || mb_strlen($item['item_description']) > 2000) {
                    $this->fail('too_long');
                }
                $points = str_replace(',', '.', $item['points']);
                if (! is_numeric($points) || (float) $points <= 0 || (float) $points > 9999.99 || preg_match('/\.\d{3,}$/', $points)) {
                    $this->fail('points', ['value' => $item['points']]);
                }
                $groups[$key]['data']['items'][] = [
                    'title' => $item['item'],
                    'description' => $item['item_description'] === '' ? null : $item['item_description'],
                    'max_points' => number_format((float) $points, 2, '.', ''),
                ];
            } catch (ValidationException $exception) {
                $errors[$line] = collect($exception->errors())->flatten()->first();
            }
        }

        if ($errors === []) {
            // Saving checks what only the database knows (the category); a failure there names the rubric's first row.
            try {
                DB::transaction(function () use ($customerId, $user, $groups, &$errors): void {
                    foreach ($groups as $group) {
                        try {
                            $this->rubrics->save($customerId, $user, null, $group['data']);
                        } catch (ValidationException $exception) {
                            $errors[$group['line']] = collect($exception->errors())->flatten()->first();
                            throw $exception;
                        }
                    }
                });
            } catch (ValidationException $exception) {
                if ($errors === []) {
                    throw $exception;
                }
            }
        }

        if ($errors !== []) {
            ksort($errors);
            $lines = collect($errors)->take(10)
                ->map(fn ($message, $line) => __('lf.LF_assessment_question_import_error_row', ['row' => $line, 'message' => $message]))
                ->values();
            if (count($errors) > 10) {
                $lines->push(__('lf.LF_assessment_question_import_error_more', ['count' => count($errors) - 10]));
            }

            throw ValidationException::withMessages(['file' => $lines->implode("\n")]);
        }

        return count($groups);
    }

    /** @return list<string> */
    private function header(): array
    {
        return array_map(fn (string $key) => __('lf.LF_assessment_rubric_import_col_'.$key), self::COLUMNS);
    }

    /**
     * Columns by their header names in Vietnamese or English, in any order, unknown ones refused: then the file is read
     * in the template's order.
     *
     * @return list<string|null>
     */
    private function columnsOf(array $header): array
    {
        $known = [];
        foreach (self::COLUMNS as $key) {
            foreach (['vi', 'en'] as $locale) {
                $known[$this->headerKey(__('lf.LF_assessment_rubric_import_col_'.$key, [], $locale))] = $key;
            }
        }
        $columns = [];
        foreach ($header as $position => $cell) {
            $name = $this->headerKey((string) $cell);
            if ($name === '') {
                $columns[$position] = null;
            } elseif (isset($known[$name])) {
                $columns[$position] = $known[$name];
            } else {
                return self::COLUMNS;
            }
        }

        return in_array('title', $columns, true) && in_array('item', $columns, true) ? $columns : self::COLUMNS;
    }

    private function headerKey(string $name): string
    {
        return mb_strtolower(trim((string) preg_replace(['/\s*\(.*\)\s*$/u', '/\s+/u'], ['', ' '], $name)));
    }

    /** A skill given as its code (writing) or its label in Vietnamese or English, any case; empty is none. */
    private function skill(string $given): ?string
    {
        $needle = mb_strtolower($given);
        if ($needle === '') {
            return null;
        }
        foreach (AssessmentQuestionService::SKILLS as $value) {
            foreach ([$value, __('lf.LF_assessment_question_skill_'.$value, [], 'vi'), __('lf.LF_assessment_question_skill_'.$value, [], 'en')] as $name) {
                if (mb_strtolower($name) === $needle) {
                    return $value;
                }
            }
        }

        $this->fail('skill', ['value' => $given]);
    }

    /** @param  array<string, mixed>  $replace */
    private function fail(string $key, array $replace = []): never
    {
        $message = in_array($key, ['skill', 'too_long'], true)
            ? __('lf.LF_assessment_question_import_error_'.$key, $replace)
            : __('lf.LF_assessment_rubric_import_error_'.$key, $replace);

        throw ValidationException::withMessages(['row' => $message]);
    }
}
