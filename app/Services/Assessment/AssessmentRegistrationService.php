<?php

namespace App\Services\Assessment;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Ghi danh of the Kiểm tra module (core_assessment_quiz_registrations, ADR-0025 D7–D8): one student's right to take one
 * quiz. This side is the admin / teacher one: listing and cancelling. Learners register themselves on the tenant
 * website; a Lượt giao gives its students theirs (AssessmentAssignmentService, ADR-0036 D4).
 *
 * A student has at most one active registration per quiz outside an assignment and one per assignment; a registration
 * is never deleted, only cancelled. Teachers see the registrations of quizzes they created and of the Lượt giao they
 * gave, a đề chung of an admin included (ADR-0036 Amendment 1.17); admins the tenant.
 */
final class AssessmentRegistrationService
{
    public const TABLE = 'core_assessment_quiz_registrations';

    public const STATUSES = ['active', 'exhausted', 'cancelled'];

    /** `granted` stays for rows made before ADR-0036 D4; new ones come from a Lượt giao (`assigned`). */
    public const SOURCES = ['self_registered', 'granted', 'assigned'];

    /**
     * Registrations this user may see, joined to their quiz as `z`: a teacher's own quizzes, and the registrations of a
     * Lượt giao they gave, so whoever gave a đề chung sees and cancels the students they picked (Amendment 1.17, D4.13).
     */
    public function scoped(int $customerId, User $user, string $alias = 'r'): Builder
    {
        return DB::table(self::TABLE.' as '.$alias)
            ->join(AssessmentQuizService::TABLE.' as z', function ($join) use ($alias): void {
                $join->on('z.id', '=', $alias.'.quiz_id')->on('z.customer_id', '=', $alias.'.customer_id');
            })
            ->where($alias.'.customer_id', $customerId)
            ->when($user->role !== 'customer_admin', fn ($query) => $query->where(fn ($query) => $query
                ->where('z.created_by', $user->id)
                ->orWhereExists(fn ($query) => $query->selectRaw('1')->from(AssessmentAssignmentService::TABLE.' as own_qa')
                    ->whereColumn('own_qa.id', $alias.'.assignment_id')->whereColumn('own_qa.customer_id', $alias.'.customer_id')
                    ->where('own_qa.assigned_by', $user->id))));
    }

    /**
     * All or nothing. Cancels active registrations; attempts already handed in stay as they are, open ones end at once
     * (ADR-0036 Amendment 1.13, D4.15).
     *
     * A registration of a Lượt giao is cancelled by whoever gave it or an admin; the quiz author only sees and reminds
     * (ADR-0036 Amendment 1.12, D4.13). The author still cancels a self-registration to their own quiz.
     *
     * @param  list<int>  $ids
     * @return array{name: string, message: string}|null the first registration this user may not cancel, or null when cancelled
     */
    public function cancel(int $customerId, User $user, array $ids): ?array
    {
        $blocked = DB::transaction(function () use ($customerId, $user, $ids): ?array {
            $rows = $this->scoped($customerId, $user)->whereIn('r.id', $ids)->orderBy('r.id')->lockForUpdate()
                ->leftJoin('users as s', 's.id', '=', 'r.student_id')
                ->leftJoin(AssessmentAssignmentService::TABLE.' as qa', function ($join): void {
                    $join->on('qa.id', '=', 'r.assignment_id')->on('qa.customer_id', '=', 'r.customer_id');
                })
                ->get(['r.id', 'r.status', 'r.assignment_id', 'qa.assigned_by', 's.name as student_name', 'z.title as quiz_title']);
            abort_if($rows->count() !== count($ids), 404);

            $inactive = $rows->first(fn (object $row) => $row->status !== 'active');
            if ($inactive !== null) {
                return ['name' => $inactive->student_name.' · '.$inactive->quiz_title, 'message' => __('lf.LF_assessment_registration_cancel_blocked')];
            }
            $foreign = $rows->first(fn (object $row) => ! self::mayCancel($user, $row));
            if ($foreign !== null) {
                return ['name' => $foreign->student_name.' · '.$foreign->quiz_title, 'message' => __('lf.LF_assessment_registration_cancel_not_assigner')];
            }

            $now = now();
            DB::table(self::TABLE)->where('customer_id', $customerId)->whereIn('id', $ids)->update([
                'status' => 'cancelled', 'cancelled_at' => $now, 'cancelled_by' => $user->id, 'updated_at' => $now,
            ]);

            return null;
        });
        // Their open attempts end and a chặng Nói hẹn giờ still waiting closes, once the cancellation has committed
        // (ADR-0036 Amendment 1.13 D4.15, ADR-0038 D5.4).
        if ($blocked === null) {
            app(AssessmentAttemptService::class)->closeForCancelledRegistrations($customerId, $ids);
        }

        return $blocked;
    }

    /** @param  object{assignment_id: int|null, assigned_by: int|null}  $row a registration with its Lượt giao's giver */
    public static function mayCancel(User $user, object $row): bool
    {
        return $user->role === 'customer_admin' || $row->assignment_id === null || (int) $row->assigned_by === (int) $user->id;
    }

    /** Active students of the tenant: who an admin can give a quiz to (a Lượt giao). */
    public function students(int $customerId): Builder
    {
        return DB::table('users')->where('customer_id', $customerId)->where('role', 'student')->where('status', 'active');
    }
}
