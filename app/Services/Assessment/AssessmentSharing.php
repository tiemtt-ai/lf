<?php

namespace App\Services\Assessment;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Chia sẻ ba mức (ADR-0041, on ADR-0040) of a lone question, a passage, a single quiz or a rubric: Chỉ mình tôi, Người
 * được chọn (rows of core_assessment_shares), Cả trung tâm (`is_shared`). A passage's child questions follow it. Shared
 * rows are used, never changed, by the people they reach; only the creator and an admin change them (the services'
 * scoped() / editable()).
 */
final class AssessmentSharing
{
    public const TABLE = 'core_assessment_shares';

    public const PRIVATE = 'private';

    public const PEOPLE = 'teachers';

    public const ALL = 'all_teachers';

    public const SCOPES = [self::PRIVATE, self::PEOPLE, self::ALL];

    /** What can be shared: its table, the alias its list queries use, and its column in core_assessment_shares. */
    public const KINDS = [
        'question' => [AssessmentQuestionService::TABLE, 'q', 'question_id'],
        'passage' => [AssessmentPassageService::TABLE, 'p', 'passage_id'],
        'quiz' => [AssessmentQuizService::TABLE, 'z', 'quiz_id'],
        'rubric' => [AssessmentRubricService::TABLE, 'r', 'rubric_id'],
    ];

    /** Most teachers one save may name. */
    public const MAX_PEOPLE = 200;

    /**
     * The values that move a row's Cả trung tâm flag to `$shared`, or none when it is there already: who turned it on and
     * when are kept while it is shared (ADR-0040 D6.1).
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
     * Who may be chosen (ADR-0041 D3): the active teachers of the tenant other than `$actor`. Admins see everything and
     * are never chosen.
     *
     * Each carries a short note of what the teacher teaches (rà UI 2026-12-12): the active classes they are assigned to
     * and the courses they are a teacher of, so the sharer knows who is who. The least busy come first: fewest active
     * classes, then fewest courses, then by name (rà UI 2026-12-12).
     *
     * @return list<array{id: int, name: string, email: string, note: string}>
     */
    public static function recipients(int $customerId, User $actor): array
    {
        $classes = DB::table('core_course_cohort_teachers as ct')
            ->join('core_course_cohorts as c', function ($join): void {
                $join->on('c.id', '=', 'ct.cohort_id')->on('c.customer_id', '=', 'ct.customer_id');
            })
            ->where('ct.customer_id', $customerId)->where('ct.status', 'active')->where('c.status', 'active')
            ->groupBy('ct.teacher_id')->selectRaw('ct.teacher_id, count(distinct ct.cohort_id) as total')->pluck('total', 'teacher_id');
        $courses = DB::table('core_course_template_teachers')->where('customer_id', $customerId)->where('status', 'active')
            ->groupBy('teacher_id')->selectRaw('teacher_id, count(distinct template_id) as total')->pluck('total', 'teacher_id');

        return DB::table('users')->where('customer_id', $customerId)->where('role', 'teacher')->where('status', 'active')
            ->where('id', '<>', $actor->id)->orderBy('name')->get(['id', 'name', 'email'])
            ->sortBy([
                fn (object $a, object $b): int => (int) ($classes[$a->id] ?? 0) <=> (int) ($classes[$b->id] ?? 0),
                fn (object $a, object $b): int => (int) ($courses[$a->id] ?? 0) <=> (int) ($courses[$b->id] ?? 0),
            ])
            ->values()
            ->map(function (object $user) use ($classes, $courses): array {
                $parts = array_filter([
                    ($count = (int) ($classes[$user->id] ?? 0)) > 0 ? trans_choice('lf.LF_share_teacher_classes', $count, ['count' => $count]) : null,
                    ($count = (int) ($courses[$user->id] ?? 0)) > 0 ? trans_choice('lf.LF_share_teacher_courses', $count, ['count' => $count]) : null,
                ]);

                return [
                    'id' => (int) $user->id, 'name' => trim((string) $user->name), 'email' => (string) $user->email,
                    'note' => $parts === [] ? __('lf.LF_share_teacher_idle') : implode(' · ', $parts),
                ];
            })
            ->all();
    }

    /**
     * The teachers of a Người được chọn save, checked against the tenant (an empty list for the other levels).
     *
     * @param  array<int, mixed>  $ids
     * @return list<int>
     */
    public static function chosen(int $customerId, string $scope, array $ids): array
    {
        if ($scope !== self::PEOPLE) {
            return [];
        }
        $ids = collect($ids)->filter(fn ($id) => is_numeric($id))->map(fn ($id) => (int) $id)->unique()->values()->all();
        $valid = $ids === [] ? [] : DB::table('users')->where('customer_id', $customerId)->where('role', 'teacher')
            ->where('status', 'active')->whereIn('id', $ids)->pluck('id')->map(fn ($id) => (int) $id)->all();
        if ($ids === [] || count($valid) !== count($ids)) {
            throw ValidationException::withMessages(['share_user_ids' => __('lf.LF_assessment_share_error_people')]);
        }

        return $ids;
    }

    /**
     * The level of each row and the teachers chosen for it.
     *
     * @param  iterable<object>  $rows  with `id` and `is_shared`
     * @return array<int, array{scope: string, user_ids: list<int>}>
     */
    public static function states(int $customerId, string $column, iterable $rows): array
    {
        $rows = collect($rows);
        $people = DB::table(self::TABLE)->where('customer_id', $customerId)->whereIn($column, $rows->pluck('id'))
            ->orderBy('id')->get([$column.' as owner_id', 'user_id'])->groupBy('owner_id');
        $states = [];
        foreach ($rows as $row) {
            $ids = $people->get($row->id, collect())->pluck('user_id')->map(fn ($id) => (int) $id)->values()->all();
            $states[(int) $row->id] = [
                'scope' => $row->is_shared ? self::ALL : ($ids === [] ? self::PRIVATE : self::PEOPLE),
                'user_ids' => $row->is_shared ? [] : $ids,
            ];
        }

        return $states;
    }

