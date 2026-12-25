<?php

use App\Http\Controllers\Admin\OrganizationController;
use App\Http\Controllers\Admin\ProfileController as AdminProfileController;
use App\Http\Controllers\Admin\TenantLogoController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Assessment\AssessmentLearnerController;
use App\Http\Controllers\CourseCohortController;
use App\Http\Controllers\CustomerRegisterController;
use App\Http\Controllers\FallbackController;
use App\Http\Controllers\LearnerCourseFavoriteController;
use App\Http\Controllers\LearnerMyLearningController;
use App\Http\Controllers\LiveClassAttendanceCheckInController;
use App\Http\Controllers\LiveClassAttendanceEntryController;
use App\Http\Controllers\LiveClassSessionOperationsController;
use App\Http\Controllers\LiveClassWhiteboardController;
use App\Http\Controllers\LiveClassWhiteboardSyncController;
use App\Http\Controllers\MediaFileController;
use App\Http\Controllers\MediaFileDeliveryController;
use App\Http\Controllers\PublicSiteController;
use App\Http\Controllers\RoleProfileController;
use App\Http\Controllers\StudentNotificationController;
use App\Http\Controllers\TeacherCohortAttendanceController;
use App\Http\Controllers\TeacherCohortJudgmentController;
use App\Http\Controllers\TeacherPermissionGroupController;
use App\Http\Controllers\TenantWebsiteController;
use App\Http\Controllers\UserAvatarController;
use App\Support\TenantContext;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Root Domain Public Pages
|--------------------------------------------------------------------------
| Domain gốc: localhost / learnforge.vn
| Chỉ dùng cho landing, features, pricing, services, about, register customer.
| Không dùng cho login/logout/dashboard hoặc các back office theo role.
|--------------------------------------------------------------------------
*/

Route::post('/language/{locale}', function (string $locale) {
    session(['locale' => $locale]);

    return redirect()->back();
})->middleware('tenant')
    ->whereIn('locale', ['vi', 'en'])
    ->name('language.update');

Route::middleware(['tenant', 'root.domain'])->group(function () {
    Route::get('/features', [PublicSiteController::class, 'features'])
        ->name('public.features');

    Route::get('/pricing', [PublicSiteController::class, 'pricing'])
        ->name('public.pricing');

    Route::get('/register-customer', [CustomerRegisterController::class, 'show'])
        ->name('customer.register');

    Route::post('/register-customer', [CustomerRegisterController::class, 'store'])
        ->middleware('throttle:5,1')
        ->name('customer.register.store');

    Route::get('/register-customer/done', [CustomerRegisterController::class, 'done'])
        ->name('customer.register.done');
});

/*
|--------------------------------------------------------------------------
| Tenant Auth Routes
|--------------------------------------------------------------------------
| Đây là frontend giao diện "người dùng/ học viên" của mỗi Tenant
|--------------------------------------------------------------------------
*/

Route::middleware(['tenant'])->group(function () {
    Route::get('/media/files/{mediaFile}/signed', [MediaFileDeliveryController::class, 'show'])
        ->middleware('signed')
        ->name('media.files.signed');
    // Board PDF of an Office document (LF-Media § Whiteboard Rendering Exception).
    Route::get('/media/files/{mediaFile}/variants/{variant}/signed', [MediaFileDeliveryController::class, 'variant'])
        ->whereNumber(['mediaFile', 'variant'])
        ->middleware('signed')
        ->name('media.variants.signed');
    // Derived content of a Media (region/formula crop, caption file, variant): host-bound like the routes above (LF-Media § Signed Delivery).
    Route::get('/media/files/{mediaFile}/derived/{kind}/{derived}/signed', [MediaFileDeliveryController::class, 'derived'])
        ->whereNumber(['mediaFile', 'derived'])->whereIn('kind', ['region', 'formula', 'caption', 'variant'])
        ->middleware('signed')
        ->name('media.derived.signed');

    Route::get('/', [TenantWebsiteController::class, 'home'])
        ->name('public.home');

    Route::get('/courses', [TenantWebsiteController::class, 'courses'])
        ->name('tenant.courses.index');

    Route::get('/courses/{slug}', [TenantWebsiteController::class, 'course'])
        ->name('tenant.courses.show');

    // Kiểm tra (ADR-0025 D2): quizzes open for registration; introductions only, no questions or answers.
    Route::get('/assessments', [AssessmentLearnerController::class, 'index'])
        ->name('tenant.assessments');

    Route::get('/services', [TenantWebsiteController::class, 'services'])
        ->name('public.services');

    Route::get('/teachers', [TenantWebsiteController::class, 'teachers'])
        ->name('tenant.teachers');

    Route::get('/about', [TenantWebsiteController::class, 'about'])
        ->name('public.about');

    Route::get('/contact', [TenantWebsiteController::class, 'contact'])
        ->name('tenant.contact');

    Route::delete('/profile', fn () => abort(404));

    require __DIR__.'/auth.php';
});

