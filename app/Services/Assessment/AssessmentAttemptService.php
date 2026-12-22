<?php

namespace App\Services\Assessment;

use App\Services\Assessment\QuestionTypes\QuestionTypes;
use App\Services\Assessment\QuestionTypes\Scoring;
use App\Services\CourseProgressRecorder;
use App\Services\MediaService;
use DateTimeInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Attempts of the Kiểm tra module (ADR-0025 D8, D10): starting from a registration or, for a Quiz Activity of a course,
 * from the Enrollment (ADR-0032 D2), saving answers, submitting with
 * server-side automatic grading, and the score totals that manual grading recalculates. Everything is graded from the
 * frozen version snapshot, never from the editable bank.
 *
 * The learner pages (built later) call start / saveAnswer / submit; the results pages call recalculate.
 */
final class AssessmentAttemptService
{
    public const TABLE = 'core_assessment_attempts';

    public const ANSWERS_TABLE = 'core_assessment_answers';

    public const GRADINGS_TABLE = 'core_assessment_gradings';

    public const FILES_TABLE = 'core_assessment_answer_files';

    public const PLAYS_TABLE = 'core_assessment_attempt_media_plays';

    /** Files per essay answer when the question allows them (ADR-0027 D5). */
    public const MAX_ATTACHMENTS = 3;

    public function __construct(private readonly AssessmentAssignmentService $assignments) {}

