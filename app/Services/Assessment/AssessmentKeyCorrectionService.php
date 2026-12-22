<?php

namespace App\Services\Assessment;

use App\Models\User;
use App\Services\Assessment\QuestionTypes\QuestionTypes;
use App\Services\Notifications\NotificationService;
use App\Support\Notifications\NotificationTypes;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Sửa đáp án sau khi đã thi (ADR-0036 Amendment 1.8, D9.6; core_assessment_version_question_corrections): a wrong key of
 * a frozen question is put right without touching the version. The correction stands beside the snapshot and says
 * which key is in force: every place that grades or shows the key reads it through effective().
 *
 * Two kinds: `full_credit` (every attempt gets the question's points) and `answer_key` (another key, in the shape of
 * `correct_answer_snapshot`). Making one grades again every finished attempt of that version; a score that changes
 * gets a `key_correction` grading, so the old score stays in the history. A score a grader set by hand is kept.
 */
final class AssessmentKeyCorrectionService
{
    public const TABLE = 'core_assessment_version_question_corrections';

    public const TYPES = ['full_credit', 'answer_key'];

    /** Attempts graded again per query. */
    private const CHUNK = 200;

    public function __construct(
        private readonly AssessmentQuizService $quizzes,
        private readonly AssessmentAttemptService $attempts,
        private readonly NotificationService $notifications,
    ) {}

    /**
     * The frozen questions with the key in force: `key_correction` is the current correction or null, and for an
     * `answer_key` one `correct_answer_snapshot` is its key, so the question types grade and show it unchanged.
     *
     * @param  Collection<int, object>  $versionQuestions
     * @return Collection<int, object>
     */
    public static function effective(int $customerId, Collection $versionQuestions): Collection
    {
        $current = $versionQuestions->isEmpty() ? collect() : DB::table(self::TABLE)->where('customer_id', $customerId)
            ->whereIn('quiz_version_question_id', $versionQuestions->pluck('id'))->where('is_current', true)
            ->get()->keyBy('quiz_version_question_id');
        // Under "Cho điểm tất cả" the key is still the last one corrected before it: shown, and what a new correction
        // starts from, so ending it does not bring back the key that was put right.
        $fullCredit = $current->where('correction_type', 'full_credit');
        $keys = $fullCredit->isEmpty() ? collect() : DB::table(self::TABLE)->where('customer_id', $customerId)
            ->whereIn('quiz_version_question_id', $fullCredit->keys())->where('correction_type', 'answer_key')
            ->orderByDesc('id')->get(['quiz_version_question_id', 'correct_answer'])->unique('quiz_version_question_id')
            ->keyBy('quiz_version_question_id');
        foreach ($versionQuestions as $question) {
            $correction = $current->get($question->id);
            $question->key_correction = $correction;
            $key = $correction?->correction_type === 'answer_key' ? $correction : $keys->get($question->id);
            if ($key) {
                $question->correct_answer_snapshot = $key->correct_answer;
            }
        }

        return $versionQuestions;
    }

    /** Whether the key in force gives every answer the full points. */
    public static function fullCredit(object $versionQuestion): bool
    {
        return ($versionQuestion->key_correction ?? null)?->correction_type === 'full_credit';
    }

    /**
     * A frozen question an admin or the quiz's author may correct (D9.6.1), with the key in force, its quiz and version.
     * 404 for anyone else and for a question graded by hand.
     */
    public function question(int $customerId, User $user, int $versionQuestionId, bool $lock = false): object
    {
        $question = DB::table(AssessmentQuizPublishService::VERSION_QUESTIONS_TABLE)->where('customer_id', $customerId)
            ->where('id', $versionQuestionId)->when($lock, fn ($query) => $query->lockForUpdate())->first();
        abort_if(! $question || (bool) $question->requires_manual_grading, 404);
        $version = DB::table(AssessmentQuizService::VERSIONS_TABLE)->where('customer_id', $customerId)->where('id', $question->quiz_version_id)->first();
        abort_if(! $version, 404);
        // An admin any quiz of the tenant, a teacher only their own (404 otherwise).
        $quiz = $this->quizzes->find($customerId, $user, (int) $version->quiz_id);
        self::effective($customerId, collect([$question]));
        $question->version = $version;
        $question->quiz = $quiz;

        return $question;
    }

