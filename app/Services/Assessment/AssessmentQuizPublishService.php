<?php

namespace App\Services\Assessment;

use App\Models\User;
use App\Services\Assessment\QuestionTypes\QuestionType;
use App\Services\Assessment\QuestionTypes\QuestionTypes;
use App\Services\MediaService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Publishing and the lifecycle of a quiz (ADR-0025 D6, D7). Publishing freezes the draft into an immutable
 * core_assessment_quiz_versions row and its core_assessment_quiz_version_questions: settings, sections, points, order
 * and a snapshot of every question, option, correct answer and passage. Learners only ever take a version.
 *
 * Snapshotted media gets its own usage (owner assessment_quiz_version) so a file the author later removes from a
 * question is never released while a version still shows it.
 */
final class AssessmentQuizPublishService
{
    public const VERSION_QUESTIONS_TABLE = 'core_assessment_quiz_version_questions';

    private const MEDIA_USAGE = ['prompt_image' => 'image', 'prompt_audio' => 'audio', 'prompt_video' => 'video', 'option_image' => 'image'];

    /** Câu tương đương (ADR-0042 D5.5): a version holds at most this many question rows, equivalents included. */
    public const VARIANT_MAX_ROWS = 2000;

    public function __construct(
        private readonly AssessmentQuizService $quizzes,
        private readonly AssessmentQuizDraftService $drafts,
        private readonly AssessmentQuestionService $questions,
        private readonly MediaService $media,
        private readonly AssessmentRubricService $rubrics,
        private readonly AssessmentCompositeService $composites,
        private readonly AssessmentDrawService $draws,
        private readonly AssessmentPassageVariantService $passageVariants,
    ) {}

