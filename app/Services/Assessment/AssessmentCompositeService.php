<?php

namespace App\Services\Assessment;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Bài thi tổ hợp, authoring side (ADR-0036 D5): the stages of a composite draft and the component quizzes in each,
 * and what publishing checks. A composite is a quiz row (`quiz_kind = composite`) so it shares registrations, Lượt giao,
 * attempts and result modes with single quizzes; its structure is stages instead of sections and questions.
 *
 * Admins pick any quiz of the tenant as a component, teachers only their own (D5.8); a component is a published single
 * quiz that is not practice, at most once in the whole composite.
 */
final class AssessmentCompositeService
{
    public const STAGES_TABLE = 'core_assessment_quiz_stages';

    public const STAGE_ITEMS_TABLE = 'core_assessment_quiz_stage_items';

    public const VERSION_STAGES_TABLE = 'core_assessment_quiz_version_stages';

    public const VERSION_STAGE_ITEMS_TABLE = 'core_assessment_quiz_version_stage_items';

    public const MAX_STAGES = 10;

    /** Đề of an elective stage: N from 2 to MAX_ELECTIVE, K from 1 to N − 1. */
    public const MAX_ELECTIVE = 10;

    public const MAX_STAGE_MINUTES = 600;

    /** Giờ nghỉ sau một chặng, phút (ADR-0036 Amendment 1.5, D5.9). */
    public const MAX_BREAK_MINUTES = 60;

    /** Chặng Nói hẹn giờ (ADR-0038 D1): a buổi hỏi of 1–120 minutes, a due time of 1–60 days from the start. */
    public const MAX_INTERVIEW_MINUTES = 120;

    public const DEFAULT_INTERVIEW_MINUTES = 15;

    public const MAX_INTERVIEW_DUE_DAYS = 60;

    public const DEFAULT_INTERVIEW_DUE_DAYS = 14;

    public function __construct(private readonly AssessmentQuizService $quizzes) {}

    /** A composite draft this user may edit, or 404 (a single quiz is not one). */
    public function find(int $customerId, User $user, int $quizId, bool $lock = false): object
    {
        $quiz = $this->quizzes->find($customerId, $user, $quizId, $lock);
        abort_if($quiz->quiz_kind !== 'composite', 404);

        return $quiz;
    }

    /**
     * The stages in order, each with its component quizzes (`items`): title, state, mode and what the current version
     * holds (questions, points), so the page can say what publishing would freeze.
     *
     * @return Collection<int, object>
     */
    public function stages(int $customerId, int $quizId): Collection
    {
        $stages = DB::table(self::STAGES_TABLE)->where('customer_id', $customerId)->where('quiz_id', $quizId)->orderBy('sort_order')->get();
        $items = DB::table(self::STAGE_ITEMS_TABLE.' as i')
            ->join(AssessmentQuizService::TABLE.' as z', function ($join): void {
                $join->on('z.id', '=', 'i.component_quiz_id')->on('z.customer_id', '=', 'i.customer_id');
            })
            ->leftJoin(AssessmentQuizService::VERSIONS_TABLE.' as v', function ($join): void {
                $join->on('v.id', '=', 'z.current_version_id')->on('v.customer_id', '=', 'z.customer_id');
            })
            ->where('i.customer_id', $customerId)->whereIn('i.stage_id', $stages->pluck('id'))
            ->orderBy('i.sort_order')
            // A chặng Nói hẹn giờ takes a quiz of speaking questions only (ADR-0038 D1.2).
            ->selectSub(fn ($query) => $query->from(AssessmentQuizPublishService::VERSION_QUESTIONS_TABLE.' as vq')->selectRaw('count(*)')
                ->whereColumn('vq.quiz_version_id', 'v.id')->whereColumn('vq.customer_id', 'v.customer_id')
                ->where('vq.question_type', '<>', 'speaking'), 'non_speaking')
            ->addSelect(['i.id', 'i.stage_id', 'i.component_quiz_id', 'i.sort_order', 'z.title', 'z.status', 'z.quiz_kind',
                // The mode of the version a publish freezes, not of a draft changed since (ADR-0036 D5.1).
                'v.assessment_type', 'z.created_by', 'z.current_version_id', 'v.version_no', 'v.question_count', 'v.total_points', 'v.listen_limit', 'v.draw_rules'])
            ->get()
            ->groupBy('stage_id');

        return $stages->each(function (object $stage) use ($items): void {
            $stage->items = $items->get($stage->id, collect())->values();
        });
    }

