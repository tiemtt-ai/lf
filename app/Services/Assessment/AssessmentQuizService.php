<?php

namespace App\Services\Assessment;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Đề / Bài tập of the Kiểm tra module (core_assessment_quizzes, ADR-0025 D6): the editable draft of a quiz. Learners
 * never take the draft; publishing (a later step) freezes it into core_assessment_quiz_versions.
 *
 * A new quiz gets one default section, because every quiz has at least one (the page hides sections while there is
 * only one). Teachers see and edit only their own quizzes; admins see the whole tenant.
 */
final class AssessmentQuizService
{
    public const TABLE = 'core_assessment_quizzes';

    public const SECTIONS_TABLE = 'core_assessment_quiz_sections';

    public const QUESTIONS_TABLE = 'core_assessment_quiz_questions';

    public const VERSIONS_TABLE = 'core_assessment_quiz_versions';

    /** In the order the filter and the form list them, light to formal (Owner 2026-12-21); composite follows exam. */
    public const TYPES = ['practice', 'exercise', 'exam'];

    /** The modes a course Quiz activity may use: practice does not count towards progress (ADR-0036 D3). */
    public const COURSE_TYPES = ['exercise', 'exam'];

    /**
     * What choosing a mode fills in the form (ADR-0036 D3); the author may change every value, except that an exam
     * always has a time limit. `max_attempts` null = unlimited. A Bài tập keeps its answers back by default (rà UI
     * 2026-12-03): with several attempts and the best one counting, answers shown on the first submit would let the
     * next attempt copy them.
     */
    public const MODE_DEFAULTS = [
        'exercise' => ['duration_minutes' => null, 'max_attempts' => 3, 'show_result_mode' => 'score_only', 'listen_limit' => null,
            'shuffle_questions' => false, 'shuffle_options' => false, 'record_once' => false],
        'exam' => ['duration_minutes' => 60, 'max_attempts' => 1, 'show_result_mode' => 'after_grading', 'listen_limit' => 2,
            'shuffle_questions' => true, 'shuffle_options' => true, 'record_once' => true],
        'practice' => ['duration_minutes' => null, 'max_attempts' => null, 'show_result_mode' => 'immediately', 'listen_limit' => null,
            'shuffle_questions' => false, 'shuffle_options' => false, 'record_once' => false],
    ];

    public const MAX_LISTEN_LIMIT = 10;

    public const RESULT_MODES = ['immediately', 'after_grading', 'score_only', 'hidden'];

    public const STATUSES = ['draft', 'published', 'archived'];

