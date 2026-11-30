<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/**
 * Lượt giao in tests (ADR-0036 D4): giving a quiz to students through the admin / teacher route, and a class the teacher
 * teaches (a teacher may give a quiz only to the students of such a class).
 */
trait AssignsQuizzes
{
    /**
     * Gives a quiz to picked students. A teacher gets a class with them first, unless told not to.
     *
     * @param  list<User>  $students
     * @param  array<string, mixed>  $extra
     */
    protected function assignQuiz(User $user, int $quizId, array $students, array $extra = [], bool $teach = true): TestResponse
    {
        if ($user->role === 'teacher' && $teach && $students !== []) {
            $this->teachingCohort($user, $students);
        }
        $base = 'https://'.DB::table('saas_customers')->where('id', $user->customer_id)->value('subdomain').'.localhost/'
            .($user->role === 'customer_admin' ? 'admin' : 'teacher').'/assessments';

        return $this->actingAs($user)->postJson($base.'/assignments', $extra + $this->closingFor($quizId) + [
            'quiz_id' => $quizId,
            'target_type' => 'students',
            'student_ids' => array_map(fn (User $student) => $student->id, $students),
        ], ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json']);
    }

    /**
     * An exam is given with a closing time (ADR-0036 Amendment 1.7, D4.8): a month from now for a quiz whose current
     * version is an exam, nothing for an exercise or a practice quiz.
     *
     * @return array{due_at?: string}
     */
    protected function closingFor(int $quizId): array
    {
        $type = DB::table('core_assessment_quizzes as z')->join('core_assessment_quiz_versions as v', 'v.id', '=', 'z.current_version_id')
            ->where('z.id', $quizId)->value('v.assessment_type');

        return $type === 'exam' ? ['due_at' => now()->addDays(30)->format('Y-m-d\\TH:i')] : [];
    }

    /**
     * An active class of the teacher's tenant with these students as active members.
     *
     * @param  list<User>  $students
     */
    protected function teachingCohort(User $teacher, array $students, string $role = 'teacher', string $status = 'active'): int
    {
        $customerId = (int) $teacher->customer_id;
        $admin = (int) (DB::table('users')->where('customer_id', $customerId)->where('role', 'customer_admin')->value('id') ?? $teacher->id);
        $product = DB::table('core_course_products')->insertGetId([
            'customer_id' => $customerId, 'product_code' => 'P-'.uniqid(), 'product_type' => 'single_course',
            'title' => 'Lớp', 'slug' => 'p-'.uniqid(), 'thumbnail_type' => 'image', 'price' => 0, 'currency' => 'VND',
            'enrollment_type' => 'paid', 'enrollment_count' => 0, 'is_certificate_enabled' => false, 'is_refundable' => false,
            'show_enrollment_count' => true, 'is_featured' => false, 'sort_order' => 0, 'visibility' => 'public',
            'status' => 'active', 'published_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $template = DB::table('core_course_templates')->insertGetId([
            'course_type' => 'scheduled', 'customer_id' => $customerId, 'title' => 'Lớp',
            'estimated_minutes_per_lesson' => 0, 'lesson_count' => 0, 'working_revision' => 1,
            'status' => 'active', 'created_by' => $admin, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $version = DB::table('core_course_template_versions')->insertGetId([
            'course_type_snapshot' => 'scheduled', 'customer_id' => $customerId, 'template_id' => $template,
            'version_number' => 1, 'version_code' => 'V-'.$template, 'is_current' => true,
            'title_snapshot' => 'Lớp', 'estimated_minutes_per_lesson_snapshot' => 0, 'lesson_count_snapshot' => 0,
            'source_working_revision' => 1, 'status' => 'published', 'published_at' => now(), 'published_by' => $admin,
            'source_template_updated_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $cohort = DB::table('core_course_cohorts')->insertGetId([
            'customer_id' => $customerId, 'product_id' => $product, 'version_id' => $version, 'name' => 'Lớp '.uniqid(),
            'code' => 'COH-'.uniqid(), 'status' => $status, 'start_date' => now()->toDateString(), 'end_date' => now()->addMonth()->toDateString(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('core_course_cohort_teachers')->insert([
            'customer_id' => $customerId, 'cohort_id' => $cohort, 'teacher_id' => $teacher->id, 'role' => $role,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ($students as $student) {
            $this->seatInCohort($cohort, $student);
        }

        return $cohort;
    }

    protected function seatInCohort(int $cohortId, User $student): int
    {
        $cohort = DB::table('core_course_cohorts')->where('id', $cohortId)->first();
        $enrollment = DB::table('core_course_enrollments')->insertGetId([
            'customer_id' => $cohort->customer_id, 'product_id' => $cohort->product_id, 'version_id' => $cohort->version_id,
            'student_id' => $student->id, 'source' => 'admin', 'enrolled_at' => now(), 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return DB::table('core_course_cohort_students')->insertGetId([
            'customer_id' => $cohort->customer_id, 'cohort_id' => $cohortId, 'enrollment_id' => $enrollment,
            'product_id' => $cohort->product_id, 'student_id' => $student->id, 'joined_at' => now(),
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
