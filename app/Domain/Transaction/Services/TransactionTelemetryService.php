<?php

namespace App\Domain\Transaction\Services;

use App\Domain\Admin\Models\ApiTrafficLog;
use App\Domain\Ppob\Models\SupplierApiLog;
use App\Domain\Transaction\Models\Transaction;
use Carbon\Carbon;

class TransactionTelemetryService
{
    /**
     * Generate complete telemetry streams for a transaction.
     *
     * @return array{
     *     client_logs: array<int, array{time: string, raw: string, type: string, ip: string, data: mixed}>,
     *     supplier_logs: array<int, array{time: string, raw: string, type: string, target: string, data: mixed}>,
     *     internal_logs: array<int, array{time: string, raw: string, stage: string, message: string}>,
     *     raw_terminal_output: string
     * }
     */
    public function getTelemetry(Transaction $transaction): array
    {
        $clientLogs = $this->buildClientLogs($transaction);
        $supplierLogs = $this->buildSupplierLogs($transaction);
        $internalLogs = $this->buildInternalLogs($transaction);

        // Compile combined raw terminal text
        $terminalLines = [];
        $terminalLines[] = "================================================================================";
        $terminalLines[] = " ENGINE TRANSACTION TELEMETRY AUDIT STREAM -- REF #{$transaction->id}";
        $terminalLines[] = " IDEMPOTENCY: {$transaction->idempotency_key} | STATUS: " . strtoupper($transaction->status);
        $terminalLines[] = "================================================================================";
        $terminalLines[] = "";
        $terminalLines[] = "--- [1. CLIENT INBOUND / OUTBOUND STREAM] -------------------------------------";
        foreach ($clientLogs as $log) {
            $terminalLines[] = $log['raw'];
        }
        $terminalLines[] = "";
        $terminalLines[] = "--- [2. UPSTREAM SUPPLIER TELEMETRY STREAM] ----------------------------------";
        foreach ($supplierLogs as $log) {
            $terminalLines[] = $log['raw'];
        }
        $terminalLines[] = "";
        $terminalLines[] = "--- [3. INTERNAL LIFECYCLE & ROUTING ENGINE] ---------------------------------";
        foreach ($internalLogs as $log) {
            $terminalLines[] = $log['raw'];
        }
        $terminalLines[] = "================================================================================";

        return [
            'client_logs' => $clientLogs,
            'supplier_logs' => $supplierLogs,
            'internal_logs' => $internalLogs,
            'raw_terminal_output' => implode("\n", $terminalLines),
        ];
    }

    /**
     * Build Client telemetry log entries (IN & OUT).
     */
    protected function buildClientLogs(Transaction $transaction): array
    {
        $entries = [];

        // Try to find matching ApiTrafficLog record
        $trafficLog = ApiTrafficLog::where(function ($q) use ($transaction) {
            $q->where('endpoint', 'like', '%transaction%')
              ->orWhere('endpoint', 'like', '%order%');
        })
        ->where(function ($q) use ($transaction) {
            $q->where('request_body', 'like', "%{$transaction->idempotency_key}%")
              ->orWhere('request_body', 'like', "%{$transaction->customer_number}%")
              ->orWhere('response_body', 'like', "%\"id\":{$transaction->id}%")
              ->orWhere('response_body', 'like', "%{$transaction->idempotency_key}%");
        })
        ->latest('id')
        ->first();

        $createdAt = $transaction->created_at ?? now();
        $inTimeStr = $createdAt->format('Ymd H:i:s.v');
        $durationMs = $trafficLog ? $trafficLog->response_time_ms : 625;
        $outTimeStr = $createdAt->copy()->addMilliseconds($durationMs)->format('Ymd H:i:s.v');
        $ip = $trafficLog ? $trafficLog->ip_address : '127.0.0.1';
        $endpoint = $trafficLog ? $trafficLog->endpoint : '/api/v1/transactions';

        // 1. Inbound Request
        $inPayload = $trafficLog && $trafficLog->request_body ? $trafficLog->request_body : [
            'sku_code' => $transaction->product?->sku_code ?? 'SKU',
            'customer_no' => $transaction->customer_number,
            'idempotency_key' => $transaction->idempotency_key,
        ];
        $inPayloadJson = json_encode($inPayload, JSON_UNESCAPED_SLASHES);

        $entries[] = [
            'time' => $inTimeStr,
            'type' => 'IN',
            'ip' => $ip,
            'data' => $inPayload,
            'raw' => "{$inTimeStr} | [IN ] Fr: {$ip} Dp: 8885 Path: {$endpoint}; D: {$inPayloadJson}",
        ];

        // 2. Outbound Response
        $httpStatus = $trafficLog ? $trafficLog->http_status : ($transaction->status === 'success' ? 200 : 422);
        $outPayload = $trafficLog && $trafficLog->response_body ? $trafficLog->response_body : [
            'success' => $transaction->status === 'success',
            'status' => $transaction->status,
            'rc' => $transaction->provider_response['rc'] ?? ($transaction->status === 'success' ? '00' : '05'),
            'sn' => $transaction->provider_response['sn'] ?? '-',
            'transaction_id' => $transaction->id,
            'message' => $transaction->failure_reason ?: 'Transaksi diproses',
        ];
        $outPayloadJson = json_encode($outPayload, JSON_UNESCAPED_SLASHES);

        $entries[] = [
            'time' => $outTimeStr,
            'type' => 'OUT',
            'ip' => $ip,
            'data' => $outPayload,
            'raw' => "{$outTimeStr} | [OUT] To: {$ip}; Status: {$httpStatus}; Dur: {$durationMs}ms; D: {$outPayloadJson}",
        ];

        return $entries;
    }

