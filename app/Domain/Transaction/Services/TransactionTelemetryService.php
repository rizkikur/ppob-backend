<?php

namespace App\Domain\Transaction\Services;

use App\Domain\Admin\Models\ApiTrafficLog;
use App\Domain\Admin\Services\ApiTrafficSanitizer;
use App\Domain\Ppob\Models\SupplierApiLog;
use App\Domain\Transaction\Models\Transaction;
use Illuminate\Database\Eloquent\Builder;

class TransactionTelemetryService
{
    public function getTelemetry(Transaction $transaction): array
    {
        $isPartner = $transaction->partner_id !== null;
        $basePath = $isPartner ? '/partner/transactions' : '/transactions';
        $paths = [$basePath, $basePath.'/'.$transaction->id];
        if ($transaction->reference_no) {
            $paths[] = $basePath.'/'.$transaction->reference_no;
        }
        if ($isPartner && $transaction->idempotency_key) {
            $paths[] = $basePath.'/'.$transaction->idempotency_key;
        }

        $clientLogs = ApiTrafficLog::query()
            ->where('client_type', $isPartner ? 'b2b_partner' : 'mobile_user')
            ->where('client_id', (string) ($isPartner ? $transaction->partner_id : $transaction->user_id))
            ->whereIn('endpoint', [...$paths, ...array_map(fn (string $path): string => '/api/v1'.$path, $paths)])
            ->where(function (Builder $query) use ($transaction): void {
                $query->where('response_body->data->id', $transaction->id)
                    ->orWhere('response_body->data->data->id', $transaction->id);
            })
            ->latest('id')
            ->limit(20)
            ->get();

        $supplierCode = ($transaction->supplier ?? $transaction->product?->provider)?->code;
        $supplierLogs = SupplierApiLog::query()
            ->where(function (Builder $query) use ($transaction, $supplierCode): void {
                $query->where('transaction_id', $transaction->id);

                if ($supplierCode && $transaction->provider_ref) {
                    $query->orWhere(function (Builder $legacy) use ($transaction, $supplierCode): void {
                        $legacy->whereNull('transaction_id')
                            ->where('provider_slug', strtolower($supplierCode))
                            ->where(function (Builder $reference) use ($transaction, $supplierCode): void {
                                $reference->where('tracer_id', $transaction->provider_ref)
                                    ->orWhere('request_payload->body->order_req_id', $transaction->provider_ref)
                                    ->orWhere('response_payload->header->ref_id', $transaction->provider_ref);
                                if (strtolower($supplierCode) === 'mlink') {
                                    $reference->orWhere(fn (Builder $statusCheck) => $statusCheck->where('action', 'CekStatus')
                                        ->where('request_payload->body->order_req_id', (string) $transaction->id));
                                }
                            });
                    });
                }
            })
            ->latest('id')
            ->limit(20)
            ->get();

        return [
            'client_logs' => $clientLogs,
            'supplier_logs' => $supplierLogs,
        ];
    }

    public static function displayPayload(mixed $payload): ?string
    {
        if ($payload === null) {
            return null;
        }

        $sanitized = ApiTrafficSanitizer::sanitizePayload($payload);

        return is_array($sanitized)
            ? json_encode($sanitized, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)
            : null;
    }
}
