<?php

namespace App\Domain\Auth\Models;

use App\Domain\Transaction\Models\Transaction;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * Model User — entitas utama pengguna aplikasi.
 *
 * Semua relasi dan akses data user dipusatkan di sini.
 * Jangan taruh User model di app/Models (sudah dihapus/dikosongkan).
 */
class User extends Authenticatable
{
    use HasApiTokens;
    use HasFactory;
    use Notifiable;

    protected $table = 'users';

    protected $fillable = [
        'user_tier_id',
        'name',
        'phone',
        'email',
        'email_verified_at',
        'pin_hash',
        'role',
        'fcm_token',
        'is_active',
        'is_verified',
    ];

    protected $hidden = [
        'pin_hash',
        'remember_token',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'is_active' => 'boolean',
        'is_verified' => 'boolean',
    ];

    // ─── Relasi ───────────────────────────────────────────

    public function tier(): BelongsTo
    {
        return $this->belongsTo(UserTier::class, 'user_tier_id');
    }

    public function userTier(): BelongsTo
    {
        return $this->tier();
    }

    /**
     * Forward declaration — Wallet domain belum ada, gunakan string class.
     */
    public function wallet(): HasOne
    {
        return $this->hasOne('App\Domain\Wallet\Models\Wallet', 'user_id');
    }

    public function otpCodes(): HasMany
    {
        return $this->hasMany(OtpCode::class, 'phone', 'phone');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class, 'user_id');
    }

    // ─── Helpers ──────────────────────────────────────────

    /** Apakah user sudah mengatur PIN? */
    public function hasPin(): bool
    {
        return ! empty($this->pin_hash);
    }
}
