<?php

namespace App\Domain\Admin\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;

class UpdateProviderSecurityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('admin')?->isSuperAdmin() ?? false;
    }

    public function rules(): array
    {
        return [
            'allowed_ips' => ['bail', 'nullable', 'string', 'max:2000', function (string $attribute, string $value, Closure $fail): void {
                foreach ($this->parseIps($value) as $ip) {
                    if (! filter_var($ip, FILTER_VALIDATE_IP)) {
                        $fail('Isi alamat IPv4/IPv6, satu per baris.');

                        return;
                    }
                }
            }],
            'webhook_secret' => ['nullable', 'string', 'min:16', 'max:255'],
        ];
    }

    /** @return list<string> */
    public function allowedIps(): array
    {
        return $this->parseIps($this->validated('allowed_ips') ?? '');
    }

    /** @return list<string> */
    private function parseIps(string $value): array
    {
        $ips = preg_split('/[\s,]+/', trim($value), -1, PREG_SPLIT_NO_EMPTY);

        return array_values(array_unique($ips));
    }
}
