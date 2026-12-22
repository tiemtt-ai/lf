<?php

namespace App\Services\Assessment;

use App\Models\User;
use App\Services\Assessment\QuestionTypes\QuestionType;
use App\Services\Assessment\QuestionTypes\QuestionTypes;
use App\Services\Assessment\QuestionTypes\Scoring;
use App\Services\Assessment\QuestionTypes\ShortAnswer;
use App\Services\MediaService;
use App\Support\SimpleXlsx;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;
use ZipArchive;

/**
 * Nhập câu hỏi từ Excel (.xlsx) hoặc CSV: one question per row, fixed columns (see COLUMNS / the template). The whole
 * file is checked first and saved in one transaction, so a file with any bad row saves nothing. Every row goes
 * through AssessmentQuestionService::save, so the same answer and publish rules as the form apply.
 *
 * Plain text only (Owner 2026-11-06, kept by ADR-0036 D7.7): rows save as `plain`. Export writes the stored text, so a
 * question written with marks shows them in its cells.
 *
 * Amendment 1.23 (D7.12): every type, Ngữ liệu rows (Dạng = Ngữ liệu, the Ngữ liệu column is the title; a question with
 * that title in the column is its child), and the Ảnh / Âm thanh / Video columns naming files of an uploaded .zip.
 * Rows save in one transaction; their files go to the Media library afterwards, as from the form.
 *
 * ADR-0036 D8–D9: Mức độ nhận thức and Cách tính điểm are the last columns, so files made before them still read
 * (missing = none, and all or nothing). Đáp án số is a type of its own in the file. What a cell cannot hold (a choice
 * picture, more than six choices, `=` in a left-hand item) stays in the form: export leaves it out.
 *
 * The template and the export have every column (ADR-0036 Amendment 1.16: no Bộ khung). A file whose header row is
 * made of our column names (either locale) is read by those names, so a file with fewer columns reads too; any other
 * header is read by position, as files were before.
 */
final class AssessmentQuestionImportService
{
    /** Xuất Excel: at most this many rows in a file (Câu hỏi and Ngữ liệu lists). */
    public const EXPORT_MAX_ROWS = 5000;

    private const EXPORT_QUESTION_COLUMNS = ['q.id', 'q.question_type', 'q.skill_type', 'q.difficulty_level', 'q.cognitive_level', 'q.scoring_method',
        'q.numeric_tolerance', 'q.default_points', 'q.allow_file_answer', 'q.passage_id', 'q.passage_sort_order', 'c.prompt', 'c.explanation', 'c.reference_answer'];

    public const MAX_ROWS = 500;

    /** Column keys in file order. */
    public const COLUMNS = [
        'type', 'prompt', 'option_a', 'option_b', 'option_c', 'option_d', 'option_e', 'option_f',
        'answer', 'points', 'skill', 'level', 'explanation', 'reference_answer', 'file_answer', 'cognitive', 'scoring',
        'passage', 'images', 'audio', 'video',
    ];

    /** The Dạng câu of a Ngữ liệu row (LF_assessment_question_import_type_passage). */
    private const PASSAGE_TYPE = 'passage';

    /** A .zip holds at most this many files, and this much once unpacked. */
    public const MAX_ZIP_FILES = 1000;

    private const MAX_UNZIPPED_BYTES = 3 * 1024 * 1024 * 1024;

    /** The .xlsx / .csv itself, alone or inside a .zip: at most 5 MB. */
    public const MAX_SHEET_KB = 5120;

    /** Unpacked .zip folders left behind (a fatal error skips the clean-up) go after this many minutes. */
    public const TEMP_TTL_MINUTES = 60;

    /** The extensions each media column takes, as the form's upload fields (MediaService checks the content too). */
    private const MEDIA_EXTENSIONS = [
        'image' => ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg'],
        'audio' => ['mp3', 'wav', 'ogg', 'webm', 'm4a', 'aac'],
        'video' => ['mp4', 'webm', 'mov'],
    ];