    /**
     * Saves the quiz settings. Status, current version and registration are not set here: they follow publishing.
     *
     * @param  array{title: string, description: string|null, category_id: int|null, assessment_type: string,
     *     duration_minutes: int|null, max_attempts: int|null, listen_limit?: int|null, pass_score_percentage: string|null,
     *     show_result_mode: string, quiz_kind?: string, shuffle_questions?: bool, shuffle_options?: bool,
     *     record_once?: bool, total_method?: string|null, total_rounding?: string|null, grade_scale?: string|null}  $data
     * @param  list<array<string, mixed>>  $sections  a new quiz's sections, instead of the default one
     */
    public function save(int $customerId, User $user, ?int $quizId, array $data, array $sections = []): int
    {
        return DB::transaction(function () use ($customerId, $user, $quizId, $data, $sections): int {
            $existing = $quizId === null ? null : $this->find($customerId, $user, $quizId, true);
            // Chosen when the quiz is made, never changed (ADR-0036 D5). A composite is an exam timed by its stages.
            $kind = $existing->quiz_kind ?? (($data['quiz_kind'] ?? 'single') === 'composite' ? 'composite' : 'single');
            if ($kind === 'composite') {
                $data['assessment_type'] = 'exam';
                $data['duration_minutes'] = null;
                $data['listen_limit'] = null;
                // Each component keeps the shuffle settings of its own frozen version (ADR-0036 D10.6.1).
                $data['shuffle_questions'] = false;
                $data['shuffle_options'] = false;
                // … and "Chỉ ghi âm một lần" of its own version (ADR-0036 Amendment 1.3, D10.8.1).
                $data['record_once'] = false;
            }
            $this->assertCategory($customerId, $data['category_id'], $existing?->category_id);
            if ($kind === 'single') {
                $this->assertMode($customerId, $quizId, $data, $existing);
            }
            $now = now();
            $values = [
                'category_id' => $data['category_id'],
                'title' => $data['title'],
                'description' => $data['description'],
                'assessment_type' => $data['assessment_type'],
                'duration_minutes' => $data['duration_minutes'],
                'max_attempts' => $data['max_attempts'],
                'listen_limit' => $data['listen_limit'] ?? null,
                // 0 / 1, so "nothing changed" below compares like with like.
                'shuffle_questions' => (int) (bool) ($data['shuffle_questions'] ?? false),
                'shuffle_options' => (int) (bool) ($data['shuffle_options'] ?? false),
                'record_once' => (int) (bool) ($data['record_once'] ?? false),
                'pass_score_percentage' => $data['pass_score_percentage'],
                'show_result_mode' => $data['show_result_mode'],
                // Cách tính tổng, Làm tròn tổng of a Bài thi tổ hợp (ADR-0036 Amendment 1.20, D5.12); none on a single quiz.
                'total_method' => $kind === 'composite' ? ($data['total_method'] ?? $existing->total_method ?? 'sum') : null,
                'total_rounding' => $kind === 'composite' ? (array_key_exists('total_method', $data) ? ($data['total_rounding'] ?? null) : ($existing->total_rounding ?? null)) : null,
                // Xếp loại (ADR-0036 Amendment 1.22, D9.8), any kind; kept when the caller does not send it.
                'grade_scale' => array_key_exists('grade_scale', $data) ? $data['grade_scale'] : ($existing->grade_scale ?? null),
                'updated_by' => $user->id,
                'updated_at' => $now,
                // Settings are part of the draft: a published quiz now has changes to publish again.
                'content_updated_at' => $now,
            ];

            if ($existing !== null) {
                // Saving without changing what a version freezes (the category is not frozen) leaves nothing to publish.
                $frozen = ['title', 'description', 'assessment_type', 'duration_minutes', 'max_attempts', 'listen_limit', 'shuffle_questions',
                    'shuffle_options', 'record_once', 'pass_score_percentage', 'show_result_mode', 'total_method', 'total_rounding'];
                $same = fn (string $field): bool => is_numeric($existing->{$field}) && is_numeric($values[$field])
                    ? (float) $existing->{$field} === (float) $values[$field]
                    : (string) $existing->{$field} === (string) $values[$field];
                if (collect($frozen)->every($same) && GradeScale::same($existing->grade_scale, $values['grade_scale'])) {
                    unset($values['content_updated_at']);
                }
                DB::table(self::TABLE)->where('customer_id', $customerId)->where('id', $quizId)->update($values);

                return $quizId;
            }

            $id = DB::table(self::TABLE)->insertGetId($values + [
                'customer_id' => $customerId,
                'quiz_kind' => $kind,
                'created_by' => $user->id,
                'status' => 'draft',
                'created_at' => $now,
            ]);
            // A composite has stages instead of sections (ADR-0036 D5).
            if ($kind === 'composite') {
                return $id;
            }
            $sections = $sections === [] ? [['title' => __('lf.LF_assessment_quiz_default_section')]] : $sections;
            DB::table(self::SECTIONS_TABLE)->insert(array_map(fn (array $section, int $i): array => [
                'customer_id' => $customerId,
                'quiz_id' => $id,
                'title' => $section['title'],
                'description' => $section['description'] ?? null,
                'skill_type' => $section['skill_type'] ?? null,
                'sort_order' => $i + 1,
                'quota_question_count' => $section['quota_question_count'] ?? null,
                'quota_question_type' => $section['quota_question_type'] ?? null,
                'quota_points' => $section['quota_points'] ?? null,
                'quota_scoring_method' => $section['quota_scoring_method'] ?? null,
                'created_at' => $now,
                'updated_at' => $now,
            ], $sections, array_keys($sections)));

            return $id;
        });
    }

