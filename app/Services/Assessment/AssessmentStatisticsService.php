<?php

namespace App\Services\Assessment;

use App\Models\User;
use App\Services\Assessment\QuestionTypes\Scoring;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Thống kê of one quiz, read-only, over the attempts this user may see (AssessmentGradingService scope). Each student
 * counts once, with their điểm chính thức (ADR-0036 Amendment 1.14, D9.7): the best graded attempt across every
 * registration and version of the quiz. Per source question, how often it was answered correctly (objective) or the
 * average score (essay / speaking) in those attempts. A question is identified by its source question across versions.
 */
final class AssessmentStatisticsService
{
    /** At or above: most students get it right. */
    public const EASY_AT = 85.0;

    /** At or below: most students get it wrong. */
    public const HARD_AT = 30.0;

    /** Below this many counted answers a question gets no Dễ / Vừa / Khó: too few to say. */
    public const MIN_FOR_LEVEL = 5;

    /** Khoảng điểm of a Bài thi tổ hợp's spread: 10 bands of 10% (ADR-0036 D5.10.1). */
    public const BANDS = 10;

    public function __construct(private readonly AssessmentGradingService $grading) {}

    /**
     * @return array{summary: array<string, int|float|null>, questions: Collection<int, array<string, mixed>>}
     */
    public function forQuiz(int $customerId, User $user, int $quizId): array
    {
        $attempts = $this->grading->scoped($customerId, $user)
            ->where('a.quiz_id', $quizId)
            ->whereIn('a.status', ['submitted', 'graded'])
            // Not the attempts of a Bài thi tổ hợp's stages: another clock (ADR-0036 D5, Owner 2026-11-27).
            ->whereNull('a.attempt_stage_id')
            ->get(['a.id', 'a.user_id', 'a.status', 'a.grading_status', 'a.score_percentage', 'a.max_score', 'a.passed', 'a.grade_label', 'a.submitted_at']);
        $official = $this->officials($attempts);

        return ['summary' => $this->summary($attempts, $official, $this->scaleMax($customerId, $quizId, $official)), 'grades' => $this->grades($customerId, $quizId, $official),
            'questions' => $this->questions($customerId, $quizId, $official->pluck('id')),
            'draw' => $this->drawLines($customerId, $quizId, $official->pluck('id')),
            'variants' => $this->variantSlots($customerId, $quizId, $official->pluck('id'))];
    }

