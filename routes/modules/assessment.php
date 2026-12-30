<?php

use App\Http\Controllers\Assessment\AssessmentAssignmentController;
use App\Http\Controllers\Assessment\AssessmentCaptureController;
use App\Http\Controllers\Assessment\AssessmentCategoryController;
use App\Http\Controllers\Assessment\AssessmentCompositeController;
use App\Http\Controllers\Assessment\AssessmentInterviewController;
use App\Http\Controllers\Assessment\AssessmentKeyCorrectionController;
use App\Http\Controllers\Assessment\AssessmentLearnerController;
use App\Http\Controllers\Assessment\AssessmentPassageController;
use App\Http\Controllers\Assessment\AssessmentQuestionController;
use App\Http\Controllers\Assessment\AssessmentQuestionImportController;
use App\Http\Controllers\Assessment\AssessmentQuizBuilderController;
use App\Http\Controllers\Assessment\AssessmentQuizController;
use App\Http\Controllers\Assessment\AssessmentRegistrationController;
use App\Http\Controllers\Assessment\AssessmentResultController;
use App\Http\Controllers\Assessment\AssessmentRubricController;
use App\Http\Controllers\Assessment\AssessmentWorkspaceController;
use Illuminate\Support\Facades\Route;

/*
| Module Kiểm tra (ADR-0025 D2). Required inside the admin and teacher groups, so the
| prefix, name and middleware come from the caller. Categories are admin-only
| (LF-Core-Assessment, Roles And Experience); teachers only pick them.
|
| Sub-items not built yet render a placeholder page; each moves to its own controller
| when that sub-item is built.
*/

$assessmentCategoryManagement = $registerAssessmentCategoryManagement ?? true;
$assessmentPlaceholders = array_diff(
    AssessmentWorkspaceController::sectionsFor($assessmentCategoryManagement),
    ['categories', 'questions', 'passages', 'rubrics', 'quizzes', 'registrations', 'results'],
);