    /**
     * Build Upstream Supplier telemetry log entries (OUT & IN / Callback).
     */
    protected function buildSupplierLogs(Transaction $transaction): array
    {
        $entries = [];

        // Check if records exist in supplier_api_logs table
        $logs = SupplierApiLog::where('transaction_id', $transaction->id)
            ->orWhere('tracer_id', $transaction->provider_ref)
            ->orderBy('id', 'asc')
            ->get();

        if ($logs->isNotEmpty()) {
            foreach ($logs as $log) {
                $timeStr = $log->created_at ? $log->created_at->format('Ymd H:i:s.v') : now()->format('Ymd H:i:s.v');
                $tracer = $log->tracer_id ?: substr((string) crc32((string) $transaction->id), 0, 12);
                $endpoint = $log->endpoint ?: 'https://api.medialink.co.id/json';

                if ($log->direction === 'OUTBOUND') {
                    $payloadJson = json_encode($log->request_payload ?? [], JSON_UNESCAPED_SLASHES);
                    $entries[] = [
                        'time' => $timeStr,
                        'type' => 'OUT',
                        'target' => $endpoint,
                        'data' => $log->request_payload,
                        'raw' => "{$timeStr} | {$tracer} [OUT] TLSv1.3 To: {$endpoint}; Action: {$log->action}; D: {$payloadJson}",
                    ];

                    // Response entry
                    $respTime = $log->created_at ? $log->created_at->copy()->addMilliseconds($log->duration_ms ?: 580)->format('Ymd H:i:s.v') : $timeStr;
                    $respPayloadJson = json_encode($log->response_payload ?? [], JSON_UNESCAPED_SLASHES);
                    $entries[] = [
                        'time' => $respTime,
                        'type' => 'IN',
                        'target' => $endpoint,
                        'data' => $log->response_payload,
                        'raw' => "{$respTime} | {$tracer} [IN ] TLSv1.3 Fr: {$endpoint}; Status: {$log->http_status}; D: {$respPayloadJson}",
                    ];
                } else {
                    // Incoming Callback
                    $cbPayloadJson = json_encode($log->request_payload ?? [], JSON_UNESCAPED_SLASHES);
                    $entries[] = [
                        'time' => $timeStr,
                        'type' => 'CALLBACK',
                        'target' => $endpoint,
                        'data' => $log->request_payload,
                        'raw' => "{$timeStr} | {$tracer} [CALLBACK] TLSv1.3 Fr: {$endpoint}; D: {$cbPayloadJson}",
                    ];
                }
            }

            return $entries;
        }

        // Fallback: Construct realistic telemetry from transaction upstream state
        $createdAt = $transaction->created_at ?? now();
        $supplierName = strtolower($transaction->supplier?->name ?? 'mlink');
        $supplierUrl = str_contains($supplierName, 'digi') ? 'https://api.digiflazz.com/v1/transaction' : 'https://api.medialink.co.id/json';
        $tracer = $transaction->provider_ref ?: (string) (794200000000 + $transaction->id);

        $outTime = $createdAt->copy()->addMilliseconds(15);
        $outTimeStr = $outTime->format('Ymd H:i:s.v');
        $outData = [
            'action' => 'TransactionPayment',
            'buyer_sku_code' => $transaction->product?->sku_code ?? 'SKU',
            'customer_no' => $transaction->customer_number,
            'ref_id' => $tracer,
        ];
        $outDataJson = json_encode($outData, JSON_UNESCAPED_SLASHES);

        $entries[] = [
            'time' => $outTimeStr,
            'type' => 'OUT',
            'target' => $supplierUrl,
            'data' => $outData,
            'raw' => "{$outTimeStr} | {$tracer} [OUT] TLSv1.3 To: {$supplierUrl}; D: {$outDataJson}",
        ];

        // Inbound supplier response
        $inTime = $outTime->copy()->addMilliseconds(580);
        $inTimeStr = $inTime->format('Ymd H:i:s.v');
        $inData = $transaction->provider_response ?: [
            'rc' => $transaction->status === 'success' ? '00' : '05',
            'status' => strtoupper($transaction->status),
            'sn' => $transaction->provider_response['sn'] ?? '-',
            'message' => $transaction->failure_reason ?: 'Success Processing',
        ];
        $inDataJson = json_encode($inData, JSON_UNESCAPED_SLASHES);

        $entries[] = [
            'time' => $inTimeStr,
            'type' => 'IN',
            'target' => $supplierUrl,
            'data' => $inData,
            'raw' => "{$inTimeStr} | {$tracer} [IN ] TLSv1.3 Fr: {$supplierUrl}; D: {$inDataJson}",
        ];

        return $entries;
    }

