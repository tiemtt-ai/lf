<?php

namespace App\Http\Controllers;

use App\Services\Assessment\AssessmentLearnerService;
use App\Services\Assessment\AssessmentQuizCoverService;
use App\Services\CourseProgressRecorder;
use App\Services\LearnerCourseQuizService;
use App\Services\LearnerMyLearningService;
use App\Services\LearnerResultsService;
use App\Services\LiveClassWhiteboardService;
use App\Services\MediaService;
use App\Services\TenantCourseCatalogService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * "Khóa học của tôi" on the tenant website (LF-Navigation § My Courses): self-paced
 * courses, classes and tests of the signed-in learner, the lesson page, Media of its
 * Activities and progress events (ADR-0030).
 */
class LearnerMyLearningController extends Controller
{
    public const TABS = ['courses', 'classes', 'exams'];

    /** "Kết quả học tập" (ADR-0031): one more hub tile, with its own page. */
    public const RESULTS_TAB = 'results';

    private const VIEWS = [
        // `favorite` is "Quan tâm": Products, enrolled or not (ADR-0030 D4).
        'courses' => ['current', 'completed', 'expired', 'favorite'],
        'classes' => ['current', 'completed'],
        'exams' => ['current', 'ended'],
    ];

    public function __construct(
        private readonly LearnerMyLearningService $learning,
        private readonly LiveClassWhiteboardService $whiteboards,
        private readonly AssessmentLearnerService $assessments,
        private readonly CourseProgressRecorder $progress,
        private readonly TenantCourseCatalogService $catalog,
        private readonly LearnerResultsService $results,
        private readonly LearnerCourseQuizService $quizzes,
    ) {}

    public function index(Request $request): View
    {
        $customerId = $this->customerId();
        $studentId = (int) $request->user()->id;
        if ($request->query('tab') === self::RESULTS_TAB) {
            return $this->results($customerId, $studentId, (string) $request->query('view'));
        }
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'courses';
        $views = self::VIEWS[$tab];
        $view = in_array($request->query('view'), $views, true) ? $request->query('view') : $views[0];

        $groups = match ($tab) {
            'courses' => $this->learning->courses($customerId, $studentId) + ['favorite' => $this->catalog->favorites($customerId, $studentId)],
            'classes' => $this->learning->classes($customerId, $studentId),
            'exams' => $this->examGroups($customerId, $studentId),
        };
        // A reminder leads to its assignment (ADR-0037 D4.4): the group that holds its card (rà UI 2026-12-15).
        $assignment = (int) $request->query('assignment');
        if ($tab === 'exams' && $assignment > 0 && $request->query('view') === null) {
            $view = collect($views)->first(fn ($group) => $groups[$group]->contains('assignment_id', $assignment)) ?? $view;
        }

        // "Lọc": by name and Danh mục inside the chosen group; the group counts stay unfiltered. The Danh mục list holds
        // only those of the group's items (rà UI 2026-12-16).
        $categories = $groups[$view]->map(fn ($item) => $this->category($tab, $item))
            ->filter()->unique()->sort()->values()->all();
        $search = trim((string) $request->query('q', ''));
        $category = in_array($request->query('category'), $categories, true) ? $request->query('category') : '';
        $items = $groups[$view]->filter(fn ($item) => ($search === '' || mb_stripos($this->title($tab, $item), $search) !== false)
            && ($category === '' || $this->category($tab, $item) === $category))->values();

        return view('tenant.my-learning.index', [
            'tenant' => TenantContext::customer(),
            // A live Session of the learner's Cohort shows "Xem bảng" (ADR-0002 § LiveClass Whiteboard Amendment).
            'liveSessions' => $this->whiteboards->learnerLiveSessions($customerId, $studentId),
            'tab' => $tab,
            'view' => $view,
            'views' => $views,
            'groups' => $groups,
            'items' => $items,
            'favoriteIds' => $tab === 'courses' ? $this->catalog->favoriteIds($customerId, $studentId) : collect(),
            // Ảnh bìa của đề (ADR-0036 Amendment 1.24, D3.1): quiz id => signed url of a ready cover.
            'covers' => $tab === 'exams' ? app(AssessmentQuizCoverService::class)->urls($customerId, $items->pluck('quiz_id')->map(fn ($id) => (int) $id)->unique()->values()->all()) : [],
            'filter' => ['q' => $search, 'category' => $category, 'categories' => $categories,
                'count' => ($search !== '' ? 1 : 0) + ($category !== '' ? 1 : 0)],
        ]);
    }