    /**
     * Quizzes with a grade scale this user may copy from ("Chép thang từ đề khác", ADR-0036 Amendment 1.22, D9.8.5): the
     * ones they can edit, newest first.
     *
     * @return Collection<int, object>
     */
    public function gradeScales(int $customerId, User $user, ?int $exceptQuizId): Collection
    {
        return $this->scoped($customerId, $user)->whereNotNull('grade_scale')
            ->when($exceptQuizId !== null, fn ($query) => $query->where('id', '<>', $exceptQuizId))
            ->orderByDesc('updated_at')->limit(50)->get(['id', 'title', 'grade_scale']);
    }

    /** The points a single quiz's draft is worth now: what its next version would total. */
    public function draftPoints(int $customerId, int $quizId): float
    {
        return (float) DB::table(self::QUESTIONS_TABLE)->where('customer_id', $customerId)->where('quiz_id', $quizId)->sum('points');
    }

    public function scoped(int $customerId, User $user, string $alias = ''): Builder
    {
        $prefix = $alias === '' ? '' : $alias.'.';

        return DB::table(self::TABLE.($alias === '' ? '' : ' as '.$alias))
            ->where($prefix.'customer_id', $customerId)
            ->when($user->role !== 'customer_admin', fn ($query) => $query->where($prefix.'created_by', $user->id));
    }

    /**
     * Quizzes a user may give, try or copy (ADR-0036 Amendment 1.12, D4.13; ADR-0041 D9.3, Amendment 1.2): an admin every
     * quiz; a teacher their own, and another person's published quiz (single or Bài thi tổ hợp) shared with every teacher
     * or with them. Nothing else follows from it: editing stays scoped().
     */
    public function assignable(int $customerId, User $user, string $alias = ''): Builder
    {
        $prefix = $alias === '' ? '' : $alias.'.';

        return DB::table(self::TABLE.($alias === '' ? '' : ' as '.$alias))
            ->where($prefix.'customer_id', $customerId)
            ->when($user->role !== 'customer_admin', fn ($query) => $query->where(fn ($query) => $query
                ->where($prefix.'created_by', $user->id)
                ->orWhere(fn ($query) => $query->where($prefix.'status', 'published')->where(fn ($shared) => $shared
                    ->where($prefix.'is_shared', true)->orWhereIn($prefix.'id', AssessmentSharing::chosenFor($customerId, $user, 'quiz_id'))))));
    }

    public function findAssignable(int $customerId, User $user, int $quizId, bool $lock = false): object
    {
        $quiz = $this->assignable($customerId, $user)->where('id', $quizId)->when($lock, fn ($query) => $query->lockForUpdate())->first();
        abort_if(! $quiz, 404);

        return $quiz;
    }

    /** Whether attempts of the quiz can draw from equivalents (ADR-0042 D5.8, D6.3). */
    public static function takesVariants(object $quiz): bool
    {
        return $quiz->quiz_kind === 'single' && $quiz->assessment_type !== 'exam' && ($quiz->draw_rules ?? null) === null;
    }

    public function find(int $customerId, User $user, int $quizId, bool $lock = false): object
    {
        $quiz = $this->scoped($customerId, $user)->where('id', $quizId)
            ->when($lock, fn ($query) => $query->lockForUpdate())->first();
        abort_if(! $quiz, 404);

        return $quiz;
    }

