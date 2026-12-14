<?php

namespace App\Domain\Promo\Models;

use App\Domain\Auth\Models\User;
use App\Domain\Shared\Casts\MoneyCast;
use App\Domain\Transaction\Models\Transaction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PromoUsage extends Model
{
    protected $table = 'promo_usages';

    public const STATUS_RESERVED = 'reserved';

    public const STATUS_APPLIED = 'applied';

    public const STATUS_RELEASED = 'released';

    protected $fillable = [
        'promo_id',
        'user_id',
        'transaction_id',
        'promo_type',
        'benefit_cents',
        'status',
        'cashback_credited_at',
    ];

    protected $casts = [
        'benefit_cents' => MoneyCast::class,
        'cashback_credited_at' => 'datetime',
    ];

    public function promo(): BelongsTo
    {
        return $this->belongsTo(Promo::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }
}