    /** "Kết quả học tập": courses, classes or tests of the learner, each with a summary and a table (ADR-0031). */
    private function results(int $customerId, int $studentId, string $view): View
    {
        $view = in_array($view, LearnerResultsService::VIEWS, true) ? $view : LearnerResultsService::VIEWS[0];
        $all = collect(LearnerResultsService::VIEWS)->mapWithKeys(fn (string $name): array => [$name => $this->results->{$name}($customerId, $studentId)]);

        return view('tenant.my-learning.results', [
            'tenant' => TenantContext::customer(),
            'liveSessions' => $this->whiteboards->learnerLiveSessions($customerId, $studentId),
            'tab' => self::RESULTS_TAB,
            'view' => $view,
            'counts' => $all->map(fn (array $result): int => $result['rows']->count())->all(),
            'rows' => $all[$view]['rows'],
            'summary' => $all[$view]['summary'],
        ]);
    }

    public function course(Request $request, int $enrollment): View|RedirectResponse
    {
        $customerId = $this->customerId();
        $studentId = (int) $request->user()->id;
        $course = $this->learning->course($customerId, $studentId, $enrollment);
        abort_if($course === null, 404);
        // A class course is learned on its class page ("Lớp học"), as the course list and the catalogue lead there;
        // without a class to open yet, it waits in the classes tab.
        if ($course->is_class) {
            return redirect()->to($this->learning->classReturnUrl($customerId, $studentId, $enrollment)
                ?? route('student.courses.index', ['tab' => 'classes']));
        }

        return view('tenant.my-learning.course', ['tenant' => TenantContext::customer(), 'course' => $course]);
    }

    /** The learner's lesson page (ADR-0030 D1). A locked Lesson answers 403 with its reason. */
    public function lesson(Request $request, int $enrollment, int $lesson): View|RedirectResponse
    {
        $customerId = $this->customerId();
        $studentId = (int) $request->user()->id;
        $page = $this->learning->lesson($customerId, $studentId, $enrollment, $lesson);
        abort_if($page === null, 404);
        // A class learns a Lesson on its Session in the class page; there is no second, lesson-by-lesson way through it.
        if ($page->course->is_class) {
            return redirect()->to($this->learning->classReturnUrl($customerId, $studentId, $enrollment, $lesson)
                ?? route('student.courses.index', ['tab' => 'classes']));
        }
        abort_unless($page->allowed, 403, __('lf.LF_my_learning_lesson_locked'));
        $this->progress->openLesson($customerId, $studentId, $enrollment, $lesson);

        return view('tenant.my-learning.lesson', [
            'tenant' => TenantContext::customer(),
            'lesson' => $page,
            'course' => $page->course,
            'quizCards' => $this->quizzes->cards($customerId, $studentId, $enrollment, $page->activities),
            'liveSessions' => $page->course->cohort_id
                ? $this->whiteboards->learnerLiveSessions($customerId, $studentId)->where('cohort_id', $page->course->cohort_id)->values()
                : collect(),
        ]);
    }

    /** A short-lived URL of an Activity's Media (ADR-0030 D2). Reading it records nothing. */
    public function media(Request $request, MediaService $media, int $enrollment, int $activity): JsonResponse
    {
        $this->customerId();

        return response()->json(['url' => $media->generateLearnerActivitySignedUrl((int) $request->user()->id, $enrollment, $activity)]);
    }

    /** Records `opened`, `position` or `completed` for one Activity (ADR-0030 D3). */
    public function progress(Request $request, int $enrollment, int $activity): JsonResponse
    {
        $validated = $request->validate([
            'event' => ['required', Rule::in(CourseProgressRecorder::EVENTS)],
            'position_seconds' => ['nullable', 'numeric', 'min:0', 'max:86400', 'required_if:event,position'],
        ]);
        $row = $this->progress->record($this->customerId(), (int) $request->user()->id, $enrollment, $activity,
            $validated['event'], isset($validated['position_seconds']) ? (float) $validated['position_seconds'] : null);
        abort_if($row === null, 403);

        // Only completed content can have completed others with it (attendance and the Link học): the heartbeat of a
        // video still being watched looks nothing up. Done content answers every time, so a lost answer heals at the next.
        return response()->json(['progress' => $this->progressPayload($row) + [
            'lesson_completed' => $row->status === 'completed' ? $this->progress->completedInLesson($row) : [],
        ]]);
    }

    /** Starts or resumes the attempt of a Quiz Activity (ADR-0032 D2), then opens the Kiểm tra attempt page. */
    public function startQuiz(Request $request, int $enrollment, int $activity): RedirectResponse
    {
        $attempt = $this->quizzes->start($this->customerId(), (int) $request->user()->id, $enrollment, $activity);
        abort_if($attempt === null, 403, __('lf.LF_my_learning_lesson_locked'));

        return redirect()->route('student.assessments.attempts.show', $attempt->id);
    }

