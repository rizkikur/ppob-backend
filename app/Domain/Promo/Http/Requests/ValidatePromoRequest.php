<?php

namespace App\Domain\Promo\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ValidatePromoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'promo_code' => ['required', 'string', 'max:40'],
            'sku_code' => ['required', 'string', 'max:50'],
            'amount' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ];
    }
}
