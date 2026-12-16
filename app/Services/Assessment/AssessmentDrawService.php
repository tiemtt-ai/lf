<?php

namespace App\Services\Assessment;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Bốc câu mỗi lượt (ADR-0039) on the draft: the way a quiz takes its questions, its rule lines, and which bank
 * questions each line may draw. Publishing freezes the pool (AssessmentQuizPublishService); an attempt draws its set
 * from that pool (AssessmentAttemptService::drawPaperOrder).
 */
final class AssessmentDrawService
{
    public function __construct(
        private readonly AssessmentQuizService $quizzes,
        private readonly AssessmentQuestionService $questions,
        private readonly AssessmentCategoryService $categories,
    ) {}

    /**
     * The bank questions each line may draw (D2.3–D2.4): lone, ready, in this user's reach, graded by the system, and
     * not taken by an earlier line. Keyed by line number (1-based), ids ascending.
     *
     * @return array<int, list<int>>
     */
    public function lineIds(int $customerId, User $user, array $lines): array
    {
        $taken = [];
        $result = [];
        foreach (array_values($lines) as $i => $line) {
            $categoryIds = $line['category_id'] === null ? null
                : [$line['category_id'], ...$this->categories->descendantIds($customerId, $line['category_id'])];
            $ids = $this->questions->usable($customerId, $user, 'q')
                ->where('q.status', 'published')
                ->whereNull('q.passage_id')
                // Câu tương đương (ADR-0042 D4.3) is no pool question of Bốc câu mỗi lượt.
                ->whereNull('q.variant_of_id')
                ->whereIn('q.question_type', AssessmentDrawRules::types())
                ->when($categoryIds !== null, fn ($query) => $query->whereIn('q.category_id', $categoryIds))
                ->when($line['difficulty'] !== null, fn ($query) => $query->where('q.difficulty_level', $line['difficulty']))
                ->when($line['skill'] !== null, fn ($query) => $query->where('q.skill_type', $line['skill']))
                ->orderBy('q.id')->pluck('q.id')->map(fn ($id) => (int) $id)
                ->reject(fn (int $id) => isset($taken[$id]))->values()->all();
            foreach ($ids as $id) {
                $taken[$id] = true;
            }
            $result[$i + 1] = $ids;
        }

        return $result;
    }

    /** @return array<int, int> line number => questions it may draw now */
    public function lineCounts(int $customerId, User $user, array $lines): array
    {
        return array_map('count', $this->lineIds($customerId, $user, $lines));
    }

    /** @return array<int, string> category id => its path ("Toán 10 › Chương 1"), archived ones too */
    public function categoryNames(int $customerId): array
    {
        return array_map(fn (array $path) => implode(AssessmentCategoryService::PATH_SEPARATOR, $path), $this->categories->paths($customerId));
    }

    /**
     * Câu cố định ↔ Bốc câu mỗi lượt (D1.1–D1.4). To draw: a single quiz, not an exam, with no question chosen. Back to a
     * fixed list: only with no rule line left. Nothing the author made is dropped on the way.
     */
    public function setMode(int $customerId, User $user, int $quizId, bool $draw): void
    {
        DB::transaction(function () use ($customerId, $user, $quizId, $draw): void {
            $quiz = $this->quizzes->find($customerId, $user, $quizId, true);
            abort_if($quiz->quiz_kind !== 'single', 404);
            $rules = AssessmentDrawRules::decode($quiz->draw_rules ?? null);
            if ($draw === ($rules !== null)) {
                return;
            }
            if ($draw) {
                if ($quiz->assessment_type === 'exam') {
                    throw ValidationException::withMessages(['mode' => __('lf.LF_assessment_draw_error_exam')]);
                }
                if (DB::table(AssessmentQuizService::QUESTIONS_TABLE)->where('customer_id', $customerId)->where('quiz_id', $quizId)->exists()) {
                    throw ValidationException::withMessages(['mode' => __('lf.LF_assessment_draw_error_has_questions')]);
                }
            } elseif ($rules !== []) {
                throw ValidationException::withMessages(['mode' => __('lf.LF_assessment_draw_error_has_rules')]);
            }
            DB::table(AssessmentQuizService::TABLE)->where('customer_id', $customerId)->where('id', $quizId)->update([
                'draw_rules' => $draw ? '[]' : null,
                'updated_by' => $user->id,
                'updated_at' => now(),
                'content_updated_at' => now(),
            ]);
        });
    }

