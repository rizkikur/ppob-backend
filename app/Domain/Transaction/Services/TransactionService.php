<?php

namespace App\Domain\Transaction\Services;

use App\Domain\Auth\Models\User;
use App\Domain\Inquiry\Models\Inquiry;
use App\Domain\Notification\Services\NotificationService;
use App\Domain\Partner\Jobs\DeliverWebhookJob;
use App\Domain\Partner\Models\Partner;
use App\Domain\Partner\Models\WebhookDelivery;
use App\Domain\Ppob\Services\SupplierRoutingService;
use App\Domain\Product\Models\Product;
use App\Domain\Product\Services\ProductPricingService;
use App\Domain\Promo\Services\PromoService;
use App\Domain\Shared\Exceptions\BusinessException;
use App\Domain\Shared\ValueObjects\Money;
use App\Domain\Transaction\Models\Transaction;
use App\Domain\Wallet\Models\WalletMutation;
use App\Domain\Wallet\Services\WalletService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Service transaksi PPOB.
 *
 * Aturan keras (lihat CLAUDE.md & dev-roadmap.md):
 * - Idempotency key wajib dicek sebelum proses (via IdempotencyMiddleware)
 * - PIN token sudah divalidasi oleh PinTokenMiddleware sebelum sampai sini
 * - Untuk prepaid: amount dari klien diabaikan, harga diambil dari server
 * - Untuk postpaid: inquiry_id wajib, amount harus cocok persis dengan inquiry
 * - Debit saldo HANYA via WalletService::debit() dengan row locking
 * - Dispatch job ke queue provider per ADR-002 & ADR-004
 */
class TransactionService
{
    public function __construct(
        private readonly WalletService $walletService,
        private readonly ProductPricingService $pricingService,
        private readonly ?SupplierRoutingService $routingService = null,
        private readonly ?PromoService $promoService = null
    ) {}

    private function getRoutingService(): SupplierRoutingService
    {
        return $this->routingService ?? app(SupplierRoutingService::class);
    }

    private function getPromoService(): PromoService
    {
        return $this->promoService ?? app(PromoService::class);
    }

    /**
     * Buat transaksi baru.
     *
     * @throws BusinessException
     */
    public function create(
        User $user,
        Product $product,
        string $customerNumber,
        ?int $inquiryId = null,
        ?int $clientAmount = null,
        ?string $idempotencyKey = null,
        ?string $promoCode = null,
    ): Transaction {
        if (! $product->is_active) {
            throw BusinessException::productInactive();
        }

        // Hitung harga jual untuk tier user ini
        $sellPrice = $this->pricingService->getPriceForUser($product, $user);

        $inquiry = null;
        $openAmount = $product->isOpenAmount();
        if ($product->isPostpaid() || $openAmount || ($inquiryId !== null && $product->isEwallet())) {
            $inquiry = Inquiry::query()
                ->where('user_id', $user->id)
                ->where('product_id', $product->id)
                ->where('customer_number', $customerNumber)
                ->find($inquiryId);

            if ($inquiry === null) {
                throw BusinessException::inquiryRequired();
            }

            if (! $inquiry->isUsable()) {
                throw BusinessException::inquiryExpired();
            }
        }

        if ($product->isPostpaid()) {
            if ($clientAmount === null || $clientAmount !== $inquiry->amount_cents->toCents()) {
                throw BusinessException::inquiryAmountMismatch();
            }

            $sellPrice = $inquiry->totalAmount();
            $amount = $inquiry->amount_cents;
        } elseif ($openAmount) {
            if ($clientAmount === null ||
                $clientAmount < Product::OPEN_AMOUNT_MIN_CENTS ||
                $clientAmount > Product::OPEN_AMOUNT_MAX_CENTS ||
                $clientAmount % 100 !== 0) {
                throw new BusinessException(
                    'OPEN_AMOUNT_OUT_OF_RANGE',
                    'Nominal harus berupa Rupiah utuh antara Rp10.000 dan Rp10.000.000.'
                );
            }

            $amount = Money::fromCents($clientAmount);
            $sellPrice = $amount->add($inquiry->admin_fee_cents ?? Money::zero());
        } else {
            $amount = $product->base_price_cents ?? $sellPrice;
        }

        $promoData = null;
        $discountCents = 0;
        $cashbackCents = 0;
        $payablePrice = $sellPrice;

        if ($promoCode !== null && trim($promoCode) !== '') {
            $promoData = $this->getPromoService()->validateAndCalculate($promoCode, $user, $product, $sellPrice);
            $benefit = $promoData['benefit'];
            if ($promoData['promo']->isDiscount()) {
                $discountCents = $benefit->toCents();
                $payablePrice = $promoData['final_pay'];
            } else {
                $cashbackCents = $benefit->toCents();
            }
        }

        // Resolusi supplier & failover routing (ADR-004 & ADR-005)
        $resolvedRoute = $this->getRoutingService()->resolve($product, null, $sellPrice);

        $idempotencyKey ??= (string) Str::uuid();

        return DB::transaction(function () use ($user, $product, $customerNumber, $inquiry, $amount, $payablePrice, $resolvedRoute, $idempotencyKey, $promoData, $discountCents, $cashbackCents, $sellPrice) {
            $transaction = Transaction::create([
                'user_id' => $user->id,
                'product_id' => $product->id,
                'inquiry_id' => $inquiry?->id,
                'customer_number' => $customerNumber,
                'amount_cents' => $amount->toCents(),
                'sell_price_cents' => $payablePrice->toCents(),
                'status' => Transaction::STATUS_PENDING,
                'idempotency_key' => $idempotencyKey,
                'supplier_id' => $resolvedRoute->getProviderId(),
                'original_supplier_id' => $resolvedRoute->getOriginalProviderId(),
                'is_failover' => $resolvedRoute->isFailover,
                'promo_id' => $promoData['promo']->id ?? null,
                'promo_code' => $promoData['promo']->code ?? null,
                'discount_cents' => $discountCents,
                'cashback_cents' => $cashbackCents,
            ]);

            if ($promoData !== null) {
                $this->getPromoService()->reserveForTransaction(
                    $promoData['promo'],
                    $user,
                    $product,
                    $transaction->id,
                    $sellPrice
                );
            }

            $this->walletService->debit($user, $payablePrice, WalletMutation::REF_TRANSACTION, $transaction->id, "Pembelian {$product->name}");

            app(TransactionDispatchOutbox::class)->record($transaction, $resolvedRoute->queueName);

            return $transaction;
        });
    }

