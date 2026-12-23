<?php

namespace App\Services;

use App\Support\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Owner boundary for customer-admin reads of the Learning authoring graph.
 *
 * This is deliberately separate from LearningRuntimeAccess: runtime access
 * denies external Learning reads, while this service owns the authorised,
 * tenant-scoped administrative authoring read path.
 */
final class LearningFrameworkReadService
{
    /** @return Collection<int, object> */
    public function listFrameworks(int $actorId): Collection
    {
        $customerId = $this->customerAdminTenantId($actorId);

        return DB::table('core_learning_frameworks as frameworks')
            ->where('frameworks.customer_id', $customerId)
            ->leftJoin('core_learning_framework_versions as versions', function ($join) use ($customerId): void {
                $join->on('versions.framework_id', '=', 'frameworks.id')
                    ->where('versions.customer_id', $customerId);
            })
            ->select('frameworks.*')
            ->selectRaw('COUNT(versions.id) as version_count')
            ->selectRaw('(SELECT COUNT(*) FROM core_learning_node_definitions d WHERE d.customer_id = frameworks.customer_id AND d.framework_id = frameworks.id) as definition_count')
            ->selectRaw("SUM(CASE WHEN versions.status = 'draft_snapshot' THEN 1 ELSE 0 END) as draft_count")
            ->selectRaw("SUM(CASE WHEN versions.status = 'published' THEN 1 ELSE 0 END) as published_count")
            ->selectRaw("MAX(CASE WHEN versions.status = 'published' THEN versions.version_number END) as current_version_number")
            // Active competencies of the newest published Version, for the simplified list page.
            ->selectRaw("(SELECT COUNT(*) FROM core_learning_nodes n JOIN core_learning_framework_versions v ON v.id = n.framework_version_id AND v.customer_id = n.customer_id
                WHERE n.customer_id = frameworks.customer_id AND v.framework_id = frameworks.id AND n.status = 'active' AND v.status = 'published'
                AND v.version_number = (SELECT MAX(v2.version_number) FROM core_learning_framework_versions v2
                    WHERE v2.customer_id = frameworks.customer_id AND v2.framework_id = frameworks.id AND v2.status = 'published')) as competency_count")
            ->groupBy([
                'frameworks.id', 'frameworks.customer_id', 'frameworks.code', 'frameworks.name',
                'frameworks.description', 'frameworks.default_mastery_scale_key',
                'frameworks.default_mastery_scale_version', 'frameworks.default_mastery_scale',
                'frameworks.status', 'frameworks.archived_at', 'frameworks.archived_by',
                'frameworks.created_by', 'frameworks.updated_by', 'frameworks.created_at', 'frameworks.updated_at',
            ])
            ->orderBy('frameworks.name')
            ->get();
    }

    /** @return array{framework: object, masteryScale: array<string, mixed>, versions: Collection, definitions: Collection, nodesByVersion: Collection} */
    public function detail(int $actorId, int $frameworkId): array
    {
        $customerId = $this->customerAdminTenantId($actorId);
        $framework = DB::table('core_learning_frameworks')
            ->where('customer_id', $customerId)->where('id', $frameworkId)->first();

        if ($framework === null) {
            abort(404);
        }

        $versions = DB::table('core_learning_framework_versions as versions')
            ->leftJoin('users as publishers', function ($join): void {
                $join->on('publishers.id', '=', 'versions.published_by')->on('publishers.customer_id', '=', 'versions.customer_id');
            })
            ->where('versions.customer_id', $customerId)->where('versions.framework_id', $frameworkId)
            ->orderByDesc('versions.version_number')
            ->get(['versions.*', 'publishers.name as published_by_name']);
        $definitions = DB::table('core_learning_node_definitions')
            ->where('customer_id', $customerId)->where('framework_id', $frameworkId)
            ->select('core_learning_node_definitions.*')
            ->selectRaw("EXISTS (SELECT 1 FROM core_learning_nodes n JOIN core_learning_framework_versions v ON v.id = n.framework_version_id AND v.customer_id = n.customer_id WHERE n.customer_id = core_learning_node_definitions.customer_id AND n.node_definition_id = core_learning_node_definitions.id AND v.status <> 'draft_snapshot') AS identity_locked")
            ->orderBy('node_type')->orderBy('canonical_name')->get();
        $nodesByVersion = DB::table('core_learning_nodes')
            ->where('customer_id', $customerId)->where('framework_id', $frameworkId)
            ->orderBy('framework_version_id')->orderBy('sequence')->get()->groupBy('framework_version_id');

        return [
            'framework' => $framework,
            'masteryScale' => json_decode($framework->default_mastery_scale, true, 512, JSON_THROW_ON_ERROR),
            'versions' => $versions,
            'definitions' => $definitions,
            'nodesByVersion' => $nodesByVersion,
        ];
    }