    /**
     * All or nothing. Only a quiz never published can be deleted (ADR-0025 D9); its sections and chosen questions
     * go with it (the foreign keys cascade), the questions themselves stay in the bank.
     *
     * @param  list<int>  $ids
     * @return array{name: string, reason: string, count: int}|null the first blocker, or null when deleted
     */
    public function deleteMany(int $customerId, User $user, array $ids): ?array
    {
        return DB::transaction(function () use ($customerId, $user, $ids): ?array {
            $quizzes = $this->scoped($customerId, $user)->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get(['id', 'title']);
            abort_if($quizzes->count() !== count($ids), 404);

            foreach ($quizzes as $quiz) {
                $versions = $this->versionCount($customerId, (int) $quiz->id);
                if ($versions > 0) {
                    return ['name' => $quiz->title, 'reason' => 'versions', 'count' => $versions];
                }
            }

            DB::table(self::QUESTIONS_TABLE)->where('customer_id', $customerId)->whereIn('quiz_id', $ids)->delete();
            // A never-published Bài thi tổ hợp takes its stages along (ADR-0036 D5). A component of one is always
            // published, so it is stopped by its versions above.
            DB::table(AssessmentCompositeService::STAGE_ITEMS_TABLE)->where('customer_id', $customerId)
                ->whereIn('stage_id', DB::table(AssessmentCompositeService::STAGES_TABLE)->where('customer_id', $customerId)->whereIn('quiz_id', $ids)->select('id'))
                ->delete();
            DB::table(AssessmentCompositeService::STAGES_TABLE)->where('customer_id', $customerId)->whereIn('quiz_id', $ids)->delete();
            DB::table(self::SECTIONS_TABLE)->where('customer_id', $customerId)->whereIn('quiz_id', $ids)->delete();
            // Ảnh bìa (ADR-0036 Amendment 1.24, D3.1): the usage goes, the file stays in the Media library.
            foreach ($ids as $id) {
                app(AssessmentQuizCoverService::class)->detach($customerId, (int) $id);
            }
            DB::table(self::TABLE)->where('customer_id', $customerId)->whereIn('id', $ids)->delete();

            return null;
        });
    }

    /** How many questions of the quiz a copy by `$user` would leave out (the Nhân bản popup says it beforehand). */
    public function duplicateSkipped(int $customerId, User $user, int $quizId): int
    {
        $items = $this->copySource($customerId, $user, $this->findAssignable($customerId, $user, $quizId))['items'];

        $ids = $items->pluck('question_id')->map(fn ($id) => (int) $id)->all();

        return count($ids) - count(array_intersect($ids, $this->copyableQuestionIds($customerId, $user, $ids)));
    }

    /**
     * What a copy is made from. Someone who may edit the quiz copies its draft; a recipient copies the published
     * version they try and give (ADR-0041 D9.3: a draft never reaches the recipient; ADR-0040 D5.2), whose sections
     * carry no quotas. Items are the fixed questions in order: a draw version's pool is not copied, its rules are.
     *
     * @return array{settings: object, sections: Collection<int, object>, items: Collection<int, object>}
     */
    private function copySource(int $customerId, User $user, object $quiz): array
    {
        if ($user->role === 'customer_admin' || (int) $quiz->created_by === (int) $user->id) {
            $sections = DB::table(self::SECTIONS_TABLE)->where('customer_id', $customerId)->where('quiz_id', $quiz->id)->orderBy('sort_order')->get();
            $items = DB::table(self::QUESTIONS_TABLE)->where('customer_id', $customerId)->where('quiz_id', $quiz->id)
                ->orderBy('quiz_section_id')->orderBy('sort_order')->get(['question_id', 'quiz_section_id as section_key', 'points']);

            return ['settings' => $quiz, 'sections' => $sections->map(fn (object $section) => (object) (['key' => $section->id] + (array) $section)), 'items' => $items];
        }

        $version = DB::table(self::VERSIONS_TABLE)->where('customer_id', $customerId)->where('quiz_id', $quiz->id)->where('id', $quiz->current_version_id)->first();
        abort_if(! $version, 404);
        $sections = collect(json_decode((string) $version->sections_snapshot, true) ?: [])->values()->map(fn (array $section, int $i) => (object) [
            'key' => $section['key'], 'title' => $section['title'] ?? '', 'description' => $section['description'] ?? null,
            'skill_type' => $section['skill_type'] ?? null, 'sort_order' => $i + 1, 'metadata' => null,
            'quota_question_count' => null, 'quota_question_type' => null, 'quota_points' => null, 'quota_scoring_method' => null,
        ]);
        $items = DB::table(AssessmentQuizPublishService::VERSION_QUESTIONS_TABLE)->where('customer_id', $customerId)->where('quiz_version_id', $version->id)
            ->whereNull('draw_line')
            // Câu tương đương (ADR-0042 D5.3) stay in their group; the copy takes the originals.
            ->where(fn ($query) => $query->whereNull('variant_slot')->orWhereColumn('variant_slot', 'sort_order'))
            ->orderBy('sort_order')->get(['question_id', 'section_key', 'points']);

        return ['settings' => $version, 'sections' => $sections, 'items' => $items];
    }

