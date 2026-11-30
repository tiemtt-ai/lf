<?php

namespace App\Http\Controllers\Assessment;

use App\Http\Controllers\Controller;
use App\Services\Assessment\AssessmentFrameworkService;
use App\Services\Assessment\AssessmentQuestionImportService;
use App\Services\Assessment\AssessmentQuestionService;
use App\Services\Assessment\QuestionTypes\QuestionTypes;
use App\Support\SimpleXlsx;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Nhập / Xuất Excel on the Câu hỏi page, for admins and teachers. Imported questions belong to the person
 * who imports them, exactly as if they had been typed into the form.
 */
final class AssessmentQuestionImportController extends Controller
{
    public function __construct(
        private readonly AssessmentQuestionImportService $import,
        private readonly AssessmentFrameworkService $frameworks,
    ) {}

    public function create(Request $request): View
    {
        abort_unless($request->ajax(), 404);

        $customerId = $this->customerId();

        return view('assessments.questions.import-dialog', [
            // Đang soạn cho (ADR-0036 D6.1): the framework's categories, as in the question form.
            'categories' => $this->frameworks->categoryOptions($customerId, $this->frameworks->current($customerId, $request->user())),
            'routePrefix' => $this->routePrefix($request),
            'maxRows' => AssessmentQuestionImportService::MAX_ROWS,
        ]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'max:5120', 'extensions:xlsx,csv'],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'status' => ['required', 'string', Rule::in(['draft', 'published'])],
        ]);

        $rows = $this->import->read($request->file('file'));
        $customerId = $this->customerId();
        $categoryId = isset($validated['category_id']) ? (int) $validated['category_id'] : null;
        $count = $this->import->import(
            $customerId,
            $request->user(),
            $rows,
            $categoryId,
            $validated['status'],
            // The rows take the framework of their category, else the author's "Đang soạn cho" (as the form does).
            $this->frameworks->forForm($customerId, $request->user(), $categoryId),
        );
        $message = trans_choice('lf.LF_assessment_question_import_done', $count, ['count' => $count]);

        return $request->expectsJson()
            ? response()->json(['message' => $message], 201)
            : redirect()->route($this->routePrefix($request).'.index')->with('success', $message);
    }

    /** Tệp mẫu in the columns of the author's "Đang soạn cho" (ADR-0036 D6). */
    public function template(Request $request): Response
    {
        $framework = $this->frameworks->current($this->customerId(), $request->user());

        return $this->xlsx($this->import->templateRows($framework), __('lf.LF_assessment_question_import_template_file'));
    }

    /** Xuất Excel: the questions of the current list filters, in the import columns. */
    public function export(Request $request): Response
    {
        $validated = $request->validate([
            'keyword' => ['nullable', 'string', 'max:255'],
            'category_id' => ['nullable', 'integer'],
            'question_type' => ['nullable', 'string'],
            'cognitive_level' => ['nullable', 'string'],
            'status' => ['nullable', 'string'],
        ]);
        $rows = $this->import->exportRows($this->customerId(), $request->user(), [
            'keyword' => trim($validated['keyword'] ?? ''),
            'category_id' => isset($validated['category_id']) ? (int) $validated['category_id'] : null,
            'question_type' => QuestionTypes::exists($validated['question_type'] ?? null) ? $validated['question_type'] : null,
            'status' => in_array($validated['status'] ?? null, AssessmentQuestionService::STATUSES, true) ? $validated['status'] : null,
            'cognitive_level' => in_array($validated['cognitive_level'] ?? null, AssessmentQuestionService::COGNITIVE_LEVELS, true) ? $validated['cognitive_level'] : null,
            'framework' => $this->frameworks->current($this->customerId(), $request->user()),
        ]);

        return $this->xlsx($rows, __('lf.LF_assessment_question_export_file').'-'.now()->format('Ymd-His'));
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
