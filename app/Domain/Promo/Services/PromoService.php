<?php

namespace App\Domain\Promo\Services;

use App\Domain\Auth\Models\User;
use App\Domain\Product\Models\Product;
use App\Domain\Promo\Models\Promo;
use App\Domain\Promo\Models\PromoUsage;
use App\Domain\Shared\Exceptions\BusinessException;
use App\Domain\Shared\ValueObjects\Money;
use App\Domain\Transaction\Models\Transaction;
use App\Domain\Wallet\Models\WalletMutation;
use App\Domain\Wallet\Services\WalletService;
use Illuminate\Support\Facades\DB;

class PromoService
{
    public function __construct(
        private readonly WalletService $walletService,
    ) {}

    /**
     * Validasi kode promo dan hitung nominal diskon/cashback tanpa mengunci kuota.
     *
     * @return array{promo: Promo, benefit: Money, final_pay: Money}
     *
     * @throws BusinessException
     */
    public function validateAndCalculate(string $code, User $user, Product $product, Money $orderAmount): array
    {
        $normalizedCode = strtoupper(trim($code));
        $promo = Promo::query()->where('code', $normalizedCode)->first();

        if (! $promo) {
            throw new BusinessException('PROMO_NOT_FOUND', "Kode promo '{$normalizedCode}' tidak ditemukan.", 404);
        }

        $this->assertEligible($promo, $user, $product, $orderAmount);

        $benefit = $promo->calculateBenefit($orderAmount);
        $this->assertBudgetFits($promo, $benefit);

        $finalPay = $promo->isDiscount()
            ? Money::fromCents(max(0, $orderAmount->toCents() - $benefit->toCents()))
            : $orderAmount;

        return [
            'promo' => $promo,
            'benefit' => $benefit,
            'final_pay' => $finalPay,
        ];
    }

    /**
     * Kunci baris promo & catat reservasi pemakaian dalam DB transaction yang sama dengan transaksi.
     *
     * @throws BusinessException
     */
    public function reserveForTransaction(
        Promo $promo,
        User $user,
        Product $product,
        int $transactionId,
        Money $orderAmount
    ): PromoUsage {
        return DB::transaction(function () use ($promo, $user, $product, $transactionId, $orderAmount): PromoUsage {
            /** @var Promo $lockedPromo */
            $lockedPromo = Promo::query()->whereKey($promo->id)->lockForUpdate()->firstOrFail();

            $this->assertEligible($lockedPromo, $user, $product, $orderAmount);

            $benefit = $lockedPromo->calculateBenefit($orderAmount);
            $this->assertBudgetFits($lockedPromo, $benefit);

            $lockedPromo->update([
                'used_count' => $lockedPromo->used_count + 1,
                'budget_used_cents' => ($lockedPromo->budget_used_cents?->toCents() ?? 0) + $benefit->toCents(),
            ]);

            return PromoUsage::create([
                'promo_id' => $lockedPromo->id,
                'user_id' => $user->id,
                'transaction_id' => $transactionId,
                'promo_type' => $lockedPromo->type,
                'benefit_cents' => $benefit->toCents(),
                'status' => $lockedPromo->isDiscount()
                    ? PromoUsage::STATUS_APPLIED
                    : PromoUsage::STATUS_RESERVED,
            ]);
        });
    }

    /**
     * Cairkan cashback ke Wallet user setelah transaksi berstatus SUCCESS.
     */
    public function settleCashbackOnSuccess(Transaction $transaction): void
    {
        if (! $transaction->promo_id || ($transaction->cashback_cents?->toCents() ?? 0) <= 0) {
            return;
        }

        DB::transaction(function () use ($transaction): void {
            /** @var PromoUsage|null $usage */
            $usage = PromoUsage::query()
                ->where('transaction_id', $transaction->id)
                ->lockForUpdate()
                ->first();

            if (! $usage || $usage->promo_type !== Promo::TYPE_CASHBACK || $usage->status !== PromoUsage::STATUS_RESERVED) {
                return;
            }

            $cashbackMoney = $usage->benefit_cents;
            if ($cashbackMoney->toCents() <= 0) {
                return;
            }

            $this->walletService->credit(
                $transaction->user,
                $cashbackMoney,
                WalletMutation::REF_CASHBACK,
                $transaction->id,
                "Cashback promo {$transaction->promo_code} (Transaksi #{$transaction->id})"
            );

            $usage->update([
                'status' => PromoUsage::STATUS_APPLIED,
                'cashback_credited_at' => now(),
            ]);
        });
    }

