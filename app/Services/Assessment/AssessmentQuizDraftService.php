<?php

namespace App\Services\Assessment;

use App\Models\User;
use App\Services\Assessment\QuestionTypes\QuestionTypes;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The editable draft of a quiz (ADR-0025 D6): its sections and the questions chosen into them, with points and order.
 * Composition is manual: single questions, or a passage that brings its published children in passage order.
 *
 * Every change locks the quiz row first and marks the draft changed (content_updated_at); the published versions never
 * change. Only questions and passages this user may see can be added (teachers: their own; admins: the tenant).
 */
final class AssessmentQuizDraftService
{
    /**
     * Ghép tự động (ADR-0025 D6a, ADR-0036 Amendment 1.16 D13.1.6): one table for every quiz, kỹ năng (rows) × độ khó
     * (columns), each with a last line for the questions that leave the field empty.
     */
    public const AUTO_AXES = ['rows' => 'skill_type', 'columns' => 'difficulty_level'];

    /** The row or column of questions that leave its field empty. */
    public const AUTO_UNSET = 'none';

    public const AUTO_MAX = 200;

    public function __construct(
        private readonly AssessmentQuizService $quizzes,
        private readonly AssessmentQuestionService $questions,
        private readonly AssessmentPassageService $passages,
        private readonly AssessmentCategoryService $categories,
    ) {}

    /** @return Collection<int, object> sections in order */
    public function sections(int $customerId, int $quizId): Collection
    {
        return DB::table(AssessmentQuizService::SECTIONS_TABLE)
            ->where('customer_id', $customerId)->where('quiz_id', $quizId)->orderBy('sort_order')->get();
    }

    /** Chosen questions in section order then question order, with what the page shows of each. */
    public function items(int $customerId, int $quizId, string $locale): Collection
    {
        return AssessmentMarkup::plainPrompts(DB::table(AssessmentQuizService::QUESTIONS_TABLE.' as qq')
            ->join(AssessmentQuizService::SECTIONS_TABLE.' as s', function ($join): void {
                $join->on('s.id', '=', 'qq.quiz_section_id')->on('s.customer_id', '=', 'qq.customer_id');
            })
            ->join(AssessmentQuestionService::TABLE.' as q', function ($join): void {
                $join->on('q.id', '=', 'qq.question_id')->on('q.customer_id', '=', 'qq.customer_id');
            })
            ->leftJoin('core_assessment_question_contents as c', function ($join) use ($locale): void {
                $join->on('c.question_id', '=', 'q.id')->on('c.customer_id', '=', 'q.customer_id')->where('c.locale', '=', $locale);
            })
            ->leftJoin(AssessmentPassageService::TABLE.' as p', function ($join): void {
                $join->on('p.id', '=', 'q.passage_id')->on('p.customer_id', '=', 'q.customer_id');
            })
            ->where('qq.customer_id', $customerId)
            ->where('qq.quiz_id', $quizId)
            ->orderBy('s.sort_order')
            ->orderBy('qq.sort_order')
            ->get([
                'qq.*', 'q.question_type', 'q.scoring_method', 'q.status as question_status', 'q.passage_id', 'c.prompt', 'c.content_format',
                'p.title as passage_title', 'p.status as passage_status',
                // Chia sẻ (ADR-0040 D4.1, ADR-0041): the page marks a shared question; its author may still change it.
                DB::raw('CASE WHEN q.is_shared = 1 OR p.is_shared = 1 OR EXISTS (SELECT 1 FROM '.AssessmentSharing::TABLE
                    .' s WHERE s.customer_id = qq.customer_id AND (s.question_id = q.id OR s.passage_id = q.passage_id)) THEN 1 ELSE 0 END as shared'),
            ]));
    }