    public function versionBelongsToFramework(int $actorId, int $versionId, int $frameworkId): bool
    {
        $customerId = $this->customerAdminTenantId($actorId);

        return DB::table('core_learning_framework_versions')
            ->where('customer_id', $customerId)->where('id', $versionId)->where('framework_id', $frameworkId)->exists();
    }

    /** @return Collection<int, object> */
    public function publishedVersionsWithNodes(int $actorId): Collection
    {
        $customerId = $this->customerAdminTenantId($actorId);

        return DB::table('core_learning_framework_versions as versions')
            ->join('core_learning_frameworks as frameworks', function ($join) use ($customerId): void {
                $join->on('frameworks.id', '=', 'versions.framework_id')
                    ->where('frameworks.customer_id', $customerId)
                    ->where('frameworks.status', 'active');
            })
            ->where('versions.customer_id', $customerId)
            ->where('versions.status', 'published')
            ->select('versions.id as framework_version_id', 'versions.framework_id', 'versions.version_number', 'versions.version_code', 'versions.title_snapshot', 'versions.mastery_scale_snapshot', 'frameworks.name as framework_name')
            ->orderBy('frameworks.name')->orderByDesc('versions.version_number')->get();
    }

    /** @return Collection<int, object> */
    public function activeNodesForPublishedVersion(int $actorId, int $frameworkId, int $versionId): Collection
    {
        $customerId = $this->customerAdminTenantId($actorId);
        $this->assertPublishedVersion($customerId, $frameworkId, $versionId);

        return DB::table('core_learning_nodes')
            ->where('customer_id', $customerId)->where('framework_id', $frameworkId)
            ->where('framework_version_id', $versionId)->where('status', 'active')
            ->orderBy('sequence')->orderBy('id')->get();
    }

    /**
     * Display labels for versioned Nodes an authorised Course author already
     * holds identifiers for.
     *
     * Owner decision G2-N1 keeps every read of `core_learning_*` behind this
     * service, so a Course-owned screen listing its Mapping Intents cannot join
     * the Learning tables itself just to render a Node name.
     *
     * @param  array<int, int|string>  $nodeIds
     * @return Collection<int, object> keyed by Node id
     */
    public function nodeLabels(int $actorId, array $nodeIds): Collection
    {
        $customerId = $this->customerAdminTenantId($actorId);
        $ids = array_values(array_unique(array_map('intval', $nodeIds)));

        if ($ids === []) {
            return collect();
        }

        return DB::table('core_learning_nodes')
            ->where('customer_id', $customerId)
            ->whereIn('id', $ids)
            ->get(['id', 'node_definition_id', 'code_snapshot', 'name_snapshot'])
            ->keyBy(fn (object $node): int => (int) $node->id);
    }

