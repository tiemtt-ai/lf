<?php

namespace App\Http\Controllers\Assessment;

use App\Http\Controllers\Controller;
use App\Services\Assessment\AssessmentCategoryService;
use App\Services\Assessment\AssessmentFrameworkService;
use App\Services\Assessment\Frameworks;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Bộ khung (ADR-0036 D6): "Đang soạn cho" of an author, and "Trung tâm dạy gì?" of an admin (D6.7). */
final class AssessmentFrameworkController extends Controller
{
    public function __construct(
        private readonly AssessmentFrameworkService $frameworks,
    ) {}

    public function choose(Request $request): RedirectResponse
    {
        $validated = $request->validate(['framework' => ['required', 'string', Rule::in(Frameworks::KEYS)]]);
        $this->frameworks->choose($this->customerId(), $request->user(), $validated['framework']);

        return back();
    }

    public function setup(Request $request, AssessmentCategoryService $categories): RedirectResponse
    {
        abort_unless($request->user()?->role === 'customer_admin', 403);
        $validated = $request->validate([
            'frameworks' => ['nullable', 'array', 'max:'.count(Frameworks::KEYS)],
            'frameworks.*' => ['required', 'string', 'distinct', Rule::in(Frameworks::KEYS)],
        ]);
        $picked = $request->filled('skip') ? [] : array_values($validated['frameworks'] ?? []);
        $this->frameworks->setup($this->customerId(), $request->user(), $picked, $categories);

        return back()->with('success', $picked === []
            ? __('lf.LF_assessment_framework_setup_skipped')
            : __('lf.LF_assessment_framework_setup_done'));
    }

    private function customerId(): int
    {
        $customerId = TenantContext::customerId();
        abort_if(! $customerId, 404);

        return $customerId;
    }
}
