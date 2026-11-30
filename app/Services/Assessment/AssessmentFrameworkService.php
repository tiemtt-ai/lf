<?php

namespace App\Services\Assessment;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Bộ khung of a tenant and "Đang soạn cho" of each author (ADR-0036 D6, core_assessment_categories Amendment D3–D11).
 *
 * The enabled frameworks are those of the active root categories; with none, only Tổng quát. A question, passage or
 * quiz belongs to the framework of the root above its category, and one without a category shows under every choice
 * (D6.5). With a single framework enabled nothing is filtered and the switcher does not show.
 */
final class AssessmentFrameworkService
{
    public const PREFERENCES_TABLE = 'core_assessment_user_preferences';

    /** @return list<string> in registry order */
    public function enabled(int $customerId): array
    {
        $used = $this->tree($customerId)['roots']->where('status', 'active')->pluck('framework')->unique()->all();
        $enabled = array_values(array_filter(Frameworks::KEYS, fn (string $key) => in_array($key, $used, true)));

        return $enabled === [] ? [Frameworks::DEFAULT] : $enabled;
    }

    /** The author's "Đang soạn cho": the saved choice while it is still enabled, otherwise the first enabled one. */
    public function current(int $customerId, User $user): string
    {
        $enabled = $this->enabled($customerId);
        if (count($enabled) === 1) {
            return $enabled[0];
        }

        $saved = DB::table(self::PREFERENCES_TABLE)->where('customer_id', $customerId)->where('user_id', $user->id)->value('current_framework');

        return in_array($saved, $enabled, true) ? $saved : $enabled[0];
    }

    public function choose(int $customerId, User $user, string $framework): void
    {
        if (! in_array($framework, $this->enabled($customerId), true)) {
            throw ValidationException::withMessages(['framework' => __('lf.LF_assessment_framework_error_unknown')]);
        }

        $this->remember($customerId, $user, $framework);
    }

    /**
     * Lần đầu vào module (D6.7): a customer_admin of a tenant without any category, who has not answered yet. The
     * answer (setup or skip) is the author's preference row.
     */
    public function needsSetup(int $customerId, User $user): bool
    {
        return $user->role === 'customer_admin'
            && $this->tree($customerId)['parents']->isEmpty()
            && ! DB::table(self::PREFERENCES_TABLE)->where('customer_id', $customerId)->where('user_id', $user->id)->exists();
    }

    /**
     * "Trung tâm dạy gì?": one root category per picked framework, named after it (renamed later in Danh mục). No
     * pick is Bỏ qua: nothing is created and everything stays Tổng quát.
     *
     * @param  list<string>  $frameworks
     */
    public function setup(int $customerId, User $user, array $frameworks, AssessmentCategoryService $categories): void
    {
        $picked = array_values(array_filter(Frameworks::KEYS, fn (string $key) => in_array($key, $frameworks, true)));

        DB::transaction(function () use ($customerId, $user, $picked, $categories): void {
            // A second admin may have answered meanwhile: categories made by then stay as they are.
            if ($picked !== [] && ! DB::table(AssessmentCategoryService::TABLE)->where('customer_id', $customerId)->exists()) {
                foreach ($picked as $framework) {
                    $categories->create($customerId, [
                        'name' => Frameworks::label($framework), 'parent_id' => null, 'description' => null,
                        'status' => 'active', 'framework' => $framework,
                    ]);
                }
            }
            $this->remember($customerId, $user, $picked[0] ?? Frameworks::DEFAULT);
        });
    }

    /** Framework of a category: the one of its root, Tổng quát for no category. */
    public function ofCategory(int $customerId, mixed $categoryId): string
    {
        if (! $categoryId) {
            return Frameworks::DEFAULT;
        }

        ['roots' => $roots, 'parents' => $parents] = $this->tree($customerId);

        return $this->rootFramework($roots, $parents, (int) $categoryId);
    }

    private function rootFramework(Collection $roots, Collection $parents, int $id): string
    {
        $seen = [];
        while (($parents[$id] ?? null) !== null && ! isset($seen[$id])) {
            $seen[$id] = true;
            $id = (int) $parents[$id];
        }

        return $roots->firstWhere('id', $id)?->framework ?? Frameworks::DEFAULT;
    }

    /** The framework a form opens with: the one of the record's category, else the author's current choice. */
    public function forForm(int $customerId, User $user, mixed $categoryId): string
    {
        return $categoryId ? $this->ofCategory($customerId, $categoryId) : $this->current($customerId, $user);
    }

    /** @return list<int> categories under the roots of the framework */
    public function categoryIds(int $customerId, string $framework): array
    {
        ['roots' => $roots, 'parents' => $parents] = $this->tree($customerId);

        return $parents->keys()->filter(fn ($id) => $this->rootFramework($roots, $parents, (int) $id) === $framework)->map(fn ($id) => (int) $id)->values()->all();
    }

    /** Lists of "Đang soạn cho": the framework's rows plus the rows without a category; nothing when only one is enabled. */
    public function scope(Builder $query, string $column, int $customerId, string $framework): Builder
    {
        if (count($this->enabled($customerId)) < 2) {
            return $query;
        }

        $ids = $this->categoryIds($customerId, $framework);

        return $query->where(fn ($query) => $query->whereNull($column)->when($ids !== [], fn ($query) => $query->orWhereIn($column, $ids)));
    }

    /** Category choices of a form: the framework's active ones (all when one is enabled), plus the record's own. */
    public function categoryOptions(int $customerId, string $framework, mixed $keepId = null): Collection
    {
        $single = count($this->enabled($customerId)) < 2;
        $ids = $single ? [] : $this->categoryIds($customerId, $framework);

        return DB::table(AssessmentCategoryService::TABLE)
            ->where('customer_id', $customerId)
            ->where(fn ($query) => $query
                ->where(fn ($query) => $query->where('status', 'active')->when(! $single, fn ($query) => $query->whereIn('id', $ids ?: [0])))
                ->when($keepId, fn ($query, $id) => $query->orWhere('id', $id)))
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    private function remember(int $customerId, User $user, string $framework): void
    {
        $now = now();
        DB::table(self::PREFERENCES_TABLE)->upsert(
            [['customer_id' => $customerId, 'user_id' => $user->id, 'current_framework' => $framework, 'created_at' => $now, 'updated_at' => $now]],
            ['customer_id', 'user_id'],
            ['current_framework', 'updated_at'],
        );
    }

    /**
     * The category tree, read on every call: the service may outlive a request (a controller kept by its route), so
     * nothing is remembered between calls.
     *
     * @return array{roots: Collection<int, object>, parents: Collection<int, int|null>}
     */
    private function tree(int $customerId): array
    {
        $rows = DB::table(AssessmentCategoryService::TABLE)->where('customer_id', $customerId)
            ->get(['id', 'parent_id', 'framework', 'status']);

        return [
            'roots' => $rows->whereNull('parent_id')->values(),
            'parents' => $rows->mapWithKeys(fn ($row) => [(int) $row->id => $row->parent_id === null ? null : (int) $row->parent_id]),
        ];
    }
}