    public function stage(int $customerId, int $quizId, int $stageId): object
    {
        $stage = DB::table(self::STAGES_TABLE)->where('customer_id', $customerId)->where('quiz_id', $quizId)->where('id', $stageId)->first();
        abort_if(! $stage, 404);

        return $stage;
    }

    /**
     * Adds or changes a stage. A fixed stage (`choose_count` null) holds one quiz; an elective one N quizzes of which the
     * student takes K, and must convert its points so every choice weighs the same (Owner 2026-11-27).
     *
     * A chặng Nói hẹn giờ (ADR-0038 D1) holds one quiz, has no break and stays last; a composite has at most one.
     *
     * @param  array{title: string, duration_minutes: int, break_minutes: int, choose_count: int|null, converted_points: string|null, score_method: string, score_table: string|null, eliminatory_score: string|null, stage_mode: string, interview_due_days: int|null}  $data
     */
    public function saveStage(int $customerId, User $user, int $quizId, ?int $stageId, array $data): int
    {
        return DB::transaction(function () use ($customerId, $user, $quizId, $stageId, $data): int {
            $this->find($customerId, $user, $quizId, true);
            $count = $stageId === null ? 0 : DB::table(self::STAGE_ITEMS_TABLE)->where('customer_id', $customerId)
                ->where('stage_id', $this->stage($customerId, $quizId, $stageId)->id)->count();
            $this->assertStage($data, $count);
            $interview = $data['stage_mode'] === 'interview';
            if ($interview && DB::table(self::STAGES_TABLE)->where('customer_id', $customerId)->where('quiz_id', $quizId)
                ->where('stage_mode', 'interview')->when($stageId !== null, fn ($query) => $query->where('id', '<>', $stageId))->exists()) {
                throw ValidationException::withMessages(['stage_type' => __('lf.LF_assessment_composite_error_interview_one')]);
            }
            if ($interview && $count === 1 && $stageId !== null && ! $this->speakingOnly($customerId, $this->stageComponentIds($customerId, $stageId))) {
                throw ValidationException::withMessages(['stage_type' => __('lf.LF_assessment_composite_error_interview_speaking')]);
            }
            $now = now();
            $values = [
                'title' => $data['title'],
                'duration_minutes' => $data['duration_minutes'],
                'break_minutes' => $interview ? 0 : $data['break_minutes'],
                'choose_count' => $interview ? null : $data['choose_count'],
                'converted_points' => $data['converted_points'],
                'score_method' => $data['score_method'],
                'score_table' => $data['score_table'],
                'eliminatory_score' => $data['eliminatory_score'],
                'stage_mode' => $data['stage_mode'],
                'interview_due_days' => $interview ? $data['interview_due_days'] : null,
                'updated_at' => $now,
            ];

            if ($stageId !== null) {
                DB::table(self::STAGES_TABLE)->where('customer_id', $customerId)->where('id', $stageId)->update($values);
            } else {
                $stages = DB::table(self::STAGES_TABLE)->where('customer_id', $customerId)->where('quiz_id', $quizId);
                if ((clone $stages)->count() >= self::MAX_STAGES) {
                    throw ValidationException::withMessages(['title' => __('lf.LF_assessment_composite_error_max_stages', ['max' => self::MAX_STAGES])]);
                }
                $stageId = DB::table(self::STAGES_TABLE)->insertGetId($values + [
                    'customer_id' => $customerId,
                    'quiz_id' => $quizId,
                    'sort_order' => (int) (clone $stages)->max('sort_order') + 1,
                    'created_at' => $now,
                ]);
            }
            $this->keepInterviewLast($customerId, $quizId);
            $this->touch($customerId, $quizId);

            return $stageId;
        });
    }

