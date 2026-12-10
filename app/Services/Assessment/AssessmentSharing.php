<?php

namespace App\Services\Assessment;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Ngân hàng chung của trung tâm (ADR-0040): the Dùng chung switch of a lone question or a passage. Shared rows are used
 * by every teacher of the tenant; only the creator and an admin change them (the services' scoped()).
 */
final class AssessmentSharing
{
    /**
     * The values that move a row to `$shared`, or none when it is there already: who turned it on and when are kept
     * while it is shared (D6.1).
     *
     * @return array<string, mixed>
     */
    public static function values(bool $was, bool $shared, User $user): array
    {
        if ($was === $shared) {
            return [];
        }

        return ['is_shared' => $shared, 'shared_by' => $shared ? $user->id : null, 'shared_at' => $shared ? now() : null];
    }

    /**
     * Turns the switch of `$rows` (questions aliased `q` or passages aliased `p`, already limited to what the user may
     * change) to `$shared`.
     *
     * @return array{changed: int, others: int} rows changed, and, when turned off, how many quizzes of other people still
     *                                          hold one of them (D4.2)
     */
    public static function set(Builder $rows, string $table, int $customerId, bool $shared, User $user, bool $passages): array
    {
        $alias = $passages ? 'p' : 'q';

        return DB::transaction(function () use ($rows, $alias, $table, $customerId, $shared, $user, $passages): array {
            $changed = $rows->where($alias.'.is_shared', ! $shared)->orderBy($alias.'.id')->lockForUpdate()
                ->pluck($alias.'.id')->map(fn ($id) => (int) $id)->all();
            foreach (array_chunk($changed, 500) as $chunk) {
                DB::table($table)->where('customer_id', $customerId)->whereIn('id', $chunk)
                    ->update(self::values(! $shared, $shared, $user) + ['updated_at' => now()]);
            }

            return ['changed' => count($changed), 'others' => $shared || $changed === [] ? 0 : self::othersHolding($customerId, $changed, $passages)];
        });
    }

    /**
     * How many quiz drafts made by someone other than the creator of the question (or passage) hold it.
     *
     * @param  list<int>  $ids  question ids, or passage ids when `$passages`
     */
    public static function othersHolding(int $customerId, array $ids, bool $passages): int
    {
        return DB::table(AssessmentQuizService::QUESTIONS_TABLE.' as qq')
            ->join(AssessmentQuizService::TABLE.' as z', function ($join): void {
                $join->on('z.id', '=', 'qq.quiz_id')->on('z.customer_id', '=', 'qq.customer_id');
            })
            ->join(AssessmentQuestionService::TABLE.' as q', function ($join): void {
                $join->on('q.id', '=', 'qq.question_id')->on('q.customer_id', '=', 'qq.customer_id');
            })
            ->when($passages, fn ($query) => $query->join(AssessmentPassageService::TABLE.' as p', function ($join): void {
                $join->on('p.id', '=', 'q.passage_id')->on('p.customer_id', '=', 'q.customer_id');
            })->whereIn('p.id', $ids)->whereColumn('z.created_by', '<>', 'p.created_by'))
            ->when(! $passages, fn ($query) => $query->whereIn('q.id', $ids)->whereColumn('z.created_by', '<>', 'q.created_by'))
            ->where('qq.customer_id', $customerId)
            ->distinct()->count('qq.quiz_id');
    }
}
