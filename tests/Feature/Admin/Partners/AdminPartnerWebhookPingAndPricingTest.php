<?php

namespace Tests\Feature\Admin\Partners;

use App\Domain\Admin\Enums\AdminRole;
use App\Domain\Admin\Models\Admin;
use App\Domain\Partner\Models\Partner;
use App\Domain\Partner\Models\PartnerProductPrice;
use App\Domain\Partner\Models\PartnerRoutingRule;
use App\Domain\Partner\Models\WebhookDelivery;
use App\Domain\Ppob\Models\ProductSupplierRoute;
use App\Domain\Ppob\Services\SupplierRoutingService;
use App\Domain\Product\Models\Product;
use App\Domain\Product\Models\ProductCategory;
use App\Domain\Product\Models\Provider;
use App\Domain\Shared\ValueObjects\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AdminPartnerWebhookPingAndPricingTest extends TestCase
{
    use RefreshDatabase;

    private Admin $admin;

    private Partner $partner;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = Admin::create([
            'name' => 'Super Admin',
            'email' => 'super@ppob.test',
            'password' => Hash::make('password'),
            'role' => AdminRole::SUPER_ADMIN,
            'is_active' => true,
        ]);

        $this->partner = Partner::create([
            'name' => 'PT Mitra Sejahtera',
            'api_key' => 'partner_key_12345678901234567890123456789012',
            'secret' => encrypt('secret_key_123'),
            'callback_url' => 'https://mitra.example.com/callback/ppob',
            'callback_secret' => encrypt('cb_secret_123'),
            'is_active' => true,
            'rate_limit_rpm' => 120,
        ]);

        $category = ProductCategory::create([
            'name' => 'Pulsa',
            'code' => 'PULSA',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $provider = Provider::create([
            'name' => 'Digiflazz',
            'code' => 'DIGIFLAZZ',
            'driver' => 'DigiflazzDriver',
            'priority' => 1,
            'is_active' => true,
        ]);

        $this->product = Product::create([
            'sku_code' => 'TSEL10',
            'name' => 'Telkomsel 10K',
            'category_id' => $category->id,
            'provider_id' => $provider->id,
            'base_price_cents' => Money::fromCents(1010000),
            'admin_fee_cents' => Money::fromCents(10000),
            'product_type' => 'prepaid',
            'is_active' => true,
        ]);
    }

    public function test_admin_can_ping_partner_webhook_successfully(): void
    {
        Http::fake([
            'https://mitra.example.com/callback/ppob' => Http::response(['status' => 'received'], 200),
        ]);

        $response = $this->actingAs($this->admin, 'admin')
            ->post(route('admin.partners.webhooks.ping', $this->partner));

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('webhook_deliveries', [
            'partner_id' => $this->partner->id,
            'status' => WebhookDelivery::STATUS_DELIVERED,
            'response_code' => 200,
            'callback_url' => 'https://mitra.example.com/callback/ppob',
        ]);
    }

    public function test_admin_ping_webhook_handles_failure(): void
    {
        Http::fake([
            'https://mitra.example.com/callback/ppob' => Http::response(['error' => 'server error'], 500),
        ]);

        $response = $this->actingAs($this->admin, 'admin')
            ->post(route('admin.partners.webhooks.ping', $this->partner));

        $response->assertRedirect();
        $response->assertSessionHas('error');

        $this->assertDatabaseHas('webhook_deliveries', [
            'partner_id' => $this->partner->id,
            'status' => WebhookDelivery::STATUS_FAILED,
            'response_code' => 500,
        ]);
    }

    public function test_admin_can_delete_custom_price_override(): void
    {
        PartnerProductPrice::create([
            'partner_id' => $this->partner->id,
            'product_id' => $this->product->id,
            'sell_price_cents' => Money::fromCents(1030000),
            'is_active' => true,
        ]);

        $this->assertDatabaseHas('partner_product_prices', [
            'partner_id' => $this->partner->id,
            'product_id' => $this->product->id,
        ]);

        $response = $this->actingAs($this->admin, 'admin')
            ->delete(route('admin.partners.pricing.destroy', [$this->partner, $this->product]));

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $this->assertDatabaseMissing('partner_product_prices', [
            'partner_id' => $this->partner->id,
            'product_id' => $this->product->id,
        ]);
    }

    public function test_v2_partner_credential_rotation_whitelist_and_webhook_forms_match_storage(): void
    {
        $this->actingAs($this->admin, 'admin')->withSession(['admin_2fa_verified' => true]);

        $this->post(route('admin.v2.partners.rotate_keys', $this->partner))
            ->assertRedirect()
            ->assertSessionHas('newly_generated_key')
            ->assertSessionHas('newly_generated_secret');

        $this->put(route('admin.v2.partners.ip_whitelist', $this->partner), [
            'allowed_ips' => "192.0.2.10\n198.51.100.0/24",
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertSame(['192.0.2.10', '198.51.100.0/24'], $this->partner->fresh()->allowed_ips);

        $this->put(route('admin.v2.partners.webhook.update', $this->partner), [
            'callback_url' => 'https://partner.example.test/hooks',
            'callback_secret' => 'replacement_callback_secret_123',
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertSame('https://partner.example.test/hooks', $this->partner->fresh()->callback_url);
        $this->assertSame('replacement_callback_secret_123', $this->partner->fresh()->getCallbackSecretDecrypted());

        $this->post(route('admin.v2.partners.routing_rules.store', $this->partner), [
            'category_code' => 'PULSA',
            'preferred_provider_id' => $this->product->provider_id,
            'allow_failover' => '1',
            'failover_policy' => PartnerRoutingRule::POLICY_SAME_CATEGORY,
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertDatabaseHas('partner_routing_rules', [
            'partner_id' => $this->partner->id,
            'category_code' => 'PULSA',
            'preferred_provider_id' => $this->product->provider_id,
            'allow_failover' => true,
            'failover_policy' => PartnerRoutingRule::POLICY_SAME_CATEGORY,
        ]);
    }

    public function test_v2_partner_profile_accepts_only_persisted_protocol_settings(): void
    {
        $this->actingAs($this->admin, 'admin')->withSession(['admin_2fa_verified' => true]);
        $partnerUser = $this->partner->getOrCreateUser();
        PartnerRoutingRule::create([
            'partner_id' => $this->partner->id,
            'category_code' => 'PULSA',
            'preferred_provider_id' => $this->product->provider_id,
            'allow_failover' => true,
            'failover_policy' => PartnerRoutingRule::POLICY_SAME_CATEGORY,
        ]);

        $this->get(route('admin.v2.users.show', $partnerUser))
            ->assertOk()
            ->assertSee('name="rate_limit_rpm"', false)
            ->assertSee('name="allowed_ips"', false)
            ->assertSee('name="callback_url"', false)
            ->assertSee('name="callback_secret"', false)
            ->assertSee('name="category_code"', false)
            ->assertSee('name="preferred_provider_id"', false)
            ->assertSee('name="allow_failover"', false)
            ->assertSee('name="failover_policy"', false)
            ->assertSee('PULSA')
            ->assertSee($this->product->provider->name)
            ->assertDontSee('name="webhook_secret"', false);

        $this->put(route('admin.v2.partners.update', $this->partner), [
            'name' => $this->partner->name,
            'protocol' => 'json',
            'rate_limit_rpm' => 120,
            'response_mode' => 'async',
            'response_timeout_ms' => 10000,
            'callback_url' => $this->partner->callback_url,
        ])->assertRedirect()->assertSessionHas('success');

        $this->put(route('admin.v2.partners.update', $this->partner), [
            'name' => $this->partner->name,
            'protocol' => 'rest',
            'rate_limit_rpm' => 120,
            'response_mode' => 'async',
            'response_timeout_ms' => 10000,
        ])->assertSessionHasErrors('protocol');
    }

    public function test_v2_partner_cannot_delete_another_partners_routing_rule(): void
    {
        $otherPartner = Partner::create([
            'name' => 'Other Partner',
            'api_key' => 'other_partner_key_123456789012345678901234567890',
            'secret' => encrypt('other_partner_secret'),
            'is_active' => true,
            'rate_limit_rpm' => 60,
        ]);
        $rule = PartnerRoutingRule::create([
            'partner_id' => $otherPartner->id,
            'category_code' => 'PULSA',
            'allow_failover' => true,
            'failover_policy' => PartnerRoutingRule::POLICY_SAME_CATEGORY,
        ]);

        $this->actingAs($this->admin, 'admin')
            ->withSession(['admin_2fa_verified' => true])
            ->delete(route('admin.v2.partners.routing_rules.destroy', [$this->partner, $rule]))
            ->assertNotFound();

        $this->assertDatabaseHas('partner_routing_rules', ['id' => $rule->id, 'partner_id' => $otherPartner->id]);
    }

    public function test_v2_partner_routing_form_saves_and_displays_category_provider_and_failover_policy(): void
    {
        $this->actingAs($this->admin, 'admin')->withSession(['admin_2fa_verified' => true]);
        $partnerUser = $this->partner->getOrCreateUser();
        $defaultProvider = $this->product->provider;
        $preferredProvider = Provider::create([
            'name' => 'Backup Digiflazz',
            'code' => 'DIGIFLAZZ-BACKUP',
            'driver' => 'DigiflazzDriver',
            'priority' => 2,
            'is_active' => true,
        ]);
        ProductSupplierRoute::create([
            'product_id' => $this->product->id,
            'provider_id' => $defaultProvider->id,
            'priority' => 1,
            'is_active' => true,
        ]);
        ProductSupplierRoute::create([
            'product_id' => $this->product->id,
            'provider_id' => $preferredProvider->id,
            'priority' => 2,
            'is_active' => true,
        ]);

        $this->get(route('admin.v2.users.show', $partnerUser))
            ->assertOk()
            ->assertSee('name="category_code"', false)
            ->assertSee('name="preferred_provider_id"', false)
            ->assertSee('name="allow_failover"', false)
            ->assertSee('name="failover_policy"', false);

        $this->post(route('admin.v2.partners.routing_rules.store', $this->partner), [
            'category_code' => 'PULSA',
            'preferred_provider_id' => $preferredProvider->id,
            'allow_failover' => '1',
            'failover_policy' => PartnerRoutingRule::POLICY_SAME_CATEGORY,
        ])->assertRedirect()->assertSessionHas('success');

        $rule = PartnerRoutingRule::query()->where('partner_id', $this->partner->id)->sole();
        $this->assertSame('PULSA', $rule->category_code);
        $this->assertSame($preferredProvider->id, $rule->preferred_provider_id);
        $this->assertTrue($rule->allow_failover);
        $this->assertSame(PartnerRoutingRule::POLICY_SAME_CATEGORY, $rule->failover_policy);

        $this->get(route('admin.v2.users.show', $partnerUser))
            ->assertOk()
            ->assertSee('Pulsa')
            ->assertSee('Backup Digiflazz')
            ->assertSee('Rute produk');

        $partnerRoute = app(SupplierRoutingService::class)->resolve($this->product, $this->partner);
        $defaultPartner = Partner::create([
            'name' => 'Partner Tanpa Override',
            'api_key' => 'default_partner_key_123456789012345678901234567890',
            'secret' => encrypt('default_partner_secret'),
            'is_active' => true,
        ]);
        $defaultRoute = app(SupplierRoutingService::class)->resolve($this->product, $defaultPartner);

        $this->assertSame($preferredProvider->id, $partnerRoute->getProviderId());
        $this->assertSame($defaultProvider->id, $defaultRoute->getProviderId());
    }

    public function test_v2_partner_catalog_mode_and_product_allowlist_can_be_managed(): void
    {
        $this->actingAs($this->admin, 'admin')->withSession(['admin_2fa_verified' => true]);
        $partnerUser = $this->partner->getOrCreateUser();

        $this->put(route('admin.v2.partners.catalog.update', $this->partner), [
            'product_catalog_mode' => 'selected',
        ])->assertRedirect()->assertSessionHas('success');

        $this->post(route('admin.v2.partners.catalog.products.add', [$this->partner, $this->product]), [])
            ->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('partner_product_accesses', [
            'partner_id' => $this->partner->id,
            'product_id' => $this->product->id,
        ]);

        $this->get(route('admin.v2.users.show', $partnerUser))
            ->assertOk()
            ->assertSee('Mode katalog produk')
            ->assertSee('Telkomsel 10K')
            ->assertSee('Tersedia untuk partner');

        $this->delete(route('admin.v2.partners.catalog.products.remove', [$this->partner, $this->product]))
            ->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseMissing('partner_product_accesses', [
            'partner_id' => $this->partner->id,
            'product_id' => $this->product->id,
        ]);

        $this->put(route('admin.v2.partners.catalog.update', $this->partner), [
            'product_catalog_mode' => 'all',
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertSame('all', $this->partner->fresh()->product_catalog_mode);
    }
}