    /** The corrections of a frozen question, newest first, with who made them. */
    public function history(int $customerId, int $versionQuestionId): Collection
    {
        return DB::table(self::TABLE.' as c')->leftJoin('users as u', 'u.id', '=', 'c.created_by')
            ->where('c.customer_id', $customerId)->where('c.quiz_version_question_id', $versionQuestionId)
            ->orderByDesc('c.id')->get(['c.*', 'u.name as creator_name']);
    }

    /** How many finished attempts of the version there are, and how many hold a score a grader set by hand for the question. */
    public function reach(int $customerId, object $question): array
    {
        $finished = DB::table(AssessmentAttemptService::TABLE)->where('customer_id', $customerId)
            ->where('quiz_version_id', $question->quiz_version_id)->where('status', '!=', 'in_progress');

        return ['attempts' => (clone $finished)->count(), 'kept' => $this->keptCount($customerId, (int) $question->id)];
    }

    /**
     * Makes the correction the key in force. Refused when it asks for nothing valid or changes nothing. The attempts
     * are graded again by apply().
     *
     * @param  array<string, mixed>  $input  the fields of the type's form, for `answer_key`
     */
    public function create(int $customerId, User $user, int $versionQuestionId, string $type, array $input, string $reason): object
    {
        return DB::transaction(function () use ($customerId, $user, $versionQuestionId, $type, $input, $reason): object {
            $question = $this->question($customerId, $user, $versionQuestionId, true);
            $current = $question->key_correction;
            $key = null;
            if ($type === 'answer_key') {
                $questionType = QuestionTypes::get($question->question_type);
                $key = $questionType->keyCorrectionView($question) === null ? null : $questionType->correctedKey($question, $input);
                if ($key === null) {
                    throw ValidationException::withMessages(['answer' => __('lf.LF_assessment_correction_error_answer')]);
                }
                // The key in force again changes nothing, unless it ends a "Cho điểm tất cả".
                if (! self::fullCredit($question) && self::same($key, json_decode((string) $question->correct_answer_snapshot, true))) {
                    throw ValidationException::withMessages(['answer' => __('lf.LF_assessment_correction_error_same')]);
                }
            } elseif (self::fullCredit($question)) {
                throw ValidationException::withMessages(['correction_type' => __('lf.LF_assessment_correction_error_same')]);
            }

            $now = now();
            if ($current) {
                DB::table(self::TABLE)->where('customer_id', $customerId)->where('id', $current->id)->update(['is_current' => false, 'updated_at' => $now]);
            }
            $id = DB::table(self::TABLE)->insertGetId([
                'customer_id' => $customerId,
                'quiz_version_id' => $question->quiz_version_id,
                'quiz_version_question_id' => $question->id,
                'correction_type' => $type,
                'correct_answer' => $key === null ? null : json_encode($key, JSON_UNESCAPED_UNICODE),
                'reason' => $reason,
                'is_current' => true,
                'created_by' => $user->id,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return DB::table(self::TABLE)->find($id);
        });
    }

    /**
     * Grades again every attempt of the correction's version by the key in force. Each attempt in its own transaction,
     * its row locked first: an attempt being submitted is waited for, so none is graded by the old key and missed.
     * Stops when the correction is no longer the one in force. Safe to run again: a score already right is left
     * alone. Returns whether it finished within `$seconds` (assessment:apply-key-corrections goes on otherwise).
     */
    public function apply(int $customerId, int $correctionId, ?int $seconds = null): bool
    {
        $started = microtime(true);
        $correction = DB::table(self::TABLE)->where('customer_id', $customerId)->where('id', $correctionId)->first();
        if (! $correction || ! $correction->is_current) {
            return true;
        }
        $version = DB::table(AssessmentQuizService::VERSIONS_TABLE)->where('customer_id', $customerId)->where('id', $correction->quiz_version_id)->first();
        $lastId = 0;
        do {
            $attemptIds = DB::table(AssessmentAttemptService::TABLE)->where('customer_id', $customerId)
                ->where('quiz_version_id', $correction->quiz_version_id)->where('id', '>', $lastId)
                ->orderBy('id')->limit(self::CHUNK)->pluck('id');
            foreach ($attemptIds as $attemptId) {
                $lastId = (int) $attemptId;
                if ($this->regrade($customerId, $correction, $version, $lastId) === null) {
                    return true;
                }
                if ($seconds !== null && microtime(true) - $started > $seconds) {
                    return false;
                }
            }
        } while ($attemptIds->count() === self::CHUNK);

        DB::table(self::TABLE)->where('customer_id', $customerId)->where('id', $correctionId)->where('is_current', true)->update([
            'applied_at' => now(),
            'changed_count' => DB::table(AssessmentAttemptService::GRADINGS_TABLE)->where('customer_id', $customerId)->where('correction_id', $correctionId)->count(),
            'kept_count' => $this->keptCount($customerId, (int) $correction->quiz_version_question_id),
            'updated_at' => now(),
        ]);

        return true;
    }

    /** Corrections whose attempts are not all graded again yet (a long run cut short, or a request that died). */
    public function unfinished(): Collection
    {
        return DB::table(self::TABLE)->where('is_current', true)->whereNull('applied_at')->orderBy('id')->get(['id', 'customer_id']);
    }

    /**
     * One attempt by the key in force: true when its score changed, false when not, null when the correction is no
     * longer the one in force (the newer one grades again from the start).
     */
    private function regrade(int $customerId, object $correction, object $version, int $attemptId): ?bool
    {
        $changed = DB::transaction(function () use ($customerId, $correction, $attemptId): ?bool {
            $attempt = DB::table(AssessmentAttemptService::TABLE)->where('customer_id', $customerId)->where('id', $attemptId)->lockForUpdate()->first();
            if (! DB::table(self::TABLE)->where('id', $correction->id)->where('is_current', true)->exists()) {
                return null;
            }
            if (! $attempt) {
                return false;
            }
            $open = $attempt->status === 'in_progress';
            $answer = DB::table(AssessmentAttemptService::ANSWERS_TABLE)->where('customer_id', $customerId)->where('attempt_id', $attemptId)
                ->where('quiz_version_question_id', $correction->quiz_version_question_id)->lockForUpdate()->first();
            // Still being taken: its submit grades by the key in force, except an answer checked in Luyện tập (D10.5), graded then.
            if (! $answer || ($open && $answer->checked_at === null)) {
                return false;
            }
            $history = DB::table(AssessmentAttemptService::GRADINGS_TABLE)->where('customer_id', $customerId)->where('answer_id', $answer->id);
            // D9.6.6: a score a grader set by hand stays.
            if ((clone $history)->where('is_current', true)->value('grading_type') === 'teacher') {
                return false;
            }
            $question = self::effective($customerId, DB::table(AssessmentQuizPublishService::VERSION_QUESTIONS_TABLE)
                ->where('customer_id', $customerId)->where('id', $correction->quiz_version_question_id)->get())->first();
            $grade = $this->attempts->keyGrade($question, $answer);
            if (round((float) $grade['score'], 2) === round((float) ($answer->score ?? 0), 2) && (bool) $grade['is_correct'] === (bool) $answer->is_correct) {
                return false;
            }

            $now = now();
            // Not handed in yet: the checked answer takes the new score, with no grading history and nothing to announce.
            if ($open) {
                DB::table(AssessmentAttemptService::ANSWERS_TABLE)->where('id', $answer->id)->update([
                    'score' => $grade['score'], 'is_correct' => $grade['is_correct'], 'updated_at' => $now,
                ]);

                return false;
            }
            $row = fn (array $values): array => $values + [
                'customer_id' => $customerId, 'attempt_id' => $attemptId, 'answer_id' => $answer->id, 'feedback' => null,
                'rubric_result' => null, 'created_at' => $now, 'updated_at' => $now,
            ];
            // The history starts with what the system gave at submit (as when a typed answer's score is changed, D8.5).
            if (! (clone $history)->exists()) {
                DB::table(AssessmentAttemptService::GRADINGS_TABLE)->insert($row([
                    'grader_user_id' => null, 'correction_id' => null, 'grading_type' => 'system_auto', 'score' => $answer->score ?? 0,
                    'is_current' => false, 'graded_at' => $attempt->submitted_at ?? $now,
                ]));
            }
            (clone $history)->where('is_current', true)->update(['is_current' => false, 'updated_at' => $now]);
            DB::table(AssessmentAttemptService::GRADINGS_TABLE)->insert($row([
                'grader_user_id' => $correction->created_by, 'correction_id' => $correction->id, 'grading_type' => 'key_correction',
                'score' => $grade['score'], 'is_current' => true, 'graded_at' => $now,
            ]));
            DB::table(AssessmentAttemptService::ANSWERS_TABLE)->where('id', $answer->id)->update([
                'score' => $grade['score'], 'is_correct' => $grade['is_correct'], 'updated_at' => $now,
            ]);
            // Total, đạt / không đạt, the stage of a Bài thi tổ hợp and the course Activity, as after any grading.
            $this->attempts->recalculate($customerId, $attemptId);

            return true;
        });

        if ($changed) {
            $this->notify($customerId, $correction, $version, $attemptId);
        }

        return $changed;
    }

    /** D9.6.8: the student is told the score changed, unless the quiz shows no result at all. Once per correction and attempt. */
    private function notify(int $customerId, object $correction, object $version, int $attemptId): void
    {
        $attempt = DB::table(AssessmentAttemptService::TABLE)->where('customer_id', $customerId)->where('id', $attemptId)->first(['id', 'user_id', 'attempt_stage_id']);
        // A quiz of a stage is read on the page of its Bài thi tổ hợp, whose result mode decides.
        if ($attempt->attempt_stage_id) {
            $parentId = (int) DB::table(AssessmentCompositeAttemptService::STAGES_TABLE)->where('customer_id', $customerId)
                ->where('id', $attempt->attempt_stage_id)->value('attempt_id');
            $parent = DB::table(AssessmentAttemptService::TABLE.' as a')->join(AssessmentQuizService::VERSIONS_TABLE.' as v', 'v.id', '=', 'a.quiz_version_id')
                ->where('a.customer_id', $customerId)->where('a.id', $parentId)->first(['a.id', 'v.title', 'v.show_result_mode']);
            if (! $parent) {
                return;
            }
            [$subjectId, $title, $mode] = [(int) $parent->id, $parent->title, $parent->show_result_mode];
        } else {
            [$subjectId, $title, $mode] = [(int) $attempt->id, $version->title, $version->show_result_mode];
        }
        if ($mode === 'hidden') {
            return;
        }
        $this->notifications->send($customerId, NotificationTypes::SCORE_UPDATED, [(int) $attempt->user_id], ['quiz' => $title],
            NotificationTypes::SUBJECT_ATTEMPT, $subjectId, (int) $correction->created_by, 'key-correction:'.$correction->id.':'.$subjectId);
    }

    private function keptCount(int $customerId, int $versionQuestionId): int
    {
        return DB::table(AssessmentAttemptService::GRADINGS_TABLE.' as g')
            ->join(AssessmentAttemptService::ANSWERS_TABLE.' as an', function ($join): void {
                $join->on('an.id', '=', 'g.answer_id')->on('an.customer_id', '=', 'g.customer_id');
            })
            ->where('g.customer_id', $customerId)->where('an.quiz_version_question_id', $versionQuestionId)
            ->where('g.is_current', true)->where('g.grading_type', 'teacher')->count();
    }

    /** Whether two keys say the same, whatever the order of their maps and lists of choices. */
    private static function same(mixed $a, mixed $b): bool
    {
        $normal = function (mixed $value) use (&$normal): mixed {
            if (is_object($value)) {
                $value = (array) $value;
            }
            if (! is_array($value)) {
                return $value;
            }
            $value = array_map($normal, $value);
            array_is_list($value) ? sort($value) : ksort($value);

            return $value;
        };

        return json_encode($normal($a)) === json_encode($normal($b));
    }
}