    /**
     * Câu tương đương (ADR-0042 D10): how many positions of each draft have a ready equivalent (a lone question) or a
     * ready equivalent passage (a passage's questions); publishing checks them further. Quizzes without any are left out.
     *
     * @param  list<int>  $quizIds
     * @return array<int, int> quiz id => positions
     */
    public function variantPositions(int $customerId, array $quizIds): array
    {
        if ($quizIds === []) {
            return [];
        }

        return $this->variantItems(DB::query(), $customerId)->whereIn('qq.quiz_id', $quizIds)
            ->groupBy('qq.quiz_id')->selectRaw('qq.quiz_id, count(*) as positions')
            ->pluck('positions', 'quiz_id')->map(fn ($count) => (int) $count)->all();
    }

    /**
     * The quizzes aliased `z` whose attempts can draw from equivalents (ADR-0042 D5.8, D6.3: not an exam, a Bài thi tổ hợp
     * or a quiz that draws by rules), with such a position or, `$has` false, without any yet.
     */
    public function whereVariants(Builder $query, int $customerId, bool $has): Builder
    {
        return $query->where('z.quiz_kind', 'single')->where('z.assessment_type', '<>', 'exam')->whereNull('z.draw_rules')
            ->whereExists(fn ($items) => $this->variantItems($items, $customerId)->selectRaw('1')->whereColumn('qq.quiz_id', 'z.id'), 'and', ! $has);
    }

    /** The draft questions (`qq`) whose position has a ready equivalent. */
    private function variantItems(Builder $query, int $customerId): Builder
    {
        $ready = fn (string $table, string $original) => fn ($exists) => $exists->selectRaw('1')->from($table.' as eq')
            ->whereColumn('eq.variant_of_id', $original)->where('eq.customer_id', $customerId)->where('eq.status', 'published');

        return $query->from(AssessmentQuizService::QUESTIONS_TABLE.' as qq')
            ->join(AssessmentQuestionService::TABLE.' as q', function ($join): void {
                $join->on('q.id', '=', 'qq.question_id')->on('q.customer_id', '=', 'qq.customer_id');
            })
            ->where('qq.customer_id', $customerId)
            ->where(fn ($position) => $position
                ->where(fn ($lone) => $lone->whereNull('q.passage_id')->whereExists($ready(AssessmentQuestionService::TABLE, 'q.id')))
                ->orWhereExists($ready(AssessmentPassageService::TABLE, 'q.passage_id')));
    }

    /**
     * Each section with a quota (ADR-0036 D11.2) gets `quota`: how many questions it has against the planned count, and
     * the positions of questions that differ from the planned type, points or scoring method. A hint only: nothing is
     * refused because of it.
     *
     * @param  Collection<int, object>  $sections
     * @param  Collection<int|string, Collection<int, object>>  $itemsBySection
     * @return Collection<int, object>
     */
    public function withQuotaProgress(Collection $sections, Collection $itemsBySection): Collection
    {
        return $sections->each(function (object $section) use ($itemsBySection): void {
            if ($section->quota_question_count === null) {
                $section->quota = null;

                return;
            }
            $items = $itemsBySection->get($section->id, collect());
            $section->quota = (object) [
                'count' => $items->count(),
                'wanted' => (int) $section->quota_question_count,
                'off' => $items->filter(fn (object $item): bool => $this->offQuota($section, $item))->pluck('id')->map(fn ($id) => (int) $id)->all(),
            ];
        });
    }

    /** The question is not of the planned type, points or scoring method of its section. */
    public function offQuota(object $section, object $item): bool
    {
        return ($section->quota_question_type !== null && $item->question_type !== $section->quota_question_type)
            || ($section->quota_points !== null && (float) $item->points !== (float) $section->quota_points)
            || ($section->quota_scoring_method !== null && ($item->scoring_method ?? 'all_or_nothing') !== $section->quota_scoring_method);
    }

    /** Some question or passage of the draft plays an audio prompt, so the listen limit means something. */
    public function hasAudio(int $customerId, int $quizId): bool
    {
        $chosen = DB::table(AssessmentQuizService::QUESTIONS_TABLE.' as i')
            ->join(AssessmentQuestionService::TABLE.' as q', function ($join): void {
                $join->on('q.id', '=', 'i.question_id')->on('q.customer_id', '=', 'i.customer_id');
            })
            ->where('i.customer_id', $customerId)->where('i.quiz_id', $quizId);

        return DB::table(AssessmentPromptMediaService::TABLE)->where('customer_id', $customerId)->where('media_role', 'prompt_audio')
            ->where(fn ($query) => $query->whereIn('question_id', (clone $chosen)->select('q.id'))
                ->orWhereIn('passage_id', (clone $chosen)->whereNotNull('q.passage_id')->select('q.passage_id')))
            ->exists();
    }

