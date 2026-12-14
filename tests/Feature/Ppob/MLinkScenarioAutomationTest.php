<?php

namespace Tests\Feature\Ppob;

use App\Domain\Auth\Models\User;
use App\Domain\Auth\Models\UserTier;
use App\Domain\Ppob\Drivers\MLinkGatewayDriver;
use App\Domain\Product\Models\Product;
use App\Domain\Product\Models\ProductCategory;
use App\Domain\Product\Models\Provider;
use App\Domain\Shared\Exceptions\BusinessException;
use App\Domain\Shared\ValueObjects\Money;
use App\Domain\Transaction\Models\Transaction;
use Database\Seeders\MLinkProviderSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MLinkScenarioAutomationTest extends TestCase
{
    use RefreshDatabase;

    private MLinkGatewayDriver $driver;

    private Provider $provider;

    private User $user;

    private ProductCategory $pulsaCategory;

    private ProductCategory $plnCategory;

    private ProductCategory $ewalletCategory;

    protected function setUp(): void
    {
        parent::setUp();

        MLinkGatewayDriver::enableSimulation(true);
        $this->seed(MLinkProviderSeeder::class);
        $this->provider = Provider::where('code', 'mlink')->firstOrFail();
        $this->driver = new MLinkGatewayDriver;

        $tier = UserTier::firstOrCreate(['name' => 'end_user'], ['label' => 'End User']);
        $this->user = User::create([
            'user_tier_id' => $tier->id,
            'name' => 'QA Automation Tester',
            'phone' => '081299998888',
            'email' => 'qa_mlink@example.com',
            'role' => 'user',
            'is_active' => true,
            'is_verified' => true,
        ]);

        $this->pulsaCategory = ProductCategory::firstOrCreate(['code' => 'pulsa'], ['name' => 'Pulsa']);
        $this->plnCategory = ProductCategory::firstOrCreate(['code' => 'pln'], ['name' => 'PLN']);
        $this->ewalletCategory = ProductCategory::firstOrCreate(['code' => 'ewallet'], ['name' => 'E-Wallet']);
    }

    /**
     * Skenario QA A: Pulsa GSM Topup (TS10L3 & TS5L3)
     */
    public function test_pulsa_all_qa_numbers_automation(): void
    {
        // 1. Sukses langsung (081380312000 - TS10L3)
        $resSukses = $this->driver->pay('081380312000', 'TS10L3', Money::fromRupiah(10100), 'TRX-PULSA-001');
        $this->assertSame('success', $resSukses['status']);
        $this->assertSame('000', $resSukses['rc']);
        $this->assertStringStartsWith('0041', $resSukses['raw']['serial_number']);

        // 2. Gagal - Nomor salah (081380312001 - TS10L3)
        $resSalah = $this->driver->pay('081380312001', 'TS10L3', Money::fromRupiah(10100), 'TRX-PULSA-002');
        $this->assertSame('failed', $resSalah['status']);
        $this->assertSame('007', $resSalah['rc']);
        $this->assertStringContainsString('Nomor salah', $resSalah['message']);

        // 3. Gagal - Gangguan Biller (081380312002 - TS10L3)
        $resDown = $this->driver->pay('081380312002', 'TS10L3', Money::fromRupiah(10100), 'TRX-PULSA-003');
        $this->assertSame('failed', $resDown['status']);
        $this->assertSame('006', $resDown['rc']);
        $this->assertStringContainsString('Gangguan Biller', $resDown['message']);

        // 4. Pending Upstream (081380312003 - TS10L3)
        $resPending = $this->driver->pay('081380312003', 'TS10L3', Money::fromRupiah(10100), 'TRX-PULSA-004');
        $this->assertSame('pending', $resPending['status']);
        $this->assertSame('030', $resPending['rc']);

        // 5. Pending -> Sukses via Webhook (081380312000 - TS5L3)
        $product5k = Product::firstOrCreate(
            ['sku_code' => 'TS5L3'],
            [
                'name' => 'Telkomsel 5K',
                'category_id' => $this->pulsaCategory->id,
                'provider_id' => $this->provider->id,
                'base_price_cents' => 520000,
                'product_type' => 'prepaid',
                'is_active' => true,
            ]
        );

        $tx5k = Transaction::create([
            'idempotency_key' => 'TRX-PULSA-CALLBACK-SUCCESS',
            'user_id' => $this->user->id,
            'product_id' => $product5k->id,
            'customer_number' => '081380312000',
            'amount_cents' => 550000,
            'sell_price_cents' => 550000,
            'status' => Transaction::STATUS_PROCESSING,
            'provider_ref' => 'REF-WAIT-001',
            'supplier_id' => $this->provider->id,
        ]);

        $payloadSuccess = [
            'header' => ['req_id' => 'TRX-PULSA-CALLBACK-SUCCESS', 'ref_id' => 'REF-FINAL-001'],
            'body' => [
                'product_id' => 'TS5L3',
                'cust_id' => '081380312000',
                'status' => 'SUCCESS',
                'rc' => '000',
                'serial_no' => 'SN-TS5L3-998877',
                'message' => 'TRX SUKSES VIA CALLBACK',
            ],
        ];

        MLinkGatewayDriver::setMockCheckStatus(['status' => 'success', 'raw' => ['serial_number' => 'SN-TS5L3-998877']]);
        $respHook = $this->postJson('/api/callback/mlink', $payloadSuccess);
        $respHook->assertStatus(200);
        $this->assertSame(Transaction::STATUS_SUCCESS, $tx5k->fresh()->status);
        $this->assertSame('SN-TS5L3-998877', $tx5k->fresh()->provider_response['serial_number']);

        // 6. Pending -> Gagal via Webhook (081380312001 - TS5L3)
        $tx5kFail = Transaction::create([
            'idempotency_key' => 'TRX-PULSA-CALLBACK-FAIL',
            'user_id' => $this->user->id,
            'product_id' => $product5k->id,
            'customer_number' => '081380312001',
            'amount_cents' => 550000,
            'sell_price_cents' => 550000,
            'status' => Transaction::STATUS_PROCESSING,
            'provider_ref' => 'REF-WAIT-002',
            'supplier_id' => $this->provider->id,
        ]);

        $payloadFail = [
            'header' => ['req_id' => 'TRX-PULSA-CALLBACK-FAIL', 'ref_id' => 'REF-FINAL-002'],
            'body' => [
                'product_id' => 'TS5L3',
                'cust_id' => '081380312001',
                'status' => 'FAILED',
                'rc' => '007',
                'serial_no' => '',
                'message' => 'Gagal - Nomor salah',
            ],
        ];

        MLinkGatewayDriver::setMockCheckStatus(['status' => 'failed', 'rc' => '007', 'message' => 'Gagal - Nomor salah']);
        try {
            $respHookFail = $this->postJson('/api/callback/mlink', $payloadFail);
        } finally {
            MLinkGatewayDriver::setMockCheckStatus(null);
        }
        $respHookFail->assertStatus(200);
        $this->assertSame(Transaction::STATUS_FAILED, $tx5kFail->fresh()->status);
    }

    /**
     * Skenario QA B: PLN Token Prabayar (PLN20)
     */
    public function test_pln_token_all_qa_numbers_automation(): void
    {
        // 1. Query & Topup Sukses (12000000001)
        $inq1 = $this->driver->inquiry('12000000001', 'PLN20');
        $this->assertSame('MAHAYANA GARBILEKA 01', $inq1['customer_name']);

        $pay1 = $this->driver->pay('12000000001', 'PLN20', Money::fromRupiah(21000), 'TRX-PLN-001');
        $this->assertSame('success', $pay1['status']);
        $this->assertSame('000', $pay1['rc']);
        $this->assertSame('3797-4760-0161-1083-4669', $pay1['raw']['serial_number']);
        $this->assertSame('13,4', $pay1['raw']['data']['kwh']);

        // 2. Query Sukses & Topup Pending (12000000002)
        $pay2 = $this->driver->pay('12000000002', 'PLN20', Money::fromRupiah(21000), 'TRX-PLN-002');
        $this->assertSame('pending', $pay2['status']);
        $this->assertSame('030', $pay2['rc']);

        // 3. Query Sukses & Topup Gagal (12000000005)
        $pay5 = $this->driver->pay('12000000005', 'PLN20', Money::fromRupiah(21000), 'TRX-PLN-005');
        $this->assertSame('failed', $pay5['status']);
        $this->assertSame('006', $pay5['rc']);

        // 4. Query Gagal - Nomor Tidak Ditemukan (12000000000)
        try {
            $this->driver->inquiry('12000000000', 'PLN20');
            $this->fail('Harusnya melempar BusinessException untuk nomor tidak ditemukan');
        } catch (BusinessException $e) {
            $this->assertStringContainsString('Nomor tidak ditemukan', $e->getMessage());
        }

        // 5. Query Gagal - Timeout (12000000003)
        try {
            $this->driver->inquiry('12000000003', 'PLN20');
            $this->fail('Harusnya melempar BusinessException untuk timeout');
        } catch (BusinessException $e) {
            $this->assertStringContainsString('Timeout', $e->getMessage());
        }

        // 6. Query Gagal - Gangguan Biller (12000000004)
        try {
            $this->driver->inquiry('12000000004', 'PLN20');
            $this->fail('Harusnya melempar BusinessException untuk gangguan biller');
        } catch (BusinessException $e) {
            $this->assertStringContainsString('Gangguan Biller', $e->getMessage());
        }
    }

    /**
     * Skenario QA C: E-Wallet (DNAP)
     */
    public function test_ewallet_all_qa_numbers_automation(): void
    {
        // 1. Inquiry & Pay Sukses Rp 20.000 (081380312000)
        $inq = $this->driver->inquiry('081380312000', 'DNAP');
        $this->assertSame('GOPAY NAMA AKUN 000', $inq['customer_name']);

        $pay = $this->driver->pay('081380312000', 'DNAP', Money::fromRupiah(20000), 'TRX-EW-001');
        $this->assertSame('success', $pay['status']);
        $this->assertSame('000', $pay['rc']);
        $this->assertStringContainsString('210531GM11365635', $pay['raw']['serial_number']);

        // 2. Pay Gagal Rp 20.000 (081380312001)
        $payFail = $this->driver->pay('081380312001', 'DNAP', Money::fromRupiah(20000), 'TRX-EW-002');
        $this->assertSame('failed', $payFail['status']);
        $this->assertSame('007', $payFail['rc']);

        // 3. Pay Pending Rp 5.000 (081380312003)
        $payPend = $this->driver->pay('081380312003', 'DNAP', Money::fromRupiah(5000), 'TRX-EW-003');
        $this->assertSame('pending', $payPend['status']);
        $this->assertSame('030', $payPend['rc']);
    }

    /**
     * Skenario QA D: Cek Saldo & Katalog Pricelist
     */
    public function test_balance_and_catalog_sync_automation(): void
    {
        $bal = $this->driver->checkBalance($this->provider);
        $this->assertTrue($bal['success']);
        $this->assertSame(50000100, $bal['balance_cents']); // Rp 500.001

        $products = $this->driver->getPricelist($this->provider);
        $this->assertNotEmpty($products);

        $skuList = array_column($products, 'supplier_sku');
        $this->assertContains('DNA10', $skuList);
        $this->assertContains('TS10L3', $skuList);
        $this->assertContains('PLN20', $skuList);
    }

    /**
     * Skenario QA E: Eksekusi Command Artisan ppob:test-mlink
     */
    public function test_artisan_command_ppob_test_mlink_executes_successfully(): void
    {
        $this->artisan('ppob:test-mlink')
            ->assertExitCode(0);

        $this->artisan('ppob:test-mlink', ['--scenario' => 'pulsa'])
            ->assertExitCode(0);

        $this->artisan('ppob:test-mlink', ['--scenario' => 'pln'])
            ->assertExitCode(0);

        $this->artisan('ppob:test-mlink', ['--scenario' => 'ewallet'])
            ->assertExitCode(0);
    }
}