/*
|--------------------------------------------------------------------------
| Authenticated Tenant Routes
|--------------------------------------------------------------------------
*/

Route::middleware([
    'tenant',
    'auth',
    'verified',
    'tenant.user',
    'role:customer_admin,teacher,student',
])->group(function () {
    Route::get('/dashboard', function () {
        return redirect()->route(match (auth()->user()->role) {
            'customer_admin' => 'admin.dashboard',
            'teacher' => 'teacher.dashboard',
            'student' => 'student.courses.index',
            default => abort(403, 'You do not have permission to access this application.'),
        });
    })->name('dashboard');

});

// The ids of the Khóa học menu are whole numbers: any other value is an address that does not exist (404).
$courseMenuIds = array_fill_keys([
    'id', 'templateId', 'versionId', 'sectionId', 'lessonId', 'activityId', 'assignmentId', 'mappingId', 'intentId',
    'productId', 'itemId', 'relationId', 'mediaFileId', 'framework', 'definition', 'version', 'node',
], '[0-9]{1,18}');

/*
|--------------------------------------------------------------------------
| Admin Area
|--------------------------------------------------------------------------
*/

Route::middleware([
    'tenant',
    'auth',
    'verified',
    'tenant.user',
    'role:customer_admin',
])->prefix('admin')->name('admin.')->group(function () use ($courseMenuIds) {
    Route::get('/', function () {
        return view('admin.dashboard', [
            'tenant' => TenantContext::customer(),
        ]);
    })->name('dashboard');

    Route::get('/organization', [OrganizationController::class, 'edit'])
        ->name('organization.edit');

    Route::patch('/organization', [OrganizationController::class, 'update'])
        ->name('organization.update');

    // Logo của trung tâm (ADR-0045): the tenant of the address, no id in the route.
    Route::post('/organization/logo', [TenantLogoController::class, 'update'])->name('organization.logo.update');
    Route::delete('/organization/logo', [TenantLogoController::class, 'destroy'])->name('organization.logo.destroy');

    Route::get('/my-account', [AdminProfileController::class, 'edit'])
        ->name('my-account.edit');

    Route::patch('/my-account', [AdminProfileController::class, 'update'])
        ->name('my-account.update');

    Route::get('/my-account/password', [AdminProfileController::class, 'editPassword'])
        ->name('my-account.password.edit');

    Route::patch('/my-account/password', [AdminProfileController::class, 'updatePassword'])
        ->name('my-account.password.update');

    // Ảnh đại diện (ADR-0044): the signed-in account's own, nobody else's.
    Route::post('/my-account/avatar', [UserAvatarController::class, 'update'])->name('my-account.avatar.update');
    Route::delete('/my-account/avatar', [UserAvatarController::class, 'destroy'])->name('my-account.avatar.destroy');

    Route::get('/users', [UserController::class, 'index'])
        ->name('users.index');

    Route::get('/users/export', [UserController::class, 'export'])
        ->name('users.export');

    Route::get('/users/create', [UserController::class, 'create'])
        ->name('users.create');

    Route::post('/users', [UserController::class, 'store'])
        ->name('users.store');

    Route::get('/users/{id}/edit', [UserController::class, 'edit'])
        ->name('users.edit');

    Route::get('/users/{id}/password', [UserController::class, 'editPassword'])
        ->name('users.password.edit');

    Route::put('/users/{id}', [UserController::class, 'update'])
        ->name('users.update');

    Route::post('/users/{id}/toggle-status', [UserController::class, 'toggleStatus'])
        ->name('users.toggle-status');

    // The owner hands the role to another active admin (ADR-0033 D2).
    Route::post('/users/{id}/transfer-ownership', [UserController::class, 'transferOwnership'])
        ->whereNumber('id')->name('users.transfer-ownership');

    // Phân quyền: the teachers' permission groups (ADR-0033 D4–D5).
    Route::get('/teacher-permissions', [TeacherPermissionGroupController::class, 'index'])->name('teacher-permissions.index');
    Route::post('/teacher-permissions', [TeacherPermissionGroupController::class, 'store'])->name('teacher-permissions.store');
    Route::put('/teacher-permissions/{group}', [TeacherPermissionGroupController::class, 'update'])
        ->whereNumber('group')->name('teacher-permissions.update');
    Route::delete('/teacher-permissions/{group}', [TeacherPermissionGroupController::class, 'destroy'])
        ->whereNumber('group')->name('teacher-permissions.destroy');
    Route::put('/teacher-permissions/{group}/teachers', [TeacherPermissionGroupController::class, 'assign'])
        ->whereNumber('group')->name('teacher-permissions.assign');

    Route::where($courseMenuIds)->group(function (): void {
        $registerCourseProductRoutes = true;
        $registerCourseTemplateLifecycleRoutes = true;
        require __DIR__.'/modules/course.php';
        require __DIR__.'/modules/media.php';
        require __DIR__.'/modules/learning.php';
    });
    require __DIR__.'/modules/assessment.php';
});