    /** @param  array{title: string, description: string|null, skill_type: string|null}  $data */
    public function saveSection(int $customerId, User $user, int $quizId, ?int $sectionId, array $data): int
    {
        return DB::transaction(function () use ($customerId, $user, $quizId, $sectionId, $data): int {
            $this->lockQuiz($customerId, $user, $quizId);
            $values = $data + ['updated_at' => now()];

            if ($sectionId !== null) {
                $this->section($customerId, $quizId, $sectionId);
                DB::table(AssessmentQuizService::SECTIONS_TABLE)->where('customer_id', $customerId)->where('id', $sectionId)->update($values);
                $this->touch($customerId, $quizId);

                return $sectionId;
            }

            $next = (int) DB::table(AssessmentQuizService::SECTIONS_TABLE)
                ->where('customer_id', $customerId)->where('quiz_id', $quizId)->max('sort_order') + 1;
            $id = DB::table(AssessmentQuizService::SECTIONS_TABLE)->insertGetId($values + [
                'customer_id' => $customerId, 'quiz_id' => $quizId, 'sort_order' => $next, 'created_at' => now(),
            ]);
            $this->touch($customerId, $quizId);

            return $id;
        });
    }

    /** A section is removed only while empty, and a quiz always keeps one. */
    public function deleteSection(int $customerId, User $user, int $quizId, int $sectionId): void
    {
        DB::transaction(function () use ($customerId, $user, $quizId, $sectionId): void {
            $this->lockQuiz($customerId, $user, $quizId);
            $this->section($customerId, $quizId, $sectionId);
            $sections = $this->sections($customerId, $quizId);

            if ($sections->count() <= 1) {
                throw ValidationException::withMessages(['section' => __('lf.LF_assessment_quiz_section_error_last')]);
            }
            if (DB::table(AssessmentQuizService::QUESTIONS_TABLE)->where('customer_id', $customerId)->where('quiz_section_id', $sectionId)->exists()) {
                throw ValidationException::withMessages(['section' => __('lf.LF_assessment_quiz_section_error_not_empty')]);
            }

            DB::table(AssessmentQuizService::SECTIONS_TABLE)->where('customer_id', $customerId)->where('id', $sectionId)->delete();
            $this->renumber(AssessmentQuizService::SECTIONS_TABLE, $customerId, ['quiz_id' => $quizId],
                $sections->pluck('id')->map(fn ($id) => (int) $id)->reject(fn (int $id) => $id === $sectionId)->values()->all());
            $this->touch($customerId, $quizId);
        });
    }

    public function moveSection(int $customerId, User $user, int $quizId, int $sectionId, int $direction): void
    {
        DB::transaction(function () use ($customerId, $user, $quizId, $sectionId, $direction): void {
            $this->lockQuiz($customerId, $user, $quizId);
            $ids = $this->sections($customerId, $quizId)->pluck('id')->map(fn ($id) => (int) $id)->all();

            if ($this->swap($ids, $sectionId, $direction)) {
                $this->renumber(AssessmentQuizService::SECTIONS_TABLE, $customerId, ['quiz_id' => $quizId], $ids);
                $this->touch($customerId, $quizId);
            }
        });
    }

