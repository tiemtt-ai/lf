<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;

/**
 * The one keyword rule of a class's student lists (Students tab, its Excel file, "Quản lý học viên"): name, email,
 * phone or Enrollment code. The query carries the aliases `students` and `enrollments`.
 */
final class EnrolledStudentSearch
{
    public static function apply(Builder $query, string $keyword): void
    {
        $like = LikePattern::contains($keyword);
        $enrollmentId = EnrollmentCode::parse($keyword);

        $query->where(function (Builder $query) use ($like, $enrollmentId): void {
            $query->where('students.name', 'like', $like)
                ->orWhere('students.email', 'like', $like)
                ->orWhere('students.phone', 'like', $like)
                ->when($enrollmentId !== null, fn (Builder $query) => $query->orWhere('enrollments.id', $enrollmentId));
        });
    }
}
