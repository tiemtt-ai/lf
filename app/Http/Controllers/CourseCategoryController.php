<?php

namespace App\Http\Controllers;

use App\Services\MediaService;
use App\Services\MediaThumbnailPresenter;
use App\Services\TeacherPermissions;
use App\Support\TenantContext;
use App\Support\UniqueSlug;
use App\Support\UploadLimit;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CourseCategoryController extends Controller
{
    public function __construct(
        private readonly MediaService $mediaService,
        private readonly MediaThumbnailPresenter $mediaThumbnails
    ) {}

    public function index(Request $request): View
    {
        $customerId = $this->customerId();
        $keyword = trim((string) $request->query('keyword', ''));
        $status = $request->query('status');

        if (! in_array($status, ['active', 'inactive'], true)) {
            $status = null;
        }

        $categories = DB::table('core_course_categories as categories')
            ->leftJoin('core_course_categories as parent', function ($join) use ($customerId): void {
                $join->on('parent.id', '=', 'categories.parent_id')
                    ->where('parent.customer_id', '=', $customerId);
            })
            ->where('categories.customer_id', $customerId)
            ->when($keyword !== '', function ($query) use ($keyword): void {
                $query->where(function ($query) use ($keyword): void {
                    $query->where('categories.name', 'like', '%'.$keyword.'%')
                        ->orWhere('categories.slug', 'like', '%'.$keyword.'%');
                });
            })
            ->when($status, function ($query) use ($status): void {
                $query->where('categories.status', $status);
            })
            ->orderByDesc('categories.created_at')
            ->orderByDesc('categories.id')
            ->select('categories.*', 'parent.name as parent_name')
            ->selectSub(function ($query) use ($customerId): void {
                $query->from('core_course_products as products')
                    ->selectRaw('count(*)')
                    ->whereColumn('products.category_id', 'categories.id')
                    ->where('products.customer_id', $customerId);
            }, 'product_count')
            ->selectSub(function ($query) use ($customerId): void {
                $query->from('core_course_templates as templates')
                    ->selectRaw('count(*)')
                    ->whereColumn('templates.category_id', 'categories.id')
                    ->where('templates.customer_id', $customerId);
            }, 'template_count')
            ->selectSub(function ($query) use ($customerId): void {
                $query->from('core_course_categories as children')
                    ->selectRaw('count(*)')
                    ->whereColumn('children.parent_id', 'categories.id')
                    ->where('children.customer_id', $customerId);
            }, 'child_count')
            ->paginate(10)
            ->withQueryString();

        $categories->getCollection()->each(function (object $category): void {
            $category->thumbnail_media = $this->singleMedia(
                'course_category',
                (int) $category->id,
                'thumbnail'
            );
        });

        return view('course-categories.index', [
            'categories' => $categories,
            'keyword' => $keyword,
            'status' => $status,
            'routePrefix' => $this->routePrefix($request),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless($request->ajax(), 404);

        return view('course-categories.dialog', [
            'category' => null,
            'parentCategories' => $this->parentCategories(),
            'routePrefix' => $this->routePrefix($request),
            'thumbnailMedia' => null,
            'bannerMedia' => null,
            'thumbnailPresentation' => null,
            'bannerPresentation' => null,
        ]);
    }

    public function store(Request $request)
    {
        $customerId = $this->customerId();
        $validated = $this->validatedData($request, $customerId);
        $now = now();

        $categoryId = $this->withSlugCollisionAsValidation(fn (): int => DB::transaction(function () use ($customerId, $validated, $request, $now): int {
            $validated['sort_order'] = $this->nextSortOrder($customerId, true);

            $categoryId = DB::table('core_course_categories')->insertGetId([
                'customer_id' => $customerId,
                'parent_id' => $validated['parent_id'] ?? null,
                'name' => $validated['name'],
                'slug' => $validated['slug'],
                'description' => $validated['description'] ?? null,
                'thumbnail_image' => $validated['thumbnail_image'] ?? null,
                'banner_image' => $validated['banner_image'] ?? null,
                'sort_order' => $validated['sort_order'],
                'is_featured' => (bool) $validated['is_featured'],
                'meta_title' => $validated['meta_title'] ?? null,
                'meta_description' => $validated['meta_description'] ?? null,
                'meta_keywords' => $validated['meta_keywords'] ?? null,
                'status' => $validated['status'],
                'created_by' => $request->user()?->id,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            // Same transaction: a refused image leaves no half-created Category behind.
            $this->syncUploadedMedia($request, $categoryId, $validated['name']);

            return $categoryId;
        }));

        if ($request->expectsJson()) {
            return response()->json(['message' => __('lf.LF_course_category_common_created')], 201);
        }

        return redirect()
            ->route($this->routePrefix($request).'.index')
            ->with('success', __('lf.LF_course_category_common_created'));
    }

    public function edit(Request $request, int $id): View
    {
        abort_unless($request->ajax(), 404);

        $customerId = $this->customerId();
        $category = $this->findCategory($customerId, $id);
        $excludedIds = array_merge([$id], $this->descendantIds($customerId, $id));
        $thumbnailMedia = $this->singleMedia('course_category', $id, 'thumbnail');
        $bannerMedia = $this->singleMedia('course_category', $id, 'banner_image');

        return view('course-categories.dialog', [
            'category' => $category,
            'parentCategories' => $this->parentCategories($excludedIds),
            'routePrefix' => $this->routePrefix($request),
            'thumbnailMedia' => $thumbnailMedia,
            'bannerMedia' => $bannerMedia,
            'thumbnailPresentation' => $this->mediaThumbnails->image($thumbnailMedia),
            'bannerPresentation' => $this->mediaThumbnails->image($bannerMedia),
        ]);
    }

    public function update(Request $request, int $id)
    {
        $customerId = $this->customerId();
        $category = $this->findCategory($customerId, $id);
        $validated = $this->validatedData($request, $customerId, $id, $category);

        $values = [
            'parent_id' => $validated['parent_id'] ?? null,
            'name' => $validated['name'],
            'slug' => $validated['slug'],
            'description' => $validated['description'] ?? null,
            'thumbnail_image' => $validated['thumbnail_image'] ?? null,
            'banner_image' => $validated['banner_image'] ?? null,
            'is_featured' => (bool) $validated['is_featured'],
            'status' => $validated['status'],
            'updated_at' => now(),
        ];

        foreach (['meta_title', 'meta_description', 'meta_keywords'] as $field) {
            if ($request->has($field)) {
                $values[$field] = $validated[$field] ?? null;
            }
        }

        $this->withSlugCollisionAsValidation(fn () => DB::transaction(function () use ($customerId, $id, $values, $request, $validated): void {
            // Category writes of one tenant serialize on its row (as create does), so the tree is re-checked here:
            // two moves checked before either commits could otherwise each pass and together close a cycle.
            $this->lockTenant($customerId);
            $this->findCategory($customerId, $id);
            $this->assertParentUnderLock($customerId, $id, $values['parent_id']);

            DB::table('core_course_categories')
                ->where('customer_id', $customerId)
                ->where('id', $id)
                ->update($values);

            $this->syncUploadedMedia($request, $id, $validated['name']);
        }));

        if ($request->expectsJson()) {
            return response()->json(['message' => __('lf.LF_course_category_common_updated')]);
        }

        return redirect()
            ->route($this->routePrefix($request).'.index')
            ->with('success', __('lf.LF_course_category_common_updated'));
    }

    /**
     * A category can be deleted only when nothing depends on it: no product, no course template and no child
     * category (all three are RESTRICT foreign keys). Its image usages are detached first, in the same transaction.
     */
    public function bulkDestroy(Request $request)
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['required', 'integer', 'distinct'],
        ]);
        $customerId = $this->customerId();
        $ids = array_map('intval', $validated['ids']);

        try {
            $blocked = DB::transaction(function () use ($customerId, $ids): ?string {
                $locked = DB::table('core_course_categories')
                    ->where('customer_id', $customerId)
                    ->whereIn('id', $ids)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get(['id', 'name']);

                abort_if($locked->count() !== count($ids), 404);

                // All or nothing: one category that is still in use refuses the whole request and says which.
                foreach ($locked as $category) {
                    $blockers = $this->deletionBlockers($customerId, (int) $category->id);

                    if ($blockers !== []) {
                        $reason = array_key_first($blockers);

                        return '«'.$category->name.'» — '.__('lf.LF_course_category_delete_blocked_'.$reason, ['count' => $blockers[$reason]]);
                    }
                }

                foreach ($ids as $id) {
                    foreach (['thumbnail', 'banner_image'] as $usageType) {
                        $this->detachExistingMedia($id, $usageType);
                    }
                }

                DB::table('core_course_categories')
                    ->where('customer_id', $customerId)
                    ->whereIn('id', $ids)
                    ->delete();

                return null;
            });
        } catch (QueryException $exception) {
            $blocked = __('lf.LF_course_category_delete_blocked_generic');
        }

        if ($blocked !== null) {
            return $request->expectsJson()
                ? response()->json(['message' => $blocked], 409)
                : back()->withErrors(['category' => $blocked]);
        }

        $message = trans_choice('lf.LF_course_category_bulk_deleted', count($ids), ['count' => count($ids)]);

        return $request->expectsJson()
            ? response()->json(['message' => $message])
            : redirect()->route($this->routePrefix($request).'.index')->with('success', $message);
    }

    /**
     * @return array<string, int> reason => how many records still depend on the category
     */
    private function deletionBlockers(int $customerId, int $id): array
    {
        $count = fn (string $table, string $column): int => DB::table($table)
            ->where('customer_id', $customerId)
            ->where($column, $id)
            ->count();

        return array_filter([
            'products' => $count('core_course_products', 'category_id'),
            'templates' => $count('core_course_templates', 'category_id'),
            'children' => $count('core_course_categories', 'parent_id'),
        ]);
    }

    public function toggleStatus(Request $request, int $id)
    {
        $customerId = $this->customerId();

        DB::transaction(function () use ($customerId, $id): void {
            $category = DB::table('core_course_categories')
                ->where('customer_id', $customerId)
                ->where('id', $id)
                ->lockForUpdate()
                ->first();

            abort_if(! $category, 404);

            DB::table('core_course_categories')
                ->where('customer_id', $customerId)
                ->where('id', $id)
                ->update([
                    'status' => $category->status === 'active' ? 'inactive' : 'active',
                    'updated_at' => now(),
                ]);
        });

        return back()->with('success', __('lf.LF_course_category_common_status_updated'));
    }

    /**
     * The slug is picked before the write without a lock, so two admins saving the same name at once can pick the same
     * one; the loser hits uk_cc_customer_slug and is told that the name was just taken.
     */
    private function withSlugCollisionAsValidation(callable $write): mixed
    {
        try {
            return $write();
        } catch (UniqueConstraintViolationException $exception) {
            $message = $exception->getMessage();
            if (str_contains($message, 'uk_cc_customer_slug') || str_contains($message, 'core_course_categories.slug')) {
                throw ValidationException::withMessages(['name' => __('lf.LF_course_category_common_name_taken')]);
            }
            throw $exception;
        }
    }

    private function validatedData(
        Request $request,
        int $customerId,
        ?int $categoryId = null,
        ?object $category = null
    ): array {
        $input = $this->validationInput($request);
        // The server gives the slug (UniqueSlug), so it is never the admin's error; the save picks it again.
        $input['slug'] = $this->systemSlug($customerId, is_string($request->input('name')) ? $request->input('name') : '', $category);

        $validator = Validator::make($input, [
            'parent_id' => [
                'nullable',
                'integer',
                Rule::exists('core_course_categories', 'id')
                    ->where(fn ($query) => $query->where('customer_id', $customerId)),
            ],
            'name' => ['required', 'string', 'max:255'],
            'slug' => [
                'required',
                'string',
                'max:255',
                Rule::unique('core_course_categories', 'slug')
                    ->where(fn ($query) => $query->where('customer_id', $customerId))
                    ->ignore($categoryId),
            ],
            // TEXT holds 65,535 bytes; 20,000 characters stays inside it even for 3-byte UTF-8.
            'description' => ['nullable', 'string', 'max:20000'],
            'thumbnail_image' => ['nullable', 'string', 'max:500'],
            'banner_image' => ['nullable', 'string', 'max:500'],
            'thumbnail_image_file' => [
                'nullable',
                'file',
                'mimes:jpg,jpeg,png,gif,webp,svg',
                'max:'.UploadLimit::effectiveKilobytes(),
            ],
            'banner_image_file' => [
                'nullable',
                'file',
                'mimes:jpg,jpeg,png,gif,webp,svg',
                'max:'.UploadLimit::effectiveKilobytes(),
            ],
            'remove_thumbnail_image_media' => ['nullable', 'boolean'],
            'remove_banner_image_media' => ['nullable', 'boolean'],
            'is_featured' => ['required', 'boolean'],
            'meta_title' => ['nullable', 'string', 'max:255'],
            'meta_description' => ['nullable', 'string', 'max:500'],
            'meta_keywords' => ['nullable', 'string', 'max:500'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);

        // Two categories of the same name side by side cannot be told apart in any picker.
        $validator->after(function ($validator) use ($input, $customerId, $categoryId): void {
            $name = mb_strtolower(trim((string) (is_string($input['name'] ?? null) ? $input['name'] : '')));
            if ($name === '' || $validator->errors()->has('parent_id')) {
                return;
            }
            $parentId = (int) ($input['parent_id'] ?? 0);
            $taken = DB::table('core_course_categories')->where('customer_id', $customerId)
                ->when($parentId === 0, fn ($query) => $query->whereNull('parent_id'), fn ($query) => $query->where('parent_id', $parentId))
                ->when($categoryId !== null, fn ($query) => $query->where('id', '!=', $categoryId))
                ->pluck('name')
                ->contains(fn ($existing): bool => mb_strtolower(trim((string) $existing)) === $name);
            if ($taken) {
                $validator->errors()->add('name', __('lf.LF_course_category_common_name_taken'));
            }
        });

        if ($categoryId !== null) {
            $validator->after(function ($validator) use ($request, $customerId, $categoryId): void {
                $parentId = $request->integer('parent_id');

                if ($parentId === 0) {
                    return;
                }

                if (
                    $parentId === $categoryId
                    || in_array($parentId, $this->descendantIds($customerId, $categoryId), true)
                ) {
                    $validator->errors()->add(
                        'parent_id',
                        __('lf.LF_course_category_common_invalid_parent')
                    );
                }
            });
        }

        return $validator->validate();
    }

    private function validationInput(Request $request): array
    {
        $fields = [
            'parent_id',
            'name',
            'slug',
            'description',
            'thumbnail_image',
            'banner_image',
            'remove_thumbnail_image_media',
            'remove_banner_image_media',
            'is_featured',
            'meta_title',
            'meta_description',
            'meta_keywords',
            'status',
        ];

        $input = array_intersect_key(
            $request->request->all(),
            array_flip($fields)
        );

        foreach (['thumbnail_image_file', 'banner_image_file'] as $field) {
            if ($request->hasFile($field)) {
                $input[$field] = $request->file($field);
            }
        }

        return $input;
    }

    /** A slug that is not the plain form of the current name (a legacy or numbered one) stays as it is. */
    private function systemSlug(int $customerId, string $name, ?object $category = null): string
    {
        if ($category !== null && ($name === (string) $category->name || (string) $category->slug !== Str::slug((string) $category->name))) {
            return (string) $category->slug;
        }

        return UniqueSlug::make($customerId, 'core_course_categories', $name, 'danh-muc', $category !== null ? (int) $category->id : null);
    }

    private function parentCategories(array $excludedIds = [])
    {
        return DB::table('core_course_categories')
            ->where('customer_id', $this->customerId())
            ->when($excludedIds !== [], fn ($query) => $query->whereNotIn('id', $excludedIds))
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
    }

    private function lockTenant(int $customerId): void
    {
        DB::table('saas_customers')
            ->where('id', $customerId)
            ->lockForUpdate()
            ->first(['id']);
    }

    /** The parent must still be this tenant's and must not be the category itself or one of its descendants. */
    private function assertParentUnderLock(int $customerId, int $categoryId, mixed $parentId): void
    {
        $parentId = (int) $parentId;

        if ($parentId === 0) {
            return;
        }

        $parentExists = DB::table('core_course_categories')
            ->where('customer_id', $customerId)
            ->where('id', $parentId)
            ->exists();

        if (
            ! $parentExists
            || $parentId === $categoryId
            || in_array($parentId, $this->descendantIds($customerId, $categoryId), true)
        ) {
            throw ValidationException::withMessages([
                'parent_id' => __('lf.LF_course_category_common_invalid_parent'),
            ]);
        }
    }

    private function nextSortOrder(int $customerId, bool $lockTenant = false): int
    {
        if ($lockTenant) {
            $this->lockTenant($customerId);
        }

        $maximum = DB::table('core_course_categories')
            ->where('customer_id', $customerId)
            ->max('sort_order');

        return $maximum === null ? 1 : (int) $maximum + 1;
    }

    private function descendantIds(int $customerId, int $categoryId): array
    {
        $categories = DB::table('core_course_categories')
            ->where('customer_id', $customerId)
            ->select('id', 'parent_id')
            ->get();
        $descendantIds = [];
        $parentIds = [$categoryId];

        do {
            $children = $categories
                ->filter(fn ($category) => in_array((int) $category->parent_id, $parentIds, true))
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->diff($descendantIds)
                ->values()
                ->all();

            $descendantIds = array_merge($descendantIds, $children);
            $parentIds = $children;
        } while ($parentIds !== []);

        return $descendantIds;
    }

    private function findCategory(int $customerId, int $id): object
    {
        $category = DB::table('core_course_categories')
            ->where('customer_id', $customerId)
            ->where('id', $id)
            ->first();

        abort_if(! $category, 404);
        $this->authorizeCategoryAccess($category);

        return $category;
    }

    private function syncUploadedMedia(
        Request $request,
        int $categoryId,
        string $categoryName
    ): void {
        foreach (
            [
                'thumbnail_image_file' => [
                    'usage_type' => 'thumbnail',
                    'purpose' => 'thumbnail',
                    'remove_field' => 'remove_thumbnail_image_media',
                ],
                'banner_image_file' => [
                    'usage_type' => 'banner_image',
                    'purpose' => 'banner',
                    'remove_field' => 'remove_banner_image_media',
                ],
            ] as $field => $mediaConfig
        ) {
            if (
                ! $request->hasFile($field)
                && ! $request->boolean($mediaConfig['remove_field'])
            ) {
                continue;
            }

            if (! $request->hasFile($field)) {
                $this->detachExistingMedia($categoryId, $mediaConfig['usage_type']);

                continue;
            }

            // Upload first: a refused file must not cost the image already in place.
            $mediaFile = $this->mediaService->upload(
                $request->file($field),
                [
                    'file_type' => 'image',
                    'module' => 'course',
                    'entity_type' => 'categories',
                    'entity_id' => $categoryId,
                    'purpose' => $mediaConfig['purpose'],
                    'display_name' => $categoryName,
                ],
                (int) $request->user()->id
            );

            $this->detachExistingMedia($categoryId, $mediaConfig['usage_type'], (int) $mediaFile->id);
            $this->mediaService->attachUsage(
                (int) $mediaFile->id,
                'course_category',
                $categoryId,
                $mediaConfig['usage_type']
            );
        }
    }

    private function detachExistingMedia(
        int $categoryId,
        string $usageType,
        ?int $keepMediaId = null
    ): void {
        foreach (
            $this->mediaService->getOwnerMedia(
                'course_category',
                $categoryId,
                $usageType
            ) as $media
        ) {
            if ((int) $media->id === $keepMediaId) {
                continue;
            }
            $this->mediaService->detachUsage(
                (int) $media->id,
                'course_category',
                $categoryId,
                $usageType
            );
        }
    }

    private function singleMedia(
        string $ownerType,
        int $ownerId,
        string $usageType
    ): ?object {
        $media = $this->mediaService
            ->getOwnerMedia($ownerType, $ownerId, $usageType)
            ->first();

        if (! $media) {
            return null;
        }

        // A file still being scanned or processed (or failed) has no address yet; the page still opens.
        $media->signed_url = $media->status === 'ready'
            ? $this->mediaService->generateSignedUrl((int) $media->id)
            : null;

        return $media;
    }

    private function authorizeCategoryAccess(object $category): void
    {
        // The second lock behind the routes: admins, and teachers holding `content.category.manage` (ADR-0033 D3).
        abort_unless(app(TeacherPermissions::class)->may(request()->user(), 'content.category.manage'), 403);
    }

    private function customerId(): int
    {
        $customerId = TenantContext::customerId();

        abort_if(! $customerId, 404);

        return $customerId;
    }

    private function routePrefix(Request $request): string
    {
        return match ($request->user()?->role) {
            'customer_admin' => 'admin.course-categories',
            'teacher' => 'teacher.course-categories',
            default => abort(403),
        };
    }
}