    /** The file's name for Đáp án ngắn kiểu số (LF_assessment_question_type_short_answer_number). */
    private const NUMBER_TYPE = 'short_answer_number';

    private const OPTION_LETTERS = QuestionType::OPTION_LETTERS;

    public function __construct(
        private readonly AssessmentQuestionService $questions,
        private readonly AssessmentPassageService $passages,
        private readonly AssessmentPromptMediaService $promptMedia,
        private readonly MediaService $media,
    ) {}

    /**
     * Header + sample rows for the template file, in the current locale.
     *
     * @return list<list<string>>
     */
    public function templateRows(): array
    {
        $columns = self::COLUMNS;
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
            // Amendment 1.23 (D7.12): Sắp xếp and Nối cặp one item per line; a Ngữ liệu row, then its questions.
            [$label('type', 'ordering'), 'Sắp xếp thành câu đúng.', '', '', '', '', '', '', "저는\n학생\n입니다", '1', '', '', '', '', '', '', $label('scoring', 'per_part')],
            [$label('type', 'matching'), 'Nối từ với nghĩa.', '', '', '', '', '', '', "사과 = quả táo\n물 = nước\n= bánh mì", '2', '', '', '', '', '', '', $label('scoring', 'per_part')],
            [__('lf.LF_assessment_question_import_type_passage'), '민수 씨, 이번 토요일은 제 생일입니다. 저녁 6시에 우리 집에서 파티를 합니다.', '', '', '', '', '', '', '', '', $label('skill', 'reading'), $label('level', 'easy'), '', '', '', '', '', 'Thư mời sinh nhật'],
            [$label('type', 'single_choice'), '파티는 언제 합니까?', '금요일', '토요일', '일요일', '', '', '', 'B', '1', $label('skill', 'reading'), '', '', '', '', '', '', 'Thư mời sinh nhật'],
            [$label('type', 'true_false'), '파티는 학교에서 합니다.', '', '', '', '', '', '', __('lf.LF_assessment_question_false'), '1', $label('skill', 'reading'), '', '', '', '', '', '', 'Thư mời sinh nhật'],
        ];
        $width = count(self::COLUMNS);

        return [$this->header($columns), ...array_map(fn (array $row) => $this->project(array_combine(self::COLUMNS, array_pad($row, $width, '')), $columns), $samples)];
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
     * again. Only questions the user may see; filters as on the Câu hỏi list. A child question follows its Ngữ liệu row,
     * with the other children in the file; the Ảnh / Âm thanh / Video cells name the files.
     *
     * @param  array{keyword: string, category_id: int|null, question_type: string|null, status: string|null, cognitive_level?: string|null, variants?: string|null}  $filters
     * @return list<list<string>>
     */
    public function exportRows(int $customerId, User $user, array $filters): array
    {
        $questions = $this->exportQuestions($customerId, $user)
            ->when($filters['keyword'] !== '', fn ($query) => $query->where('c.prompt', 'like', '%'.$filters['keyword'].'%'))
            ->when($filters['category_id'], fn ($query, $id) => $query->where('q.category_id', $id))
            ->when($filters['question_type'], fn ($query, $type) => $query->where('q.question_type', $type))
            ->when($filters['status'], fn ($query, $status) => $query->where('q.status', $status))
            ->when($filters['cognitive_level'] ?? null, fn ($query, $level) => $query->where('q.cognitive_level', $level))
            ->when($filters['variants'] ?? null, fn ($query, $variants) => AssessmentQuestionService::whereVariants($query, $customerId, $variants))
            // Xuất only what the user may change (ADR-0040 D3.3), of the Nguồn the list shows.
            ->tap(fn ($query) => $this->questions->whereSource($query, $customerId, $filters['source'] ?? null, $user))
            // Đang soạn cho (ADR-0036 D6.1): the file holds what the list shows.
            ->orderBy('q.id')
            ->limit(self::EXPORT_MAX_ROWS)
            ->get(self::EXPORT_QUESTION_COLUMNS);
        $passages = DB::table(AssessmentPassageService::TABLE)->where('customer_id', $customerId)
            ->whereIn('id', $questions->pluck('passage_id')->filter()->unique())
            ->get(['id', 'title', 'content', 'skill_type', 'difficulty_level'])->keyBy('id');

        return $this->exportFile($customerId, $questions, $passages, null);
    }

