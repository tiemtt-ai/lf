<?php

namespace App\Services\Assessment;

use App\Models\User;
use App\Services\Assessment\QuestionTypes\QuestionType;
use App\Services\Assessment\QuestionTypes\QuestionTypes;
use App\Services\Assessment\QuestionTypes\Scoring;
use App\Services\Assessment\QuestionTypes\ShortAnswer;
use App\Support\SimpleXlsx;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Nhập câu hỏi từ Excel (.xlsx) hoặc CSV: one question per row, fixed columns (see COLUMNS / the template). The whole
 * file is checked first and saved in one transaction, so a file with any bad row saves nothing. Every row goes
 * through AssessmentQuestionService::save, so the same answer and publish rules as the form apply.
 *
 * Plain text only (Owner 2026-11-06, kept by ADR-0036 D7.7): rows save as `plain`; passages and media are not imported.
 * Export writes the stored text, so a question written with marks shows them in its cells.
 *
 * ADR-0036 D8–D9: Mức độ nhận thức and Cách tính điểm are the last columns, so files made before them still read
 * (missing = none, and all or nothing). Đáp án số is a type of its own in the file. Nối cặp and Sắp xếp are written
 * only in the form: import refuses them and export leaves them out (exportRows() says how many).
 *
 * ADR-0036 D6, Bộ khung: the template and the export leave out the classification columns the framework does not show
 * (export keeps one while a question in the file has a value there). A file whose header row is made of our column
 * names (either locale) is read by those names, so a file with fewer columns reads too; any other header is read by
 * position, as files were before. A Đúng / Sai row without Cách tính điểm takes the framework's default (Thang THPT
 * in THPT), as the form does.
 */
final class AssessmentQuestionImportService
{
    public const MAX_ROWS = 500;

    /** Column keys in file order. */
    public const COLUMNS = [
        'type', 'prompt', 'option_a', 'option_b', 'option_c', 'option_d', 'option_e', 'option_f',
        'answer', 'points', 'skill', 'level', 'explanation', 'reference_answer', 'file_answer', 'cognitive', 'scoring',
    ];

    /** Classification columns and the question field each one holds. */
    private const FIELD_COLUMNS = ['skill' => 'skill_type', 'level' => 'difficulty_level', 'cognitive' => 'cognitive_level'];

    /** The file's name for Đáp án ngắn kiểu số (LF_assessment_question_type_short_answer_number). */
    private const NUMBER_TYPE = 'short_answer_number';

    private const OPTION_LETTERS = QuestionType::OPTION_LETTERS;

    public function __construct(private readonly AssessmentQuestionService $questions) {}

    /**
     * Columns of a file for a framework, in file order: the ones it does not classify by are left out, unless `$keep`
     * names them.
     *
     * @param  list<string>  $keep  column keys
     * @return list<string>
     */
    public static function columnsFor(string $framework, array $keep = []): array
    {
        $shown = Frameworks::fields($framework);

        return array_values(array_filter(self::COLUMNS, fn (string $key) => ! isset(self::FIELD_COLUMNS[$key])
            || in_array(self::FIELD_COLUMNS[$key], $shown, true) || in_array($key, $keep, true)));
    }