    /**
     * Of the given questions, the ones a copy keeps: ones the user may use (ADR-0040 D3), not archived, not in an
     * archived passage.
     *
     * @param  list<int>  $questionIds
     * @return list<int>
     */
    private function copyableQuestionIds(int $customerId, User $user, array $questionIds): array
    {
        if ($questionIds === []) {
            return [];
        }

        return app(AssessmentQuestionService::class)->usable($customerId, $user, 'q')
            ->leftJoin(AssessmentPassageService::TABLE.' as p', function ($join): void {
                $join->on('p.id', '=', 'q.passage_id')->on('p.customer_id', '=', 'q.customer_id');
            })
            ->whereIn('q.id', $questionIds)
            ->where('q.status', '<>', 'archived')
            ->where(fn ($query) => $query->whereNull('q.passage_id')->orWhere('p.status', '<>', 'archived'))
            ->pluck('q.id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * Nhân bản đề (ADR-0036 D11.4): a new draft of the user, "Bản sao của …", with the source's settings, sections and
     * quotas; with its questions too when asked (the same bank questions, not copies). A question that is archived, or
     * whose passage is, or that the user can no longer reach, is left out and counted. Versions, registrations and
     * graders are never copied. A recipient copies the published version (copySource()).
     *
     * @return array{id: int, skipped: int}
     */
    public function duplicate(int $customerId, User $user, int $quizId, bool $withQuestions): array
    {
        return DB::transaction(function () use ($customerId, $user, $quizId, $withQuestions): array {
            // Nhân bản đề chung (ADR-0040 D5.2): a teacher copies an admin's published quiz too.
            $quiz = $this->findAssignable($customerId, $user, $quizId);
            // Not for a composite in this batch (ADR-0036 D5).
            abort_if($quiz->quiz_kind === 'composite', 404);
            ['settings' => $source, 'sections' => $sections, 'items' => $items] = $this->copySource($customerId, $user, $quiz);
            $now = now();
            $id = DB::table(self::TABLE)->insertGetId([
                'customer_id' => $customerId,
                'category_id' => $quiz->category_id,
                'created_by' => $user->id,
                'updated_by' => $user->id,
                'title' => mb_strimwidth(__('lf.LF_assessment_quiz_copy_title', ['title' => $source->title]), 0, 255, '…'),
                'description' => $source->description,
                'assessment_type' => $source->assessment_type,
                'duration_minutes' => $source->duration_minutes,
                'max_attempts' => $source->max_attempts,
                'listen_limit' => $source->listen_limit,
                'shuffle_questions' => $source->shuffle_questions,
                'shuffle_options' => $source->shuffle_options,
                'record_once' => $source->record_once,
                'pass_score_percentage' => $source->pass_score_percentage,
                'show_result_mode' => $source->show_result_mode,
                'grade_scale' => $source->grade_scale,
                // Bốc câu mỗi lượt (ADR-0039 D1.5): the rules are the frame, copied either way.
                'draw_rules' => $source->draw_rules ?? null,
                'registration_open' => false,
                'status' => 'draft',
                'content_updated_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $sectionIds = [];
            foreach ($sections as $section) {
                $sectionIds[$section->key] = DB::table(self::SECTIONS_TABLE)->insertGetId([
                    'customer_id' => $customerId,
                    'quiz_id' => $id,
                    'title' => $section->title,
                    'description' => $section->description,
                    'skill_type' => $section->skill_type,
                    'sort_order' => $section->sort_order,
                    'metadata' => $section->metadata,
                    'quota_question_count' => $section->quota_question_count,
                    'quota_question_type' => $section->quota_question_type,
                    'quota_points' => $section->quota_points,
                    'quota_scoring_method' => $section->quota_scoring_method,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $skipped = 0;
            if ($withQuestions) {
                $kept = $items->whereIn('question_id', $this->copyableQuestionIds($customerId, $user, $items->pluck('question_id')->map(fn ($v) => (int) $v)->all()));
                $skipped = $items->count() - $kept->count();
                // Sort orders are renumbered per section, so a left-out question leaves no gap.
                $kept->groupBy('section_key')->each(function ($rows, $sectionKey) use ($customerId, $id, $sectionIds, $now): void {
                    DB::table(self::QUESTIONS_TABLE)->insert($rows->values()->map(fn ($row, int $i) => [
                        'customer_id' => $customerId,
                        'quiz_id' => $id,
                        'quiz_section_id' => $sectionIds[$sectionKey],
                        'question_id' => $row->question_id,
                        'sort_order' => $i + 1,
                        'points' => $row->points,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ])->all());
                });
            }
            // Ảnh bìa (ADR-0036 Amendment 1.24, D3.1 point 5): kept when the copier may use that Media.
            app(AssessmentQuizCoverService::class)->copy($customerId, $user, (int) $quiz->id, $id);

            return ['id' => $id, 'skipped' => $skipped];
        });
    }

    public function versionCount(int $customerId, int $quizId): int
    {
        return DB::table(self::VERSIONS_TABLE)->where('customer_id', $customerId)->where('quiz_id', $quizId)->count();
    }

    /**
     * Unlimited attempts or none left: `max_attempts` null on a version means any number (ADR-0036 D3). `$extra` are the
     * attempts Cho làm lại added to one registration (Amendment 1.15, D4.16).
     */
    public static function attemptsLeft(mixed $maxAttempts, int $used, int $extra = 0): bool
    {
        return $maxAttempts === null || $used < (int) $maxAttempts + $extra;
    }

    /**
     * Khoá 1 of D3: an exam always has a time limit (the service, not the database, since older exams have none).
     * A practice quiz never counts towards course progress, so a quiz a course Quiz activity points to cannot become one.
     */
    private function assertMode(int $customerId, ?int $quizId, array $data, ?object $existing): void
    {
        if ($data['assessment_type'] === 'exam' && $data['duration_minutes'] === null) {
            throw ValidationException::withMessages(['duration_minutes' => __('lf.LF_assessment_quiz_error_exam_duration')]);
        }
        // An exam is one paper for everyone: a quiz that draws each attempt stays practice or exercise (ADR-0039 D1.3).
        if ($data['assessment_type'] === 'exam' && ($existing->draw_rules ?? null) !== null) {
            throw ValidationException::withMessages(['assessment_type' => __('lf.LF_assessment_draw_error_exam')]);
        }
        if ($data['assessment_type'] === 'practice' && $existing?->assessment_type !== 'practice' && $quizId !== null
            && DB::table('core_course_template_activities')->where('customer_id', $customerId)->where('assessment_quiz_id', $quizId)->exists()) {
            throw ValidationException::withMessages(['assessment_type' => __('lf.LF_assessment_quiz_error_practice_in_course')]);
        }
    }

    private function assertCategory(int $customerId, ?int $categoryId, mixed $currentCategoryId): void
    {
        if ($categoryId === null || $categoryId === (int) $currentCategoryId) {
            return;
        }

        $ok = DB::table(AssessmentCategoryService::TABLE)
            ->where('customer_id', $customerId)->where('id', $categoryId)->where('status', 'active')->exists();

        if (! $ok) {
            throw ValidationException::withMessages(['category_id' => __('lf.LF_assessment_question_error_category')]);
        }
    }
}
