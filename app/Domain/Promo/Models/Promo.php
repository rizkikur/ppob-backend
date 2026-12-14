<?php

namespace App\Domain\Promo\Models;

use App\Domain\Admin\Models\Admin;
use App\Domain\Auth\Models\UserTier;
use App\Domain\Product\Models\ProductCategory;
use App\Domain\Shared\Casts\MoneyCast;
use App\Domain\Shared\ValueObjects\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Promo extends Model
{
    protected $table = 'promos';

    public const TYPE_DISCOUNT = 'discount';

    public const TYPE_CASHBACK = 'cashback';

    public const VALUE_FIXED = 'fixed';

    public const VALUE_PERCENTAGE = 'percentage';

    protected $fillable = [
        'code',
        'name',
        'description',
        'type',
        'value_type',
        'value',
        'max_discount_cents',
        'min_transaction_cents',
        'quota',
        'used_count',
        'per_user_limit',
        'budget_limit_cents',
        'budget_used_cents',
        'target_category_id',
        'target_user_tier_id',
        'starts_at',
        'ends_at',
        'is_active',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'value' => 'integer',
        'max_discount_cents' => MoneyCast::class,
        'min_transaction_cents' => MoneyCast::class,
        'quota' => 'integer',
        'used_count' => 'integer',
        'per_user_limit' => 'integer',
        'budget_limit_cents' => MoneyCast::class,
        'budget_used_cents' => MoneyCast::class,
        'is_active' => 'boolean',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
    ];

    protected $attributes = [
        'min_transaction_cents' => 0,
        'used_count' => 0,
        'per_user_limit' => 1,
        'budget_used_cents' => 0,
        'is_active' => true,
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'target_category_id');
    }

    public function userTier(): BelongsTo
    {
        return $this->belongsTo(UserTier::class, 'target_user_tier_id');
    }

    public function usages(): HasMany
    {
        return $this->hasMany(PromoUsage::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'updated_by');
    }

    public function isDiscount(): bool
    {
        return $this->type === self::TYPE_DISCOUNT;
    }

    public function isCashback(): bool
    {
        return $this->type === self::TYPE_CASHBACK;
    }

    public function isPercentage(): bool
    {
        return $this->value_type === self::VALUE_PERCENTAGE;
    }

    /**
     * Hitung nominal benefit (diskon / cashback) untuk nilai transaksi tertentu.
     */
    public function calculateBenefit(Money $orderAmount): Money
    {
        $orderCents = $orderAmount->toCents();
        if ($orderCents <= 0) {
            return Money::zero();
        }

        if ($this->isPercentage()) {
            // value disimpan dalam basis points (100 bps = 1%, 10000 bps = 100%)
            $benefitCents = (int) floor(($orderCents * $this->value) / 10000);
        } else {
            $benefitCents = (int) $this->value;
        }

        $maxCents = $this->max_discount_cents?->toCents();
        if ($maxCents !== null && $maxCents > 0) {
            $benefitCents = min($benefitCents, $maxCents);
        }

        // Benefit tidak boleh melebihi nilai transaksi
        $benefitCents = min($benefitCents, $orderCents);

        return Money::fromCents(max(0, $benefitCents));
    }

    public function formattedValue(): string
    {
        if ($this->isPercentage()) {
            $pct = $this->value / 100;
            $formatted = fmod($pct, 1.0) === 0.0
                ? number_format($pct, 0, ',', '.')
                : rtrim(rtrim(number_format($pct, 2, ',', '.'), '0'), ',');

            return $formatted.'%';
        }

        return Money::fromCents($this->value)->format();
    }

    public function remainingQuota(): ?int
    {
        if ($this->quota === null) {
            return null;
        }

        return max(0, $this->quota - $this->used_count);
    }

    public function remainingBudget(): ?Money
    {
        if ($this->budget_limit_cents === null) {
            return null;
        }

        $used = $this->budget_used_cents?->toCents() ?? 0;
        $limit = $this->budget_limit_cents->toCents();

        return Money::fromCents(max(0, $limit - $used));
    }

    public function quotaProgressPercent(): float
    {
        if ($this->quota === null || $this->quota <= 0) {
            return 0.0;
        }

        return min(100.0, round(($this->used_count / $this->quota) * 100, 1));
    }

    public function budgetProgressPercent(): float
    {
        $limit = $this->budget_limit_cents?->toCents() ?? 0;
        if ($limit <= 0) {
            return 0.0;
        }

        $used = $this->budget_used_cents?->toCents() ?? 0;

        return min(100.0, round(($used / $limit) * 100, 1));
    }

    public function computedStatus(): string
    {
        if (! $this->is_active) {
            return 'inactive';
        }

        $now = now();
        if ($this->starts_at && $this->starts_at->isFuture()) {
            return 'scheduled';
        }

        if ($this->ends_at && $this->ends_at->isPast()) {
            return 'expired';
        }

        if ($this->quota !== null && $this->used_count >= $this->quota) {
            return 'exhausted';
        }

        if ($this->budget_limit_cents !== null && ($this->budget_used_cents?->toCents() ?? 0) >= $this->budget_limit_cents->toCents()) {
            return 'budget_exhausted';
        }

        return 'active';
    }

    public function scopeCurrentlyValid(Builder $query): Builder
    {
        $now = now();

        return $query
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', $now))
            ->where(fn ($q) => $q->whereNull('quota')->orWhereColumn('used_count', '<', 'quota'))
            ->where(fn ($q) => $q->whereNull('budget_limit_cents')->orWhereColumn('budget_used_cents', '<', 'budget_limit_cents'));
    }
}
