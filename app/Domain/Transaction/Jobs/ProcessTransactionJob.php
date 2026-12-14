<?php

namespace App\Domain\Transaction\Jobs;

use App\Domain\Ppob\Drivers\MLinkGatewayDriver;
use App\Domain\Ppob\Drivers\SandboxDriver;
use App\Domain\Ppob\Services\PpobService;
use App\Domain\Ppob\Services\ProviderErrorMappingService;
use App\Domain\Shared\Services\OperationalAlertService;
use App\Domain\Transaction\Models\Transaction;
use App\Domain\Transaction\Services\TransactionService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Job async untuk mengirim transaksi ke provider PPOB.
 * Dijalankan di queue per-supplier oleh Laravel Horizon (ADR-002).
 */
class ProcessTransactionJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 60;

    public function __construct(public readonly Transaction $transaction) {}

    public function handle(PpobService $ppobService, TransactionService $transactionService): void
    {
        /** @var Transaction|null $tx */
        $tx = $this->transaction->fresh(['product.provider', 'user', 'supplier']);
        if (! $tx || $tx->status !== Transaction::STATUS_PENDING) {
            return;
        }

        $product = $tx->product;
        $supplier = $tx->supplier ?? $product?->provider;
        $lookupRef = class_basename($supplier?->driver ?? '') === class_basename(MLinkGatewayDriver::class) ? $tx->reference_no : null;
        if (! $transactionService->claimForProcessing($tx, $lookupRef)) {
            return;
        }

        try {
            $result = $ppobService->pay(
                $product,
                $tx->customer_number,
                $tx->amount_cents,
                $tx->reference_no,
                $supplier
            );

            $status = $result['status'] ?? 'pending';

            // Deteksi kenaikan harga modal dari upstream (Point 2 user request)
            $upstreamCostCents = $result['actual_price_cents']
                ?? $result['cost_cents']
                ?? (isset($result['raw']['price']) ? (int) round((float) $result['raw']['price'] * 100) : null)
                ?? (isset($result['raw']['buyer_last_price']) ? (int) round((float) $result['raw']['buyer_last_price'] * 100) : null);

            if ($upstreamCostCents !== null && $product) {
                $currentBaseCents = $product->base_price_cents?->toCents() ?? 0;
                if ($upstreamCostCents > $currentBaseCents) {
                    // Modal upstream naik! Update HPP modal produk agar tidak berulang
                    $product->update([
                        'base_price_cents' => $upstreamCostCents,
                    ]);

                    // Jika harga modal baru melebihi harga jual transaksi (rugi) atau naik:
                    // Segera nonaktifkan (close) produk agar kerugian terjadi 1x saja & admin bisa sosialisasi ke klien
                    if ($upstreamCostCents >= ($tx->sell_price_cents?->toCents() ?? 0) || config('ppob.auto_freeze_on_price_hike', true)) {
                        $product->update(['is_active' => false]);
                        Log::warning("Produk {$product->sku_code} dinonaktifkan otomatis karena kenaikan modal upstream ({$currentBaseCents} -> {$upstreamCostCents})");

                        // Alert ke admin via Telegram/email agar segera ditindaklanjuti
                        try {
                            app(OperationalAlertService::class)->notifyProductAutoFrozen(
                                $product->sku_code,
                                $product->name,
                                $currentBaseCents,
                                $upstreamCostCents,
                                $tx->sell_price_cents?->toCents() ?? 0
                            );
                        } catch (\Throwable) {
                            // Jangan ganggu flow transaksi jika alert gagal
                        }
                    }
                }
            }

            if ($status === 'success') {
                $transactionService->markSuccess(
                    $tx,
                    $result['provider_ref'] ?? '',
                    $result['raw'] ?? $result
                );
            } elseif ($status !== 'failed') {
                $processing = $transactionService->markProcessing(
                    $tx,
                    $result['provider_ref'] ?? null,
                    $result['raw'] ?? $result
                );

                $requiresRequery = $lookupRef !== null && in_array($result['rc'] ?? '', ['', '003', '011'], true);
                if ($processing->status === Transaction::STATUS_PROCESSING && $processing->provider_ref) {
                    if ($supplier?->code === SandboxDriver::PROVIDER_CODE) {
                        if (app(SandboxDriver::class)->simulatesCallback($processing)) {
                            CheckTransactionStatusJob::dispatch($processing, sandboxCallback: true)
                                ->onQueue(SandboxDriver::QUEUE)
                                ->delay(now()->addSeconds((int) config('ppob.sandbox.callback_delay_seconds')));
                        }
                    } elseif (! $supplier?->supportsCallback() || $requiresRequery) {
                        CheckTransactionStatusJob::dispatch($processing)->delay(now()->addSeconds(2));
                    }
                }
            } else {
                $upstreamRc = $result['code'] ?? $result['response_code'] ?? $result['rc'] ?? null;
                $resolvedError = app(ProviderErrorMappingService::class)->resolve(
                    $supplier,
                    $upstreamRc,
                    $result['message'] ?? 'Provider error'
                );

                $transactionService->failAndRefund(
                    $tx,
                    $resolvedError['message'],
                    is_array($result['raw'] ?? null)
                        ? array_merge($result['raw'], ['internal_error_code' => $resolvedError['internal_code'], 'upstream_rc' => $upstreamRc])
                        : ['raw' => $result, 'internal_error_code' => $resolvedError['internal_code'], 'upstream_rc' => $upstreamRc]
                );
            }
        } catch (\Throwable $e) {
            Log::warning('Supplier outcome requires reconciliation', [
                'transaction_id' => $tx->id,
                'exception' => $e::class,
            ]);
        }
    }

    public function failed(\Throwable $exception): void
    {
        /** @var Transaction|null $tx */
        $tx = $this->transaction->fresh(['user']);
        if ($tx?->status === Transaction::STATUS_PENDING) {
            app(TransactionService::class)->failAndRefund(
                $tx,
                'Job gagal sebelum pengiriman ke supplier',
                requiredStatus: Transaction::STATUS_PENDING
            );
        } elseif ($tx?->status === Transaction::STATUS_PROCESSING) {
            Log::warning('Transaction worker stopped before supplier outcome was recorded', [
                'transaction_id' => $tx->id,
                'exception' => $exception::class,
            ]);
        }
    }
}
