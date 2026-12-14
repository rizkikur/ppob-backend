<?php

namespace App\Domain\Wallet\Models;

use App\Domain\Auth\Models\User;
use App\Domain\Shared\Casts\MoneyCast;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Model TopupRequest — permintaan top-up saldo dompet.
 *
 * Mendukung dua metode:
 * - payment_gateway: otomatis via Midtrans/Xendit, konfirmasi via webhook
 * - manual_transfer: transfer bank manual, dikonfirmasi admin
 */
class TopupRequest extends Model
{
    protected $table = 'topup_requests';

    protected $fillable = [
        'user_id',
        'amount_cents',
        'unique_code',
        'total_transfer_cents',
        'method',
        'payment_gateway',
        'gateway_ref',
        'gateway_payload',
        'status',
        'idempotency_key',
        'paid_at',
        'confirmed_by',
        'confirmed_at',
        'expires_at',
        'proof_path',
        'proof_uploaded_at',
        'verified_amount_cents',
        'unique_code_revenue_cents',
        'bank_received_at',
        'bank_transfer_reference',
    ];

    protected $casts = [
        'amount_cents' => MoneyCast::class,
        'unique_code' => 'integer',
        'total_transfer_cents' => MoneyCast::class,
        'verified_amount_cents' => MoneyCast::class,
        'unique_code_revenue_cents' => MoneyCast::class,
        'gateway_payload' => 'array',
        'paid_at' => 'datetime',
        'confirmed_at' => 'datetime',
        'expires_at' => 'datetime',
        'proof_uploaded_at' => 'datetime',
        'bank_received_at' => 'datetime',
    ];

    // ─── Konstanta status ─────────────────────────────────

    public const STATUS_PENDING = 'pending';

    public const STATUS_PAID = 'paid';

    public const STATUS_FAILED = 'failed';

    public const STATUS_EXPIRED = 'expired';

    // ─── Relasi ───────────────────────────────────────────

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    // ─── Helpers ──────────────────────────────────────────

    public function isPaid(): bool
    {
        return $this->status === self::STATUS_PAID;
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isManualTransfer(): bool
    {
        return $this->method === 'manual_transfer';
    }

    public function isExpired(): bool
    {
        return $this->status === self::STATUS_EXPIRED
            || ($this->isPending() && $this->transferWindowClosed(now()));
    }

    public function transferWindowClosed(CarbonInterface $at): bool
    {
        return $this->status === self::STATUS_EXPIRED
            || ($this->expires_at !== null && $at->gte($this->expires_at));
    }

    public function canReviewManualTransfer(): bool
    {
        return $this->isManualTransfer()
            && ($this->isPending() || $this->status === self::STATUS_EXPIRED);
    }

    public function canUploadProof(CarbonInterface $at): bool
    {
        return $this->canReviewManualTransfer()
            && (! $this->transferWindowClosed($at) || ! $this->hasProof());
    }

    public function displayStatus(CarbonInterface $at): string
    {
        if ($this->canReviewManualTransfer() && $this->transferWindowClosed($at)) {
            return $this->hasProof() || $this->requiresReconciliation() ? self::STATUS_PENDING : self::STATUS_EXPIRED;
        }

        return $this->status;
    }

    public function requiresReconciliation(): bool
    {
        return $this->canReviewManualTransfer() && $this->bank_received_at !== null
            && $this->expires_at !== null && $this->bank_received_at->gte($this->expires_at);
    }

    public function scopeAwaitingReview(Builder $query, CarbonInterface $at): Builder
    {
        return $query->where(function (Builder $query) use ($at) {
            $query->where(function (Builder $query) use ($at) {
                $query->where('status', self::STATUS_PENDING)
                    ->where(function (Builder $query) use ($at) {
                        $query->where('method', '!=', 'manual_transfer')
                            ->orWhereNull('expires_at')
                            ->orWhere('expires_at', '>', $at);
                    });
            })->orWhere(function (Builder $query) {
                $query->where('method', 'manual_transfer')
                    ->whereIn('status', [self::STATUS_PENDING, self::STATUS_EXPIRED])
                    ->where(fn (Builder $query) => $query->whereNotNull('proof_path')->orWhereNotNull('bank_received_at'));
            });
        });
    }

    public function scopeWithClosedPaymentWindow(Builder $query, CarbonInterface $at): Builder
    {
        return $query->where(function (Builder $query) use ($at) {
            $query->where(fn (Builder $query) => $query->where('method', '!=', 'manual_transfer')->where('status', self::STATUS_EXPIRED))
                ->orWhere(function (Builder $query) use ($at) {
                    $query->where('method', 'manual_transfer')->whereNull('proof_path')->whereNull('bank_received_at')
                        ->where(function (Builder $query) use ($at) {
                            $query->where('status', self::STATUS_EXPIRED)
                                ->orWhere(fn (Builder $query) => $query->where('status', self::STATUS_PENDING)->where('expires_at', '<=', $at));
                        });
                });
        });
    }

    public function expectedTransferCents(): int
    {
        return $this->total_transfer_cents?->toCents() ?? $this->amount_cents->toCents();
    }

    public function formattedUniqueCode(): ?string
    {
        return $this->unique_code !== null
            ? str_pad((string) $this->unique_code, 3, '0', STR_PAD_LEFT)
            : null;
    }

    public function hasProof(): bool
    {
        return ! empty($this->proof_path);
    }

    public function getPaymentUrl(): ?string
    {
        return $this->gateway_payload['payment_url'] ?? null;
    }
}