    /**
     * Theo dòng luật (ADR-0039 D5.3): for the newest version that draws, each rule line with how often its questions
     * were met in the official attempts and how often they were right (by parts, the share of the points). Null when no
     * version of the quiz draws.
     *
     * @param  Collection<int, int>  $attemptIds
     * @return array{version_no: int, lines: list<array{line: int, rule: array<string, mixed>, seen: int, rate: float|null}>}|null
     */
    /**
     * Theo vị trí (ADR-0042 D7.1): each position with câu tương đương in the newest version that has them, how many
     * questions it may show, how often it was answered in the official attempts and how often right, whichever one showed.
     *
     * @param  Collection<int, int>  $attemptIds
     * @return array{version_no: int, positions: list<array{position: int, type: string, candidates: int, seen: int, rate: float|null}>}|null
     */
    private function variantSlots(int $customerId, int $quizId, Collection $attemptIds): ?array
    {
        $version = DB::table(AssessmentQuizService::VERSIONS_TABLE.' as v')->where('v.customer_id', $customerId)->where('v.quiz_id', $quizId)
            ->whereExists(fn ($query) => $query->selectRaw('1')->from(AssessmentQuizPublishService::VERSION_QUESTIONS_TABLE.' as vq')
                ->whereColumn('vq.quiz_version_id', 'v.id')->where('vq.customer_id', $customerId)->whereNotNull('vq.variant_slot'))
            ->orderByDesc('v.version_no')->first(['v.id', 'v.version_no']);
        if (! $version) {
            return null;
        }
        $rows = DB::table(AssessmentQuizPublishService::VERSION_QUESTIONS_TABLE)->where('customer_id', $customerId)
            ->where('quiz_version_id', $version->id)->whereNotNull('variant_slot')->orderBy('sort_order')
            ->get(['id', 'variant_slot', 'sort_order', 'question_type', 'question_snapshot']);
        $answers = $attemptIds->isEmpty() ? collect() : DB::table(AssessmentAttemptService::ANSWERS_TABLE)
            ->where('customer_id', $customerId)->whereIn('attempt_id', $attemptIds)->whereIn('quiz_version_question_id', $rows->pluck('id'))
            ->get(['quiz_version_question_id', 'is_correct', 'score', 'max_score', 'grading_status'])
            // A question graded by hand counts once graded.
            ->reject(fn (object $answer) => $answer->grading_status === 'pending')->groupBy('quiz_version_question_id');
        // Each answer by the share of its points it earned.
        $rate = fn (Collection $given): ?float => $given->isEmpty() ? null : round($given->sum(fn (object $answer) => (float) $answer->max_score > 0
            ? (float) $answer->score / (float) $answer->max_score : (float) (bool) $answer->is_correct) / $given->count() * 100, 1);

        return ['version_no' => (int) $version->version_no, 'positions' => $rows->groupBy(fn (object $row) => (int) $row->variant_slot)
            ->sortKeys()->map(function (Collection $group, int $slot) use ($answers, $rate): array {
                $given = $group->flatMap(fn (object $row) => $answers->get($row->id, collect()));
                // D7.5: opening a position shows each of its questions, each on the attempts that showed it.
                $questions = $group->map(function (object $row) use ($answers, $rate): array {
                    $snapshot = json_decode((string) $row->question_snapshot, true) ?: [];
                    $mine = $answers->get($row->id, collect());

                    return ['original' => ! AssessmentPaperOrder::isVariant($row), 'seen' => $mine->count(), 'rate' => $rate($mine),
                        'prompt' => AssessmentMarkup::plain((string) ($snapshot['prompt'] ?? ''), $snapshot['content_format'] ?? null, $row->question_type === 'fill_blank')];
                })->sortByDesc('original')->values()->all();

                return ['position' => $slot, 'type' => (string) $group->first()->question_type, 'candidates' => $group->count(),
                    'seen' => $given->count(), 'rate' => $rate($given), 'questions' => $questions];
            })->values()->all()];
    }

    private function drawLines(int $customerId, int $quizId, Collection $attemptIds): ?array
    {
        $version = DB::table(AssessmentQuizService::VERSIONS_TABLE)->where('customer_id', $customerId)->where('quiz_id', $quizId)
            ->whereNotNull('draw_rules')->orderByDesc('version_no')->first(['id', 'version_no', 'draw_rules']);
        if (! $version) {
            return null;
        }
        $answers = $attemptIds->isEmpty() ? collect() : DB::table(AssessmentAttemptService::ANSWERS_TABLE.' as an')
            ->join(AssessmentQuizPublishService::VERSION_QUESTIONS_TABLE.' as vq', function ($join): void {
                $join->on('vq.id', '=', 'an.quiz_version_question_id')->on('vq.customer_id', '=', 'an.customer_id');
            })
            ->where('an.customer_id', $customerId)->whereIn('an.attempt_id', $attemptIds)->where('vq.quiz_version_id', $version->id)
            ->get(['vq.draw_line', 'vq.scoring_method', 'an.is_correct', 'an.score', 'an.max_score'])
            ->groupBy('draw_line');

        return ['version_no' => (int) $version->version_no, 'lines' => collect(AssessmentDrawRules::decode($version->draw_rules) ?? [])
            ->map(function (array $rule, int $i) use ($answers): array {
                $given = $answers->get($i + 1, collect());

                return ['line' => $i + 1, 'rule' => $rule, 'seen' => $given->count(),
                    'rate' => $given->isEmpty() ? null : round($given->sum(fn (object $answer) => ($answer->scoring_method ?? Scoring::ALL_OR_NOTHING) !== Scoring::ALL_OR_NOTHING
                        ? ((float) $answer->max_score > 0 ? (float) $answer->score / (float) $answer->max_score : 0.0)
                        : (float) (bool) $answer->is_correct) / $given->count() * 100, 1)];
            })->values()->all()];
    }

