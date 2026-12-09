<?php

namespace App\Domain\Admin\View\Composers;

use App\Domain\Shared\ValueObjects\Money;
use App\Domain\Transaction\Models\DailyTransactionMetric;
use App\Domain\Transaction\Models\Transaction;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class DashboardV2Composer
{
    /**
     * Inject Stitch V2 dashboard widgets data without altering V1 controller flow.
     */
    public function compose(View $view): void
    {
        $v2Data = Cache::remember('admin:dashboard:v2_widgets', 30, function () {
            $today = Carbon::today();
            $yesterday = Carbon::yesterday();

            // 1. Yesterday comparison for % delta
            $yesterdayAgg = DailyTransactionMetric::where('metric_date', $yesterday->toDateString())
                ->selectRaw('COALESCE(SUM(total_count), 0) as total_count, COALESCE(SUM(gmv_cents), 0) as gmv_cents')
                ->first();

            $yesterdayCount = (int) ($yesterdayAgg->total_count ?? 0);
            $yesterdayGmvRupiah = (int) (($yesterdayAgg->gmv_cents ?? 0) / 100);

            // 2. Last 7 days volume (in Rupiah)
            $start7d = $today->copy()->subDays(6);
            $dailyRows = DailyTransactionMetric::whereBetween('metric_date', [$start7d->toDateString(), $today->toDateString()])
                ->selectRaw('metric_date, COALESCE(SUM(gmv_cents), 0) as gmv_cents')
                ->groupBy('metric_date')
                ->pluck('gmv_cents', 'metric_date');

            $weeklyVolume = [];
            $maxGmv = 1;
            $dayNames = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];

            for ($i = 6; $i >= 0; $i--) {
                $d = $today->copy()->subDays($i);
                $dateKey = $d->toDateString();
                $gmvRupiah = (int) (($dailyRows[$dateKey] ?? 0) / 100);
                if ($gmvRupiah > $maxGmv) {
                    $maxGmv = $gmvRupiah;
                }
                $weeklyVolume[] = [
                    'label' => $dayNames[$d->dayOfWeek],
                    'date' => $dateKey,
                    'gmv_rupiah' => $gmvRupiah,
                    'is_today' => $i === 0,
                ];
            }

            foreach ($weeklyVolume as &$day) {
                $day['height_pct'] = $maxGmv > 0 ? max(8, (int) round(($day['gmv_rupiah'] / $maxGmv) * 100)) : 8;
                $day['short_value'] = $day['gmv_rupiah'] >= 1000000
                    ? number_format($day['gmv_rupiah'] / 1000000, 1, ',', '.')
                    : number_format($day['gmv_rupiah'] / 1000, 0, ',', '.').'rb';
            }
            unset($day);

            // 3. Top Services breakdown today
            $topRows = Transaction::query()
                ->join('products', 'transactions.product_id', '=', 'products.id')
                ->leftJoin('product_categories', 'products.category_id', '=', 'product_categories.id')
                ->whereBetween('transactions.created_at', [$today->copy()->startOfDay(), $today->copy()->endOfDay()])
                ->selectRaw("COALESCE(product_categories.name, 'Lainnya') as category_name, COUNT(*) as trx_count")
                ->groupBy('category_name')
                ->orderByDesc('trx_count')
                ->limit(4)
                ->get();

            $totalTop = (int) $topRows->sum('trx_count');
            $topServices = $topRows->map(function ($row) use ($totalTop) {
                $pct = $totalTop > 0 ? (int) round(($row->trx_count / $totalTop) * 100) : 0;

                return [
                    'name' => (string) $row->category_name,
                    'count' => (int) $row->trx_count,
                    'pct' => $pct,
                ];
            })->all();

            // 4. Recent 8 transactions
            $recentTransactions = Transaction::query()
                ->with(['product:id,name,sku_code'])
                ->select(['id', 'reference_no', 'product_id', 'customer_number', 'sell_price_cents', 'status', 'created_at'])
                ->latest('id')
                ->limit(8)
                ->get()
                ->map(fn (Transaction $t) => [
                    'id' => $t->id,
                    'reference_id' => $t->reference_no ?? (string) $t->id,
                    'product_name' => $t->product?->name ?? '-',
                    'customer_no' => $t->customer_number,
                    'amount_formatted' => $t->sell_price_cents instanceof Money ? $t->sell_price_cents->format() : 'Rp 0',
                    'time_wib' => $t->created_at?->timezone('Asia/Jakarta')->format('H:i').' WIB',
                    'status' => $t->status,
                ])->all();

            return [
                'yesterday_count' => $yesterdayCount,
                'yesterday_gmv_rupiah' => $yesterdayGmvRupiah,
                'weekly_volume' => $weeklyVolume,
                'date_range_label' => $start7d->translatedFormat('d').'–'.$today->translatedFormat('d M Y'),
                'top_services' => $topServices,
                'recent_transactions' => $recentTransactions,
            ];
        });

        $view->with('v2', $v2Data);
    }
}
