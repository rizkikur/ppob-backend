<?php

namespace App\Domain\Admin\Http\Controllers\Transaction;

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
use App\Domain\Transaction\Services\TransactionEventStreamer;
use App\Domain\Transaction\Services\TransactionTelemetryService;
use App\Domain\Wallet\Models\WalletMutation;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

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

        $transactions = $this->transactionService->filterTransactions($filters);
        $isV2 = $request->routeIs('admin.v2.*');
        $txSummary = $isV2 ? $this->transactionService->getFilteredSummary($filters) : null;

        // Render partial table only for Live Auto-Refresh or AJAX
        if ($request->ajax() || $request->header('X-Live-Refresh') === '1' || $request->query('live') === '1') {
            return view($this->adminView('admin.transactions.components._transaction_table'), [
                'transactions' => $transactions,
                'txSummary' => $txSummary,
            ]);
        }

        $providers = collect(Cache::remember('admin:dropdown:providers:arr', 300, fn () => Provider::query()->toBase()->select(['id', 'name', 'code', 'driver'])->orderBy('name')->get()->map(fn ($r) => (array) $r)->all()))->map(fn ($r) => (object) $r);
        $partners = collect(Cache::remember('admin:dropdown:partners:arr', 300, fn () => Partner::query()->toBase()->select(['id', 'name'])->orderBy('name')->get()->map(fn ($r) => (array) $r)->all()))->map(fn ($r) => (object) $r);

        $viewData = [
            'transactions' => $transactions,
            'providers' => $providers,
            'partners' => $partners,
            'filters' => $filters,
        ];

        if ($isV2) {
            $viewData['txSummary'] = $txSummary;
            $viewData['operators'] = collect(Cache::remember('admin:dropdown:operators:arr', 300, fn () => Operator::query()->active()->toBase()->select(['id', 'name'])->orderBy('name')->get()->map(fn ($r) => (array) $r)->all()))->map(fn ($r) => (object) $r);
            $viewData['productCodes'] = Cache::remember('admin:dropdown:product_codes:arr', 300, fn () => Product::query()->toBase()->select(['sku_code', 'name'])->orderBy('sku_code')->get()->map(fn ($r) => (array) $r)->all());
        }

        return view($this->adminView('admin.transactions.index'), $viewData);
    }

    /**
     * Server-Sent Events (SSE) stream for real-time filtered transaction updates.
     */
    public function stream(TransactionFilterRequest $request, TransactionEventStreamer $streamer): StreamedResponse
    {
        $filters = $request->validated();

        // Di Windows dengan PHP CLI dev server (single-process), stream tidak boleh menahan loop 25 detik
        // agar tidak memblokir request navigasi menu lain & mobile API.
        $isCliServerWindows = (php_sapi_name() === 'cli-server' && PHP_OS_FAMILY === 'Windows');
        $maxDuration = $isCliServerWindows ? 1 : max(1, min(60, (int) $request->query('duration', 25)));

        // Tutup lock session PHP segera agar request lain (klik menu, AJAX, mobile API) tidak tertahan
        if ($request->hasSession()) {
            $request->session()->save();
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        $response = new StreamedResponse(function () use ($filters, $streamer, $maxDuration, $isCliServerWindows) {
            if (PHP_SAPI !== 'cli' && ob_get_level() > 0) {
                ob_end_clean();
            }

            // Beri tahu EventSource browser untuk auto-reconnect setelah 3 detik
            if ($isCliServerWindows) {
                echo "retry: 3000\n\n";
            }

            $lastSeq = (int) Cache::get('sse:event:seq', 0);
            $startTime = time();
            $lastPing = time();

            echo "event: connected\n";
            echo 'data: '.json_encode(['status' => 'connected', 'filters' => $filters])."\n\n";

            if (function_exists('flush')) {
                flush();
            }

            while (time() - $startTime < $maxDuration) {
                if (connection_aborted()) {
                    break;
                }

                $currentSeq = (int) Cache::get('sse:event:seq', 0);
                if ($currentSeq > $lastSeq) {
                    $lastSeq = $currentSeq;
                    $latestEvent = Cache::get('sse:event:latest');

                    if ($latestEvent && $streamer->matchesFilter($latestEvent, $filters)) {
                        echo "event: transaction\n";
                        echo 'data: '.json_encode($latestEvent)."\n\n";

                        if (function_exists('flush')) {
                            flush();
                        }
                    }
                }

                if (time() - $lastPing >= 10) {
                    echo "event: ping\n";
                    echo 'data: {"time":'.time()."}\n\n";
                    if (function_exists('flush')) {
                        flush();
                    }
                    $lastPing = time();
                }

                usleep(250000);
            }
        });

        $response->headers->set('Content-Type', 'text/event-stream');
        $response->headers->set('Cache-Control', 'no-cache, no-transform');
        $response->headers->set('Connection', 'keep-alive');
        $response->headers->set('X-Accel-Buffering', 'no');

        return $response;
    }

    /**
     * Display detailed transaction information.
     */
    public function show(Transaction $transaction): View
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

        return view($this->adminView('admin.transactions.show'), [
            'transaction' => $transaction,
            'walletMutations' => $walletMutations,
            'auditLogs' => $auditLogs,
            'maskedProviderResponse' => $maskedProviderResponse,
            'telemetry' => $telemetry,
        ]);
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
            ->route($this->adminRoute('admin.transactions.show'), $transaction)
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
                ->route($this->adminRoute('admin.transactions.show'), $transaction)
                ->with('success', "Webhook callback untuk transaksi #{$transaction->id} berhasil di-dispatch ulang ke mitra.");
        } catch (\Throwable $e) {
            return redirect()
                ->route($this->adminRoute('admin.transactions.show'), $transaction)
                ->with('error', "Gagal me-retry webhook: {$e->getMessage()}");
        }
    }
}
