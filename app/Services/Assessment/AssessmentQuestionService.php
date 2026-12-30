<?php

namespace App\Services\Assessment;

use App\Models\User;
use App\Services\Assessment\QuestionTypes\QuestionTypes;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Source questions of the Kiểm tra module (core_assessment_questions + contents + options, ADR-0025 D3–D5).
 *
 * A draft may be incomplete; moving to `published` must satisfy the rules of its type (question_options doc).
 * Teachers see and edit only what they created; admins see and edit everything in the tenant. A question that
 * a quiz draft or a published quiz version uses is archived, never deleted.
 */
final class AssessmentQuestionService
{
    public const TABLE = 'core_assessment_questions';

    public const SKILLS = ['reading', 'listening', 'writing', 'speaking', 'other'];

    public const LEVELS = ['easy', 'medium', 'hard'];

    /** Mức độ nhận thức (ADR-0036 D8.6). */
    public const COGNITIVE_LEVELS = ['recognition', 'comprehension', 'application', 'advanced_application'];

    public const STATUSES = ['draft', 'published', 'archived'];

    public const CONTENT_LOCALE = 'vi';

    /** Câu tương đương (ADR-0042 D1.4): a group holds the original and at most 19 equivalents. */
    public const VARIANT_GROUP_MAX = 20;

    /** The list's filter: originals with equivalents, or lone questions without any yet. */
    public const VARIANT_FILTERS = ['with', 'without'];

    public function __construct(
        private readonly AssessmentPromptMediaService $media,
        private readonly AssessmentPassageService $passages,
        private readonly AssessmentRubricService $rubrics,
    ) {}

