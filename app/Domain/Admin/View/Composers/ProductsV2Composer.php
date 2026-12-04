<?php

namespace App\Domain\Admin\View\Composers;

use App\Domain\Auth\Models\UserTier;
use App\Domain\Product\Models\Product;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class ProductsV2Composer
{
    /**
     * Inject Stitch V2 product catalog KPI metrics without altering V1 controller flow.
     */
    public function compose(View $view): void
    {
        $kpi = Cache::remember('admin:products:v2_kpi', 60, function () {
            $agg = Product::query()
                ->selectRaw('
                    COALESCE(SUM(CASE WHEN is_active THEN 1 ELSE 0 END), 0) as active_count,
                    COALESCE(SUM(CASE WHEN NOT is_active THEN 1 ELSE 0 END), 0) as inactive_count,
                    COALESCE(AVG(admin_fee_cents), 0) as avg_fee_cents
                ')
                ->first();

            $tierCount = UserTier::query()->count();

            return [
                'active_count' => (int) ($agg->active_count ?? 0),
                'inactive_count' => (int) ($agg->inactive_count ?? 0),
                'avg_fee_rupiah' => (int) round(((float) ($agg->avg_fee_cents ?? 0)) / 100),
                'tier_count' => $tierCount,
            ];
        });

        $view->with('productKpi', $kpi);
    }
}