    /**
     * Adds single questions and whole passages (their published children, in passage order) at the end of a section.
     * Questions already in the quiz are skipped, so a passage can be added again to bring back a removed child.
     *
     * @param  list<int>  $questionIds
     * @param  list<int>  $passageIds
     * @return int how many questions were added
     */
    /**
     * `$ownPoints`: a question written for this quiz (Tạo câu mới, D12.5) keeps the points its form showed, which start at
     * the section's chỉ tiêu (rà UI 2026-12-03); what is picked takes the chỉ tiêu points when the section has them.
     */
    public function addQuestions(int $customerId, User $user, int $quizId, int $sectionId, array $questionIds, array $passageIds, bool $ownPoints = false): int
    {
        return DB::transaction(function () use ($customerId, $user, $quizId, $sectionId, $questionIds, $passageIds, $ownPoints): int {
            $quiz = $this->lockQuiz($customerId, $user, $quizId);
            // A quiz that draws its questions each attempt has rules, not a list (ADR-0039 D1.1).
            if (($quiz->draw_rules ?? null) !== null) {
                throw ValidationException::withMessages(['question_ids' => __('lf.LF_assessment_draw_error_fixed_only')]);
            }
            $this->section($customerId, $quizId, $sectionId);

            // Câu, ngữ liệu tương đương (ADR-0042 D4.3) come with their original, never on their own.
            $passageRows = $passageIds === [] ? collect() : $this->passages->usable($customerId, $user)->whereIn('id', $passageIds)->whereNull('variant_of_id')->get(['id', 'status']);
            abort_if($passageRows->count() !== count($passageIds), 404);
            // As in the picker: only a published passage, whatever the request carries.
            if ($passageRows->contains(fn (object $passage) => $passage->status !== 'published')) {
                throw ValidationException::withMessages(['passage_ids' => __('lf.LF_assessment_quiz_add_error_not_ready')]);
            }
            $passages = $passageRows->pluck('id');
            // A section of a template gives its points to what is added (ADR-0036 D11); the author may change them.
            $quotaPoints = $ownPoints ? null : $this->section($customerId, $quizId, $sectionId)->quota_points;
            $picked = $questionIds === [] ? collect() : $this->questions->usable($customerId, $user, 'q')->whereIn('q.id', $questionIds)->whereNull('q.variant_of_id')
                ->get(['q.id', 'q.status', 'q.default_points'])
                // In the order given (the picker list, or the Ghép tự động preview).
                ->sortBy(fn (object $question) => array_search((int) $question->id, $questionIds, true))->values();
            abort_if($picked->count() !== count($questionIds), 404);

            if ($picked->contains(fn (object $question) => $question->status !== 'published')) {
                throw ValidationException::withMessages(['question_ids' => __('lf.LF_assessment_quiz_add_error_not_ready')]);
            }

            // Passage children follow the passage order; a passage only brings what is ready.
            $children = $passages->isEmpty() ? collect() : DB::table(AssessmentQuestionService::TABLE)
                ->where('customer_id', $customerId)->whereIn('passage_id', $passages)->where('status', 'published')
                ->orderByRaw('CASE '.$passages->values()->map(fn ($id, $i) => 'WHEN passage_id = '.(int) $id.' THEN '.$i)->implode(' ').' END')
                ->orderBy('passage_sort_order')
                ->get(['id', 'default_points']);

            $existing = DB::table(AssessmentQuizService::QUESTIONS_TABLE)->where('customer_id', $customerId)->where('quiz_id', $quizId)
                ->pluck('question_id')->map(fn ($id) => (int) $id)->flip();
            $toAdd = $picked->concat($children)->unique('id')->reject(fn (object $question) => $existing->has((int) $question->id))->values();

            if ($toAdd->isEmpty()) {
                throw ValidationException::withMessages(['question_ids' => __('lf.LF_assessment_quiz_add_error_nothing')]);
            }

            $next = (int) DB::table(AssessmentQuizService::QUESTIONS_TABLE)
                ->where('customer_id', $customerId)->where('quiz_section_id', $sectionId)->max('sort_order');
            $now = now();
            DB::table(AssessmentQuizService::QUESTIONS_TABLE)->insert($toAdd->map(fn (object $question, int $i) => [
                'customer_id' => $customerId,
                'quiz_id' => $quizId,
                'quiz_section_id' => $sectionId,
                'question_id' => (int) $question->id,
                'sort_order' => $next + $i + 1,
                'points' => $quotaPoints ?? $question->default_points,
                'created_at' => $now,
                'updated_at' => $now,
            ])->all());
            $this->touch($customerId, $quizId);

            return $toAdd->count();
        });
    }

