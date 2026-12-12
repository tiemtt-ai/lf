<?php

namespace App\Http\Controllers\Assessment;

use App\Http\Controllers\Controller;
use App\Services\Assessment\AssessmentCategoryService;
use App\Services\Assessment\AssessmentQuestionService;
use App\Services\Assessment\AssessmentRubricImportService;
use App\Services\Assessment\AssessmentRubricService as Rubrics;
use App\Services\Assessment\AssessmentSharing;
use App\Support\TenantContext;
use App\Support\XlsxDownload;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tiêu chí chấm of the Kiểm tra module (ADR-0026), for admins and teachers. The list shows every rubric the user may
 * choose; only the ones they may edit get the edit, status and delete controls.
 */
final class AssessmentRubricController extends Controller
{
    public function __construct(
        private readonly Rubrics $rubrics,
        private readonly AssessmentCategoryService $categories,
    ) {}

    public function index(Request $request): View
    {
        $customerId = $this->customerId();
        $user = $request->user();
        $filters = $this->filters($request);
        $count = fn (string $table, string $column) => fn ($query) => $query->from($table)->selectRaw('count(*)')
            ->whereColumn($table.'.'.$column, 'r.id')->where($table.'.customer_id', $customerId);

        $rubrics = $this->filtered($this->rubrics->usable($customerId, $user), $filters, $customerId, $user)
            ->leftJoin('users as author', 'author.id', '=', 'r.created_by')
            ->select('r.*', 'author.name as author_name')
            ->selectSub($count(Rubrics::ITEMS_TABLE, 'rubric_id'), 'item_count')
            ->selectSub($count(AssessmentQuestionService::TABLE, 'rubric_id'), 'question_count')
            ->selectSub(AssessmentSharing::peopleCount($customerId, 'rubric_id', 'r.id'), 'share_people')
            ->orderByDesc('r.created_at')
            ->orderByDesc('r.id')
            ->paginate(10)
            ->withQueryString();
        $canEdit = fn (object $rubric) => $user->role === 'customer_admin' || (int) $rubric->created_by === (int) $user->id;
        // The level of each row (ADR-0041 D6.4): with whom for its creator and an admin, "shared with me" for the others.
        $rubrics->getCollection()->each(function (object $rubric) use ($canEdit): void {
            $rubric->share_badge = AssessmentSharing::badge((bool) $rubric->is_shared, (int) $rubric->share_people, $canEdit($rubric));
        });

        return view('assessments.rubrics.index', [
            'rubrics' => $rubrics,
            'keyword' => $filters['keyword'],
            'status' => $filters['status'],
            'skill' => $filters['skill_type'],
            'categoryId' => $filters['category_id'],
            'source' => $filters['source'],
            'filters' => $filters,
            // The filter offers the active categories with their path, as on Câu hỏi; a rubric shows its own path.
            'categories' => $this->categories->options($customerId, $filters['category_id']),
            'paths' => $this->categories->paths($customerId),
            'routePrefix' => $this->routePrefix($request),
            'canEdit' => $canEdit,
        ]);
    }

    /** @return array{keyword: string, status: string|null, skill_type: string|null, category_id: int|null, source: string|null} */
    private function filters(Request $request): array
    {
        $validated = $request->validate([
            'keyword' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'string'],
            'skill_type' => ['nullable', 'string'],
            'category_id' => ['nullable', 'integer'],
            'source' => ['nullable', 'string'],
        ]);

