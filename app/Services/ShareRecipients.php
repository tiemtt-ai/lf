<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The teachers a resource can be shared with under Người được chọn (ADR-0041 D3), listed the same way in every share
 * popup: Kiểm tra (câu hỏi, ngữ liệu, đề, tiêu chí chấm) and the Media library (rà UI 2026-12-12).
 */
final class ShareRecipients
{
    /**
     * Who may be chosen: the active teachers of the tenant other than `$actor`. Admins see everything and are never
     * chosen.
     *
     * Each carries a short note of what the teacher teaches (rà UI 2026-12-12): the active classes they are assigned to
     * and the courses they are a teacher of, so the sharer knows who is who. The least busy come first: fewest active
     * classes, then fewest courses, then by name (rà UI 2026-12-12).
     *
     * @return list<array{id: int, name: string, email: string, note: string}>
     */
    public static function forTenant(int $customerId, User $actor): array
    {
        $classes = DB::table('core_course_cohort_teachers as ct')
            ->join('core_course_cohorts as c', function ($join): void {
                $join->on('c.id', '=', 'ct.cohort_id')->on('c.customer_id', '=', 'ct.customer_id');
            })
            ->where('ct.customer_id', $customerId)->where('ct.status', 'active')->where('c.status', 'active')
            ->groupBy('ct.teacher_id')->selectRaw('ct.teacher_id, count(distinct ct.cohort_id) as total')->pluck('total', 'teacher_id');
        $courses = DB::table('core_course_template_teachers')->where('customer_id', $customerId)->where('status', 'active')
            ->groupBy('teacher_id')->selectRaw('teacher_id, count(distinct template_id) as total')->pluck('total', 'teacher_id');

        return DB::table('users')->where('customer_id', $customerId)->where('role', 'teacher')->where('status', 'active')
            ->where('id', '<>', $actor->id)->orderBy('name')->get(['id', 'name', 'email'])
            ->sortBy([
                fn (object $a, object $b): int => (int) ($classes[$a->id] ?? 0) <=> (int) ($classes[$b->id] ?? 0),
                fn (object $a, object $b): int => (int) ($courses[$a->id] ?? 0) <=> (int) ($courses[$b->id] ?? 0),
            ])
            ->values()
            ->map(function (object $user) use ($classes, $courses): array {
                $parts = array_filter([
                    ($count = (int) ($classes[$user->id] ?? 0)) > 0 ? trans_choice('lf.LF_share_teacher_classes', $count, ['count' => $count]) : null,
                    ($count = (int) ($courses[$user->id] ?? 0)) > 0 ? trans_choice('lf.LF_share_teacher_courses', $count, ['count' => $count]) : null,
                ]);

                return [
                    'id' => (int) $user->id, 'name' => trim((string) $user->name), 'email' => (string) $user->email,
                    'note' => $parts === [] ? __('lf.LF_share_teacher_idle') : implode(' · ', $parts),
                ];
            })
            ->all();
    }
}
