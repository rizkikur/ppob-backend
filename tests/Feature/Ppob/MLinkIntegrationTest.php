<?php

namespace Tests\Feature\Ppob;

use App\Domain\Admin\Models\Admin;
use App\Domain\Admin\Services\AdminProviderManagementService;
use App\Domain\Auth\Models\User;
use App\Domain\Auth\Models\UserTier;
use App\Domain\Ppob\Drivers\MLinkGatewayDriver;
use App\Domain\Ppob\Drivers\SandboxDriver;
use App\Domain\Ppob\Models\ProductSupplierRoute;
use App\Domain\Ppob\Models\SupplierApiLog;
use App\Domain\Ppob\Services\PpobService;
use App\Domain\Ppob\Services\ProviderErrorMappingService;
use App\Domain\Ppob\Services\SupplierRoutingService;
use App\Domain\Product\Models\Product;
use App\Domain\Product\Models\ProductCategory;
use App\Domain\Product\Models\Provider;
use App\Domain\Product\Models\ProviderErrorMapping;
use App\Domain\Product\Models\ProviderProduct;
use App\Domain\Shared\Exceptions\BusinessException;
use App\Domain\Transaction\Jobs\CheckTransactionStatusJob;
use App\Domain\Transaction\Jobs\ProcessTransactionJob;
use App\Domain\Transaction\Models\Transaction;
use App\Domain\Transaction\Services\TransactionService;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\MLinkDevSeeder;
use Database\Seeders\MLinkProviderSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class MLinkIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        MLinkGatewayDriver::enableSimulation(true);
    }

    public function test_dedicated_dev_catalog_is_idempotent_and_has_only_two_routed_products(): void
    {
        config([
            'ppob.sandbox.enabled' => false,
            'ppob.providers.mlink.api_url' => 'https://api.m-link.id:7771/json',
            'ppob.providers.mlink.password' => 'local-test-password',
            'ppob.providers.mlink.secret_key' => 'local-test-secret',
        ]);

        $this->seed(MLinkDevSeeder::class);
        $this->seed(MLinkDevSeeder::class);

        $provider = Provider::sole();
        $this->assertSame('M-Link Dev', $provider->name);
        $this->assertSame(['TSEL10K', 'TSEL5K'], Product::query()->orderBy('sku_code')->pluck('sku_code')->all());
        $this->assertSame(['TS10L3', 'TS5L3'], $provider->supplierRoutes()->orderBy('supplier_sku')->pluck('supplier_sku')->all());
    }

    public function test_dedicated_dev_catalog_rejects_non_dev_endpoint(): void
    {
        config([
            'ppob.sandbox.enabled' => false,
            'ppob.providers.mlink.api_url' => 'https://gateway.m-link.id/json',
        ]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('requires the dedicated HTTPS development endpoint');
        $this->seed(MLinkDevSeeder::class);
    }

    public function test_local_qa_catalog_routes_each_sku_to_its_own_supplier(): void
    {
        config([
            'ppob.sandbox.enabled' => false,
            'ppob.sandbox.local_routing_qa' => true,
            'ppob.providers.mlink.api_url' => MLinkGatewayDriver::DEV_ENDPOINT,
            'ppob.providers.mlink.password' => 'local-test-password',
            'ppob.providers.mlink.secret_key' => 'local-test-secret',
        ]);

        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(['fillbill_sandbox', 'mlink'], Provider::orderBy('code')->pluck('code')->all());
        $this->assertDatabaseCount('products', 10);

        $sandboxProduct = Product::where('sku_code', 'SBX-TSEL-PULSA')->firstOrFail();
        $mlinkProduct = Product::where('sku_code', 'TSEL5K')->firstOrFail();
        ProductSupplierRoute::create([
            'product_id' => $sandboxProduct->id,
            'provider_id' => $mlinkProduct->provider_id,
            'supplier_sku' => 'TS5L3',
            'priority' => 1,
            'is_active' => true,
        ]);

        $router = app(SupplierRoutingService::class);
        $sandboxRoute = $router->resolve($sandboxProduct);
        $mlinkRoute = $router->resolve($mlinkProduct);

        $this->assertSame(SandboxDriver::PROVIDER_CODE, $sandboxRoute->provider->code);
        $this->assertSame(SandboxDriver::QUEUE, $sandboxRoute->queueName);
        $this->assertSame('mlink', $mlinkRoute->provider->code);
        $this->assertSame('supplier_mlink', $mlinkRoute->queueName);
        $this->assertSame('TS5L3', $mlinkRoute->supplierSku);
    }

    public function test_local_qa_rejects_the_live_endpoint_even_if_the_supplier_overrides_it(): void
    {
        config([
            'ppob.sandbox.enabled' => false,
            'ppob.sandbox.local_routing_qa' => true,
            'ppob.providers.mlink.api_url' => MLinkGatewayDriver::DEV_ENDPOINT,
        ]);
        Http::preventStrayRequests();
        $provider = new Provider(['config' => ['base_url' => 'https://gateway.m-link.id/json']]);

        $this->expectException(BusinessException::class);

        app(MLinkGatewayDriver::class)->sendRequest('Balance', provider: $provider);
    }

    public function test_mlink_provider_and_all_rc_mappings_seeded_properly(): void
    {
        $this->seed(MLinkProviderSeeder::class);

        $provider = Provider::where('code', 'mlink')->first();
        $this->assertNotNull($provider);
        $this->assertSame('M-Link Gateway', $provider->name);
        $this->assertSame('MLinkGatewayDriver', $provider->driver);
        $this->assertSame('mlink', $provider->callback_slug);
        $this->assertSame('supplier_mlink', $provider->queue_name);
        $this->assertTrue($provider->supports_balance_api);
        $this->assertTrue($provider->is_active);

        // Pastikan seluruh 28 Response Code (RC) M-Link terdaftar di provider_error_mappings
        $expectedRcs = [
            '000', '030', '003', '005', '006', '007', '008', '009',
            '011', '012', '013', '014', '015', '018', '019', '021',
            '022', '023', '024', '025', '026', '027', '031', '033',
            '034', '035', '036', '037',
        ];

        $this->assertSame(28, ProviderErrorMapping::where('provider_id', $provider->id)->count());

        foreach ($expectedRcs as $rc) {
            $this->assertDatabaseHas('provider_error_mappings', [
                'provider_id' => $provider->id,
                'upstream_code' => $rc,
            ]);
        }
    }

    public function test_error_mapping_service_resolves_all_mlink_response_codes(): void
    {
        $this->seed(MLinkProviderSeeder::class);
        $provider = Provider::where('code', 'mlink')->firstOrFail();

        /** @var ProviderErrorMappingService $service */
        $service = app(ProviderErrorMappingService::class);

        // 1. Sukses
        $res000 = $service->resolve($provider, '000');
        $this->assertSame(ProviderErrorMappingService::CODE_SUCCESS, $res000['internal_code']);
        $this->assertFalse($res000['is_retryable']);

        // 2. Pending (Biller sedang proses)
        $res030 = $service->resolve($provider, '030');
        $this->assertSame(ProviderErrorMappingService::CODE_ERR_SUSPECT_PENDING, $res030['internal_code']);
        $this->assertTrue($res030['is_retryable']);

        // 3. Timeout
        $res003 = $service->resolve($provider, '003');
        $this->assertSame(ProviderErrorMappingService::CODE_ERR_TIMEOUT, $res003['internal_code']);
        $this->assertTrue($res003['is_retryable']);

        // 4. Nomor salah (007)
        $res007 = $service->resolve($provider, '007');
        $this->assertSame(ProviderErrorMappingService::CODE_ERR_DEST_INVALID, $res007['internal_code']);
        $this->assertFalse($res007['is_retryable']);

        // 5. Gangguan biller (006)
        $res006 = $service->resolve($provider, '006');
        $this->assertSame(ProviderErrorMappingService::CODE_ERR_PROVIDER_DOWN, $res006['internal_code']);
        $this->assertTrue($res006['is_retryable']);

        // 6. Stok kuota habis (015)
        $res015 = $service->resolve($provider, '015');
        $this->assertSame(ProviderErrorMappingService::CODE_ERR_OUT_OF_STOCK, $res015['internal_code']);
        $this->assertTrue($res015['is_retryable']);

        // 7. Saldo deposit supplier tidak cukup (018)
        $res018 = $service->resolve($provider, '018');
        $this->assertSame(ProviderErrorMappingService::CODE_ERR_INSUFFICIENT_BALANCE, $res018['internal_code']);
        $this->assertTrue($res018['is_retryable']);

        // 8. Limit harian tercapai (027)
        $res027 = $service->resolve($provider, '027');
        $this->assertSame(ProviderErrorMappingService::CODE_ERR_LIMIT_EXCEEDED, $res027['internal_code']);
        $this->assertFalse($res027['is_retryable']);
    }

    public function test_sync_upstream_products_fetches_and_persists_catalog_to_database(): void
    {
        $this->seed(MLinkProviderSeeder::class);
        $provider = Provider::where('code', 'mlink')->firstOrFail();

        $admin = Admin::create([
            'name' => 'Super Administrator',
            'email' => 'super_mlink@example.com',
            'password' => bcrypt('password123'),
            'role' => 'super_admin',
            'is_active' => true,
        ]);

        /** @var AdminProviderManagementService $adminService */
        $adminService = app(AdminProviderManagementService::class);

        $result = $adminService->syncUpstreamProducts($provider, $admin);

        $this->assertGreaterThan(0, $result['synced']);

        // Pastikan produk upstream tersimpan di database
        $this->assertDatabaseHas('provider_products', [
            'provider_id' => $provider->id,
            'supplier_sku' => 'TS10L3',
            'category_name' => 'Telkomsel',
            'cost_cents' => 1010000,
            'status' => 'active',
        ]);

        $this->assertDatabaseHas('provider_products', [
            'provider_id' => $provider->id,
            'supplier_sku' => 'DNA10',
            'category_name' => 'DANA',
            'status' => 'active',
        ]);

        $this->assertDatabaseHas('provider_products', [
            'provider_id' => $provider->id,
            'supplier_sku' => 'PLN20',
            'category_name' => 'PLN',
            'status' => 'active',
        ]);

        $p = ProviderProduct::where('provider_id', $provider->id)->where('supplier_sku', 'TS10L3')->first();
        $this->assertNotNull($p->last_synced_at);
    }

    public function test_check_provider_balance_via_admin_service(): void
    {
        $this->seed(MLinkProviderSeeder::class);
        $provider = Provider::where('code', 'mlink')->firstOrFail();

        /** @var AdminProviderManagementService $adminService */
        $adminService = app(AdminProviderManagementService::class);

        $balanceRes = $adminService->checkProviderBalance($provider);

        $this->assertTrue($balanceRes['success']);
        $this->assertSame(50000100, $balanceRes['balance_cents']);
        $this->assertStringContainsString('500.001', $balanceRes['balance_formatted']);
    }

    public function test_ppob_service_resolves_mlink_driver(): void
    {
        $this->seed(MLinkProviderSeeder::class);

        /** @var PpobService $ppobService */
        $ppobService = app(PpobService::class);

        $driver = $ppobService->resolveDriverByCode('mlink');
        $this->assertInstanceOf(MLinkGatewayDriver::class, $driver);

        $driver2 = $ppobService->resolveDriverByCode('mlink_gateway');
        $this->assertInstanceOf(MLinkGatewayDriver::class, $driver2);
    }

    public function test_webhook_callback_updates_pending_transaction_to_success(): void
    {
        MLinkGatewayDriver::enableSimulation(false);
        $this->seed(MLinkProviderSeeder::class);
        $provider = Provider::where('code', 'mlink')->firstOrFail();

        $tier = UserTier::firstOrCreate(
            ['name' => 'end_user'],
            ['label' => 'End User']
        );

        $category = ProductCategory::firstOrCreate(
            ['code' => 'pulsa'],
            ['name' => 'Pulsa']
        );

        $product = Product::firstOrCreate(
            ['sku_code' => 'TS10L3'],
            [
                'name' => 'Telkomsel 10K',
                'category_id' => $category->id,
                'provider_id' => $provider->id,
                'base_price_cents' => 1010000,
                'product_type' => 'prepaid',
                'is_active' => true,
            ]
        );

        $user = User::create([
            'user_tier_id' => $tier->id,
            'name' => 'Test MLink User',
            'phone' => '081380312000',
            'email' => 'mlink_user@example.com',
            'role' => 'user',
            'is_active' => true,
            'is_verified' => true,
        ]);

        // Buat transaksi yang sedang processing/pending
        $tx = Transaction::create([
            'idempotency_key' => 'TRX-MLINK-CALLBACK-001',
            'user_id' => $user->id,
            'product_id' => $product->id,
            'customer_number' => '081380312000',
            'amount_cents' => 1050000,
            'sell_price_cents' => 1050000,
            'status' => Transaction::STATUS_PENDING,
            'supplier_id' => $provider->id,
        ]);

        Queue::fake([CheckTransactionStatusJob::class]);
        Http::fakeSequence()
            ->pushFailedConnection()
            ->push(['body' => ['status' => 'FAILED', 'rc' => '011']])
            ->push(['body' => ['status' => 'SUCCESS', 'rc' => '000', 'serial_no' => '0041000180894618']]);
        $job = new ProcessTransactionJob($tx);
        $job->handle(app(PpobService::class), app(TransactionService::class));
        $job->handle(app(PpobService::class), app(TransactionService::class));
        $job->failed(new \RuntimeException('Worker stopped after submission'));
        $this->assertSame(1, SupplierApiLog::where('transaction_id', $tx->id)->where('direction', 'OUTBOUND')->count());
        Queue::assertPushed(CheckTransactionStatusJob::class);
        $this->assertSame(Transaction::STATUS_PROCESSING, $tx->fresh()->status);
        $this->assertSame((string) $tx->id, $tx->fresh()->provider_ref);
        $this->assertDatabaseMissing('wallet_mutations', ['reference_type' => 'refund', 'reference_id' => $tx->id]);
        (new CheckTransactionStatusJob($tx))->handle(app(PpobService::class), app(TransactionService::class));
        Http::assertSentCount(2);
        Http::assertSent(fn ($request) => $request['header']['action'] === 'CekStatus'
            && ((array) $request['body'])['order_req_id'] === (string) $tx->id);
        $this->assertSame(Transaction::STATUS_PROCESSING, $tx->fresh()->status);
        $this->assertDatabaseMissing('wallet_mutations', ['reference_type' => 'refund', 'reference_id' => $tx->id]);

        $callbackPayload = [
            'header' => [
                'req_id' => (string) $tx->id,
                'ref_id' => 'REF-FINAL-12345',
            ],
            'body' => [
                'product_id' => 'TS10L3',
                'cust_id' => '081380312000',
                'status' => 'SUCCESS',
                'rc' => '000',
                'description' => 'Transaction Success',
                'serial_no' => 'UNVERIFIED-CALLBACK-SN',
                'message' => 'TRX SUKSES via Webhook',
            ],
        ];

        $this->postJson('/api/callback/mlink', ['header' => ['ref_id' => 'REF-FINAL-12345']])->assertUnprocessable();
        $this->assertSame(Transaction::STATUS_PROCESSING, $tx->fresh()->status);

        $otherSupplier = Provider::create([
            'name' => 'Other supplier',
            'code' => 'other-supplier',
            'driver' => 'TelkomselDriver',
            'is_active' => true,
        ]);
        $tx->update(['supplier_id' => $otherSupplier->id]);
        $this->postJson('/api/callback/mlink', $callbackPayload)->assertOk();
        $this->assertSame(Transaction::STATUS_PROCESSING, $tx->fresh()->status);
        Queue::assertPushed(CheckTransactionStatusJob::class, 1);
        $tx->update(['supplier_id' => $provider->id]);

        $response = $this->postJson('/api/callback/mlink', $callbackPayload);

        $response->assertStatus(200);
        $response->assertJsonPath('success', true);
        $this->assertSame(Transaction::STATUS_PROCESSING, $tx->fresh()->status);
        $this->postJson('/api/callback/mlink', $callbackPayload)->assertOk();
        Queue::assertPushed(CheckTransactionStatusJob::class, 2);
        Queue::assertPushed(CheckTransactionStatusJob::class, fn ($job) => $job->lookupRef === (string) $tx->id);
        (new CheckTransactionStatusJob($tx, (string) $tx->id))->handle(app(PpobService::class), app(TransactionService::class));

        // Verifikasi transaksi terupdate jadi SUCCESS dan SN tercatat
        $freshTx = $tx->fresh();
        $this->assertSame(Transaction::STATUS_SUCCESS, $freshTx->status);
        $this->assertSame('0041000180894618', $freshTx->provider_response['serial_number']);
        $this->assertDatabaseHas('supplier_api_logs', [
            'transaction_id' => $tx->id,
            'provider_slug' => $provider->code,
            'direction' => 'INCOMING_CALLBACK',
            'http_status' => 200,
        ]);
    }
}
