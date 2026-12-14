<?php

namespace Tests\Feature\Inquiry;

use App\Domain\Auth\Models\User;
use App\Domain\Auth\Models\UserTier;
use App\Domain\Ppob\Drivers\MLinkGatewayDriver;
use App\Domain\Ppob\Models\ProductSupplierRoute;
use App\Domain\Product\Models\Product;
use App\Domain\Product\Models\ProductCategory;
use App\Domain\Product\Models\Provider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PlnTokenInquiryTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Product $plnTokenProduct;

    private Provider $mlinkProvider;

    protected function setUp(): void
    {
        parent::setUp();

        MLinkGatewayDriver::enableSimulation(true);

        $tier = UserTier::firstOrCreate(['name' => 'end_user'], ['label' => 'End User']);
        $this->user = User::create([
            'user_tier_id' => $tier->id,
            'name' => 'PLN Token Tester',
            'phone' => '081299990001',
            'email' => 'pln_tester@example.com',
            'role' => 'user',
            'is_active' => true,
            'is_verified' => true,
        ]);

        $this->mlinkProvider = Provider::create([
            'name' => 'M-Link Gateway',
            'code' => 'mlink',
            'driver' => 'MLinkGatewayDriver',
            'queue_name' => 'supplier_mlink',
            'is_active' => true,
        ]);

        $category = ProductCategory::create([
            'name' => 'Token Listrik',
            'code' => 'token_listrik',
            'sort_order' => 3,
            'is_active' => true,
        ]);

        $this->plnTokenProduct = Product::create([
            'provider_id' => $this->mlinkProvider->id,
            'category_id' => $category->id,
            'sku_code' => 'PLN20',
            'name' => 'PLN Token Rp 20.000',
            'product_type' => 'prepaid',
            'base_price_cents' => 2000000,
            'admin_fee_cents' => 50000,
            'is_active' => true,
        ]);

        ProductSupplierRoute::create([
            'product_id' => $this->plnTokenProduct->id,
            'provider_id' => $this->mlinkProvider->id,
            'priority' => 1,
            'is_active' => true,
            'supplier_sku' => 'PLN20',
            'cost_cents' => 2000000,
        ]);
    }

    public function test_inquiry_pln_token_success_with_subscriber_data(): void
    {
        Sanctum::actingAs($this->user);

        $response = $this->postJson('/inquiry', [
            'sku_code' => 'PLN20',
            'customer_number' => '12000000001',
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'customer_number' => '12000000001',
                    'customer_name' => 'MAHAYANA GARBILEKA 01',
                    'tariff_power' => 'R1 /2200 VA',
                    'amount' => 2100000, // dari unit_price MLink 21000
                ],
            ]);

        $this->assertNotNull($response->json('data.id'));
    }

    public function test_inquiry_pln_token_fails_when_subscriber_not_found(): void
    {
        Sanctum::actingAs($this->user);

        $response = $this->postJson('/inquiry', [
            'sku_code' => 'PLN20',
            'customer_number' => '12000000000',
        ]);

        $response->assertStatus(422)
            ->assertJson([
                'success' => false,
            ]);

        $this->assertStringContainsString('Nomor tidak ditemukan', $response->json('message'));
    }

    public function test_inquiry_pln_token_fails_when_biller_connection_error(): void
    {
        Sanctum::actingAs($this->user);

        $response = $this->postJson('/inquiry', [
            'sku_code' => 'PLN20',
            'customer_number' => '12000000004',
        ]);

        $response->assertStatus(422)
            ->assertJson([
                'success' => false,
            ]);

        $this->assertStringContainsString('Gangguan Biller', $response->json('message'));
    }
}
