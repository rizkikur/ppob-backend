<?php

namespace App\Domain\Inquiry\Services;

use App\Domain\Auth\Models\User;
use App\Domain\Inquiry\Models\Inquiry;
use App\Domain\Ppob\Services\PpobService;
use App\Domain\Product\Models\Product;
use App\Domain\Shared\Exceptions\BusinessException;

/**
 * Service inquiry tagihan untuk produk postpaid.
 * Aturan keras: hanya untuk product_type=postpaid.
 * Hasil inquiry expire setelah 10 menit.
 */
class InquiryService
{
    public function __construct(
        private readonly PpobService $ppobService
    ) {}

    /** @throws BusinessException */
    public function inquiry(User $user, Product $product, string $customerNumber): Inquiry
    {
        $skuUpper = strtoupper($product->sku_code);
        $categoryCode = strtoupper($product->category?->code ?? '');
        $isPlnPrepaid = str_starts_with($skuUpper, 'PLN');
        $isEwallet = in_array($categoryCode, ['EWALLET', 'E-WALLET', 'EMONEY'], true)
            || str_starts_with($skuUpper, 'DNA')
            || str_starts_with($skuUpper, 'GPC')
            || str_starts_with($skuUpper, 'OVO');

        if ($product->isPrepaid() && ! $isPlnPrepaid && ! $isEwallet) {
            throw BusinessException::productTypeMismatch('postpaid', 'prepaid');
        }

        if (! $product->is_active) {
            throw BusinessException::productInactive();
        }

        $result = $this->ppobService->inquiry($product, $customerNumber);

        $expireMinutes = (int) config('ppob.inquiry.expire_minutes', 10);

        $amountCents = $result['amount_cents'] ?? 0;
        if ($amountCents <= 0) {
            $amountCents = $product->base_price_cents?->toCents() ?? 0;
        }

        $rawResponse = array_merge($result['raw'] ?? [], [
            'customer_name' => $result['customer_name'] ?? null,
        ]);

        return Inquiry::create([
            'user_id' => $user->id,
            'product_id' => $product->id,
            'customer_number' => $customerNumber,
            'amount_cents' => $amountCents,
            'admin_fee_cents' => $product->isOpenAmount()
                ? $product->openAmountFee()->toCents()
                : ($product->admin_fee_cents?->toCents() ?? 0),
            'inquiry_ref' => $result['ref'] ?? $customerNumber,
            'provider_response' => $rawResponse,
            'status' => Inquiry::STATUS_SUCCESS,
            'expires_at' => now()->addMinutes($expireMinutes),
        ]);
    }
}
