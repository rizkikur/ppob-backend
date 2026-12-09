<?php

namespace App\Domain\Ppob\Http\Controllers;

use App\Domain\Ppob\Models\ProcessedWebhookEvent;
use App\Domain\Ppob\Services\PpobService;
use App\Domain\Ppob\Services\SupplierLoggerService;
use App\Domain\Product\Models\Provider;
use App\Domain\Shared\Http\ApiController;
use App\Domain\Shared\Http\ApiResponse;
use App\Domain\Transaction\Models\Transaction;
use App\Domain\Transaction\Services\TransactionService;
use App\Domain\Wallet\Http\Resources\TopupResource;
use App\Domain\Wallet\Services\TopupService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Controller untuk menerima callback/webhook dari provider PPOB dan payment gateway wallet.
 *
 * Mengimplementasikan validasi berlapis sesuai docs/security-design.md bagian 4:
 * 1. X-Signature (HMAC-SHA256) -> 401 WEBHOOK_SIGNATURE_INVALID
 * 2. X-Timestamp (toleransi 300 detik) -> 422 WEBHOOK_TIMESTAMP_INVALID
 * 3. Idempotency event_id -> 409 WEBHOOK_DUPLICATE
 */
class WebhookController extends ApiController
{
    protected ?TopupService $topupService;

    protected ?PpobService $ppobService;

    protected ?TransactionService $transactionService;

    public function __construct(
        ?TopupService $topupService = null,
        ?PpobService $ppobService = null,
        ?TransactionService $transactionService = null
    ) {
        $this->topupService = $topupService;
        $this->ppobService = $ppobService;
        $this->transactionService = $transactionService;
    }

    public function ppobCallback(Request $request): JsonResponse
    {
        $eventId = $request->header('X-Event-Id') ?? $request->input('event_id');
        $source = $request->header('X-Provider') ?? $request->input('source') ?? $request->input('provider') ?? 'pln';
        $error = $this->validatePpobCallback($request, (string) $source);
        if ($error !== null) {
            return $error;
        }

        if (! $eventId) {
            return ApiResponse::validationError(
                ['event_id' => ['Field event_id wajib diisi']],
                'Event ID wajib disertakan'
            );
        }

        $tx = DB::transaction(function () use ($request, $eventId, $source): Transaction|false|null {
            $event = ProcessedWebhookEvent::query()->createOrFirst(['event_id' => $eventId], [
                'source' => (string) $source,
                'event_type' => (string) ($request->input('event_type') ?? 'transaction.status_update'),
                'payload' => $request->all(),
                'processed_at' => now(),
            ]);

            if (! $event->wasRecentlyCreated) {
                return false;
            }

            return $this->updateTransactionFromCallback($request, (string) $source);
        });

        if ($tx === false) {
            return ApiResponse::conflict(
                'WEBHOOK_DUPLICATE',
                'Event webhook sudah diproses sebelumnya'
            );
        }

        $response = ApiResponse::success(['message' => 'Webhook berhasil diproses']);

        SupplierLoggerService::logCallback(
            (string) $source,
            '/'.ltrim($request->path(), '/'),
            $request->all(),
            $response->getStatusCode(),
            $eventId,
            $tx?->id,
            $response->getData(true)
        );

        return $response;
    }

    private function validatePpobCallback(Request $request, string $source): ?JsonResponse
    {
        $signature = $request->header('X-Signature');
        $timestamp = $request->header('X-Timestamp');
        $sourceProvider = Provider::query()->where('code', $source)->first();
        $allowedIps = $sourceProvider?->config['callback_allowed_ips'] ?? [];
        if ($allowedIps !== [] && ! in_array($request->ip(), $allowedIps, true)) {
            return ApiResponse::error('WEBHOOK_IP_DENIED', 'Alamat sumber callback tidak diizinkan.', 403);
        }

        if (in_array(strtolower($source), ['mlink', 'mlink_gateway'], true)) {
            return ApiResponse::error('WEBHOOK_PROVIDER_ROUTE_INVALID', 'Gunakan endpoint callback M-Link', 422);
        }

        // ── 1. Validasi X-Signature (HMAC-SHA256) ──────────────────────────────
        if (! $signature) {
            return ApiResponse::error(
                'WEBHOOK_SIGNATURE_INVALID',
                'Header X-Signature wajib disertakan',
                401
            );
        }

        $ppob = $this->ppobService ?? app(PpobService::class);
        $rawBody = $request->getContent();

        if (! $ppob->verifyWebhook($source, $rawBody, $signature)) {
            return ApiResponse::error(
                'WEBHOOK_SIGNATURE_INVALID',
                'Signature webhook tidak valid',
                401
            );
        }

        // ── 2. Validasi X-Timestamp (toleransi maks 300 detik) ──────────────────
        if (! $timestamp || abs(now()->timestamp - (int) $timestamp) > 300) {
            return ApiResponse::error(
                'WEBHOOK_TIMESTAMP_INVALID',
                'Timestamp webhook di luar toleransi (maks 300 detik)',
                422
            );
        }

        return null;
    }