    /** Deletes a stage and its quizzes from the draft; published versions keep theirs. */
    public function deleteStage(int $customerId, User $user, int $quizId, int $stageId): void
    {
        DB::transaction(function () use ($customerId, $user, $quizId, $stageId): void {
            $this->find($customerId, $user, $quizId, true);
            $this->stage($customerId, $quizId, $stageId);
            DB::table(self::STAGE_ITEMS_TABLE)->where('customer_id', $customerId)->where('stage_id', $stageId)->delete();
            DB::table(self::STAGES_TABLE)->where('customer_id', $customerId)->where('id', $stageId)->delete();
            $this->renumber(self::STAGES_TABLE, $customerId, ['quiz_id' => $quizId], $this->stageIds($customerId, $quizId));
            $this->touch($customerId, $quizId);
        });
    }

    public function moveStage(int $customerId, User $user, int $quizId, int $stageId, int $direction): void
    {
        DB::transaction(function () use ($customerId, $user, $quizId, $stageId, $direction): void {
            $this->find($customerId, $user, $quizId, true);
            $ids = $this->stageIds($customerId, $quizId);
            $index = array_search($stageId, $ids, true);
            abort_if($index === false, 404);
            $target = $index + ($direction < 0 ? -1 : 1);
            if ($target < 0 || $target >= count($ids)) {
                return;
            }
            // The chặng Nói hẹn giờ stays last (ADR-0038 D1.4): it does not move, nothing moves past it.
            if ($this->interviewStageIds($customerId, [$ids[$index], $ids[$target]]) !== []) {
                return;
            }
            [$ids[$index], $ids[$target]] = [$ids[$target], $ids[$index]];
            $this->renumber(self::STAGES_TABLE, $customerId, ['quiz_id' => $quizId], $ids);
            $this->touch($customerId, $quizId);
        });
    }

    /**
     * Quizzes this user may put in the composite: published single quizzes, not practice, not in it yet (D5.1, D5.8).
     *
     * @return Collection<int, object>
     */
    public function available(int $customerId, User $user, int $quizId, bool $speakingOnly = false): Collection
    {
        return $this->quizzes->scoped($customerId, $user, 'z')
            ->join(AssessmentQuizService::VERSIONS_TABLE.' as v', function ($join): void {
                $join->on('v.id', '=', 'z.current_version_id')->on('v.customer_id', '=', 'z.customer_id');
            })
            ->where('z.quiz_kind', 'single')->where('z.status', 'published')->where('v.assessment_type', '<>', 'practice')
            // A quiz that draws each attempt is no stage's quiz (ADR-0039 D1.4).
            ->whereNull('v.draw_rules')
            // A chặng Nói hẹn giờ offers quizzes of speaking questions only (ADR-0038 D1.2).
            ->when($speakingOnly, fn ($query) => $query->where('v.question_count', '>', 0)
                ->whereNotExists(fn ($sub) => $sub->from(AssessmentQuizPublishService::VERSION_QUESTIONS_TABLE.' as vq')
                    ->whereColumn('vq.quiz_version_id', 'v.id')->whereColumn('vq.customer_id', 'v.customer_id')
                    ->where('vq.question_type', '<>', 'speaking')))
            ->whereNotIn('z.id', $this->componentIds($customerId, $quizId)->all() ?: [0])
            ->orderBy('z.title')
            ->get(['z.id', 'z.title', 'v.assessment_type', 'v.question_count', 'v.total_points']);
    }