        return [
            'keyword' => trim($validated['keyword'] ?? ''),
            'status' => in_array($validated['status'] ?? null, Rubrics::STATUSES, true) ? $validated['status'] : null,
            // Lọc Kỹ năng (Owner 2026-12-06); an unknown value filters nothing.
            'skill_type' => in_array($validated['skill_type'] ?? null, AssessmentQuestionService::SKILLS, true) ? $validated['skill_type'] : null,
            // Lọc Danh mục (ADR-0026 Amendment 1.1, D8.4): the category chosen only, not its children, as on Câu hỏi.
            'category_id' => isset($validated['category_id']) ? (int) $validated['category_id'] : null,
            // Nguồn (ADR-0041 D6.4): Của tôi, Được chia sẻ với tôi (Đang chia sẻ for an admin).
            'source' => in_array($validated['source'] ?? null, ['mine', 'shared'], true) ? $validated['source'] : null,
        ];
    }

    /** @param  array<string, mixed>  $filters */
    private function filtered(Builder $query, array $filters, int $customerId, $user): Builder
    {
        $admin = $user->role === 'customer_admin';

        return $query
            ->when($filters['keyword'] !== '', fn ($query) => $query->where('r.title', 'like', '%'.$filters['keyword'].'%'))
            ->when($filters['status'], fn ($query, $status) => $query->where('r.status', $status))
            ->when($filters['skill_type'], fn ($query, $skill) => $query->where('r.skill_type', $skill))
            ->when($filters['category_id'], fn ($query, $id) => $query->where('r.category_id', $id))
            ->when($filters['source'] === 'mine', fn ($query) => $query->where('r.created_by', $user->id))
            ->when($filters['source'] === 'shared', fn ($query) => $admin
                ? AssessmentSharing::whereShared($query, 'r', 'rubric_id', $customerId)
                : $query->where('r.created_by', '<>', $user->id));
    }

    /** Nhập Excel (Owner 2026-12-12): the popup. */
    public function importDialog(Request $request): View
    {
        abort_unless($request->ajax(), 404);

        return view('assessments.rubrics.import-dialog', [
            'categories' => $this->categories->options($this->customerId()),
            'routePrefix' => $this->routePrefix($request),
            'maxRows' => AssessmentRubricImportService::MAX_ROWS,
            'maxItems' => Rubrics::MAX_ITEMS,
        ]);
    }

    /** Nhập Excel: every rubric of the file or none, owned by the importer, with the category and status chosen. */
    public function import(Request $request, AssessmentRubricImportService $import): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'max:5120', 'extensions:xlsx,csv'],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'status' => ['required', 'string', Rule::in(Rubrics::STATUSES)],
        ]);
        $count = $import->import($this->customerId(), $request->user(), $request->file('file'),
            isset($validated['category_id']) ? (int) $validated['category_id'] : null, $validated['status']);

        return $this->saved($request, trans_choice('lf.LF_assessment_rubric_import_done', $count, ['count' => $count]), 201);
    }

    /** Tệp mẫu of the import. */
    public function importTemplate(AssessmentRubricImportService $import): Response
    {
        $rows = $import->templateRows();

        return XlsxDownload::response(array_shift($rows), $rows, __('lf.LF_assessment_rubric_import_template_file'), __('lf.LF_navigation_menu_assessment_rubrics'));
    }

    /**
     * Xuất Excel (Owner 2026-12-12): the rubrics of the current filters that the user may change, in the list's order,
     * in the import columns.
     */
    public function export(Request $request, AssessmentRubricImportService $import): Response
    {
        $customerId = $this->customerId();
        $user = $request->user();
        $ids = $this->filtered($this->rubrics->editable($customerId, $user, 'r'), $this->filters($request), $customerId, $user)
            ->orderByDesc('r.created_at')
            ->orderByDesc('r.id')
            ->limit(AssessmentRubricImportService::EXPORT_MAX_ROWS)
            ->pluck('r.id')
            ->map(fn ($id) => (int) $id)
            ->all();
        $rows = $import->exportRows($customerId, $ids);

        return XlsxDownload::response(array_shift($rows), $rows, __('lf.LF_assessment_rubric_export_file'), __('lf.LF_navigation_menu_assessment_rubrics'));
    }

    /** Hộp Chia sẻ (ADR-0041 D6.2, D9): the rubrics checked that the user may change, or every such one of the filters. */
    public function shareDialog(Request $request): View
    {
        abort_unless($request->ajax(), 404);
        $customerId = $this->customerId();
        $filters = $this->filters($request);
        $rows = $this->shareable($request, $filters, 'selected', $this->ids($request->query('ids', [])))->get(['r.id', 'r.is_shared']);

        return view('assessments.partials.share-dialog', [
            'kind' => 'rubric',
            'action' => route($this->routePrefix($request).'.share.store'),
            'ids' => $rows->pluck('id')->map(fn ($id) => (int) $id)->all(),
            'state' => $rows->count() === 1 ? AssessmentSharing::states($customerId, 'rubric_id', $rows)[(int) $rows->first()->id] : null,
            'recipients' => AssessmentSharing::recipients($customerId, $request->user()),
            'filters' => array_filter($filters, fn ($value) => $value !== null && $value !== ''),
            'filterCount' => $this->shareable($request, $filters, 'filter', [])->count(),
        ]);
    }

    public function share(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'scope' => ['required', Rule::in(['selected', 'filter'])],
            'share_scope' => ['required', Rule::in(AssessmentSharing::SCOPES)],
            'share_user_ids' => ['nullable', 'array', 'max:'.AssessmentSharing::MAX_PEOPLE],
            'ids' => ['nullable', 'array', 'max:100'],
            'ids.*' => ['integer', 'distinct'],
        ]);
        $customerId = $this->customerId();
        $people = AssessmentSharing::chosen($customerId, $validated['share_scope'], $validated['share_user_ids'] ?? []);
        $rows = $this->shareable($request, $this->filters($request), $validated['scope'], $this->ids($validated['ids'] ?? []));
        $result = AssessmentSharing::apply($rows, 'rubric', $customerId, $validated['share_scope'], $people, $request->user());
        $message = trans_choice('lf.LF_assessment_share_done_rubric', $result['changed'], ['count' => $result['changed']]);

        return $request->expectsJson() ? response()->json(['message' => $message]) : back()->with('success', $message);
    }

    /** @param  list<int>  $ids */
    private function shareable(Request $request, array $filters, string $scope, array $ids): Builder
    {
        $query = $this->rubrics->editable($this->customerId(), $request->user(), 'r');

        return $scope === 'filter' ? $this->filtered($query, $filters, $this->customerId(), $request->user()) : $query->whereIn('r.id', $ids);
    }

    /** @return list<int> */
    private function ids(mixed $ids): array
    {
        return collect(is_array($ids) ? $ids : [])->filter(fn ($id) => is_numeric($id))->map(fn ($id) => (int) $id)->unique()->take(100)->values()->all();
    }

    public function create(Request $request): View
    {
        abort_unless($request->ajax(), 404);

        return $this->dialog($request, null);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $this->rubrics->save($this->customerId(), $request->user(), null, $this->validated($request));

        return $this->saved($request, __('lf.LF_assessment_rubric_created'), 201);
    }

    public function edit(Request $request, int $id): View
    {
        abort_unless($request->ajax(), 404);
        $rubric = $this->rubrics->editable($this->customerId(), $request->user())->where('id', $id)->first();
        abort_if(! $rubric, 404);

        return $this->dialog($request, $rubric);
    }

    /**
     * Xem (rà Kiểm tra 2026-12-05): a rubric this user may use but not edit (a teacher and an admin's rubric), read only, so
     * its criteria are known before it is picked on a question.
     */
    public function show(Request $request, int $id): View
    {
        abort_unless($request->ajax(), 404);
        $customerId = $this->customerId();
        $rubric = $this->rubrics->usable($customerId, $request->user())->where('r.id', $id)->first();
        abort_if(! $rubric, 404);

        return view('assessments.rubrics.show', [
            'rubric' => $rubric,
            'categoryPath' => $rubric->category_id ? implode(AssessmentCategoryService::PATH_SEPARATOR, $this->categories->paths($customerId)[(int) $rubric->category_id] ?? []) : null,
            'items' => $this->rubrics->items($customerId, $id),
        ]);
    }

    public function update(Request $request, int $id): JsonResponse|RedirectResponse
    {
        $this->rubrics->save($this->customerId(), $request->user(), $id, $this->validated($request));

        return $this->saved($request, __('lf.LF_assessment_rubric_updated'));
    }

    public function toggleStatus(Request $request, int $id): RedirectResponse
    {
        $status = $this->rubrics->toggleStatus($this->customerId(), $request->user(), $id);

        return back()->with('success', __('lf.LF_assessment_rubric_status_'.$status));
    }

    public function bulkDestroy(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['required', 'integer', 'distinct'],
        ]);
        $ids = array_map('intval', $validated['ids']);
        $blocked = $this->rubrics->deleteMany($this->customerId(), $request->user(), $ids);

        if ($blocked !== null) {
            $message = '«'.$blocked['title'].'» — '.trans_choice('lf.LF_assessment_rubric_delete_blocked', $blocked['count'], ['count' => $blocked['count']]);

            return $request->expectsJson()
                ? response()->json(['message' => $message], 409)
                : back()->withErrors(['rubric' => $message]);
        }

        $message = trans_choice('lf.LF_assessment_rubric_bulk_deleted', count($ids), ['count' => count($ids)]);

        return $request->expectsJson()
            ? response()->json(['message' => $message])
            : redirect()->route($this->routePrefix($request).'.index')->with('success', $message);
    }

    private function dialog(Request $request, ?object $rubric): View
    {
        $items = $rubric ? $this->rubrics->items($this->customerId(), (int) $rubric->id)->map(fn ($item) => [
            'title' => (string) $item->title,
            'description' => (string) $item->description,
            'max_points' => Rubrics::points((float) $item->max_points),
        ])->values() : collect([['title' => '', 'description' => '', 'max_points' => '']]);

        return view('assessments.rubrics.dialog', [
            'rubric' => $rubric,
            'items' => $items,
            // Danh mục (ADR-0026 Amendment 1.1, D8.3): active ones with their path; the rubric's own stays when archived.
            'categories' => $this->categories->options($this->customerId(), $rubric?->category_id),
            // Rà UI 2026-12-03: saving changes every question that uses it; published tests keep their snapshot.
            'questionCount' => $rubric ? $this->rubrics->questionCount($this->customerId(), (int) $rubric->id) : 0,
            'routePrefix' => $this->routePrefix($request),
        ]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $validated = $this->rowErrors(fn () => $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'category_id' => ['nullable', 'integer'],
            'skill_type' => ['nullable', 'string', Rule::in(AssessmentQuestionService::SKILLS)],
            'status' => ['required', 'string', Rule::in(Rubrics::STATUSES)],
            'items' => ['nullable', 'array', 'max:'.Rubrics::MAX_ITEMS],
            'items.*.title' => ['nullable', 'string', 'max:255'],
            'items.*.description' => ['nullable', 'string', 'max:2000'],
            'items.*.max_points' => ['nullable', 'numeric', 'gt:0', 'max:9999.99', 'decimal:0,2'],
        ], [], [
            'items.*.title' => __('lf.LF_assessment_rubric_item_title'),
            'items.*.max_points' => __('lf.LF_assessment_rubric_item_points'),
        ]));

        $nullable = fn (?string $value) => ($value = trim((string) $value)) === '' ? null : $value;
        $items = [];
        foreach (array_values($validated['items'] ?? []) as $index => $item) {
            $title = trim((string) ($item['title'] ?? ''));
            $points = $item['max_points'] ?? null;
            // A fully empty row is a leftover of the form; a half-filled one is a mistake to point out.
            if ($title === '' && ($points === null || $points === '') && $nullable($item['description'] ?? null) === null) {
                continue;
            }
            if ($title === '' || $points === null || $points === '') {
                throw ValidationException::withMessages([
                    'items['.$index.']['.($title === '' ? 'title' : 'max_points').']' => __('lf.LF_assessment_rubric_error_item_incomplete', ['row' => $index + 1]),
                ]);
            }
            $items[] = [
                'title' => $title,
                'description' => $nullable($item['description'] ?? null),
                'max_points' => number_format((float) $points, 2, '.', ''),
            ];
        }

        return [
            'title' => trim($validated['title']),
            'description' => $nullable($validated['description'] ?? null),
            'category_id' => isset($validated['category_id']) ? (int) $validated['category_id'] : null,
            'skill_type' => $validated['skill_type'] ?? null,
            'status' => $validated['status'],
            'items' => $items,
        ];
    }

    /**
     * A criterion's error (a point of 0, three decimals…, a half-filled row) names its row and is keyed by the input's
     * own name, `items[1][max_points]`, so the form marks that input and shows the message under Tiêu chí, not in the
     * footer (rà UI 2026-12-03).
     *
     * @param  callable(): array<string, mixed>  $validate
     * @return array<string, mixed>
     */
    private function rowErrors(callable $validate): array
    {
        try {
            return $validate();
        } catch (ValidationException $exception) {
            $errors = [];
            foreach ($exception->errors() as $key => $messages) {
                if (preg_match('/^items\.(\d+)\.(\w+)$/', $key, $match) === 1) {
                    $errors['items['.$match[1].']['.$match[2].']'] = __('lf.LF_assessment_rubric_error_item_row', ['row' => (int) $match[1] + 1, 'message' => $messages[0]]);
                } else {
                    $errors[$key] = $messages;
                }
            }

            throw ValidationException::withMessages($errors);
        }
    }

    private function saved(Request $request, string $message, int $status = 200): JsonResponse|RedirectResponse
    {
        return $request->expectsJson()
            ? response()->json(['message' => $message], $status)
            : redirect()->route($this->routePrefix($request).'.index')->with('success', $message);
    }

    private function routePrefix(Request $request): string
    {
        return match ($request->user()?->role) {
            'customer_admin' => 'admin.assessments.rubrics',
            'teacher' => 'teacher.assessments.rubrics',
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