    /**
     * Xuất Excel of the Ngữ liệu list: each passage given (in that order) as a Ngữ liệu row with its questions right under it,
     * in the import columns, so the file can be edited and imported again. The caller passes passages the user may change;
     * their child questions are the ones the user may change too (a teacher's own passage: all of them). A passage
     * without questions is a Ngữ liệu row alone. At most EXPORT_MAX_ROWS rows: a passage whose rows would pass it is left out.
     *
     * @param  list<int>  $passageIds
     * @return list<list<string>>
     */
    public function exportPassageRows(int $customerId, User $user, array $passageIds): array
    {
        $passages = DB::table(AssessmentPassageService::TABLE)->where('customer_id', $customerId)
            ->whereIn('id', $passageIds)
            ->get(['id', 'title', 'content', 'skill_type', 'difficulty_level'])->keyBy('id');
        $questions = $this->exportQuestions($customerId, $user)
            ->whereIn('q.passage_id', $passages->keys())
            ->orderBy('q.passage_sort_order')->orderBy('q.id')
            ->get(self::EXPORT_QUESTION_COLUMNS);

        return $this->exportFile($customerId, $questions, $passages, array_values(array_filter($passageIds, fn (int $id) => $passages->has($id))));
    }

    /** Questions the user may change (ADR-0040 D3.3), with their content in the current locale, aliased `q` and `c`. */
    private function exportQuestions(int $customerId, User $user): Builder
    {
        $locale = $this->questions->locale();

        // Câu tương đương (ADR-0042, Ngoài phạm vi): Excel does not carry groups yet, so equivalents stay out of the file.
        return $this->questions->scoped($customerId, $user, 'q')->whereNull('q.variant_of_id')
            ->leftJoin('core_assessment_question_contents as c', function ($join) use ($locale): void {
                $join->on('c.question_id', '=', 'q.id')->on('c.customer_id', '=', 'q.customer_id')->where('c.locale', '=', $locale);
            });
    }

