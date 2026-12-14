<?php

namespace App\Domain\Admin\Http\Requests;

use App\Domain\Auth\Models\User;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class UpdateUserPhoneRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth('admin')->check();
    }

    protected function prepareForValidation(): void
    {
        $rawPhone = (string) $this->input('phone', '');
        $digits = preg_replace('/\D/', '', $rawPhone) ?? '';

        if (str_starts_with($digits, '0062')) {
            $digits = '0'.substr($digits, 4);
        } elseif (str_starts_with($digits, '62')) {
            $digits = '0'.substr($digits, 2);
        }

        $this->merge([
            'phone' => $digits,
            'reason' => trim((string) $this->input('reason', '')),
        ]);
    }

    public function rules(): array
    {
        /** @var User|null $targetUser */
        $targetUser = $this->route('user');

        return [
            'phone' => [
                'required',
                'string',
                'regex:/^08[0-9]{8,13}$/',
                function (string $attribute, mixed $value, Closure $fail) use ($targetUser): void {
                    $normalized = (string) $value;
                    $plus62 = '+62'.substr($normalized, 1);

                    if ($targetUser) {
                        $currentDigits = preg_replace('/\D/', '', (string) $targetUser->phone) ?? '';
                        if (str_starts_with($currentDigits, '62')) {
                            $currentDigits = '0'.substr($currentDigits, 2);
                        }
                        if ($currentDigits === $normalized) {
                            $fail('Nomor HP baru sama dengan nomor HP saat ini.');

                            return;
                        }
                    }

                    $exists = User::query()
                        ->when($targetUser, fn ($q) => $q->where('id', '!=', $targetUser->id))
                        ->whereIn('phone', [$normalized, $plus62, '62'.substr($normalized, 1)])
                        ->exists();

                    if ($exists) {
                        $fail('Nomor HP tersebut sudah terdaftar pada akun pengguna lain.');
                    }
                },
            ],
            'reason' => ['required', 'string', 'min:5', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'phone.required' => 'Nomor HP baru wajib diisi.',
            'phone.regex' => 'Format nomor HP harus diawali 08 atau +628 (10–15 digit).',
            'reason.required' => 'Alasan perubahan nomor HP wajib diisi.',
            'reason.min' => 'Alasan perubahan minimal 5 karakter.',
        ];
    }
}
