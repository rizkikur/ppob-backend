<?php

namespace App\Domain\Inquiry\Http\Resources;

use App\Domain\Inquiry\Models\Inquiry;
use App\Domain\Product\Http\Resources\ProductResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Inquiry */
class InquiryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $raw = $this->provider_response ?? [];
        $data = $raw['data'] ?? [];
        $customerName = $data['nama'] ?? $data['name'] ?? $raw['customer_name'] ?? null;
        $tariffPower = $data['daya'] ?? $data['tariff_power'] ?? $data['segment_power'] ?? null;

        $amountCents = $this->amount_cents?->toCents() ?? 0;
        $adminFeeCents = $this->admin_fee_cents?->toCents() ?? 0;

        return [
            'id' => $this->id,
            'product' => $this->relationLoaded('product') && $this->product
                ? new ProductResource($this->product)
                : null,
            'customer_number' => $this->customer_number,
            'customer_name' => $customerName,
            'tariff_power' => $tariffPower,
            'amount' => $amountCents,
            'amount_display' => $this->amount_cents?->format(),
            'admin_fee' => $adminFeeCents,
            'admin_fee_display' => $this->admin_fee_cents?->format(),
            'total_amount' => $amountCents + $adminFeeCents,
            'status' => $this->status,
            'expires_at' => $this->expires_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
            'raw' => $this->provider_response,
        ];
    }
}