    /**
     * Header + sample rows for the template file, in the current locale and the columns of the framework.
     *
     * @return list<list<string>>
     */
    public function templateRows(string $framework = Frameworks::DEFAULT): array
    {
        $columns = self::columnsFor($framework);
        $label = fn (string $group, string $value) => __('lf.LF_assessment_question_'.$group.'_'.$value);
        $yes = __('lf.LF_assessment_question_import_yes');

        $samples = [
            [$label('type', 'single_choice'), '"학생" nghĩa là gì?', 'Giáo viên', 'Học sinh', 'Bác sĩ', 'Nhân viên', '', '', 'B', '1', $label('skill', 'reading'), $label('level', 'easy'), '', '', '', $label('cognitive', 'recognition'), ''],
            [$label('type', 'multiple_choice'), 'Những từ nào là động từ?', '가다', '예쁘다', '먹다', '크다', '', '', 'A,C', '2', $label('skill', 'reading'), $label('level', 'medium'), '', '', '', '', $label('scoring', 'per_part')],
            [$label('type', 'true_false'), 'Bảng chữ cái tiếng Hàn được gọi là 한글.', '', '', '', '', '', '', __('lf.LF_assessment_question_true'), '1', '', '', '', '', '', '', ''],
            [$label('type', 'true_false'), 'Xét các phát biểu về nước:', 'Nước sôi ở 100 °C (1 atm).', 'Nước đá nặng hơn nước lỏng.', 'Công thức của nước là H2O.', 'Nước không dẫn nhiệt.', '', '', 'Đ,S,Đ,S', '1', '', '', '', '', '', $label('cognitive', 'comprehension'), $label('scoring', 'thpt_true_false')],
            [$label('type', 'short_answer'), 'Viết bằng tiếng Hàn: "Cảm ơn".', '', '', '', '', '', '', '감사합니다 | 고맙습니다', '1', $label('skill', 'writing'), '', '', '', '', '', ''],
            [$label('type', self::NUMBER_TYPE), 'Tính 5 : 2.', '', '', '', '', '', '', '2,5 ± 0,01', '1', '', '', '', '', '', $label('cognitive', 'application'), ''],
            [$label('type', 'fill_blank'), 'Thủ đô của Việt Nam là [[1]]; con vật kêu "gâu gâu" là con [[2]].', '', '', '', '', '', '', "[1] Hà Nội | Ha Noi\n[2] mèo | *chó | gà", '2', '', '', '', '', '', '', $label('scoring', 'per_part')],
            [$label('type', 'essay'), 'Viết 3 câu về một ngày của bạn.', '', '', '', '', '', '', '', '3', $label('skill', 'writing'), '', '', 'Dùng đúng đuôi -아요/어요, đủ 3 câu.', $yes, '', ''],
            [$label('type', 'speaking'), 'Đọc to: 저는 베트남 사람이에요.', '', '', '', '', '', '', '', '2', $label('skill', 'speaking'), '', '', '', '', '', ''],
        ];

        return [$this->header($columns), ...array_map(fn (array $row) => $this->project(array_combine(self::COLUMNS, $row), $columns), $samples)];
    }

    /** @param  list<string>  $columns */
    private function header(array $columns): array
    {
        return array_map(fn (string $key) => __('lf.LF_assessment_question_import_col_'.$key), $columns);
    }

    /**
     * @param  array<string, string>  $cells  by column key
     * @param  list<string>  $columns
     * @return list<string>
     */
    private function project(array $cells, array $columns): array
    {
        return array_map(fn (string $key) => $cells[$key] ?? '', $columns);
    }