    /**
     * Sets the chosen teachers of one row (`question_id`, `passage_id`, `quiz_id` or `rubric_id`), inside the caller's
     * transaction. One source of truth (D8.3): Cả trung tâm and Chỉ mình tôi keep no rows. The creator is never a row.
     *
     * @param  list<int>  $userIds
     */
    public static function syncPeople(int $customerId, string $column, int $id, int $ownerId, array $userIds, User $user): void
    {
        $wanted = array_values(array_diff($userIds, [$ownerId]));
        DB::table(self::TABLE)->where('customer_id', $customerId)->where($column, $id)
            ->when($wanted !== [], fn ($query) => $query->whereNotIn('user_id', $wanted))->delete();
        $have = DB::table(self::TABLE)->where('customer_id', $customerId)->where($column, $id)->pluck('user_id')
            ->map(fn ($userId) => (int) $userId)->all();
        $now = now();
        foreach (array_diff($wanted, $have) as $userId) {
            DB::table(self::TABLE)->insert([
                'customer_id' => $customerId, $column => $id, 'user_id' => $userId,
                'shared_by' => $user->id, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    /**
     * Sets the level of `$rows` (of a KINDS key, aliased as KINDS says, already limited to what the user may change):
     * Hộp thoại Chia sẻ, hàng loạt (D6.2), which resets each row to the level chosen.
     *
     * @param  list<int>  $userIds  checked by chosen()
     * @return array{changed: int, others: int} rows changed, and how many quizzes of other people still hold one of the
     *                                          questions or passages that reach fewer people now (D5.3)
     */
    public static function apply(Builder $rows, string $kind, int $customerId, string $scope, array $userIds, User $user): array
    {
        [$table, $alias, $column] = self::KINDS[$kind];

        return DB::transaction(function () use ($rows, $alias, $column, $table, $customerId, $scope, $userIds, $user, $kind): array {
            $locked = $rows->orderBy($alias.'.id')->lockForUpdate()->get([$alias.'.id', $alias.'.is_shared', $alias.'.created_by']);
            $before = self::states($customerId, $column, $locked);
            $changed = 0;
            $reduced = [];
            foreach ($locked as $row) {
                $id = (int) $row->id;
                $people = $scope === self::PEOPLE ? array_values(array_diff($userIds, [(int) $row->created_by])) : [];
                $was = $before[$id];
                sort($people);
                $had = $was['user_ids'];
                sort($had);
                if ($was['scope'] === ($scope === self::PEOPLE && $people === [] ? self::PRIVATE : $scope) && $had === $people) {
                    continue;
                }
                $changed++;
                if ($was['scope'] === self::ALL ? $scope !== self::ALL : array_diff($had, $people) !== []) {
                    $reduced[] = $id;
                }
                $values = self::values((bool) $row->is_shared, $scope === self::ALL, $user);
                if ($values !== []) {
                    DB::table($table)->where('customer_id', $customerId)->where('id', $id)->update($values + ['updated_at' => now()]);
                }
                self::syncPeople($customerId, $column, $id, (int) $row->created_by, $people, $user);
            }

            $held = $reduced !== [] && in_array($kind, ['question', 'passage'], true);

            return ['changed' => $changed, 'others' => $held ? self::othersHolding($customerId, $reduced, $kind === 'passage') : 0];
        });
    }

    /**
     * Rows (aliased `$alias`) that reach someone other than their creator: Cả trung tâm, or at least one chosen teacher.
     */
    public static function whereShared(Builder $query, string $alias, string $column, int $customerId): Builder
    {
        return $query->where(fn ($shared) => $shared->where($alias.'.is_shared', true)
            ->orWhereIn($alias.'.id', DB::table(self::TABLE)->select($column)->where('customer_id', $customerId)->whereNotNull($column)));
    }

    /** For selectSub(): how many teachers were chosen for the row whose id is `$ownerColumn` (e.g. `q.id`). */
    public static function peopleCount(int $customerId, string $column, string $ownerColumn): \Closure
    {
        return fn ($query) => $query->from(self::TABLE.' as share_people')->selectRaw('count(*)')
            ->whereColumn('share_people.'.$column, $ownerColumn)->where('share_people.customer_id', $customerId);
    }

    /** Ids (of `$column`) chosen for `$user`: a subquery for the services' usable(). */
    public static function chosenFor(int $customerId, User $user, string $column): Builder
    {
        return DB::table(self::TABLE)->select($column)->where('customer_id', $customerId)->where('user_id', $user->id)->whereNotNull($column);
    }

    /** Lọc Nguồn's label (D6.4): Được chia sẻ với tôi for a teacher, Đang chia sẻ for an admin. */
    public static function sourceLabel(string $source, ?User $user): string
    {
        return __('lf.LF_assessment_share_source_'.$source.($source === 'shared' && $user?->role === 'customer_admin' ? '_admin' : ''));
    }

    /**
     * The label of a row's level in a list: null when it is private (ADR-0041 D6.4). Someone who only uses the row sees
     * that it was shared, not with whom.
     */
    public static function badge(bool $all, int $people, bool $mine): ?string
    {
        return match (true) {
            ! $all && $people === 0 => null,
            ! $mine => __('lf.LF_assessment_share_badge_with_me'),
            $all => __('lf.LF_assessment_share_badge_all'),
            default => trans_choice('lf.LF_assessment_share_badge_people', $people, ['count' => $people]),
        };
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