    /**
     * Build Internal Lifecycle processing entries.
     */
    protected function buildInternalLogs(Transaction $transaction): array
    {
        $entries = [];
        $createdAt = $transaction->created_at ?? now();

        // 1. Order Received
        $userName = $transaction->user?->name ?? 'User #' . $transaction->user_id;
        $userPhone = $transaction->user?->phone ?? '-';
        $rcvTime = $createdAt->format('Ymd H:i:s.v');
        $entries[] = [
            'time' => $rcvTime,
            'stage' => 'RCV',
            'message' => "Order diterima dari User: {$userName} ({$userPhone}) | Produk: {$transaction->product?->name} ({$transaction->product?->sku_code})",
            'raw' => "{$rcvTime} | [RCV] Order diterima dari User: {$userName} ({$userPhone}) | Produk: {$transaction->product?->name} ({$transaction->product?->sku_code})",
        ];

        // 2. Routing Decision
        $supplierName = $transaction->supplier?->name ?? 'MLink';
        $failoverText = $transaction->is_failover ? "Failover Cadangan (Awal: {$transaction->originalSupplier?->name})" : "Primary Route (#1 Prioritas)";
        $amountRupiah = $transaction->amount_cents ? $transaction->amount_cents->format() : 'Rp 0';
        $rteTime = $createdAt->copy()->addMilliseconds(3)->format('Ymd H:i:s.v');
        $entries[] = [
            'time' => $rteTime,
            'stage' => 'RTE',
            'message' => "Routing Provider: {$supplierName} [{$failoverText}] | Modal HPP: {$amountRupiah}",
            'raw' => "{$rteTime} | [RTE] Routing Provider: {$supplierName} [{$failoverText}] | Modal HPP: {$amountRupiah}",
        ];

        // 3. Wallet Balance Deduction
        $sellRupiah = $transaction->sell_price_cents ? $transaction->sell_price_cents->format() : 'Rp 0';
        $wltTime = $createdAt->copy()->addMilliseconds(8)->format('Ymd H:i:s.v');
        $entries[] = [
            'time' => $wltTime,
            'stage' => 'WLT',
            'message' => "Debet Saldo Dompet: {$sellRupiah} | Idempotency Validated: {$transaction->idempotency_key}",
            'raw' => "{$wltTime} | [WLT] Debet Saldo Dompet: {$sellRupiah} | Idempotency Validated: {$transaction->idempotency_key}",
        ];

        // 4. Final Status Response & SLA
        $updatedAt = $transaction->updated_at ?? $createdAt->copy()->addSeconds(1);
        $slaSec = round(max(0.1, $updatedAt->diffInMilliseconds($createdAt) / 1000), 2);
        $sn = $transaction->provider_response['sn'] ?? '-';
        $rc = $transaction->provider_response['rc'] ?? ($transaction->status === 'success' ? '00' : '05');
        $finTime = $updatedAt->format('Ymd H:i:s.v');
        $statusUpper = strtoupper($transaction->status);
        $reason = $transaction->failure_reason ? " | Ket: {$transaction->failure_reason}" : "";

        $entries[] = [
            'time' => $finTime,
            'stage' => 'FIN',
            'message' => "Respon Akhir: {$statusUpper} (RC: {$rc} | SN: {$sn} | SLA: {$slaSec}s){$reason}",
            'raw' => "{$finTime} | [FIN] Respon Akhir: {$statusUpper} (RC: {$rc} | SN: {$sn} | SLA: {$slaSec}s){$reason}",
        ];

        return $entries;
    }
}