    /**
     * Xuất Excel: header + one row per question, in the import columns, so an exported file can be edited and imported
     * again. Only questions the user may see; filters as on the Câu hỏi list.
     *
     * @param  array{keyword: string, category_id: int|null, question_type: string|null, status: string|null, cognitive_level?: string|null}  $filters
     * @return list<list<string>>
     */
    public function exportRows(int $customerId, User $user, array $filters): array
    {
        $locale = $this->questions->locale();
        $questions = $this->questions->scoped($customerId, $user, 'q')
            ->leftJoin('core_assessment_question_contents as c', function ($join) use ($locale): void {
                $join->on('c.question_id', '=', 'q.id')->on('c.customer_id', '=', 'q.customer_id')->where('c.locale', '=', $locale);
            })
            ->when($filters['keyword'] !== '', fn ($query) => $query->where('c.prompt', 'like', '%'.$filters['keyword'].'%'))
            ->when($filters['category_id'], fn ($query, $id) => $query->where('q.category_id', $id))
            ->when($filters['question_type'], fn ($query, $type) => $query->where('q.question_type', $type))
            ->when($filters['status'], fn ($query, $status) => $query->where('q.status', $status))
            ->when($filters['cognitive_level'] ?? null, fn ($query, $level) => $query->where('q.cognitive_level', $level))
            // Đang soạn cho (ADR-0036 D6.1): the file holds what the list shows.
            ->when($filters['framework'] ?? null, fn ($query, $framework) => app(AssessmentFrameworkService::class)->scope($query, 'q.category_id', $customerId, $framework))
            ->orderBy('q.id')
            ->limit(5000)
            ->get(['q.id', 'q.question_type', 'q.skill_type', 'q.difficulty_level', 'q.cognitive_level', 'q.scoring_method', 'q.numeric_tolerance',
                'q.default_points', 'q.allow_file_answer', 'c.prompt', 'c.explanation', 'c.reference_answer']);

        $options = DB::table('core_assessment_question_options')->where('customer_id', $customerId)
            ->whereIn('question_id', $questions->pluck('id'))->orderBy('sort_order')->get()->groupBy('question_id');
        $label = fn (string $group, ?string $value) => $value === null || $value === '' ? '' : __('lf.LF_assessment_question_'.$group.'_'.$value);
        $points = fn ($value) => rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');

        $rows = [];
        foreach ($questions as $question) {
            $type = QuestionTypes::get($question->question_type);
            $cells = $type->exportCells($options->get($question->id, collect())->values(), $question);
            if ($cells === null) {
                continue; // Nối cặp, Sắp xếp: written only in the form.
            }
            $choices = array_replace(array_fill(0, count(self::OPTION_LETTERS), ''), $cells['choices']);
            $answer = $cells['answer'];

            $rows[] = array_combine(self::COLUMNS, [
                $label('type', ($cells['kind'] ?? null) === ShortAnswer::KIND_NUMBER ? self::NUMBER_TYPE : $question->question_type),
                (string) $question->prompt, ...$choices, $answer,
                $points($question->default_points), $label('skill', $question->skill_type), $label('level', $question->difficulty_level),
                (string) $question->explanation, (string) $question->reference_answer,
                $type->allowsFileAnswer() ? __($question->allow_file_answer ? 'lf.LF_assessment_question_import_yes' : 'lf.LF_assessment_question_import_no') : '',
                $label('cognitive', $question->cognitive_level),
                count($type->scoringMethods()) > 1 ? $label('scoring', $question->scoring_method ?? Scoring::ALL_OR_NOTHING) : '',
            ]);
        }

        // The framework's columns, and any other classification column a question in the file has a value in: an
        // export never drops what is stored (D6.6).
        $filled = array_keys(array_filter(self::FIELD_COLUMNS, fn (string $field, string $key) => collect($rows)->contains(fn (array $row) => $row[$key] !== ''), ARRAY_FILTER_USE_BOTH));
        $columns = self::columnsFor($filters['framework'] ?? Frameworks::DEFAULT, $filled);

        return [$this->header($columns), ...array_map(fn (array $row) => $this->project($row, $columns), $rows)];
    }

    /**
     * Reads the file into rows (header row included). Throws a validation error on the `file` field when the file
     * cannot be read.
     *
     * @return list<list<string>>
     */
    public function read(UploadedFile $file): array
    {
        $extension = strtolower($file->getClientOriginalExtension());

        try {
            $rows = $extension === 'csv' ? $this->readCsv((string) $file->getRealPath()) : SimpleXlsx::read((string) $file->getRealPath(), self::MAX_ROWS + 50);
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable) {
            throw ValidationException::withMessages(['file' => __('lf.LF_assessment_question_import_error_unreadable')]);
        }

        return $rows;
    }

    /**
     * Validates every row and saves all of them, or none. Returns the number of questions created.
     *
     * @param  list<list<string>>  $rows  including the header row
     */
    public function import(int $customerId, User $user, array $rows, ?int $categoryId, string $status, string $framework = Frameworks::DEFAULT): int
    {
        // Row 1 is the header; blank rows are skipped. Row numbers in messages are the spreadsheet's own.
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
            throw ValidationException::withMessages(['file' => __('lf.LF_assessment_question_import_error_empty')]);
        }
        if (count($items) > self::MAX_ROWS) {
            throw ValidationException::withMessages(['file' => __('lf.LF_assessment_question_import_error_too_many', ['max' => self::MAX_ROWS])]);
        }

        $errors = [];
        $data = [];
        foreach ($items as $line => $item) {
            try {
                $data[$line] = $this->rowData($item, $categoryId, $status, $framework);
            } catch (ValidationException $exception) {
                $errors[$line] = collect($exception->errors())->flatten()->first();
            }
        }