/*
|--------------------------------------------------------------------------
| Teacher Area
|--------------------------------------------------------------------------
*/

Route::middleware([
    'tenant',
    'auth',
    'verified',
    'tenant.user',
    'role:teacher',
])->prefix('teacher')->name('teacher.')->group(function () use ($courseMenuIds) {
    Route::get('/', function () {
        return view('teacher.dashboard');
    })->name('dashboard');

    Route::get('/profile', [RoleProfileController::class, 'editTeacher'])
        ->name('profile.edit');

    Route::patch('/profile', [RoleProfileController::class, 'updateTeacher'])
        ->name('profile.update');

    Route::get('/profile/password', [RoleProfileController::class, 'editTeacherPassword'])
        ->name('profile.password.edit');

    Route::patch('/profile/password', [RoleProfileController::class, 'updateTeacherPassword'])
        ->name('profile.password.update');

    Route::post('/profile/avatar', [UserAvatarController::class, 'update'])->name('profile.avatar.update');
    Route::delete('/profile/avatar', [UserAvatarController::class, 'destroy'])->name('profile.avatar.destroy');

    // Teacher Judgment surface (Course Scope Amendment, 2026-10-11).
    Route::get('/cohorts', [TeacherCohortJudgmentController::class, 'index'])->name('cohorts.index');
    Route::get('/cohorts/{cohort}/judgments', [TeacherCohortJudgmentController::class, 'show'])->whereNumber('cohort')->name('cohorts.show');
    Route::post('/cohorts/{cohort}/judgments', [TeacherCohortJudgmentController::class, 'store'])->whereNumber('cohort')->name('cohorts.judgments.store');
    // Manual attendance by the Cohort's teachers (ADR-0002 § Attendance Policy And Recording Amendment, part B).
    Route::get('/cohorts/{cohort}/attendance', [TeacherCohortAttendanceController::class, 'show'])->whereNumber('cohort')->name('cohorts.attendance');
    Route::put('/cohorts/{cohort}/sessions/{session}/attendance', [TeacherCohortAttendanceController::class, 'save'])
        ->whereNumber(['cohort', 'session'])->middleware('teacher.may:class.operate')->name('cohorts.attendance.save');

    // A class's primary teacher manages it on the admin's class pages (ADR-0033 D7). Deleting needs class.delete;
    // the controllers check the class scope.
    Route::delete('/course-cohorts', [CourseCohortController::class, 'bulkDestroy'])
        ->middleware('teacher.may:class.delete')->name('course-cohorts.bulk-destroy');
    Route::middleware('teacher.may:class.manage')->group(__DIR__.'/modules/course-cohort-manage.php');

    // Live Sessions and their Whiteboard (ADR-0002 § LiveClass Whiteboard Amendment).
    Route::get('/live-sessions', [LiveClassWhiteboardController::class, 'teacherIndex'])->name('live-sessions.index');
    // The Session's own teachers change its meeting link, room, address and attendance tool (ADR-0002 § Teacher Session Operations Amendment).
    Route::put('/live-sessions/{session}', [LiveClassSessionOperationsController::class, 'teacherUpdate'])->whereNumber('session')
        ->middleware('teacher.may:class.operate')->name('live-sessions.update');
    Route::post('/live-sessions/{session}/start', [LiveClassWhiteboardController::class, 'teacherStart'])->whereNumber('session')->name('live-sessions.start');
    Route::post('/live-sessions/{session}/complete', [LiveClassWhiteboardController::class, 'teacherComplete'])->whereNumber('session')->name('live-sessions.complete');
    Route::get('/live-sessions/{session}/board', [LiveClassWhiteboardController::class, 'teacherBoard'])->whereNumber('session')->name('live-sessions.board');
    Route::get('/live-sessions/{session}/board/materials', [LiveClassWhiteboardController::class, 'teacherMaterials'])->whereNumber('session')->name('live-sessions.board.materials');
    Route::get('/live-sessions/{session}/board/materials/{activity}/url', [LiveClassWhiteboardController::class, 'teacherMaterialUrl'])->whereNumber(['session', 'activity'])->name('live-sessions.board.materials.url');
    // Board sync (ADR-0002 § LiveClass Whiteboard Amendment, Real-time sync): the teacher presents.
    Route::controller(LiveClassWhiteboardSyncController::class)->prefix('/live-sessions/{session}/board')
        ->name('live-sessions.board.')->whereNumber('session')->group(function () {
            Route::get('/state', 'state')->defaults('board_role', 'teacher')->name('state');
            Route::get('/status', 'status')->defaults('board_role', 'teacher')->name('status');
            Route::post('/presence', 'presence')->defaults('board_role', 'teacher')->middleware('throttle:60,1,lf-wb-presence.')->name('presence');
            Route::post('/events', 'events')->defaults('board_role', 'teacher')->middleware('throttle:900,1,lf-wb-events.')->name('events');
            Route::post('/snapshot', 'snapshot')->defaults('board_role', 'teacher')->middleware('throttle:120,1,lf-wb-snapshot.')->name('snapshot');
            Route::post('/release', 'release')->defaults('board_role', 'teacher')->middleware('throttle:60,1,lf-wb-release.')->name('release');
        });
    // Attendance QR code on the board (ADR-0002 § Attendance Check-In Amendment).
    Route::get('/live-sessions/{session}/board/attendance-code', [LiveClassAttendanceCheckInController::class, 'teacherCode'])
        ->whereNumber('session')->middleware('throttle:30,1,lf-wb-attendance-code.')->name('live-sessions.board.attendance-code');

    // Media library for teachers: their own Media and what was shared with them (ADR-0021).
    Route::get('/media', [MediaFileController::class, 'index'])->name('media.index');
    Route::get('/media/picker', [MediaFileController::class, 'picker'])->name('media.picker');
    Route::get('/media/{id}/preview', [MediaFileController::class, 'preview'])->whereNumber('id')->name('media.preview');
    Route::put('/media/{id}/shares', [MediaFileController::class, 'updateShares'])->whereNumber('id')->name('media.shares.update');
    Route::delete('/media/bulk', [MediaFileController::class, 'bulkDestroy'])->name('media.bulk-destroy');

    Route::where($courseMenuIds)->group(function (): void {
        $registerCourseProductRoutes = false;
        $registerCourseTemplateLifecycleRoutes = false;
        $registerTemplateTeacherManagement = false;
        require __DIR__.'/modules/course.php';
    });

    $registerAssessmentCategoryManagement = false;
    require __DIR__.'/modules/assessment.php';
});