    /**
     * Thống kê of a Bài thi tổ hợp (ADR-0036 D5.10): the totals as any quiz plus the spread of scores, each stage and
     * the quizzes of its elective stages. Only composite attempts whose grading is done count; the versions are taken
     * together, a stage known by its number and named after the newest version.
     *
     * @return array{summary: array<string, int|float|null>, distribution: list<int>, stages: list<array<string, mixed>>}
     */
    public function forComposite(int $customerId, User $user, int $quizId): array
    {
        $attempts = $this->grading->scoped($customerId, $user)
            ->where('a.quiz_id', $quizId)->whereIn('a.status', ['submitted', 'graded'])->whereNull('a.attempt_stage_id')
            ->get(['a.id', 'a.user_id', 'a.status', 'a.grading_status', 'a.score_percentage', 'a.max_score', 'a.passed', 'a.grade_label', 'a.submitted_at']);
        $official = $this->officials($attempts);

        $distribution = array_fill(0, self::BANDS, 0);
        foreach ($official as $attempt) {
            $distribution[min(self::BANDS - 1, (int) floor((float) $attempt->score_percentage / (100 / self::BANDS)))]++;
        }

        return ['summary' => $this->summary($attempts, $official, $this->scaleMax($customerId, $quizId, $official)), 'distribution' => $distribution, 'grades' => $this->grades($customerId, $quizId, $official),
            'stages' => $this->stages($customerId, $quizId, $official->pluck('id'))];
    }

    /**
     * Phân bố xếp loại (ADR-0036 Amendment 1.22, D9.8.10): how many official attempts reached each label, in the order of
     * the newest version's scale, then labels only older versions had. Empty when no version of the quiz has a scale.
     *
     * @param  Collection<int, object>  $official
     * @return list<array{label: string, count: int, share: float}>
     */
    private function grades(int $customerId, int $quizId, Collection $official): array
    {
        $labels = DB::table(AssessmentQuizService::VERSIONS_TABLE)->where('customer_id', $customerId)->where('quiz_id', $quizId)
            ->whereNotNull('grade_scale')->orderByDesc('version_no')->pluck('grade_scale')
            ->flatMap(fn ($scale) => array_column(GradeScale::decode($scale), 'label'))->unique()->values();
        if ($labels->isEmpty()) {
            return [];
        }
        $counts = $official->whereNotNull('grade_label')->countBy('grade_label');
        $total = $official->count();

        return $labels->map(fn (string $label) => ['label' => $label, 'count' => (int) ($counts[$label] ?? 0),
            'share' => $total > 0 ? round((int) ($counts[$label] ?? 0) / $total * 100, 1) : 0.0])->all();
    }

    /**
     * Each student's điểm chính thức (D9.7): their best graded attempt; a student with none graded yet has none.
     *
     * @param  Collection<int, object>  $attempts
     * @return Collection<int, object>
     */
    private function officials(Collection $attempts): Collection
    {
        return $attempts->groupBy('user_id')->map(fn (Collection $mine) => AssessmentAttemptService::official($mine))->filter()->values();
    }

