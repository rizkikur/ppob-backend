<?php

namespace App\Domain\Admin\Http\Controllers\V2\Transaction;

use App\Domain\Admin\Http\Controllers\Concerns\ResolvesAdminView;
use App\Domain\Admin\Http\Requests\ManualStatusOverrideRequest;
use App\Domain\Admin\Http\Requests\TransactionFilterRequest;
use App\Domain\Admin\Models\Admin;
use App\Domain\Admin\Models\AdminAuditLog;
use App\Domain\Admin\Services\AdminTransactionManagementService;
use App\Domain\Partner\Models\Partner;
use App\Domain\Product\Models\Operator;
use App\Domain\Product\Models\Product;
use App\Domain\Product\Models\Provider;
use App\Domain\Transaction\Models\Transaction;
use App\Domain\Transaction\Services\TransactionTelemetryService;
use App\Domain\Wallet\Models\WalletMutation;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

class AdminTransactionController extends Controller
{
    use ResolvesAdminView;

    public function __construct(
        protected AdminTransactionManagementService $transactionService
    ) {}

    /**
     * Display a listing of transactions with filters and search.
     */
    public function index(TransactionFilterRequest $request)
    {
        $filters = $request->validated();

        // Default setting: rentang tanggal hari ini jika belum ditentukan
        if (! $request->has('date_start') && ! $request->has('date_end')) {
            $today = now()->toDateString();
            $filters['date_start'] = $today;
            $filters['date_end'] = $today;
        } elseif (! empty($filters['date_start']) && ! empty($filters['date_end'])) {
            // Sanitasi: jika tanggal awal > tanggal akhir, swap agar query aman
            if ($filters['date_start'] > $filters['date_end']) {
                $temp = $filters['date_start'];
                $filters['date_start'] = $filters['date_end'];
                $filters['date_end'] = $temp;
            }
        }

        $transactions = $this->transactionService->listTransactionsV2($filters);
        $summaryFilters = Arr::except($filters, ['export', 'live']);
        $summarize = fn () => $this->transactionService->getFilteredSummary($summaryFilters, exactSearch: true);
        $txSummary = $request->header('X-Transactions-Poll') === '1'
            ? Cache::remember('admin:v2:transactions:summary:'.hash('sha256', json_encode($summaryFilters)), 15, $summarize)
            : $summarize();
        $listContext = $request->safe()->except(['export', 'live']);
        if ($transactions->currentPage() > 1) {
            $listContext['page'] = $transactions->currentPage();
        }

        // Render partial table only for Live Auto-Refresh or AJAX
        if ($request->ajax() || $request->header('X-Live-Refresh') === '1' || $request->query('live') === '1') {
            return view('admin.v2.transactions.components._transaction_table', [
                'transactions' => $transactions,
                'txSummary' => $txSummary,
                'listContext' => $listContext,
            ]);
        }

        $providers = collect(Cache::remember('admin:dropdown:providers:arr', 300, fn () => Provider::query()->toBase()->select(['id', 'name', 'code', 'driver'])->orderBy('name')->get()->map(fn ($r) => (array) $r)->all()))->map(fn ($r) => (object) $r);
        $partners = collect(Cache::remember('admin:dropdown:partners:arr', 300, fn () => Partner::query()->toBase()->select(['id', 'name'])->orderBy('name')->get()->map(fn ($r) => (array) $r)->all()))->map(fn ($r) => (object) $r);
        $operators = collect(Cache::remember('admin:dropdown:operators:arr', 300, fn () => Operator::query()->active()->toBase()->select(['id', 'name'])->orderBy('name')->get()->map(fn ($r) => (array) $r)->all()))->map(fn ($r) => (object) $r);
        $productCodes = Cache::remember('admin:dropdown:product_codes:arr', 300, fn () => Product::query()->toBase()->select(['sku_code', 'name'])->orderBy('sku_code')->get()->map(fn ($r) => (array) $r)->all());

        return view('admin.v2.transactions.index', [
            'transactions' => $transactions,
            'providers' => $providers,
            'partners' => $partners,
            'filters' => $filters,
            'txSummary' => $txSummary,
            'listContext' => $listContext,
            'operators' => $operators,
            'productCodes' => $productCodes,
        ]);
    }

    /**
     * Display detailed transaction information.
     */
    public function show(Request $request, Transaction $transaction): View
    {
        $transaction->loadMissing([
            'user.wallet',
            'user.userTier',
            'product.provider',
            'product.category',
            'product.operator',
            'partner',
            'supplier',
            'originalSupplier',
            'inquiry',
            'webhookDeliveries.partner',
        ]);

        $walletMutations = WalletMutation::query()
            ->where('user_id', $transaction->user_id)
            ->where('reference_id', $transaction->id)
            ->whereIn('reference_type', [WalletMutation::REF_TRANSACTION, WalletMutation::REF_REFUND])
            ->latest('id')
            ->get();

        $auditLogs = AdminAuditLog::query()
            ->with('admin')
            ->whereIn('target_type', [class_basename($transaction), Transaction::class])
            ->where('target_id', (string) $transaction->id)
            ->latest('created_at')
            ->get();

        $maskedProviderResponse = $this->transactionService->maskSensitivePayload(
            $transaction->provider_response
        );

        $telemetry = app(TransactionTelemetryService::class)->getTelemetry($transaction);

        return view('admin.v2.transactions.show', [
            'transaction' => $transaction,
            'walletMutations' => $walletMutations,
            'auditLogs' => $auditLogs,
            'maskedProviderResponse' => $maskedProviderResponse,
            'telemetry' => $telemetry,
            'listUrl' => $this->transactionListUrl($request),
        ]);
    }

    private function transactionListUrl(Request $request): string
    {
        $context = $request->query()['list'] ?? null;
        if (! is_array($context)) {
            return route('admin.v2.transactions.index');
        }

        $filterRequest = TransactionFilterRequest::create('/', 'GET', $context);
        $rules = Arr::except($filterRequest->rules(), ['export', 'live']);
        $validator = Validator::make($context, [...$rules, 'page' => ['sometimes', 'integer', 'min:1']]);
        $filterRequest->withValidator($validator);

        return route('admin.v2.transactions.index', $validator->fails() ? [] : $validator->validated());
    }

    /**
     * Manually override transaction status.
     */
    public function overrideStatus(Transaction $transaction, ManualStatusOverrideRequest $request): RedirectResponse
    {
        /** @var Admin $admin */
        $admin = auth('admin')->user();

        $this->transactionService->overrideStatus(
            transaction: $transaction,
            admin: $admin,
            newStatus: $request->validated('status'),
            reason: $request->validated('reason')
        );

        return redirect()
            ->route('admin.v2.transactions.show', $transaction)
            ->with('success', "Status transaksi #{$transaction->id} berhasil diubah ke {$request->validated('status')}.");
    }

    /**
     * Re-dispatch webhook callback to B2B partner for this transaction.
     */
    public function retryWebhook(Transaction $transaction): RedirectResponse
    {
        /** @var Admin $admin */
        $admin = auth('admin')->user();

        try {
            $this->transactionService->retryWebhook($transaction, $admin);

            return redirect()
                ->route('admin.v2.transactions.show', $transaction)
                ->with('success', "Webhook callback untuk transaksi #{$transaction->id} berhasil di-dispatch ulang ke mitra.");
        } catch (\Throwable $e) {
            return redirect()
                ->route('admin.v2.transactions.show', $transaction)
                ->with('error', "Gagal me-retry webhook: {$e->getMessage()}");
        }
    }
}
