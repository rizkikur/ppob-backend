<?php

namespace Tests\Feature\Promo;

use App\Domain\Auth\Models\User;
use App\Domain\Auth\Models\UserTier;
use App\Domain\Product\Models\Product;
use App\Domain\Product\Models\ProductCategory;
use App\Domain\Product\Models\Provider;
use App\Domain\Promo\Models\Promo;
use App\Domain\Promo\Models\PromoUsage;
use App\Domain\Security\Models\PinVerificationToken;
use App\Domain\Shared\ValueObjects\Money;
use App\Domain\Transaction\Models\Transaction;
use App\Domain\Transaction\Services\TransactionService;
use App\Domain\Wallet\Models\WalletMutation;
use App\Domain\Wallet\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PromoTransactionFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $tier = UserTier::create(['name' => 'retail', 'label' => 'Retail']);
        $this->user = User::create([
            'user_tier_id' => $tier->id,
            'name' => 'Budi Promo',
            'phone' => '081234567890',
            'email' => 'budi@promo.test',
            'is_active' => true,
            'is_verified' => true,
        ]);

        app(WalletService::class)->credit($this->user, Money::fromRupiah(100000), WalletMutation::REF_TOPUP, null, 'Saldo awal');

        $provider = Provider::create([
            'name' => 'Sandbox',
            'code' => 'sandbox',
            'driver' => 'FakePpobDriver',
            'is_active' => true,
            'config' => [],
        ]);
        $category = ProductCategory::create(['name' => 'Pulsa', 'code' => 'pulsa', 'is_active' => true]);

        $this->product = Product::create([
            'provider_id' => $provider->id,
            'category_id' => $category->id,
            'sku_code' => 'TSEL50K',
            'name' => 'Telkomsel 50K',
            'product_type' => Product::TYPE_PREPAID,
            'base_price_cents' => 4900000,
            'admin_fee_cents' => 100000, // Harga jual default: Rp 50.000 (5.000.000 cents)
            'is_active' => true,
        ]);
    }

    private function issuePinToken(): string
    {
        $token = Str::random(64);
        PinVerificationToken::create([
            'user_id' => $this->user->id,
            'token' => $token,
            'purpose' => 'transaction',
            'expires_at' => now()->addMinutes(5),
        ]);

        return $token;
    }

    public function test_mobile_can_list_and_validate_promo(): void
    {
        Sanctum::actingAs($this->user);

        Promo::create([
            'code' => 'HEMAT5K',
            'name' => 'Diskon 5 Ribu',
            'type' => Promo::TYPE_DISCOUNT,
            'value_type' => Promo::VALUE_FIXED,
            'value' => 500000,
            'min_transaction_cents' => 2000000,
            'is_active' => true,
        ]);

        $this->getJson('/api/v1/promos')
            ->assertOk()
            ->assertJsonFragment(['code' => 'HEMAT5K']);

        $this->postJson('/api/v1/promos/validate', [
            'promo_code' => 'hemat5k',
            'sku_code' => 'TSEL50K',
        ])
            ->assertOk()
            ->assertJsonPath('data.discount', 500000)
            ->assertJsonPath('data.final_pay', 4500000);
    }

    public function test_discount_promo_reduces_debit_and_releases_on_failure(): void
    {
        Queue::fake();
        Sanctum::actingAs($this->user);

        $promo = Promo::create([
            'code' => 'DISKON10',
            'name' => 'Diskon 10%',
            'type' => Promo::TYPE_DISCOUNT,
            'value_type' => Promo::VALUE_PERCENTAGE,
            'value' => 1000, // 10%
            'max_discount_cents' => 400000, // Maks Rp 4.000
            'quota' => 5,
            'budget_limit_cents' => 2000000,
            'is_active' => true,
        ]);

        $res = $this->withHeaders([
            'Idempotency-Key' => (string) Str::uuid(),
            'X-Pin-Token' => $this->issuePinToken(),
        ])->postJson('/api/v1/transactions', [
            'sku_code' => 'TSEL50K',
            'customer_number' => '081234567890',
            'promo_code' => 'DISKON10',
        ]);

        $res->assertCreated()
            ->assertJsonPath('data.promo_code', 'DISKON10')
            ->assertJsonPath('data.discount', 400000)
            ->assertJsonPath('data.sell_price', 4600000);

        // Saldo awal 100.000 - 46.000 = 54.000
        $this->assertSame(5400000, app(WalletService::class)->getBalance($this->user)->toCents());
        $this->assertSame(1, $promo->fresh()->used_count);
        $this->assertSame(400000, $promo->fresh()->budget_used_cents->toCents());

        // Jika transaksi gagal, saldo & kuota promo dikembalikan
        $tx = Transaction::firstOrFail();
        app(TransactionService::class)->failAndRefund($tx, 'Supplier timeout');

        $this->assertSame(10000000, app(WalletService::class)->getBalance($this->user)->toCents());
        $this->assertSame(0, $promo->fresh()->used_count);
        $this->assertSame(0, $promo->fresh()->budget_used_cents->toCents());
        $this->assertSame(PromoUsage::STATUS_RELEASED, PromoUsage::where('transaction_id', $tx->id)->value('status'));
    }

    public function test_cashback_promo_credits_wallet_only_after_transaction_success(): void
    {
        Queue::fake();
        Sanctum::actingAs($this->user);

        $promo = Promo::create([
            'code' => 'CASHBACK3K',
            'name' => 'Cashback Rp 3.000',
            'type' => Promo::TYPE_CASHBACK,
            'value_type' => Promo::VALUE_FIXED,
            'value' => 300000,
            'quota' => 10,
            'is_active' => true,
        ]);

        $res = $this->withHeaders([
            'Idempotency-Key' => (string) Str::uuid(),
            'X-Pin-Token' => $this->issuePinToken(),
        ])->postJson('/api/v1/transactions', [
            'sku_code' => 'TSEL50K',
            'customer_number' => '081234567890',
            'promo_code' => 'CASHBACK3K',
        ]);

        $res->assertCreated()
            ->assertJsonPath('data.cashback', 300000)
            ->assertJsonPath('data.sell_price', 5000000);

        // Sebelum sukses, saldo = 100.000 - 50.000 = 50.000 (cashback belum cair)
        $this->assertSame(5000000, app(WalletService::class)->getBalance($this->user)->toCents());

        $tx = Transaction::firstOrFail();
        app(TransactionService::class)->markSuccess($tx, 'PROV-REF-123');

        // Setelah sukses, cashback 3.000 cair ke wallet -> 53.000
        $this->assertSame(5300000, app(WalletService::class)->getBalance($this->user)->toCents());
        $this->assertSame(PromoUsage::STATUS_APPLIED, PromoUsage::where('transaction_id', $tx->id)->value('status'));
        $this->assertDatabaseHas('wallet_mutations', [
            'user_id' => $this->user->id,
            'reference_type' => WalletMutation::REF_CASHBACK,
            'reference_id' => $tx->id,
            'amount_cents' => 300000,
        ]);
    }
}
