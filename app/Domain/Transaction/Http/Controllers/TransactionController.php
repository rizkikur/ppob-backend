<?php

namespace App\Domain\Transaction\Http\Controllers;

use App\Domain\Product\Models\Product;
use App\Domain\Shared\Exceptions\BusinessException;
use App\Domain\Shared\Http\ApiController;
use App\Domain\Shared\Http\ApiResponse;
use App\Domain\Transaction\Http\Requests\CreateTransactionRequest;
use App\Domain\Transaction\Http\Resources\TransactionResource;
use App\Domain\Transaction\Models\Transaction;
use App\Domain\Transaction\Services\TransactionService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TransactionController extends ApiController
{
    public function __construct(private readonly TransactionService $service) {}

    public function index(Request $request): JsonResponse
    {
        $afterId = $request->integer('after_id');
        $perPage = max(1, min(50, $request->integer('per_page', 15)));
        $updatedSince = null;
        $syncCursor = now()->subSeconds(2)->startOfSecond();

        if ($rawUpdatedSince = $request->input('updated_since')) {
            try {
                $updatedSince = Carbon::parse((string) $rawUpdatedSince)->setTimezone(config('app.timezone'));
            } catch (\Throwable) {
                $updatedSince = null;
            }
        }

        $paginator = Transaction::with(['product.provider', 'product.category'])
            ->where('user_id', $request->user()->id)
            ->when($request->input('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($afterId > 0, fn ($q) => $q->where('id', '>', $afterId))
            ->when($updatedSince !== null, fn ($q) => $q->where('updated_at', '>=', $updatedSince))
            ->orderByDesc('id')
            ->paginate($perPage);

        return $this->paginated($paginator, fn ($t) => new TransactionResource($t), [
            'sync_cursor' => $syncCursor->toISOString(),
        ]);
    }

    public function store(CreateTransactionRequest $request): JsonResponse
    {
        $data = $request->validated();

        $idempotencyKey = (string) $request->header('Idempotency-Key');
        // Riwayat transaksi masih tersedia setelah catatan middleware kedaluwarsa.
        $existing = $this->findByPaymentKey($request, $idempotencyKey);
        if ($existing !== null) {
            return $this->conflict(
                'IDEMPOTENCY_CONFLICT',
                'Request dengan Idempotency-Key ini sudah pernah diproses',
                ['success' => true, 'data' => new TransactionResource($existing)],
            );
        }

        $product = Product::where('sku_code', $data['sku_code'])->first();
        $aliases = config('ppob.transaction_sku_aliases');
        if (! $product && isset($aliases[$data['sku_code']])) {
            $product = Product::where('sku_code', $aliases[$data['sku_code']])->first();
        }
        if (! $product) {
            throw BusinessException::productNotFound($data['sku_code']);
        }

        if (! $product->is_active) {
            throw BusinessException::productInactive();
        }

        $tx = $this->service->create(
            $request->user(),
            $product,
            $data['customer_number'],
            $data['inquiry_id'] ?? null,
            $data['amount'] ?? null,
            $idempotencyKey,
            $data['promo_code'] ?? null,
        );

        $tx->loadMissing(['product.provider', 'product.category']);

        return $this->created(new TransactionResource($tx));
    }

    public function recover(Request $request): JsonResponse
    {
        $key = $request->header('Idempotency-Key');
        if (! is_string($key) || trim($key) === '' || strlen($key) > 100) {
            return $this->error('VALIDATION_ERROR', 'Idempotency-Key tidak valid.', 422);
        }

        $transaction = $this->findByPaymentKey($request, $key);

        if ($transaction === null) {
            return $this->error('PAYMENT_RECOVERY_NOT_FOUND', 'Pembayaran belum ditemukan', 404);
        }

        return $this->success(new TransactionResource($transaction));
    }

    private function findByPaymentKey(Request $request, string $key): ?Transaction
    {
        return Transaction::with(['product.provider', 'product.category'])
            ->where('user_id', $request->user()->id)
            ->where('idempotency_key', $key)
            ->latest('id')
            ->first();
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $tx = Transaction::with(['product.provider', 'product.category'])
            ->where('user_id', $request->user()->id)
            ->where(function ($q) use ($id) {
                if (is_numeric($id) && strlen($id) < 10) {
                    $q->where('id', (int) $id);
                }
                $q->orWhere('reference_no', $id);
            })
            ->first();

        if (! $tx) {
            return ApiResponse::error('TRANSACTION_NOT_FOUND', 'Transaksi tidak ditemukan', 404);
        }

        return $this->success(new TransactionResource($tx));
    }
}
