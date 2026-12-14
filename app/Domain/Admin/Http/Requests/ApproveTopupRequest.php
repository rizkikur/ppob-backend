<?php

namespace App\Domain\Admin\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ApproveTopupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth('admin')->check() && (auth('admin')->user()->isSuperAdmin() || auth('admin')->user()->isFinance());
    }

    public function rules(): array
    {
        return [
            'notes' => ['nullable', 'string', 'max:255'],
            'verified_amount_rupiah' => ['nullable', 'numeric', 'min:1'],
            'bank_received_at' => ['nullable', 'required_with:bank_transfer_reference', 'date_format:Y-m-d\TH:i:s,Y-m-d\TH:i'],
            'bank_transfer_reference' => ['nullable', 'required_with:bank_received_at', 'string', 'max:100'],
            'admin_password' => ['required', 'current_password:admin'],
        ];
    }

    public function messages(): array
    {
        return [
            'admin_password.required' => 'Password admin wajib diisi untuk menyetujui top-up.',
            'admin_password.current_password' => 'Password admin tidak sesuai.',
        ];
    }
}