    /**
     * Saves the rule lines of a quiz that draws (D2). A category must be the tenant's; an unchanged table leaves nothing
     * to publish.
     */
    public function saveRules(int $customerId, User $user, int $quizId, array $lines): void
    {
        DB::transaction(function () use ($customerId, $user, $quizId, $lines): void {
            $quiz = $this->quizzes->find($customerId, $user, $quizId, true);
            abort_if($quiz->quiz_kind !== 'single' || ($quiz->draw_rules ?? null) === null, 404);
            $categoryIds = array_values(array_unique(array_filter(array_column($lines, 'category_id'))));
            $known = DB::table(AssessmentCategoryService::TABLE)->where('customer_id', $customerId)->whereIn('id', $categoryIds)
                ->pluck('id')->map(fn ($id) => (int) $id)->all();
            foreach (array_values($lines) as $i => $line) {
                if ($line['category_id'] !== null && ! in_array($line['category_id'], $known, true)) {
                    throw ValidationException::withMessages([AssessmentDrawRules::FIELD.'.'.$i.'.category_id' => __('lf.LF_assessment_question_error_category')]);
                }
            }
            $encoded = AssessmentDrawRules::encode($lines);
            if (AssessmentDrawRules::decode($quiz->draw_rules) === AssessmentDrawRules::decode($encoded)) {
                return;
            }
            DB::table(AssessmentQuizService::TABLE)->where('customer_id', $customerId)->where('id', $quizId)->update([
                'draw_rules' => $encoded,
                'updated_by' => $user->id,
                'updated_at' => now(),
                'content_updated_at' => now(),
            ]);
        });
    }

    /**
     * Source questions this learner met in earlier attempts of the quiz, any version (D4.2), with the start of the last
     * attempt that met each (ADR-0042 D6.2): read from each attempt's set; an attempt of a fixed version (no set kept)
     * met its version's originals.
     *
     * @return array<int, string> bank question id => started_at
     */
    public function seenQuestionIds(int $customerId, int $quizId, int $userId): array
    {
        $attempts = DB::table(AssessmentAttemptService::TABLE)->where('customer_id', $customerId)
            ->where('quiz_id', $quizId)->where('user_id', $userId)->get(['quiz_version_id', 'paper_order', 'started_at', 'created_at']);
        if ($attempts->isEmpty()) {
            return [];
        }
        $byRow = [];
        $byVersion = [];
        foreach ($attempts as $attempt) {
            $at = (string) ($attempt->started_at ?? $attempt->created_at);
            $paper = $attempt->paper_order === null ? null : json_decode((string) $attempt->paper_order, true);
            if (! is_array($paper)) {
                $byVersion[(int) $attempt->quiz_version_id] = max($byVersion[(int) $attempt->quiz_version_id] ?? '', $at);

                continue;
            }
            foreach ($paper['questions'] ?? [] as $id) {
                $byRow[(int) $id] = max($byRow[(int) $id] ?? '', $at);
            }
        }

        $seen = [];
        DB::table(AssessmentQuizPublishService::VERSION_QUESTIONS_TABLE)->where('customer_id', $customerId)
            ->where(fn ($query) => $query->whereIn('id', array_keys($byRow) ?: [0])
                ->orWhere(fn ($fixed) => $fixed->whereIn('quiz_version_id', array_keys($byVersion) ?: [0])
                    ->where(fn ($root) => $root->whereNull('variant_slot')->orWhereColumn('variant_slot', 'sort_order'))))
            ->get(['id', 'quiz_version_id', 'question_id'])
            ->each(function (object $row) use (&$seen, $byRow, $byVersion): void {
                $at = max($byRow[(int) $row->id] ?? '', $byVersion[(int) $row->quiz_version_id] ?? '');
                if ($at !== '') {
                    $seen[(int) $row->question_id] = max($seen[(int) $row->question_id] ?? '', $at);
                }
            });

        return $seen;
    }
}