    /**
     * The rows of an export file. `$passageOrder` null: in the order of the questions, a passage written before its first
     * child (Câu hỏi list). A list of ids: every passage in that order, each followed by its children (Ngữ liệu list).
     *
     * @param  list<int>|null  $passageOrder
     * @return list<list<string>>
     */
    private function exportFile(int $customerId, Collection $questions, Collection $passages, ?array $passageOrder): array
    {
        $options = DB::table('core_assessment_question_options')->where('customer_id', $customerId)
            ->whereIn('question_id', $questions->pluck('id'))->orderBy('sort_order')->get()->groupBy('question_id');
        $label = fn (string $group, ?string $value) => $value === null || $value === '' ? '' : __('lf.LF_assessment_question_'.$group.'_'.$value);
        $points = fn ($value) => rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');

        // Ảnh / Âm thanh / Video stay empty (2026-12-11 / 2026-12-14): with Xuất kèm tệp gone no .zip comes with the file,
        // and file names without a .zip refuse the whole import, so naming them would stop the file from importing again.

        // Two passages with one title would join in the file: the later ones get (2), (3).
        $titles = [];
        $seen = [];
        foreach ($passages as $id => $passage) {
            $title = trim((string) $passage->title);
            $n = $seen[mb_strtolower($title)] = ($seen[mb_strtolower($title)] ?? 0) + 1;
            $titles[$id] = $n === 1 ? $title : $title.' ('.$n.')';
        }

        $rows = [];
        $questionRow = function (object $question) use ($options, $label, $points, $titles): ?array {
            $type = QuestionTypes::get($question->question_type);
            $cells = $type->exportCells($options->get($question->id, collect())->values(), $question);
            if ($cells === null) {
                return null; // Trắc nghiệm past A–F or with a choice picture, `=` in a left-hand item: written only in the form.
            }
            $choices = array_replace(array_fill(0, count(self::OPTION_LETTERS), ''), $cells['choices']);

            return array_combine(self::COLUMNS, [
                $label('type', ($cells['kind'] ?? null) === ShortAnswer::KIND_NUMBER ? self::NUMBER_TYPE : $question->question_type),
                (string) $question->prompt, ...$choices, $cells['answer'],
                $points($question->default_points), $label('skill', $question->skill_type), $label('level', $question->difficulty_level),
                (string) $question->explanation, (string) $question->reference_answer,
                $type->allowsFileAnswer() ? __($question->allow_file_answer ? 'lf.LF_assessment_question_import_yes' : 'lf.LF_assessment_question_import_no') : '',
                $label('cognitive', $question->cognitive_level),
                count($type->scoringMethods()) > 1 ? $label('scoring', $question->scoring_method ?? Scoring::ALL_OR_NOTHING) : '',
                $question->passage_id === null ? '' : ($titles[(int) $question->passage_id] ?? ''),
                '', '', '',
            ]);
        };

        $children = $questions->whereNotNull('passage_id')->sortBy('passage_sort_order')->groupBy('passage_id');
        $passageRows = function (int $passageId) use ($passages, $label, $titles, $children, $questionRow): array {
            $passage = $passages[$passageId];
            $block = [array_replace(array_fill_keys(self::COLUMNS, ''), [
                'type' => __('lf.LF_assessment_question_import_type_passage'),
                'prompt' => (string) $passage->content,
                'skill' => $label('skill', $passage->skill_type),
                'level' => $label('level', $passage->difficulty_level),
                'passage' => $titles[$passageId],
            ])];
            foreach ($children[$passageId] ?? [] as $child) {
                if (($row = $questionRow($child)) !== null) {
                    $block[] = $row;
                }
            }

            return $block;
        };

        if ($passageOrder !== null) {
            foreach ($passageOrder as $passageId) {
                $block = $passageRows($passageId);
                if (count($rows) + count($block) > self::EXPORT_MAX_ROWS) {
                    break;
                }
                array_push($rows, ...$block);
            }
        } else {
            $written = [];
            foreach ($questions as $question) {
                if ($question->passage_id === null) {
                    if (($row = $questionRow($question)) !== null) {
                        $rows[] = $row;
                    }

                    continue;
                }
                $passageId = (int) $question->passage_id;
                if (isset($written[$passageId]) || ! $passages->has($passageId)) {
                    continue;
                }
                $written[$passageId] = true;
                array_push($rows, ...$passageRows($passageId));
            }
        }

        $columns = self::COLUMNS;

        return [$this->header($columns), ...array_map(fn (array $row) => $this->project($row, $columns), $rows)];
    }

    /**
     * Opens the upload: an .xlsx / .csv, or a .zip holding exactly one of them and the media files its rows name
     * (Amendment 1.23, D7.12). Throws a validation error on the `file` field when it cannot be read. close() removes
     * what a .zip was unpacked into.
     *
     * @return array{rows: list<list<string>>, files: array<string, string>|null, dir: string|null} files: path in the
     *                                                                                              .zip => unpacked path
     */
    public function open(UploadedFile $file): array
    {
        $extension = strtolower($file->getClientOriginalExtension());
        if ($extension !== 'zip') {
            return ['rows' => $this->readSheet((string) $file->getRealPath(), $extension), 'files' => null, 'dir' => null];
        }

        $dir = storage_path('app/tmp/assessment-import-'.Str::uuid()->toString());
        try {
            $files = $this->unzip((string) $file->getRealPath(), $dir);
            $sheets = array_filter(array_keys($files), fn (string $name) => in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), ['xlsx', 'csv'], true));
            if (count($sheets) !== 1) {
                throw ValidationException::withMessages(['file' => __('lf.LF_assessment_question_import_error_zip_sheet')]);
            }
            $sheet = reset($sheets);
            if (filesize($files[$sheet]) > self::MAX_SHEET_KB * 1024) {
                throw ValidationException::withMessages(['file' => __('lf.LF_assessment_question_import_error_sheet_too_big', ['max' => intdiv(self::MAX_SHEET_KB, 1024)])]);
            }
            $rows = $this->readSheet($files[$sheet], strtolower(pathinfo($sheet, PATHINFO_EXTENSION)));
            unset($files[$sheet]);