    /** Changes the points of a chosen question and, when another section is picked, moves it to that section's end. */
    public function updateItem(int $customerId, User $user, int $quizId, int $itemId, string $points, int $sectionId): void
    {
        DB::transaction(function () use ($customerId, $user, $quizId, $itemId, $points, $sectionId): void {
            $this->lockQuiz($customerId, $user, $quizId);
            $item = $this->item($customerId, $quizId, $itemId);
            $this->section($customerId, $quizId, $sectionId);
            $values = ['points' => $points, 'updated_at' => now()];

            if ((int) $item->quiz_section_id !== $sectionId) {
                $values['quiz_section_id'] = $sectionId;
                $values['sort_order'] = (int) DB::table(AssessmentQuizService::QUESTIONS_TABLE)
                    ->where('customer_id', $customerId)->where('quiz_section_id', $sectionId)->max('sort_order') + 1;
            }

            DB::table(AssessmentQuizService::QUESTIONS_TABLE)->where('customer_id', $customerId)->where('id', $itemId)->update($values);

            if (isset($values['quiz_section_id'])) {
                $this->renumberSection($customerId, (int) $item->quiz_section_id);
            }
            $this->touch($customerId, $quizId);
        });
    }

    public function moveItem(int $customerId, User $user, int $quizId, int $itemId, int $direction): void
    {
        DB::transaction(function () use ($customerId, $user, $quizId, $itemId, $direction): void {
            $this->lockQuiz($customerId, $user, $quizId);
            $item = $this->item($customerId, $quizId, $itemId);
            $ids = $this->sectionItemIds($customerId, (int) $item->quiz_section_id);

            if ($this->swap($ids, $itemId, $direction)) {
                $this->renumber(AssessmentQuizService::QUESTIONS_TABLE, $customerId, ['quiz_section_id' => (int) $item->quiz_section_id], $ids);
                $this->touch($customerId, $quizId);
            }
        });
    }

    /**
     * Takes questions out of the draft; the questions stay in the bank.
     *
     * @param  list<int>  $itemIds
     */
    public function removeItems(int $customerId, User $user, int $quizId, array $itemIds): void
    {
        DB::transaction(function () use ($customerId, $user, $quizId, $itemIds): void {
            $this->lockQuiz($customerId, $user, $quizId);
            $items = DB::table(AssessmentQuizService::QUESTIONS_TABLE)
                ->where('customer_id', $customerId)->where('quiz_id', $quizId)->whereIn('id', $itemIds)->get(['id', 'quiz_section_id']);
            abort_if($items->count() !== count($itemIds), 404);

            DB::table(AssessmentQuizService::QUESTIONS_TABLE)->where('customer_id', $customerId)->whereIn('id', $itemIds)->delete();
            foreach ($items->pluck('quiz_section_id')->unique() as $sectionId) {
                $this->renumberSection($customerId, (int) $sectionId);
            }
            $this->touch($customerId, $quizId);
        });
    }

    /** Published questions this user may add (not yet in the quiz), newest first; `$search` matches prompt or category. */
    public function availableQuestions(int $customerId, User $user, int $quizId, string $locale, int $limit = 500, string $search = '', ?string $source = null): Collection
    {
        $like = '%'.addcslashes($search, '%_\\').'%';

        return AssessmentMarkup::plainPrompts($this->questions->usable($customerId, $user, 'q')
            ->leftJoin('core_assessment_question_contents as c', function ($join) use ($locale): void {
                $join->on('c.question_id', '=', 'q.id')->on('c.customer_id', '=', 'q.customer_id')->where('c.locale', '=', $locale);
            })
            ->leftJoin(AssessmentCategoryService::TABLE.' as cat', function ($join): void {
                $join->on('cat.id', '=', 'q.category_id')->on('cat.customer_id', '=', 'q.customer_id');
            })
            ->where('q.status', 'published')
            ->whereNull('q.passage_id')
            ->whereNull('q.variant_of_id')
            ->whereNotIn('q.id', $this->chosenQuestionIds($customerId, $quizId))
            ->when($search !== '', fn ($query) => $query->where(fn ($match) => $match->where('c.prompt', 'like', $like)->orWhere('cat.name', 'like', $like)))
            // Của tôi / Dùng chung (ADR-0040): the popup filters the rows it has and asks for more of one source.
            ->tap(fn ($query) => $this->questions->whereSource($query, $customerId, $source, $user))
            ->orderByDesc('q.created_at')->orderByDesc('q.id')
            ->limit($limit)
            ->select(['q.id', 'q.question_type', 'q.default_points', 'q.created_by', 'q.is_shared', 'c.prompt', 'c.content_format', 'cat.name as category_name'])
            ->selectSub(AssessmentSharing::peopleCount($customerId, 'question_id', 'q.id'), 'share_people')
            ->get());
    }

