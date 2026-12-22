<?php

namespace App\Http\Controllers\Assessment;

use App\Http\Controllers\Controller;
use App\Services\Assessment\AssessmentAssignmentService;
use App\Services\Assessment\AssessmentAttemptLeaveService;
use App\Services\Assessment\AssessmentAttemptService as Attempts;
use App\Services\Assessment\AssessmentCompositeAttemptService as Composites;
use App\Services\Assessment\AssessmentDrawRules;
use App\Services\Assessment\AssessmentPaperOrder;
use App\Services\Assessment\AssessmentInterviewService;
use App\Services\Assessment\AssessmentLearnerService as Learner;
use App\Services\Assessment\AssessmentQuizCoverService;
use App\Services\Assessment\AssessmentQuizPublishService;
use App\Services\Assessment\AssessmentQuizService as Quizzes;
use App\Services\Assessment\QuestionTypes\QuestionTypes;
use App\Services\Assessment\QuestionTypes\ShortAnswer;
use App\Services\CourseClassReview;
use App\Services\LearnerCourseQuizService;
use App\Services\LearnerMyLearningService;
use App\Services\MediaService;
use App\Support\CourseQuizVerdict;
use App\Support\TenantContext;
use App\Support\UploadLimit;
use DateTimeInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

/**
 * Kiểm tra on the tenant website: the public list of open quizzes, self-registration, "Bài kiểm tra của tôi", taking an
 * attempt (answers saved per question, timer from the server deadline, speaking recordings) and the result page.
 * The student reaches only their own registrations and attempts; nothing graded is sent before the attempt ends.
 */
