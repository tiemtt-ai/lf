<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What an account is still tied to: the running classes a teacher is assigned to and the running enrollments of a student.
 * They stop a role change and are listed before a teacher is locked (LF-Core-User § Admin User List).
 */
final class AccountCommitments
{
    /**
     * @param  list<int>  $teacherIds
     * @return Collection<int, list<string>> teacher id => names of their draft and active classes
     */
    public function classesOf(int $customerId, array $teacherIds): Collection
    {
        if ($teacherIds === []) {
            return collect();
        }

        return DB::table('core_course_cohort_teachers as assignments')
            ->join('core_course_cohorts as cohorts', fn ($join) => $join
                ->on('cohorts.id', '=', 'assignments.cohort_id')
                ->on('cohorts.customer_id', '=', 'assignments.customer_id'))
            ->where('assignments.customer_id', $customerId)
            ->whereIn('assignments.teacher_id', $teacherIds)
            ->where('assignments.status', 'active')
            ->whereIn('cohorts.status', ['draft', 'active'])
            ->orderBy('cohorts.name')->orderBy('cohorts.id')
            ->distinct()
            ->get(['assignments.teacher_id', 'cohorts.id', 'cohorts.name'])
            ->groupBy(fn (object $row): int => (int) $row->teacher_id)
            ->map(fn (Collection $rows): array => $rows->pluck('name')->all());
    }

    /** @return list<string> titles of the Products the student still has a running enrollment in (access and review included) */
    public function enrollmentsOf(int $customerId, int $studentId): array
    {
        return DB::table('core_course_enrollments as enrollments')
            ->join('core_course_products as products', fn ($join) => $join
                ->on('products.id', '=', 'enrollments.product_id')
                ->on('products.customer_id', '=', 'enrollments.customer_id'))
            ->where('enrollments.customer_id', $customerId)
            ->where('enrollments.student_id', $studentId)
            ->whereIn('enrollments.status', EnrollmentEligibilityPolicy::NON_TERMINAL)
            ->whereRaw('(COALESCE(enrollments.review_ends_at, enrollments.access_ends_at) IS NULL OR COALESCE(enrollments.review_ends_at, enrollments.access_ends_at) > ?)', [now()])
            ->orderBy('products.title')
            ->distinct()
            ->pluck('products.title')->all();
    }

    /**
     * Names for a sentence: the first three, then how many are left.
     *
     * @param  list<string>  $names
     */
    public static function sentence(array $names): string
    {
        $shown = implode(', ', array_map(fn (string $name): string => '"'.$name.'"', array_slice($names, 0, 3)));
        $left = count($names) - 3;

        return $left > 0 ? $shown.' '.__('lf.LF_admin_user_and_more', ['count' => $left]) : $shown;
    }
}
