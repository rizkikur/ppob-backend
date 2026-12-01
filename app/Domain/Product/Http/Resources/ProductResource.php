<?php

namespace App\Domain\Product\Http\Resources;

use App\Domain\Product\Models\Product;
use App\Domain\Shared\ValueObjects\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Product */
class ProductResource extends JsonResource
{
    public function __construct($resource, private readonly ?Money $sellPrice = null)
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'sku_code' => $this->sku_code,
            'name' => $this->name,
            'description' => $this->description,
            'product_type' => $this->product_type,
            'sell_price' => $this->sellPrice?->toCents(),
            'sell_price_display' => $this->sellPrice?->format(),
            'base_amount' => $this->base_price_cents?->toCents() ?? 0,
            'open_amount' => $this->resource->isOpenAmount(),
            'min_amount' => $this->resource->isOpenAmount() ? Product::OPEN_AMOUNT_MIN_CENTS : null,
            'max_amount' => $this->resource->isOpenAmount() ? Product::OPEN_AMOUNT_MAX_CENTS : null,
            'admin_fee' => $this->resource->isOpenAmount()
                ? $this->resource->openAmountFee()->toCents()
                : ($this->admin_fee_cents?->toCents() ?? 0),
            'admin_fee_display' => $this->resource->isOpenAmount()
                ? $this->resource->openAmountFee()->format()
                : ($this->admin_fee_cents?->format() ?? 'Rp 0'),
            'provider_code' => $this->relationLoaded('provider') ? $this->provider?->code : null,
            'operator_code' => $this->relationLoaded('operator') ? $this->operator?->code : null,
            'provider' => $this->relationLoaded('provider') ? $this->provider?->name : null,
            'category' => $this->relationLoaded('category') && $this->category ? new CategoryResource($this->category) : null,
            'is_active' => $this->is_active,
        ];
    }
}
