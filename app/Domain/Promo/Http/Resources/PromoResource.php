<?php

namespace App\Domain\Promo\Http\Resources;

use App\Domain\Promo\Models\Promo;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Promo */
class PromoResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'description' => $this->description,
            'type' => $this->type,
            'value_type' => $this->value_type,
            'value' => $this->value,
            'value_display' => $this->formattedValue(),
            'max_discount' => $this->max_discount_cents?->toCents(),
            'max_discount_display' => $this->max_discount_cents?->format(),
            'min_transaction' => $this->min_transaction_cents?->toCents() ?? 0,
            'min_transaction_display' => $this->min_transaction_cents?->format() ?? 'Rp 0',
            'remaining_quota' => $this->remainingQuota(),
            'per_user_limit' => $this->per_user_limit,
            'target_category_id' => $this->target_category_id,
            'target_category_name' => $this->whenLoaded('category', fn () => $this->category?->name),
            'starts_at' => $this->starts_at?->toISOString(),
            'ends_at' => $this->ends_at?->toISOString(),
        ];
    }
}