    /**
     * Adds quizzes at the end of a stage. A fixed stage takes one, an elective one up to MAX_ELECTIVE.
     *
     * @param  list<int>  $componentIds
     */
    public function addItems(int $customerId, User $user, int $quizId, int $stageId, array $componentIds): int
    {
        return DB::transaction(function () use ($customerId, $user, $quizId, $stageId, $componentIds): int {
            $this->find($customerId, $user, $quizId, true);
            $stage = $this->stage($customerId, $quizId, $stageId);
            $allowed = $this->available($customerId, $user, $quizId)->pluck('id')->map(fn ($id) => (int) $id);
            if (collect($componentIds)->contains(fn (int $id) => ! $allowed->contains($id))) {
                throw ValidationException::withMessages(['quiz_ids' => __('lf.LF_assessment_composite_error_component')]);
            }
            $items = DB::table(self::STAGE_ITEMS_TABLE)->where('customer_id', $customerId)->where('stage_id', $stageId);
            $count = (clone $items)->count() + count($componentIds);
            if ($stage->stage_mode === 'interview' && ! $this->speakingOnly($customerId, $componentIds)) {
                throw ValidationException::withMessages(['quiz_ids' => __('lf.LF_assessment_composite_error_interview_speaking')]);
            }
            $max = $stage->choose_count === null ? 1 : self::MAX_ELECTIVE;
            if ($count > $max) {
                throw ValidationException::withMessages(['quiz_ids' => $stage->choose_count === null
                    ? __('lf.LF_assessment_composite_error_fixed_one')
                    : __('lf.LF_assessment_composite_error_elective_max', ['max' => self::MAX_ELECTIVE])]);
            }

            $now = now();
            $order = (int) (clone $items)->max('sort_order');
            DB::table(self::STAGE_ITEMS_TABLE)->insert(array_map(fn (int $id, int $i) => [
                'customer_id' => $customerId,
                'stage_id' => $stageId,
                'component_quiz_id' => $id,
                'sort_order' => $order + $i + 1,
                'created_at' => $now,
                'updated_at' => $now,
            ], $componentIds, array_keys($componentIds)));
            $this->touch($customerId, $quizId);

            return count($componentIds);
        });
    }

    public function removeItem(int $customerId, User $user, int $quizId, int $itemId): void
    {
        DB::transaction(function () use ($customerId, $user, $quizId, $itemId): void {
            $this->find($customerId, $user, $quizId, true);
            $item = DB::table(self::STAGE_ITEMS_TABLE.' as i')
                ->join(self::STAGES_TABLE.' as s', function ($join): void {
                    $join->on('s.id', '=', 'i.stage_id')->on('s.customer_id', '=', 'i.customer_id');
                })
                ->where('i.customer_id', $customerId)->where('s.quiz_id', $quizId)->where('i.id', $itemId)->first(['i.id', 'i.stage_id']);
            abort_if(! $item, 404);
            DB::table(self::STAGE_ITEMS_TABLE)->where('customer_id', $customerId)->where('id', $itemId)->delete();
            $this->renumber(self::STAGE_ITEMS_TABLE, $customerId, ['stage_id' => (int) $item->stage_id],
                DB::table(self::STAGE_ITEMS_TABLE)->where('customer_id', $customerId)->where('stage_id', $item->stage_id)
                    ->orderBy('sort_order')->pluck('id')->map(fn ($id) => (int) $id)->all());
            $this->touch($customerId, $quizId);
        });
    }

    /**
     * What stops the draft from being published (D5.6): no stage, a stage without the quizzes its rule needs, a component
     * that is no longer a published single non-practice quiz, or one a teacher did not create.
     *
     * @param  Collection<int, object>  $stages  self::stages()
     * @return list<string>
     */
    public function problems(User $user, Collection $stages): array
    {
        $errors = [];
        if ($stages->isEmpty()) {
            $errors[] = __('lf.LF_assessment_composite_publish_error_empty');
        } elseif ($stages->every(fn (object $stage) => $stage->stage_mode === 'interview')) {
            $errors[] = __('lf.LF_assessment_composite_publish_error_interview_alone');
        }
        foreach ($stages as $stage) {
            if ($stage->stage_mode === 'interview' && $stage->items->contains(fn (object $item) => (int) $item->non_speaking > 0)) {
                $errors[] = __('lf.LF_assessment_composite_publish_error_interview_speaking', ['stage' => $stage->title]);
            }
            $count = $stage->items->count();
            if ($stage->choose_count === null && $count !== 1) {
                $errors[] = __('lf.LF_assessment_composite_publish_error_fixed', ['stage' => $stage->title]);
            }
            if ($stage->choose_count !== null && ($count < 2 || (int) $stage->choose_count >= $count)) {
                $errors[] = __('lf.LF_assessment_composite_publish_error_elective', ['stage' => $stage->title]);
            }
            $errors = [...$errors, ...$this->scoringProblems($stage)];
            foreach ($stage->items as $item) {
                if ($item->status !== 'published' || $item->current_version_id === null || $item->quiz_kind !== 'single'
                    || $item->assessment_type === 'practice' || $item->draw_rules !== null) {
                    $errors[] = __('lf.LF_assessment_composite_publish_error_component', ['quiz' => $item->title]);
                } elseif ($user->role !== 'customer_admin' && (int) $item->created_by !== (int) $user->id) {
                    $errors[] = __('lf.LF_assessment_composite_publish_error_owner', ['quiz' => $item->title]);
                }
            }
        }

        return array_values(array_unique($errors));
    }

