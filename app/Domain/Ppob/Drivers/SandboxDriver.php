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
        return self::localRoutingQa()
            || (app()->environment('local', 'testing', 'staging') && config('ppob.sandbox.enabled'));
    }

    public static function localRoutingQa(): bool
    {
        return app()->environment('local', 'testing')
            && ! config('ppob.sandbox.enabled')
            && config('ppob.sandbox.local_routing_qa');
    }

    public static function allows(string $driver): bool
    {
        if (class_basename($driver) === class_basename(self::class)) {
            return self::enabled();
        }

        if (self::localRoutingQa()) {
            return class_basename($driver) === class_basename(MLinkGatewayDriver::class);
        }

        return ! config('ppob.sandbox.enabled');
    }

    /** @return array<string, string> */
    public static function destinationsFor(string $sku): array
    {
        $fixture = config('ppob.sandbox.products')[$sku] ?? null;

        return $fixture ? (config('ppob.sandbox.destinations')[$fixture['operator']] ?? []) : [];
    }

    public function inquiry(string $customerNumber, string $productCode): array
    {
        if ($this->outcome($customerNumber, $productCode) === null) {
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
        $status = match ($this->outcome($customerNumber, $productCode)) {
            'success' => 'success',
            'pending', 'callback_success', 'callback_failed' => 'pending',
            default => 'failed',
        };

        return $this->result($status, $transactionRef, $productCode);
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

        return $this->result(match ($outcome) {
            'success' => 'success',
            'failed' => 'failed',
            default => 'pending',
        }, $providerRef, $sku);
    }

    public function simulatesCallback(Transaction $transaction): bool
    {
        return in_array($this->outcome($transaction->customer_number, $transaction->product->sku_code), ['callback_success', 'callback_failed'], true);
    }

    public function callbackResult(Transaction $transaction): array
    {
        $sku = $transaction->product->sku_code;
        $status = match ($this->outcome($transaction->customer_number, $sku)) {
            'callback_success' => 'success',
            'callback_failed' => 'failed',
            default => 'pending',
        };

        $result = $this->result($status, (string) $transaction->provider_ref, $sku);
        $result['raw']['simulation_event'] = 'callback';

        return $result;
    }

    public function verifyWebhookSignature(string $rawBody, string $signature): bool
    {
        return false;
    }

    private function outcome(string $customerNumber, string $productCode): ?string
    {
        $this->ensureEnabled();
        $outcome = array_search($customerNumber, self::destinationsFor($productCode), true);

        return $outcome === false ? null : $outcome;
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