    /**
     * The cells of the Ghép tự động table: every kỹ năng and độ khó, and "Chưa ghi" for each, since both are optional.
     *
     * @return array{rows: list<string>, columns: list<string>}
     */
    public static function autoCells(): array
    {
        return [
            'rows' => [...AssessmentQuestionService::SKILLS, self::AUTO_UNSET],
            'columns' => [...AssessmentQuestionService::LEVELS, self::AUTO_UNSET],
        ];
    }

    /**
     * Ghép tự động (ADR-0025 D6a, ADR-0036 D11.2): picks at random, for each cell of the table, up to
     * the wanted number of the questions the picker would list (single, published, in this user's reach, not yet in
     * the quiz), optionally within a category and its children. A section with a quota type only takes that type.
     * Nothing is saved: the preview is confirmed through addQuestions.
     *
     * @param  array<string, array<string, int>>  $counts  row => column => wanted
     * @return array{questions: Collection<int, object>, cells: list<array{row: string, column: string, wanted: int, found: int}>}
     */
    public function autoPick(int $customerId, User $user, int $quizId, ?int $sectionId, ?int $categoryId, bool $withChildren, array $counts, string $locale): array
    {
        $this->quizzes->find($customerId, $user, $quizId);
        $questionType = $sectionId === null ? null : $this->section($customerId, $quizId, $sectionId)->quota_question_type;
        $categoryIds = null;
        if ($categoryId !== null) {
            $this->categories->find($customerId, $categoryId);
            $categoryIds = $withChildren ? [$categoryId, ...$this->categories->descendantIds($customerId, $categoryId)] : [$categoryId];
        }

        $ids = [];
        $cells = [];
        $axes = self::AUTO_AXES;
        $table = self::autoCells();
        foreach ($table['rows'] as $row) {
            foreach ($table['columns'] as $column) {
                $wanted = (int) ($counts[$row][$column] ?? 0);
                if ($wanted <= 0) {
                    continue;
                }
                $query = $this->questions->usable($customerId, $user, 'q')
                    ->where('q.status', 'published')
                    ->whereNull('q.passage_id')
                    ->whereNull('q.variant_of_id')
                    ->when($questionType !== null, fn ($query) => $query->where('q.question_type', $questionType))
                    ->when($categoryIds !== null, fn ($query) => $query->whereIn('q.category_id', $categoryIds))
                    ->whereNotIn('q.id', $this->chosenQuestionIds($customerId, $quizId));
                $this->autoAxis($query, $axes['rows'], $row);
                $this->autoAxis($query, $axes['columns'], $column);
                $found = $query->inRandomOrder()->limit($wanted)->pluck('q.id')->map(fn ($id) => (int) $id)->all();
                array_push($ids, ...$found);
                $cells[] = ['row' => $row, 'column' => $column, 'wanted' => $wanted, 'found' => count($found)];
            }
        }

        $rows = $ids === [] ? collect() : DB::table(AssessmentQuestionService::TABLE.' as q')
            ->leftJoin('core_assessment_question_contents as c', function ($join) use ($locale): void {
                $join->on('c.question_id', '=', 'q.id')->on('c.customer_id', '=', 'q.customer_id')->where('c.locale', '=', $locale);
            })
            ->leftJoin(AssessmentCategoryService::TABLE.' as cat', function ($join): void {
                $join->on('cat.id', '=', 'q.category_id')->on('cat.customer_id', '=', 'q.customer_id');
            })
            ->where('q.customer_id', $customerId)->whereIn('q.id', $ids)
            ->get(['q.id', 'q.question_type', 'q.skill_type', 'q.difficulty_level', 'q.cognitive_level', 'q.default_points', 'c.prompt', 'c.content_format', 'cat.name as category_name'])
            ->keyBy('id');
        AssessmentMarkup::plainPrompts($rows);

        return [
            'questions' => collect($ids)->map(fn (int $id) => $rows->get($id))->filter()->values(),
            'cells' => $cells,
        ];
    }