    /**
     * Students, not attempts (D9.7.5): `submitted` students with a handed-in attempt, `graded` those with a điểm chính
     * thức, `pending` those still waiting for grading only; `attempts` every attempt handed in. The score figures come
     * from the official attempts.
     *
     * @param  Collection<int, object>  $attempts
     * @param  Collection<int, object>  $final  the official attempts
     * @return array<string, int|float|null>
     */
    private function summary(Collection $attempts, Collection $final, ?float $max = null): array
    {
        $percentages = $final->pluck('score_percentage')->map(fn ($value) => (float) $value);
        $judged = $final->filter(fn ($attempt) => $attempt->passed !== null);
        $students = $attempts->pluck('user_id')->unique()->count();
        // The same figures in the test's own points (rà UI 2026-12-17): a rate of the scale `max`.
        $points = fn (float $rate): ?float => $max === null ? null : round($rate * $max / 100, 2);

        return [
            'submitted' => $students,
            'attempts' => $attempts->count(),
            'pending' => $students - $final->count(),
            'graded' => $final->count(),
            'average' => $final->isEmpty() ? null : round($percentages->avg(), 1),
            'highest' => $final->isEmpty() ? null : round($percentages->max(), 1),
            'lowest' => $final->isEmpty() ? null : round($percentages->min(), 1),
            'max' => $final->isEmpty() ? null : $max,
            'average_points' => $final->isEmpty() ? null : $points($percentages->avg()),
            'highest_points' => $final->isEmpty() ? null : $points($percentages->max()),
            'lowest_points' => $final->isEmpty() ? null : $points($percentages->min()),
            'pass_rate' => $judged->isEmpty() ? null : round($judged->filter(fn ($a) => (bool) $a->passed)->count() / $judged->count() * 100, 1),
        ];
    }

    /**
     * The scale the points of the summary are on: the official attempts' maximum when they share one, else the newest
     * version's total (versions of other totals are put on it by their rate).
     *
     * @param  Collection<int, object>  $official
     */
    private function scaleMax(int $customerId, int $quizId, Collection $official): ?float
    {
        $maxes = $official->pluck('max_score')->filter(fn ($value) => $value !== null)->map(fn ($value) => (float) $value)->unique();
        if ($maxes->count() === 1) {
            return $maxes->first() > 0 ? $maxes->first() : null;
        }
        $total = DB::table(AssessmentQuizService::VERSIONS_TABLE)->where('customer_id', $customerId)->where('quiz_id', $quizId)
            ->orderByDesc('version_no')->value('total_points');

        return $total !== null && (float) $total > 0 ? (float) $total : null;
    }

