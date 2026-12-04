<?php

namespace App\Domain\Promo\Http\Controllers;

use App\Domain\Product\Models\Product;
use App\Domain\Product\Services\ProductPricingService;
use App\Domain\Promo\Http\Requests\ValidatePromoRequest;
use App\Domain\Promo\Http\Resources\PromoResource;
use App\Domain\Promo\Models\Promo;
use App\Domain\Promo\Services\PromoService;
use App\Domain\Shared\Exceptions\BusinessException;
use App\Domain\Shared\Http\ApiController;
use App\Domain\Shared\ValueObjects\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PromoController extends ApiController
{
    public function __construct(
        private readonly PromoService $promoService,
        private readonly ProductPricingService $pricingService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $promos = Promo::query()
            ->with('category:id,name')
            ->currentlyValid()
            ->where(fn ($q) => $q->whereNull('target_user_tier_id')->orWhere('target_user_tier_id', $user->user_tier_id))
            ->when($request->query('type'), fn ($q, $type) => $q->where('type', $type))
            ->when($request->query('category_id'), fn ($q, $catId) => $q->where(fn ($sub) => $sub->whereNull('target_category_id')->orWhere('target_category_id', (int) $catId)))
            ->orderByDesc('id')
            ->get();

        return $this->success(PromoResource::collection($promos));
    }

    public function validatePromo(ValidatePromoRequest $request): JsonResponse
    {
        $data = $request->validated();
        $user = $request->user();

        $product = Product::query()->where('sku_code', $data['sku_code'])->first();
        if (! $product) {
            throw BusinessException::productNotFound($data['sku_code']);
        }
        if (! $product->is_active) {
            throw BusinessException::productInactive();
        }

        $orderAmount = isset($data['amount'])
            ? Money::fromCents((int) $data['amount'])
            : $this->pricingService->getPriceForUser($product, $user);

        $result = $this->promoService->validateAndCalculate(
            $data['promo_code'],
            $user,
            $product,
            $orderAmount
        );

        /** @var Promo $promo */
        $promo = $result['promo'];
        $benefit = $result['benefit'];
        $finalPay = $result['final_pay'];

        return $this->success([
            'promo' => new PromoResource($promo->loadMissing('category:id,name')),
            'original_price' => $orderAmount->toCents(),
            'original_price_display' => $orderAmount->format(),
            'discount' => $promo->isDiscount() ? $benefit->toCents() : 0,
            'discount_display' => $promo->isDiscount() ? $benefit->format() : 'Rp 0',
            'cashback' => $promo->isCashback() ? $benefit->toCents() : 0,
            'cashback_display' => $promo->isCashback() ? $benefit->format() : 'Rp 0',
            'final_pay' => $finalPay->toCents(),
            'final_pay_display' => $finalPay->format(),
        ], 'Kode promo valid dan dapat digunakan');
    }
}
