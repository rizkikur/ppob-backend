<?php

namespace App\Domain\Favorite\Models;

use App\Domain\Auth\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Favorite extends Model
{
    public const SERVICES = [
        'pulsa',
        'paket_data',
        'token_listrik',
        'tagihan_listrik',
        'emoney',
        'pdam',
        'bpjs',
        'game',
    ];

    protected $table = 'favorites';

    protected $fillable = [
        'user_id',
        'service',
        'label',
        'customer_number',
        'provider_code',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
