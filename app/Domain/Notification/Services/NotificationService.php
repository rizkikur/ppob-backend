<?php

namespace App\Domain\Notification\Services;

use App\Domain\Notification\Models\UserNotification;
use App\Domain\Transaction\Models\Transaction;
use App\Domain\Wallet\Models\TopupRequest;
use Illuminate\Support\Facades\Log;

/**
 * Membuat notifikasi & pesan pengguna secara aman (tidak menggagalkan transaksi utama).
 */
class NotificationService
{
    public function send(
        ?int $userId,
        string $category,
        string $type,
        string $title,
        string $body,
        array $meta = []
    ): ?UserNotification {
        try {
            return UserNotification::create([
                'user_id' => $userId,
                'category' => $category,
                'type' => $type,
                'title' => $title,
                'body' => $body,
                'meta' => empty($meta) ? null : $meta,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Gagal menyimpan notifikasi pengguna', [
                'user_id' => $userId,
                'type' => $type,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    public function notifyTransactionSuccess(Transaction $transaction): void
    {
        if (! $transaction->user_id) {
            return;
        }

        $productName = $transaction->product?->name ?? $transaction->sku_code;
        $ref = $transaction->provider_ref ? " Ref: {$transaction->provider_ref}." : '';

        $this->send(
            (int) $transaction->user_id,
            UserNotification::CATEGORY_NOTIFICATION,
            UserNotification::TYPE_TRANSACTION,
            'Transaksi Berhasil',
            "{$productName} ke {$transaction->customer_number} berhasil diproses.{$ref}",
            [
                'transaction_id' => $transaction->id,
                'sku_code' => $transaction->sku_code,
                'target_route' => '/transactions',
            ]
        );
    }

    public function notifyTransactionFailed(Transaction $transaction, string $reason): void
    {
        if (! $transaction->user_id) {
            return;
        }

        $productName = $transaction->product?->name ?? $transaction->sku_code;

        $this->send(
            (int) $transaction->user_id,
            UserNotification::CATEGORY_NOTIFICATION,
            UserNotification::TYPE_TRANSACTION,
            'Transaksi Gagal & Dana Dikembalikan',
            "{$productName} ke {$transaction->customer_number} gagal ({$reason}). Saldo telah dikembalikan ke dompet Anda.",
            [
                'transaction_id' => $transaction->id,
                'sku_code' => $transaction->sku_code,
                'target_route' => '/transactions',
            ]
        );
    }

    public function notifyTopupPaid(TopupRequest $topup): void
    {
        if (! $topup->user_id) {
            return;
        }

        $formattedAmount = 'Rp '.number_format((int) ($topup->amount_cents / 100), 0, ',', '.');

        $this->send(
            (int) $topup->user_id,
            UserNotification::CATEGORY_NOTIFICATION,
            UserNotification::TYPE_TOPUP,
            'Top Up Saldo Diterima',
            "Top up saldo sebesar {$formattedAmount} telah berhasil masuk ke dompet FillBill Anda.",
            [
                'topup_id' => $topup->id,
                'target_route' => '/wallet',
            ]
        );
    }
}
