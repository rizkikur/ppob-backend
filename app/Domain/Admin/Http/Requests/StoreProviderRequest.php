<?php

namespace App\Domain\Admin\Http\Requests;

use Illuminate\Validation\Rule;

class StoreProviderRequest extends UpdateProviderSettingsRequest
{
    public function authorize(): bool
    {
        return $this->user('admin')?->isSuperAdmin() ?? false;
    }

    public function rules(): array
    {
        $rules = parent::rules();
        $drivers = array_map(fn (string $path): string => pathinfo($path, PATHINFO_FILENAME), glob(app_path('Domain/Ppob/Drivers/*Driver.php')) ?: []);
        $rules['driver'][] = Rule::in($drivers);
        $rules['code'] = ['required', 'string', 'max:40', 'regex:/^[a-z0-9_\-]+$/', Rule::unique('providers', 'code')];

        return $rules;
    }

    public function messages(): array
    {
        return ['driver.in' => 'Pilih driver supplier yang tersedia di aplikasi.'];
    }
}
