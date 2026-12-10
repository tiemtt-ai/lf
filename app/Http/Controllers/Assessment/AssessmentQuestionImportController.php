<?php

namespace App\Http\Controllers\Assessment;

use App\Http\Controllers\Controller;
use App\Services\Assessment\AssessmentCategoryService;
use App\Services\Assessment\AssessmentQuestionImportService;
use App\Services\Assessment\AssessmentQuestionService;
use App\Services\Assessment\QuestionTypes\QuestionTypes;
use App\Support\SimpleXlsx;
use App\Support\TenantContext;
use App\Support\UploadLimit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

/**
 * Nhập / Xuất Excel on the Câu hỏi page, for admins and teachers. Imported questions belong to the person
 * who imports them, exactly as if they had been typed into the form.
 */
final class AssessmentQuestionImportController extends Controller
{
    /** Xuất kèm tệp reads at most this much media into one .zip. */
    private const MAX_EXPORT_BYTES = 1024 * 1024 * 1024;

    public function __construct(
        private readonly AssessmentQuestionImportService $import,
        private readonly AssessmentCategoryService $categories,
    ) {}

    public function create(Request $request): View
    {
        abort_unless($request->ajax(), 404);

        $customerId = $this->customerId();

        return view('assessments.questions.import-dialog', [
            'categories' => $this->categories->options($customerId),
            'routePrefix' => $this->routePrefix($request),
            'maxRows' => AssessmentQuestionImportService::MAX_ROWS,
            'maxZipMb' => intdiv(UploadLimit::effectiveKilobytes(), 1024),
        ]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        // A .zip carries the media files too (ADR-0036 Amendment 1.23, D7.12): it may be as large as an upload.
        $zip = strtolower((string) $request->file('file')?->getClientOriginalExtension()) === 'zip';
        $validated = $request->validate([
            'file' => ['required', 'file', 'max:'.($zip ? UploadLimit::effectiveKilobytes() : 5120), 'extensions:xlsx,csv,zip'],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'status' => ['required', 'string', Rule::in(['draft', 'published'])],
        ]);

        $upload = $this->import->open($request->file('file'));
        try {
            $result = $this->import->import(
                $this->customerId(),
                $request->user(),
                $upload,
                isset($validated['category_id']) ? (int) $validated['category_id'] : null,
                $validated['status'],
            );
        } finally {
            $this->import->close($upload);
        }
        $message = trans_choice('lf.LF_assessment_question_import_done', $result['questions'], ['count' => $result['questions']]);
        if ($result['passages'] > 0) {
            $message .= ' '.trans_choice('lf.LF_assessment_question_import_done_passages', $result['passages'], ['count' => $result['passages']]);
        }
        if ($result['failed'] !== []) {
            $message .= ' '.__('lf.LF_assessment_question_import_media_failed', ['count' => count($result['failed']), 'names' => implode(', ', array_slice($result['failed'], 0, 5))]);
        }

        return $request->expectsJson()
            ? response()->json(['message' => $message], 201)
            : redirect()->route($this->routePrefix($request).'.index')->with('success', $message);
    }

    /** Tệp mẫu: every column, with sample rows. */
    public function template(): Response
    {
        return $this->xlsx($this->import->templateRows(), __('lf.LF_assessment_question_import_template_file'));
    }

    /**
     * Xuất Excel: the questions of the current list filters, in the import columns. `files=1` is Xuất kèm tệp: a .zip of
     * the sheet and the media files its rows name (Amendment 1.23, D7.12).
     */
    public function export(Request $request): Response|BinaryFileResponse|RedirectResponse
    {
        $validated = $request->validate([
            'keyword' => ['nullable', 'string', 'max:255'],
            'category_id' => ['nullable', 'integer'],
            'question_type' => ['nullable', 'string'],
            'cognitive_level' => ['nullable', 'string'],
            'status' => ['nullable', 'string'],
            'source' => ['nullable', 'string'],
            'files' => ['nullable', 'boolean'],
        ]);
        $export = $this->import->exportData($this->customerId(), $request->user(), [
            'keyword' => trim($validated['keyword'] ?? ''),
            'category_id' => isset($validated['category_id']) ? (int) $validated['category_id'] : null,
            'question_type' => QuestionTypes::exists($validated['question_type'] ?? null) ? $validated['question_type'] : null,
            'status' => in_array($validated['status'] ?? null, AssessmentQuestionService::STATUSES, true) ? $validated['status'] : null,
            'cognitive_level' => in_array($validated['cognitive_level'] ?? null, AssessmentQuestionService::COGNITIVE_LEVELS, true) ? $validated['cognitive_level'] : null,
            'source' => in_array($validated['source'] ?? null, AssessmentQuestionService::SOURCES, true) ? $validated['source'] : null,
        ]);
        $filename = __('lf.LF_assessment_question_export_file').'-'.now()->format('Ymd-His');
        if (! $request->boolean('files')) {
            return $this->xlsx($export['rows'], $filename);
        }

        // The files are read from storage into the .zip; a very large set is better exported in parts.
        if (collect($export['media'])->sum('file_size_bytes') > self::MAX_EXPORT_BYTES) {
            return back()->with('error', __('lf.LF_assessment_question_export_too_big', ['size' => intdiv(self::MAX_EXPORT_BYTES, 1024 * 1024)]));
        }
        $dir = storage_path('app/tmp/assessment-export-'.Str::uuid()->toString());
        File::ensureDirectoryExists($dir);
        $path = $dir.'/'.$filename.'.zip';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE);
        $zip->addFromString($filename.'.xlsx', SimpleXlsx::write($export['rows'], __('lf.LF_navigation_menu_assessment_questions')));
        foreach ($export['media'] as $name => $media) {
            $stream = Storage::disk($media->storage_disk)->readStream($media->storage_key);
            if ($stream === null || $stream === false) {
                continue;
            }
            $copy = fopen($dir.'/'.$name, 'wb');
            stream_copy_to_stream($stream, $copy);
            fclose($stream);
            fclose($copy);
            $zip->addFile($dir.'/'.$name, $name);
        }
        $zip->close();
        foreach (array_keys($export['media']) as $name) {
            @unlink($dir.'/'.$name);
        }
        register_shutdown_function(fn () => File::deleteDirectory($dir));

        return response()->download($path, $filename.'.zip', ['Content-Type' => 'application/zip', 'Cache-Control' => 'no-store'])->deleteFileAfterSend();
    }

    /** @param  list<list<string>>  $rows */
    private function xlsx(array $rows, string $filename): Response
    {
        return response(SimpleXlsx::write($rows, __('lf.LF_navigation_menu_assessment_questions')), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$filename.'.xlsx"',
            'Cache-Control' => 'no-store',
        ]);
    }

    private function routePrefix(Request $request): string
    {
        return match ($request->user()?->role) {
            'customer_admin' => 'admin.assessments.questions',
            'teacher' => 'teacher.assessments.questions',
            default => abort(403),
        };
    }

    private function customerId(): int
    {
        $customerId = TenantContext::customerId();
        abort_if(! $customerId, 404);

        return $customerId;
    }
}
