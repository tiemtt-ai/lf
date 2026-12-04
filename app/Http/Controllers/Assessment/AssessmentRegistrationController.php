<?php

namespace App\Http\Controllers\Assessment;

use App\Http\Controllers\Controller;
use App\Services\Assessment\AssessmentAssignmentService as Assignments;
use App\Services\Assessment\AssessmentQuizService as Quizzes;
use App\Services\Assessment\AssessmentRegistrationService as Registrations;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Ghi danh of the Kiểm tra module, admin and teacher side: the list of registrations and cancelling. Giving a quiz to
 * students is a Lượt giao (ADR-0036 D4, AssessmentAssignmentController). Admins see the tenant, teachers the
 * registrations of their own quizzes and of the Lượt giao they gave (Amendment 1.17).
 */
final class AssessmentRegistrationController extends Controller
{
    public function __construct(
        private readonly Registrations $registrations,
    ) {}

    public function index(Request $request): View
    {
        $customerId = $this->customerId();
        $user = $request->user();
        $validated = $request->validate([
            'keyword' => ['nullable', 'string', 'max:255'],
            'quiz_id' => ['nullable', 'integer'],
            'source' => ['nullable', 'string'],
            'status' => ['nullable', 'string'],
        ]);
        $filters = [
            'keyword' => trim($validated['keyword'] ?? ''),
            'quiz_id' => isset($validated['quiz_id']) ? (int) $validated['quiz_id'] : null,
            'source' => in_array($validated['source'] ?? null, Registrations::SOURCES, true) ? $validated['source'] : null,
            'status' => in_array($validated['status'] ?? null, Registrations::STATUSES, true) ? $validated['status'] : null,
        ];

        $registrations = $this->registrations->scoped($customerId, $user)
            ->leftJoin('users as s', 's.id', '=', 'r.student_id')
            ->leftJoin('users as g', 'g.id', '=', 'r.granted_by')
            ->leftJoin(Assignments::TABLE.' as qa', function ($join): void {
                $join->on('qa.id', '=', 'r.assignment_id')->on('qa.customer_id', '=', 'r.customer_id');
            })
            // A Lượt giao counts its attempts against the version it froze (ADR-0036 D4.4).
            ->leftJoin(Quizzes::VERSIONS_TABLE.' as v', function ($join): void {
                $join->on('v.id', '=', DB::raw('COALESCE(qa.quiz_version_id, z.current_version_id)'))->on('v.customer_id', '=', 'z.customer_id');
            })
            ->leftJoin('users as ag', 'ag.id', '=', 'qa.assigned_by')
            ->when($filters['keyword'] !== '', fn ($query) => $query->where(fn ($query) => $query
                ->where('s.name', 'like', '%'.$filters['keyword'].'%')
                ->orWhere('s.email', 'like', '%'.$filters['keyword'].'%')))
            ->when($filters['quiz_id'], fn ($query, $id) => $query->where('r.quiz_id', $id))
            ->when($filters['source'], fn ($query, $source) => $query->where('r.source', $source))
            ->when($filters['status'], fn ($query, $status) => $query->where('r.status', $status))
            ->select('r.*', 's.name as student_name', 's.email as student_email', 'g.name as granter_name',
                'z.title as quiz_title', 'z.created_by as quiz_created_by', 'v.max_attempts', 'ag.name as assigner_name', 'qa.assigned_by')
            ->orderByDesc('r.registered_at')
            ->orderByDesc('r.id')
            ->paginate(10)
            ->withQueryString();

        return view('assessments.registrations.index', [
            'registrations' => $registrations,
            'filters' => $filters,
            // Their own quizzes and the đề chung they gave (Amendment 1.17).
            'quizzes' => DB::table(Quizzes::TABLE)->where('customer_id', $customerId)->whereNotNull('current_version_id')
                ->when($user->role !== 'customer_admin', fn ($query) => $query->where(fn ($query) => $query->where('created_by', $user->id)
                    ->orWhereIn('id', DB::table(Assignments::TABLE)->where('customer_id', $customerId)->where('assigned_by', $user->id)->select('quiz_id'))))
                ->orderBy('title')->get(['id', 'title']),
            'routePrefix' => $this->routePrefix($request),
            'quizRoute' => str_replace('registrations', 'quizzes', $this->routePrefix($request)),
            'assignmentRoute' => str_replace('registrations', 'assignments', $this->routePrefix($request)),
        ]);
    }

    public function bulkCancel(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['required', 'integer', 'distinct'],
        ]);
        $ids = array_map('intval', $validated['ids']);
        $blocked = $this->registrations->cancel($this->customerId(), $request->user(), $ids);

        if ($blocked !== null) {
            $message = '«'.$blocked['name'].'» — '.$blocked['message'];

            return $request->expectsJson()
                ? response()->json(['message' => $message], 409)
                : back()->withErrors(['registration' => $message]);
        }

        $message = trans_choice('lf.LF_assessment_registration_cancelled', count($ids), ['count' => count($ids)]);

        return $request->expectsJson()
            ? response()->json(['message' => $message])
            : back()->with('success', $message);
    }

    private function routePrefix(Request $request): string
    {
        return match ($request->user()?->role) {
            'customer_admin' => 'admin.assessments.registrations',
            'teacher' => 'teacher.assessments.registrations',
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
