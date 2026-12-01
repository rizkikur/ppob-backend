<?php

namespace App\Domain\Ppob\Drivers;

use App\Domain\Ppob\Contracts\PpobProviderInterface;
use App\Domain\Shared\Exceptions\BusinessException;
use App\Domain\Shared\ValueObjects\Money;
use App\Domain\Transaction\Models\Transaction;

class SandboxDriver implements PpobProviderInterface
{
    public const PROVIDER_CODE = 'fillbill_sandbox';

    public const QUEUE = 'supplier_sandbox';

    public static function enabled(): bool
    {
        return app()->environment('local', 'testing', 'staging') && config('ppob.sandbox.enabled');
    }

    public static function allows(string $driver): bool
    {
        if (class_basename($driver) === class_basename(self::class)) {
            return self::enabled();
        }

        return ! config('ppob.sandbox.enabled');
    }

    public function inquiry(string $customerNumber, string $productCode): array
    {
        if ($this->outcome($customerNumber, $productCode) === 'failed') {
            throw new BusinessException('SANDBOX_DESTINATION_INVALID', 'Nomor uji tidak ditemukan.');
        }

        return [
            'ref' => 'SBX-'.$customerNumber,
            'amount_cents' => 2000000,
            'customer_name' => 'Pelanggan Uji FillBill',
            'raw' => ['simulation' => true],
        ];
    }

    public function pay(string $customerNumber, string $productCode, Money $amount, string $transactionRef): array
    {
        return $this->result($this->outcome($customerNumber, $productCode), $transactionRef, $productCode);
    }

    public function checkStatus(string $providerRef): array
    {
        $this->ensureEnabled();

        $transaction = ctype_digit($providerRef)
            ? Transaction::with('product')->whereHas('supplier', fn ($query) => $query->where('code', self::PROVIDER_CODE))->find($providerRef)
            : null;
        if (! $transaction?->product) {
            return $this->result('pending', $providerRef, '');
        }

        $sku = $transaction->product->sku_code;
        $outcome = $this->outcome($transaction->customer_number, $sku);

        return $this->result($outcome === 'pending' ? 'success' : $outcome, $providerRef, $sku);
    }

    public function verifyWebhookSignature(string $rawBody, string $signature): bool
    {
        return false;
    }

    private function outcome(string $customerNumber, string $productCode): string
    {
        $this->ensureEnabled();
        $fixture = config('ppob.sandbox.products')[$productCode] ?? null;
        $numbers = $fixture ? config('ppob.sandbox.destinations')[$fixture['operator']] : [];

        return array_search($customerNumber, $numbers, true) ?: 'failed';
    }

    private function ensureEnabled(): void
    {
        if (! self::enabled()) {
            throw BusinessException::providerUnavailable('FillBill Sandbox');
        }
    }

    private function result(string $status, string $reference, string $sku): array
    {
        $code = match ($status) {
            'success' => '000',
            'failed' => '007',
            default => '030',
        };
        $message = match ($status) {
            'success' => 'Simulasi berhasil',
            'failed' => 'Nomor uji ditolak oleh simulator',
            default => 'Simulasi menunggu pengecekan status',
        };
        $raw = ['simulation' => true, 'rc' => $code, 'status' => $status, 'message' => $message];
        if ($status === 'success') {
            $raw['serial_number'] = $sku === 'PLN-SBX-TOKEN' ? '1234-5678-9012-3456-7890' : 'SBX-'.$reference;
        }

        return ['status' => $status, 'provider_ref' => $reference, 'rc' => $code, 'message' => $message, 'raw' => $raw];
    }
}