/*
|--------------------------------------------------------------------------
| Attendance check-in page opened by the board's QR code
|--------------------------------------------------------------------------
|
| Open without sign-in: a phone that is not signed in yet keeps the code it
| received, then signs in (ADR-0002 § Attendance Check-In Amendment). A whole
| class may share one IP address, hence the high limit.
*/

Route::middleware(['tenant', 'throttle:600,1,lf-checkin-scan.'])->group(function () {
    // The short link inside the QR code: a short URL makes bigger QR cells, readable from the back of the room.
    Route::get('/qr/{session}/{code}', [LiveClassAttendanceCheckInController::class, 'scan'])
        ->whereNumber('session')->where('code', '[0-9a-z]{1,10}\.[A-Za-z0-9_-]{14}')->name('student.live-sessions.check-in.scan');
    Route::get('/my-courses/live-sessions/{session}/check-in', [LiveClassAttendanceCheckInController::class, 'show'])
        ->whereNumber('session')->name('student.live-sessions.check-in');
});

/*
|--------------------------------------------------------------------------
| Student Personalized Experience
|--------------------------------------------------------------------------
*/

Route::middleware([
    'tenant',
    'auth',
    'verified',
    'tenant.user',
    'role:student',
])->group(function () {
    // "Khóa học của tôi": self-paced courses, classes and tests of the learner (read only; LF-Navigation § My Courses).
    Route::get('/my-courses', [LearnerMyLearningController::class, 'index'])
        ->name('student.courses.index');
    Route::get('/my-courses/{enrollment}', [LearnerMyLearningController::class, 'course'])
        ->whereNumber('enrollment')->name('student.courses.show');
    // The sessions to act on now, as a fragment the learner pages refresh once a minute (MK 3.1).
    Route::get('/my-courses/live-sessions/now', [LearnerMyLearningController::class, 'liveSessions'])
        ->middleware('throttle:30,1,lf-learn-live.')->name('student.live-sessions.now');
    Route::get('/my-courses/classes/{cohort}', [LearnerMyLearningController::class, 'cohort'])
        ->whereNumber('cohort')->name('student.courses.classes.show');
    // "Quan tâm" of a Course Product (ADR-0030 D4).
    Route::post('/my-courses/favorites/{product}', [LearnerCourseFavoriteController::class, 'store'])
        ->whereNumber('product')->middleware('throttle:60,1,lf-learn-favorite.')->name('student.courses.favorites.store');
    Route::delete('/my-courses/favorites/{product}', [LearnerCourseFavoriteController::class, 'destroy'])
        ->whereNumber('product')->middleware('throttle:60,1,lf-learn-favorite.')->name('student.courses.favorites.destroy');
    // The lesson page, its Media and progress events (ADR-0030).
    Route::get('/my-courses/{enrollment}/lessons/{lesson}', [LearnerMyLearningController::class, 'lesson'])
        ->whereNumber(['enrollment', 'lesson'])->name('student.courses.lessons.show');
    Route::get('/my-courses/{enrollment}/activities/{activity}/media', [LearnerMyLearningController::class, 'media'])
        ->whereNumber(['enrollment', 'activity'])->middleware('throttle:60,1,lf-learn-media.')->name('student.courses.activities.media');
    Route::post('/my-courses/{enrollment}/activities/{activity}/progress', [LearnerMyLearningController::class, 'progress'])
        ->whereNumber(['enrollment', 'activity'])->middleware('throttle:60,1,lf-learn-progress.')->name('student.courses.activities.progress');
    // A Quiz Activity: start or resume its attempt (ADR-0032).
    Route::post('/my-courses/{enrollment}/activities/{activity}/attempts', [LearnerMyLearningController::class, 'startQuiz'])
        ->whereNumber(['enrollment', 'activity'])->middleware('throttle:30,1,lf-learn-quiz.')->name('student.courses.activities.attempts.store');

    // A learner follows the Whiteboard of a live Session of their Cohort; learners only receive.
    Route::prefix('/my-courses/live-sessions/{session}/board')->name('student.live-sessions.board')
        ->whereNumber('session')->group(function () {
            Route::get('/', [LiveClassWhiteboardController::class, 'studentBoard'])->name('');
            Route::get('/materials', [LiveClassWhiteboardController::class, 'studentMaterials'])->name('.materials');
            Route::get('/materials/{activity}/url', [LiveClassWhiteboardController::class, 'studentMaterialUrl'])
                ->whereNumber('activity')->name('.materials.url');
            Route::get('/state', [LiveClassWhiteboardSyncController::class, 'state'])
                ->defaults('board_role', 'student')->name('.state');
            Route::get('/status', [LiveClassWhiteboardSyncController::class, 'status'])
                ->defaults('board_role', 'student')->name('.status');
        });

    Route::post('/my-courses/live-sessions/{session}/check-in', [LiveClassAttendanceCheckInController::class, 'store'])
        ->whereNumber('session')->middleware('throttle:20,1,lf-checkin-store.')->name('student.live-sessions.check-in.store');
    // The learner's own entries that write Attendance (ADR-0002 § Attendance Policy And Recording Amendment, part B).
    Route::post('/my-courses/live-sessions/{session}/meeting', [LiveClassAttendanceEntryController::class, 'meeting'])
        ->whereNumber('session')->middleware('throttle:20,1,lf-entry-meeting.')->name('student.live-sessions.meeting');
    Route::post('/my-courses/live-sessions/{session}/attend', [LiveClassAttendanceEntryController::class, 'attend'])
        ->whereNumber('session')->middleware('throttle:20,1,lf-entry-attend.')->name('student.live-sessions.attend');

    Route::get('/learning-history', [TenantWebsiteController::class, 'learningHistory'])
        ->name('student.learning-history');

    Route::get('/ai-tutor', [TenantWebsiteController::class, 'aiTutor'])
        ->name('student.ai-tutor');

    // Kiểm tra for students: self-registration, Lịch sử làm bài, taking an attempt and its result (ADR-0025).
    Route::controller(AssessmentLearnerController::class)->prefix('/assessments')->name('student.assessments.')
        ->whereNumber(['id', 'registrationId', 'questionId', 'mediaId'])->group(function () {
            // "Bài kiểm tra của tôi" joined "Bài thi của tôi" (/my-courses?tab=exams, rà UI 2026-12-15): old links lead there.
            Route::get('/my', 'mine')->name('mine');
            Route::get('/registrations/{registrationId}/history', 'history')->name('history');
            Route::post('/{id}/register', 'register')->name('register');
            Route::post('/registrations/{registrationId}/start', 'start')->name('start');
            Route::get('/attempts/{id}', 'show')->name('attempts.show');
            Route::post('/attempts/{id}/answers', 'save')->name('attempts.save');
            Route::post('/attempts/{id}/check', 'check')->name('attempts.check');
            Route::post('/attempts/{id}/plays/{mediaId}', 'play')->middleware('throttle:60,1,lf-asm-play.')->name('attempts.play');
            Route::post('/attempts/{id}/recordings/{questionId}', 'record')->name('attempts.record');
            Route::post('/attempts/{id}/recordings/{questionId}/prepare', 'prepare')->middleware('throttle:60,1,lf-asm-prepare.')->name('attempts.prepare');
            Route::get('/attempts/{id}/media', 'media')->middleware('throttle:30,1,lf-asm-media.')->name('attempts.media');
            Route::get('/attempts/{id}/files/{questionId}', 'files')->name('attempts.files.index');
            Route::post('/attempts/{id}/files/{questionId}', 'attach')->name('attempts.files.store');
            Route::delete('/attempts/{id}/files/{questionId}/{mediaId}', 'detach')->name('attempts.files.destroy');
            Route::post('/attempts/{id}/submit', 'submit')->name('attempts.submit');
            // Rời trang khi thi (ADR-0036 D10.7): the take page of an exam left and shown again.
            Route::post('/attempts/{id}/leaves', 'leave')->middleware('throttle:60,1,lf-asm-leave.')->name('attempts.leave');
            Route::post('/attempts/{id}/leaves/back', 'back')->middleware('throttle:60,1,lf-asm-leave.')->name('attempts.back');
            // Bài thi tổ hợp (ADR-0036 D5): choosing the quizzes of an elective stage, ending the running stage.
            Route::post('/attempts/{id}/stages/{stageId}/choose', 'chooseStage')->whereNumber('stageId')->name('attempts.stages.choose');
            Route::post('/attempts/{id}/stages/{stageId}/submit', 'submitStage')->whereNumber('stageId')->name('attempts.stages.submit');
            Route::post('/attempts/{id}/stages/{stageId}/enter', 'enterStage')->whereNumber('stageId')->name('attempts.stages.enter');
            Route::get('/attempts/{id}/result', 'result')->name('attempts.result');
            // Chặng Nói hẹn giờ (ADR-0038 D3): choosing, changing and cancelling the ca.
            Route::post('/attempts/{id}/interview', 'bookInterview')->middleware('throttle:20,1,lf-asm-interview.')->name('attempts.interview.book');
            Route::delete('/attempts/{id}/interview', 'cancelInterview')->middleware('throttle:20,1,lf-asm-interview.')->name('attempts.interview.cancel');
        });

    // Chuông thông báo (ADR-0037 D3): JSON for the bell of the site header.
    Route::controller(StudentNotificationController::class)->prefix('/notifications')->name('student.notifications.')
        ->group(function () {
            Route::get('/', 'index')->middleware('throttle:60,1,lf-ntf-list.')->name('index');
            Route::get('/count', 'count')->middleware('throttle:30,1,lf-ntf-count.')->name('count');
            Route::post('/read-all', 'readAll')->name('read-all');
            Route::post('/{id}/open', 'open')->whereNumber('id')->name('open');
        });

    Route::get('/profile', [RoleProfileController::class, 'editStudent'])
        ->name('student.profile.edit');

    Route::patch('/profile', [RoleProfileController::class, 'updateStudent'])
        ->name('student.profile.update');

    Route::patch('/profile/password', [RoleProfileController::class, 'updateStudentPassword'])
        ->name('student.profile.password.update');

    Route::post('/profile/avatar', [UserAvatarController::class, 'update'])->name('student.profile.avatar.update');
    Route::delete('/profile/avatar', [UserAvatarController::class, 'destroy'])->name('student.profile.avatar.destroy');
});

/*
|--------------------------------------------------------------------------
| Fallback
|--------------------------------------------------------------------------
| Unmatched URLs run through the web middleware and tenant resolution so the
| 404 page is drawn in the right area: admin/teacher shell, tenant website or
| LearnForge root (App\Support\ErrorPageArea). Every method is caught so an
| unknown POST stays 404; the action itself only raises 404/405, hence no CSRF.
|--------------------------------------------------------------------------
*/

Route::match(Router::$verbs, '{fallbackPlaceholder}', FallbackController::class)
    ->where('fallbackPlaceholder', '.*')
    ->fallback()
    ->middleware('tenant')
    ->withoutMiddleware(ValidateCsrfToken::class);
