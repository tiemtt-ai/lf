<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Ghi danh, admin and teacher side (ADR-0025 D7–D9, ADR-0036 D4): giving a published quiz to students through a Lượt
 * giao, the list and its filters, cancelling without deleting.
 */
class AssessmentRegistrationManagementTest extends TestCase
{
    use AssignsQuizzes, RefreshDatabase;

    private const ADMIN = 'https://tenant-a.localhost/admin/assessments';

    private const TEACHER = 'https://tenant-a.localhost/teacher/assessments';

    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];

    private int $customerId;

    private User $admin;

    private User $teacher;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.url' => 'https://localhost',
            'app.base_domain' => 'localhost',
            'app.tenant_scheme' => 'https',
        ]);

        $this->customerId = $this->createTenant('tenant-a');
        $this->admin = $this->createUser($this->customerId, 'customer_admin');
        $this->teacher = $this->createUser($this->customerId, 'teacher');
    }

    public function test_giving_a_quiz_makes_one_assigned_registration_per_student_and_adding_skips_holders(): void
    {
        $quiz = $this->publishedQuiz($this->admin, 'TOPIK 01', 3);
        $a = $this->createUser($this->customerId, 'student', 'An');
        $b = $this->createUser($this->customerId, 'student', 'Bình');

        $this->actingAs($this->admin)->get(self::ADMIN.'/assignments/create?quiz_id='.$quiz, self::AJAX)->assertOk()
            ->assertSeeText('TOPIK 01')->assertSeeText('An')->assertSeeText('Bình')
            ->assertSee('<option value="'.$quiz.'" selected', false);

        $this->grant($quiz, [$a->id], 'Lớp sáng')->assertCreated()
            ->assertJson(['message' => trans_choice('lf.LF_assessment_assignment_created', 1, ['count' => 1])]);
        $assignment = (int) DB::table('core_assessment_quiz_assignments')->value('id');
        // Nobody chosen: told by the label the form shows, not by the request's key.
        $required = __('validation.required', ['attribute' => __('lf.LF_assessment_registration_students')]);
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/assignments/'.$assignment.'/students', [], self::AJAX)
            ->assertUnprocessable()->assertJsonValidationErrors(['student_ids' => $required]);
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/assignments', ['quiz_id' => $quiz, 'target_type' => 'students', 'student_ids' => [], 'due_at' => '2026-12-31T10:00'], self::AJAX)
            ->assertUnprocessable()->assertJsonValidationErrors(['student_ids' => $required]);
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/assignments/'.$assignment.'/students', ['student_ids' => [$a->id, $b->id]], self::AJAX)
            ->assertCreated()
            ->assertJson(['message' => trans_choice('lf.LF_assessment_assignment_students_added', 1, ['count' => 1]).' '
                .trans_choice('lf.LF_assessment_registration_skipped', 1, ['count' => 1])]);

        // From ADR-0036 D4 no new `granted` row: the giver and the note sit on the assignment.
        $rows = DB::table('core_assessment_quiz_registrations')->orderBy('id')->get();
        $this->assertSame([[$a->id, 'assigned', $assignment, null, 'active', 0], [$b->id, 'assigned', $assignment, null, 'active', 0]],
            $rows->map(fn ($r) => [(int) $r->student_id, $r->source, (int) $r->assignment_id, $r->granted_by, $r->status, (int) $r->attempts_used])->all());
        $this->assertSame(['Lớp sáng', $this->admin->id], [
            DB::table('core_assessment_quiz_assignments')->value('note'), (int) DB::table('core_assessment_quiz_assignments')->value('assigned_by'),
        ]);

        $this->actingAs($this->admin)->get(self::ADMIN.'/registrations')->assertOk()
            ->assertSee('data-assessment-section="registrations"', false)
            ->assertSeeText('An')->assertSeeText('TOPIK 01')->assertSeeText('0 / 3')
            ->assertSeeText(__('lf.LF_assessment_registration_source_assigned'))
            ->assertSeeText(__('lf.LF_assessment_registration_status_active'))
            ->assertSee('assignments/create', false)
            ->assertSee('assignments/'.$assignment, false);
        $this->actingAs($this->admin)->get(self::ADMIN.'/quizzes/'.$quiz)->assertOk()
            ->assertSeeText(trans_choice('lf.LF_assessment_registration_active_count', 2, ['count' => 2]))
            ->assertSee('assignments/create?quiz_id='.$quiz, false);
        $this->actingAs($this->admin)->get(self::ADMIN.'/registrations/create', self::AJAX)->assertNotFound();
    }

    public function test_only_published_quizzes_and_active_students_of_the_tenant_can_be_given(): void
    {
        $draft = $this->quiz($this->admin, 'Nháp');
        $published = $this->publishedQuiz($this->admin, 'Đã xuất bản');
        $student = $this->createUser($this->customerId, 'student');
        $inactive = $this->createUser($this->customerId, 'student', 'Ngừng', 'inactive');
        $teacherUser = $this->createUser($this->customerId, 'teacher');
        $foreign = $this->createUser($this->createTenant('tenant-b'), 'student');

        $this->grant($draft, [$student->id])->assertUnprocessable()->assertJsonValidationErrors(['quiz_id']);
        foreach ([$inactive, $teacherUser, $foreign] as $wrong) {
            $this->grant($published, [$student->id, $wrong->id])->assertUnprocessable()->assertJsonValidationErrors(['student_ids']);
        }
        $this->grant($published, [])->assertUnprocessable()->assertJsonValidationErrors(['student_ids']);

        DB::table('core_assessment_quizzes')->where('id', $published)->update(['status' => 'archived']);
        $this->grant($published, [$student->id])->assertUnprocessable()->assertJsonValidationErrors(['quiz_id']);
        $this->assertSame(0, DB::table('core_assessment_quiz_registrations')->count());

        $this->actingAs($this->admin)->get(self::ADMIN.'/assignments/create', self::AJAX)->assertOk()
            ->assertDontSeeText('Nháp')->assertDontSeeText('Ngừng');
    }

    public function test_cancel_keeps_the_row_and_allows_giving_again(): void
    {
        $quiz = $this->publishedQuiz($this->admin);
        $student = $this->createUser($this->customerId, 'student');
        $this->grant($quiz, [$student->id])->assertCreated();
        $id = (int) DB::table('core_assessment_quiz_registrations')->value('id');

        $this->actingAs($this->admin)->deleteJson(self::ADMIN.'/registrations', ['ids' => [$id]], self::AJAX)->assertOk()
            ->assertJson(['message' => trans_choice('lf.LF_assessment_registration_cancelled', 1, ['count' => 1])]);
        $row = DB::table('core_assessment_quiz_registrations')->find($id);
        $this->assertSame(['cancelled', $this->admin->id], [$row->status, (int) $row->cancelled_by]);
        $this->assertNotNull($row->cancelled_at);

        // Cancelling again is refused; giving the quiz again makes a fresh active registration.
        $this->actingAs($this->admin)->deleteJson(self::ADMIN.'/registrations', ['ids' => [$id]], self::AJAX)->assertStatus(409);
        $this->grant($quiz, [$student->id])->assertCreated();
        $this->assertSame(['cancelled', 'active'], DB::table('core_assessment_quiz_registrations')->orderBy('id')->pluck('status')->all());
    }

    public function test_index_filters_by_student_quiz_source_and_status(): void
    {
        $q1 = $this->publishedQuiz($this->admin, 'Đề Một');
        $q2 = $this->publishedQuiz($this->admin, 'Đề Hai');
        $an = $this->createUser($this->customerId, 'student', 'Nguyễn An');
        $binh = $this->createUser($this->customerId, 'student', 'Trần Bình');
        $this->grant($q1, [$an->id])->assertCreated();
        $this->grant($q2, [$binh->id])->assertCreated();
        DB::table('core_assessment_quiz_registrations')->where('student_id', $binh->id)->update([
            'source' => 'self_registered', 'granted_by' => null, 'assignment_id' => null,
        ]);

        $this->actingAs($this->admin)->get(self::ADMIN.'/registrations?keyword='.urlencode('Bình'))->assertOk()
            ->assertSeeText('Trần Bình')->assertDontSeeText('Nguyễn An');
        $this->actingAs($this->admin)->get(self::ADMIN.'/registrations?quiz_id='.$q1)->assertOk()
            ->assertSeeText('Nguyễn An')->assertDontSeeText('Trần Bình');
        $this->actingAs($this->admin)->get(self::ADMIN.'/registrations?source=self_registered')->assertOk()
            ->assertSeeText('Trần Bình')->assertDontSeeText('Nguyễn An');
        $this->actingAs($this->admin)->get(self::ADMIN.'/registrations?status=cancelled')->assertOk()
            ->assertSeeText(__('lf.LF_assessment_registration_filter_empty'));
    }

    public function test_teachers_give_and_see_only_registrations_of_their_own_quizzes(): void
    {
        $other = $this->createUser($this->customerId, 'teacher');
        $mine = $this->publishedQuiz($this->teacher, 'Đề của tôi');
        $theirs = $this->publishedQuiz($other, 'Đề người khác');
        $an = $this->createUser($this->customerId, 'student', 'Học viên An');
        $binh = $this->createUser($this->customerId, 'student', 'Học viên Bình');

        $this->teachingCohort($this->teacher, [$an]);
        $this->teachingCohort($other, [$binh]);
        $this->grant($mine, [$an->id], null, $this->teacher)->assertCreated();
        $this->grant($theirs, [$an->id], null, $this->teacher)->assertNotFound();
        $this->grant($theirs, [$binh->id], null, $other)->assertCreated();
        $theirRegistration = (int) DB::table('core_assessment_quiz_registrations')->where('quiz_id', $theirs)->value('id');

        $this->actingAs($this->teacher)->get(self::TEACHER.'/registrations')->assertOk()
            ->assertSeeText('Học viên An')->assertDontSeeText('Học viên Bình');
        $this->actingAs($this->teacher)->get(self::TEACHER.'/assignments/create', self::AJAX)->assertOk()
            ->assertSeeText('Đề của tôi')->assertDontSeeText('Đề người khác');
        $this->actingAs($this->teacher)->deleteJson(self::TEACHER.'/registrations', ['ids' => [$theirRegistration]], self::AJAX)->assertNotFound();
        $this->assertSame('active', DB::table('core_assessment_quiz_registrations')->where('id', $theirRegistration)->value('status'));

        $this->actingAs($this->admin)->get(self::ADMIN.'/registrations')->assertOk()
            ->assertSeeText('Học viên An')->assertSeeText('Học viên Bình');
    }

    public function test_the_quiz_author_cannot_cancel_registrations_of_a_lượt_giao_someone_else_gave(): void
    {
        $quiz = $this->publishedQuiz($this->teacher, 'Đề giáo viên');
        $an = $this->createUser($this->customerId, 'student', 'Học viên An');
        $binh = $this->createUser($this->customerId, 'student', 'Học viên Bình');
        $chi = $this->createUser($this->customerId, 'student', 'Học viên Chi');
        $this->grant($quiz, [$an->id])->assertCreated();
        $this->teachingCohort($this->teacher, [$binh]);
        $this->grant($quiz, [$binh->id], null, $this->teacher)->assertCreated();
        $byAdmin = (int) DB::table('core_assessment_quiz_registrations')->where('student_id', $an->id)->value('id');
        $byTeacher = (int) DB::table('core_assessment_quiz_registrations')->where('student_id', $binh->id)->value('id');
        $self = DB::table('core_assessment_quiz_registrations')->insertGetId([
            'customer_id' => $this->customerId, 'quiz_id' => $quiz, 'student_id' => $chi->id, 'source' => 'self_registered',
            'status' => 'active', 'registered_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        // The author sees all three, but the one an admin gave is locked with the reason.
        $this->actingAs($this->teacher)->get(self::TEACHER.'/registrations')->assertOk()
            ->assertSeeText('Học viên An')->assertSee('data-tooltip="'.e(__('lf.LF_assessment_registration_cancel_not_assigner')).'"', false)
            ->assertSee('value="'.$byTeacher.'"', false)->assertSee('value="'.$self.'"', false)
            ->assertDontSee('data-ui-bulk-item value="'.$byAdmin.'"', false);
        $this->actingAs($this->teacher)->deleteJson(self::TEACHER.'/registrations', ['ids' => [$byTeacher, $byAdmin]], self::AJAX)
            ->assertStatus(409)->assertJsonFragment(['message' => '«Học viên An · Đề giáo viên» — '.__('lf.LF_assessment_registration_cancel_not_assigner')]);
        $this->assertSame(['active', 'active'], DB::table('core_assessment_quiz_registrations')->whereIn('id', [$byAdmin, $byTeacher])->pluck('status')->all());

        // Their own Lượt giao and a self-registration to their quiz are theirs to cancel; the admin cancels any.
        $this->actingAs($this->teacher)->deleteJson(self::TEACHER.'/registrations', ['ids' => [$byTeacher, $self]], self::AJAX)->assertOk();
        $this->actingAs($this->admin)->deleteJson(self::ADMIN.'/registrations', ['ids' => [$byAdmin]], self::AJAX)->assertOk();
        $this->assertSame(3, DB::table('core_assessment_quiz_registrations')->where('status', 'cancelled')->count());
    }

    public function test_a_teacher_who_gave_a_shared_quiz_sees_and_cancels_the_registrations_of_that_lượt_giao(): void
    {
        // ADR-0036 Amendment 1.17: the giver of a đề chung sees the students they picked, and only those.
        $shared = $this->publishedQuiz($this->admin, 'Đề chung');
        $an = $this->createUser($this->customerId, 'student', 'Học viên An');
        $binh = $this->createUser($this->customerId, 'student', 'Học viên Bình');
        $this->teachingCohort($this->teacher, [$an]);
        $this->grant($shared, [$an->id], null, $this->teacher)->assertCreated();
        $this->grant($shared, [$binh->id])->assertCreated();
        $mine = (int) DB::table('core_assessment_quiz_registrations')->where('student_id', $an->id)->value('id');
        $admins = (int) DB::table('core_assessment_quiz_registrations')->where('student_id', $binh->id)->value('id');

        $this->actingAs($this->teacher)->get(self::TEACHER.'/registrations')->assertOk()
            ->assertSeeText('Học viên An')->assertDontSeeText('Học viên Bình')
            ->assertSee('data-ui-bulk-item value="'.$mine.'"', false)
            ->assertSee('<option value="'.$shared.'"', false)
            // The đề chung is not theirs to open: its title is not a link to the quiz page.
            ->assertDontSee('/teacher/assessments/quizzes/'.$shared.'"', false);
        $this->actingAs($this->teacher)->deleteJson(self::TEACHER.'/registrations', ['ids' => [$admins]], self::AJAX)->assertNotFound();
        $this->actingAs($this->teacher)->deleteJson(self::TEACHER.'/registrations', ['ids' => [$mine]], self::AJAX)->assertOk();
        $this->assertSame(['cancelled', 'active'], DB::table('core_assessment_quiz_registrations')->whereIn('id', [$mine, $admins])->orderBy('id')->pluck('status')->all());
    }

    public function test_another_tenant_and_students_cannot_reach_registrations(): void
    {
        $quiz = $this->publishedQuiz($this->admin);
        $student = $this->createUser($this->customerId, 'student', 'Học viên A');
        $this->grant($quiz, [$student->id])->assertCreated();
        $id = (int) DB::table('core_assessment_quiz_registrations')->value('id');
        $otherAdmin = $this->createUser($this->createTenant('tenant-b'), 'customer_admin');
        $base = 'https://tenant-b.localhost/admin/assessments/registrations';

        $this->actingAs($otherAdmin)->get($base)->assertOk()->assertDontSeeText('Học viên A');
        $this->actingAs($otherAdmin)->deleteJson($base, ['ids' => [$id]], self::AJAX)->assertNotFound();
        $this->actingAs($otherAdmin)->postJson('https://tenant-b.localhost/admin/assessments/assignments', ['quiz_id' => $quiz, 'target_type' => 'students', 'student_ids' => [$student->id]], self::AJAX)->assertNotFound();

        $this->actingAs($student)->get(self::ADMIN.'/registrations')->assertForbidden();
        $this->actingAs($student)->postJson(self::TEACHER.'/assignments', ['quiz_id' => $quiz, 'target_type' => 'students', 'student_ids' => [$student->id]], self::AJAX)->assertForbidden();
        $this->assertSame(1, DB::table('core_assessment_quiz_registrations')->count());
    }

    // ---- fixtures ----

    /**
     * @param  list<int>  $studentIds
     */
    private function grant(int $quizId, array $studentIds, ?string $note = null, ?User $user = null): TestResponse
    {
        $user ??= $this->admin;
        $base = $user->role === 'customer_admin' ? self::ADMIN : self::TEACHER;

        return $this->actingAs($user)->postJson($base.'/assignments', $this->closingFor($quizId) + array_filter([
            'quiz_id' => $quizId, 'target_type' => 'students', 'student_ids' => $studentIds, 'note' => $note,
        ], fn ($value) => $value !== null), self::AJAX);
    }

    private function quiz(User $user, string $title = 'Đề mẫu', int $attempts = 1): int
    {
        $base = $user->role === 'customer_admin' ? self::ADMIN : self::TEACHER;
        $this->actingAs($user)->postJson($base.'/quizzes', [
            'title' => $title, 'assessment_type' => 'exam', 'duration_minutes' => '60', 'max_attempts' => (string) $attempts, 'show_result_mode' => 'after_grading',
        ], self::AJAX)->assertCreated();

        return (int) DB::table('core_assessment_quizzes')->max('id');
    }

    private function publishedQuiz(User $user, string $title = 'Đề mẫu', int $attempts = 1): int
    {
        $base = $user->role === 'customer_admin' ? self::ADMIN : self::TEACHER;
        $quiz = $this->quiz($user, $title, $attempts);
        $this->actingAs($user)->postJson($base.'/questions', [
            'question_type' => 'essay', 'default_points' => '1', 'status' => 'published', 'prompt' => 'Viết đoạn văn',
        ], self::AJAX)->assertCreated();
        $question = (int) DB::table('core_assessment_questions')->max('id');
        $section = (int) DB::table('core_assessment_quiz_sections')->where('quiz_id', $quiz)->value('id');
        $this->actingAs($user)->postJson($base.'/quizzes/'.$quiz.'/questions', ['quiz_section_id' => $section, 'question_ids' => [$question]], self::AJAX)
            ->assertCreated();
        $this->actingAs($user)->post($base.'/quizzes/'.$quiz.'/publish')->assertSessionHasNoErrors();
        // An admin's quiz here is a đề chung: shared with every teacher (ADR-0041 D9).
        if ($user->role === 'customer_admin') {
            $this->actingAs($user)->putJson($base.'/quizzes/share', ['scope' => 'selected', 'ids' => [$quiz], 'share_scope' => 'all_teachers'], self::AJAX)->assertOk();
        }

        return $quiz;
    }

    private function createTenant(string $slug): int
    {
        return DB::table('saas_customers')->insertGetId([
            'name' => $slug, 'slug' => $slug, 'subdomain' => $slug, 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function createUser(int $customerId, string $role, ?string $name = null, string $status = 'active'): User
    {
        return User::forceCreate([
            'customer_id' => $customerId,
            'name' => $name ?? ucfirst(str_replace('_', ' ', $role)).' '.uniqid(),
            'email' => $role.'-'.$customerId.'-'.uniqid().'@example.test',
            'password' => Hash::make('password123'),
            'role' => $role,
            'status' => $status,
            'email_verified_at' => now(),
        ]);
    }
}