    /**
     * What the stage's scoring needs from its quizzes (Amendment 1.20, D5.11.5, D5.13.1): a table reads raw points, so
     * its quizzes are worth the same and its last row is within reach; a failing mark is below the stage's maximum.
     *
     * @return list<string>
     */
    private function scoringProblems(object $stage): array
    {
        $totals = $stage->items->pluck('total_points')->filter(fn ($points) => $points !== null)->map(fn ($points) => (float) $points);
        if ($totals->isEmpty()) {
            return [];
        }
        $errors = [];
        $rawMax = $totals->first() * ($stage->choose_count ?? 1);
        if (($stage->score_method ?? 'raw') === 'table') {
            if ($totals->unique()->count() > 1) {
                $errors[] = __('lf.LF_assessment_composite_publish_error_table_totals', ['stage' => $stage->title]);
            } elseif ((collect(CompositeScoring::decode($stage->score_table))->last()['from'] ?? 0) > $rawMax + 0.000001) {
                $errors[] = __('lf.LF_assessment_composite_publish_error_table_reach', ['stage' => $stage->title, 'max' => CompositeScoring::show($rawMax)]);
            }
        }
        if ($stage->eliminatory_score !== null && (float) $stage->eliminatory_score >= CompositeScoring::stageMax($stage, $totals->first())) {
            $errors[] = __('lf.LF_assessment_composite_publish_error_eliminatory', ['stage' => $stage->title,
                'max' => CompositeScoring::show(CompositeScoring::stageMax($stage, $totals->first()))]);
        }

        return $errors;
    }

    /**
     * Draft stages with a conversion table that this user may copy into another stage ("Chép bảng từ chặng khác",
     * D5.11.4): in the composites the user can open, newest first.
     *
     * @return Collection<int, object>
     */
    public function tables(int $customerId, User $user, ?int $exceptStageId): Collection
    {
        return $this->quizzes->scoped($customerId, $user, 'z')
            ->join(self::STAGES_TABLE.' as s', function ($join): void {
                $join->on('s.quiz_id', '=', 'z.id')->on('s.customer_id', '=', 'z.customer_id');
            })
            ->where('z.quiz_kind', 'composite')->where('s.score_method', 'table')
            ->when($exceptStageId !== null, fn ($query) => $query->where('s.id', '<>', $exceptStageId))
            ->orderByDesc('s.updated_at')->limit(50)
            ->get(['s.id', 's.title', 's.score_table', 'z.title as quiz_title']);
    }

    /** A component of the published version has a newer version since: publishing the composite again would take it. */
    public function componentsChanged(int $customerId, ?int $versionId): bool
    {
        return $versionId !== null && DB::table(self::VERSION_STAGE_ITEMS_TABLE.' as vi')
            ->join(self::VERSION_STAGES_TABLE.' as vs', function ($join): void {
                $join->on('vs.id', '=', 'vi.version_stage_id')->on('vs.customer_id', '=', 'vi.customer_id');
            })
            ->join(AssessmentQuizService::TABLE.' as z', function ($join): void {
                $join->on('z.id', '=', 'vi.component_quiz_id')->on('z.customer_id', '=', 'vi.customer_id');
            })
            ->where('vi.customer_id', $customerId)->where('vs.quiz_version_id', $versionId)
            ->whereColumn('z.current_version_id', '<>', 'vi.component_version_id')
            ->exists();
    }