            return ['rows' => $rows, 'files' => $files, 'dir' => $dir];
        } catch (Throwable $exception) {
            File::deleteDirectory($dir);

            throw $exception;
        }
    }

    /**
     * Deletes unpacked .zip folders older than TEMP_TTL_MINUTES (`assessment:prune-import-temp`). Returns how many.
     */
    public function pruneTemp(): int
    {
        $deleted = 0;
        foreach (File::glob(storage_path('app/tmp/assessment-import-*'), GLOB_ONLYDIR) as $dir) {
            if (filemtime($dir) < time() - self::TEMP_TTL_MINUTES * 60 && File::deleteDirectory($dir)) {
                $deleted++;
            }
        }

        return $deleted;
    }

    /** @param  array{dir: string|null}  $upload */
    public function close(array $upload): void
    {
        if ($upload['dir'] !== null) {
            File::deleteDirectory($upload['dir']);
        }
    }

    /**
     * The rows of an .xlsx or a UTF-8 .csv upload (no .zip), read the way this import reads them: the Tiêu chí chấm
     * import uses it too. Errors are on the `file` field.
     *
     * @return list<list<string>>
     */
    public function sheet(UploadedFile $file, int $maxRows): array
    {
        return $this->readSheet((string) $file->getRealPath(), strtolower($file->getClientOriginalExtension()), $maxRows);
    }

    /** @return list<list<string>> */
    private function readSheet(string $path, string $extension, int $maxRows = self::MAX_ROWS): array
    {
        try {
            return $extension === 'csv' ? $this->readCsv($path, $maxRows) : SimpleXlsx::read($path, $maxRows + 50);
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable) {
            throw ValidationException::withMessages(['file' => __('lf.LF_assessment_question_import_error_unreadable')]);
        }
    }

    /**
     * Unpacks the files of a .zip, each into a folder of its own so names never collide; folders, hidden files and
     * the __MACOSX folder are left out, a name climbing out of the folder is refused.
     *
     * @return array<string, string> path in the .zip => unpacked path
     */
    private function unzip(string $path, string $dir): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw ValidationException::withMessages(['file' => __('lf.LF_assessment_question_import_error_unreadable')]);
        }
        try {
            $entries = [];
            $bytes = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                $name = str_replace('\\', '/', (string) ($stat['name'] ?? ''));
                $name = (string) preg_replace('#^(\./)+#', '', $name);
                $base = basename($name);
                if ($name === '' || str_ends_with($name, '/') || str_starts_with($name, '__MACOSX/') || str_starts_with($base, '.')) {
                    continue;
                }
                if (str_starts_with($name, '/') || in_array('..', explode('/', $name), true)) {
                    throw ValidationException::withMessages(['file' => __('lf.LF_assessment_question_import_error_unreadable')]);
                }
                $bytes += (int) ($stat['size'] ?? 0);
                $entries[$i] = $name;
            }
            if (count($entries) > self::MAX_ZIP_FILES + 1 || $bytes > self::MAX_UNZIPPED_BYTES) {
                throw ValidationException::withMessages(['file' => __('lf.LF_assessment_question_import_error_zip_too_big', ['count' => self::MAX_ZIP_FILES])]);
            }

            $files = [];
            foreach ($entries as $i => $name) {
                $target = $dir.'/'.$i.'/'.basename($name);
                File::ensureDirectoryExists(dirname($target));
                // By index: `$name` is tidied (`./`, `\`), and libzip looks names up exactly.
                $in = $zip->getStreamIndex($i);
                $out = $in === false ? false : fopen($target, 'wb');
                if ($in === false || $out === false) {
                    throw ValidationException::withMessages(['file' => __('lf.LF_assessment_question_import_error_unreadable')]);
                }
                // The sizes summed above are what the .zip claims; copy at most that much, so a lying entry cannot fill the disk.
                $declared = (int) ($zip->statIndex($i)['size'] ?? 0);
                $copied = stream_copy_to_stream($in, $out, $declared + 1);
                $over = $copied === false || $copied > $declared;
                fclose($in);
                fclose($out);
                if ($over) {
                    throw ValidationException::withMessages(['file' => __('lf.LF_assessment_question_import_error_zip_too_big', ['count' => self::MAX_ZIP_FILES])]);
                }
                $files[$name] = $target;
            }

            return $files;
        } finally {
            $zip->close();
        }
    }

    /**
     * Validates every row and saves all of them, or none; then stores the files the rows name. Returns what was
     * created and the files Media still refused (their rows are saved without them).
     *
     * @param  array{rows: list<list<string>>, files: array<string, string>|null}  $upload  from open()
     * @return array{questions: int, passages: int, failed: list<string>}
     */
    public function import(int $customerId, User $user, array $upload, ?int $categoryId, string $status): array
    {
        $rows = $upload['rows'];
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
        // File names without the files: the whole upload is refused, before any row is read.
        $files = $upload['files'];
        if ($files === null) {
            $named = collect($items)->filter(fn (array $item) => $item['images'] !== '' || $item['audio'] !== '' || $item['video'] !== '')->count();
            if ($named > 0) {
                throw ValidationException::withMessages(['file' => __('lf.LF_assessment_question_import_error_media_without_zip', ['count' => $named])]);
            }
            $files = [];
        }

        $errors = [];
        $data = [];
        $titles = [];
        $used = [];
        foreach ($items as $line => $item) {
            try {
                $isPassage = $this->isPassageRow($item['type']);
                // Ngữ liệu (D7.12.2): a title the file has not given above, or gives twice, names no passage.
                $title = $item['passage'];
                if ($isPassage) {
                    $key = mb_strtolower($title);
                    $earlier = $titles[$key] ?? null;
                    $titles[$key] ??= $line;
                    if ($title !== '' && $earlier !== null) {
                        $this->fail('passage_repeat', ['title' => $title, 'row' => $earlier]);
                    }
                } elseif ($title !== '' && ! isset($titles[mb_strtolower($title)])) {
                    $this->fail('passage_missing', ['title' => $title]);
                }
                $media = $this->mediaOf($item, $files, $isPassage, $used);
                $data[$line] = [
                    'passage' => $isPassage,
                    'title' => mb_strtolower($title),
                    'values' => $isPassage ? $this->passageData($item, $categoryId, $status, $media) : $this->rowData($item, $categoryId, $status),
                    'media' => $media,
                    'name' => $isPassage ? $title : AssessmentMarkup::excerpt($item['prompt'], AssessmentMarkup::PLAIN, false, 120),
                ];
            } catch (ValidationException $exception) {
                $errors[$line] = collect($exception->errors())->flatten()->first();
            }
        }

        // A file of the .zip no row names is most likely a misspelt name (D7.12.3).
        $unused = array_diff(array_keys($files), array_keys($used));
        if ($errors === [] && $unused !== []) {
            throw ValidationException::withMessages(['file' => __('lf.LF_assessment_question_import_error_zip_unused',
                ['names' => implode(', ', array_slice($unused, 0, 5)).(count($unused) > 5 ? ', …' : '')])]);
        }

        $owners = [];
        if ($errors === []) {
            // Saving checks what only the database knows (category, publish rules); a failure there names its row too.
            try {
                DB::transaction(function () use ($customerId, $user, $data, &$errors, &$owners): void {
                    $passageIds = [];
                    foreach ($data as $line => $row) {
                        try {
                            if ($row['passage']) {
                                $id = $this->passages->save($customerId, $user, null, $row['values']);
                                $passageIds[$row['title']] = $id;
                            } else {
                                $id = $this->questions->save($customerId, $user, null,
                                    ['passage_id' => $row['title'] === '' ? null : $passageIds[$row['title']]] + $row['values']);
                            }
                            $owners[] = ['kind' => $row['passage'] ? 'passage' : 'question', 'id' => $id, 'media' => $row['media'], 'name' => $row['name']];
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

        // Files go to the Media library once the rows are saved, as from the form: storage cannot be rolled back.
        $failed = [];
        foreach ($owners as $owner) {
            foreach ($owner['media'] as $slot => [$name, $path]) {
                try {
                    $this->promptMedia->sync($owner['kind'], $customerId, (int) $user->id, $owner['id'],
                        [$slot => new UploadedFile($path, basename($path), null, null, true)], [], $owner['name']);
                } catch (Throwable) {
                    $failed[] = $name;
                }
            }
        }

        return [
            'questions' => collect($owners)->where('kind', 'question')->count(),
            'passages' => collect($owners)->where('kind', 'passage')->count(),
            'failed' => $failed,
        ];
    }

    private function isPassageRow(string $type): bool
    {
        $needle = mb_strtolower(trim($type));

        return in_array($needle, array_map('mb_strtolower', [self::PASSAGE_TYPE,
            __('lf.LF_assessment_question_import_type_passage', [], 'vi'), __('lf.LF_assessment_question_import_type_passage', [], 'en')]), true);
    }

    private function fail(string $key, array $replace = []): never
    {
        throw ValidationException::withMessages(['row' => __('lf.LF_assessment_question_import_error_'.$key, $replace)]);
    }

    /** @return list<string> the names of a media cell: `;` or a new line between them */
    private function names(string $cell): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/[;\r\n]+/u', $cell) ?: []), fn (string $name) => $name !== ''));
    }

    /**
     * The files a row names, checked as the form's upload would be: slot => [name, unpacked path]. Marks each file
     * found in `$used`.
     *
     * @param  array<string, string>  $files
     * @param  array<string, true>  $used
     * @return array<string, array{0: string, 1: string}>
     */
    private function mediaOf(array $item, array $files, bool $isPassage, array &$used): array
    {
        $images = $this->names($item['images']);
        $audio = $this->names($item['audio']);
        $video = $this->names($item['video']);
        if (count($images) > AssessmentPromptMediaService::QUESTION_IMAGES) {
            $this->fail('media_too_many', ['max' => AssessmentPromptMediaService::QUESTION_IMAGES]);
        }
        foreach (['audio' => $audio, 'video' => $video] as $column => $names) {
            if (count($names) > 1) {
                $this->fail('media_one', ['column' => __('lf.LF_assessment_question_import_col_'.$column)]);
            }
        }
        if ($video !== [] && ! $isPassage) {
            $this->fail('media_video_row');
        }

        $kind = $isPassage ? 'passage' : 'question';
        $slots = AssessmentPromptMediaService::roles($kind);
        $imageSlots = array_values(array_filter($slots, fn (string $slot) => AssessmentPromptMediaService::fileType($kind, $slot) === 'image'));
        $wanted = [];
        foreach ($images as $i => $name) {
            $wanted[$imageSlots[$i]] = [$name, 'image'];
        }
        if ($audio !== []) {
            $wanted['prompt_audio'] = [$audio[0], 'audio'];
        }
        if ($video !== []) {
            $wanted['prompt_video'] = [$video[0], 'video'];
        }

        $media = [];
        foreach ($wanted as $slot => [$name, $fileType]) {
            $found = $this->findFile($name, $files);
            if (! in_array(strtolower(pathinfo($found, PATHINFO_EXTENSION)), self::MEDIA_EXTENSIONS[$fileType], true)) {
                $this->fail('media_kind', ['name' => $name, 'kind' => __('lf.LF_assessment_question_import_media_'.$fileType)]);
            }
            try {
                $this->media->assertAcceptable(new UploadedFile($files[$found], basename($found), null, null, true), $fileType);
            } catch (ValidationException $exception) {
                $this->fail('media_rejected', ['name' => $name, 'message' => collect($exception->errors())->flatten()->first()]);
            }
            $used[$found] = true;
            $media[$slot] = [$name, $files[$found]];
        }

        return $media;
    }

    /**
     * A name of a cell as a path in the .zip, or as a file name (any case) when only one file has it.
     *
     * @param  array<string, string>  $files
     */
    private function findFile(string $name, array $files): string
    {
        $path = (string) preg_replace('#^(\./)+#', '', str_replace('\\', '/', $name));
        if (isset($files[$path])) {
            return $path;
        }
        $matches = array_values(array_filter(array_keys($files), fn (string $file) => mb_strtolower(basename($file)) === mb_strtolower(basename($path))));
        if (count($matches) > 1) {
            $this->fail('media_ambiguous', ['name' => $name]);
        }
        if ($matches === []) {
            $this->fail('media_missing', ['name' => $name]);
        }

        return $matches[0];
    }

    /**
     * A Ngữ liệu row in the shape AssessmentPassageService::save takes: the title from the Ngữ liệu column, the
     * content from Đề bài; category and status from the import box.
     *
     * @param  array<string, mixed>  $media
     * @return array<string, mixed>
     */
    private function passageData(array $item, ?int $categoryId, string $status, array $media): array
    {
        if ($item['passage'] === '') {
            $this->fail('passage_title');
        }
        if (mb_strlen($item['passage']) > 255 || mb_strlen($item['prompt']) > 50000) {
            $this->fail('too_long');
        }
        if ($item['prompt'] === '' && $media === []) {
            $this->fail('passage_empty');
        }
        $skill = $item['skill'] === '' ? null : $this->match($item['skill'], AssessmentQuestionService::SKILLS, 'skill');
        if ($item['skill'] !== '' && $skill === null) {
            $this->fail('skill', ['value' => $item['skill']]);
        }
        $level = $item['level'] === '' ? null : $this->match($item['level'], AssessmentQuestionService::LEVELS, 'level');
        if ($item['level'] !== '' && $level === null) {
            $this->fail('level', ['value' => $item['level']]);
        }

        return [
            'title' => $item['passage'],
            'content' => $item['prompt'] === '' ? null : $item['prompt'],
            'content_format' => AssessmentMarkup::PLAIN,
            'category_id' => $categoryId,
            'skill_type' => $skill,
            'difficulty_level' => $level,
            'status' => $status,
        ];
    }

    /**
     * The column key of each header cell, when every named cell is one of ours (either locale, any case, without the
     * "(…)" hint) and Dạng câu and Đề bài are among them: the template and the export. Any other header is
     * read by position, as every file was before D6.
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
    private function rowData(array $item, ?int $categoryId, string $status): array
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

    /** Names a value had before, still read from older files: Lũy tiến was Thang THPT (rà UI 2026-12-03). */
    private const FORMER_NAMES = ['scoring' => [Scoring::THPT_TRUE_FALSE => ['Thang THPT', 'THPT scale']]];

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
            $names = [$value, __('lf.LF_assessment_question_'.$group.'_'.$value, [], 'vi'), __('lf.LF_assessment_question_'.$group.'_'.$value, [], 'en'),
                ...(self::FORMER_NAMES[$group][$value] ?? [])];
            foreach ($names as $name) {
                if (mb_strtolower($name) === $needle) {
                    return $value;
                }
            }
        }

        return null;
    }

    /** @return list<list<string>> */
    private function readCsv(string $path, int $maxRows): array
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
        $filled = 0;
        while (($row = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
            $rows[] = $row = array_map(fn ($value) => (string) $value, $row);
            // Blank lines stay (row numbers in errors) but only lines with a value count towards the cap.
            if (array_filter($row, fn (string $value) => trim($value) !== '') !== [] && ++$filled > $maxRows + 50) {
                break;
            }
        }
        fclose($handle);

        return $rows;
    }
}