    /** @return int the new version id */
    public function publish(int $customerId, User $user, int $quizId): int
    {
        return DB::transaction(function () use ($customerId, $user, $quizId): int {
            $quiz = $this->quizzes->find($customerId, $user, $quizId, true);
            if ($quiz->status === 'archived') {
                throw ValidationException::withMessages(['publish' => __('lf.LF_assessment_quiz_publish_error_archived')]);
            }
            if ($quiz->quiz_kind === 'composite') {
                return $this->publishComposite($customerId, $user, $quiz);
            }
            // Khoá 1 of ADR-0036 D3; an older exam draft without a time limit gets one before it is published again.
            if ($quiz->assessment_type === 'exam' && $quiz->duration_minutes === null) {
                throw ValidationException::withMessages(['publish' => __('lf.LF_assessment_quiz_error_exam_duration')]);
            }

            $this->assertModeKept($customerId, $quiz);
            // Bốc câu mỗi lượt is for practice and exercises (ADR-0039 D1.3).
            if (($quiz->draw_rules ?? null) !== null && $quiz->assessment_type === 'exam') {
                throw ValidationException::withMessages(['publish' => __('lf.LF_assessment_draw_error_exam')]);
            }

            ['version' => $values, 'questions' => $rows, 'media' => $held] = $this->draftSnapshot($customerId, $quiz, true, $user);
            $now = now();
            $versionNo = (int) DB::table(AssessmentQuizService::VERSIONS_TABLE)
                ->where('customer_id', $customerId)->where('quiz_id', $quizId)->max('version_no') + 1;
            $versionId = DB::table(AssessmentQuizService::VERSIONS_TABLE)->insertGetId($values + [
                'customer_id' => $customerId,
                'quiz_id' => $quizId,
                'version_no' => $versionNo,
                'published_by' => $user->id,
                'published_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            DB::table(self::VERSION_QUESTIONS_TABLE)->insert(array_map(fn (array $row) => $row + [
                'customer_id' => $customerId,
                'quiz_version_id' => $versionId,
                'created_at' => $now,
                'updated_at' => $now,
            ], $rows));

            // The version keeps its own hold on every file it shows.
            foreach ($held as $row) {
                $this->media->attachUsage((int) $row->media_file_id, 'assessment_quiz_version', $versionId,
                    self::MEDIA_USAGE[$row->media_role] ?? 'attachment');
            }

            DB::table(AssessmentQuizService::TABLE)->where('customer_id', $customerId)->where('id', $quizId)->update([
                'current_version_id' => $versionId,
                'status' => 'published',
                'updated_by' => $user->id,
                'updated_at' => $now,
            ]);
            // Unlimited attempts never run out (ADR-0036 D3).
            if ($quiz->max_attempts !== null) {
                $this->exhaustUsedUp($customerId, $quizId, (int) $quiz->max_attempts, $now);
            }

            return $versionId;
        });
    }

    /**
     * The mode is kept while the quiz is open for registration or given by a running chuỗi giao lặp: each was set up
     * for the mode it had (D4.10, D4.11). An exam would be open and given at once, and the series' next date would be
     * refused and stop it as if the quiz were gone. Closing registration or stopping the series first, the mode changes.
     */
    private function assertModeKept(int $customerId, object $quiz): void
    {
        if ($quiz->current_version_id === null) {
            return;
        }
        $type = DB::table(AssessmentQuizService::VERSIONS_TABLE)->where('customer_id', $customerId)->where('id', $quiz->current_version_id)->value('assessment_type');
        if ($type === $quiz->assessment_type) {
            return;
        }
        if ($quiz->registration_open) {
            throw ValidationException::withMessages(['publish' => __('lf.LF_assessment_quiz_publish_error_mode_open')]);
        }
        if (DB::table(AssessmentAssignmentSeriesService::TABLE)->where('customer_id', $customerId)->where('quiz_id', $quiz->id)->where('status', 'active')->exists()) {
            throw ValidationException::withMessages(['publish' => __('lf.LF_assessment_quiz_publish_error_mode_series')]);
        }
    }

    /**
     * What publishing freezes from the draft (ADR-0025 D5): the version's values and its question rows, without ids or
     * times, and the media the version holds. With `$check` off nothing is refused, for Xem thử (ADR-0036 Amendment
     * 1.11, D12.4), which shows the draft as it would be published, half-made or not.
     *
     * A quiz that draws each attempt (ADR-0039 D3) freezes its rules and its pool instead of a list: every question its
     * lines may draw from `$user`'s reach (the quiz's author when none is given), in one section, each with its line
     * and the line's points; the version's points and count are those of one attempt.
     *
     * @return array{version: array<string, mixed>, questions: list<array<string, mixed>>, media: Collection<int, object>}
     */
    public function draftSnapshot(int $customerId, object $quiz, bool $check = true, ?User $user = null): array
    {
        $locale = $this->questions->locale();
        $sections = $this->drafts->sections($customerId, (int) $quiz->id)->values();
        $rules = AssessmentDrawRules::decode($quiz->draw_rules ?? null);
        if ($rules !== null) {
            $sections = $sections->take(1)->whenEmpty(fn (Collection $none) => $none->push((object) [
                'id' => 0, 'title' => __('lf.LF_assessment_quiz_default_section'), 'description' => null, 'skill_type' => null]));
        }
        $sectionKeys = $sections->mapWithKeys(fn (object $section, int $i) => [(int) $section->id => $i + 1]);
        if ($rules !== null) {
            $items = $this->drawItems($customerId, $user ?? User::query()->findOrFail($quiz->created_by), $rules, (int) $sections->first()->id, $locale, $check);
        } else {
            $items = $this->drafts->items($customerId, (int) $quiz->id, $locale);
            if ($check) {
                $this->assertPublishable($customerId, $items, $locale);
            }
        }
        $total = $rules !== null ? AssessmentDrawRules::points($rules) : (float) $items->sum(fn (object $item) => (float) $item->points);
        $positions = $items->count();
        // Câu tương đương (ADR-0042 D5): a practice or exercise version of a fixed quiz freezes, after the positions, the
        // ready equivalents of each one; an exam keeps its originals only (D5.1). The positions are checked, never them.
        $variants = $rules === null && $quiz->assessment_type !== 'exam' ? $this->variantItems($customerId, $items, $locale) : collect();
        $items = $items->values()->each(function (object $item, int $i) use ($variants): void {
            $item->snapshot_order = $i + 1;
            $item->variant_slot = $variants->contains('root_position', $i) ? $i + 1 : null;
        });
        $variants->values()->each(function (object $item, int $j) use ($positions): void {
            $item->snapshot_order = $positions + $j + 1;
            $item->variant_slot = $item->root_position + 1;
        });
        $checked = $items;
        $items = $items->concat($variants)->values();

        $questionIds = $items->pluck('question_id')->map(fn ($id) => (int) $id)->all();
        $contents = DB::table('core_assessment_question_contents')->where('customer_id', $customerId)
            ->whereIn('question_id', $questionIds)->where('locale', $locale)->get()->keyBy('question_id');
        $options = DB::table('core_assessment_question_options')->where('customer_id', $customerId)
            ->whereIn('question_id', $questionIds)->where('locale', $locale)->orderBy('sort_order')->get()->groupBy('question_id');
        $questions = DB::table(AssessmentQuestionService::TABLE)->where('customer_id', $customerId)
            ->whereIn('id', $questionIds)->get()->keyBy('id');
        // Tiêu chí chấm frozen with the question (ADR-0026 D4), archived rubrics included.
        $rubrics = $questions->filter(fn (object $question) => $question->rubric_id !== null
            && QuestionTypes::get($question->question_type)->gradedByHand())
            ->mapWithKeys(fn (object $question) => [(int) $question->id => $this->rubrics->snapshot($customerId, (int) $question->rubric_id)]);
        $passageIds = $items->pluck('passage_id')->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
        $media = DB::table(AssessmentPromptMediaService::TABLE)->where('customer_id', $customerId)
            ->where(fn ($query) => $query->whereIn('question_id', $questionIds)->orWhereIn('passage_id', $passageIds))
            ->orderBy('media_role')->orderBy('sort_order')->get();
        // Choice images (ADR-0036 D7) are checked and held like prompt media, but frozen with their choice.
        $optionMedia = $options->flatten(1)->filter(fn (object $option) => $option->media_file_id !== null)
            ->map(fn (object $option) => (object) ['question_id' => $option->question_id, 'passage_id' => null,
                'media_file_id' => $option->media_file_id, 'media_role' => 'option_image'])->values();
        if ($check) {
            // The equivalents' files were checked when they were chosen (variantItems).
            $this->assertMediaReady($customerId, $checked, $media->concat($optionMedia)
                ->filter(fn (object $row) => $row->question_id === null ? in_array((int) $row->passage_id, $checked->pluck('passage_id')->filter()->map(fn ($id) => (int) $id)->all(), true)
                    : $checked->contains('question_id', $row->question_id)));
        }
        // A pass mark on a quiz worth nothing could never be reached: every attempt would read Chưa đạt.
        if ($check && $quiz->pass_score_percentage !== null && $total <= 0) {
            throw ValidationException::withMessages(['publish' => __('lf.LF_assessment_quiz_publish_error_zero_points')]);
        }
        if ($check) {
            $this->assertGradeScale($quiz, $total);
        }

        $passages = DB::table(AssessmentPassageService::TABLE)->where('customer_id', $customerId)->whereIn('id', $passageIds)->get()
            ->mapWithKeys(fn (object $passage) => [(string) $passage->id => [
                'title' => $passage->title,
                'content' => $passage->content,
                'content_format' => $passage->content_format ?? AssessmentMarkup::PLAIN,
                // Lời thoại (ADR-0036 D10.2): only with an audio to go with it.
                'transcript' => $media->where('passage_id', $passage->id)->contains('media_role', 'prompt_audio') && filled($passage->transcript ?? null)
                    ? $passage->transcript : null,
                'skill_type' => $passage->skill_type,
                'media' => $this->mediaRefs($media->where('passage_id', $passage->id)),
            ]]);

        $values = [
            'title' => $quiz->title,
            'description' => $quiz->description,
            'assessment_type' => $quiz->assessment_type,
            'duration_minutes' => $quiz->duration_minutes,
            'max_attempts' => $quiz->max_attempts,
            'listen_limit' => $quiz->listen_limit,
            'shuffle_questions' => (bool) $quiz->shuffle_questions,
            'shuffle_options' => (bool) $quiz->shuffle_options,
            'record_once' => (bool) $quiz->record_once,
            'pass_score_percentage' => $quiz->pass_score_percentage,
            'show_result_mode' => $quiz->show_result_mode,
            'grade_scale' => $quiz->grade_scale,
            'draw_rules' => $rules === null ? null : AssessmentDrawRules::encode($rules),
            'total_points' => number_format($total, 2, '.', ''),
            'question_count' => $rules !== null ? AssessmentDrawRules::count($rules) : $positions,
            'sections_snapshot' => json_encode($sections->map(fn (object $section, int $i) => [
                'key' => $i + 1,
                'title' => $section->title,
                'description' => $section->description,
                'skill_type' => $section->skill_type,
            ])->all(), JSON_UNESCAPED_UNICODE),
            'passages_snapshot' => $passages->isEmpty() ? null : json_encode($passages->all(), JSON_UNESCAPED_UNICODE),
        ];

        $rows = $items->map(function (object $item) use (
            $sectionKeys, $questions, $contents, $options, $media, $rubrics
        ): array {
            $question = $questions->get($item->question_id);
            $content = $contents->get($item->question_id);
            $rows = $options->get($item->question_id, collect())->values();
            $type = QuestionTypes::get($question->question_type);
            $questionMedia = $media->where('question_id', $question->id);
            // A type that shuffles (Nối cặp, Sắp xếp) freezes options and answer from one shuffle.
            ['options' => $optionsSnapshot, 'correct' => $correctSnapshot] = $type->snapshot($rows, $question);

            return [
                'question_id' => (int) $question->id,
                'passage_id' => $question->passage_id,
                'section_key' => $sectionKeys[(int) $item->quiz_section_id],
                'sort_order' => $item->snapshot_order,
                'draw_line' => $item->draw_line ?? null,
                'variant_slot' => $item->variant_slot ?? null,
                'question_type' => $type->key(),
                'skill_type' => $question->skill_type,
                'points' => $item->points,
                'scoring_method' => $type->scoringMethod($question->scoring_method ?? null),
                'requires_manual_grading' => $type->gradedByHand(),
                'question_snapshot' => json_encode([
                    'title' => $content?->title,
                    'prompt' => $content?->prompt,
                    'explanation' => $content?->explanation,
                    'reference_answer' => $content?->reference_answer,
                    'content_format' => $content?->content_format ?? AssessmentMarkup::PLAIN,
                    'allow_file_answer' => $type->allowsFileAnswer() && (bool) $question->allow_file_answer,
                    'media' => $this->mediaRefs($questionMedia),
                ] + array_filter([
                    // ADR-0036 D10: the transcript of its audio (hidden until the answer may be seen), and the limits
                    // the take page shows; left out when the question has none.
                    'transcript' => $questionMedia->contains('media_role', 'prompt_audio') && filled($content?->transcript ?? null) ? $content->transcript : null,
                    'answer_length' => $question->question_type === 'essay' ? AnswerLength::fromQuestion($question) : null,
                    'recording_max_seconds' => $question->question_type === 'speaking' && ($question->recording_max_seconds ?? null) !== null
                        ? (int) $question->recording_max_seconds : null,
                    // D10.6.3: the attempt leaves this question's choices in their order.
                    'keep_option_order' => ($question->keep_option_order ?? false) ? true : null,
                    // D10.9: the seconds to prepare before the recording starts.
                    'prepare_seconds' => $question->question_type === 'speaking' && ($question->prepare_seconds ?? null) !== null
                        ? (int) $question->prepare_seconds : null,
                ], fn ($value) => $value !== null), JSON_UNESCAPED_UNICODE),
                'options_snapshot' => $optionsSnapshot === null ? null : json_encode($optionsSnapshot, JSON_UNESCAPED_UNICODE),
                'rubric_snapshot' => $rubrics->has((int) $question->id)
                    ? json_encode($rubrics->get((int) $question->id), JSON_UNESCAPED_UNICODE) : null,
                'correct_answer_snapshot' => $correctSnapshot === null ? null : json_encode($correctSnapshot, JSON_UNESCAPED_UNICODE),
            ];
        })->all();

        return [
            'version' => $values,
            'questions' => $rows,
            'media' => $media->concat($optionMedia)->unique(fn (object $row) => $row->media_file_id.':'.(self::MEDIA_USAGE[$row->media_role] ?? 'attachment'))->values(),
        ];
    }

    /**
     * Bài thi tổ hợp (ADR-0036 D5.6): freezes the stages and, for each component, the version it has now. The version
     * is an exam with no questions: its time is the sum of the stages' and of the breaks between them, its points the sum
     * (or the average, Amendment 1.20) of their maximums. Called inside publish()'s transaction, the quiz locked.
     */
    private function publishComposite(int $customerId, User $user, object $quiz): int
    {
        // The components are locked before they are read and checked, so the versions frozen are the ones checked and
        // their points the ones summed, even while one of them is being published.
        $components = DB::table(AssessmentQuizService::TABLE)->where('customer_id', $customerId)
            ->whereIn('id', DB::table(AssessmentCompositeService::STAGE_ITEMS_TABLE.' as i')
                ->join(AssessmentCompositeService::STAGES_TABLE.' as st', function ($join): void {
                    $join->on('st.id', '=', 'i.stage_id')->on('st.customer_id', '=', 'i.customer_id');
                })
                ->where('i.customer_id', $customerId)->where('st.quiz_id', $quiz->id)->select('i.component_quiz_id'))
            ->orderBy('id')->lockForUpdate()->get(['id', 'current_version_id'])->keyBy('id');
        $stages = $this->composites->stages($customerId, (int) $quiz->id);
        $errors = $this->composites->problems($user, $stages);
        if ($errors !== []) {
            throw ValidationException::withMessages(['publish' => $errors]);
        }
        // A stage gives its converted points, its table's last score or its component's total (Amendment 1.20, D5.11);
        // the exam adds or averages them (D5.12).
        $max = fn (object $stage): float => CompositeScoring::stageMax($stage, (float) $stage->items->first()->total_points);
        $total = CompositeScoring::totalMax($stages->map($max)->values()->all(), $quiz->total_method);
        // A chặng Nói hẹn giờ is outside the clock (ADR-0038 D1.4): the sitting is the timed stages and their breaks.
        $timed = $stages->where('stage_mode', 'timed')->values();
        if ($quiz->pass_score_percentage !== null && $total <= 0) {
            throw ValidationException::withMessages(['publish' => __('lf.LF_assessment_quiz_publish_error_zero_points')]);
        }
        $this->assertGradeScale($quiz, $total);

        $now = now();
        $versionId = DB::table(AssessmentQuizService::VERSIONS_TABLE)->insertGetId([
            'customer_id' => $customerId,
            'quiz_id' => $quiz->id,
            'version_no' => (int) DB::table(AssessmentQuizService::VERSIONS_TABLE)->where('customer_id', $customerId)->where('quiz_id', $quiz->id)->max('version_no') + 1,
            'title' => $quiz->title,
            'description' => $quiz->description,
            'assessment_type' => 'exam',
            // The longest sitting: every stage and every break between them (ADR-0036 D5.9); the last stage has none.
            'duration_minutes' => (int) $timed->sum('duration_minutes') + (int) $timed->slice(0, -1)->sum('break_minutes'),
            'max_attempts' => $quiz->max_attempts,
            'listen_limit' => null,
            'pass_score_percentage' => $quiz->pass_score_percentage,
            'show_result_mode' => $quiz->show_result_mode,
            'total_points' => number_format($total, 2, '.', ''),
            'total_method' => $quiz->total_method ?? 'sum',
            'total_rounding' => $quiz->total_rounding,
            'grade_scale' => $quiz->grade_scale,
            'question_count' => 0,
            'sections_snapshot' => '[]',
            'passages_snapshot' => null,
            'published_by' => $user->id,
            'published_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        foreach ($stages->values() as $i => $stage) {
            $stageId = DB::table(AssessmentCompositeService::VERSION_STAGES_TABLE)->insertGetId([
                'customer_id' => $customerId,
                'quiz_version_id' => $versionId,
                'stage_no' => $i + 1,
                'title' => $stage->title,
                'duration_minutes' => $stage->duration_minutes,
                'break_minutes' => $stage->stage_mode === 'interview' || (int) $stage->id === (int) $timed->last()->id ? 0 : (int) $stage->break_minutes,
                'stage_mode' => $stage->stage_mode,
                'interview_due_days' => $stage->interview_due_days,
                'choose_count' => $stage->choose_count,
                'converted_points' => $stage->converted_points,
                'score_method' => $stage->score_method,
                'score_table' => $stage->score_table,
                'eliminatory_score' => $stage->eliminatory_score,
                'max_points' => number_format($max($stage), 2, '.', ''),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            DB::table(AssessmentCompositeService::VERSION_STAGE_ITEMS_TABLE)->insert($stage->items->values()->map(fn (object $item, int $j) => [
                'customer_id' => $customerId,
                'version_stage_id' => $stageId,
                'component_quiz_id' => $item->component_quiz_id,
                'component_version_id' => $components->get($item->component_quiz_id)->current_version_id,
                'sort_order' => $j + 1,
                'created_at' => $now,
                'updated_at' => $now,
            ])->all());
        }

        DB::table(AssessmentQuizService::TABLE)->where('customer_id', $customerId)->where('id', $quiz->id)->update([
            'current_version_id' => $versionId,
            'status' => 'published',
            'updated_by' => $user->id,
            'updated_at' => $now,
        ]);
        if ($quiz->max_attempts !== null) {
            $this->exhaustUsedUp($customerId, (int) $quiz->id, (int) $quiz->max_attempts, $now);
        }

        return $versionId;
    }

    /**
     * A new version may give fewer attempts (D8): active registrations that have used them all, with no attempt still
     * open, become exhausted now; otherwise they would stay active with nothing left, and neither re-registering nor a
     * grant could replace them. An open attempt is closed by submit(), which exhausts the registration then.
     */
    private function exhaustUsedUp(int $customerId, int $quizId, int $maxAttempts, mixed $now): void
    {
        $ids = DB::table(AssessmentRegistrationService::TABLE.' as r')
            ->where('r.customer_id', $customerId)->where('r.quiz_id', $quizId)->where('r.status', 'active')
            // A Lượt giao keeps the version it froze (ADR-0036 D4.4): a new version does not change its attempts.
            ->whereNull('r.assignment_id')
            ->whereRaw('r.attempts_used >= ? + r.extra_attempts', [$maxAttempts])
            ->whereNotExists(fn ($query) => $query->from(AssessmentAttemptService::TABLE.' as a')
                ->whereColumn('a.quiz_registration_id', 'r.id')->where('a.customer_id', $customerId)->where('a.status', 'in_progress'))
            ->lockForUpdate()->pluck('r.id');

        if ($ids->isNotEmpty()) {
            DB::table(AssessmentRegistrationService::TABLE)->where('customer_id', $customerId)->whereIn('id', $ids)
                ->update(['status' => 'exhausted', 'updated_at' => $now]);
        }
    }

    /** published → archived: no new registrations (registration closes); what learners already have stays. */
    public function archive(int $customerId, User $user, int $quizId): void
    {
        $this->transition($customerId, $user, $quizId, 'published', ['status' => 'archived', 'registration_open' => false]);
    }

    public function restore(int $customerId, User $user, int $quizId): void
    {
        $this->transition($customerId, $user, $quizId, 'archived', ['status' => 'published']);
    }

    /**
     * Opens or closes self-registration; only a published quiz can be open. An exam being given (a Lượt giao not
     * cancelled and not past its closing time, or a chuỗi giao lặp still running) is not opened: it is either given or
     * open to anyone, never both (ADR-0036 Amendment 1.7, D4.10). Opened under a running series, its next date would be
     * refused and the series would stop as if the quiz were gone.
     */
    public function setRegistration(int $customerId, User $user, int $quizId, bool $open): void
    {
        DB::transaction(function () use ($customerId, $user, $quizId, $open): void {
            if ($open) {
                $quiz = $this->quizzes->find($customerId, $user, $quizId, true);
                $type = $quiz->current_version_id === null ? null : DB::table(AssessmentQuizService::VERSIONS_TABLE)
                    ->where('customer_id', $customerId)->where('id', $quiz->current_version_id)->value('assessment_type');
                // Given as an exam: a lượt giao still open, or one student's Cho làm lại still running past its due time
                // (D4.16.3), whose version frozen when given is a Đề thi (Amendment 1.17). The mode of the version now
                // current does not count: an exam re-published as a Bài tập is still sat as given, and a Bài tập given
                // without due time does not keep a quiz re-published as an exam closed for good.
                $given = DB::table(AssessmentAssignmentService::TABLE.' as qa')
                    ->join(AssessmentQuizService::VERSIONS_TABLE.' as gv', function ($join): void {
                        $join->on('gv.id', '=', 'qa.quiz_version_id')->on('gv.customer_id', '=', 'qa.customer_id');
                    })
                    ->where('qa.customer_id', $customerId)->where('qa.quiz_id', $quizId)->where('gv.assessment_type', 'exam')
                    ->where('qa.status', 'active')->where(fn ($query) => $query->whereNull('qa.due_at')->orWhere('qa.due_at', '>', now())
                    ->orWhereExists(fn ($query) => $query->selectRaw('1')->from(AssessmentRegistrationService::TABLE.' as r')
                        ->whereColumn('r.assignment_id', 'qa.id')->whereColumn('r.customer_id', 'qa.customer_id')
                        ->where('r.status', 'active')->where('r.personal_due_at', '>', now())))->exists();
                if ($given) {
                    throw ValidationException::withMessages(['status' => __('lf.LF_assessment_quiz_error_exam_given')]);
                }
                $scheduled = DB::table(AssessmentAssignmentSeriesService::TABLE)->where('customer_id', $customerId)->where('quiz_id', $quizId)
                    ->where('status', 'active')->exists();
                if ($type === 'exam' && $scheduled) {
                    throw ValidationException::withMessages(['status' => __('lf.LF_assessment_quiz_error_exam_series')]);
                }
            }
            $this->transition($customerId, $user, $quizId, 'published', ['registration_open' => $open]);
        });
    }

    /** @return Collection<int, object> versions, newest first, with the publisher's name */
    public function versions(int $customerId, int $quizId): Collection
    {
        return DB::table(AssessmentQuizService::VERSIONS_TABLE.' as v')
            ->leftJoin('users as u', 'u.id', '=', 'v.published_by')
            ->where('v.customer_id', $customerId)->where('v.quiz_id', $quizId)
            ->orderByDesc('v.version_no')
            ->get(['v.id', 'v.version_no', 'v.question_count', 'v.total_points', 'v.draw_rules', 'v.published_at', 'u.name as publisher_name']);
    }

    /**
     * Every ready media file the version snapshot shows (question, choice and passage media), for signed URLs.
     *
     * @return Collection<int, int>
     */
    public function readyMediaIds(int $customerId, object $version): Collection
    {
        $ids = DB::table(self::VERSION_QUESTIONS_TABLE)
            ->where('customer_id', $customerId)->where('quiz_version_id', $version->id)->get(['question_snapshot', 'options_snapshot'])
            ->flatMap(fn ($row) => collect((json_decode((string) $row->question_snapshot, true) ?: [])['media'] ?? [])->pluck('media_file_id')
                ->merge(collect(json_decode((string) $row->options_snapshot, true) ?: [])->pluck('media.media_file_id')->filter()))
            ->merge(collect(json_decode((string) $version->passages_snapshot, true) ?: [])->flatMap(fn ($p) => collect($p['media'] ?? [])->pluck('media_file_id')))
            ->unique();

        return DB::table('media_files')->where('customer_id', $customerId)->whereIn('id', $ids)->where('status', 'ready')->pluck('id')
            ->map(fn ($id) => (int) $id);
    }

    /** @param  array<string, mixed>  $values */
    private function transition(int $customerId, User $user, int $quizId, string $from, array $values): void
    {
        DB::transaction(function () use ($customerId, $user, $quizId, $from, $values): void {
            $quiz = $this->quizzes->find($customerId, $user, $quizId, true);
            if ($quiz->status !== $from) {
                throw ValidationException::withMessages(['status' => __('lf.LF_assessment_quiz_error_status_'.$from)]);
            }

            DB::table(AssessmentQuizService::TABLE)->where('customer_id', $customerId)->where('id', $quizId)
                ->update($values + ['updated_by' => $user->id, 'updated_at' => now()]);
        });
    }

    /**
     * The draft must have questions; every question and passage must be ready; a passage's questions must sit together
     * in one section; every choice question must have valid answers.
     */
    private function assertPublishable(int $customerId, Collection $items, string $locale): void
    {
        $errors = [];

        if ($items->isEmpty()) {
            $errors[] = __('lf.LF_assessment_quiz_publish_error_empty');
        }

        foreach ($items as $position => $item) {
            $label = __('lf.LF_assessment_quiz_question_number', ['number' => $position + 1]);
            if ($item->question_status !== 'published') {
                $errors[] = __('lf.LF_assessment_quiz_publish_error_question_not_ready', ['question' => $label]);
            }
            if ($item->passage_id !== null && $item->passage_status !== 'published') {
                $errors[] = __('lf.LF_assessment_quiz_publish_error_passage_not_ready', ['passage' => $item->passage_title]);
            }
        }

        // A passage group: consecutive positions and one section.
        $seen = [];
        $previous = null;
        foreach ($items as $item) {
            $key = $item->passage_id === null ? null : $item->passage_id.':'.$item->quiz_section_id;
            if ($item->passage_id !== null && $previous !== $key && isset($seen[$item->passage_id])) {
                $errors[] = __('lf.LF_assessment_quiz_publish_error_passage_split', ['passage' => $item->passage_title]);
            }
            if ($item->passage_id !== null) {
                $seen[$item->passage_id] = true;
            }
            $previous = $key;
        }

        $problems = $this->answerProblems($customerId, $items->pluck('question_id')->map(fn ($id) => (int) $id)->all(), $locale);
        foreach ($items as $position => $item) {
            if (isset($problems[(int) $item->question_id])) {
                $errors[] = __('lf.LF_assessment_quiz_publish_error_answers', [
                    'question' => __('lf.LF_assessment_quiz_question_number', ['number' => $position + 1]),
                ]);
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages(['publish' => array_values(array_unique($errors))]);
        }
    }

    /**
     * Câu tương đương khi xuất bản (ADR-0042 D5.3): what publishing the draft now would freeze for each position with
     * equivalents, and what it would leave out and why. Nothing for an exam or a quiz that draws (D5.1, D5.8).
     *
     * @return list<array{positions: list<int>, passage: string|null, kept: int, skipped: array<string, int>}>
     */
    public function variantReport(int $customerId, object $quiz, ?Collection $items = null): array
    {
        if (($quiz->draw_rules ?? null) !== null || $quiz->assessment_type === 'exam' || $quiz->quiz_kind === 'composite') {
            return [];
        }
        $items ??= $this->drafts->items($customerId, (int) $quiz->id, $this->questions->locale());
        if ($items->isEmpty()) {
            return [];
        }
        $report = [];
        $this->variantItems($customerId, $items, $this->questions->locale(), $report);

        return array_values($report);
    }

    /**
     * Câu, ngữ liệu tương đương of a fixed quiz's positions (ADR-0042 D5.2, D5.5): for a lone question its ready equivalents
     * of the same type; for the children of a passage, the matching child of each ready equivalent passage that matches it
     * (D2.3). An equivalent with an answer that breaks its rules or a file not ready is left out, a passage with all its
     * children. Past VARIANT_MAX_ROWS rows, each position (a passage counting as one) keeps a random share. `$report`
     * receives, for each position with equivalents, how many are kept and how many left out for each reason
     * (not_ready, answer, media, mismatch, trimmed).
     *
     * @param  Collection<int, object>  $items  the positions, as AssessmentQuizDraftService::items() gives them
     * @return Collection<int, object> items with `root_position` (0-based) and the position's section and points
     */
    private function variantItems(int $customerId, Collection $items, string $locale, ?array &$report = null): Collection
    {
        $items = $items->values();
        $report = [];
        $skip = function (string $unit, string $reason) use (&$report): void {
            $report[$unit]['skipped'][$reason] = ($report[$unit]['skipped'][$reason] ?? 0) + 1;
        };
        $lone = $items->filter(fn (object $item) => $item->passage_id === null);
        $units = [];
        $types = DB::table(AssessmentQuestionService::TABLE)->where('customer_id', $customerId)
            ->whereIn('id', $lone->pluck('question_id')->all() ?: [0])->pluck('question_type', 'id');
        $equivalents = DB::table(AssessmentQuestionService::TABLE)->where('customer_id', $customerId)
            ->whereIn('variant_of_id', $lone->pluck('question_id')->all() ?: [0])->whereNull('passage_id')
            ->orderBy('id')->get(['id', 'variant_of_id', 'question_type', 'status'])->groupBy('variant_of_id');
        foreach ($lone as $position => $item) {
            foreach ($equivalents->get($item->question_id, collect()) as $equivalent) {
                $report['q'.$position] ??= ['positions' => [$position + 1], 'passage' => null, 'kept' => 0, 'skipped' => []];
                if ($equivalent->status !== 'published' || $equivalent->question_type !== ($types[$item->question_id] ?? null)) {
                    $skip('q'.$position, 'not_ready');

                    continue;
                }
                $units['q'.$position][] = [[$position, (int) $equivalent->id, null]];
            }
        }

        $passageIds = $items->pluck('passage_id')->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
        if ($passageIds !== []) {
            $equivalentPassages = DB::table(AssessmentPassageService::TABLE)->where('customer_id', $customerId)
                ->whereIn('variant_of_id', $passageIds)->orderBy('id')->get(['id', 'variant_of_id', 'status']);
            $all = [...$passageIds, ...$equivalentPassages->pluck('id')->map(fn ($id) => (int) $id)->all()];
            $shapes = $this->passageVariants->shapes($customerId, $all);
            $children = DB::table(AssessmentQuestionService::TABLE)->where('customer_id', $customerId)->whereIn('passage_id', $all)
                ->where('status', 'published')->orderBy('passage_sort_order')->get(['id', 'passage_id'])->groupBy('passage_id')
                ->map(fn (Collection $rows) => $rows->pluck('id')->map(fn ($id) => (int) $id)->values()->all());
            $mediaNotReady = DB::table(AssessmentPromptMediaService::TABLE.' as m')
                ->leftJoin('media_files as f', fn ($join) => $join->on('f.id', '=', 'm.media_file_id')->where('f.status', '=', 'ready'))
                ->where('m.customer_id', $customerId)->whereIn('m.passage_id', $all)->whereNull('f.id')->pluck('m.passage_id')
                ->map(fn ($id) => (int) $id)->flip();
            foreach ($equivalentPassages as $passage) {
                $original = (int) $passage->variant_of_id;
                $key = 'p'.$original;
                $report[$key] ??= ['positions' => $items->keys()->filter(fn (int $i) => (int) $items[$i]->passage_id === $original)->map(fn (int $i) => $i + 1)->values()->all(),
                    'passage' => (string) ($items->firstWhere('passage_id', $original)->passage_title ?? ''), 'kept' => 0, 'skipped' => []];
                $reason = match (true) {
                    $passage->status !== 'published' => 'not_ready',
                    $shapes[$original] === [] || $shapes[$original] !== $shapes[(int) $passage->id] => 'mismatch',
                    $mediaNotReady->has((int) $passage->id) => 'media',
                    default => null,
                };
                if ($reason !== null) {
                    $skip($key, $reason);

                    continue;
                }
                $unit = [];
                foreach ($items as $position => $item) {
                    $rank = (int) $item->passage_id === $original ? array_search((int) $item->question_id, $children[$original] ?? [], true) : false;
                    if ($rank !== false) {
                        $unit[] = [$position, $children[(int) $passage->id][$rank], (int) $passage->id];
                    }
                }
                if ($unit !== []) {
                    $units[$key][] = $unit;
                }
            }
        }

        // A unit with an answer that breaks its rules or a file not ready goes whole.
        $ids = collect($units)->flatten(1)->flatMap(fn (array $unit) => array_column($unit, 1))->all();
        $badAnswer = $this->answerProblems($customerId, $ids, $locale);
        $badMedia = $this->mediaNotReady($customerId, $ids);
        foreach ($units as $key => $group) {
            $units[$key] = array_values(array_filter($group, function (array $unit) use ($key, $badAnswer, $badMedia, $skip): bool {
                $reason = match (true) {
                    collect($unit)->contains(fn (array $row) => isset($badAnswer[$row[1]])) => 'answer',
                    collect($unit)->contains(fn (array $row) => isset($badMedia[$row[1]])) => 'media',
                    default => null,
                };
                if ($reason !== null) {
                    $skip($key, $reason);
                }

                return $reason === null;
            }));
        }
        $units = array_filter($units);

        $size = collect($units)->sum(fn (array $group) => collect($group)->sum(fn (array $unit) => count($unit)));
        $budget = self::VARIANT_MAX_ROWS - $items->count();
        if ($size > $budget) {
            foreach ($units as $key => $group) {
                $share = (int) floor(max(0, $budget) * collect($group)->sum(fn (array $unit) => count($unit)) / $size);
                $kept = [];
                $taken = 0;
                foreach (collect($group)->shuffle()->all() as $unit) {
                    if ($taken + count($unit) <= $share) {
                        $kept[] = $unit;
                        $taken += count($unit);
                    } else {
                        $skip($key, 'trimmed');
                    }
                }
                $units[$key] = $kept;
            }
        }
        foreach ($units as $key => $group) {
            $report[$key]['kept'] = count($group);
        }
        uasort($report, fn (array $a, array $b) => $a['positions'][0] <=> $b['positions'][0]);

        return collect($units)->flatten(1)->flatMap(fn (array $unit) => array_map(fn (array $row) => (object) [
            'question_id' => $row[1],
            'passage_id' => $row[2],
            'quiz_section_id' => $items[$row[0]]->quiz_section_id,
            'points' => $items[$row[0]]->points,
            'root_position' => $row[0],
        ], $unit))->sortBy('root_position')->values();
    }

    /**
     * Questions whose answers break their type's rules (a choice question without a right choice, a blank without an
     * answer…). The answer rules read the prompt (Điền chỗ trống) and the scoring method (Thang THPT needs 4 statements).
     *
     * @param  list<int>  $questionIds
     * @return array<int, true>
     */
    private function answerProblems(int $customerId, array $questionIds, string $locale): array
    {
        $problems = [];
        foreach (array_chunk($questionIds, 1000) as $chunk) {
            $options = DB::table('core_assessment_question_options')->where('customer_id', $customerId)
                ->whereIn('question_id', $chunk)->where('locale', $locale)->orderBy('sort_order')->get()->groupBy('question_id');
            $context = DB::table(AssessmentQuestionService::TABLE.' as q')
                ->leftJoin('core_assessment_question_contents as c', fn ($join) => $join->on('c.question_id', '=', 'q.id')
                    ->on('c.customer_id', '=', 'q.customer_id')->where('c.locale', '=', $locale))
                ->where('q.customer_id', $customerId)->whereIn('q.id', $chunk)
                ->get(['q.id', 'q.question_type', 'q.scoring_method', 'q.numeric_tolerance', 'c.prompt', 'c.content_format']);
            foreach ($context as $question) {
                if (QuestionTypes::get($question->question_type)->answerProblem(QuestionType::optionArrays($options->get($question->id, collect())), [
                    'prompt' => $question->prompt, 'content_format' => $question->content_format ?? AssessmentMarkup::PLAIN,
                    'scoring_method' => $question->scoring_method, 'numeric_tolerance' => $question->numeric_tolerance,
                ]) !== null) {
                    $problems[(int) $question->id] = true;
                }
            }
        }

        return $problems;
    }

    /**
     * The pool of a quiz that draws (ADR-0039 D3): for each line, the questions it may draw now, less those with an
     * answer that breaks its rules or a file not ready (D3.2); at most MAX_POOL in all, each line keeping a random
     * share and never fewer than it draws (D3.3). With `$check`, a line short of questions refuses the publish (D3.4).
     *
     * @return Collection<int, object> items as AssessmentQuizDraftService::items() gives them, with `draw_line`
     */
    private function drawItems(int $customerId, User $user, array $rules, int $sectionId, string $locale, bool $check): Collection
    {
        if ($check && $rules === []) {
            throw ValidationException::withMessages(['publish' => __('lf.LF_assessment_draw_error_empty')]);
        }
        $lineIds = $this->draws->lineIds($customerId, $user, $rules);
        $all = array_merge([], ...array_values($lineIds));
        $bad = $this->answerProblems($customerId, $all, $locale) + $this->mediaNotReady($customerId, $all);
        $lineIds = array_map(fn (array $ids) => array_values(array_filter($ids, fn (int $id) => ! isset($bad[$id]))), $lineIds);

        $errors = [];
        $names = $check ? $this->draws->categoryNames($customerId) : [];
        foreach ($rules as $i => $line) {
            $found = count($lineIds[$i + 1] ?? []);
            if ($check && $found < $line['count']) {
                $errors[] = __('lf.LF_assessment_draw_error_short', ['line' => $i + 1, 'rule' => AssessmentDrawRules::label($line, $names),
                    'wanted' => $line['count'], 'found' => $found]);
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages(['publish' => $errors]);
        }

        $size = array_sum(array_map('count', $lineIds));
        if ($size > AssessmentDrawRules::MAX_POOL) {
            foreach ($lineIds as $line => $ids) {
                $keep = max($rules[$line - 1]['count'], (int) floor(AssessmentDrawRules::MAX_POOL * count($ids) / $size));
                $lineIds[$line] = collect($ids)->shuffle()->take($keep)->sort()->values()->all();
            }
        }

        $types = DB::table(AssessmentQuestionService::TABLE)->where('customer_id', $customerId)->whereIn('id', array_merge([], ...array_values($lineIds)) ?: [0])
            ->pluck('question_type', 'id');

        return collect($lineIds)->flatMap(fn (array $ids, int $line) => array_map(fn (int $id) => (object) [
            'question_id' => $id,
            'quiz_section_id' => $sectionId,
            'points' => $rules[$line - 1]['points'],
            'passage_id' => null,
            'passage_title' => null,
            'question_type' => $types[$id] ?? null,
            'draw_line' => $line,
        ], $ids))->values();
    }

    /**
     * Questions showing a file that is not ready (their prompt media or a choice image).
     *
     * @param  list<int>  $questionIds
     * @return array<int, true>
     */
    private function mediaNotReady(int $customerId, array $questionIds): array
    {
        $notReady = [];
        foreach (array_chunk($questionIds, 1000) as $chunk) {
            $files = DB::table(AssessmentPromptMediaService::TABLE)->where('customer_id', $customerId)->whereIn('question_id', $chunk)
                ->get(['question_id', 'media_file_id'])
                ->concat(DB::table('core_assessment_question_options')->where('customer_id', $customerId)->whereIn('question_id', $chunk)
                    ->whereNotNull('media_file_id')->get(['question_id', 'media_file_id']));
            if ($files->isEmpty()) {
                continue;
            }
            $ready = DB::table('media_files')->where('customer_id', $customerId)->whereIn('id', $files->pluck('media_file_id')->unique())
                ->where('status', 'ready')->pluck('id')->map(fn ($id) => (int) $id)->flip();
            foreach ($files as $file) {
                if (! $ready->has((int) $file->media_file_id)) {
                    $notReady[(int) $file->question_id] = true;
                }
            }
        }

        return $notReady;
    }

    /**
     * Every image and audio the version would show must be ready: the take page links only ready files, so one still being
     * checked, failed or deleted would leave a question without its picture or listening.
     */
    private function assertMediaReady(int $customerId, Collection $items, Collection $media): void
    {
        $ready = DB::table('media_files')->where('customer_id', $customerId)->whereIn('id', $media->pluck('media_file_id')->unique())
            ->where('status', 'ready')->pluck('id')->map(fn ($id) => (int) $id);
        $missing = $media->reject(fn (object $row) => $ready->contains((int) $row->media_file_id));
        if ($missing->isEmpty()) {
            return;
        }

        $errors = [];
        foreach ($items->values() as $position => $item) {
            if ($missing->contains(fn (object $row) => (int) $row->question_id === (int) $item->question_id)) {
                $errors[] = __('lf.LF_assessment_quiz_publish_error_media_question', [
                    'question' => __('lf.LF_assessment_quiz_question_number', ['number' => $position + 1]),
                ]);
            }
            if ($item->passage_id !== null && $missing->contains(fn (object $row) => (int) $row->passage_id === (int) $item->passage_id)) {
                $errors[] = __('lf.LF_assessment_quiz_publish_error_media_passage', ['passage' => $item->passage_title]);
            }
        }

        throw ValidationException::withMessages(['publish' => array_values(array_unique($errors))]);
    }

    /** @return list<array{media_file_id: int, media_role: string, sort_order: int}> sort_order: image n of the text (D7.11) */
    private function mediaRefs(Collection $rows): array
    {
        return $rows->map(fn (object $row) => ['media_file_id' => (int) $row->media_file_id, 'media_role' => $row->media_role,
            'sort_order' => (int) $row->sort_order])->values()->all();
    }

    /**
     * Xếp loại (ADR-0036 Amendment 1.22, D9.8.6): the last row of the scale must be within the version's points, or its
     * label could never be reached.
     */
    private function assertGradeScale(object $quiz, float $total): void
    {
        $top = GradeScale::top($quiz->grade_scale ?? null);
        if ($top !== null && $top > $total + 0.000001) {
            $rows = GradeScale::decode($quiz->grade_scale);
            throw ValidationException::withMessages(['publish' => __('lf.LF_assessment_grade_scale_publish_error', [
                'label' => end($rows)['label'], 'from' => CompositeScoring::show($top), 'max' => CompositeScoring::show($total)])]);
        }
    }
}
