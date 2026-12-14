<?php

namespace App\Domain\Admin\Http\Requests;

use App\Domain\Admin\Models\Admin;
use App\Domain\Promo\Models\Promo;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePromoRequest extends FormRequest
{
    public function authorize(): bool
    {
        $admin = $this->user('admin');

        return $admin instanceof Admin && ($admin->isSuperAdmin() || $admin->isFinance());
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('code')) {
            $this->merge([
                'code' => strtoupper(trim((string) $this->input('code'))),
            ]);
        }
    }

    public function rules(): array
    {
        /** @var Promo|int|string|null $promo */
        $promo = $this->route('promo');
        $promoId = $promo instanceof Promo ? $promo->id : $promo;

        return [
            'code' => ['required', 'string', 'max:40', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('promos', 'code')->ignore($promoId)],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'type' => ['required', 'in:discount,cashback'],
            'value_type' => ['required', 'in:fixed,percentage'],
            'value' => [
                'required',
                'numeric',
                'min:1',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($this->input('value_type') === 'percentage' && (float) $value > 100) {
                        $fail('Persentase promo tidak boleh melebihi 100%.');
                    }
                },
            ],
            'max_discount_rupiah' => ['nullable', 'numeric', 'min:0'],
            'min_transaction_rupiah' => ['nullable', 'numeric', 'min:0'],
            'quota' => ['nullable', 'integer', 'min:1'],
            'per_user_limit' => ['required', 'integer', 'min:1', 'max:1000'],
            'budget_limit_rupiah' => ['nullable', 'numeric', 'min:0'],
            'target_category_id' => ['nullable', 'integer', 'exists:product_categories,id'],
            'target_user_tier_id' => ['nullable', 'integer', 'exists:user_tiers,id'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'code.required' => 'Kode promo wajib diisi.',
            'code.regex' => 'Kode promo hanya boleh berisi huruf kapital, angka, tanda hubung (-), atau garis bawah (_).',
            'code.unique' => 'Kode promo ini sudah digunakan kampanye lain.',
            'name.required' => 'Nama kampanye promo wajib diisi.',
            'ends_at.after_or_equal' => 'Tanggal berakhir harus sama dengan atau setelah tanggal mulai.',
        ];
    }
}
