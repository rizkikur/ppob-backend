<?php

namespace App\Domain\Wallet\Models;

use Illuminate\Database\Eloquent\Model;

class ManualTopupDestination extends Model
{
    public const ACTIVE_ID = 1;

    protected $fillable = ['bank_name', 'account_number', 'account_name', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @return array{bank_name: string, account_number: string, account_name: string}|null */
    public static function current(): ?array
    {
        $stored = self::query()->where('is_active', true)->orderBy('id')->first();
        if ($stored !== null) {
            return $stored->only(['bank_name', 'account_number', 'account_name']);
        }

        if (self::query()->exists()) {
            return null;
        }

        $configured = config('ppob.manual_topup_destination');
        $number = trim((string) ($configured['account_number'] ?? ''));
        $name = trim((string) ($configured['account_name'] ?? ''));
        if ($number === '' || $name === '') {
            return null;
        }

        return [
            'bank_name' => trim((string) ($configured['bank_name'] ?? '')),
            'account_number' => $number,
            'account_name' => $name,
        ];
    }
}