        if ($errors === []) {
            // Saving checks what only the database knows (category, publish rules); a failure there names its row too.
            try {
                DB::transaction(function () use ($customerId, $user, $data, &$errors): void {
                    foreach ($data as $line => $values) {
                        try {
                            $this->questions->save($customerId, $user, null, $values);
                        } catch (ValidationException $exception) {
                            $errors[$line] = collect($exception->errors())->flatten()->first();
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
            $lines = collect($errors)->take(10)
                ->map(fn ($message, $line) => __('lf.LF_assessment_question_import_error_row', ['row' => $line, 'message' => $message]))
                ->values();
            if (count($errors) > 10) {
                $lines->push(__('lf.LF_assessment_question_import_error_more', ['count' => count($errors) - 10]));
            }

            throw ValidationException::withMessages(['file' => $lines->implode("\n")]);
        }

        return count($data);
    }

    /**
     * The column key of each header cell, when every named cell is one of ours (either locale, any case, without the
     * "(…)" hint) and Dạng câu and Đề bài are among them: the template and the export of any framework. Any other
     * header is read by position, as every file was before D6.
     *
     * @param  list<mixed>  $header
     * @return array<int, string|null>
     */
    private function columnsOf(array $header): array
    {
        $known = [];
        foreach (self::COLUMNS as $key) {
            foreach (['vi', 'en'] as $locale) {
                $known[$this->headerKey(__('lf.LF_assessment_question_import_col_'.$key, [], $locale))] = $key;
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

        return in_array('type', $columns, true) && in_array('prompt', $columns, true) ? $columns : self::COLUMNS;
    }

    private function headerKey(string $name): string
    {
        return mb_strtolower(trim((string) preg_replace(['/\s*\(.*\)\s*$/u', '/\s+/u'], ['', ' '], $name)));
    }

    /** @return array<string, mixed> the shape AssessmentQuestionService::save takes */
    private function rowData(array $item, ?int $categoryId, string $status, string $framework): array
    {
        $fail = fn (string $key, array $replace = []) => throw ValidationException::withMessages(['row' => __('lf.LF_assessment_question_import_error_'.$key, $replace)]);

        $typeKey = $this->match($item['type'], [...QuestionTypes::keys(), self::NUMBER_TYPE], 'type');
        if ($typeKey === null) {
            $fail('type', ['value' => $item['type']]);
        }
        if ($typeKey === self::NUMBER_TYPE) {
            [$typeKey, $item['answer_kind']] = ['short_answer', ShortAnswer::KIND_NUMBER];
        }
        $type = QuestionTypes::get($typeKey);
        if (! $type->inExcel()) {
            $fail('form_only', ['type' => __('lf.LF_assessment_question_type_'.$typeKey)]);
        }
        if ($item['prompt'] === '') {
            $fail('prompt');
        }
        if (mb_strlen($item['prompt']) > 20000 || mb_strlen($item['explanation']) > 20000 || mb_strlen($item['reference_answer']) > 20000) {
            $fail('too_long');
        }

        $points = $item['points'] === '' ? '1' : str_replace(',', '.', $item['points']);
        if (! is_numeric($points) || (float) $points < 0 || (float) $points > 999999.99 || preg_match('/\.\d{3,}$/', $points)) {
            $fail('points', ['value' => $item['points']]);
        }

        $skill = $item['skill'] === '' ? null : $this->match($item['skill'], AssessmentQuestionService::SKILLS, 'skill');
        if ($item['skill'] !== '' && $skill === null) {
            $fail('skill', ['value' => $item['skill']]);
        }
        $level = $item['level'] === '' ? null : $this->match($item['level'], AssessmentQuestionService::LEVELS, 'level');
        if ($item['level'] !== '' && $level === null) {
            $fail('level', ['value' => $item['level']]);
        }
        $cognitive = $item['cognitive'] === '' ? null : $this->match($item['cognitive'], AssessmentQuestionService::COGNITIVE_LEVELS, 'cognitive');
        if ($item['cognitive'] !== '' && $cognitive === null) {
            $fail('cognitive', ['value' => $item['cognitive']]);
        }
        // Cách tính điểm: empty, or a file without the column, is all or nothing, as every question was before D9.
        $scoring = $item['scoring'] === '' ? Scoring::ALL_OR_NOTHING : $this->match($item['scoring'], $type->scoringMethods(), 'scoring');
        if ($scoring === null) {
            $fail('scoring', ['value' => $item['scoring']]);
        }

        // The answer columns as the type reads them, over a blank answer, in the shape the form sends.
        $answer = $type->importFields($item, $fail) + ['options' => [], 'accepted_answers' => [], 'true_false_answer' => null];

        // An empty Cách tính điểm takes the framework's default where the row fits it, as the form does: Thang THPT
        // for a Đúng / Sai of 4 statements in THPT.
        $default = Frameworks::defaultScoring($framework);
        if ($item['scoring'] === '' && $default !== null && in_array($default, $type->scoringMethods(), true)) {
            $options = $type->optionsFrom($answer);
            $base = ['prompt' => $item['prompt'], 'numeric_tolerance' => $answer['numeric_tolerance'] ?? null];
            if ($type->answerProblem($options, $base + ['scoring_method' => $default]) === $type->answerProblem($options, $base + ['scoring_method' => $scoring])) {
                $scoring = $default;
            }
        }

        // Publishing needs a complete answer; say so per row before anything is saved.
        $context = ['prompt' => $item['prompt'], 'content_format' => AssessmentMarkup::PLAIN, 'scoring_method' => $scoring,
            'numeric_tolerance' => $answer['numeric_tolerance'] ?? null];
        $options = $type->optionsFrom($answer);
        if (($problem = $type->draftProblem($options, $context)) !== null) {
            $fail('answer_invalid', ['reason' => __('lf.LF_assessment_question_error_publish_'.$problem)]);
        }
        if ($status === 'published' && $type->answerProblem($options, $context) !== null) {
            $fail('answer_missing', ['type' => __('lf.LF_assessment_question_type_'.$type->key())]);
        }

        // Cho nộp tệp (ADR-0027 D5): yes / no in either language; empty or a file without the column means no.
        $fileAnswer = $this->yesNo($item['file_answer']);
        if ($fileAnswer === null) {
            $fail('file_answer', ['value' => $item['file_answer']]);
        }

        $nullable = fn (string $value) => $value === '' ? null : $value;

        return [
            'question_type' => $type->key(),
            'category_id' => $categoryId,
            'skill_type' => $skill,
            'difficulty_level' => $level,
            'default_points' => number_format((float) $points, 2, '.', ''),
            'status' => $status,
            'prompt' => $item['prompt'],
            'explanation' => $nullable($item['explanation']),
            'reference_answer' => $nullable($item['reference_answer']),
            ...$answer,
            'cognitive_level' => $cognitive,
            'scoring_method' => $scoring,
            'passage_id' => null,
            'allow_file_answer' => $type->allowsFileAnswer() && $fileAnswer,
            // Excel stays plain text (ADR-0036 D7.7): a sign typed in a cell shows as typed.
            'content_format' => AssessmentMarkup::PLAIN,
        ];
    }

    private function yesNo(string $given): ?bool
    {
        $needle = mb_strtolower(trim($given));
        $words = fn (string $key, array $extra) => array_map('mb_strtolower', [...$extra, __($key, [], 'vi'), __($key, [], 'en')]);

        return match (true) {
            in_array($needle, $words('lf.LF_assessment_question_import_no', ['', 'no', 'false', '0', 'không', 'khong', 'k']), true) => false,
            in_array($needle, $words('lf.LF_assessment_question_import_yes', ['yes', 'true', '1', 'có', 'co', 'x', 'c']), true) => true,
            default => null,
        };
    }

    /**
     * A value given as its code (single_choice) or its label in Vietnamese or English, any case.
     *
     * @param  list<string>  $values
     */
    private function match(string $given, array $values, string $group): ?string
    {
        $needle = mb_strtolower(trim($given));
        if ($needle === '') {
            return null;
        }
        foreach ($values as $value) {
            $names = [$value, __('lf.LF_assessment_question_'.$group.'_'.$value, [], 'vi'), __('lf.LF_assessment_question_'.$group.'_'.$value, [], 'en')];
            foreach ($names as $name) {
                if (mb_strtolower($name) === $needle) {
                    return $value;
                }
            }
        }

        return null;
    }

    /** @return list<list<string>> */
    private function readCsv(string $path): array
    {
        $content = (string) file_get_contents($path);
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
        if (! mb_check_encoding($content, 'UTF-8')) {
            throw ValidationException::withMessages(['file' => __('lf.LF_assessment_question_import_error_encoding')]);
        }
        // Excel in Vietnamese locales saves CSV with ";".
        $firstLine = strtok($content, "\n") ?: '';
        $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';

        $handle = fopen('php://memory', 'r+');
        fwrite($handle, $content);
        rewind($handle);
        $rows = [];
        while (($row = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
            $rows[] = array_map(fn ($value) => (string) $value, $row);
            if (count($rows) > self::MAX_ROWS + 50) {
                break;
            }
        }
        fclose($handle);

        return $rows;
    }
}