    private function autoAxis(Builder $query, string $field, string $value): void
    {
        $value === self::AUTO_UNSET ? $query->whereNull('q.'.$field) : $query->where('q.'.$field, $value);
    }

    /** Published passages this user may add that still have a ready child outside the quiz; `$search` matches title or category. */
    public function availablePassages(int $customerId, User $user, int $quizId, int $limit = 300, string $search = '', ?string $source = null): Collection
    {
        $chosen = $this->chosenQuestionIds($customerId, $quizId);
        $like = '%'.addcslashes($search, '%_\\').'%';
        $readyChildren = fn ($query) => $query->from(AssessmentQuestionService::TABLE.' as child')
            ->whereColumn('child.passage_id', 'p.id')->where('child.customer_id', $customerId)
            ->where('child.status', 'published')->whereNotIn('child.id', $chosen);

        // Passages with nothing left to add are left out before the limit, so they never take the places of others.
        return $this->passages->usable($customerId, $user, 'p')
            ->leftJoin(AssessmentCategoryService::TABLE.' as cat', function ($join): void {
                $join->on('cat.id', '=', 'p.category_id')->on('cat.customer_id', '=', 'p.customer_id');
            })
            ->where('p.status', 'published')
            ->whereNull('p.variant_of_id')
            ->whereExists(fn ($query) => $readyChildren($query)->selectRaw('1'))
            ->when($search !== '', fn ($query) => $query->where(fn ($match) => $match->where('p.title', 'like', $like)->orWhere('cat.name', 'like', $like)))
            ->when($source === 'mine', fn ($query) => $query->where('p.created_by', $user->id))
            ->when($source === 'shared', fn ($query) => $user->role !== 'customer_admin'
                ? $query->where('p.created_by', '<>', $user->id)
                : AssessmentSharing::whereShared($query, 'p', 'passage_id', $customerId))
            ->select('p.id', 'p.title', 'p.skill_type', 'p.created_by', 'p.is_shared', 'cat.name as category_name')
            ->selectSub(AssessmentSharing::peopleCount($customerId, 'passage_id', 'p.id'), 'share_people')
            ->selectSub(fn ($query) => $readyChildren($query)->selectRaw('count(*)'), 'ready_count')
            ->orderByDesc('p.created_at')->orderByDesc('p.id')
            ->limit($limit)
            ->get();
    }

    public function item(int $customerId, int $quizId, int $itemId): object
    {
        $item = DB::table(AssessmentQuizService::QUESTIONS_TABLE)
            ->where('customer_id', $customerId)->where('quiz_id', $quizId)->where('id', $itemId)->first();
        abort_if(! $item, 404);

        return $item;
    }

    public function section(int $customerId, int $quizId, int $sectionId): object
    {
        $section = DB::table(AssessmentQuizService::SECTIONS_TABLE)
            ->where('customer_id', $customerId)->where('quiz_id', $quizId)->where('id', $sectionId)->first();
        abort_if(! $section, 404);

        return $section;
    }

    private function lockQuiz(int $customerId, User $user, int $quizId): object
    {
        $quiz = $this->quizzes->find($customerId, $user, $quizId, true);
        // A composite has stages, not sections and questions (ADR-0036 D5).
        abort_if($quiz->quiz_kind === 'composite', 404);

        return $quiz;
    }