    /**
     * The canonical Mappings of one published Course Version that are still in
     * force, each with the Framework Version its Node belongs to. Read when a
     * Version is copied back to the draft (ADR-0013, Learning Mapping Decision).
     *
     * @return Collection<int, object>
     */
    public function courseVersionMappings(int $actorId, int $courseVersionId): Collection
    {
        $customerId = $this->customerAdminTenantId($actorId);

        return DB::table('core_learning_node_mappings as mappings')
            ->join('core_learning_nodes as nodes', function ($join) use ($customerId): void {
                $join->on('nodes.id', '=', 'mappings.learning_node_id')->where('nodes.customer_id', $customerId);
            })
            ->where('mappings.customer_id', $customerId)
            ->whereIn('mappings.source_type', ['course_version_lesson', 'course_version_activity'])
            ->where('mappings.source_discriminator', (string) $courseVersionId)
            ->whereNull('mappings.invalidated_at')
            ->orderBy('mappings.id')
            ->get([
                'mappings.source_type', 'mappings.source_id', 'mappings.learning_node_id', 'mappings.mapping_role',
                'mappings.weight', 'nodes.framework_id', 'nodes.framework_version_id',
            ]);
    }

    /**
     * Every Mapping a published Course Version promoted, invalidated ones included, for the
     * admin review list (ADR-0029). Labels come from the frozen source snapshot and the Node.
     */
    public function courseVersionMappingReview(int $actorId, int $courseVersionId): Collection
    {
        $customerId = $this->customerAdminTenantId($actorId);

        return DB::table('core_learning_node_mappings as mappings')
            ->join('core_learning_nodes as nodes', function ($join) use ($customerId): void {
                $join->on('nodes.id', '=', 'mappings.learning_node_id')->where('nodes.customer_id', $customerId);
            })
            ->leftJoin('users as invalidators', function ($join) use ($customerId): void {
                $join->on('invalidators.id', '=', 'mappings.invalidated_by')->where('invalidators.customer_id', $customerId);
            })
            ->where('mappings.customer_id', $customerId)
            ->whereIn('mappings.source_type', ['course_version_lesson', 'course_version_activity'])
            ->where('mappings.source_discriminator', (string) $courseVersionId)
            ->orderBy('mappings.id')
            ->get([
                'mappings.id', 'mappings.source_type', 'mappings.source_snapshot', 'mappings.mapping_role',
                'mappings.invalidated_at', 'mappings.invalidation_reason', 'invalidators.name as invalidated_by_name',
                'nodes.code_snapshot', 'nodes.name_snapshot', 'nodes.framework_version_id',
            ])
            ->map(function (object $mapping): object {
                $mapping->source_label = json_decode((string) $mapping->source_snapshot, true)['label'] ?? '';
                unset($mapping->source_snapshot);

                return $mapping;
            });
    }

    public function assertPublishedVersionForAuthor(int $actorId, int $frameworkId, int $versionId): void
    {
        $this->assertPublishedVersion($this->customerAdminTenantId($actorId), $frameworkId, $versionId);
    }

    private function assertPublishedVersion(int $customerId, int $frameworkId, int $versionId): void
    {
        $valid = DB::table('core_learning_framework_versions as versions')
            ->join('core_learning_frameworks as frameworks', function ($join) use ($customerId): void {
                $join->on('frameworks.id', '=', 'versions.framework_id')
                    ->where('frameworks.customer_id', $customerId)->where('frameworks.status', 'active');
            })
            ->where('versions.customer_id', $customerId)->where('versions.framework_id', $frameworkId)
            ->where('versions.id', $versionId)->where('versions.status', 'published')->exists();
        if (! $valid) {
            throw ValidationException::withMessages([
                'framework_version_id' => __('lf.LF_course_template_learning_version_unavailable'),
            ]);
        }
    }

    private function customerAdminTenantId(int $actorId): int
    {
        $customerId = TenantContext::customerId();
        if ($customerId === null) {
            throw new AuthorizationException('Learning authoring read requires a tenant context.');
        }

        $actor = DB::table('users')->where('customer_id', $customerId)->where('id', $actorId)->first();
        if ($actor === null || $actor->status !== 'active' || $actor->role !== 'customer_admin') {
            throw new AuthorizationException('Learning authoring read is restricted to customer_admin.');
        }

        return $customerId;
    }
}
