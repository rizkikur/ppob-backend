<?php

namespace App\Domain\Admin\Services;

use App\Domain\Admin\Models\Admin;
use App\Domain\Partner\Jobs\DeliverWebhookJob;
use App\Domain\Partner\Models\WebhookDelivery;
use App\Domain\Ppob\Services\PpobService;
use App\Domain\Transaction\Models\Transaction;
use App\Domain\Transaction\Services\TransactionService;
use App\Domain\Wallet\Models\WalletMutation;
use App\Domain\Wallet\Services\WalletService;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminTransactionManagementService
{
    public function __construct(
        protected WalletService $walletService,
        protected AdminAuditLogService $auditLogService,
        protected ?PpobService $ppobService = null
    ) {}

    private function getPpobService(): PpobService
    {
        return $this->ppobService ?? app(PpobService::class);
    }

    /**
     * Build base query with all essential debug relations and filters.
     *
     * @param  array<string, mixed>  $filters
     */
    public function buildQuery(array $filters, bool $exactSearch = false): Builder
    {
        return $this->filteredQuery($filters, $exactSearch)
            ->select([
                'id',
                'user_id',
                'product_id',
                'partner_id',
                'supplier_id',
                'original_supplier_id',
                'inquiry_id',
                'customer_number',
                'amount_cents',
                'sell_price_cents',
                'status',
                'idempotency_key',
                'provider_ref',
                'provider_response',
                'failure_reason',
                'is_failover',
                'created_at',
                'updated_at',
            ])
            ->with([
                'user' => fn ($q) => $q->select(['id', 'name', 'phone', 'user_tier_id']),
                'user.userTier' => fn ($q) => $q->select(['id', 'name', 'label']),
                'product' => fn ($q) => $q->select(['id', 'category_id', 'provider_id', 'operator_id', 'name', 'sku_code', 'base_price_cents']),
                'product.provider' => fn ($q) => $q->select(['id', 'name']),
                'product.category' => fn ($q) => $q->select(['id', 'name', 'code']),
                'partner' => fn ($q) => $q->select(['id', 'name', 'code']),
                'supplier' => fn ($q) => $q->select(['id', 'name']),
                'originalSupplier' => fn ($q) => $q->select(['id', 'name']),
                'inquiry' => fn ($q) => $q->select(['id', 'customer_number']),
            ])->latest('created_at');
    }

    private function filteredQuery(array $filters, bool $exactSearch): Builder
    {
        $query = Transaction::query();

        // Search Keyword (ID, customer number, provider ref, idempotency key)
        if ($exactSearch && ! empty($filters['q'])) {
            $term = trim($filters['q']);
            $query->where(function (Builder $query) use ($term) {
                $query->where('customer_number', $term)
                    ->orWhere('reference_no', $term)
                    ->orWhere('provider_ref', $term)
                    ->orWhere('idempotency_key', $term);

                $id = $this->numericTransactionId($term);
                if ($id !== null) {
                    $query->orWhere('id', $id);
                }
            });
        } elseif (! empty($filters['q'])) {
            $q = trim($filters['q']);
            $query->where(function ($sub) use ($q) {
                if (is_numeric($q)) {
                    $sub->orWhere('id', (int) $q);
                    $sub->orWhere('reference_no', $q);
                    // Jika nomor HP Indonesia (awalan 08 atau 628), utamakan prefix match agar B-Tree index terpakai
                    if (str_starts_with($q, '08') || str_starts_with($q, '628')) {
                        $sub->orWhere('customer_number', 'like', "{$q}%");
                    } else {
                        $sub->orWhere('customer_number', 'like', "%{$q}%");
                    }
                } else {
                    $sub->orWhere('customer_number', 'like', "%{$q}%");
                }

                // Jika format idempotency key / UUID, exact match ke unique index
                if (str_starts_with($q, 'DEMO-IDEMP-') || str_starts_with($q, 'idem-') || strlen($q) === 36) {
                    $sub->orWhere('idempotency_key', $q);
                } else {
                    $sub->orWhere('idempotency_key', 'like', "%{$q}%");
                }

                $sub->orWhere('provider_ref', 'like', "%{$q}%");
            });
        }

        // Specific ID Transaksi filter (Stitch V2)
        if ($exactSearch && isset($filters['tx_id']) && $filters['tx_id'] !== '') {
            $term = trim($filters['tx_id']);
            $id = $this->numericTransactionId($term);
            if ($id !== null) {
                $query->where('id', $id);
            } elseif (preg_match('/\ATRX-([0-9]+)\z/', $term, $matches) && ($id = $this->numericTransactionId($matches[1])) !== null) {
                $query->where(fn (Builder $query) => $query->where('reference_no', $term)
                    ->orWhere(fn (Builder $query) => $query->whereNull('reference_no')->where('id', $id)));
            } else {
                $query->where('reference_no', $term);
            }
        } elseif (! empty($filters['tx_id'])) {
            $txId = trim((string) $filters['tx_id']);
            $query->where(function ($sub) use ($txId) {
                if (is_numeric($txId)) {
                    $sub->orWhere('id', (int) $txId);
                }
                $sub->orWhere('reference_no', 'like', "%{$txId}%");
            });
        }

        // Specific Customer Number filter (Stitch V2)
        if ($exactSearch && isset($filters['customer_number']) && $filters['customer_number'] !== '') {
            $query->where('customer_number', trim($filters['customer_number']));
        } elseif (! empty($filters['customer_number'])) {
            $cust = trim((string) $filters['customer_number']);
            $query->where('customer_number', 'like', "%{$cust}%");
        }

        // Operator filter (Stitch V2)
        if (! empty($filters['operator_id'])) {
            $operatorId = (int) $filters['operator_id'];
            $query->whereHas('product', fn ($p) => $p->where('operator_id', $operatorId));
        }

        // SKU Code filter (Stitch V2)
        if (! empty($filters['sku_code'])) {
            $sku = trim((string) $filters['sku_code']);
            $query->whereHas('product', fn ($p) => $p->where('sku_code', $sku));
        }

        // Denom (Sell Price in Rupiah) filter (Stitch V2)
        if (! empty($filters['denom'])) {
            $denomCents = (int) $filters['denom'] * 100;
            $query->where('sell_price_cents', $denomCents);
        }

        // Status Filter
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        // Provider Filter
        if (! empty($filters['provider_id'])) {
            $providerId = (int) $filters['provider_id'];
            $query->where(function ($sub) use ($providerId) {
                $sub->where('supplier_id', $providerId)
                    ->orWhereHas('product', fn ($p) => $p->where('provider_id', $providerId));
            });
        }

        // Failover Route Filter
        if (isset($filters['is_failover']) && $filters['is_failover'] !== '') {
            $query->where('is_failover', (bool) $filters['is_failover']);
        }

        // Partner B2B Filter
        if (! empty($filters['partner_id'])) {
            $query->where('partner_id', (int) $filters['partner_id']);
        }

        // Date Range Filter (sargable timestamp bounds to preserve created_at index usage)
        if (! empty($filters['date_start']) && ! empty($filters['date_end'])) {
            $start = min($filters['date_start'], $filters['date_end']);
            $end = max($filters['date_start'], $filters['date_end']);
            $query->whereBetween('created_at', [
                Carbon::parse($start)->startOfDay(),
                Carbon::parse($end)->endOfDay(),
            ]);
        } elseif (! empty($filters['date_start'])) {
            $query->where('created_at', '>=', Carbon::parse($filters['date_start'])->startOfDay());
        } elseif (! empty($filters['date_end'])) {
            $query->where('created_at', '<=', Carbon::parse($filters['date_end'])->endOfDay());
        }

        return $query;
    }

    private function numericTransactionId(string $value): ?int
    {
        if (! ctype_digit($value)) {
            return null;
        }

        $id = filter_var(ltrim($value, '0'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return $id === false ? null : $id;
    }

    /**
     * Filter and paginate transactions with related relations using zero-count simplePaginate.
     *
     * @param  array<string, mixed>  $filters
     */
    public function filterTransactions(array $filters): Paginator
    {
        return $this->buildQuery($filters)->simplePaginate(25)->withQueryString();
    }

    /** @param array<string, mixed> $filters */
    public function listTransactionsV2(array $filters): Paginator
    {
        return $this->filteredQuery($filters, exactSearch: true)
            ->select([
                'id', 'reference_no', 'user_id', 'product_id', 'partner_id', 'supplier_id',
                'customer_number', 'amount_cents', 'sell_price_cents', 'status', 'provider_response', 'created_at',
            ])
            ->with([
                'user:id,name',
                'product:id,provider_id,name,sku_code',
                'product.provider:id,name',
                'partner:id,name',
                'supplier:id,name',
            ])
            ->latest('created_at')
            ->orderByDesc('id')
            ->simplePaginate(25)
            ->withQueryString();
    }

    /**
     * Compute aggregate summary totals for active transaction filters (Stitch V2).
     *
     * @param  array<string, mixed>  $filters
     * @return array{count: int, total_sell_rupiah: int, total_hpp_rupiah: int, total_profit_rupiah: int}
     */
    public function getFilteredSummary(array $filters, bool $exactSearch = false): array
    {
        $agg = $this->filteredQuery($filters, $exactSearch)
            ->toBase()
            ->selectRaw('COUNT(*) as total_count, COALESCE(SUM(sell_price_cents), 0) as total_sell_cents, COALESCE(SUM(amount_cents), 0) as total_hpp_cents')
            ->first();

        $sellRupiah = (int) round(((int) ($agg->total_sell_cents ?? 0)) / 100);
        $hppRupiah = (int) round(((int) ($agg->total_hpp_cents ?? 0)) / 100);

        return [
            'count' => (int) ($agg->total_count ?? 0),
            'total_sell_rupiah' => $sellRupiah,
            'total_hpp_rupiah' => $hppRupiah,
            'total_profit_rupiah' => $sellRupiah - $hppRupiah,
        ];
    }

    /**
     * Export filtered transactions into streaming CSV.
     *
     * @param  array<string, mixed>  $filters
     */
    public function exportTransactionsCsv(array $filters): StreamedResponse
    {
        $filename = 'transaksi-ppob-'.now()->format('Ymd-His').'.csv';
        $query = $this->buildQuery($filters);
        $limit = (int) config('admin.sync_transaction_export_limit', 5000);
        $transactionIds = (clone $query)->reorder()->select('id')->limit($limit + 1)->toBase()->pluck('id');

        abort_if(
            $transactionIds->count() > $limit,
            422,
            "Export CSV langsung maksimal {$limit} transaksi. Persempit filter atau gunakan export asinkron di halaman Transaksi Admin V1.",
        );

        $query->whereIntegerInRaw('id', $transactionIds->all())->orderByDesc('id');

        return response()->streamDownload(function () use ($query) {
            $handle = fopen('php://output', 'w');
            // Write UTF-8 BOM for Excel compatibility
            fprintf($handle, chr(0xEF).chr(0xBB).chr(0xBF));

            fputcsv($handle, [
                'ID Transaksi',
                'Tanggal',
                'Waktu',
                'Nama User',
                'No HP User',
                'Tier User',
                'Produk',
                'Kode SKU',
                'No Tujuan / Pelanggan',
                'Modal Upstream (Rp)',
                'Harga Jual (Rp)',
                'Margin Laba (Rp)',
                'Status',
                'Provider Eksekusi',
                'Ref Provider',
                'Serial Number / Token PLN',
                'Rute Failover',
                'Mitra B2B',
                'Idempotency Key',
                'Alasan Gagal / Catatan',
            ]);

            $query->chunk(200, function ($transactions) use ($handle) {
                foreach ($transactions as $trx) {
                    $sn = $trx->provider_response['sn'] ?? '-';
                    $baseCost = $trx->amount_cents ? $trx->amount_cents->toRupiah() : 0;
                    $sellPrice = $trx->sell_price_cents ? $trx->sell_price_cents->toRupiah() : 0;
                    $margin = $sellPrice - $baseCost;

                    fputcsv($handle, [
                        $trx->id,
                        $trx->created_at?->format('Y-m-d'),
                        $trx->created_at?->format('H:i:s'),
                        $trx->user?->name ?? 'Guest',
                        $trx->user?->phone ?? '-',
                        $trx->user?->userTier?->label ?? $trx->user?->userTier?->name ?? '-',
                        $trx->product?->name ?? 'SKU #'.$trx->product_id,
                        $trx->product?->sku_code ?? '-',
                        $trx->customer_number,
                        $baseCost,
                        $sellPrice,
                        $margin,
                        strtoupper($trx->status),
                        $trx->product?->provider?->name ?? $trx->supplier?->name ?? '-',
                        $trx->provider_ref ?? '-',
                        $sn,
                        $trx->is_failover ? 'YA (Failover)' : 'TIDAK (Primary)',
                        $trx->partner?->name ?? '-',
                        $trx->idempotency_key,
                        $trx->failure_reason ?? '-',
                    ]);
                }
            });

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    /**
     * Re-dispatch webhook delivery to B2B partner for this transaction.
     */
    public function retryWebhook(Transaction $transaction, Admin $admin): WebhookDelivery
    {
        $transaction->loadMissing(['partner', 'product']);

        if (! $transaction->partner) {
            throw new \RuntimeException('Transaksi ini bukan berasal dari mitra B2B (tidak memiliki webhook callback).');
        }

        $delivery = WebhookDelivery::firstOrCreate(
            [
                'partner_id' => $transaction->partner_id,
                'transaction_id' => $transaction->id,
            ],
            [
                'callback_url' => $transaction->partner->callback_url ?? '',
                'status' => 'pending',
                'attempt' => 1,
            ]
        );

        // Reset status to pending so job will process it
        $delivery->update([
            'status' => 'pending',
            'response_code' => null,
            'response_body' => null,
            'next_retry_at' => now(),
        ]);

        DeliverWebhookJob::dispatch($delivery->id);

        $this->auditLogService->log(
            admin: $admin,
            action: 'transaction.webhook_retry',
            target: $transaction,
            changes: ['delivery_id' => $delivery->id],
            reason: "Manual retry webhook callback ke mitra {$transaction->partner->name}"
        );

        return $delivery;
    }

    /**
     * Requery transaction status from upstream provider.
     *
     * @return array<string, mixed>
     */
    public function requeryProvider(Transaction $transaction, Admin $admin): array
    {
        $transaction->loadMissing(['product.provider', 'supplier', 'user']);

        $ref = (string) ($transaction->provider_ref ?? $transaction->id);
        $result = $this->getPpobService()->checkStatus($transaction->product, $ref, $transaction->supplier);

        $providerStatus = $result['status'] ?? 'pending';
        $oldStatus = $transaction->status;

        if ($oldStatus === Transaction::STATUS_PROCESSING) {
            $transactions = app(TransactionService::class);

            if ($providerStatus === 'success') {
                $transaction = $transactions->markSuccess($transaction, $result['provider_ref'] ?? $ref, $result['raw'] ?? $result);
            } elseif ($providerStatus === 'failed') {
                $transaction = $transactions->failAndRefund(
                    $transaction,
                    $result['message'] ?? 'Provider reported transaction failed',
                    $result['raw'] ?? $result
                );
            }
        }

        $this->auditLogService->log(
            admin: $admin,
            action: 'transaction.requery',
            target: $transaction,
            changes: [
                'status_before' => $oldStatus,
                'status_after' => $transaction->status,
                'provider_result' => $result,
            ],
            reason: "Manual requery ke provider untuk transaksi #{$transaction->id}"
        );

        return $result;
    }

    /**
     * Process manual refund back to user wallet.
     *
     * @throws ValidationException
     */
    public function processManualRefund(Transaction $transaction, Admin $admin, string $reason): void
    {
        DB::transaction(function () use ($transaction, $admin, $reason) {
            /** @var Transaction $locked */
            $locked = Transaction::where('id', $transaction->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === Transaction::STATUS_REFUNDED) {
                throw ValidationException::withMessages([
                    'refund' => 'Transaksi sudah pernah direfund sebelumnya.',
                ]);
            }

            // Check existing refund mutation in wallet ledger
            $alreadyRefunded = WalletMutation::where('reference_type', WalletMutation::REF_REFUND)
                ->where('reference_id', $locked->id)
                ->exists();

            if ($alreadyRefunded) {
                throw ValidationException::withMessages([
                    'refund' => 'Mutasi refund untuk transaksi ini sudah tercatat di sistem.',
                ]);
            }

            if (! in_array($locked->status, [Transaction::STATUS_FAILED, Transaction::STATUS_PENDING], true)) {
                throw ValidationException::withMessages([
                    'refund' => 'Refund manual tersedia untuk transaksi gagal atau yang belum dikirim. Jika masih diproses, cek status ke supplier terlebih dahulu.',
                ]);
            }

            $oldStatus = $locked->status;

            // Credit wallet via WalletService
            $this->walletService->credit(
                user: $locked->user,
                amount: $locked->sell_price_cents,
                referenceType: WalletMutation::REF_REFUND,
                referenceId: $locked->id,
                note: "Manual refund transaksi #{$locked->id}. Alasan: {$reason}"
            );

            // Update status to REFUNDED
            $locked->update([
                'status' => Transaction::STATUS_REFUNDED,
                'failure_reason' => $locked->failure_reason
                    ? "{$locked->failure_reason} | Refund: {$reason}"
                    : "Manual Refund: {$reason}",
            ]);

            // Record audit log
            $this->auditLogService->log(
                admin: $admin,
                action: 'transaction.manual_refund',
                target: $locked,
                changes: [
                    'status_before' => $oldStatus,
                    'status_after' => Transaction::STATUS_REFUNDED,
                    'refunded_amount_cents' => $locked->sell_price_cents->toCents(),
                ],
                reason: $reason
            );
        });
    }

    /**
     * Manually override transaction status.
     */
    public function overrideStatus(Transaction $transaction, Admin $admin, string $newStatus, string $reason): void
    {
        DB::transaction(function () use ($transaction, $admin, $newStatus, $reason) {
            /** @var Transaction $locked */
            $locked = Transaction::where('id', $transaction->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === $newStatus) {
                return;
            }

            if ($locked->status !== Transaction::STATUS_PENDING || $newStatus === Transaction::STATUS_REFUNDED) {
                throw ValidationException::withMessages([
                    'status' => 'Perubahan status manual hanya tersedia sebelum pesanan dikirim. Gunakan Cek Status ke Supplier untuk transaksi yang sedang diproses.',
                ]);
            }

            $oldStatus = $locked->status;

            $locked->update([
                'status' => $newStatus,
                'failure_reason' => $newStatus === Transaction::STATUS_FAILED ? $reason : $locked->failure_reason,
            ]);

            $this->auditLogService->log(
                admin: $admin,
                action: 'transaction.status_override',
                target: $locked,
                changes: [
                    'status_before' => $oldStatus,
                    'status_after' => $newStatus,
                ],
                reason: $reason
            );
        });
    }

    /**
     * Mask sensitive credentials from provider request/response payload.
     *
     * @param  array<string, mixed>|null  $payload
     * @return array<string, mixed>|null
     */
    public function maskSensitivePayload(?array $payload): ?array
    {
        if (! $payload) {
            return null;
        }

        $sensitiveKeys = ['pin', 'password', 'secret', 'api_key', 'token', 'signature', 'auth'];

        array_walk_recursive($payload, function (&$value, $key) use ($sensitiveKeys) {
            if (is_string($key)) {
                foreach ($sensitiveKeys as $sensitive) {
                    if (str_contains(strtolower($key), $sensitive)) {
                        $value = '******';
                        break;
                    }
                }
            }
        });

        return $payload;
    }
}