    /**
     * Each stage of the composite attempts given (D5.10.2–3): its points (the ones counted in the total), how many
     * passed it with no answer at all, and for an elective stage how often each quiz was chosen and its average.
     *
     * @param  Collection<int, int>  $attemptIds
     * @return list<array<string, mixed>>
     */
    private function stages(int $customerId, int $quizId, Collection $attemptIds): array
    {
        // The newest version names the stages and says which are elective.
        $newest = DB::table(AssessmentCompositeService::VERSION_STAGES_TABLE.' as vs')
            ->join(AssessmentQuizService::VERSIONS_TABLE.' as v', 'v.id', '=', 'vs.quiz_version_id')
            ->where('vs.customer_id', $customerId)->where('v.customer_id', $customerId)->where('v.quiz_id', $quizId)
            ->orderByDesc('v.version_no')->orderBy('vs.stage_no')
            ->get(['vs.stage_no', 'vs.title', 'vs.choose_count', 'vs.max_points', 'v.version_no'])
            ->groupBy('stage_no')->map(fn (Collection $rows) => $rows->first())->sortKeys();
        $rows = $attemptIds->isEmpty() ? collect() : DB::table(AssessmentCompositeAttemptService::STAGES_TABLE)
            ->where('customer_id', $customerId)->whereIn('attempt_id', $attemptIds)->get(['id', 'stage_no', 'score', 'max_score', 'is_eliminated']);
        $children = $rows->isEmpty() ? collect() : DB::table(AssessmentAttemptService::TABLE.' as c')
            ->join(AssessmentQuizService::TABLE.' as z', function ($join): void {
                $join->on('z.id', '=', 'c.quiz_id')->on('z.customer_id', '=', 'c.customer_id');
            })
            ->where('c.customer_id', $customerId)->whereIn('c.attempt_stage_id', $rows->pluck('id'))
            ->get(['c.id', 'c.attempt_stage_id', 'c.quiz_id', 'c.score_percentage', 'z.title']);
        $answered = $children->isEmpty() ? collect() : DB::table(AssessmentAttemptService::ANSWERS_TABLE)
            ->where('customer_id', $customerId)->whereIn('attempt_id', $children->pluck('id'))->whereNotNull('answered_at')
            ->distinct()->pluck('attempt_id')->flip();
        $childrenOf = $children->groupBy('attempt_stage_id');

        return $newest->map(function (object $stage) use ($rows, $childrenOf, $answered): array {
            $mine = $rows->where('stage_no', $stage->stage_no);
            $scores = $mine->pluck('score')->filter(fn ($value) => $value !== null)->map(fn ($value) => (float) $value);
            $kids = $mine->flatMap(fn (object $row) => $childrenOf->get($row->id, collect()));

            return [
                'stage_no' => (int) $stage->stage_no,
                'title' => (string) $stage->title,
                'max' => (float) $stage->max_points,
                'count' => $scores->count(),
                'average' => $scores->isEmpty() ? null : round($scores->avg(), 2),
                'highest' => $scores->isEmpty() ? null : round($scores->max(), 2),
                'lowest' => $scores->isEmpty() ? null : round($scores->min(), 2),
                // Bỏ chặng: not one answer in any of the stage's quizzes (or no quiz chosen).
                'skipped' => $mine->filter(fn (object $row) => $childrenOf->get($row->id, collect())
                    ->every(fn (object $child) => ! $answered->has($child->id)))->count(),
                // Số bài liệt (ADR-0036 Amendment 1.20, D5.13.4); null when no version of the stage had a failing mark.
                'eliminated' => $mine->contains(fn (object $row) => $row->is_eliminated !== null)
                    ? $mine->filter(fn (object $row) => (int) $row->is_eliminated === 1)->count() : null,
                'choices' => $stage->choose_count === null ? null : $kids->groupBy('quiz_id')
                    ->map(fn (Collection $group) => [
                        'title' => (string) $group->first()->title,
                        'chosen' => $group->count(),
                        'average' => round($group->avg(fn (object $child) => (float) $child->score_percentage), 1),
                    ])->sortByDesc('chosen')->values()->all(),
            ];
        })->values()->all();
    }

