<?php

namespace App\Domain\Admin\Http\Requests;

use App\Domain\Transaction\Models\Transaction;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class TransactionFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('admin') !== null;
    }

    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'tx_id' => ['nullable', 'string', 'max:100'],
            'customer_number' => ['nullable', 'string', 'max:100'],
            'operator_id' => ['nullable', 'integer', 'exists:operators,id'],
            'sku_code' => ['nullable', 'string', 'max:50'],
            'denom' => ['nullable', 'integer', 'min:0'],
            'status' => [
                'nullable',
                'string',
                Rule::in([
                    Transaction::STATUS_PENDING,
                    Transaction::STATUS_PROCESSING,
                    Transaction::STATUS_SUCCESS,
                    Transaction::STATUS_FAILED,
                    Transaction::STATUS_REFUNDED,
                ]),
            ],
            'provider_id' => ['nullable', 'integer', 'exists:providers,id'],
            'partner_id' => ['nullable', 'integer', 'exists:partners,id'],
            'is_failover' => ['nullable', 'boolean'],
            'date_start' => ['nullable', 'date'],
            'date_end' => ['nullable', 'date', 'after_or_equal:date_start'],
            'export' => ['nullable', 'string', Rule::in(['csv'])],
            'live' => ['nullable'],
        ];
    }

    /**
     * Sanitasi input sebelum validasi.
     */
    protected function prepareForValidation(): void
    {
        if ($this->has('q') && is_string($this->q)) {
            $this->merge([
                'q' => strip_tags(trim($this->q)),
            ]);
        }
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->hasAny(['date_start', 'date_end'])) {
                return;
            }

            $start = $this->input('date_start');
            $end = $this->input('date_end');

            if (empty($start) || empty($end)) {
                return;
            }

            $days = Carbon::parse($start)->startOfDay()->diffInDays(Carbon::parse($end)->startOfDay()) + 1;
            if ($days > 31) {
                $validator->errors()->add('date_end', 'Rentang tanggal maksimal adalah 31 hari.');
            }
        });
    }

    /**
     * Pesan validasi kustom dalam bahasa Indonesia.
     */
    public function messages(): array
    {
        return [
            'date_start.date' => 'Format tanggal awal tidak valid.',
            'date_end.date' => 'Format tanggal akhir tidak valid.',
            'date_end.after_or_equal' => 'Tanggal awal tidak boleh lebih besar dari tanggal akhir.',
            'q.max' => 'Kata kunci pencarian maksimal 100 karakter.',
        ];
    }
}
