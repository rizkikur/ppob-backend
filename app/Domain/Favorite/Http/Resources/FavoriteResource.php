<?php

namespace App\Domain\Favorite\Http\Resources;

use App\Domain\Favorite\Models\Favorite;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Favorite */
class FavoriteResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'service' => $this->service,
            'label' => $this->label,
            'customer_number' => $this->customer_number,
            'provider_code' => $this->provider_code === '' ? null : $this->provider_code,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