final class AssessmentLearnerController extends Controller
{
    /** Bài Viết nộp bằng tệp (ADR-0027 D5): images and PDF / DOCX only. */
    public const ATTACHMENT_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'heic', 'heif', 'pdf', 'docx'];

    private const ATTACHMENT_MIMES = [
        'image/jpeg', 'image/png', 'image/webp', 'image/heic', 'image/heif', 'application/pdf',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    ];

    /** Cards a page of "Bài kiểm tra của tôi" (rà học viên 2026-12-06). */
    public function __construct(
        private readonly Learner $learner,
        private readonly Attempts $attempts,
        private readonly MediaService $media,
        private readonly LearnerMyLearningService $learning,
        private readonly LearnerCourseQuizService $courseQuizzes,
        private readonly Composites $composites,
        private readonly AssessmentAttemptLeaveService $leaves,
        private readonly AssessmentInterviewService $interviews,
    ) {}

    /**
     * The way back from a result, a Bài thi tổ hợp and Lịch sử làm bài: "Bài thi của tôi", the one list of the learner's
     * tests since "Bài kiểm tra của tôi" (/assessments/my) joined it (rà UI 2026-12-15).
     *
     * @return array{url: string, label: string}
     */
    private function listBack(): array
    {
        return ['url' => route('student.courses.index', ['tab' => 'exams']), 'label' => __('lf.LF_my_learning_tab_exams')];
    }

    public function index(Request $request): View
    {
        $customerId = $this->customerId();
        $validated = $request->validate([
            'keyword' => ['nullable', 'string', 'max:255'],
            'category_id' => ['nullable', 'integer'],
        ]);
        $filters = [
            'keyword' => trim($validated['keyword'] ?? ''),
            'category_id' => isset($validated['category_id']) ? (int) $validated['category_id'] : null,
        ];
        $student = $request->user()?->role === 'student' ? $request->user() : null;

        $quizzes = $this->learner->catalog($customerId, $filters['keyword'], $filters['category_id'])->paginate(12)->withQueryString();

        return view('tenant.assessments.index', [
            'tenant' => TenantContext::customer(),
            'quizzes' => $quizzes,
            // Ảnh bìa (ADR-0036 Amendment 1.24, D3.1): quiz id => signed url of a ready cover.
            'covers' => app(AssessmentQuizCoverService::class)->urls($customerId, $quizzes->getCollection()->pluck('id')->map(fn ($id) => (int) $id)->all()),
            'categories' => $this->learner->catalogCategories($customerId),
            'filters' => $filters,
            'registered' => $student ? $this->learner->activeRegistrations($customerId, (int) $student->id) : collect(),
            // Registered once and used up (ADR-0036 D4.9): no second registration, the teacher gives more attempts.
            'spent' => $student ? $this->learner->spentRegistrations($customerId, (int) $student->id) : collect(),
        ]);
    }

    /**
     * "Bài kiểm tra của tôi" joined "Bài thi của tôi" (rà UI 2026-12-15): an old link, a bookmark or an earlier
     * reminder (?assignment=) opens that list, at the card of its assignment.
     */
    public function mine(Request $request): RedirectResponse
    {
        $assignment = filter_var($request->query('assignment'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return redirect()->to(self::examsUrl($assignment ?: null));
    }

    /** "Bài thi của tôi", at the card of an assignment when one is given (ADR-0037 D4.4). */
    public static function examsUrl(?int $assignment = null): string
    {
        return $assignment === null
            ? route('student.courses.index', ['tab' => 'exams'])
            : route('student.courses.index', ['tab' => 'exams', 'assignment' => $assignment]).'#assignment-'.$assignment;
    }

    /**
     * Lịch sử làm bài of one test (rà UI 2026-12-15): the test, then every attempt to compare them; reached from its
     * result. Only the learner's own registration.
     */
    public function history(Request $request, int $registrationId): View
    {
        $customerId = $this->customerId();
        $studentId = (int) $request->user()->id;
        $this->learner->closeOverdue($customerId, $studentId);
        $registration = $this->learner->myRegistrations($customerId, $studentId)->firstWhere('id', $registrationId);
        abort_if($registration === null, 404);

        return view('tenant.assessments.history', [
            'tenant' => TenantContext::customer(),
            'registration' => $registration,
            'cover' => app(AssessmentQuizCoverService::class)->urls($customerId, [(int) $registration->quiz_id])[(int) $registration->quiz_id] ?? null,
            'listBack' => $this->listBack(),
        ]);
    }

    public function register(Request $request, int $id): RedirectResponse
    {
        $this->learner->register($this->customerId(), $request->user(), $id);

        return redirect()->to(self::examsUrl())->with('success', __('lf.LF_assessment_learner_registered'));
    }

    public function start(Request $request, int $registrationId): RedirectResponse
    {
        $customerId = $this->customerId();
        $studentId = (int) $request->user()->id;
        $this->learner->registration($customerId, $studentId, $registrationId);
        $this->learner->closeOverdue($customerId, $studentId);
        // A Bài thi tổ hợp starts its first stage with it (ADR-0036 D5); any other attempt starts as before.
        $attempt = $this->composites->start($customerId, $registrationId);

        return redirect()->route('student.assessments.attempts.show', $attempt->id);
    }

    public function show(Request $request, int $id): View|RedirectResponse
    {
        $customerId = $this->customerId();
        $attempt = $this->learner->attempt($customerId, (int) $request->user()->id, $id);
        if ($this->composites->isComposite($customerId, $attempt)) {
            return $attempt->status === 'in_progress' ? $this->compositePage($request, $customerId, $attempt) : redirect()->route('student.assessments.attempts.result', $id);
        }
        $composite = $this->composites->parentOf($customerId, $attempt);
        if ($attempt->status !== 'in_progress' || $composite?->stage->interview_due_at !== null) {
            // The speaking quiz of a chặng Nói hẹn giờ is asked by the examiner (ADR-0038 D4): the exam page shows the ca.
            // The attempt of a stage that has ended: back to the exam, which goes on with the next stage.
            return $composite
                ? redirect()->route('student.assessments.attempts.show', $composite->attempt->id)
                : redirect()->route('student.assessments.attempts.result', $id);
        }
        // A course attempt whose Enrollment was cancelled can neither be answered nor submitted (ADR-0032 D2), so the
        // page would bounce between the paper and the result on every save: send the learner to their courses instead.
        if ($attempt->enrollment_id && DB::table('core_course_enrollments')->where('customer_id', $customerId)
            ->where('id', $attempt->enrollment_id)->value('status') === 'cancelled') {
            return redirect()->route('student.courses.index')
                ->with('lf_learn_notice', __('lf.LF_assessment_attempt_course_cancelled'));
        }

        $version = $this->version($customerId, $attempt);
        $answers = DB::table(Attempts::ANSWERS_TABLE)->where('customer_id', $customerId)->where('attempt_id', $id)
            ->get()->keyBy('quiz_version_question_id');

        return view('tenant.assessments.take', [
            'tenant' => TenantContext::customer(),
            'attempt' => $attempt,
            'version' => $version,
            ...$this->paper($customerId, $attempt, $version, $answers, false, $this->mediaExpiry($attempt)),
            'answers' => $answers,
            'attachments' => $this->attachmentsByQuestion($customerId, $answers),
            'maxAttachments' => Attempts::MAX_ATTACHMENTS,
            'attachmentAccept' => '.'.implode(',.', self::ATTACHMENT_EXTENSIONS),
            'remainingSeconds' => $attempt->deadline_at ? max(0, strtotime((string) $attempt->deadline_at) - now()->getTimestamp()) : null,
            // The whole time given: a short paper's clock turns orange and red later than the usual 10 and 5 minutes.
            'totalSeconds' => $attempt->deadline_at ? max(0, strtotime((string) $attempt->deadline_at) - strtotime((string) $attempt->started_at)) : null,
            // Số lần nghe (ADR-0036 D10.1): what is left of each audio, counted by the server.
            'listensLeft' => $version->listen_limit === null ? null : $this->attempts->listensLeft($customerId, $id, (int) $version->listen_limit),
            'uploadLimitBytes' => UploadLimit::effectiveKilobytes() * 1024,
            'course' => $this->courseContext($customerId, $attempt, $version),
            'composite' => $composite,
            // Rời trang (ADR-0036 D10.7): an exam's page reports leaving; opening it again ends a leave and reminds.
            'watchLeaves' => AssessmentAttemptLeaveService::isWatched($version),
            'leaveCount' => AssessmentAttemptLeaveService::isWatched($version) ? $this->leaves->back($customerId, $id) : null,
        ]);
    }

    /**
     * Xem thử (ADR-0036 Amendment 1.11, D12.4): the draft of a single quiz on the take page, as publishing would freeze
     * it (nothing refused, nothing written): no attempt, timer, save, listen count, leave or submit; the answers show
     * with a toggle. For whoever may author the quiz (the admin and teacher routes of `assessment.authoring`).
     */
    public function preview(Request $request, int $id): View
    {
        $customerId = $this->customerId();
        // A teacher tries a đề chung too (ADR-0036 Amendment 1.12, D4.13.2).
        $quiz = app(Quizzes::class)->findAssignable($customerId, $request->user(), $id);
        abort_if($quiz->quiz_kind === 'composite', 404);
        $published = $request->user()->role !== 'customer_admin' && (int) $quiz->created_by !== (int) $request->user()->id;
        if ($published) {
            // A đề chung is tried as it is given, the published version with its key in force, never the admin's draft.
            $version = clone DB::table(Quizzes::VERSIONS_TABLE)->where('customer_id', $customerId)->where('id', $quiz->current_version_id)->first();
            $questions = $this->attempts->versionQuestions($customerId, (int) $version->id);
        } else {
            ['version' => $values, 'questions' => $rows] = app(AssessmentQuizPublishService::class)->draftSnapshot($customerId, $quiz, false, $request->user());
            $version = (object) (['id' => 0, 'quiz_id' => $quiz->id] + $values);
            $questions = collect($rows)->values()->map(fn (array $row, int $i) => (object) (['id' => $i + 1, 'quiz_version_id' => 0, 'key_correction' => null] + $row));
        }
        // Bốc câu mỗi lượt (ADR-0039 D4.5): each opening draws a sample set from the pool; Câu tương đương (ADR-0042
        // D6.5): each opening (Đổi bộ câu) takes one question for each position.
        $rules = AssessmentDrawRules::decode($version->draw_rules ?? null);
        $variantSet = $rules === null && AssessmentPaperOrder::hasVariants($questions);
        if ($rules !== null || $variantSet) {
            $questions = ($rules !== null ? AssessmentDrawRules::pick($questions, $rules) : AssessmentPaperOrder::pickVariants($questions))
                ->map(function (object $question, int $i): object {
                    $question->sort_order = $i + 1;

                    return $question;
                });
        }
        // Every limit that needs the server is off; record_once too, so the recording can be tried again.
        $version->listen_limit = null;
        $version->record_once = false;
        $attempt = (object) ['id' => 0, 'attempt_no' => 1, 'paper_order' => null, 'deadline_at' => null, 'quiz_version_id' => 0];
        // As the result page shows the answers, without answers given.
        $paper = $this->paper($customerId, $attempt, $version, collect(), true, null, true, $questions);
        $paper['questions']->each(function (object $question): void {
            $question->checkable = false;
        });

        return view('tenant.assessments.take', [
            'tenant' => TenantContext::customer(),
            'preview' => true,
            'previewPublished' => $published,
            'previewVariants' => $variantSet,
            'attempt' => $attempt,
            'version' => $version,
            ...$paper,
            'answers' => collect(),
            'attachments' => collect(),
            'fileUrls' => collect(),
            'maxAttachments' => Attempts::MAX_ATTACHMENTS,
            'attachmentAccept' => '.'.implode(',.', self::ATTACHMENT_EXTENSIONS),
            'remainingSeconds' => null,
            'listensLeft' => null,
            'uploadLimitBytes' => UploadLimit::effectiveKilobytes() * 1024,
            'course' => null,
            'composite' => null,
            'watchLeaves' => false,
            'leaveCount' => null,
        ]);
    }

    /** The take page of an exam was hidden or lost focus (ADR-0036 D10.7). Sent with sendBeacon: nothing to answer. */
    public function leave(Request $request, int $id): JsonResponse
    {
        $customerId = $this->customerId();
        $this->learner->attempt($customerId, (int) $request->user()->id, $id);
        $this->leaves->leave($customerId, $id);

        return response()->json(['ok' => true]);
    }

    /** The take page is shown again: how many leaves the attempt has when this one counted, to remind the student. */
    public function back(Request $request, int $id): JsonResponse
    {
        $customerId = $this->customerId();
        $this->learner->attempt($customerId, (int) $request->user()->id, $id);

        return response()->json(['count' => $this->leaves->back($customerId, $id)]);
    }

    /** Bài thi tổ hợp in progress (ADR-0036 D5): its stages, the running one's clock, its quizzes or the choice to make. */
    private function compositePage(Request $request, int $customerId, object $attempt): View
    {
        $stages = $this->composites->stages($customerId, $attempt);
        $running = $stages->firstWhere('status', 'in_progress');
        // Giờ nghỉ (ADR-0036 D5.9): no stage running, the next one waits for the break to end.
        $break = $this->composites->breakOf($customerId, $attempt);
        $breakStage = $break ? $stages->firstWhere('id', $break->stage->id) : null;

        $version = $this->version($customerId, $attempt);

        return view('tenant.assessments.composite', [
            'tenant' => TenantContext::customer(),
            'attempt' => $attempt,
            'version' => $version,
            // In a course: back to the lesson or the class (ADR-0032 Amendment 1.3).
            'course' => $this->courseContext($customerId, $attempt, $version),
            'listBack' => $this->listBack(),
            'stages' => $stages,
            // Chặng Nói hẹn giờ (ADR-0038 D3): booked from the start of the exam.
            'interview' => $this->interviews->forAttempt($customerId, $attempt),
            'running' => $running,
            'breakStage' => $breakStage,
            'totalSeconds' => $running !== null ? max(0, strtotime((string) $running->deadline_at) - strtotime((string) $running->started_at)) : null,
            'remainingSeconds' => match (true) {
                $running !== null => max(0, strtotime((string) $running->deadline_at) - now()->getTimestamp()),
                $break !== null => max(0, $break->ends_at->getTimestamp() - now()->getTimestamp()),
                default => null,
            },
        ]);
    }

    /** Chọn đề of an elective stage (ADR-0036 D5.4). */
    public function chooseStage(Request $request, int $id, int $stageId): RedirectResponse
    {
        $customerId = $this->customerId();
        $attempt = $this->learner->attempt($customerId, (int) $request->user()->id, $id);
        abort_unless($this->composites->isComposite($customerId, $attempt), 404);
        $validated = $request->validate([
            'quiz_ids' => ['required', 'array', 'min:1', 'max:10'],
            'quiz_ids.*' => ['integer', 'distinct'],
        ]);
        $this->composites->choose($customerId, $id, $stageId, array_map('intval', $validated['quiz_ids']));

        return redirect()->route('student.assessments.attempts.show', $id)->with('success', __('lf.LF_assessment_composite_learner_chosen'));
    }

    /** Vào chặng sau (ADR-0036 D5.9): ends the break now; the next stage starts. */
    public function enterStage(Request $request, int $id, int $stageId): RedirectResponse
    {
        $customerId = $this->customerId();
        $attempt = $this->learner->attempt($customerId, (int) $request->user()->id, $id);
        abort_unless($this->composites->isComposite($customerId, $attempt), 404);
        try {
            $this->composites->enterNext($customerId, $id, $stageId);
        } catch (ValidationException) {
            // The break ended meanwhile (its time, or another tab): the page shows the stage running.
            return redirect()->route('student.assessments.attempts.show', $id);
        }

        return redirect()->route('student.assessments.attempts.show', $id)->with('success', __('lf.LF_assessment_composite_learner_entered'));
    }

    /** Nộp chặng: ends the running stage now; the next one starts. */
    public function submitStage(Request $request, int $id, int $stageId): RedirectResponse
    {
        $customerId = $this->customerId();
        $attempt = $this->learner->attempt($customerId, (int) $request->user()->id, $id);
        abort_unless($this->composites->isComposite($customerId, $attempt), 404);
        try {
            $attempt = $this->composites->submitStage($customerId, $id, $stageId);
        } catch (ValidationException) {
            // Ended meanwhile (its time, or another tab): the page shows where the exam is now.
        }

        return $attempt->status === 'in_progress'
            ? redirect()->route('student.assessments.attempts.show', $id)->with('success', __($this->composites->breakOf($customerId, $attempt)
                ? 'lf.LF_assessment_composite_learner_stage_submitted_break' : 'lf.LF_assessment_composite_learner_stage_submitted'))
            : redirect()->route('student.assessments.attempts.result', $id)->with('success', __('lf.LF_assessment_learner_submitted'));
    }

    /** Chọn ca / Đổi ca of the chặng Nói hẹn giờ (ADR-0038 D3). */
    public function bookInterview(Request $request, int $id): RedirectResponse
    {
        $customerId = $this->customerId();
        $attempt = $this->learner->attempt($customerId, (int) $request->user()->id, $id);
        abort_unless($this->composites->isComposite($customerId, $attempt), 404);
        $validated = $request->validate(['slot_id' => ['required', 'integer', 'min:1']]);
        $this->interviews->book($customerId, $request->user(), $attempt, (int) $validated['slot_id'], false);

        return back()->with('success', __('lf.LF_assessment_interview_learner_booked'));
    }

    /** Huỷ lịch, until 2 hours before the ca (D3.3). */
    public function cancelInterview(Request $request, int $id): RedirectResponse
    {
        $customerId = $this->customerId();
        $attempt = $this->learner->attempt($customerId, (int) $request->user()->id, $id);
        abort_unless($this->composites->isComposite($customerId, $attempt), 404);
        $this->interviews->cancel($customerId, $request->user(), $attempt, false);

        return back()->with('success', __('lf.LF_assessment_interview_learner_cancelled'));
    }

    /** Autosave of one question (JSON). */
    public function save(Request $request, int $id): JsonResponse
    {
        $customerId = $this->customerId();
        $validated = $request->validate([
            'question' => ['required', 'integer', 'min:1'],
            'option_keys' => ['nullable', 'array', 'max:50'],
            'option_keys.*' => ['integer'],
            'text' => ['nullable', 'string', 'max:20000'],
            // Answered part by part (ADR-0036 D8): statement, blank or left item → value; for Sắp xếp the keys in order.
            'response' => ['nullable', 'array', 'max:50'],
            'response.*' => ['nullable', 'max:500'],
        ]);
        $attempt = $this->learner->attempt($customerId, (int) $request->user()->id, $id);
        if ($attempt->status !== 'in_progress') {
            return $this->closed($id);
        }

        try {
            $fingerprint = $this->attempts->saveAnswer($customerId, $id, (int) $validated['question'], [
                'option_keys' => $validated['option_keys'] ?? [],
                'text' => $validated['text'] ?? null,
                'response' => $validated['response'] ?? null,
            ]);
        } catch (ValidationException) {
            return $this->closed($id);
        }

        // The page keeps it as what it knows is saved, so submitting sends again only what it changed after (submit()).
        // `remaining` keeps the page's clock on the deadline, which Cộng giờ may move (ADR-0036 Amendment 1.15, D4.16.2).
        return response()->json(['saved_at' => now()->format('H:i:s'), 'fingerprint' => $fingerprint,
            'remaining' => $attempt->deadline_at ? max(0, strtotime((string) $attempt->deadline_at) - now()->getTimestamp()) : null]);
    }

    /**
     * "Kiểm tra" of one question of a practice attempt (ADR-0036 D10.5): saves and grades it, then answers with the
     * question's result (right or wrong, parts, answer and explanation) for the page to show in its place.
     */
    public function check(Request $request, int $id): JsonResponse
    {
        $customerId = $this->customerId();
        $validated = $request->validate([
            'question' => ['required', 'integer', 'min:1'],
            'option_keys' => ['nullable', 'array', 'max:50'],
            'option_keys.*' => ['integer'],
            'text' => ['nullable', 'string', 'max:20000'],
            'response' => ['nullable', 'array', 'max:50'],
            'response.*' => ['nullable', 'max:500'],
        ]);
        $attempt = $this->learner->attempt($customerId, (int) $request->user()->id, $id);
        if ($attempt->status !== 'in_progress') {
            return $this->closed($id);
        }

        try {
            $this->attempts->check($customerId, $id, (int) $validated['question'], [
                'option_keys' => $validated['option_keys'] ?? [],
                'text' => $validated['text'] ?? null,
                'response' => $validated['response'] ?? null,
            ]);
        } catch (ValidationException $exception) {
            if (isset($exception->errors()['attempt'])) {
                return $this->closed($id);
            }

            throw $exception;
        }

        $version = $this->version($customerId, $attempt);
        $answers = DB::table(Attempts::ANSWERS_TABLE)->where('customer_id', $customerId)->where('attempt_id', $id)
            ->get()->keyBy('quiz_version_question_id');
        $paper = $this->paper($customerId, $attempt, $version, $answers, false, $this->mediaExpiry($attempt));
        $question = $paper['questions']->firstWhere('id', (int) $validated['question']);

        return response()->json([
            'saved_at' => now()->format('H:i:s'),
            'verdict' => $question->verdict,
            'html' => view('tenant.assessments.partials.checked', [
                'question' => $question, 'answer' => $answers->get($question->id), 'mediaUrls' => $paper['mediaUrls'],
                'attachments' => $this->attachmentsByQuestion($customerId, $answers),
            ])->render(),
        ]);
    }

    /**
     * Asks to play an audio of the paper once more (ADR-0036 D10.1). The server counts each play from the start and
     * refuses past the version's listen limit (422); a paper without a limit always answers yes.
     */
    public function play(Request $request, int $id, int $mediaId): JsonResponse
    {
        $customerId = $this->customerId();
        $attempt = $this->learner->attempt($customerId, (int) $request->user()->id, $id);
        if ($attempt->status !== 'in_progress') {
            return $this->closed($id);
        }

        try {
            $left = $this->attempts->play($customerId, $id, $mediaId);
        } catch (ValidationException $exception) {
            if (isset($exception->errors()['attempt'])) {
                return $this->closed($id);
            }

            throw $exception;
        }

        return response()->json(['left' => $left]);
    }

    /** Uploads (or replaces) the recording of a speaking question (multipart). */
    public function record(Request $request, int $id, int $questionId): JsonResponse
    {
        $customerId = $this->customerId();
        $request->validate([
            'recording' => ['required', 'file', 'mimetypes:audio/webm,video/webm,audio/ogg,audio/mp4,video/mp4,audio/mpeg,audio/wav,audio/x-wav,audio/aac,audio/x-m4a',
                'max:'.UploadLimit::effectiveKilobytes()],
        ]);
        $user = $request->user();
        $attempt = $this->learner->attempt($customerId, (int) $user->id, $id);
        if ($attempt->status !== 'in_progress') {
            return $this->closed($id);
        }

        try {
            $this->attempts->assertOpen($customerId, $id);
        } catch (ValidationException) {
            return $this->closed($id);
        }
        $question = DB::table(AssessmentQuizPublishService::VERSION_QUESTIONS_TABLE)->where('customer_id', $customerId)
            ->where('quiz_version_id', $attempt->quiz_version_id)->where('id', $questionId)->where('question_type', 'speaking')->first();
        // Only a question of this attempt's paper (ADR-0039 D4.4, ADR-0042 D6.1), before the upload is stored.
        abort_if(! $question || ! Attempts::onPaper($attempt, $question), 404);

        $file = $this->media->upload($request->file('recording'), [
            'file_type' => 'audio',
            'module' => 'assessment',
            'entity_type' => 'attempts',
            'entity_id' => $id,
            'purpose' => 'speaking_recording',
            'display_name' => __('lf.LF_assessment_learner_recording_name', ['number' => $question->sort_order, 'name' => $user->name]),
        ], (int) $user->id);

        try {
            $replaced = $this->attempts->saveRecording($customerId, $id, $questionId, (int) $file->id, $this->media);
        } catch (ValidationException $exception) {
            $this->media->deleteMediaIfUnused((int) $file->id, (int) $request->user()->id);
            // Chỉ ghi âm một lần (ADR-0036 Amendment 1.3, D10.8): this question has its recording already.
            if (isset($exception->errors()['recording'])) {
                return response()->json(['message' => $exception->errors()['recording'][0], 'errors' => $exception->errors()], 422);
            }

            return $this->closed($id);
        }
        if ($replaced) {
            try {
                $this->media->deleteMediaIfUnused($replaced, (int) $request->user()->id);
            } catch (Throwable $exception) {
                Log::warning('Replaced assessment recording was not deleted.', ['media_file_id' => $replaced, 'exception' => $exception::class]);
            }
        }

        return response()->json(['saved_at' => now()->format('H:i:s')]);
    }

    /** Thời gian chuẩn bị (ADR-0036 Amendment 1.3, D10.9): "Bắt đầu" pressed; the seconds left to prepare, by the server. */
    public function prepare(Request $request, int $id, int $questionId): JsonResponse
    {
        $customerId = $this->customerId();
        $attempt = $this->learner->attempt($customerId, (int) $request->user()->id, $id);
        if ($attempt->status !== 'in_progress') {
            return $this->closed($id);
        }

        try {
            return response()->json(['left' => $this->attempts->startPreparing($customerId, $id, $questionId)]);
        } catch (ValidationException) {
            return $this->closed($id);
        }
    }

    /**
     * The answer's essay files again: the page asks while a new upload still waits for its virus scan,
     * so the file gets its link without a reload.
     */
    public function files(Request $request, int $id, int $questionId): JsonResponse
    {
        $customerId = $this->customerId();
        $attempt = $this->learner->attempt($customerId, (int) $request->user()->id, $id);
        if ($attempt->status !== 'in_progress') {
            return $this->closed($id);
        }
        $this->fileQuestion($customerId, $attempt, $questionId);

        return $this->fileList($customerId, $id, $questionId);
    }

    /**
     * Fresh links to the media of the attempt's version (JSON). The take page asks again when a link it holds has
     * expired, e.g. a listening audio played late in an untimed exercise (ADR-0025 Amendment 1.3, D10b).
     */
    public function media(Request $request, int $id): JsonResponse
    {
        $customerId = $this->customerId();
        $attempt = $this->learner->attempt($customerId, (int) $request->user()->id, $id);
        if ($attempt->status !== 'in_progress') {
            return $this->closed($id);
        }
        $version = $this->version($customerId, $attempt);

        // Only the questions on this paper: a draw version holds the whole pool (ADR-0039 D4.4).
        return response()->json(['urls' => $this->mediaUrls($customerId, $version, $this->mediaExpiry($attempt), $this->attempts->paperQuestions($customerId, $attempt))]);
    }

    /**
     * Uploads one file to an essay answer that allows files (ADR-0027 D5): images or PDF / DOCX, at most
     * Attempts::MAX_ATTACHMENTS. Answers with the answer's file list.
     */
    public function attach(Request $request, int $id, int $questionId): JsonResponse
    {
        $customerId = $this->customerId();
        $request->validate([
            'file' => ['required', 'file', 'extensions:'.implode(',', self::ATTACHMENT_EXTENSIONS),
                'mimetypes:'.implode(',', self::ATTACHMENT_MIMES), 'max:'.UploadLimit::effectiveKilobytes()],
        ]);
        $user = $request->user();
        $attempt = $this->learner->attempt($customerId, (int) $user->id, $id);
        if ($attempt->status !== 'in_progress') {
            return $this->closed($id);
        }

        try {
            $this->attempts->assertOpen($customerId, $id);
        } catch (ValidationException) {
            return $this->closed($id);
        }
        $question = $this->fileQuestion($customerId, $attempt, $questionId);
        $this->assertRoom($customerId, $id, $questionId);

        $upload = $request->file('file');
        $mime = (string) $upload->getMimeType();
        $file = $this->media->upload($upload, [
            // HEIC is not an `image` the Media library shows, so it is kept as `other` (checked above).
            'file_type' => match (true) {
                in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true) => 'image',
                str_starts_with($mime, 'image/') => 'other',
                default => 'document',
            },
            'module' => 'assessment',
            'entity_type' => 'attempts',
            'entity_id' => $id,
            'purpose' => 'essay_attachment',
            'display_name' => mb_substr((string) $upload->getClientOriginalName(), 0, 255),
        ], (int) $user->id);

        try {
            $this->attempts->saveAttachment($customerId, $id, (int) $question->id, (int) $file->id, $this->media);
        } catch (ValidationException $exception) {
            $this->media->deleteMediaIfUnused((int) $file->id, (int) $request->user()->id);
            if (isset($exception->errors()['attempt'])) {
                return $this->closed($id);
            }

            throw $exception;
        }

        return $this->fileList($customerId, $id, $questionId);
    }

    /** Removes one file of an essay answer while the attempt is open; the file is deleted when nothing else uses it. */
    public function detach(Request $request, int $id, int $questionId, int $mediaId): JsonResponse
    {
        $customerId = $this->customerId();
        $attempt = $this->learner->attempt($customerId, (int) $request->user()->id, $id);
        if ($attempt->status !== 'in_progress') {
            return $this->closed($id);
        }

        try {
            $removed = $this->attempts->removeAttachment($customerId, $id, $questionId, $mediaId, $this->media);
        } catch (ValidationException) {
            return $this->closed($id);
        }
        if ($removed) {
            try {
                $this->media->deleteMediaIfUnused($mediaId, (int) $request->user()->id);
            } catch (Throwable $exception) {
                Log::warning('Removed essay attachment was not deleted.', ['media_file_id' => $mediaId, 'exception' => $exception::class]);
            }
        }

        return $this->fileList($customerId, $id, $questionId);
    }

    /** Submit: saves what the form carries (works without JavaScript), then ends the attempt. */
    public function submit(Request $request, int $id): RedirectResponse
    {
        $customerId = $this->customerId();
        // A form post sends each line break of a textarea as CRLF while maxlength counted one character (autosave sends
        // LF), so a text at the limit would fail `max`: count and keep it as the learner typed it.
        $posted = $request->input('answers');
        if (is_array($posted)) {
            $request->merge(['answers' => array_map(fn ($answer) => is_array($answer) && is_string($answer['text'] ?? null)
                ? ['text' => str_replace("\r\n", "\n", $answer['text'])] + $answer
                : $answer, $posted)]);
        }
        $validated = $request->validate([
            'answers' => ['nullable', 'array', 'max:500'],
            'answers.*.option_keys' => ['nullable', 'array', 'max:50'],
            'answers.*.option_keys.*' => ['integer'],
            'answers.*.text' => ['nullable', 'string', 'max:20000'],
            'answers.*.response' => ['nullable', 'array', 'max:50'],
            'answers.*.response.*' => ['nullable', 'max:500'],
            'answers.*.present' => ['nullable'],
            'answers.*.saved' => ['nullable', 'string', 'max:64'],
        ]);
        $attempt = $this->learner->attempt($customerId, (int) $request->user()->id, $id);

        if ($attempt->status === 'in_progress') {
            try {
                foreach ($validated['answers'] ?? [] as $questionId => $answer) {
                    // `present` marks a question the form shows, so clearing every checkbox clears the saved choice.
                    // `saved` is the answer as this page last knew it saved: a question the page did not change since is
                    // left alone, so an older tab or device does not undo answers given elsewhere.
                    if (isset($answer['present'])) {
                        $this->attempts->saveAnswer($customerId, $id, (int) $questionId, [
                            'option_keys' => $answer['option_keys'] ?? [],
                            'text' => $answer['text'] ?? null,
                            'response' => $answer['response'] ?? null,
                        ], $answer['saved'] ?? null);
                    }
                }
            } catch (ValidationException) {
                // Past the grace period: keep what was saved before.
            }
            // The page's clock ran out, but Cộng giờ moved the deadline meanwhile (D4.16.2): answers are saved, the
            // attempt goes on.
            if ($request->boolean('time_up') && $attempt->deadline_at !== null
                && strtotime((string) $attempt->deadline_at) - now()->getTimestamp() > 5) {
                return redirect()->route('student.assessments.attempts.show', $id)->with('success', __('lf.LF_assessment_learner_time_extended'));
            }

            $late = $attempt->deadline_at !== null && now()->getTimestamp() >= strtotime((string) $attempt->deadline_at);
            try {
                if ($attempt->attempt_stage_id) {
                    // A quiz of a stage (ADR-0036 D5): its stage ends once all its quizzes are in.
                    $this->composites->submitChild($customerId, $id, $late ? 'timeout' : 'student');
                } else {
                    $this->attempts->submit($customerId, $id, $late ? 'timeout' : 'student');
                }
            } catch (ValidationException) {
                // Closed meanwhile (another tab or the timeout): show the result.
            }
        }
        if ($attempt->attempt_stage_id) {
            $composite = $this->composites->parentOf($customerId, $attempt)->attempt;
            $composite = DB::table(Attempts::TABLE)->where('id', $composite->id)->first();

            return $composite->status === 'in_progress'
                ? redirect()->route('student.assessments.attempts.show', $composite->id)->with('success', __('lf.LF_assessment_composite_learner_quiz_submitted'))
                : redirect()->route('student.assessments.attempts.result', $composite->id)->with('success', __('lf.LF_assessment_learner_submitted'));
        }

        return redirect()->route('student.assessments.attempts.result', $id)->with('success', __('lf.LF_assessment_learner_submitted'));
    }

    public function result(Request $request, int $id): View|RedirectResponse
    {
        $customerId = $this->customerId();
        $attempt = $this->learner->attempt($customerId, (int) $request->user()->id, $id);
        if ($attempt->status === 'in_progress') {
            return redirect()->route('student.assessments.attempts.show', $id);
        }

        $version = $this->version($customerId, $attempt);
        if ($this->composites->isComposite($customerId, $attempt)) {
            return $this->compositeResult($request, $customerId, $attempt, $version);
        }
        // A quiz of a stage shows what the Bài thi tổ hợp shows, once the whole exam has ended (ADR-0036 D5).
        $composite = $this->composites->parentOf($customerId, $attempt);
        if ($composite && $composite->attempt->status === 'in_progress') {
            return redirect()->route('student.assessments.attempts.show', $composite->attempt->id);
        }
        // An exam being given keeps its answers until its assignment has closed (ADR-0036 D4.8); a quiz of a stage
        // follows the Bài thi tổ hợp it belongs to.
        [$holder, $holderVersion] = $composite ? [$composite->attempt, $composite->version] : [$attempt, $version];
        $visible = $this->learner->visibility($holder, $holderVersion, $this->learner->answersReleaseAt($customerId, $holder, $holderVersion));
        $answers = DB::table(Attempts::ANSWERS_TABLE)->where('customer_id', $customerId)->where('attempt_id', $id)
            ->get()->keyBy('quiz_version_question_id');
        $files = DB::table(Attempts::FILES_TABLE.' as f')->join('media_files as m', 'm.id', '=', 'f.media_file_id')
            ->where('f.customer_id', $customerId)->whereIn('f.answer_id', $answers->pluck('id'))
            ->where('f.file_role', 'speaking_recording')->where('m.status', 'ready')
            ->get(['f.answer_id', 'f.media_file_id'])->keyBy('answer_id');
        $registration = $attempt->quiz_registration_id
            ? DB::table('core_assessment_quiz_registrations')->where('customer_id', $customerId)->where('id', $attempt->quiz_registration_id)->first()
            : null;
        $course = $this->courseContext($customerId, $attempt, $version, $visible);

        return view('tenant.assessments.result', [
            'tenant' => TenantContext::customer(),
            'attempt' => $attempt,
            'version' => $version,
            'visible' => $visible,
            ...$this->paper($customerId, $attempt, $version, $answers, $visible['answers'], review: true),
            'answers' => $answers,
            'fileUrls' => $files->map(fn (object $file) => $this->media->generateSignedUrl((int) $file->media_file_id)),
            'attachments' => $this->attachmentsByQuestion($customerId, $answers),
            'canRetry' => $registration && $this->canStartAgain($customerId, $registration),
            // "Lượt giao đã huỷ" (ADR-0036 Amendment 1.13, D4.15.5).
            'assignmentCancelled' => $registration?->assignment_id
                && DB::table('core_assessment_quiz_assignments')->where('customer_id', $customerId)->where('id', $registration->assignment_id)->value('status') === 'cancelled',
            'course' => $course,
            'listBack' => $this->listBack(),
            'composite' => $composite,
            // Điểm từng tiêu chí of the current grading (ADR-0026 D6), shown with the teacher's feedback.
            'rubricScores' => $visible['feedback'] ? DB::table(Attempts::GRADINGS_TABLE)->where('customer_id', $customerId)
                ->where('attempt_id', $id)->where('is_current', true)->whereNotNull('rubric_result')->pluck('rubric_result', 'answer_id')
                ->map(fn ($json) => collect(json_decode((string) $json, true) ?: [])->pluck('score', 'key')) : collect(),
        ]);
    }

    /** The result of a Bài thi tổ hợp: each stage's score and the quizzes taken in it, as its result mode allows. */
    private function compositeResult(Request $request, int $customerId, object $attempt, object $version): View
    {
        $registration = $attempt->quiz_registration_id
            ? DB::table('core_assessment_quiz_registrations')->where('customer_id', $customerId)->where('id', $attempt->quiz_registration_id)->first()
            : null;

        $visible = $this->learner->visibility($attempt, $version, $this->learner->answersReleaseAt($customerId, $attempt, $version));

        return view('tenant.assessments.composite-result', [
            'tenant' => TenantContext::customer(),
            'attempt' => $attempt,
            'version' => $version,
            'visible' => $visible,
            // In a course: the Activity's Đạt / Chưa đạt, back to the lesson or the class, another attempt there (ADR-0032 Amendment 1.3).
            'course' => $this->courseContext($customerId, $attempt, $version, $visible),
            'listBack' => $this->listBack(),
            'stages' => $this->composites->stages($customerId, $attempt),
            'interview' => $this->interviews->forAttempt($customerId, $attempt),
            'canRetry' => $registration && $this->canStartAgain($customerId, $registration),
            'registration' => $registration,
        ]);
    }

    /**
     * The questions as the student sees them: prompt, media and options; the correct answers and explanations only when
     * `$reveal` (never reference answers). With sections, passages and signed media URLs. `$review` (result page) adds
     * the answer part by part for the types answered so (QuestionType::review()).
     *
     * @return array<string, mixed>
     */
    /**
     * A checked question's verdict: a Tự luận waits for its teacher until graded (Amendment 1.26); otherwise right, partly
     * right (some parts scored) or wrong.
     */
    private static function verdict(object $question, ?object $answer): string
    {
        if ($question->requires_manual_grading && $answer?->grading_status !== 'graded') {
            return 'pending';
        }
        $score = (float) ($answer?->score ?? 0);
        // A teacher's grade sets the score, not is_correct: full points is right.
        if ($answer?->is_correct || ($question->requires_manual_grading && $score >= (float) $question->points)) {
            return 'right';
        }

        return $score > 0 ? 'partial' : 'wrong';
    }

    private function paper(int $customerId, object $attempt, object $version, $answers, bool $reveal, ?DateTimeInterface $mediaExpiresAt = null, bool $review = false, ?Collection $versionQuestions = null): array
    {
        $practice = $version->assessment_type === 'practice';
        // In this attempt's own order of questions and choices (ADR-0036 D10.6); Xem thử passes the draft's (D12.4).
        $versionQuestions ??= $this->attempts->paperQuestions($customerId, $attempt);
        $questions = $versionQuestions->map(function (object $question) use ($answers, $reveal, $review, $practice): object {
            $snapshot = json_decode((string) $question->question_snapshot, true) ?: [];
            $type = QuestionTypes::get($question->question_type);
            // A list of choices, statements or items; Điền chỗ trống and Nối cặp freeze a structure instead.
            $frozen = json_decode((string) $question->options_snapshot, true) ?: [];
            $answer = $answers->get($question->id);
            // A question checked in practice shows its answer at once (ADR-0036 D10.5); the others wait for the end.
            $checked = $answer?->checked_at !== null;
            $show = $reveal || $checked;
            $answered = $this->answered($question, $answer);

            return (object) [
                'id' => (int) $question->id,
                'number' => (int) $question->sort_order,
                'type' => $question->question_type,
                // How the answer is given (option, text, audio) and the take page partial that draws it.
                'answer_type' => $type->answerType($question),
                'answer_view' => $type->takeView($question),
                'draws_prompt' => $type->drawsPrompt(),
                'answer_hint' => $type->answerHint($question),
                'section_key' => (int) $question->section_key,
                'passage_id' => $question->passage_id,
                'points' => $question->points,
                'manual' => (bool) $question->requires_manual_grading,
                'allows_files' => Attempts::allowsFiles($question),
                'rubric' => json_decode((string) $question->rubric_snapshot, true),
                'prompt' => (string) ($snapshot['prompt'] ?? ''),
                // Plain or văn bản có đánh dấu (ADR-0036 D7); the prompt, choices and explanation share it.
                'format' => $snapshot['content_format'] ?? 'plain',
                'media' => $snapshot['media'] ?? [],
                'explanation' => $show ? ($snapshot['explanation'] ?? null) : null,
                // Đáp án mẫu of a Tự luận (ADR-0036 Amendment 1.26): Luyện tập shows it once checked or the answers may be seen.
                'reference_answer' => $show && $practice && $question->requires_manual_grading ? ($snapshot['reference_answer'] ?? null) : null,
                // Lời thoại (ADR-0036 D10.2): like the explanation, only once the answer may be seen.
                'transcript' => $show ? ($snapshot['transcript'] ?? null) : null,
                // Giới hạn khi làm bài (D10.3, D10.4): the take page counts words / characters and stops a recording.
                'answer_length' => $snapshot['answer_length'] ?? null,
                'recording_max_seconds' => isset($snapshot['recording_max_seconds']) ? (int) $snapshot['recording_max_seconds'] : null,
                // Thời gian chuẩn bị (Amendment 1.3, D10.9): its length, and what is left once begun (server time).
                'prepare_seconds' => $prepare = Attempts::prepareSeconds($question),
                'prepare_left' => $prepare !== null && $answer?->prepare_started_at !== null
                    ? Attempts::prepareLeft($prepare, $answer->prepare_started_at) : null,
                'checked' => $checked,
                // How a checked question went, for its verdict and its box in the question list (right, partial, wrong, pending);
                // on the result page every question has one, for the summary of the attempt (rà UI 2026-12-15). Left
                // blank there it says so, not "graded" or "wrong": a blank Tự luận gets its 0 at submit, from no teacher.
                'verdict' => match (true) {
                    $review && ! $answered && $answer?->grading_status !== 'pending' && (float) ($answer?->score ?? 0) == 0.0 => 'blank',
                    $checked || $review => self::verdict($question, $answer),
                    default => null,
                },
                'checkable' => $practice && Attempts::checkable($question),
                'options' => array_is_list($frozen) ? collect($frozen)
                    ->map(fn (array $option) => ['key' => (int) $option['key'], 'label' => $option['label'] ?? null, 'text' => $option['text'],
                        'media' => $option['media'] ?? null])->all() : [],
                'structure' => array_is_list($frozen) ? [] : $frozen,
                'response' => json_decode((string) ($answer->response_data ?? ''), true) ?: [],
                'correct' => $show ? (json_decode((string) $question->correct_answer_snapshot, true) ?: []) : [],
                'accepted_text' => $show && $question->question_type === 'short_answer' ? ShortAnswer::acceptedText($question) : null,
                'review' => $review || $checked ? $type->review($question, $answer, $show) : null,
                // Sửa đáp án (ADR-0036 Amendment 1.8, D9.6.8): that the key was corrected, and when; never why.
                'corrected' => ($question->key_correction ?? null) === null ? null : [
                    'full_credit' => $question->key_correction->correction_type === 'full_credit',
                    'date' => Carbon::parse($question->key_correction->created_at)->format('d/m/Y'),
                ],
                'reveal' => $show,
                'answered' => $answered,
                'fingerprint' => Attempts::fingerprint($question, $answer),
            ];
        });

        return [
            'questions' => $questions,
            'sections' => collect(json_decode((string) $version->sections_snapshot, true) ?: [])->keyBy('key'),
            'passages' => collect(json_decode((string) $version->passages_snapshot, true) ?: []),
            'mediaUrls' => $this->mediaUrls($customerId, $version, $mediaExpiresAt, $versionQuestions),
        ];
    }

    /**
     * Signed links (media id => url) to every ready file the version shows, its questions' and its passages'.
     *
     * @return array<int, string>
     */
    private function mediaUrls(int $customerId, object $version, ?DateTimeInterface $expiresAt, Collection $versionQuestions): array
    {
        $ids = $versionQuestions
            ->flatMap(fn (object $question) => collect(json_decode((string) $question->question_snapshot, true)['media'] ?? [])->pluck('media_file_id')
                ->merge(collect(json_decode((string) $question->options_snapshot, true) ?: [])->pluck('media.media_file_id')->filter()))
            ->merge(collect(json_decode((string) $version->passages_snapshot, true) ?: [])
                ->flatMap(fn (array $passage) => collect($passage['media'] ?? [])->pluck('media_file_id')))
            ->unique();

        return DB::table('media_files')->where('customer_id', $customerId)->whereIn('id', $ids)->where('status', 'ready')->pluck('id')
            ->mapWithKeys(fn ($mediaId) => [(int) $mediaId => $this->media->generateSignedUrl((int) $mediaId, $expiresAt)])->all();
    }

    /**
     * How long the take page's media links last: a timed attempt's links last until its deadline and grace, so a
     * listening audio still plays at the end (D10b); never shorter than the usual link. Untimed: the usual link, and
     * the page asks for fresh ones (media()) when one has expired.
     */
    private function mediaExpiry(object $attempt): ?DateTimeInterface
    {
        if ($attempt->deadline_at === null) {
            return null;
        }
        $deadline = strtotime((string) $attempt->deadline_at) + (int) config('assessment.deadline_grace_seconds', 30);

        return now()->setTimestamp(max($deadline, now()->addMinutes((int) config('media.signed_url_ttl_minutes', 10))->getTimestamp()));
    }

    private function answered(object $question, ?object $answer): bool
    {
        // A recording, or an essay's files (ADR-0027 D5), answers too; looked up only when the type asks.
        return QuestionTypes::get($question->question_type)
            ->answered($answer, fn () => DB::table(Attempts::FILES_TABLE)->where('answer_id', $answer->id)->exists());
    }

    /** Essay files of the attempt for the page, keyed by version question id. */
    private function attachmentsByQuestion(int $customerId, $answers)
    {
        $byAnswer = $this->attempts->attachments($customerId, $answers->pluck('id'));

        return $answers->mapWithKeys(fn (object $answer, $questionId) => [
            (int) $questionId => $this->fileItems($byAnswer->get($answer->id, collect()))->values(),
        ]);
    }

    private function fileQuestion(int $customerId, object $attempt, int $questionId): object
    {
        $question = DB::table(AssessmentQuizPublishService::VERSION_QUESTIONS_TABLE)->where('customer_id', $customerId)
            ->where('quiz_version_id', $attempt->quiz_version_id)->where('id', $questionId)->first();
        abort_if(! $question || ! Attempts::allowsFiles($question) || ! Attempts::onPaper($attempt, $question), 404);

        return $question;
    }

    /** Refuses before storing the upload when the answer already holds the maximum. */
    private function assertRoom(int $customerId, int $attemptId, int $questionId): void
    {
        $answerId = DB::table(Attempts::ANSWERS_TABLE)->where('customer_id', $customerId)->where('attempt_id', $attemptId)
            ->where('quiz_version_question_id', $questionId)->value('id');
        if ($answerId && $this->attempts->attachments($customerId, [(int) $answerId])->flatten(1)->count() >= Attempts::MAX_ATTACHMENTS) {
            throw ValidationException::withMessages(['file' => __('lf.LF_assessment_learner_files_full', ['max' => Attempts::MAX_ATTACHMENTS])]);
        }
    }

    private function fileList(int $customerId, int $attemptId, int $questionId): JsonResponse
    {
        $answerId = (int) DB::table(Attempts::ANSWERS_TABLE)->where('customer_id', $customerId)->where('attempt_id', $attemptId)
            ->where('quiz_version_question_id', $questionId)->value('id');

        return response()->json([
            'saved_at' => now()->format('H:i:s'),
            'files' => $this->fileItems($this->attempts->attachments($customerId, [$answerId])->get($answerId, collect()))->values(),
        ]);
    }

    /**
     * What a page shows of essay files: name, kind and a signed URL when the file is ready (virus scan done).
     *
     * @param  Collection<int, object>  $files
     * @return Collection<int, array{id: int, name: string, kind: string, url: string|null}>
     */
    private function fileItems($files)
    {
        return $files->map(fn (object $file) => [
            'id' => (int) $file->media_file_id,
            'name' => (string) ($file->display_name ?: $file->original_name),
            'kind' => Attempts::attachmentKind($file),
            'url' => $file->status === 'ready' ? $this->media->generateSignedUrl((int) $file->media_file_id) : null,
        ]);
    }

    /**
     * Where a course attempt goes back to: its lesson, and starting another attempt there when one is left (ADR-0032 D4).
     *
     * @return array{back: string, retry: ?string}|null
     */
    private function courseContext(int $customerId, object $attempt, object $version, array $visible = ['score' => false]): ?array
    {
        if (! $attempt->enrollment_id || ! $attempt->version_activity_id) {
            return null;
        }
        $activity = DB::table('core_course_template_version_activities')->where('customer_id', $customerId)
            ->where('id', $attempt->version_activity_id)->first(['id', 'activity_type', 'version_lesson_id', 'completion_rule', 'completion_threshold',
                'available_before_session', 'available_during_session', 'available_after_session']);
        $lessonId = $activity?->version_lesson_id;
        $used = DB::table(Attempts::TABLE)->where('customer_id', $customerId)->where('enrollment_id', $attempt->enrollment_id)
            ->where('version_activity_id', $attempt->version_activity_id)->count();
        $active = DB::table('core_course_enrollments')->where('customer_id', $customerId)
            ->where('id', $attempt->enrollment_id)->value('status') !== 'cancelled';

        // A class learner came from the class page, so that is where "back" goes; the course pages are not on their menu.
        // The part of the Session the class page shows it in, as LearnerMyLearningService::lessonActivities() decides.
        $phase = match (true) {
            (bool) $activity?->available_before_session => 'before',
            (bool) $activity?->available_during_session => null,
            (bool) $activity?->available_after_session => 'after',
            default => null,
        };
        $class = $this->learning->classReturnUrl($customerId, (int) $attempt->user_id, (int) $attempt->enrollment_id, $lessonId ? (int) $lessonId : null, $phase);

        $retry = $active && Quizzes::attemptsLeft($version->max_attempts, $used);
        if ($retry && $class !== null && $activity) {
            // A class learner is offered what the class page offers, and nothing once the class has ended (ADR-0022 Amendment 1.4).
            $card = $this->courseQuizzes->cards($customerId, (int) $attempt->user_id, (int) $attempt->enrollment_id, collect([$activity]))->first();
            $retry = ! CourseClassReview::only($customerId, (int) $attempt->enrollment_id)
                && $card !== null && LearnerCourseQuizService::classOffersAttempt($card);
        }

        return [
            // In a course, Đạt / Chưa đạt follows the Activity's threshold, not the quiz's (ADR-0032 Amendment 1.1).
            'verdict' => $activity ? CourseQuizVerdict::of($activity, (object) ((array) $attempt + [
                'eliminated' => isset(Composites::eliminatedIds($customerId, [$attempt->id])[(int) $attempt->id])]), $visible) : null,
            'back' => $class ?? route('student.courses.lessons.show', [$attempt->enrollment_id, $lessonId]),
            'back_label' => __($class ? 'lf.LF_my_learning_quiz_back_class' : 'lf.LF_my_learning_quiz_back_lesson'),
            'retry' => $retry
                ? route('student.courses.activities.attempts.store', [$attempt->enrollment_id, $attempt->version_activity_id])
                : null,
        ];
    }

    /**
     * Làm lại shows only when AssessmentAttemptService::start() would let it through: the registration and the quiz live,
     * the Lượt giao open for this student, attempts left of the version it gives (its own, or the quiz's current one).
     */
    private function canStartAgain(int $customerId, object $registration): bool
    {
        if ($registration->status !== 'active') {
            return false;
        }
        $quiz = DB::table(Quizzes::TABLE)->where('customer_id', $customerId)->where('id', $registration->quiz_id)->first(['status', 'current_version_id']);
        $assignment = $registration->assignment_id
            ? DB::table(AssessmentAssignmentService::TABLE)->where('customer_id', $customerId)->where('id', $registration->assignment_id)->first()
            : null;
        $versionId = $assignment ? $assignment->quiz_version_id : $quiz?->current_version_id;
        $version = $versionId && $quiz?->status !== 'archived'
            ? DB::table(Quizzes::VERSIONS_TABLE)->where('customer_id', $customerId)->where('id', $versionId)->first(['assessment_type', 'max_attempts'])
            : null;
        if ($version === null || ! Quizzes::attemptsLeft($version->max_attempts, (int) $registration->attempts_used, (int) ($registration->extra_attempts ?? 0))) {
            return false;
        }

        return $assignment === null || app(AssessmentAssignmentService::class)->startIssue($customerId, $assignment, $version->assessment_type,
            (int) $registration->student_id, $registration->personal_due_at) === null;
    }

    private function version(int $customerId, object $attempt): object
    {
        return DB::table(Quizzes::VERSIONS_TABLE)->where('customer_id', $customerId)->where('id', $attempt->quiz_version_id)->first();
    }

    private function closed(int $id): JsonResponse
    {
        return response()->json([
            'message' => __('lf.LF_assessment_attempt_error_closed'),
            'redirect' => route('student.assessments.attempts.result', $id),
        ], 409);
    }

    private function customerId(): int
    {
        $customerId = TenantContext::customerId();
        abort_if(! $customerId, 404);

        return $customerId;
    }
}