    /**
     * Buat transaksi baru untuk partner (Open API / B2B).
     *
     * @throws BusinessException
     */
    public function createForPartner(
        Partner $partner,
        Product $product,
        string $customerNumber,
        ?int $inquiryId = null,
        ?int $clientAmount = null,
        ?string $idempotencyKey = null,
    ): Transaction {
        if (! $product->is_active) {
            throw BusinessException::productInactive();
        }

        if (! $partner->allowsProduct($product)) {
            throw BusinessException::productNotFound($product->sku_code);
        }

        // Ambil harga khusus partner (ADR-006: partner_product_prices atau fallback base+fee)
        $sellPrice = $partner->getPriceForProduct($product);

        $partnerUser = $partner->getOrCreateUser();
        $inquiry = null;

        if ($product->isPostpaid()) {
            if (! $inquiryId) {
                throw BusinessException::inquiryRequired();
            }

            $inquiry = Inquiry::where('id', $inquiryId)
                ->where('user_id', $partnerUser->id)
                ->first();

            if (! $inquiry) {
                throw BusinessException::inquiryRequired();
            }

            if ($inquiry->product_id !== $product->id || $inquiry->customer_number !== $customerNumber) {
                throw BusinessException::inquiryRequired();
            }

            if (! $inquiry->isUsable()) {
                throw BusinessException::inquiryExpired();
            }

            if ($clientAmount === null || $clientAmount !== $inquiry->amount_cents->toCents()) {
                throw BusinessException::inquiryAmountMismatch();
            }

            $sellPrice = $inquiry->totalAmount();
            $amount = $inquiry->amount_cents;
        } else {
            // Prepaid: amount adalah base_price produk atau sellPrice
            $amount = $product->base_price_cents ?? $sellPrice;
        }

        // Resolusi supplier & failover routing berdasarkan aturan partner (ADR-004 & ADR-005)
        $resolvedRoute = $this->getRoutingService()->resolve($product, $partner, $sellPrice);

        $idempotencyKey ??= (string) Str::uuid();

        return DB::transaction(function () use ($partner, $partnerUser, $product, $customerNumber, $inquiry, $amount, $sellPrice, $resolvedRoute, $idempotencyKey) {
            $transaction = Transaction::create([
                'user_id' => $partnerUser->id,
                'partner_id' => $partner->id,
                'product_id' => $product->id,
                'inquiry_id' => $inquiry?->id,
                'customer_number' => $customerNumber,
                'amount_cents' => $amount->toCents(),
                'sell_price_cents' => $sellPrice->toCents(),
                'status' => Transaction::STATUS_PENDING,
                'idempotency_key' => $idempotencyKey,
                'supplier_id' => $resolvedRoute->getProviderId(),
                'original_supplier_id' => $resolvedRoute->getOriginalProviderId(),
                'is_failover' => $resolvedRoute->isFailover,
            ]);

            $this->walletService->debit(
                $partnerUser,
                $sellPrice,
                WalletMutation::REF_TRANSACTION,
                $transaction->id,
                "Partner {$partner->name} - Pembelian {$product->name}"
            );

            // Dispatch job async ke queue provider yang di-resolve (ADR-002 & ADR-004)
            app(TransactionDispatchOutbox::class)->record($transaction, $resolvedRoute->queueName);

            return $transaction;
        });

    }