    /**
     * The stages of a published version, each with its frozen quizzes (`items`: component quiz and version, title).
     *
     * @return Collection<int, object>
     */
    public function versionStages(int $customerId, int $versionId): Collection
    {
        $stages = DB::table(self::VERSION_STAGES_TABLE)->where('customer_id', $customerId)->where('quiz_version_id', $versionId)
            ->orderBy('stage_no')->get();
        $items = DB::table(self::VERSION_STAGE_ITEMS_TABLE.' as vi')
            ->join(AssessmentQuizService::VERSIONS_TABLE.' as v', function ($join): void {
                $join->on('v.id', '=', 'vi.component_version_id')->on('v.customer_id', '=', 'vi.customer_id');
            })
            ->where('vi.customer_id', $customerId)->whereIn('vi.version_stage_id', $stages->pluck('id'))
            ->orderBy('vi.sort_order')
            ->get(['vi.*', 'v.title', 'v.question_count', 'v.total_points', 'v.description'])
            ->groupBy('version_stage_id');

        return $stages->each(function (object $stage) use ($items): void {
            $stage->items = $items->get($stage->id, collect())->values();
        });
    }

    /** @return Collection<int, int> the component quizzes of the draft, every stage */
    public function componentIds(int $customerId, int $quizId): Collection
    {
        return DB::table(self::STAGE_ITEMS_TABLE.' as i')
            ->join(self::STAGES_TABLE.' as s', function ($join): void {
                $join->on('s.id', '=', 'i.stage_id')->on('s.customer_id', '=', 'i.customer_id');
            })
            ->where('i.customer_id', $customerId)->where('s.quiz_id', $quizId)
            ->pluck('i.component_quiz_id')->map(fn ($id) => (int) $id);
    }

    /** @param  array{title: string, duration_minutes: int, break_minutes: int, choose_count: int|null, converted_points: string|null, score_method: string, score_table: string|null, eliminatory_score: string|null, stage_mode: string, interview_due_days: int|null}  $data */
    private function assertStage(array $data, int $itemCount): void
    {
        if ($data['stage_mode'] === 'interview') {
            if ($data['duration_minutes'] > self::MAX_INTERVIEW_MINUTES) {
                throw ValidationException::withMessages(['duration_minutes' => __('lf.LF_assessment_composite_error_interview_minutes', ['max' => self::MAX_INTERVIEW_MINUTES])]);
            }
            if ($itemCount > 1) {
                throw ValidationException::withMessages(['stage_type' => __('lf.LF_assessment_composite_error_fixed_one')]);
            }

            $this->assertEliminatory($data);

            return;
        }
        // An elective stage weighs every choice the same: a proportional conversion or a table (Amendment 1.20, D5.11.1).
        if ($data['choose_count'] !== null && $data['score_method'] === 'raw') {
            throw ValidationException::withMessages(['score_method' => __('lf.LF_assessment_composite_error_elective_points')]);
        }
        $this->assertEliminatory($data);
        if ($data['choose_count'] === null && $itemCount > 1) {
            throw ValidationException::withMessages(['choose_count' => __('lf.LF_assessment_composite_error_fixed_one')]);
        }
        if ($data['choose_count'] !== null && $itemCount > 0 && $data['choose_count'] >= $itemCount && $itemCount >= 2) {
            throw ValidationException::withMessages(['choose_count' => __('lf.LF_assessment_composite_error_choose', ['count' => $itemCount])]);
        }
    }

