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
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TransactionController extends ApiController
{
    public function __construct(private readonly TransactionService $service) {}

    public function index(Request $request): JsonResponse
    {
        $paginator = Transaction::with(['product.provider', 'product.category'])
            ->where('user_id', $request->user()->id)
            ->when($request->input('status'), fn ($q, $s) => $q->where('status', $s))
            ->orderByDesc('created_at')
            ->paginate(15);

        return $this->paginated($paginator, fn ($t) => new TransactionResource($t));
    }

    public function store(CreateTransactionRequest $request): JsonResponse
    {
        $data = $request->validated();

        $existing = $this->findByPaymentKey($request, (string) $request->header('Idempotency-Key'));
        if ($existing !== null) {
            return $this->conflict(
                'IDEMPOTENCY_CONFLICT',
                'Request dengan Idempotency-Key ini sudah pernah diproses',
                ['success' => true, 'data' => new TransactionResource($existing)],
            );
        }

        $skuCode = match ($data['sku_code']) {
            'TELKOMSEL-5', 'TLS-5000' => 'TSEL5K',
            'TELKOMSEL-10', 'TLS-10000' => 'TSEL10K',
            'TELKOMSEL-20', 'TLS-20000' => 'TSEL20K',
            'TELKOMSEL-50', 'TLS-50000' => 'TSEL50K',
            'TELKOMSEL-100', 'TLS-100000' => 'TSEL100K',
            default => $data['sku_code'],
        };

        $product = Product::where('sku_code', $data['sku_code'])->first();
        if (! $product && $skuCode !== $data['sku_code']) {
            $product = Product::where('sku_code', $skuCode)->first();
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
            $data['amount'] ?? null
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