    public function cohort(Request $request, int $cohort): View
    {
        $customerId = $this->customerId();
        $studentId = (int) $request->user()->id;
        $class = $this->learning->cohort($customerId, $studentId, $cohort);
        abort_if($class === null, 404);
        $this->learning->cohortBoard($customerId, $studentId, $class);
        $activities = $class->sessions->flatMap(fn (object $session) => $session->activities)->unique('id')->values();

        return view('tenant.my-learning.cohort', [
            'tenant' => TenantContext::customer(),
            'class' => $class,
            'quizCards' => $this->quizzes->cards($customerId, $studentId, (int) $class->enrollment_id, $activities),
            'liveSessions' => $this->whiteboards->learnerLiveSessions($customerId, $studentId)
                ->where('cohort_id', $class->cohort_id)->keyBy('id'),
        ]);
    }

    /**
     * The "Buổi học sắp bắt đầu / đang diễn ra" block alone, for the pages to refresh without a reload (MK 3.1).
     * `cohort` narrows it to one class; another learner's class simply has nothing to show.
     */
    public function liveSessions(Request $request): Response
    {
        $sessions = $this->whiteboards->learnerLiveSessions($this->customerId(), (int) $request->user()->id);
        if ($request->filled('cohort')) {
            $sessions = $sessions->where('cohort_id', $request->integer('cohort'))->values();
        }

        return response($sessions->isEmpty() ? '' : view('tenant.my-learning.partials.live-sessions', ['liveSessions' => $sessions])->render())
            ->header('Cache-Control', 'no-store, private');
    }

    /** "Bài thi của tôi": registrations still usable, then exhausted or cancelled ones. */
    /** The name "Lọc" searches: a course's title, a class's name and course, a test's title. */
    private function title(string $tab, object $item): string
    {
        return match ($tab) {
            // A "Quan tâm" item is a catalogue card (title), the others are Enrollments.
            'courses' => (string) (($item->product_title ?? null) ?: ($item->version_title ?? $item->title)),
            'classes' => $item->name.' '.($item->product_title ?: $item->version_title),
            'exams' => (string) $item->title,
        };
    }

    /** The Danh mục "Lọc" offers: a course's or class's category, a test's Kiểm tra category (not its level). */
    private function category(string $tab, object $item): ?string
    {
        return ($tab === 'exams' ? ($item->category_name ?? null) : ($item->category ?? null)) ?: null;
    }

    private function examGroups(int $customerId, int $studentId): array
    {
        $this->assessments->closeOverdue($customerId, $studentId);
        // Rà học viên 2026-12-06, kept when "Bài kiểm tra của tôi" joined this tab (rà UI 2026-12-15): what can still be
        // taken first, the nearest due time first (none last), then the rest as they were.
        $rank = fn (object $r): int => $r->status === 'active' && $r->assignment_status !== 'cancelled' ? 0 : 1;
        $due = fn (object $r): int => $rank($r) === 0 && $r->assignment_due_at ? strtotime((string) $r->assignment_due_at) : PHP_INT_MAX;
        $registrations = $this->assessments->myRegistrations($customerId, $studentId)->values()
            ->map(fn (object $registration, int $index) => [$registration, $index])
            ->sort(fn (array $a, array $b): int => [$rank($a[0]), $due($a[0]), $a[1]] <=> [$rank($b[0]), $due($b[0]), $b[1]])
            ->map(fn (array $pair) => $pair[0])->values();

        // A cancelled registration never taken is left out when the same test shows elsewhere (rà UI 2026-12-17): an
        // assignment cancelled and given again would list the test once per cancelled copy. One taken keeps its results,
        // and the newest of a test cancelled only is kept, so the learner still sees it was cancelled.
        $shown = $registrations->reject(fn (object $r): bool => $r->status === 'cancelled' && (int) $r->attempts_used === 0)
            ->pluck('quiz_id')->flip();
        $keptBlank = [];
        $registrations = $registrations->filter(function (object $r) use ($shown, &$keptBlank): bool {
            if ($r->status !== 'cancelled' || (int) $r->attempts_used > 0) {
                return true;
            }
            if ($shown->has($r->quiz_id) || isset($keptBlank[$r->quiz_id])) {
                return false;
            }
            $keptBlank[$r->quiz_id] = true;

            return true;
        })->values();

        return [
            'current' => $registrations->where('status', 'active')->values(),
            'ended' => $registrations->where('status', '!=', 'active')->values(),
        ];
    }

    /** @return array{status: string, percentage: int, completed: bool} */
    private function progressPayload(object $row): array
    {
        return [
            'status' => (string) $row->status,
            'percentage' => (int) round((float) $row->progress_percentage),
            'completed' => $row->status === 'completed',
        ];
    }

    private function customerId(): int
    {
        $customerId = TenantContext::customerId();
        abort_if(! $customerId, 404);

        return (int) $customerId;
    }
}