    /**
     * Điểm liệt (Amendment 1.20, D5.13.1) is below the most the stage gives; a raw stage is checked when published, the
     * first time its maximum is known.
     *
     * @param  array{converted_points: string|null, score_method: string, score_table: string|null, eliminatory_score: string|null}  $data
     */
    private function assertEliminatory(array $data): void
    {
        if ($data['eliminatory_score'] === null || $data['score_method'] === 'raw') {
            return;
        }
        $max = CompositeScoring::stageMax((object) $data, 0.0);
        if ((float) $data['eliminatory_score'] >= $max) {
            throw ValidationException::withMessages(['eliminatory_score' => __('lf.LF_assessment_composite_error_eliminatory', ['max' => CompositeScoring::show($max)])]);
        }
    }

    /**
     * The given quizzes' current versions have speaking questions only (and at least one).
     *
     * @param  iterable<int>  $quizIds
     */
    private function speakingOnly(int $customerId, iterable $quizIds): bool
    {
        $ids = collect($quizIds)->map(fn ($id) => (int) $id)->all();
        $types = DB::table(AssessmentQuizService::TABLE.' as z')
            ->join(AssessmentQuizPublishService::VERSION_QUESTIONS_TABLE.' as vq', function ($join): void {
                $join->on('vq.quiz_version_id', '=', 'z.current_version_id')->on('vq.customer_id', '=', 'z.customer_id');
            })
            ->where('z.customer_id', $customerId)->whereIn('z.id', $ids ?: [0])
            ->get(['z.id', 'vq.question_type'])->groupBy('id');

        return $ids !== [] && collect($ids)->every(fn (int $id) => $types->has($id)
            && $types->get($id)->every(fn (object $row) => $row->question_type === 'speaking'));
    }

    /** @return Collection<int, int> */
    private function stageComponentIds(int $customerId, int $stageId): Collection
    {
        return DB::table(self::STAGE_ITEMS_TABLE)->where('customer_id', $customerId)->where('stage_id', $stageId)
            ->pluck('component_quiz_id')->map(fn ($id) => (int) $id);
    }

    /**
     * @param  list<int>  $stageIds
     * @return list<int> those that are a chặng Nói hẹn giờ
     */
    private function interviewStageIds(int $customerId, array $stageIds): array
    {
        return DB::table(self::STAGES_TABLE)->where('customer_id', $customerId)->whereIn('id', $stageIds)
            ->where('stage_mode', 'interview')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /** Puts the chặng Nói hẹn giờ after every other stage (ADR-0038 D1.4). */
    private function keepInterviewLast(int $customerId, int $quizId): void
    {
        $ids = $this->stageIds($customerId, $quizId);
        $interview = $this->interviewStageIds($customerId, $ids);
        if ($interview === [] || end($ids) === $interview[0]) {
            return;
        }
        $this->renumber(self::STAGES_TABLE, $customerId, ['quiz_id' => $quizId],
            [...array_values(array_diff($ids, $interview)), ...$interview]);
    }

    /** @return list<int> */
    private function stageIds(int $customerId, int $quizId): array
    {
        return DB::table(self::STAGES_TABLE)->where('customer_id', $customerId)->where('quiz_id', $quizId)
            ->orderBy('sort_order')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    private function touch(int $customerId, int $quizId): void
    {
        DB::table(AssessmentQuizService::TABLE)->where('customer_id', $customerId)->where('id', $quizId)
            ->update(['content_updated_at' => now(), 'updated_at' => now()]);
    }

    /**
     * sort_order 1..n in the given order, in two passes so the unique order never sees a duplicate in between.
     *
     * @param  array<string, int>  $scope
     * @param  list<int>  $orderedIds
     */
    private function renumber(string $table, int $customerId, array $scope, array $orderedIds): void
    {
        $query = DB::table($table)->where('customer_id', $customerId)->where($scope);
        $offset = (int) (clone $query)->max('sort_order') + count($orderedIds) + 1;
        foreach ($orderedIds as $position => $id) {
            (clone $query)->where('id', $id)->update(['sort_order' => $offset + $position]);
        }
        foreach ($orderedIds as $position => $id) {
            (clone $query)->where('id', $id)->update(['sort_order' => $position + 1, 'updated_at' => now()]);
        }
    }
}
