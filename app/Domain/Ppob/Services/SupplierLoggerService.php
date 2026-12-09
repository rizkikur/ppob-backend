<?php

namespace App\Domain\Ppob\Services;

use App\Domain\Admin\Services\ApiTrafficSanitizer;
use App\Domain\Ppob\Models\SupplierApiLog;
use Illuminate\Support\Facades\Log;

class SupplierLoggerService
{
    /**
     * Record an outbound HTTP request to an upstream provider and the response received.
     */
    public static function logOutbound(
        string $providerSlug,
        string $action,
        string $endpoint,
        mixed $requestPayload,
        mixed $responsePayload,
        ?int $httpStatus,
        int $durationMs,
        ?string $tracerId = null,
        ?int $transactionId = null
    ): void {
        try {
            SupplierApiLog::create([
                'transaction_id' => $transactionId,
                'provider_slug' => strtolower($providerSlug),
                'direction' => 'OUTBOUND',
                'tracer_id' => $tracerId,
                'action' => $action,
                'endpoint' => $endpoint,
                'request_payload' => ApiTrafficSanitizer::sanitizePayload($requestPayload),
                'response_payload' => ApiTrafficSanitizer::sanitizePayload($responsePayload),
                'http_status' => $httpStatus,
                'duration_ms' => $durationMs,
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning("SupplierLoggerService logOutbound failed: {$e->getMessage()}");
        }
    }

    /**
     * Record an incoming callback / webhook notification from an upstream provider.
     */
    public static function logCallback(
        string $providerSlug,
        string $endpoint,
        mixed $callbackPayload,
        int $httpStatus = 200,
        ?string $tracerId = null,
        ?int $transactionId = null,
        ?array $responsePayload = null
    ): void {
        try {
            SupplierApiLog::create([
                'transaction_id' => $transactionId,
                'provider_slug' => strtolower($providerSlug),
                'direction' => 'INCOMING_CALLBACK',
                'tracer_id' => $tracerId,
                'action' => 'WebhookCallback',
                'endpoint' => $endpoint,
                'request_payload' => ApiTrafficSanitizer::sanitizePayload($callbackPayload),
                'response_payload' => ApiTrafficSanitizer::sanitizePayload($responsePayload),
                'http_status' => $httpStatus,
                'duration_ms' => 0,
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning("SupplierLoggerService logCallback failed: {$e->getMessage()}");
        }
    }
}
