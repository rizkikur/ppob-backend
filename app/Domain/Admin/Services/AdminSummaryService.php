<?php

namespace App\Domain\Admin\Services;

use App\Domain\Admin\Models\AdminAuditLog;
use App\Domain\Auth\Models\UserTier;
use App\Domain\Product\Models\Product;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class AdminSummaryService
{
    public const KEY_PRODUCTS_KPI = 'products_kpi';

    public const KEY_AUDIT_FACETS = 'audit_log_facets';

    /**
     * Get Product V2 KPI summary from cache -> summary snapshot table -> live fallback.
     *
     * @return array{active_count: int, inactive_count: int, avg_fee_rupiah: int, tier_count: int}
     */
    public function getProductKpi(): array
    {
        return Cache::remember('admin:products:v2_kpi', 300, function () {
            $snapshot = $this->readSnapshot(self::KEY_PRODUCTS_KPI);
            if ($snapshot !== null) {
                return $snapshot;
            }

            return $this->refreshProductKpi();
        });
    }

    /**
     * Recompute Product V2 KPI summary and persist it to the summary snapshot table.
     *
     * @return array{active_count: int, inactive_count: int, avg_fee_rupiah: int, tier_count: int}
     */
    public function refreshProductKpi(): array
    {
        $agg = Product::query()
            ->selectRaw('
                COALESCE(SUM(CASE WHEN is_active THEN 1 ELSE 0 END), 0) as active_count,
                COALESCE(SUM(CASE WHEN NOT is_active THEN 1 ELSE 0 END), 0) as inactive_count,
                COALESCE(AVG(admin_fee_cents), 0) as avg_fee_cents
            ')
            ->first();

        $kpi = [
            'active_count' => (int) ($agg->active_count ?? 0),
            'inactive_count' => (int) ($agg->inactive_count ?? 0),
            'avg_fee_rupiah' => (int) round(((float) ($agg->avg_fee_cents ?? 0)) / 100),
            'tier_count' => UserTier::query()->count(),
        ];

        $this->writeSnapshot(self::KEY_PRODUCTS_KPI, $kpi);
        Cache::put('admin:products:v2_kpi', $kpi, 300);

        return $kpi;
    }

    /**
     * Get Audit Log distinct actions & target types from cache -> summary snapshot table -> live fallback.
     *
     * @return array{actions: array<int, string>, targets: array<int, string>}
     */
    public function getAuditLogFacets(): array
    {
        return Cache::remember('admin:audit_logs:facets', 300, function () {
            $snapshot = $this->readSnapshot(self::KEY_AUDIT_FACETS);
            if ($snapshot !== null && isset($snapshot['actions'], $snapshot['targets'])) {
                return $snapshot;
            }

            return $this->refreshAuditLogFacets();
        });
    }

    /**
     * Incrementally register a newly logged audit action/target_type into the summary snapshot.
     */
    public function recordAuditFacet(string $action, ?string $targetType): void
    {
        $facets = $this->readSnapshot(self::KEY_AUDIT_FACETS);
        if ($facets === null) {
            $this->refreshAuditLogFacets();

            return;
        }

        $changed = false;
        $actions = $facets['actions'] ?? [];
        if ($action !== '' && ! in_array($action, $actions, true)) {
            $actions[] = $action;
            sort($actions);
            $facets['actions'] = array_values($actions);
            $changed = true;
        }

        $targets = $facets['targets'] ?? [];
        if ($targetType !== null && $targetType !== '' && ! in_array($targetType, $targets, true)) {
            $targets[] = $targetType;
            sort($targets);
            $facets['targets'] = array_values($targets);
            $changed = true;
        }

        if ($changed) {
            $this->writeSnapshot(self::KEY_AUDIT_FACETS, $facets);
            Cache::put('admin:audit_logs:facets', $facets, 300);
        }
    }

    /**
     * Recompute Audit Log distinct facets and persist to the summary snapshot table.
     *
     * @return array{actions: array<int, string>, targets: array<int, string>}
     */
    public function refreshAuditLogFacets(): array
    {
        $facets = [
            'actions' => AdminAuditLog::query()
                ->select('action')
                ->distinct()
                ->orderBy('action')
                ->pluck('action')
                ->values()
                ->all(),
            'targets' => AdminAuditLog::query()
                ->whereNotNull('target_type')
                ->select('target_type')
                ->distinct()
                ->orderBy('target_type')
                ->pluck('target_type')
                ->values()
                ->all(),
        ];

        $this->writeSnapshot(self::KEY_AUDIT_FACETS, $facets);
        Cache::put('admin:audit_logs:facets', $facets, 300);

        return $facets;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function readSnapshot(string $key): ?array
    {
        try {
            $row = DB::table('admin_summary_snapshots')
                ->where('key', $key)
                ->first(['payload']);

            if (! $row || ! is_string($row->payload)) {
                return null;
            }

            $decoded = json_decode($row->payload, true);

            return is_array($decoded) ? $decoded : null;
        } catch (QueryException) {
            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function writeSnapshot(string $key, array $payload): void
    {
        try {
            DB::table('admin_summary_snapshots')->upsert(
                [
                    [
                        'key' => $key,
                        'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE),
                        'updated_at' => now(),
                    ],
                ],
                ['key'],
                ['payload', 'updated_at']
            );
        } catch (QueryException) {
            // Gracefully ignore if migration has not run yet
        }
    }
}