    private function touch(int $customerId, int $quizId): void
    {
        DB::table(AssessmentQuizService::TABLE)->where('customer_id', $customerId)->where('id', $quizId)
            ->update(['content_updated_at' => now(), 'updated_at' => now()]);
    }

    /**
     * A question, passage or rubric of the draft was edited after `$since` (the current version's publish time). The
     * version keeps its snapshot, so the edit reaches learners only when the quiz is published again.
     */
    public function bankChangedSince(int $customerId, int $quizId, string $since): bool
    {
        $chosen = fn () => DB::table(AssessmentQuizService::QUESTIONS_TABLE.' as i')
            ->join(AssessmentQuestionService::TABLE.' as q', function ($join): void {
                $join->on('q.id', '=', 'i.question_id')->on('q.customer_id', '=', 'i.customer_id');
            })
            ->where('i.customer_id', $customerId)->where('i.quiz_id', $quizId);

        $edited = $chosen()
            ->leftJoin(AssessmentPassageService::TABLE.' as p', function ($join): void {
                $join->on('p.id', '=', 'q.passage_id')->on('p.customer_id', '=', 'q.customer_id');
            })
            ->where(fn ($changed) => $changed->where('q.updated_at', '>', $since)->orWhere('p.updated_at', '>', $since))
            ->exists();
        if ($edited) {
            return true;
        }

        // A rubric is frozen with its question whether active or archived (ADR-0026 D4), so archiving or restoring it
        // changes nothing to publish: compare what would be frozen now with what the current version holds.
        $rubrics = $chosen()->join(AssessmentRubricService::TABLE.' as r', function ($join): void {
            $join->on('r.id', '=', 'q.rubric_id')->on('r.customer_id', '=', 'q.customer_id');
        })->whereIn('q.question_type', QuestionTypes::gradedByHand())->where('r.updated_at', '>', $since)
            ->get(['q.id as question_id', 'r.id as rubric_id']);
        if ($rubrics->isEmpty()) {
            return false;
        }
        $versionId = DB::table(AssessmentQuizService::TABLE)->where('customer_id', $customerId)->where('id', $quizId)->value('current_version_id');
        $frozen = DB::table(AssessmentQuizPublishService::VERSION_QUESTIONS_TABLE)->where('customer_id', $customerId)
            ->where('quiz_version_id', $versionId)->whereIn('question_id', $rubrics->pluck('question_id'))->pluck('rubric_snapshot', 'question_id');
        $rubricService = app(AssessmentRubricService::class);

        return $rubrics->contains(fn (object $row): bool => json_decode((string) $frozen->get($row->question_id), true)
            !== json_decode((string) json_encode($rubricService->snapshot($customerId, (int) $row->rubric_id)), true));
    }

    private function chosenQuestionIds(int $customerId, int $quizId): Builder
    {
        return DB::table(AssessmentQuizService::QUESTIONS_TABLE)->select('question_id')
            ->where('customer_id', $customerId)->where('quiz_id', $quizId);
    }

    /** @return list<int> */
    private function sectionItemIds(int $customerId, int $sectionId): array
    {
        return DB::table(AssessmentQuizService::QUESTIONS_TABLE)->where('customer_id', $customerId)->where('quiz_section_id', $sectionId)
            ->orderBy('sort_order')->lockForUpdate()->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    private function renumberSection(int $customerId, int $sectionId): void
    {
        $this->renumber(AssessmentQuizService::QUESTIONS_TABLE, $customerId, ['quiz_section_id' => $sectionId],
            $this->sectionItemIds($customerId, $sectionId));
    }

    /** @param  list<int>  $ids  swapped in place with the neighbour; false at the edges */
    private function swap(array &$ids, int $id, int $direction): bool
    {
        $index = array_search($id, $ids, true);
        abort_if($index === false, 404);
        $target = $index + ($direction < 0 ? -1 : 1);

        if ($target < 0 || $target >= count($ids)) {
            return false;
        }

        [$ids[$index], $ids[$target]] = [$ids[$target], $ids[$index]];

        return true;
    }

    /**
     * Writes sort_order 1..n in the given order. Two passes so the unique sort_order never sees a duplicate in between.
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