    /**
     * Starts (or resumes) a course attempt on a Quiz Activity (ADR-0032 D2), on the quiz version frozen when the course
     * was published. Locks the Enrollment so attempts are counted once. The caller has already checked that the learner
     * may learn the Activity now (VersionActivityAccessService / VersionLessonAccessService).
     */
    public function startForActivity(int $customerId, int $studentId, int $enrollmentId, int $versionActivityId): object
    {
        $attempt = DB::transaction(function () use ($customerId, $studentId, $enrollmentId, $versionActivityId): object {
            $enrollment = DB::table('core_course_enrollments')->where('customer_id', $customerId)
                ->where('student_id', $studentId)->where('id', $enrollmentId)->lockForUpdate()->first();
            abort_if(! $enrollment, 404);
            $activity = DB::table('core_course_template_version_activities')->where('customer_id', $customerId)
                ->where('template_version_id', $enrollment->version_id)->where('id', $versionActivityId)
                ->where('activity_type', 'quiz')->first();
            abort_if(! $activity || ! $activity->assessment_quiz_version_id_snapshot, 404);
            if ($enrollment->status === 'cancelled') {
                throw ValidationException::withMessages(['attempt' => __('lf.LF_assessment_attempt_error_registration')]);
            }

            $open = DB::table(self::TABLE)->where('customer_id', $customerId)->where('enrollment_id', $enrollmentId)
                ->where('version_activity_id', $versionActivityId)->where('status', 'in_progress')->first();
            if ($open) {
                return $open;
            }

            $version = DB::table(AssessmentQuizService::VERSIONS_TABLE)->where('customer_id', $customerId)
                ->where('id', $activity->assessment_quiz_version_id_snapshot)->where('quiz_id', $activity->assessment_quiz_id_snapshot)->first();
            if (! $version) {
                throw ValidationException::withMessages(['attempt' => __('lf.LF_assessment_attempt_error_quiz')]);
            }
            $used = DB::table(self::TABLE)->where('customer_id', $customerId)->where('enrollment_id', $enrollmentId)
                ->where('version_activity_id', $versionActivityId)->count();
            if (! AssessmentQuizService::attemptsLeft($version->max_attempts, $used)) {
                throw ValidationException::withMessages(['attempt' => __('lf.LF_assessment_attempt_error_no_attempts')]);
            }

            $now = now();
            $id = DB::table(self::TABLE)->insertGetId([
                'customer_id' => $customerId,
                'quiz_id' => $version->quiz_id,
                'quiz_version_id' => $version->id,
                'enrollment_id' => $enrollmentId,
                'product_id' => $enrollment->product_id,
                'template_version_id' => $enrollment->version_id,
                'version_activity_id' => $versionActivityId,
                'user_id' => $enrollment->student_id,
                'attempt_no' => $used + 1,
                'status' => 'in_progress',
                'grading_status' => 'not_required',
                'started_at' => $now,
                'deadline_at' => $version->duration_minutes ? $now->copy()->addMinutes((int) $version->duration_minutes) : null,
                'max_score' => $version->total_points,
                'paper_order' => $this->drawPaperOrder($customerId, $version, (int) $enrollment->student_id),
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return DB::table(self::TABLE)->find($id);
        });
        $this->courseProgress($attempt);

        return $attempt;
    }

    /**
     * Starts (or resumes) an attempt on the quiz's current version, or for a registration of a Lượt giao on the version
     * frozen by it (ADR-0036 D4.4), within its times. Locks the registration so attempts are counted once.
     */
    public function start(int $customerId, int $registrationId): object
    {
        return DB::transaction(function () use ($customerId, $registrationId): object {
            $registration = DB::table(AssessmentRegistrationService::TABLE)
                ->where('customer_id', $customerId)->where('id', $registrationId)->lockForUpdate()->first();
            abort_if(! $registration, 404);
            if ($registration->status !== 'active') {
                throw ValidationException::withMessages(['attempt' => __('lf.LF_assessment_attempt_error_registration')]);
            }

            $open = DB::table(self::TABLE)->where('customer_id', $customerId)
                ->where('quiz_registration_id', $registrationId)->where('status', 'in_progress')->first();
            if ($open) {
                return $open;
            }

            $quiz = DB::table(AssessmentQuizService::TABLE)->where('customer_id', $customerId)->where('id', $registration->quiz_id)->first();
            $assignment = $registration->assignment_id
                ? DB::table(AssessmentAssignmentService::TABLE)->where('customer_id', $customerId)->where('id', $registration->assignment_id)->first()
                : null;
            $versionId = $assignment ? $assignment->quiz_version_id : $quiz?->current_version_id;
            $version = $versionId
                ? DB::table(AssessmentQuizService::VERSIONS_TABLE)->where('customer_id', $customerId)->where('id', $versionId)->first()
                : null;
            if (! $version || $quiz->status === 'archived') {
                throw ValidationException::withMessages(['attempt' => __('lf.LF_assessment_attempt_error_quiz')]);
            }
            if ($assignment && ($issue = $this->assignments->startIssue($customerId, $assignment, $version->assessment_type, (int) $registration->student_id, $registration->personal_due_at))) {
                throw ValidationException::withMessages(['attempt' => __('lf.LF_assessment_assignment_issue_'.$issue['reason'], [
                    'time' => $issue['at']?->format('d/m/Y H:i'),
                ])]);
            }
            if (! AssessmentQuizService::attemptsLeft($version->max_attempts, (int) $registration->attempts_used, (int) $registration->extra_attempts)) {
                throw ValidationException::withMessages(['attempt' => __('lf.LF_assessment_attempt_error_no_attempts')]);
            }

            $now = now();
            $id = DB::table(self::TABLE)->insertGetId([
                'customer_id' => $customerId,
                'quiz_id' => $quiz->id,
                'quiz_version_id' => $version->id,
                'quiz_registration_id' => $registrationId,
                'user_id' => $registration->student_id,
                'attempt_no' => (int) $registration->attempts_used + 1,
                'status' => 'in_progress',
                'grading_status' => 'not_required',
                'started_at' => $now,
                'deadline_at' => $assignment
                    ? $this->assignments->deadline($assignment, $version, $now, $registration->personal_due_at)
                    : ($version->duration_minutes ? $now->copy()->addMinutes((int) $version->duration_minutes) : null),
                'max_score' => $version->total_points,
                'paper_order' => $this->drawPaperOrder($customerId, $version, (int) $registration->student_id),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            DB::table(AssessmentRegistrationService::TABLE)->where('id', $registrationId)
                ->update(['attempts_used' => (int) $registration->attempts_used + 1, 'updated_at' => $now]);

            return DB::table(self::TABLE)->find($id);
        });
    }

    /**
     * Saves (upserts) one answer while the attempt is open. Option keys that are not in the snapshot are dropped.
     * Returns the fingerprint of the answer as stored (self::fingerprint()).
     *
     * `$unlessUnchangedFrom` is the fingerprint of the saved answer as the posting page last knew it. When the answer
     * equals it, the page did not change the question, so nothing is written: a tab left open on an older state must
     * not put back answers changed since in another tab or on another device.
     *
     * @param  array{option_keys?: list<int>, text?: string|null, response?: array<mixed>|null}  $answer
     */
    public function saveAnswer(int $customerId, int $attemptId, int $versionQuestionId, array $answer, ?string $unlessUnchangedFrom = null): string
    {
        return DB::transaction(function () use ($customerId, $attemptId, $versionQuestionId, $answer, $unlessUnchangedFrom): string {
            $attempt = $this->lockOpen($customerId, $attemptId);
            $question = DB::table(AssessmentQuizPublishService::VERSION_QUESTIONS_TABLE)
                ->where('customer_id', $customerId)->where('quiz_version_id', $attempt->quiz_version_id)->where('id', $versionQuestionId)->first();
            abort_if(! $question || ! self::onPaper($attempt, $question), 404);

            $type = QuestionTypes::get($question->question_type);
            $values = ['answer_type' => $type->answerType($question), 'answered_at' => now(), 'updated_at' => now()]
                + $type->answerValues($question, $answer);

            $fingerprint = self::fingerprint($question, (object) $values);
            if ($unlessUnchangedFrom !== null && hash_equals($unlessUnchangedFrom, $fingerprint)) {
                return $fingerprint;
            }
            // A question checked in practice is locked (ADR-0036 D10.5): its answer is kept as it was checked.
            $stored = $this->storedAnswer($customerId, $attemptId, $versionQuestionId);
            if ($stored?->checked_at !== null) {
                return self::fingerprint($question, $stored);
            }
            $this->upsertAnswer($customerId, $attempt, $question, $values);

            return $fingerprint;
        });
    }

    /**
     * "Kiểm tra" of a practice attempt (ADR-0036 D10.5): saves the answer the page holds, grades it at once as submit()
     * would and locks it. Only a practice version, only a question graded by the system or a Tự luận, only once and only
     * with an answer. A Tự luận is not graded here: it is locked and left Chờ chấm, its đáp án mẫu shown (Amendment 1.26).
     * Returns the answer row as stored.
     *
     * @param  array{option_keys?: list<int>, text?: string|null, response?: array<mixed>|null}  $answer
     */
    public function check(int $customerId, int $attemptId, int $versionQuestionId, array $answer): object
    {
        return DB::transaction(function () use ($customerId, $attemptId, $versionQuestionId, $answer): object {
            $attempt = $this->lockOpen($customerId, $attemptId);
            $mode = DB::table(AssessmentQuizService::VERSIONS_TABLE)->where('customer_id', $customerId)
                ->where('id', $attempt->quiz_version_id)->value('assessment_type');
            $question = DB::table(AssessmentQuizPublishService::VERSION_QUESTIONS_TABLE)
                ->where('customer_id', $customerId)->where('quiz_version_id', $attempt->quiz_version_id)->where('id', $versionQuestionId)->first();
            abort_if(! $question || $mode !== 'practice' || ! self::checkable($question) || ! self::onPaper($attempt, $question), 404);
            $question = $this->paperQuestions($customerId, $attempt)->firstWhere('id', (int) $question->id);
            if ($this->storedAnswer($customerId, $attemptId, $versionQuestionId)?->checked_at !== null) {
                throw ValidationException::withMessages(['question' => __('lf.LF_assessment_learner_check_error_checked')]);
            }

            $type = QuestionTypes::get($question->question_type);
            $values = ['answer_type' => $type->answerType($question), 'answered_at' => now(), 'updated_at' => now()]
                + $type->answerValues($question, $answer);
            $stored = $this->storedAnswer($customerId, $attemptId, $versionQuestionId);
            $hasFile = fn () => $stored !== null && DB::table(self::FILES_TABLE)->where('customer_id', $customerId)->where('answer_id', $stored->id)->exists();
            if (! $type->answered((object) ($values + ['answer_text' => null, 'selected_option_keys' => null, 'response_data' => null]), $hasFile)) {
                throw ValidationException::withMessages(['question' => __('lf.LF_assessment_learner_check_error_blank')]);
            }
            $this->upsertAnswer($customerId, $attempt, $question, $values);
            // A Tự luận waits for its teacher as on submit; the others are graded now.
            $graded = (bool) $question->requires_manual_grading
                ? ['grading_status' => 'pending', 'score' => null, 'is_correct' => null, 'updated_at' => now()]
                : $this->autoGrade($question, $this->storedAnswer($customerId, $attemptId, $versionQuestionId), now());
            $this->upsertAnswer($customerId, $attempt, $question, $graded + ['checked_at' => now()]);

            return $this->storedAnswer($customerId, $attemptId, $versionQuestionId);
        });
    }

    /**
     * One more play of an audio of the paper (ADR-0036 D10.1): counted per file and attempt under a row lock, so two tabs
     * get no more than the limit between them. Only the audio prompts of the version count; without a limit nothing is
     * written. Returns the plays left after this one, or null when there is no limit.
     */
    public function play(int $customerId, int $attemptId, int $mediaFileId): ?int
    {
        return DB::transaction(function () use ($customerId, $attemptId, $mediaFileId): ?int {
            $attempt = $this->lockOpen($customerId, $attemptId);
            $version = DB::table(AssessmentQuizService::VERSIONS_TABLE)->where('customer_id', $customerId)->where('id', $attempt->quiz_version_id)->first();
            abort_unless(in_array($mediaFileId, $this->audioIds($customerId, $version, $attempt), true), 404);
            if ($version->listen_limit === null) {
                return null;
            }

            $limit = (int) $version->listen_limit;
            $match = ['customer_id' => $customerId, 'attempt_id' => $attemptId, 'media_file_id' => $mediaFileId];
            $played = (int) DB::table(self::PLAYS_TABLE)->where($match)->lockForUpdate()->value('play_count');
            if ($played >= $limit) {
                throw ValidationException::withMessages(['media' => __('lf.LF_assessment_learner_listen_none')]);
            }
            $now = now();
            if ($played === 0) {
                DB::table(self::PLAYS_TABLE)->insert($match + ['play_count' => 1, 'last_played_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
            } else {
                DB::table(self::PLAYS_TABLE)->where($match)->update(['play_count' => $played + 1, 'last_played_at' => $now, 'updated_at' => $now]);
            }

            return $limit - $played - 1;
        });
    }

    /** @return array<int, int> media id => plays left, for every audio prompt of the attempt's paper */
    public function listensLeft(int $customerId, int $attemptId, int $limit): array
    {
        $attempt = DB::table(self::TABLE)->where('customer_id', $customerId)->where('id', $attemptId)->first();
        $version = DB::table(AssessmentQuizService::VERSIONS_TABLE)->where('customer_id', $customerId)->where('id', $attempt->quiz_version_id)->first();
        $played = DB::table(self::PLAYS_TABLE)->where('customer_id', $customerId)->where('attempt_id', $attemptId)->pluck('play_count', 'media_file_id');

        return collect($this->audioIds($customerId, $version, $attempt))
            ->mapWithKeys(fn (int $id) => [$id => max(0, $limit - (int) ($played[$id] ?? 0))])->all();
    }

    /**
     * @return list<int> the audio prompts of the attempt's paper: its questions' and their passages' (video and images do
     *     not count); a drawn set or a set of câu tương đương (ADR-0042 D6.1) only its own
     */
    private function audioIds(int $customerId, object $version, object $attempt): array
    {
        $audio = fn (array $media) => collect($media)->where('media_role', 'prompt_audio')->pluck('media_file_id');
        $questions = $this->paperQuestions($customerId, $attempt);
        $passages = collect(json_decode((string) $version->passages_snapshot, true) ?: [])
            ->only($questions->pluck('passage_id')->filter()->map(fn ($id) => (string) $id)->unique()->all());

        return $questions
            ->flatMap(fn (object $question) => $audio(json_decode((string) $question->question_snapshot, true)['media'] ?? []))
            ->merge($passages->flatMap(fn (array $passage) => $audio($passage['media'] ?? [])))
            ->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    private function storedAnswer(int $customerId, int $attemptId, int $versionQuestionId): ?object
    {
        return DB::table(self::ANSWERS_TABLE)->where('customer_id', $customerId)->where('attempt_id', $attemptId)
            ->where('quiz_version_question_id', $versionQuestionId)->first();
    }

    /**
     * The grade of an answer of a question graded by the system: its share of the points (ADR-0036 D9), right only when
     * every part is, and the chosen options as they were.
     *
     * @return array<string, mixed>
     */
    private function autoGrade(object $question, ?object $answer, mixed $now): array
    {
        $type = QuestionTypes::get($question->question_type);
        $ratio = $this->ratio($question, $answer);
        $values = ['updated_at' => $now, 'grading_status' => 'not_required', 'is_correct' => $ratio >= 1.0, 'score' => Scoring::score($ratio, $question->points)];
        if ($answer && $type->answersWithOptions($question)) {
            $chosen = collect(json_decode((string) $answer->selected_option_keys, true) ?: []);
            $values['selected_options_snapshot'] = json_encode(collect(json_decode((string) $question->options_snapshot, true) ?: [])
                ->filter(fn (array $option) => $chosen->contains($option['key']))->values()->all(), JSON_UNESCAPED_UNICODE);
        }

        return $values;
    }

    /**
     * A short fingerprint of an answer's content (the chosen options, the text or the response), the same for an answer as stored
     * and as saveAnswer() would store it. The take page carries it to tell what it changed (saveAnswer()).
     */
    public static function fingerprint(object $versionQuestion, ?object $answer): string
    {
        return substr(hash('sha256', QuestionTypes::get($versionQuestion->question_type)->answerContent($answer, $versionQuestion)), 0, 16);
    }

    /**
     * Throws when the attempt can no longer take answers (ended, or past its deadline and grace). Lets callers refuse
     * before doing slow work such as storing an upload.
     */
    public function assertOpen(int $customerId, int $attemptId): void
    {
        DB::transaction(fn () => $this->lockOpen($customerId, $attemptId));
    }

    /**
     * Thời gian chuẩn bị (ADR-0036 Amendment 1.3, D10.9): the student pressed "Bắt đầu" on a speaking question with time
     * to prepare. The first press is kept (server time), so a reload does not prepare again. Returns the seconds left.
     */
    public function startPreparing(int $customerId, int $attemptId, int $versionQuestionId): int
    {
        return DB::transaction(function () use ($customerId, $attemptId, $versionQuestionId): int {
            $attempt = $this->lockOpen($customerId, $attemptId);
            $question = DB::table(AssessmentQuizPublishService::VERSION_QUESTIONS_TABLE)
                ->where('customer_id', $customerId)->where('quiz_version_id', $attempt->quiz_version_id)->where('id', $versionQuestionId)->first();
            $seconds = $question && self::onPaper($attempt, $question) ? self::prepareSeconds($question) : null;
            abort_if($seconds === null, 404);

            $answer = $this->storedAnswer($customerId, $attemptId, $versionQuestionId);
            $started = $answer?->prepare_started_at;
            if ($started === null) {
                $started = now();
                $this->upsertAnswer($customerId, $attempt, $question, ['answer_type' => 'audio', 'prepare_started_at' => $started, 'updated_at' => $started]);
            }

            return self::prepareLeft($seconds, $started);
        });
    }

    /** The seconds a frozen speaking question gives to prepare (D10.9), or null. */
    public static function prepareSeconds(object $versionQuestion): ?int
    {
        if ($versionQuestion->question_type !== 'speaking') {
            return null;
        }
        $seconds = (json_decode((string) $versionQuestion->question_snapshot, true) ?: [])['prepare_seconds'] ?? null;

        return $seconds === null ? null : (int) $seconds;
    }

    /** What is left of the time to prepare that began at `$startedAt`, by the server clock; never below 0. */
    public static function prepareLeft(int $seconds, mixed $startedAt): int
    {
        $began = $startedAt instanceof DateTimeInterface ? $startedAt->getTimestamp() : strtotime((string) $startedAt);

        return max(0, $seconds - max(0, now()->getTimestamp() - $began));
    }

    private function recordsOnce(int $customerId, object $attempt): bool
    {
        return (bool) DB::table(AssessmentQuizService::VERSIONS_TABLE)->where('customer_id', $customerId)
            ->where('id', $attempt->quiz_version_id)->value('record_once');
    }

    /**
     * Links an uploaded speaking recording to the answer of a speaking question, replacing an earlier one. Returns the
     * media id it replaced (its usage already detached), so the caller can delete the file if nothing else uses it.
     */
    public function saveRecording(int $customerId, int $attemptId, int $versionQuestionId, int $mediaFileId, MediaService $media): ?int
    {
        return DB::transaction(function () use ($customerId, $attemptId, $versionQuestionId, $mediaFileId, $media): ?int {
            $attempt = $this->lockOpen($customerId, $attemptId);
            $question = DB::table(AssessmentQuizPublishService::VERSION_QUESTIONS_TABLE)
                ->where('customer_id', $customerId)->where('quiz_version_id', $attempt->quiz_version_id)->where('id', $versionQuestionId)->first();
            abort_if(! $question || $question->question_type !== 'speaking' || ! self::onPaper($attempt, $question), 404);

            $answerId = (int) DB::table(self::ANSWERS_TABLE)->where('customer_id', $customerId)
                ->where('attempt_id', $attemptId)->where('quiz_version_question_id', $versionQuestionId)->value('id');
            $old = $answerId === 0 ? null : DB::table(self::FILES_TABLE)->where('customer_id', $customerId)->where('answer_id', $answerId)
                ->where('file_role', 'speaking_recording')->first();
            if ($old && (int) $old->media_file_id === $mediaFileId) {
                return null;
            }
            // Chỉ ghi âm một lần (ADR-0036 Amendment 1.3, D10.8): the first saved recording is the answer. Under the
            // attempt lock, so two tabs cannot save two.
            if ($old && $this->recordsOnce($customerId, $attempt)) {
                throw ValidationException::withMessages(['recording' => __('lf.LF_assessment_learner_record_once_taken')]);
            }

            $this->upsertAnswer($customerId, $attempt, $question, ['answer_type' => 'audio', 'answered_at' => now(), 'updated_at' => now()]);
            $answerId = (int) DB::table(self::ANSWERS_TABLE)->where('customer_id', $customerId)
                ->where('attempt_id', $attemptId)->where('quiz_version_question_id', $versionQuestionId)->value('id');

            if ($old) {
                DB::table(self::FILES_TABLE)->where('id', $old->id)->delete();
                $media->detachUsage((int) $old->media_file_id, 'assessment_answer', $answerId, 'recording');
            }

            DB::table(self::FILES_TABLE)->insert([
                'customer_id' => $customerId,
                'answer_id' => $answerId,
                'media_file_id' => $mediaFileId,
                'file_role' => 'speaking_recording',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $media->attachUsage($mediaFileId, 'assessment_answer', $answerId, 'recording');

            return $old ? (int) $old->media_file_id : null;
        });
    }

    /**
     * Adds an uploaded file to the answer of an essay question that allows files (ADR-0027 D5), at most
     * MAX_ATTACHMENTS per answer. The same file twice is kept once. Throws on the `file` field when the answer is full.
     */
    public function saveAttachment(int $customerId, int $attemptId, int $versionQuestionId, int $mediaFileId, MediaService $media): void
    {
        DB::transaction(function () use ($customerId, $attemptId, $versionQuestionId, $mediaFileId, $media): void {
            $attempt = $this->lockOpen($customerId, $attemptId);
            $question = $this->fileQuestion($customerId, $attempt, $versionQuestionId);
            $answerId = $this->answerId($customerId, $attempt, $question);
            $files = DB::table(self::FILES_TABLE)->where('customer_id', $customerId)->where('answer_id', $answerId)
                ->where('file_role', 'essay_attachment')->pluck('media_file_id')->map(fn ($id) => (int) $id);

            if ($files->contains($mediaFileId)) {
                return;
            }
            if ($files->count() >= self::MAX_ATTACHMENTS) {
                throw ValidationException::withMessages(['file' => __('lf.LF_assessment_learner_files_full', ['max' => self::MAX_ATTACHMENTS])]);
            }

            DB::table(self::FILES_TABLE)->insert([
                'customer_id' => $customerId,
                'answer_id' => $answerId,
                'media_file_id' => $mediaFileId,
                'file_role' => 'essay_attachment',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $media->attachUsage($mediaFileId, 'assessment_answer', $answerId, 'attachment');
        });
    }

    /** Removes one file from an essay answer while the attempt is open. Returns false when it was not there. */
    public function removeAttachment(int $customerId, int $attemptId, int $versionQuestionId, int $mediaFileId, MediaService $media): bool
    {
        return DB::transaction(function () use ($customerId, $attemptId, $versionQuestionId, $mediaFileId, $media): bool {
            $attempt = $this->lockOpen($customerId, $attemptId);
            $question = $this->fileQuestion($customerId, $attempt, $versionQuestionId);
            $answerId = (int) DB::table(self::ANSWERS_TABLE)->where('customer_id', $customerId)
                ->where('attempt_id', $attemptId)->where('quiz_version_question_id', $question->id)->value('id');
            $deleted = $answerId > 0 && DB::table(self::FILES_TABLE)->where('customer_id', $customerId)->where('answer_id', $answerId)
                ->where('file_role', 'essay_attachment')->where('media_file_id', $mediaFileId)->delete() > 0;

            if ($deleted) {
                $media->detachUsage($mediaFileId, 'assessment_answer', $answerId, 'attachment');
                DB::table(self::ANSWERS_TABLE)->where('id', $answerId)->update(['updated_at' => now()]);
            }

            return $deleted;
        });
    }

    /**
     * The files of essay answers, oldest first, keyed by answer id.
     *
     * @param  iterable<int>  $answerIds
     * @return Collection<int, Collection<int, object>> each: media_file_id, display_name, original_name, mime_type, extension, status
     */
    public function attachments(int $customerId, iterable $answerIds): Collection
    {
        return DB::table(self::FILES_TABLE.' as f')->join('media_files as m', 'm.id', '=', 'f.media_file_id')
            ->where('f.customer_id', $customerId)->whereIn('f.answer_id', collect($answerIds)->all())
            ->where('f.file_role', 'essay_attachment')->where('m.status', '!=', 'deleted')
            ->orderBy('f.id')
            ->get(['f.answer_id', 'f.media_file_id', 'm.display_name', 'm.original_name', 'm.mime_type', 'm.extension', 'm.status'])
            ->groupBy('answer_id');
    }

    /** How a page shows an essay file: `image` inline (JPG / PNG / WEBP), else `pdf`, `docx` or `file` (HEIC) as a link. */
    public static function attachmentKind(object $file): string
    {
        return match (true) {
            in_array($file->mime_type, ['image/jpeg', 'image/png', 'image/webp'], true) => 'image',
            $file->mime_type === 'application/pdf' => 'pdf',
            $file->extension === 'docx' => 'docx',
            default => 'file',
        };
    }

    /** A question of this attempt's version that takes files, or 404. */
    private function fileQuestion(int $customerId, object $attempt, int $versionQuestionId): object
    {
        $question = DB::table(AssessmentQuizPublishService::VERSION_QUESTIONS_TABLE)
            ->where('customer_id', $customerId)->where('quiz_version_id', $attempt->quiz_version_id)->where('id', $versionQuestionId)->first();
        abort_if(! $question || ! self::allowsFiles($question) || ! self::onPaper($attempt, $question), 404);
        // A Tự luận checked in practice is locked with its files (ADR-0036 Amendment 1.26).
        if ($this->storedAnswer($customerId, (int) $attempt->id, (int) $question->id)?->checked_at !== null) {
            throw ValidationException::withMessages(['file' => __('lf.LF_assessment_learner_check_error_checked')]);
        }

        return $question;
    }

    /**
     * Has a Kiểm tra in practice (ADR-0036 D10.5): every question graded by the system, and Tự luận (Amendment 1.26,
     * kept Chờ chấm as `chk_asm_ans_checked` allows a checked answer typed in words). Nói has none.
     */
    public static function checkable(object $versionQuestion): bool
    {
        return ! $versionQuestion->requires_manual_grading || $versionQuestion->question_type === 'essay';
    }

    /** Cho nộp tệp, as frozen in the version (a snapshot without the key means no). */
    public static function allowsFiles(object $versionQuestion): bool
    {
        return QuestionTypes::get($versionQuestion->question_type)->allowsFileAnswer()
            && (bool) (json_decode((string) $versionQuestion->question_snapshot, true)['allow_file_answer'] ?? false);
    }

    /** The answer row of the question, created when missing (the text may come later). */
    private function answerId(int $customerId, object $attempt, object $question): int
    {
        $match = ['customer_id' => $customerId, 'attempt_id' => $attempt->id, 'quiz_version_question_id' => $question->id];
        if (! DB::table(self::ANSWERS_TABLE)->where($match)->exists()) {
            $this->upsertAnswer($customerId, $attempt, $question, ['answer_type' => 'text', 'answered_at' => now(), 'updated_at' => now()]);
        } else {
            DB::table(self::ANSWERS_TABLE)->where($match)->update(['answered_at' => now(), 'updated_at' => now()]);
        }

        return (int) DB::table(self::ANSWERS_TABLE)->where($match)->value('id');
    }

    /**
     * Ends the attempt: every question gets an answer row, objective ones are graded, totals computed. A blank essay /
     * speaking answer is graded 0 by the system (ADR-0025 D11) so it never waits in Chờ chấm; graders may still regrade it.
     * An essay with files but no text is not blank (ADR-0027 D5).
     */
    public function submit(int $customerId, int $attemptId, string $reason = 'student'): object
    {
        return DB::transaction(function () use ($customerId, $attemptId, $reason): object {
            $attempt = $this->lockOpen($customerId, $attemptId, false);
            // A time-out is decided before the row is locked: Cộng giờ (ADR-0036 D4.16.1) may have moved the deadline since,
            // and then the attempt goes on.
            if ($reason === 'timeout' && $attempt->deadline_at !== null && now()->getTimestamp() < strtotime((string) $attempt->deadline_at)) {
                throw ValidationException::withMessages(['attempt' => __('lf.LF_assessment_learner_time_extended')]);
            }
            // A Bài thi tổ hợp ends with its last stage (AssessmentCompositeAttemptService), never as a paper.
            if (DB::table(AssessmentCompositeAttemptService::STAGES_TABLE)->where('customer_id', $customerId)->where('attempt_id', $attemptId)->exists()) {
                throw ValidationException::withMessages(['attempt' => __('lf.LF_assessment_attempt_error_closed')]);
            }
            if ($reason === 'student') {
                $this->assertEnrollmentKept($customerId, $attempt);
                $this->assertRegistrationKept($customerId, $attempt);
            }
            $now = now();
            // As the student saw them (D10.6), so the chosen options are recorded with the labels on their paper.
            $questions = $this->paperQuestions($customerId, $attempt);
            $answers = DB::table(self::ANSWERS_TABLE)->where('customer_id', $customerId)->where('attempt_id', $attemptId)
                ->get()->keyBy('quiz_version_question_id');

            // An answer counts as given with its file: a recording for speaking, an attachment for essay (ADR-0027 D5).
            $withFile = DB::table(self::FILES_TABLE)->where('customer_id', $customerId)
                ->whereIn('answer_id', $answers->pluck('id'))->distinct()->pluck('answer_id')
                ->map(fn ($id) => (int) $id);
            $blank = [];
            $pending = false;

            foreach ($questions as $question) {
                $type = QuestionTypes::get($question->question_type);
                $answer = $answers->get($question->id);
                $manual = (bool) $question->requires_manual_grading;
                $values = ['updated_at' => $now];
                // Checked in practice (ADR-0036 D10.5): graded then, and kept; a checked Tự luận still waits for its teacher.
                if ($answer?->checked_at !== null) {
                    $pending = $pending || $answer->grading_status === 'pending';

                    continue;
                }

                if ($manual) {
                    if (! $type->answered($answer, fn () => $answer && $withFile->contains((int) $answer->id))) {
                        $blank[] = $question->id;
                        $values += ['grading_status' => 'graded', 'score' => 0, 'is_correct' => null];
                    } else {
                        $pending = true;
                        $values += ['grading_status' => 'pending', 'score' => null, 'is_correct' => null];
                    }
                } else {
                    $values = $this->autoGrade($question, $answer, $now);
                }

                $this->upsertAnswer($customerId, $attempt, $question, $values + ['answer_type' => $type->answerType($question)]);
            }

            $this->gradeBlank($customerId, $attemptId, $blank, $now);
            // A time-out ends the attempt at its deadline, however late it is closed (ADR-0025 Amendment 1.3, D10a).
            $submittedAt = $reason === 'timeout' && $attempt->deadline_at !== null
                ? $now->copy()->setTimestamp(min($now->getTimestamp(), strtotime((string) $attempt->deadline_at)))
                : $now;
            DB::table(self::TABLE)->where('customer_id', $customerId)->where('id', $attemptId)->update([
                'status' => $pending ? 'submitted' : 'graded',
                'grading_status' => $pending ? 'pending' : 'not_required',
                'submit_reason' => $reason,
                'submitted_at' => $submittedAt,
                'graded_at' => $pending ? null : $now,
                'time_spent_seconds' => max(0, $submittedAt->getTimestamp() - strtotime((string) $attempt->started_at)),
                'updated_at' => $now,
            ]);
            // A leave still open ends with the attempt (ADR-0036 D10.7.3).
            app(AssessmentAttemptLeaveService::class)->closeOpen($customerId, $attemptId, $submittedAt);
            $this->recalculate($customerId, $attemptId);
            if ($attempt->quiz_registration_id) {
                $this->markExhausted($customerId, (int) $attempt->quiz_registration_id);
            }

            return DB::table(self::TABLE)->find($attemptId);
        });
    }

    /**
     * Ends (time out) every open attempt past its deadline and grace, so an attempt the student left never stays
     * "in progress" (ADR-0025 Amendment 1.3, D10a). Run by assessment:close-overdue; one attempt failing does not stop
     * the rest, and an attempt closed meanwhile by the student is skipped.
     *
     * @return int attempts closed
     */
    public function closeOverdue(?int $customerId = null, int $limit = 500): int
    {
        $cutoff = now()->subSeconds((int) config('assessment.deadline_grace_seconds', 30));
        $closed = 0;

        // A Bài thi tổ hợp and the attempts of its stages move with its stages (AssessmentCompositeAttemptService::closeOverdue).
        DB::table(self::TABLE.' as a')->where('a.status', 'in_progress')->whereNotNull('a.deadline_at')->where('a.deadline_at', '<', $cutoff)
            ->whereNull('a.attempt_stage_id')
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from(AssessmentCompositeAttemptService::STAGES_TABLE.' as cs')
                ->whereColumn('cs.attempt_id', 'a.id')->whereColumn('cs.customer_id', 'a.customer_id'))
            ->when($customerId !== null, fn ($query) => $query->where('a.customer_id', $customerId))
            ->orderBy('a.id')->limit($limit)->get(['a.id', 'a.customer_id'])
            ->each(function (object $attempt) use (&$closed): void {
                $closed += (int) $this->closeQuietly((int) $attempt->customer_id, (int) $attempt->id, 'timeout');
            });

        // Left behind by a cancelled Enrollment (Amendment 2026-11-27): data from before, or a close that failed.
        $this->openOfCancelledEnrollments($customerId)->limit($limit)->get(['a.id', 'a.customer_id'])
            ->each(function (object $attempt): void {
                $this->closeQuietly((int) $attempt->customer_id, (int) $attempt->id, 'enrollment_cancelled');
            });
        // Left behind by a cancelled registration or Lượt giao (ADR-0036 Amendment 1.13, D4.15): a close that failed.
        $this->openOfCancelledRegistrations($customerId)->limit($limit)->get(['a.customer_id', 'a.quiz_registration_id'])
            ->groupBy('customer_id')->each(function ($rows, $tenant): void {
                $this->closeForCancelledRegistrations((int) $tenant, $rows->pluck('quiz_registration_id')->map(fn ($id) => (int) $id)->unique()->values()->all());
            });

        return $closed;
    }

    /**
     * Ends the open attempts of Enrollments just cancelled (core_assessment_attempts Amendment 2026-11-27): they take no
     * answer and cannot be handed in (ADR-0032 D2), so an untimed one would stay "in progress" for ever. Graded from what
     * was saved, like any submission. Call after the cancellation has committed.
     *
     * @param  list<int>  $enrollmentIds
     */
    public function closeForCancelledEnrollments(int $customerId, array $enrollmentIds): void
    {
        if ($enrollmentIds === []) {
            return;
        }
        $this->openOfCancelledEnrollments($customerId)->whereIn('a.enrollment_id', $enrollmentIds)->get(['a.id'])
            ->each(fn (object $attempt) => $this->closeQuietly($customerId, (int) $attempt->id, 'enrollment_cancelled'));
    }

    /**
     * Huỷ ghi danh / huỷ Lượt giao (ADR-0036 Amendment 1.13, D4.15): every attempt still open on these registrations
     * ends now, graded from what was saved, `registration_cancelled`; a Bài thi tổ hợp through its stages, and one only
     * waiting for its chặng Nói hẹn giờ has that stage closed. Attempts already handed in stay as they are. Call after
     * the cancellation has committed (composite, then child, then registration is the lock order); each attempt in a
     * transaction of its own, one failing reported and left to assessment:close-overdue.
     *
     * @param  list<int>  $registrationIds
     */
    public function closeForCancelledRegistrations(int $customerId, array $registrationIds): void
    {
        if ($registrationIds === []) {
            return;
        }
        DB::table(self::TABLE)->where('customer_id', $customerId)->whereIn('quiz_registration_id', $registrationIds)
            ->whereNull('attempt_stage_id')->where('status', 'in_progress')->orderBy('id')->pluck('id')
            ->each(fn ($id) => $this->closeQuietly($customerId, (int) $id, 'registration_cancelled'));
        app(AssessmentCompositeAttemptService::class)->closeInterviewsOfCancelled($customerId, $registrationIds);
    }

    /**
     * Attempts of a cancelled registration (or of a cancelled Lượt giao, whose used-up registrations stay as they were)
     * still open, or a Bài thi tổ hợp of one whose chặng Nói hẹn giờ still waits.
     */
    private function openOfCancelledRegistrations(?int $customerId)
    {
        return DB::table(self::TABLE.' as a')->join(AssessmentRegistrationService::TABLE.' as r', function ($join): void {
            $join->on('r.id', '=', 'a.quiz_registration_id')->on('r.customer_id', '=', 'a.customer_id');
        })
            ->leftJoin(AssessmentAssignmentService::TABLE.' as qa', function ($join): void {
                $join->on('qa.id', '=', 'r.assignment_id')->on('qa.customer_id', '=', 'r.customer_id');
            })
            ->where(fn ($query) => $query->where('r.status', 'cancelled')->orWhere('qa.status', 'cancelled'))->whereNull('a.attempt_stage_id')
            ->where(fn ($query) => $query->where('a.status', 'in_progress')
                ->orWhereExists(fn ($query) => $query->selectRaw('1')->from(AssessmentCompositeAttemptService::STAGES_TABLE.' as rst')
                    ->whereColumn('rst.attempt_id', 'a.id')->whereColumn('rst.customer_id', 'a.customer_id')
                    ->whereNotNull('rst.interview_due_at')->where('rst.status', '<>', 'submitted')))
            ->when($customerId !== null, fn ($query) => $query->where('a.customer_id', $customerId))
            ->orderBy('a.id');
    }

    private function openOfCancelledEnrollments(?int $customerId)
    {
        return DB::table(self::TABLE.' as a')->join('core_course_enrollments as e', function ($join): void {
            $join->on('e.id', '=', 'a.enrollment_id')->on('e.customer_id', '=', 'a.customer_id');
        })
            ->where('e.status', 'cancelled')
            // A Bài thi tổ hợp waiting for its chặng Nói hẹn giờ is still open too (ADR-0038 D5.4).
            ->where(fn ($query) => $query->where('a.status', 'in_progress')
                ->orWhereExists(fn ($query) => $query->selectRaw('1')->from(AssessmentCompositeAttemptService::STAGES_TABLE.' as ist')
                    ->whereColumn('ist.attempt_id', 'a.id')->whereColumn('ist.customer_id', 'a.customer_id')
                    ->whereNotNull('ist.interview_due_at')->where('ist.status', '<>', 'submitted')))
            ->when($customerId !== null, fn ($query) => $query->where('a.customer_id', $customerId))
            ->orderBy('a.id');
    }

    /** One attempt closed; one closed meanwhile is skipped, any other failure is reported and does not stop the rest. */
    private function closeQuietly(int $customerId, int $attemptId, string $reason): bool
    {
        try {
            // A Bài thi tổ hợp ends through its stages (ADR-0032 Amendment 1.3); only a cancelled Enrollment or
            // registration (ADR-0036 Amendment 1.13) closes it here.
            if (in_array($reason, ['enrollment_cancelled', 'registration_cancelled'], true) && DB::table(AssessmentCompositeAttemptService::STAGES_TABLE)
                ->where('customer_id', $customerId)->where('attempt_id', $attemptId)->exists()) {
                return app(AssessmentCompositeAttemptService::class)->closeCancelled($customerId, $attemptId, $reason);
            }
            $this->submit($customerId, $attemptId, $reason);

            return true;
        } catch (ValidationException) {
            // Closed by the student or a page load in the meantime.
        } catch (Throwable $e) {
            report($e);
        }

        return false;
    }

    /** score, score_percentage, passed and grade_label from the current answer scores. Call inside a transaction. */
    public function recalculate(int $customerId, int $attemptId): void
    {
        $attempt = DB::table(self::TABLE)->where('customer_id', $customerId)->where('id', $attemptId)->first();
        $version = DB::table(AssessmentQuizService::VERSIONS_TABLE)->where('id', $attempt->quiz_version_id)->first();
        $score = (float) DB::table(self::ANSWERS_TABLE)->where('customer_id', $customerId)->where('attempt_id', $attemptId)->sum('score');
        $max = (float) $attempt->max_score;
        $percentage = $max > 0 ? round(min(100, $score / $max * 100), 2) : 0.0;

        DB::table(self::TABLE)->where('id', $attemptId)->update([
            'score' => number_format($score, 2, '.', ''),
            'score_percentage' => number_format($percentage, 2, '.', ''),
            'passed' => $attempt->status === 'graded' && $version->pass_score_percentage !== null
                ? $percentage >= (float) $version->pass_score_percentage
                : null,
            // Xếp loại (ADR-0036 Amendment 1.22, D9.8.7): once graded, by the version's scale; a stage's own attempt has
            // none, only its Bài thi tổ hợp.
            'grade_label' => $attempt->status === 'graded' && $attempt->attempt_stage_id === null
                ? GradeScale::label($version->grade_scale ?? null, $score)
                : null,
            'updated_at' => now(),
        ]);
        $this->courseProgress($attempt);
        // An attempt of a stage of a Bài thi tổ hợp counts in its stage and composite (ADR-0036 D5.5), once committed so
        // the composite is locked before its child, as everywhere else.
        if ($attempt->attempt_stage_id) {
            DB::afterCommit(fn () => app(AssessmentCompositeAttemptService::class)
                ->childChanged($customerId, (int) $attempt->attempt_stage_id));
        }
    }

    /**
     * A course attempt moves the learner's Activity Progress (ADR-0032 D3) once its own transaction has committed, so
     * the Course Progress locks are never taken while the attempt row is held.
     */
    public function courseProgress(object $attempt): void
    {
        if (! $attempt->enrollment_id || ! $attempt->version_activity_id) {
            return;
        }
        DB::afterCommit(fn () => app(CourseProgressRecorder::class)
            ->quizChanged((int) $attempt->customer_id, (int) $attempt->enrollment_id, (int) $attempt->version_activity_id));
    }

    /**
     * Snapshot-based automatic grading of one objective answer: the share of its points it earns (ADR-0036 D9), by the
     * key in force (D9.6): a question corrected to "Cho điểm tất cả" gives every answer, blank ones too, all of them.
     */
    public function ratio(object $question, ?object $answer): float
    {
        return AssessmentKeyCorrectionService::fullCredit($question)
            ? 1.0
            : QuestionTypes::get($question->question_type)->ratio($question, $answer);
    }

    /**
     * The score an answer to a system-graded question earns by the key in force, for grading it again after the key
     * was corrected (D9.6.5).
     *
     * @return array{score: float, is_correct: bool}
     */
    public function keyGrade(object $question, ?object $answer): array
    {
        $ratio = $this->ratio($question, $answer);

        return ['score' => Scoring::score($ratio, $question->points), 'is_correct' => $ratio >= 1.0];
    }

    /**
     * The system grading (0, no grader) of blank essay / speaking answers, so their history reads like any other grade.
     *
     * @param  list<int>  $versionQuestionIds
     */
    private function gradeBlank(int $customerId, int $attemptId, array $versionQuestionIds, mixed $now): void
    {
        if ($versionQuestionIds === []) {
            return;
        }

        $answerIds = DB::table(self::ANSWERS_TABLE)->where('customer_id', $customerId)->where('attempt_id', $attemptId)
            ->whereIn('quiz_version_question_id', $versionQuestionIds)->pluck('id');
        DB::table(self::GRADINGS_TABLE)->where('customer_id', $customerId)->whereIn('answer_id', $answerIds)
            ->where('is_current', true)->update(['is_current' => false, 'updated_at' => $now]);
        DB::table(self::GRADINGS_TABLE)->insert($answerIds->map(fn ($answerId) => [
            'customer_id' => $customerId,
            'attempt_id' => $attemptId,
            'answer_id' => $answerId,
            'grader_user_id' => null,
            'grading_type' => 'system_auto',
            'score' => 0,
            'feedback' => null,
            'rubric_result' => null,
            'is_current' => true,
            'graded_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ])->all());
    }

    private function lockOpen(int $customerId, int $attemptId, bool $checkDeadline = true): object
    {
        $attempt = DB::table(self::TABLE)->where('customer_id', $customerId)->where('id', $attemptId)->lockForUpdate()->first();
        abort_if(! $attempt, 404);
        $grace = (int) config('assessment.deadline_grace_seconds', 30);
        $late = $attempt->deadline_at !== null && now()->getTimestamp() > strtotime((string) $attempt->deadline_at) + $grace;

        if ($attempt->status !== 'in_progress' || ($checkDeadline && $late)) {
            throw ValidationException::withMessages(['attempt' => __('lf.LF_assessment_attempt_error_closed')]);
        }
        if ($checkDeadline) {
            $this->assertEnrollmentKept($customerId, $attempt);
            // ADR-0036 Amendment 1.13 (D4.15): a cancelled registration takes no answer while its close is on the way.
            $this->assertRegistrationKept($customerId, $attempt);
            // The speaking quiz of a chặng Nói hẹn giờ is the examiner's to score, never answered by the student (ADR-0038 D4.4).
            if ($attempt->attempt_stage_id && DB::table(AssessmentCompositeAttemptService::STAGES_TABLE)->where('id', $attempt->attempt_stage_id)
                ->whereNotNull('interview_due_at')->exists()) {
                throw ValidationException::withMessages(['attempt' => __('lf.LF_assessment_attempt_error_closed')]);
            }
        }

        return $attempt;
    }

    /** A course attempt takes no answer once its Enrollment is cancelled (ADR-0032 D2); the cancellation ends it (closeForCancelledEnrollments). */
    private function assertEnrollmentKept(int $customerId, object $attempt): void
    {
        if ($attempt->enrollment_id && DB::table('core_course_enrollments')->where('customer_id', $customerId)
            ->where('id', $attempt->enrollment_id)->value('status') === 'cancelled') {
            throw ValidationException::withMessages(['attempt' => __('lf.LF_assessment_attempt_error_registration')]);
        }
    }

    /**
     * The registration of the attempt, or of the Bài thi tổ hợp a stage's attempt belongs to, is not cancelled (D4.15);
     * a cancelled one's attempts are closed right after (closeForCancelledRegistrations()).
     */
    private function assertRegistrationKept(int $customerId, object $attempt): void
    {
        $registrationId = $attempt->quiz_registration_id ?? null;
        if (! $registrationId && $attempt->attempt_stage_id) {
            $registrationId = DB::table(AssessmentCompositeAttemptService::STAGES_TABLE.' as s')
                ->join(self::TABLE.' as p', function ($join): void {
                    $join->on('p.id', '=', 's.attempt_id')->on('p.customer_id', '=', 's.customer_id');
                })
                ->where('s.customer_id', $customerId)->where('s.id', $attempt->attempt_stage_id)->value('p.quiz_registration_id');
        }
        if ($registrationId && DB::table(AssessmentRegistrationService::TABLE)->where('customer_id', $customerId)
            ->where('id', $registrationId)->value('status') === 'cancelled') {
            throw ValidationException::withMessages(['attempt' => __('lf.LF_assessment_attempt_error_registration')]);
        }
    }

    /** @param  array<string, mixed>  $values */
    private function upsertAnswer(int $customerId, object $attempt, object $question, array $values): void
    {
        $match = ['customer_id' => $customerId, 'attempt_id' => $attempt->id, 'quiz_version_question_id' => $question->id];
        $exists = DB::table(self::ANSWERS_TABLE)->where($match)->exists();

        if ($exists) {
            DB::table(self::ANSWERS_TABLE)->where($match)->update($values);

            return;
        }

        DB::table(self::ANSWERS_TABLE)->insert($match + $values + [
            'question_id' => $question->question_id,
            'max_score' => $question->points,
            'created_at' => now(),
            'updated_at' => $values['updated_at'] ?? now(),
        ]);
    }

    /**
     * Điểm chính thức (ADR-0036 Amendment 1.14, D9.7): of the attempts given, the graded one with the highest
     * percentage, the one handed in first on a tie; null while none is graded.
     *
     * @param  iterable<object>  $attempts  each with status, score_percentage, submitted_at
     */
    public static function official(iterable $attempts): ?object
    {
        return collect($attempts)->where('status', 'graded')
            ->sort(fn (object $a, object $b): int => [(float) $b->score_percentage, (string) $a->submitted_at, (int) $a->id]
                <=> [(float) $a->score_percentage, (string) $b->submitted_at, (int) $b->id])
            ->first();
    }

    /** The registration has used every attempt and none is open: exhausted (a composite attempt ends outside submit()). */
    public function exhaustIfUsedUp(int $customerId, int $registrationId): void
    {
        $this->markExhausted($customerId, $registrationId);
    }

    private function markExhausted(int $customerId, int $registrationId): void
    {
        $registration = DB::table(AssessmentRegistrationService::TABLE)->where('customer_id', $customerId)->where('id', $registrationId)->lockForUpdate()->first();
        // A Lượt giao counts against the version it froze (ADR-0036 D4.4), any other registration the current one.
        $versionId = $registration->assignment_id
            ? DB::table(AssessmentAssignmentService::TABLE)->where('id', $registration->assignment_id)->value('quiz_version_id')
            : DB::table(AssessmentQuizService::TABLE)->where('id', $registration->quiz_id)->value('current_version_id');
        $version = DB::table(AssessmentQuizService::VERSIONS_TABLE)->where('id', $versionId)->first();

        if ($registration->status === 'active' && $version && ! AssessmentQuizService::attemptsLeft($version->max_attempts, (int) $registration->attempts_used, (int) $registration->extra_attempts)) {
            DB::table(AssessmentRegistrationService::TABLE)->where('id', $registrationId)->update(['status' => 'exhausted', 'updated_at' => now()]);
        }
    }

    /**
     * A new attempt's order of questions and choices (ADR-0036 D10.6), or null when its version shuffles nothing. A
     * version that draws (ADR-0039 D4) always gets one: the set drawn from its pool by the rules, the questions this
     * learner has not met first, in that order unless the version shuffles.
     */
    public function drawPaperOrder(int $customerId, object $version, ?int $userId = null, bool $variants = true): ?string
    {
        $rules = AssessmentDrawRules::decode($version->draw_rules ?? null);
        if ($rules !== null) {
            $seen = $userId === null ? [] : app(AssessmentDrawService::class)->seenQuestionIds($customerId, (int) $version->quiz_id, $userId);

            return AssessmentPaperOrder::draw($version, AssessmentDrawRules::pick($this->versionQuestions($customerId, (int) $version->id), $rules, $seen), true);
        }
        $questions = $this->versionQuestions($customerId, (int) $version->id);
        // Câu tương đương (ADR-0042 D6.1): one question for each position, kept like a drawn set. A stage of Bài thi tổ
        // hợp takes the originals (D6.3), as a version without equivalents does.
        if ($variants && AssessmentPaperOrder::hasVariants($questions)) {
            $seen = $userId === null ? [] : app(AssessmentDrawService::class)->seenQuestionIds($customerId, (int) $version->quiz_id, $userId);

            return AssessmentPaperOrder::draw($version, AssessmentPaperOrder::pickVariants($questions, $seen), true);
        }
        if (! ($version->shuffle_questions ?? false) && ! ($version->shuffle_options ?? false)) {
            return null;
        }

        return AssessmentPaperOrder::draw($version, AssessmentPaperOrder::roots($questions)->values());
    }

    /**
     * A question of a version that draws belongs to the attempt only when it is in the attempt's set (ADR-0039 D4.4);
     * so does a question of a position with câu tương đương (ADR-0042 D6.1). Without a kept order, the originals.
     */
    public static function onPaper(object $attempt, object $versionQuestion): bool
    {
        if (($versionQuestion->draw_line ?? null) === null && ($versionQuestion->variant_slot ?? null) === null) {
            return true;
        }
        $paper = json_decode((string) ($attempt->paper_order ?? ''), true);
        if (! is_array($paper)) {
            return ($versionQuestion->draw_line ?? null) === null && ! AssessmentPaperOrder::isVariant($versionQuestion);
        }

        return in_array((int) $versionQuestion->id, array_map('intval', $paper['questions'] ?? []), true);
    }

    /**
     * The version's questions as this attempt shows them (ADR-0036 D10.6): its own order of questions and choices,
     * `sort_order` the number on its paper. For the take, result and grading pages; grading reads option keys only.
     *
     * @return Collection<int, object>
     */
    public function paperQuestions(int $customerId, object $attempt): Collection
    {
        return AssessmentPaperOrder::apply($this->versionQuestions($customerId, (int) $attempt->quiz_version_id), $attempt->paper_order ?? null);
    }

    /** @return Collection<int, object> */
    public function versionQuestions(int $customerId, int $versionId): Collection
    {
        // With the answer key in force (ADR-0036 Amendment 1.8, D9.6): grading and every page that shows the key read it here.
        return AssessmentKeyCorrectionService::effective($customerId, DB::table(AssessmentQuizPublishService::VERSION_QUESTIONS_TABLE)
            ->where('customer_id', $customerId)->where('quiz_version_id', $versionId)->orderBy('sort_order')->get());
    }
}