    /**
     * @param  Collection<int, int>  $attemptIds
     * @return Collection<int, array<string, mixed>>
     */
    private function questions(int $customerId, int $quizId, Collection $attemptIds): Collection
    {
        // Every frozen question of the quiz's versions; the newest version gives the order and the wording.
        $versionQuestions = DB::table(AssessmentQuizPublishService::VERSION_QUESTIONS_TABLE.' as vq')
            ->join(AssessmentQuizService::VERSIONS_TABLE.' as v', 'v.id', '=', 'vq.quiz_version_id')
            ->where('vq.customer_id', $customerId)->where('v.customer_id', $customerId)->where('v.quiz_id', $quizId)
            ->orderByDesc('v.version_no')->orderBy('vq.sort_order')
            ->get(['vq.id', 'vq.question_id', 'vq.question_type', 'vq.scoring_method', 'vq.requires_manual_grading', 'vq.question_snapshot', 'vq.draw_line',
                'vq.variant_slot', 'vq.sort_order', 'v.version_no']);

        $answers = $attemptIds->isEmpty() ? collect() : DB::table(AssessmentAttemptService::ANSWERS_TABLE)
            ->where('customer_id', $customerId)
            ->whereIn('attempt_id', $attemptIds)
            ->whereIn('quiz_version_question_id', $versionQuestions->pluck('id'))
            ->get(['quiz_version_question_id', 'is_correct', 'score', 'max_score', 'grading_status']);
        $sourceOf = $versionQuestions->pluck('question_id', 'id');
        // Điểm từng phần (ADR-0036 D9): an answer to a question scored by parts counts its share of the points.
        $byParts = $versionQuestions->filter(fn (object $vq) => ($vq->scoring_method ?? Scoring::ALL_OR_NOTHING) !== Scoring::ALL_OR_NOTHING)
            ->pluck('id')->map(fn ($id) => (int) $id)->flip();
        $answersBySource = $answers->groupBy(fn ($answer) => $sourceOf[$answer->quiz_version_question_id]);
        // Sửa đáp án (ADR-0036 Amendment 1.8, D9.6): frozen questions with answers, and those whose key was corrected.
        $answered = $answers->pluck('quiz_version_question_id')->map(fn ($id) => (int) $id)->unique()->flip();
        $corrected = DB::table(AssessmentKeyCorrectionService::TABLE)->where('customer_id', $customerId)->where('is_current', true)
            ->whereIn('quiz_version_question_id', $versionQuestions->pluck('id'))->pluck('quiz_version_question_id')->map(fn ($id) => (int) $id)->flip();

        $newestVersion = $versionQuestions->max('version_no');

        return $versionQuestions->groupBy('question_id')
            // A pool question of a version that draws (ADR-0039 D5.3) is listed once it has been met.
            ->reject(fn (Collection $rows, $questionId) => $rows->every(fn (object $vq) => $vq->draw_line !== null)
                && ! $answersBySource->has($questionId))
            // So is every question of a position with câu tương đương, its original too (ADR-0042 D7.5).
            ->reject(fn (Collection $rows, $questionId) => $rows->every(fn (object $vq) => $vq->variant_slot !== null)
                && ! $answersBySource->has($questionId))
            ->map(function (Collection $rows, $questionId) use ($answersBySource, $newestVersion, $byParts, $answered, $corrected): array {
                $latest = $rows->first();
                $snapshot = json_decode((string) $latest->question_snapshot, true) ?: [];
                $given = $answersBySource->get($questionId, collect());
                $manual = (bool) $latest->requires_manual_grading;

                if ($manual) {
                    $graded = $given->where('grading_status', 'graded');
                    $max = $graded->sum(fn ($a) => (float) $a->max_score);
                    $rate = $max > 0 ? round($graded->sum(fn ($a) => (float) $a->score) / $max * 100, 1) : null;
                    $counted = $graded->count();
                } else {
                    $counted = $given->count();
                    // Right or not; by parts, the score earned over the points (core_assessment_answers Amendment D8–D9).
                    $rate = $counted > 0 ? round($given->sum(fn ($a) => $byParts->has((int) $a->quiz_version_question_id)
                        ? ((float) $a->max_score > 0 ? (float) $a->score / (float) $a->max_score : 0.0)
                        : (float) (bool) $a->is_correct) / $counted * 100, 1) : null;
                }

                return [
                    'question_id' => (int) $questionId,
                    'prompt' => AssessmentMarkup::plain((string) ($snapshot['prompt'] ?? ''), $snapshot['content_format'] ?? null, $latest->question_type === 'fill_blank'),
                    'type' => (string) $latest->question_type,
                    'manual' => $manual,
                    'answered' => $given->count(),
                    'counted' => $counted,
                    'pending' => $manual ? $given->where('grading_status', 'pending')->count() : 0,
                    'rate' => $rate,
                    'level' => $rate === null || $counted < self::MIN_FOR_LEVEL
                        ? null
                        : ($rate >= self::EASY_AT ? 'easy' : ($rate <= self::HARD_AT ? 'hard' : 'medium')),
                    'in_current' => (int) $latest->version_no === (int) $newestVersion,
                    // Câu tương đương của vị trí N (ADR-0042 D7.2).
                    'variant_of_position' => AssessmentPaperOrder::isVariant($latest) ? (int) $latest->variant_slot : null,
                    // The newest frozen question that has answers: the one "Sửa đáp án" opens (rows come newest first).
                    'correctable' => $manual ? null : (($target = $rows->first(fn (object $vq) => $answered->has((int) $vq->id))) ? (int) $target->id : null),
                    'corrected' => $rows->contains(fn (object $vq) => $corrected->has((int) $vq->id)),
                ];
            })
            ->values();
    }
}