Route::prefix('assessments')->name('assessments.')->group(function () use ($assessmentCategoryManagement, $assessmentPlaceholders): void {
    Route::get('/', [AssessmentWorkspaceController::class, 'home'])->name('home');

    if ($assessmentCategoryManagement) {
        Route::get('/categories', [AssessmentCategoryController::class, 'index'])->name('categories.index');
        Route::get('/categories/create', [AssessmentCategoryController::class, 'create'])->name('categories.create');
        Route::post('/categories', [AssessmentCategoryController::class, 'store'])->name('categories.store');
        Route::delete('/categories', [AssessmentCategoryController::class, 'bulkDestroy'])->name('categories.bulk-destroy');
        Route::get('/categories/{id}/edit', [AssessmentCategoryController::class, 'edit'])->whereNumber('id')->name('categories.edit');
        Route::put('/categories/{id}', [AssessmentCategoryController::class, 'update'])->whereNumber('id')->name('categories.update');
        Route::post('/categories/{id}/toggle-status', [AssessmentCategoryController::class, 'toggleStatus'])->whereNumber('id')->name('categories.toggle-status');
    }

    // Soạn và giao đề (ADR-0033 D3 `assessment.authoring`): questions, passages, rubrics, quizzes and registrations.
    Route::middleware('teacher.may:assessment.authoring')->group(function (): void {
        // Admins manage every question of the tenant, teachers their own (the service scopes each query).
        Route::get('/questions', [AssessmentQuestionController::class, 'index'])->name('questions.index');
        Route::get('/questions/create', [AssessmentQuestionController::class, 'create'])->name('questions.create');
        Route::post('/questions', [AssessmentQuestionController::class, 'store'])->name('questions.store');
        Route::delete('/questions', [AssessmentQuestionController::class, 'bulkDestroy'])->name('questions.bulk-destroy');
        // Nhập / Xuất Excel câu hỏi: popup, import (all rows or none), the template file and export in the same columns.
        Route::get('/questions/import', [AssessmentQuestionImportController::class, 'create'])->name('questions.import.create');
        Route::post('/questions/import', [AssessmentQuestionImportController::class, 'store'])->name('questions.import.store');
        Route::get('/questions/import/template', [AssessmentQuestionImportController::class, 'template'])->name('questions.import.template');
        Route::get('/questions/export', [AssessmentQuestionImportController::class, 'export'])->name('questions.export');
        Route::get('/questions/{id}/edit', [AssessmentQuestionController::class, 'edit'])->whereNumber('id')->name('questions.edit');
        Route::put('/questions/{id}', [AssessmentQuestionController::class, 'update'])->whereNumber('id')->name('questions.update');
        // Ngân hàng chung (ADR-0040): Dùng chung hàng loạt (D2.3) and Nhân bản câu (D5.1).
        Route::get('/questions/share', [AssessmentQuestionController::class, 'shareDialog'])->name('questions.share.create');
        Route::put('/questions/share', [AssessmentQuestionController::class, 'share'])->name('questions.share.store');
        Route::post('/questions/{id}/copy', [AssessmentQuestionController::class, 'copy'])->whereNumber('id')->name('questions.copy');
        // Câu tương đương (ADR-0042 D3): create, attach, detach.
        Route::post('/questions/{id}/variants', [AssessmentQuestionController::class, 'storeVariant'])->whereNumber('id')->name('questions.variants.store');
        Route::get('/questions/{id}/variants/attach', [AssessmentQuestionController::class, 'attachVariantsDialog'])->whereNumber('id')->name('questions.variants.attach.create');
        Route::post('/questions/{id}/variants/attach', [AssessmentQuestionController::class, 'attachVariants'])->whereNumber('id')->name('questions.variants.attach');
        Route::post('/questions/{id}/detach', [AssessmentQuestionController::class, 'detachVariant'])->whereNumber('id')->name('questions.variants.detach');
        // Xem trước văn bản có đánh dấu (ADR-0036 D7) for the question and passage editors: the server renders it once.
        Route::post('/markup-preview', [AssessmentQuestionController::class, 'preview'])->name('markup-preview');

        Route::get('/passages', [AssessmentPassageController::class, 'index'])->name('passages.index');
        Route::get('/passages/create', [AssessmentPassageController::class, 'create'])->name('passages.create');
        Route::post('/passages', [AssessmentPassageController::class, 'store'])->name('passages.store');
        Route::delete('/passages', [AssessmentPassageController::class, 'bulkDestroy'])->name('passages.bulk-destroy');
        Route::get('/passages/{id}', [AssessmentPassageController::class, 'show'])->whereNumber('id')->name('passages.show');
        Route::get('/passages/{id}/edit', [AssessmentPassageController::class, 'edit'])->whereNumber('id')->name('passages.edit');
        // Ngữ liệu tương đương (ADR-0042 D3): create, attach, detach.
        Route::post('/passages/{id}/variants', [AssessmentPassageController::class, 'storeVariant'])->whereNumber('id')->name('passages.variants.store');
        Route::get('/passages/{id}/variants/attach', [AssessmentPassageController::class, 'attachVariantsDialog'])->whereNumber('id')->name('passages.variants.attach.create');
        Route::post('/passages/{id}/variants/attach', [AssessmentPassageController::class, 'attachVariants'])->whereNumber('id')->name('passages.variants.attach');
        Route::post('/passages/{id}/detach', [AssessmentPassageController::class, 'detachVariant'])->whereNumber('id')->name('passages.variants.detach');
        Route::put('/passages/{id}', [AssessmentPassageController::class, 'update'])->whereNumber('id')->name('passages.update');
        // Xuất Excel of the Ngữ liệu list: passages with their questions, in the import columns (Nhập uses questions.import).
        Route::get('/passages/export', [AssessmentPassageController::class, 'export'])->name('passages.export');
        Route::get('/passages/share', [AssessmentPassageController::class, 'shareDialog'])->name('passages.share.create');
        Route::put('/passages/share', [AssessmentPassageController::class, 'share'])->name('passages.share.store');
        Route::post('/passages/{id}/questions/{questionId}/move', [AssessmentPassageController::class, 'moveQuestion'])
            ->whereNumber(['id', 'questionId'])->name('passages.questions.move');

        // Tiêu chí chấm (ADR-0026): admins manage every rubric, teachers their own and use the admins' too.
        Route::get('/rubrics', [AssessmentRubricController::class, 'index'])->name('rubrics.index');
        Route::get('/rubrics/create', [AssessmentRubricController::class, 'create'])->name('rubrics.create');
        Route::post('/rubrics', [AssessmentRubricController::class, 'store'])->name('rubrics.store');
        Route::delete('/rubrics', [AssessmentRubricController::class, 'bulkDestroy'])->name('rubrics.bulk-destroy');
        // Chia sẻ ba mức (ADR-0041 D9).
        // Nhập / Xuất Excel of the rubric list (Owner 2026-12-12): one row per criterion.
        Route::get('/rubrics/import', [AssessmentRubricController::class, 'importDialog'])->name('rubrics.import.create');
        Route::post('/rubrics/import', [AssessmentRubricController::class, 'import'])->name('rubrics.import.store');
        Route::get('/rubrics/import/template', [AssessmentRubricController::class, 'importTemplate'])->name('rubrics.import.template');
        Route::get('/rubrics/export', [AssessmentRubricController::class, 'export'])->name('rubrics.export');
        Route::get('/rubrics/share', [AssessmentRubricController::class, 'shareDialog'])->name('rubrics.share.create');
        Route::put('/rubrics/share', [AssessmentRubricController::class, 'share'])->name('rubrics.share.store');
        Route::get('/rubrics/{id}', [AssessmentRubricController::class, 'show'])->whereNumber('id')->name('rubrics.show');
        Route::get('/rubrics/{id}/edit', [AssessmentRubricController::class, 'edit'])->whereNumber('id')->name('rubrics.edit');
        Route::put('/rubrics/{id}', [AssessmentRubricController::class, 'update'])->whereNumber('id')->name('rubrics.update');
        Route::post('/rubrics/{id}/toggle-status', [AssessmentRubricController::class, 'toggleStatus'])->whereNumber('id')->name('rubrics.toggle-status');

        Route::get('/quizzes', [AssessmentQuizController::class, 'index'])->name('quizzes.index');
        Route::get('/quizzes/create', [AssessmentQuizController::class, 'create'])->name('quizzes.create');
        Route::post('/quizzes', [AssessmentQuizController::class, 'store'])->name('quizzes.store');
        Route::delete('/quizzes', [AssessmentQuizController::class, 'bulkDestroy'])->name('quizzes.bulk-destroy');
        // Giao chấm (ADR-0027 Amendment 1.2): name the graders of one or many quizzes from the list (or the quiz page).
        Route::get('/quizzes/graders', [AssessmentQuizController::class, 'gradersDialog'])->name('quizzes.graders.create');
        Route::put('/quizzes/graders', [AssessmentQuizController::class, 'saveGraders'])->name('quizzes.graders.store');
        Route::get('/quizzes/share', [AssessmentQuizController::class, 'shareDialog'])->name('quizzes.share.create');
        Route::put('/quizzes/share', [AssessmentQuizController::class, 'share'])->name('quizzes.share.store');
        // Tạo đề từ ảnh, PDF, DOCX (ADR-0046): only for a centre that turned it on, and each person sees only their own.
        Route::prefix('/quizzes/captures')->name('quizzes.captures.')->group(function (): void {
            Route::get('/', [AssessmentCaptureController::class, 'index'])->name('index');
            Route::post('/', [AssessmentCaptureController::class, 'store'])->name('store');
            // AI tạo câu tương tự (D9), from a bank question or a quiz.
            Route::get('/similar/{from}/{sourceId}', [AssessmentCaptureController::class, 'similarDialog'])->whereIn('from', ['questions', 'quizzes'])->whereNumber('sourceId')->name('similar');
            Route::post('/similar/{from}/{sourceId}', [AssessmentCaptureController::class, 'storeSimilar'])->whereIn('from', ['questions', 'quizzes'])->whereNumber('sourceId')->name('similar.store');
            Route::get('/{id}', [AssessmentCaptureController::class, 'show'])->whereNumber('id')->name('show');
            Route::delete('/{id}', [AssessmentCaptureController::class, 'destroy'])->whereNumber('id')->name('destroy');
            Route::get('/{id}/status', [AssessmentCaptureController::class, 'status'])->whereNumber('id')->name('status');
            Route::get('/{id}/review', [AssessmentCaptureController::class, 'review'])->whereNumber('id')->name('review');
            Route::post('/{id}/retry', [AssessmentCaptureController::class, 'retry'])->whereNumber('id')->name('retry');
            Route::post('/{id}/accept', [AssessmentCaptureController::class, 'acceptClean'])->whereNumber('id')->name('accept-clean');
            Route::post('/{id}/quiz', [AssessmentCaptureController::class, 'storeQuiz'])->whereNumber('id')->name('quiz');
            Route::post('/{id}/items/{itemId}/accept', [AssessmentCaptureController::class, 'accept'])->whereNumber(['id', 'itemId'])->name('items.accept');
            Route::post('/{id}/items/{itemId}/dismiss', [AssessmentCaptureController::class, 'dismiss'])->whereNumber(['id', 'itemId'])->name('items.dismiss');
            Route::get('/{id}/items/{itemId}/figures/{index}', [AssessmentCaptureController::class, 'figure'])->whereNumber(['id', 'itemId', 'index'])->name('figures.show');
            Route::put('/{id}/items/{itemId}/figures/{index}', [AssessmentCaptureController::class, 'moveFigure'])->whereNumber(['id', 'itemId', 'index'])->name('figures.update');
        });
        Route::get('/quizzes/{id}/edit', [AssessmentQuizController::class, 'edit'])->whereNumber('id')->name('quizzes.edit');
        Route::put('/quizzes/{id}', [AssessmentQuizController::class, 'update'])->whereNumber('id')->name('quizzes.update');
        // Nhân bản đề (ADR-0036 D11.4): Kèm câu hỏi or Chỉ khung, from the list or the quiz page.
        Route::get('/quizzes/{id}/duplicate', [AssessmentQuizController::class, 'duplicateDialog'])->whereNumber('id')->name('quizzes.duplicate.create');
        Route::post('/quizzes/{id}/duplicate', [AssessmentQuizController::class, 'duplicate'])->whereNumber('id')->name('quizzes.duplicate.store');

        // Xem thử (ADR-0036 Amendment 1.11, D12.4): the draft on the take page, nothing saved.
        Route::get('/quizzes/{id}/preview', [AssessmentLearnerController::class, 'preview'])->whereNumber('id')->name('quizzes.preview');

        // The quiz page: sections, chosen questions (step 2) and publishing / lifecycle (step 3).
        Route::controller(AssessmentQuizBuilderController::class)->prefix('/quizzes/{id}')->whereNumber(['id', 'sectionId', 'itemId'])
            ->name('quizzes.')->group(function (): void {
                Route::get('/', 'show')->name('show');
                Route::get('/sections/create', 'createSection')->name('sections.create');
                Route::post('/sections', 'storeSection')->name('sections.store');
                Route::get('/sections/{sectionId}/edit', 'editSection')->name('sections.edit');
                Route::put('/sections/{sectionId}', 'updateSection')->name('sections.update');
                Route::delete('/sections/{sectionId}', 'destroySection')->name('sections.destroy');
                Route::post('/sections/{sectionId}/move', 'moveSection')->name('sections.move');
                Route::get('/questions/pick', 'pickQuestions')->name('questions.pick');
                Route::post('/questions', 'addQuestions')->name('questions.add');
                // Ghép tự động (ADR-0025 D6a): the popup, and a preview that saves nothing (confirmed through questions.add).
                Route::get('/questions/auto', 'autoQuestions')->name('questions.auto');
                Route::post('/questions/auto/preview', 'autoPreview')->name('questions.auto-preview');
                Route::delete('/questions', 'removeItems')->name('questions.remove');
                Route::get('/questions/{itemId}/edit', 'editItem')->name('questions.edit');
                Route::put('/questions/{itemId}', 'updateItem')->name('questions.update');
                Route::post('/questions/{itemId}/move', 'moveItem')->name('questions.move');
                // Bốc câu mỗi lượt (ADR-0039): the way the quiz takes questions, its rule lines, and live counts for the editor.
                Route::post('/draw-mode', 'drawMode')->name('draw-mode');
                Route::get('/draw-rules/edit', 'editDrawRules')->name('draw-rules.edit');
                Route::put('/draw-rules', 'saveDrawRules')->name('draw-rules.update');
                Route::post('/draw-rules/counts', 'drawCounts')->name('draw-rules.counts');
                Route::post('/publish', 'publish')->name('publish');
                Route::post('/archive', 'archive')->name('archive');
                Route::post('/restore', 'restore')->name('restore');
                Route::post('/registration', 'registration')->name('registration');
            });

        // Bài thi tổ hợp (ADR-0036 D5): the stages of a composite draft and the quizzes in each.
        Route::controller(AssessmentCompositeController::class)->prefix('/quizzes/{id}')->whereNumber(['id', 'stageId', 'itemId'])
            ->name('quizzes.')->group(function (): void {
                Route::get('/stages/create', 'createStage')->name('stages.create');
                Route::post('/stages', 'storeStage')->name('stages.store');
                Route::get('/stages/{stageId}/edit', 'editStage')->name('stages.edit');
                Route::put('/stages/{stageId}', 'updateStage')->name('stages.update');
                Route::delete('/stages/{stageId}', 'destroyStage')->name('stages.destroy');
                Route::post('/stages/{stageId}/move', 'moveStage')->name('stages.move');
                Route::get('/stages/{stageId}/quizzes/pick', 'pickQuizzes')->name('stages.quizzes.pick');
                Route::post('/stages/{stageId}/quizzes', 'addQuizzes')->name('stages.quizzes.add');
                Route::delete('/stage-items/{itemId}', 'removeItem')->name('stage-items.destroy');
            });
        // Ca hỏi thi of a published chặng Nói hẹn giờ (ADR-0038 D2).
        Route::controller(AssessmentInterviewController::class)->prefix('/quizzes/{id}/interview-slots')->whereNumber(['id', 'slotId'])
            ->name('quizzes.interview-slots.')->group(function (): void {
                Route::get('/create', 'createSlot')->name('create');
                Route::post('/', 'storeSlot')->name('store');
                Route::get('/{slotId}/edit', 'editSlot')->name('edit');
                Route::put('/{slotId}', 'updateSlot')->name('update');
                Route::post('/{slotId}/cancel', 'cancelSlot')->name('cancel');
                Route::delete('/{slotId}', 'destroySlot')->name('destroy');
            });

        // Ghi danh: the list, cancel; never deleted. Giving a quiz to students is a Lượt giao (ADR-0036 D4).
        Route::get('/registrations', [AssessmentRegistrationController::class, 'index'])->name('registrations.index');
        Route::delete('/registrations', [AssessmentRegistrationController::class, 'bulkCancel'])->name('registrations.bulk-cancel');

        // Lượt giao (ADR-0036 D4): a quiz version given to a class or picked students, with its times.
        Route::controller(AssessmentAssignmentController::class)->prefix('assignments')->name('assignments.')->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/{id}', 'show')->whereNumber('id')->name('show');
            Route::get('/{id}/edit', 'edit')->whereNumber('id')->name('edit');
            Route::put('/{id}', 'update')->whereNumber('id')->name('update');
            Route::get('/{id}/students', 'studentsDialog')->whereNumber('id')->name('students');
            Route::post('/{id}/students', 'addStudents')->whereNumber('id')->name('students.store');
            // Cộng giờ / Cho làm lại for one student (ADR-0036 Amendment 1.15, D4.16).
            Route::get('/{id}/students/{studentId}/extend', 'extendDialog')->whereNumber(['id', 'studentId'])->name('extend');
            Route::post('/{id}/students/{studentId}/extend', 'extend')->whereNumber(['id', 'studentId'])->name('extend.store');
            Route::get('/{id}/students/{studentId}/retake', 'retakeDialog')->whereNumber(['id', 'studentId'])->name('retake');
            Route::post('/{id}/students/{studentId}/retake', 'retake')->whereNumber(['id', 'studentId'])->name('retake.store');
            Route::post('/{id}/cancel', 'cancel')->whereNumber('id')->name('cancel');
            // Nhắc học viên chưa nộp (ADR-0037 D4.3); at most once in 12 hours, checked by the service.
            Route::post('/{id}/remind', 'remind')->whereNumber('id')->middleware('throttle:10,1,lf-asm-remind.')->name('remind');
            // Giao lặp lại (ADR-0036 Amendment 1.4, D4.7): stopping a weekly series.
            Route::post('/series/{id}/stop', 'stopSeries')->whereNumber('id')->name('series.stop');
        });

    });

    // Kết quả & Chấm bài: attempts read from their frozen version; essay / speaking graded by hand. Reading them belongs
    // to whoever gives tests or grades; claiming and grading to `assessment.grading` (ADR-0033 D3).
    Route::middleware('teacher.may:assessment.authoring,assessment.grading')->group(function (): void {
        Route::get('/results', [AssessmentResultController::class, 'index'])->name('results.index');
        Route::get('/results/export', [AssessmentResultController::class, 'export'])->name('results.export');
        Route::get('/results/statistics', [AssessmentResultController::class, 'statistics'])->name('results.statistics');
        // Sửa đáp án sau khi đã thi (ADR-0036 Amendment 1.8, D9.6): an admin, or the quiz's author (the service checks).
        Route::get('/results/corrections/{versionQuestionId}', [AssessmentKeyCorrectionController::class, 'edit'])->whereNumber('versionQuestionId')->name('results.corrections.edit');
        Route::post('/results/corrections/{versionQuestionId}', [AssessmentKeyCorrectionController::class, 'store'])->whereNumber('versionQuestionId')
            ->middleware('throttle:20,1,lf-asm-correction.')->name('results.corrections.store');
        // Nhận chấm (teacher), Trả lại (holder, admin, quiz creator) (ADR-0027 D3, Amendment 1.2).
        Route::post('/results/{id}/release', [AssessmentResultController::class, 'release'])->whereNumber('id')->name('results.release');
        // Chặng Nói hẹn giờ of a student (ADR-0038 D3.6, D5.3): booked, cancelled or reopened by staff.
        Route::controller(AssessmentInterviewController::class)->prefix('/results/{id}/interview')->whereNumber('id')
            ->name('results.interview.')->group(function (): void {
                Route::post('/', 'bookFor')->name('book');
                Route::delete('/', 'cancelFor')->name('cancel');
                Route::post('/reopen', 'reopen')->name('reopen');
            });
    });

    // One attempt: as above, and the speaking quiz an examiner asked, whatever their permission group (ADR-0038 D4.3; the
    // controller checks both).
    Route::get('/results/{id}', [AssessmentResultController::class, 'show'])->whereNumber('id')->name('results.show');

    // Lịch hỏi thi (ADR-0038 D4): the examiner of a ca reaches it whatever their permission group (checked there).
    Route::controller(AssessmentInterviewController::class)->prefix('/interviews')->whereNumber('bookingId')
        ->name('interviews.')->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::get('/{bookingId}', 'show')->name('show');
            Route::post('/{bookingId}/start', 'start')->name('start');
            Route::post('/{bookingId}/complete', 'complete')->name('complete');
            Route::post('/{bookingId}/absent', 'absent')->name('absent');
        });
    Route::middleware('teacher.may:assessment.grading')->group(function (): void {
        Route::post('/results/{id}/claim', [AssessmentResultController::class, 'claim'])->whereNumber('id')->name('results.claim');
        Route::post('/results/{id}/answers/{answerId}/grade', [AssessmentResultController::class, 'grade'])
            ->whereNumber(['id', 'answerId'])->name('results.grade');
    });

    foreach ($assessmentPlaceholders as $section) {
        Route::get('/'.$section, [AssessmentWorkspaceController::class, 'placeholder'])
            ->defaults('section', $section)
            ->name($section.'.index');
    }
});
