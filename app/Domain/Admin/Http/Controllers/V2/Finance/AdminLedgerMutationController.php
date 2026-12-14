<?php

namespace App\Domain\Admin\Http\Controllers\V2\Finance;

use App\Domain\Admin\Http\Controllers\Concerns\ResolvesAdminView;
use App\Domain\Admin\Http\Requests\ExportLedgerCsvRequest;
use App\Domain\Admin\Services\AdminFinanceService;
use App\Domain\Wallet\Models\Wallet;
use App\Domain\Wallet\Models\WalletMutation;
use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminLedgerMutationController extends Controller
{
    use ResolvesAdminView;

    public function __construct(
        protected AdminFinanceService $financeService
    ) {}

    /**
     * Display paginated wallet balance mutations.
     */
    public function index(Request $request): View
    {
        $today = now()->toDateString();
        $hasDateFilter = $request->has('start_date') || $request->has('end_date');

        $filters = $request->validate([
            'type' => ['nullable', 'string', 'in:credit,debit'],
            'reference_type' => ['nullable', 'string', 'in:transaction,topup,refund,adjustment'],
            'search' => ['nullable', 'string', 'max:100'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $filters = array_merge($filters, [
            'start_date' => $hasDateFilter ? $request->input('start_date') : $today,
            'end_date' => $hasDateFilter ? $request->input('end_date') : $today,
        ]);

        $mutations = $this->financeService->getLedgerMutations($filters, 25);

        if ($request->ajax() || $request->header('X-Live-Refresh') === '1') {
            return view($this->adminView('admin.finance.ledger.components._ledger_table'), [
                'mutations' => $mutations,
            ]);
        }

        $ledgerMetrics = null;
        if ($request->routeIs('admin.v2.*')) {
            $baseQuery = WalletMutation::query();
            if (! empty($filters['start_date']) && ! empty($filters['end_date'])) {
                $start = min($filters['start_date'], $filters['end_date']);
                $end = max($filters['start_date'], $filters['end_date']);
                $baseQuery->whereBetween('created_at', [
                    Carbon::parse($start)->startOfDay(),
                    Carbon::parse($end)->endOfDay(),
                ]);
            } elseif (! empty($filters['start_date'])) {
                $baseQuery->where('created_at', '>=', Carbon::parse($filters['start_date'])->startOfDay());
            } elseif (! empty($filters['end_date'])) {
                $baseQuery->where('created_at', '<=', Carbon::parse($filters['end_date'])->endOfDay());
            }

            $mismatchWallets = DB::table('wallets as w')
                ->leftJoinSub(
                    WalletMutation::query()
                        ->select('wallet_id', DB::raw('MAX(id) as latest_id'))
                        ->groupBy('wallet_id'),
                    'lm',
                    'lm.wallet_id',
                    '=',
                    'w.id'
                )
                ->leftJoin('wallet_mutations as wm', 'wm.id', '=', 'lm.latest_id')
                ->where(function ($q) {
                    $q->where(function ($q2) {
                        $q2->whereNull('wm.id')
                            ->where('w.balance_cents', '!=', 0);
                    })->orWhere(function ($q2) {
                        $q2->whereNotNull('wm.id')
                            ->whereColumn('w.balance_cents', '!=', 'wm.balance_after_cents');
                    })->orWhere('w.balance_cents', '<', 0);
                })
                ->count();

            $ledgerMetrics = [
                'total_credit_cents' => (int) (clone $baseQuery)
                    ->where('type', WalletMutation::TYPE_CREDIT)
                    ->sum('amount_cents'),
                'total_debit_cents' => (int) (clone $baseQuery)
                    ->where('type', WalletMutation::TYPE_DEBIT)
                    ->sum('amount_cents'),
                'total_float_cents' => (int) Wallet::query()->sum('balance_cents'),
                'integrity_mismatch_count' => (int) $mismatchWallets,
            ];
        }

        return view($this->adminView('admin.finance.ledger.index'), [
            'mutations' => $mutations,
            'filters' => $filters,
            'ledgerMetrics' => $ledgerMetrics,
        ]);
    }

    /**
     * Display detailed information for a single ledger mutation.
     */
    public function show(WalletMutation $mutation): View
    {
        $mutation->loadMissing(['wallet.user']);

        return view('admin.v2.finance.ledger.show', [
            'mutation' => $mutation,
        ]);
    }

    /**
     * Render printable receipt / journal proof for a ledger mutation.
     */
    public function print(WalletMutation $mutation): View
    {
        $mutation->loadMissing(['wallet.user']);

        return view('admin.v2.finance.ledger.print', [
            'mutation' => $mutation,
        ]);
    }

    /**
     * Stream CSV export of ledger mutations.
     */
    public function exportCsv(ExportLedgerCsvRequest $request): StreamedResponse
    {
        return $this->financeService->streamExportLedgerCsv($request->validated());
    }
}
