<?php

namespace App\Domain\Admin\Http\Controllers\V2\Finance;

use App\Domain\Admin\Http\Controllers\Concerns\ResolvesAdminView;
use App\Domain\Admin\Services\AdminProviderManagementService;
use App\Domain\Admin\Services\AdminReconciliationService;
use App\Domain\Product\Models\Provider;
use App\Domain\Wallet\Models\Wallet;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AdminReconciliationController extends Controller
{
    use ResolvesAdminView;

    public function __construct(
        protected AdminReconciliationService $reconciliationService
    ) {}

    /**
     * Display the legacy provider-balance reconciliation page.
     */
    public function index(Request $request): View
    {
        if ($request->boolean('refresh')) {
            foreach (Provider::pluck('code') as $code) {
                Cache::forget("reconciliation:upstream_balance:{$code}");
            }
        }

        $reconciliations = $this->reconciliationService->compareProviderBalances();
        $totalFloatCents = (int) Wallet::query()->sum('balance_cents');

        return view($this->adminView('admin.finance.reconciliation.index'), [
            'reconciliations' => $reconciliations,
            'totalFloatCents' => $totalFloatCents,
            'lastSyncedAt' => now()->timezone('Asia/Jakarta')->format('d M Y H:i:s').' WIB',
        ]);
    }

    public function balances(): View
    {
        $providers = Provider::query()->orderBy('name')->get([
            'id', 'name', 'code', 'is_active', 'supports_balance_api', 'balance_alert_threshold_cents',
        ]);
        $balances = Cache::many($providers->map(fn (Provider $provider): string => 'provider:v2:'.$provider->id.':balance')->all());

        return view($this->adminView('admin.finance.reconciliation.balances'), [
            'providers' => $providers,
            'balances' => $balances,
        ]);
    }

    public function checkBalance(Provider $provider, AdminProviderManagementService $providerService): RedirectResponse
    {
        $result = $providerService->checkLiveProviderBalance($provider);

        return redirect()->route($this->adminRoute('admin.finance.reconciliation.balances'))
            ->with($result['success'] ? 'success' : 'error', $result['message']);
    }

    /**
     * Display stored supplier settlement reports and their transaction discrepancies in V2.
     */
    public function settlements(Request $request): View
    {
        $filters = $request->validate([
            'provider_id' => ['nullable', 'integer', 'exists:providers,id'],
            'report_date' => ['nullable', 'date_format:Y-m-d'],
            'resolution' => ['nullable', 'in:unresolved,resolved_manual,resolved_auto,ignored'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $latestReportDate = DB::table('reconciliation_reports')
            ->when(isset($filters['provider_id']), fn ($query) => $query->where('provider_id', $filters['provider_id']))
            ->max('report_date');
        $reportDate = $filters['report_date'] ?? $latestReportDate;

        $reports = DB::table('reconciliation_reports as reports')
            ->join('providers', 'providers.id', '=', 'reports.provider_id')
            ->when($reportDate, fn ($query) => $query->whereDate('reports.report_date', $reportDate))
            ->when(isset($filters['provider_id']), fn ($query) => $query->where('reports.provider_id', $filters['provider_id']));

        $summary = (clone $reports)
            ->selectRaw('COALESCE(SUM(reports.total_transactions_local), 0) as transactions_local')
            ->selectRaw('COALESCE(SUM(reports.total_transactions_supplier), 0) as transactions_supplier')
            ->selectRaw('COALESCE(SUM(reports.discrepancy_count), 0) as discrepancy_count')
            ->selectRaw('COALESCE(SUM(reports.discrepancy_amount_cents), 0) as discrepancy_amount_cents')
            ->selectRaw("SUM(CASE WHEN reports.status = 'clean' THEN 1 ELSE 0 END) as clean_provider_count")
            ->first();

        $discrepancies = $this->reconciliationService
            ->buildDiscrepanciesQuery($filters, $reportDate)
            ->paginate(25)
            ->withQueryString();

        return view($this->adminView('admin.finance.reconciliation.index'), [
            'summary' => $summary,
            'discrepancies' => $discrepancies,
            'providers' => Provider::query()->orderBy('name')->get(['id', 'name']),
            'reportDate' => $reportDate,
            'filters' => $filters,
            'hasReports' => DB::table('reconciliation_reports')->exists(),
        ]);
    }
}