    /**
     * Tandai transaksi berhasil.
     */
    public function markSuccess(Transaction $transaction, string $providerRef, ?array $response = null): Transaction
    {
        return DB::transaction(function () use ($transaction, $providerRef, $response) {
            /** @var Transaction $lockedTx */
            $lockedTx = Transaction::where('id', $transaction->id)->lockForUpdate()->firstOrFail();

            // Guard: terminal state sudah tercapai, skip untuk mencegah double-webhook
            if (in_array($lockedTx->status, [Transaction::STATUS_SUCCESS, Transaction::STATUS_FAILED, Transaction::STATUS_REFUNDED], true)) {
                return $lockedTx;
            }

            $lockedTx->update([
                'status' => Transaction::STATUS_SUCCESS,
                'provider_ref' => $providerRef,
                'provider_response' => $response,
            ]);

            $this->getPromoService()->settleCashbackOnSuccess($lockedTx);

            $this->dispatchPartnerWebhook($lockedTx);

            app(NotificationService::class)->notifyTransactionSuccess($lockedTx);

            return $lockedTx;
        });
    }

    /**
     * Tandai transaksi sedang diproses provider (async).
     */
    public function claimForProcessing(Transaction $transaction, ?string $providerRef = null): bool
    {
        return DB::transaction(function () use ($transaction, $providerRef): bool {
            $locked = Transaction::whereKey($transaction->id)->lockForUpdate()->first();
            if ($locked?->status !== Transaction::STATUS_PENDING) {
                return false;
            }

            $locked->update([
                'status' => Transaction::STATUS_PROCESSING,
                'provider_ref' => $locked->provider_ref ?? $providerRef,
            ]);
            app(TransactionDispatchOutbox::class)->acknowledgeWorkerClaim((int) $locked->getKey());

            return true;
        });
    }

    public function markProcessing(Transaction $transaction, ?string $providerRef = null, ?array $response = null): Transaction
    {
        return DB::transaction(function () use ($transaction, $providerRef, $response): Transaction {
            $locked = Transaction::whereKey($transaction->id)->lockForUpdate()->firstOrFail();
            if (in_array($locked->status, [Transaction::STATUS_SUCCESS, Transaction::STATUS_FAILED, Transaction::STATUS_REFUNDED], true)) {
                return $locked;
            }

            $locked->update([
                'status' => Transaction::STATUS_PROCESSING,
                'provider_ref' => $providerRef ?? $locked->provider_ref,
                'provider_response' => $response ?? $locked->provider_response,
            ]);

            return $locked;
        });
    }

    /**
     * Batalkan transaksi dan refund saldo ke user.
     */
    public function failAndRefund(Transaction $transaction, string $reason, ?array $response = null, ?string $requiredStatus = null): Transaction
    {
        return DB::transaction(function () use ($transaction, $reason, $response, $requiredStatus) {
            /** @var Transaction $lockedTx */
            $lockedTx = Transaction::where('id', $transaction->id)->lockForUpdate()->firstOrFail();

            if (($requiredStatus !== null && $lockedTx->status !== $requiredStatus)
                || in_array($lockedTx->status, [Transaction::STATUS_SUCCESS, Transaction::STATUS_FAILED, Transaction::STATUS_REFUNDED], true)) {
                return $lockedTx;
            }

            $lockedTx->update([
                'status' => Transaction::STATUS_FAILED,
                'failure_reason' => $reason,
                'provider_response' => $response,
            ]);

            // Kembalikan dana via WalletService::credit (append-only ledger)
            $this->walletService->credit(
                $lockedTx->user,
                $lockedTx->sell_price_cents,
                WalletMutation::REF_REFUND,
                $lockedTx->id,
                "Pengembalian dana transaksi #{$lockedTx->id}: {$reason}"
            );

            $this->getPromoService()->releaseOnFailure($lockedTx);

            $this->dispatchPartnerWebhook($lockedTx);

            app(NotificationService::class)->notifyTransactionFailed($lockedTx, $reason);

            return $lockedTx;
        });
    }

    /**
     * Dispatch webhook callback ke partner jika transaksi milik partner dan memiliki callback_url (ADR-007 & ADR-008).
     */
    public function dispatchPartnerWebhook(Transaction $transaction): ?WebhookDelivery
    {
        if (! $transaction->partner_id) {
            return null;
        }

        $transaction->loadMissing('partner');
        $partner = $transaction->partner;

        if (! $partner || ! $partner->callback_url) {
            return null;
        }

        $delivery = WebhookDelivery::create([
            'partner_id' => $partner->id,
            'transaction_id' => $transaction->id,
            'attempt' => 1,
            'status' => WebhookDelivery::STATUS_PENDING,
            'callback_url' => $partner->callback_url,
        ]);

        DeliverWebhookJob::dispatch($delivery->id)->afterCommit();

        return $delivery;
    }
}