    /**
     * Kembalikan kuota & anggaran subsidi promo jika transaksi gagal/refund.
     */
    public function releaseOnFailure(Transaction $transaction): void
    {
        if (! $transaction->promo_id) {
            return;
        }

        DB::transaction(function () use ($transaction): void {
            /** @var PromoUsage|null $usage */
            $usage = PromoUsage::query()
                ->where('transaction_id', $transaction->id)
                ->lockForUpdate()
                ->first();

            if (! $usage || $usage->status === PromoUsage::STATUS_RELEASED) {
                return;
            }

            // Cashback yang sudah cair ke wallet tidak dilepas otomatis di jalur ini
            if ($usage->promo_type === Promo::TYPE_CASHBACK && $usage->status === PromoUsage::STATUS_APPLIED) {
                return;
            }

            /** @var Promo|null $lockedPromo */
            $lockedPromo = Promo::query()->whereKey($usage->promo_id)->lockForUpdate()->first();
            if ($lockedPromo) {
                $newUsed = max(0, $lockedPromo->used_count - 1);
                $newBudget = max(0, ($lockedPromo->budget_used_cents?->toCents() ?? 0) - $usage->benefit_cents->toCents());
                $lockedPromo->update([
                    'used_count' => $newUsed,
                    'budget_used_cents' => $newBudget,
                ]);
            }

            $usage->update(['status' => PromoUsage::STATUS_RELEASED]);
        });
    }

    private function assertEligible(Promo $promo, User $user, Product $product, Money $orderAmount): void
    {
        if (! $promo->is_active) {
            throw new BusinessException('PROMO_INACTIVE', 'Kode promo sedang tidak aktif.');
        }

        $now = now();
        if ($promo->starts_at && $promo->starts_at->isFuture()) {
            throw new BusinessException('PROMO_NOT_STARTED', 'Periode promo belum dimulai.');
        }

        if ($promo->ends_at && $promo->ends_at->isPast()) {
            throw new BusinessException('PROMO_EXPIRED', 'Kode promo telah kedaluwarsa.');
        }

        if ($promo->quota !== null && $promo->used_count >= $promo->quota) {
            throw new BusinessException('PROMO_QUOTA_EXCEEDED', 'Kuota promo telah habis.');
        }

        $minCents = $promo->min_transaction_cents?->toCents() ?? 0;
        if ($orderAmount->toCents() < $minCents) {
            throw new BusinessException(
                'PROMO_MIN_TRANSACTION',
                'Minimal transaksi untuk promo ini adalah '.$promo->min_transaction_cents->format().'.'
            );
        }

        if ($promo->target_category_id !== null && (int) $product->category_id !== (int) $promo->target_category_id) {
            throw new BusinessException('PROMO_TARGET_MISMATCH', 'Kode promo tidak berlaku untuk kategori produk ini.');
        }

        if ($promo->target_user_tier_id !== null && (int) $user->user_tier_id !== (int) $promo->target_user_tier_id) {
            throw new BusinessException('PROMO_TARGET_MISMATCH', 'Kode promo tidak berlaku untuk tier akun Anda.');
        }

        $userUsedCount = PromoUsage::query()
            ->where('promo_id', $promo->id)
            ->where('user_id', $user->id)
            ->where('status', '!=', PromoUsage::STATUS_RELEASED)
            ->count();

        if ($userUsedCount >= $promo->per_user_limit) {
            throw new BusinessException('PROMO_USER_LIMIT_REACHED', 'Batas pemakaian kode promo untuk akun Anda sudah tercapai.');
        }
    }

    private function assertBudgetFits(Promo $promo, Money $benefit): void
    {
        $limitCents = $promo->budget_limit_cents?->toCents();
        if ($limitCents === null) {
            return;
        }

        $usedCents = $promo->budget_used_cents?->toCents() ?? 0;
        if (($usedCents + $benefit->toCents()) > $limitCents) {
            throw new BusinessException('PROMO_BUDGET_EXCEEDED', 'Anggaran subsidi promo telah habis.');
        }
    }
}
