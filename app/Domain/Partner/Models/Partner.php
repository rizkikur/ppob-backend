<?php

namespace App\Domain\Partner\Models;

use App\Domain\Auth\Models\User;
use App\Domain\Partner\Services\PartnerAccountService;
use App\Domain\Product\Models\Product;
use App\Domain\Shared\ValueObjects\Money;
use App\Domain\Wallet\Models\Wallet;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * Model Partner — mitra bisnis dengan akses Open API (B2B / H2H).
 * api_key: plaintext (digunakan sebagai identifier lookup).
 * secret: terenkripsi dengan Laravel encrypt(), digunakan untuk HMAC.
 * allowed_ips: array IP whitelist, null = semua IP diizinkan.
 */
class Partner extends Model
{
    protected $table = 'partners';

    protected $fillable = [
        'user_id',
        'name',
        'api_key',
        'secret',
        'allowed_ips',
        'is_active',
        'rate_limit_rpm',
        'protocol',
        'response_mode',
        'response_timeout_ms',
        'callback_url',
        'callback_secret',
        'product_catalog_mode',
    ];

    protected $hidden = ['secret', 'callback_secret'];

    protected $casts = [
        'allowed_ips' => 'array',
        'is_active' => 'boolean',
        'rate_limit_rpm' => 'integer',
        'response_timeout_ms' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function logs(): HasMany
    {
        return $this->hasMany(PartnerLog::class);
    }

    public function productPrices(): HasMany
    {
        return $this->hasMany(PartnerProductPrice::class);
    }

    public function catalogProducts(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'partner_product_accesses');
    }

    public function allowsProduct(Product $product): bool
    {
        if (($this->product_catalog_mode ?? 'all') === 'all') {
            return true;
        }

        return $this->catalogProducts()->whereKey($product->id)->exists();
    }

    public function routingRules(): HasMany
    {
        return $this->hasMany(PartnerRoutingRule::class);
    }

    public function webhookDeliveries(): HasMany
    {
        return $this->hasMany(WebhookDelivery::class);
    }

    public function isAsync(): bool
    {
        return ($this->response_mode ?? 'async') === 'async';
    }

    public function isSync(): bool
    {
        return ($this->response_mode ?? 'async') === 'sync';
    }

    public function getSecretDecrypted(): string
    {
        return $this->decryptSecret($this->secret);
    }

    public function getCallbackSecretDecrypted(): string
    {
        if ($this->callback_secret === null || $this->callback_secret === '') {
            return $this->getSecretDecrypted();
        }

        return $this->decryptSecret($this->callback_secret);
    }

    private function decryptSecret(string $value): string
    {
        $secret = decrypt($value);
        if (! is_string($secret) || $secret === '') {
            throw new DecryptException('Kredensial mitra tidak valid.');
        }

        return $secret;
    }

    /**
     * Hitung harga jual khusus partner untuk suatu produk (ADR-006).
     */
    public function getPriceForProduct(Product $product, ?Collection $loadedPrices = null): Money
    {
        $customPrice = $loadedPrices === null
            ? $this->productPrices()->where('product_id', $product->id)->where('is_active', true)->first()
            : $loadedPrices->get($product->id);

        if ($customPrice && $customPrice->sell_price_cents) {
            return $customPrice->sell_price_cents;
        }

        // Fallback: harga modal + admin fee
        $base = $product->base_price_cents ?? Money::zero();
        $fee = $product->admin_fee_cents ?? Money::zero();

        return $base->add($fee);
    }

    /**
     * Ambil atau inisialisasi User representasi partner untuk pengelolaan dompet/saldo.
     */
    public function getOrCreateUser(): User
    {
        return app(PartnerAccountService::class)->getOrCreateUser($this);
    }

    /**
     * Ambil saldo deposit partner saat ini.
     */
    public function getBalance(): Money
    {
        $user = $this->getOrCreateUser();
        $wallet = Wallet::where('user_id', $user->id)->first();

        return $wallet ? $wallet->balance() : Money::zero();
    }
}