    /**
     * `content_format` is markup when saved from the editor (ADR-0036 D7) and plain for an Excel import. A choice may
     * carry an image (`media_file_id`, checked by the caller); its media usage follows the options.
     *
     * @param  array{question_type: string, category_id: int|null, skill_type: string|null, difficulty_level: string|null,
     *     default_points: string, status: string, prompt: string, explanation: string|null, reference_answer: string|null,
     *     options: list<array{text: string, correct: bool, media_file_id?: int|null}>, accepted_answers: list<string>,
     *     true_false_answer: string|null, rubric_id?: int|null, allow_file_answer?: bool, content_format?: string,
     *     scoring_method?: string|null, cognitive_level?: string|null, transcript?: string|null,
     *     answer_length?: array{unit: string, min: int|null, max: int|null}|null, recording_max_seconds?: int|null, prepare_seconds?: int|null,
     *     keep_option_order?: bool}  $data
     *     plus each type's own answer fields (QuestionType::optionsFrom()); a missing scoring method is all or nothing, as
     *     Excel files without the column. A missing transcript or limit (Excel) keeps what the question has.
     */
    public function save(int $customerId, User $user, ?int $questionId, array $data): int
    {
        return DB::transaction(function () use ($customerId, $user, $questionId, $data): int {
            $existing = $questionId === null ? null : $this->findForUpdate($customerId, $user, $questionId);
            $type = QuestionTypes::get($data['question_type']);
            // Câu tương đương (ADR-0042 D1.5): a group keeps one type.
            if ($existing !== null && $existing->question_type !== $data['question_type']
                && ($existing->variant_of_id !== null || $this->variantCount($customerId, (int) $existing->id) > 0)) {
                throw ValidationException::withMessages(['question_type' => __('lf.LF_assessment_variant_error_type')]);
            }
            $this->assertCategory($customerId, $data['category_id'], $existing?->category_id);
            // Only hand-graded types are graded with a rubric (ADR-0026 D3); other types drop it.
            $rubricId = $type->gradedByHand() ? ($data['rubric_id'] ?? null) : null;
            $this->rubrics->assertChoosable($customerId, $user, $rubricId, $existing?->rubric_id);
            $options = $type->optionsFrom($data);
            $scoring = $type->scoringMethod($data['scoring_method'] ?? null);
            $format = $data['content_format'] ?? AssessmentMarkup::MARKUP;
            $context = ['prompt' => $data['prompt'], 'content_format' => $format, 'scoring_method' => $scoring,
                'numeric_tolerance' => $data['numeric_tolerance'] ?? null];

            $this->assertPublishable($type->draftProblem($options, $context));
            if ($data['status'] === 'published') {
                $this->assertPublishable($type->answerProblem($options, $context));
            }

            // Giới hạn khi làm bài (ADR-0036 D10.3, D10.4): of an essay and of a speaking question only.
            $length = array_key_exists('answer_length', $data) ? $data['answer_length'] : ($existing ? AnswerLength::fromQuestion($existing) : null);
            $length = $data['question_type'] === 'essay' ? $length : null;
            if ($length !== null && $length['min'] !== null && $length['max'] !== null && $length['min'] > $length['max']) {
                throw ValidationException::withMessages(['answer_max_length' => __('lf.LF_assessment_question_length_error_order')]);
            }
            $recording = array_key_exists('recording_max_seconds', $data) ? $data['recording_max_seconds'] : ($existing?->recording_max_seconds ?? null);
            $recording = $data['question_type'] === 'speaking' && $recording !== null ? (int) $recording : null;
            // Thời gian chuẩn bị (Amendment 1.3, D10.9): of a speaking question only; Excel keeps what the question has.
            $prepare = array_key_exists('prepare_seconds', $data) ? $data['prepare_seconds'] : ($existing?->prepare_seconds ?? null);
            $prepare = $data['question_type'] === 'speaking' && $prepare !== null ? (int) $prepare : null;
            // Giữ nguyên thứ tự lựa chọn (D10.6.3): of a type whose choices a quiz shuffles (with Điền chỗ trống's lists,
            // rà UI 2026-12-03); Excel keeps what the question has.
            $keepOrder = array_key_exists('keep_option_order', $data) ? (bool) $data['keep_option_order'] : (bool) ($existing?->keep_option_order ?? false);
            $keepOrder = $keepOrder && in_array($data['question_type'], AssessmentPaperOrder::SHUFFLED_TYPES, true);

            $now = now();
            $values = [
                'category_id' => $data['category_id'],
                'question_type' => $data['question_type'],
                'skill_type' => $data['skill_type'],
                'difficulty_level' => $data['difficulty_level'],
                'default_points' => $data['default_points'],
                'cognitive_level' => in_array($data['cognitive_level'] ?? null, self::COGNITIVE_LEVELS, true) ? $data['cognitive_level'] : null,
                'scoring_method' => $scoring,
                ...$type->questionValues($data),
                'rubric_id' => $rubricId,
                // Cho nộp tệp is a setting of the types that take files (ADR-0027 D5); any other type clears it.
                'allow_file_answer' => $type->allowsFileAnswer() && ($data['allow_file_answer'] ?? false),
                'answer_length_unit' => $length === null ? null : $length['unit'],
                'answer_min_length' => $length['min'] ?? null,
                'answer_max_length' => $length['max'] ?? null,
                'recording_max_seconds' => $recording,
                'prepare_seconds' => $prepare,
                'keep_option_order' => $keepOrder,
                'status' => $data['status'],
                'updated_by' => $user->id,
                'updated_at' => $now,
            ];

            if ($existing === null) {
                // A child question joins its passage at the end; the passage row lock serialises the position.
                $passageId = $data['passage_id'] ?? null;
                if ($passageId !== null) {
                    $passage = $this->passages->find($customerId, $user, $passageId, true);
                    if ($passage->status === 'archived') {
                        throw ValidationException::withMessages(['passage_id' => __('lf.LF_assessment_passage_error_archived')]);
                    }
                }

                $questionId = DB::table(self::TABLE)->insertGetId($values + [
                    'customer_id' => $customerId,
                    'passage_id' => $passageId,
                    'passage_sort_order' => $passageId === null ? null : $this->passages->nextSortOrder($customerId, $passageId),
                    'created_by' => $user->id,
                    'created_at' => $now,
                ]);
            } else {
                DB::table(self::TABLE)->where('customer_id', $customerId)->where('id', $questionId)->update($values);
            }

            $locale = $this->locale();
            $contentKey = ['customer_id' => $customerId, 'question_id' => $questionId, 'locale' => $locale];
            $content = [
                'prompt' => $data['prompt'],
                'explanation' => $data['explanation'],
                'reference_answer' => $type->gradedByHand() ? $data['reference_answer'] : null,
                'content_format' => $format,
                'updated_at' => $now,
            ];
            // Lời thoại (ADR-0036 D10.2): kept when the caller does not carry it (Excel has no column for it).
            if (array_key_exists('transcript', $data)) {
                $content['transcript'] = $data['transcript'];
            }
            if (DB::table('core_assessment_question_contents')->where($contentKey)->exists()) {
                DB::table('core_assessment_question_contents')->where($contentKey)->update($content);
            } else {
                DB::table('core_assessment_question_contents')->insert($contentKey + $content + ['created_at' => $now]);
            }

            // Options carry no outside references (attempts read the version snapshot), so they are rewritten whole.
            $before = $this->optionImages($customerId, $questionId);
            DB::table('core_assessment_question_options')->where('customer_id', $customerId)->where('question_id', $questionId)->delete();
            foreach ($options as $index => $option) {
                DB::table('core_assessment_question_options')->insert([
                    'customer_id' => $customerId,
                    'question_id' => $questionId,
                    'locale' => $locale,
                    'option_text' => $option['text'],
                    'option_role' => $option['role'],
                    'group_no' => $option['group'] ?? null,
                    // Only a choice shows an image (ADR-0036 D7).
                    'media_file_id' => $option['role'] === 'choice' ? ($option['media_file_id'] ?? null) : null,
                    // Đánh số 1, 2, 3 or ①, ②, ③ of a choice (rà UI 2026-12-03); A, B, C is no label.
                    'option_label' => $option['role'] === 'choice' ? ($option['label'] ?? null) : null,
                    'is_correct' => $option['correct'],
                    'sort_order' => $index + 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
            $this->syncOptionImageUsage($customerId, $questionId, $before);

            return $questionId;
        });
    }

    /**
     * Nhân bản câu (ADR-0040 D5.1): a new lone question of `$user` with the content, answers, media, category and
     * attributes of a lone question they may use. It keeps the status (Lưu trữ becomes Nháp) and is not shared.
     */
    public function copy(int $customerId, User $user, int $questionId): int
    {
        return DB::transaction(function () use ($customerId, $user, $questionId): int {
            $source = $this->usable($customerId, $user)->where('id', $questionId)->whereNull('passage_id')->first();
            abort_if(! $source, 404);

            return $this->duplicate($customerId, $user, $source, ['status' => $source->status === 'archived' ? 'draft' : $source->status]);
        });
    }

    /**
     * Tạo câu tương đương (ADR-0042 D3.1): a Nháp copy of an original the user may change, in its group, to be edited.
     * The group is locked through its original so two people cannot pass the limit together.
     */
    public function createVariant(int $customerId, User $user, int $originalId): int
    {
        return DB::transaction(function () use ($customerId, $user, $originalId): int {
            $original = $this->lockOriginal($customerId, $user, $originalId);
            if ($this->variantCount($customerId, $originalId) + 1 >= self::VARIANT_GROUP_MAX) {
                throw ValidationException::withMessages(['variant' => __('lf.LF_assessment_variant_error_full', ['max' => self::VARIANT_GROUP_MAX])]);
            }

            return $this->duplicate($customerId, $user, $original, ['status' => 'draft', 'variant_of_id' => $originalId]);
        });
    }

    /**
     * A câu tương tự the author accepted (ADR-0046 D9.4): a new question in the original's group, with the settings the
     * original has now. `$data` is its content and status, as for save().
     *
     * @param  array<string, mixed>  $data
     */
    public function saveVariant(int $customerId, User $user, int $originalId, array $data): int
    {
        return DB::transaction(function () use ($customerId, $user, $originalId, $data): int {
            $original = $this->lockOriginal($customerId, $user, $originalId);
            if ($this->variantCount($customerId, $originalId) + 1 >= self::VARIANT_GROUP_MAX) {
                throw ValidationException::withMessages(['variant' => __('lf.LF_assessment_variant_error_full', ['max' => self::VARIANT_GROUP_MAX])]);
            }
            $label = DB::table('core_assessment_question_options')->where('customer_id', $customerId)->where('question_id', $originalId)->orderBy('sort_order')->value('option_label');
            $id = $this->save($customerId, $user, null, [
                'question_type' => $original->question_type, 'default_points' => $original->default_points, 'scoring_method' => $original->scoring_method,
                'numeric_tolerance' => $original->numeric_tolerance, 'skill_type' => $original->skill_type, 'difficulty_level' => $original->difficulty_level,
                'cognitive_level' => $original->cognitive_level, 'keep_option_order' => $original->keep_option_order, 'allow_file_answer' => $original->allow_file_answer,
                'answer_length' => AnswerLength::fromQuestion($original), 'option_numbering' => $label === '1' ? 'number' : 'letter',
                'category_id' => null, 'rubric_id' => null, 'passage_id' => null,
            ] + $data);
            // As a copy of the original (duplicate()): its category may be archived, its rubric only comes along when usable.
            DB::table(self::TABLE)->where('customer_id', $customerId)->where('id', $id)->update([
                'variant_of_id' => $originalId, 'category_id' => $original->category_id, 'rubric_id' => $this->usableRubric($customerId, $user, $original),
            ]);

            return $id;
        });
    }

    /**
     * Gắn câu có sẵn (ADR-0042 D3.2): lone questions of the same type the user may change, with no group of their own and in
     * no quiz draft, join the original's group; their own sharing goes, the group follows the original (D4.1).
     *
     * @param  list<int>  $ids
     */
    public function attachVariants(int $customerId, User $user, int $originalId, array $ids): int
    {
        return DB::transaction(function () use ($customerId, $user, $originalId, $ids): int {
            $original = $this->lockOriginal($customerId, $user, $originalId);
            $ids = array_values(array_diff(array_unique(array_map('intval', $ids)), [$originalId]));
            abort_if($ids === [], 404);
            $rows = $this->scoped($customerId, $user)->whereIn('id', $ids)->whereNull('passage_id')->lockForUpdate()->get(['id', 'question_type', 'variant_of_id']);
            abort_if($rows->count() !== count($ids), 404);
            foreach ($rows as $row) {
                $problem = match (true) {
                    $row->question_type !== $original->question_type => 'type',
                    $row->variant_of_id !== null => 'grouped',
                    $this->variantCount($customerId, (int) $row->id) > 0 => 'grouped',
                    DB::table('core_assessment_quiz_questions')->where('customer_id', $customerId)->where('question_id', $row->id)->exists() => 'in_quiz',
                    default => null,
                };
                if ($problem !== null) {
                    throw ValidationException::withMessages(['ids' => __('lf.LF_assessment_variant_error_attach_'.$problem, ['id' => $row->id])]);
                }
            }
            if ($this->variantCount($customerId, $originalId) + count($ids) >= self::VARIANT_GROUP_MAX) {
                throw ValidationException::withMessages(['ids' => __('lf.LF_assessment_variant_error_full', ['max' => self::VARIANT_GROUP_MAX])]);
            }

            DB::table(AssessmentSharing::TABLE)->where('customer_id', $customerId)->whereIn('question_id', $ids)->delete();
            DB::table(self::TABLE)->where('customer_id', $customerId)->whereIn('id', $ids)->update([
                'variant_of_id' => $originalId, 'is_shared' => false, 'shared_by' => null, 'shared_at' => null,
                'updated_by' => $user->id, 'updated_at' => now(),
            ]);

            return count($ids);
        });
    }

    /** Tách khỏi nhóm (ADR-0042 D3.3): the equivalent becomes an ordinary lone question, Chỉ mình tôi. */
    public function detachVariant(int $customerId, User $user, int $questionId): void
    {
        DB::transaction(function () use ($customerId, $user, $questionId): void {
            $question = $this->findForUpdate($customerId, $user, $questionId);
            abort_if($question->variant_of_id === null, 404);
            DB::table(self::TABLE)->where('customer_id', $customerId)->where('id', $questionId)
                ->update(['variant_of_id' => null, 'updated_by' => $user->id, 'updated_at' => now()]);
        });
    }

    /** The equivalents of an original (ADR-0042 D1), oldest first. */
    public function variantIds(int $customerId, int $originalId): Collection
    {
        return DB::table(self::TABLE)->where('customer_id', $customerId)->where('variant_of_id', $originalId)
            ->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id);
    }

    public function variantCount(int $customerId, int $originalId): int
    {
        return DB::table(self::TABLE)->where('customer_id', $customerId)->where('variant_of_id', $originalId)->count();
    }

    /** An original the user may change: a lone question that is no one's equivalent, locked for its group. */
    private function lockOriginal(int $customerId, User $user, int $originalId): object
    {
        $original = $this->scoped($customerId, $user)->where('id', $originalId)->whereNull('passage_id')->whereNull('variant_of_id')
            ->lockForUpdate()->first();
        abort_if(! $original, 404);

        return $original;
    }

    /**
     * A new lone question of `$user` from `$source` (Nhân bản câu, Tạo câu tương đương): content, answers, media,
     * category and attributes; never shared; no group unless `$overrides` gives one.
     *
     * @param  array<string, mixed>  $overrides
     */
    public function duplicate(int $customerId, User $user, object $source, array $overrides): int
    {
            $questionId = (int) $source->id;
            $now = now();
            $stamps = ['created_at' => $now, 'updated_at' => $now];
            $copyId = DB::table(self::TABLE)->insertGetId(array_merge(array_diff_key((array) $source, ['id' => true]), $stamps, [
                'is_shared' => false, 'shared_by' => null, 'shared_at' => null, 'variant_of_id' => null,
                'created_by' => $user->id, 'updated_by' => $user->id,
                // The rubric comes along only when the copier may choose it (ADR-0041 D9.3), as the form would allow.
                'rubric_id' => $this->usableRubric($customerId, $user, $source),
            ], $overrides));

            foreach (['core_assessment_question_contents', 'core_assessment_question_options', AssessmentPromptMediaService::TABLE] as $table) {
                $rows = DB::table($table)->where('customer_id', $customerId)->where('question_id', $questionId)->orderBy('id')->get();
                foreach ($rows as $row) {
                    DB::table($table)->insert(array_merge(array_diff_key((array) $row, ['id' => true]), $stamps, ['question_id' => $copyId]));
                }
            }
            // The copy holds its own place on each file it shows (ADR-0021): prompt media by role, choice images as image.
            DB::table(AssessmentPromptMediaService::TABLE)->where('customer_id', $customerId)->where('question_id', $copyId)
                ->get(['media_file_id', 'media_role'])->unique(fn (object $row) => $row->media_file_id.':'.$row->media_role)
                ->each(fn (object $row) => $this->media->attachMediaUsage((int) $row->media_file_id, 'question', $copyId, AssessmentPromptMediaService::usageTypeOf($row->media_role)));
            foreach ($this->optionImages($customerId, $copyId) as $mediaId) {
                $this->media->attachMediaUsage($mediaId, 'question', $copyId, 'image');
            }

            return $copyId;
    }

    private function usableRubric(int $customerId, User $user, object $source): ?int
    {
        return $source->rubric_id !== null && $this->rubrics->usable($customerId, $user)
            ->where('r.id', $source->rubric_id)->where('r.status', 'active')->exists() ? (int) $source->rubric_id : null;
    }

    /**
     * All or nothing. Returns null when deleted, otherwise the first blocking question and why.
     *
     * @param  list<int>  $ids
     * @return array{id: int, reason: string, count: int}|null
     */
    public function deleteMany(int $customerId, User $user, array $ids): ?array
    {
        return DB::transaction(function () use ($customerId, $user, $ids): ?array {
            $questions = $this->scoped($customerId, $user)->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get(['id']);
            abort_if($questions->count() !== count($ids), 404);
            // Xoá câu gốc là xoá cả nhóm (ADR-0042 D9.1): the equivalents are checked and deleted with it, first, as the
            // group's foreign key refuses an original that still has them.
            $variants = DB::table(self::TABLE)->where('customer_id', $customerId)->whereIn('variant_of_id', $ids)
                ->whereNotIn('id', $ids)->orderBy('id')->lockForUpdate()->pluck('id')->map(fn ($id) => (int) $id);
            $questions = $questions->concat($variants->map(fn (int $id) => (object) ['id' => $id]));
            $ids = array_values(array_unique([...$ids, ...$variants->all()]));

            foreach ($questions as $question) {
                foreach ($this->usageCounts($customerId, (int) $question->id) as $reason => $count) {
                    if ($count > 0) {
                        return ['id' => (int) $question->id, 'reason' => $reason, 'count' => $count];
                    }
                }
            }

            // Contents, options and media rows cascade with the question; the Media usages are released first.
            foreach ($ids as $id) {
                $this->media->detachAll('question', $customerId, $id);
            }
            DB::table(self::TABLE)->where('customer_id', $customerId)->whereIn('id', $ids)->whereNotNull('variant_of_id')->delete();
            DB::table(self::TABLE)->where('customer_id', $customerId)->whereIn('id', $ids)->delete();

            return null;
        });
    }

    /** @return array{versions: int, quizzes: int} */
    public function usageCounts(int $customerId, int $questionId): array
    {
        return [
            'versions' => DB::table('core_assessment_quiz_version_questions')
                ->where('customer_id', $customerId)->where('question_id', $questionId)->count(),
            'quizzes' => DB::table('core_assessment_quiz_questions')
                ->where('customer_id', $customerId)->where('question_id', $questionId)->count(),
        ];
    }

    /** Questions this user may see: all of the tenant for an admin, only their own for a teacher. */
    public function scoped(int $customerId, User $user, string $alias = ''): Builder
    {
        $prefix = $alias === '' ? '' : $alias.'.';

        // A teacher changes their own questions, every child question of their own passages and every equivalent of their own
        // originals (ADR-0042 D3.4).
        return DB::table(self::TABLE.($alias === '' ? '' : ' as '.$alias))
            ->where($prefix.'customer_id', $customerId)
            ->when($user->role !== 'customer_admin', fn ($query) => $query->where(fn ($query) => $query
                ->where($prefix.'created_by', $user->id)
                ->orWhereIn($prefix.'passage_id', $this->passages->scoped($customerId, $user)->select('id'))
                ->orWhereIn($prefix.'variant_of_id', DB::table(self::TABLE)->select('id')
                    ->where('customer_id', $customerId)->where('created_by', $user->id)->whereNull('variant_of_id'))));
    }

    /**
     * Questions this user may use (ADR-0040 D3, ADR-0041): the ones they may change and, for a teacher, every lone question
     * shared with the whole centre or with them, and every child of a passage they may use. Changing stays scoped().
     */
    public function usable(int $customerId, User $user, string $alias = ''): Builder
    {
        $prefix = $alias === '' ? '' : $alias.'.';

        return DB::table(self::TABLE.($alias === '' ? '' : ' as '.$alias))
            ->where($prefix.'customer_id', $customerId)
            ->when($user->role !== 'customer_admin', fn ($query) => $query->where(fn ($query) => $query
                ->where($prefix.'created_by', $user->id)
                ->orWhere(fn ($lone) => $lone->whereNull($prefix.'passage_id')->where(fn ($shared) => $shared->where($prefix.'is_shared', true)
                    ->orWhereIn($prefix.'id', AssessmentSharing::chosenFor($customerId, $user, 'question_id'))))
                ->orWhereIn($prefix.'passage_id', $this->passages->usable($customerId, $user)->select('id'))
                // Câu tương đương follows its original (ADR-0042 D4.1).
                ->orWhereIn($prefix.'variant_of_id', DB::table(self::TABLE)->select('id')->where('customer_id', $customerId)
                    ->whereNull('passage_id')->whereNull('variant_of_id')->where(fn ($original) => $original->where('created_by', $user->id)
                        ->orWhere('is_shared', true)->orWhereIn('id', AssessmentSharing::chosenFor($customerId, $user, 'question_id'))))));
    }

    /** Lọc Nguồn (ADR-0040 D3.2) of a list. */
    public const SOURCES = ['mine', 'shared'];

    /**
     * Lọc Nguồn on questions aliased `q` (ADR-0041 D6.4): Của tôi; or `shared`, which for a teacher is Được chia sẻ với
     * tôi (what they use and did not make, on top of usable()) and for an admin Đang chia sẻ (a lone question or a passage
     * that reaches someone).
     */
    public function whereSource(Builder $query, int $customerId, ?string $source, User $user): Builder
    {
        return match ($source) {
            'mine' => $query->where('q.created_by', $user->id),
            'shared' => $user->role !== 'customer_admin'
                ? $query->where('q.created_by', '<>', $user->id)->whereNotIn('q.id', $this->scoped($customerId, $user)->select('id'))
                : $query->where(fn ($shared) => AssessmentSharing::whereShared($shared, 'q', 'question_id', $customerId)
                    ->orWhereIn('q.passage_id', AssessmentSharing::whereShared(
                        DB::table(AssessmentPassageService::TABLE.' as p')->select('p.id')->where('p.customer_id', $customerId), 'p', 'passage_id', $customerId))),
            default => $query,
        };
    }

    /**
     * The list's Câu tương đương filter (VARIANT_FILTERS; ADR-0042 D1) on questions `q`: lone originals only, since a
     * passage's questions change with their passage.
     */
    public static function whereVariants(Builder $query, int $customerId, string $variants): Builder
    {
        return $query->whereNull('q.passage_id')->whereNull('q.variant_of_id')
            ->whereExists(fn ($equivalent) => $equivalent->selectRaw('1')->from(self::TABLE.' as fv')
                ->whereColumn('fv.variant_of_id', 'q.id')->where('fv.customer_id', $customerId), 'and', $variants === 'without');
    }

    /**
     * Whether `$user` may change the question (ADR-0040 D3): scoped(), from a row with `passage_created_by` and, for an
     * equivalent, `original_created_by`, or `passage_original_created_by` for a child of an equivalent passage (ADR-0042 D3.4).
     */
    public static function editableBy(object $question, User $user): bool
    {
        return $user->role === 'customer_admin' || (int) $question->created_by === (int) $user->id
            || (int) ($question->passage_created_by ?? 0) === (int) $user->id
            || (int) ($question->original_created_by ?? 0) === (int) $user->id
            || (int) ($question->passage_original_created_by ?? 0) === (int) $user->id;
    }

    /** @return array{question: object, content: object|null, options: Collection<int, object>} */
    public function load(int $customerId, User $user, int $questionId, bool $usable = false): array
    {
        // Dùng chung (ADR-0040 D3.2): a question the user may only use opens read-only.
        $question = ($usable ? $this->usable($customerId, $user) : $this->scoped($customerId, $user))->where('id', $questionId)->first();
        abort_if(! $question, 404);

        return [
            'question' => $question,
            'content' => DB::table('core_assessment_question_contents')
                ->where('customer_id', $customerId)->where('question_id', $questionId)
                ->orderByRaw('locale = ? desc', [$this->locale()])->first(),
            'options' => DB::table('core_assessment_question_options')
                ->where('customer_id', $customerId)->where('question_id', $questionId)
                ->orderBy('sort_order')->get(),
        ];
    }

    /**
     * The one locale question content is written and read in (ADR-0025 D5: one content per question, in the default
     * locale; Guardrails: default locale `vi`). Never the interface language: `app.locale` follows the header language
     * switch, and content keyed by it disappears from lists and from published snapshots when the reader switches.
     */
    public function locale(): string
    {
        return self::CONTENT_LOCALE;
    }

    private function findForUpdate(int $customerId, User $user, int $questionId): object
    {
        $question = $this->scoped($customerId, $user)->where('id', $questionId)->lockForUpdate()->first();
        abort_if(! $question, 404);

        return $question;
    }

    /** An archived category is refused for new choices but stays valid for a question that already has it. */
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

    /**
     * Sets the image of one choice (by position) after the question is saved: an uploaded file is stored only once the
     * question exists, as prompt media is (storage cannot roll back).
     */
    public function setOptionImage(int $customerId, int $questionId, int $sortOrder, int $mediaFileId): void
    {
        DB::transaction(function () use ($customerId, $questionId, $sortOrder, $mediaFileId): void {
            $before = $this->optionImages($customerId, $questionId);
            DB::table('core_assessment_question_options')->where('customer_id', $customerId)->where('question_id', $questionId)
                ->where('option_role', 'choice')->where('sort_order', $sortOrder)->update(['media_file_id' => $mediaFileId, 'updated_at' => now()]);
            $this->syncOptionImageUsage($customerId, $questionId, $before);
        });
    }

    /** @return list<int> media ids the question's choices show */
    private function optionImages(int $customerId, int $questionId): array
    {
        return DB::table('core_assessment_question_options')->where('customer_id', $customerId)->where('question_id', $questionId)
            ->whereNotNull('media_file_id')->pluck('media_file_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    /**
     * The question holds an `image` usage for each picture it shows (D7). Choice images that came are attached; those
     * that went are released unless a prompt image of the question still shows the same file.
     *
     * @param  list<int>  $before
     */
    private function syncOptionImageUsage(int $customerId, int $questionId, array $before): void
    {
        $after = $this->optionImages($customerId, $questionId);
        foreach (array_diff($after, $before) as $mediaId) {
            $this->media->attachMediaUsage($mediaId, 'question', $questionId, 'image');
        }
        foreach (array_diff($before, $after) as $mediaId) {
            $this->media->releaseMediaUsage($customerId, 'question', $questionId, $mediaId, 'image');
        }
    }

    /** @param  string|null  $error  QuestionType::draftProblem() or answerProblem() */
    private function assertPublishable(?string $error): void
    {
        if ($error !== null) {
            throw ValidationException::withMessages(['options' => __('lf.LF_assessment_question_error_publish_'.$error)]);
        }
    }
}