    private function updateTransactionFromCallback(Request $request, string $source): ?Transaction
    {
        // ── 4. Update status transaksi jika ada referensi ───────────────────────
        $txId = $request->input('transaction_id') ?? $request->input('order_id');
        $providerRef = $request->input('provider_ref');

        $transactions = Transaction::query()->where(function ($query) use ($source): void {
            $query->whereHas('supplier', fn ($supplier) => $supplier->where('code', $source))
                ->orWhere(fn ($legacy) => $legacy->whereNull('supplier_id')
                    ->whereHas('product.provider', fn ($provider) => $provider->where('code', $source)));
        });
        $tx = null;
        if ($txId) {
            $tx = $transactions->find($txId);
        } elseif ($providerRef) {
            $tx = $transactions->where('provider_ref', $providerRef)->first();
        }

        if ($tx) {
            $txService = $this->transactionService ?? app(TransactionService::class);
            $status = strtolower((string) ($request->input('status') ?? ''));

            // Abaikan jika transaksi sudah terminal (SUCCESS, FAILED, REFUNDED)
            if (! in_array($tx->status, [Transaction::STATUS_SUCCESS, Transaction::STATUS_FAILED, Transaction::STATUS_REFUNDED], true)) {
                if (in_array($status, ['success', 'paid', 'settlement', 'completed'], true)) {
                    $txService->markSuccess($tx, (string) ($providerRef ?? $tx->provider_ref), $request->all());
                } elseif (in_array($status, ['failed', 'failure', 'expired', 'cancelled'], true)) {
                    $reason = $request->input('failure_reason') ?? $request->input('message') ?? 'Provider webhook reported failure';
                    $txService->failAndRefund($tx, (string) $reason, $request->all());
                }
            }
        }

        return $tx;
    }

    public function walletCallback(Request $request): JsonResponse
    {
        $gateway = $request->input('gateway') ?? $request->header('X-Gateway') ?? 'midtrans';
        $signature = $request->header('X-Signature') ?? (string) $request->input('signature_key', '');
        $payload = $request->all();

        /** @var TopupService $service */
        $service = $this->topupService ?? app(TopupService::class);
        $topup = $service->handleWebhook((string) $gateway, $payload, (string) $signature);

        return ApiResponse::success(new TopupResource($topup), 'Callback berhasil diproses');
    }

    public function providerCallback(Request $request, string $slug): JsonResponse
    {
        /** @var Provider|null $provider */
        $provider = Provider::where('callback_slug', $slug)
            ->orWhere('code', $slug)
            ->first();

        if (! $provider) {
            return ApiResponse::error(
                'PROVIDER_NOT_FOUND',
                "Endpoint callback untuk provider [{$slug}] tidak ditemukan.",
                404
            );
        }

        if (! $provider->is_active) {
            return ApiResponse::error(
                'PROVIDER_INACTIVE',
                "Provider [{$provider->name}] sedang nonaktif.",
                403
            );
        }

        $allowedIps = $provider->config['callback_allowed_ips'] ?? [];
        if ($allowedIps !== [] && ! in_array($request->ip(), $allowedIps, true)) {
            return ApiResponse::error('WEBHOOK_IP_DENIED', 'Alamat sumber callback tidak diizinkan.', 403);
        }

        // Jika driver memiliki custom webhook handler
        $driverClass = $provider->driver;
        if ($driverClass && ! str_contains($driverClass, '\\')) {
            $driverClass = 'App\\Domain\\Ppob\\Drivers\\'.$driverClass;
        }
        if ($driverClass && class_exists($driverClass) && method_exists($driverClass, 'handleWebhook')) {
            return app($driverClass)->handleWebhook($request, $provider);
        }

        // Generic PPOB webhook processing: injeksikan provider source
        $request->merge(['source' => $provider->code, 'provider' => $provider->code]);

        return $this->ppobCallback($request);
    }
}
