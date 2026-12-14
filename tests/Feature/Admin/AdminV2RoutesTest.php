<?php

namespace Tests\Feature\Admin;

use App\Domain\Admin\Enums\AdminRole;
use App\Domain\Admin\Models\Admin;
use App\Domain\Auth\Models\User;
use App\Domain\Auth\Models\UserTier;
use App\Domain\Ppob\Drivers\MLinkGatewayDriver;
use App\Domain\Ppob\Models\ProductSupplierRoute;
use App\Domain\Ppob\Services\CircuitBreakerService;
use App\Domain\Product\Models\Product;
use App\Domain\Product\Models\ProductCategory;
use App\Domain\Product\Models\Provider;
use App\Domain\Shared\ValueObjects\Money;
use App\Domain\Transaction\Models\Transaction;
use App\Domain\Wallet\Models\TopupRequest;
use App\Domain\Wallet\Models\Wallet;
use App\Domain\Wallet\Models\WalletMutation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Mockery\MockInterface;
use Tests\TestCase;

class AdminV2RoutesTest extends TestCase
{
    use RefreshDatabase;

    public function test_mlink_connection_failure_reaches_vendor_preview_and_import(): void
    {
        $provider = Provider::create([
            'name' => 'M-Link Dev',
            'code' => 'mlink',
            'driver' => 'MLinkGatewayDriver',
            'config' => ['api_url' => MLinkGatewayDriver::DEV_ENDPOINT],
        ]);
        Http::fake([MLinkGatewayDriver::DEV_ENDPOINT => Http::failedConnection()]);
        MLinkGatewayDriver::enableSimulation(false);
        $this->actingAs($this->createSuperAdmin(), 'admin')->withSession(['admin_2fa_verified' => true]);

        foreach (['admin.providers', 'admin.v2.providers'] as $prefix) {
            $this->getJson(route($prefix.'.products.preview', $provider))
                ->assertStatus(503)
                ->assertJsonPath('error_code', 'PROVIDER_UNAVAILABLE')
                ->assertJsonMissingPath('data.products');

            $this->postJson(route($prefix.'.products.import_selected', $provider), ['selected_skus' => ['tsel5k']])
                ->assertStatus(503)
                ->assertJsonPath('error_code', 'PROVIDER_UNAVAILABLE');
        }

        $this->post(route('admin.v2.providers.products.import_selected', $provider), ['selected_skus' => ['tsel5k']])
            ->assertRedirect(route('admin.v2.providers.show', ['provider' => $provider, 'tab' => 'products']))
            ->assertSessionHasErrors('catalog');

        $this->assertDatabaseMissing('provider_products', ['provider_id' => $provider->id]);
    }

    public function test_mlink_preview_distinguishes_empty_catalog_from_gateway_rejection(): void
    {
        $provider = Provider::create([
            'name' => 'M-Link Dev',
            'code' => 'mlink',
            'driver' => 'MLinkGatewayDriver',
            'config' => ['api_url' => MLinkGatewayDriver::DEV_ENDPOINT],
        ]);
        $category = ProductCategory::create(['name' => 'Pulsa', 'code' => 'PULSA']);
        $product = Product::create([
            'name' => 'Pulsa 5K', 'sku_code' => 'TSEL5K', 'product_type' => Product::TYPE_PREPAID,
            'category_id' => $category->id, 'provider_id' => $provider->id,
            'base_price_cents' => Money::fromCents(500000),
        ]);
        ProductSupplierRoute::create(['provider_id' => $provider->id, 'product_id' => $product->id]);
        Http::fakeSequence(MLinkGatewayDriver::DEV_ENDPOINT)
            ->push(['body' => ['rc' => '000', 'status' => 'SUCCESS', 'data' => ['product' => []]]])
            ->push(['body' => ['rc' => '000', 'status' => 'SUCCESS', 'data' => ['product' => []]]])
            ->push(['body' => ['rc' => '009', 'status' => 'FAILED', 'message' => 'Gateway detail']]);
        MLinkGatewayDriver::enableSimulation(false);
        $this->actingAs($this->createSuperAdmin(), 'admin')->withSession(['admin_2fa_verified' => true]);

        $this->getJson(route('admin.v2.providers.products.preview', $provider))
            ->assertOk()
            ->assertJsonPath('data.summary.total_upstream', 0);
        $this->postJson(route('admin.v2.providers.products.import_selected', $provider), ['selected_skus' => ['tsel5k']])
            ->assertOk()
            ->assertJsonPath('imported', 0);
        $this->getJson(route('admin.v2.providers.products.preview', $provider))
            ->assertStatus(502)
            ->assertJsonPath('error_code', 'PROVIDER_ERROR')
            ->assertDontSee('Gateway detail');
        $this->assertDatabaseMissing('provider_products', ['provider_id' => $provider->id]);
    }

    public function test_v2_supplier_creation_stays_in_v2_and_starts_inactive(): void
    {
        $this->actingAs($this->createSuperAdmin(), 'admin')->withSession(['admin_2fa_verified' => true]);
        $this->get(route('admin.v2.providers.create'))->assertOk()->assertSee('Tambah Supplier');
        $response = $this->post(route('admin.v2.providers.store'), [
            'name' => 'Supplier QA', 'code' => 'supplier_qa', 'driver' => 'MLinkGatewayDriver',
            'max_workers' => 1, 'rate_limit_per_minute' => 60, 'timeout_seconds' => 30, 'priority' => 1,
        ]);
        $response->assertSessionHasNoErrors()->assertRedirect();
        $provider = Provider::where('code', 'supplier_qa')->firstOrFail();
        $this->assertFalse($provider->is_active);
        $response->assertRedirect(route('admin.v2.providers.show', $provider));
        $this->get(route('admin.v2.providers.show', $provider))->assertOk()->assertSee('Webhook Callback');
    }

    public function test_v2_supplier_whitelist_is_enforced_on_both_callback_routes(): void
    {
        $provider = Provider::create(['name' => 'Supplier Secure', 'code' => 'secure_qa', 'driver' => 'MLinkGatewayDriver', 'is_active' => true, 'config' => []]);
        $this->actingAs($this->createSuperAdmin(), 'admin')->withSession(['admin_2fa_verified' => true])
            ->put(route('admin.v2.providers.security', $provider), ['allowed_ips' => '192.0.2.10'])
            ->assertRedirect(route('admin.v2.providers.show', ['provider' => $provider, 'tab' => 'security']));
        $this->assertSame(['192.0.2.10'], $provider->fresh()->config['callback_allowed_ips']);
        $this->postJson('/api/callback/secure_qa')->assertForbidden()->assertSee('WEBHOOK_IP_DENIED');
        $this->postJson('/ppob/callback', ['source' => 'secure_qa'])->assertForbidden()->assertSee('WEBHOOK_IP_DENIED');
    }

    public function test_v2_supplier_security_rejects_invalid_ips_and_keeps_saved_config(): void
    {
        $provider = Provider::create([
            'name' => 'Supplier Secure', 'code' => 'invalid_ip_qa', 'driver' => 'MLinkGatewayDriver',
            'config' => ['callback_allowed_ips' => ['192.0.2.10']],
        ]);

        $this->actingAs($this->createSuperAdmin(), 'admin')->withSession(['admin_2fa_verified' => true])
            ->putJson(route('admin.v2.providers.security', $provider), ['allowed_ips' => 'invalid-ip'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('allowed_ips');

        $this->assertSame(['192.0.2.10'], $provider->fresh()->config['callback_allowed_ips']);
    }

    public function test_v2_supplier_force_open_and_unavailable_balance_are_truthful(): void
    {
        $provider = Provider::create(['name' => 'Supplier Unavailable', 'code' => 'unavailable_qa', 'driver' => 'UnknownDriver', 'is_active' => false, 'supports_balance_api' => false]);
        $this->actingAs($this->createSuperAdmin(), 'admin')->withSession(['admin_2fa_verified' => true]);
        $this->postJson(route('admin.v2.providers.check_balance', $provider))->assertOk()->assertJsonPath('success', false)->assertJsonMissingPath('balance_cents');
        $this->post(route('admin.v2.providers.circuit_breaker.open', $provider), ['reason' => 'Maintenance supplier'])->assertRedirect();
        $this->assertSame('OPEN', app(CircuitBreakerService::class)->getState($provider->code));
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'provider.circuit_force_open', 'target_id' => $provider->id]);
    }

    public function test_v2_reconciliation_can_check_and_display_a_supplier_balance(): void
    {
        $provider = Provider::create([
            'name' => 'Supplier Saldo QA', 'code' => 'balance_qa', 'driver' => 'MLinkGatewayDriver',
            'is_active' => true, 'supports_balance_api' => true, 'balance_alert_threshold_cents' => 2000000,
        ]);
        $this->mock(MLinkGatewayDriver::class, function (MockInterface $driver): void {
            $driver->shouldReceive('supportsLiveBalance')->once()->andReturnTrue();
            $driver->shouldReceive('checkBalance')->once()->andReturn(['success' => true, 'balance_cents' => 1234500]);
        });
        $this->actingAs($this->createSuperAdmin(), 'admin')->withSession(['admin_2fa_verified' => true]);

        $this->get(route('admin.v2.finance.reconciliation.index'))
            ->assertOk()
            ->assertSee(route('admin.v2.finance.reconciliation.balances'), false);

        $this->post(route('admin.v2.finance.reconciliation.balances.check', $provider))
            ->assertRedirect(route('admin.v2.finance.reconciliation.balances'))
            ->assertSessionHas('success');

        $this->get(route('admin.v2.finance.reconciliation.balances'))
            ->assertOk()
            ->assertSee('Supplier Saldo QA')
            ->assertSee('Rp. 12.345')
            ->assertSee('Di bawah ambang');
    }

    public function test_v2_reconciliation_clears_previous_balance_when_supplier_check_fails(): void
    {
        $provider = Provider::create([
            'name' => 'Supplier Tidak Tersedia', 'code' => 'balance_unavailable', 'driver' => 'UnknownDriver',
            'is_active' => true, 'supports_balance_api' => true,
        ]);
        cache()->put('provider:v2:'.$provider->id.':balance', [
            'success' => true,
            'balance_cents' => 1234500,
            'checked_at' => now()->toIso8601String(),
        ]);
        $this->actingAs($this->createSuperAdmin(), 'admin')->withSession(['admin_2fa_verified' => true]);

        $this->post(route('admin.v2.finance.reconciliation.balances.check', $provider))
            ->assertRedirect(route('admin.v2.finance.reconciliation.balances'))
            ->assertSessionHas('error');

        $this->get(route('admin.v2.finance.reconciliation.balances'))
            ->assertOk()
            ->assertSee('Belum tersedia')
            ->assertDontSee('Rp. 12.345');
    }

    private function createSuperAdmin(): Admin
    {
        return Admin::create([
            'name' => 'Super Admin V2',
            'email' => 'super.v2@ppob.test',
            'password' => Hash::make('password'),
            'role' => AdminRole::SUPER_ADMIN,
            'is_active' => true,
        ]);
    }

    public function test_v2_dashboard_renders_stitch_layout_with_real_data(): void
    {
        $admin = $this->createSuperAdmin();

        $response = $this->actingAs($admin, 'admin')
            ->withSession(['admin_2fa_verified' => true])
            ->get(route('admin.v2.dashboard'));

        $response->assertOk()
            ->assertSee('Ringkasan Operasional')
            ->assertSee('Runtime Health')
            ->assertSee('Volume Transaksi 7 Hari Terakhir')
            ->assertSee('Layanan Teratas')
            ->assertSee('Transaksi Terbaru');
    }

    public function test_v2_runtime_health_reports_queue_counts_and_separates_configured_workers(): void
    {
        config(['queue.default' => 'database']);
        $url = route('admin.v2.dashboard.runtime_health');
        $this->get($url)->assertRedirect(route('admin.login'));

        Provider::create([
            'name' => 'M-Link Dev', 'code' => 'mlink', 'driver' => 'MLinkGatewayDriver',
            'queue_name' => 'supplier_mlink', 'max_workers' => 5, 'is_active' => true,
        ]);
        Provider::create([
            'name' => 'Development', 'code' => 'fillbill_sandbox', 'driver' => 'SandboxDriver',
            'queue_name' => 'supplier_sandbox', 'max_workers' => 7, 'is_active' => false,
        ]);
        DB::table('jobs')->insert([
            'queue' => 'supplier_mlink', 'payload' => '{}', 'attempts' => 0,
            'available_at' => now()->subMinute()->timestamp, 'created_at' => now()->subMinute()->timestamp,
        ]);
        DB::table('failed_jobs')->insert([
            'uuid' => fake()->uuid(), 'connection' => 'database', 'queue' => 'supplier_mlink',
            'payload' => '{}', 'exception' => 'Test', 'failed_at' => now()->subHour(),
        ]);

        $response = $this->actingAs($this->createSuperAdmin(), 'admin')
            ->withSession(['admin_2fa_verified' => true])
            ->get($url);

        $response->assertOk()
            ->assertSee('Worker yang melayani supplier')
            ->assertSee('Max Workers')
            ->assertSee('supplier_mlink');
        $health = $response->viewData('health');
        $this->assertNull($health['workerCount']);
        $this->assertNull($health['supplierWorkerCount']);
        $this->assertSame(5, $health['configuredMaxWorkers']);
        $this->assertEquals(1, $health['suppliers']->firstWhere('queue', 'supplier_mlink')['pending']);
        $this->assertEquals(1, $health['suppliers']->firstWhere('queue', 'supplier_mlink')['failed']);
    }

    public function test_v2_promo_placeholder_renders_coming_soon(): void
    {
        $admin = $this->createSuperAdmin();

        $response = $this->actingAs($admin, 'admin')
            ->withSession(['admin_2fa_verified' => true])
            ->get(route('admin.v2.promo.index'));

        $response->assertOk()
            ->assertSee('Promo & Cashback');
    }

    public function test_queue_audit_records_backlog_and_outbox_once_until_recovery(): void
    {
        config(['queue.default' => 'database']);
        Provider::create([
            'name' => 'M-Link Dev', 'code' => 'mlink', 'driver' => 'MLinkGatewayDriver',
            'queue_name' => 'supplier_mlink', 'max_workers' => 5, 'is_active' => true,
        ]);

        DB::table('jobs')->insert([
            ['queue' => 'supplier_mlink', 'payload' => '{}', 'attempts' => 0,
                'available_at' => now()->subMinute()->timestamp, 'created_at' => now()->subMinute()->timestamp, 'reserved_at' => null],
            ['queue' => 'supplier_mlink', 'payload' => '{}', 'attempts' => 1,
                'available_at' => now()->timestamp, 'created_at' => now()->timestamp, 'reserved_at' => now()->timestamp],
        ]);
        DB::table('transaction_dispatch_outbox')->insert([
            'transaction_id' => 123, 'queue' => 'supplier_mlink',
            'created_at' => now()->subMinutes(2), 'available_at' => now(),
        ]);
        DB::table('transaction_dispatch_outbox')->insert([
            'transaction_id' => 124, 'queue' => 'supplier_mlink',
            'created_at' => now()->subMinutes(2), 'available_at' => now()->addMinutes(5),
            'published_at' => now()->subMinutes(2), 'publish_count' => 1,
        ]);

        $this->artisan('ppob:queue:audit')->assertSuccessful();
        $this->artisan('ppob:queue:audit')->assertSuccessful();
        $this->assertDatabaseCount('queue_health_incidents', 2);
        $this->assertDatabaseHas('queue_health_incidents', [
            'kind' => 'backlog', 'queue' => 'supplier_mlink', 'pending' => 1, 'reserved' => 1, 'resolved_at' => null,
        ]);
        $this->assertDatabaseHas('queue_health_incidents', [
            'kind' => 'outbox', 'queue' => 'supplier_mlink', 'outbox' => 1, 'resolved_at' => null,
        ]);
        $this->assertDatabaseMissing('queue_health_incidents', ['kind' => 'saturated']);

        $this->actingAs($this->createSuperAdmin(), 'admin')->withSession(['admin_2fa_verified' => true]);
        $this->get(route('admin.v2.dashboard.runtime_health'))->assertOk()
            ->assertSee('Riwayat kondisi antrean')
            ->assertSee('1 menunggu')
            ->assertSee('1 direservasi')
            ->assertSee('Outbox tertahan');

        DB::table('jobs')->delete();
        DB::table('transaction_dispatch_outbox')->delete();
        $this->travel(1)->minute();
        $this->artisan('ppob:queue:audit')->assertSuccessful();
        $this->assertSame(2, DB::table('queue_health_incidents')->whereNotNull('resolved_at')->count());
        $this->assertDatabaseMissing('queue_health_incidents', ['resolved_at' => null]);
    }

    public function test_v2_transactions_and_products_render_and_support_ajax_partials(): void
    {
        $admin = $this->createSuperAdmin();

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_2fa_verified' => true])
            ->get(route('admin.v2.transactions.index'))
            ->assertOk()
            ->assertSee('Manajemen Transaksi')
            ->assertSee('ID Transaksi')
            ->assertSee('Total Omzet')
            ->assertSee('Terapkan Filter');

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_2fa_verified' => true])
            ->get(route('admin.v2.transactions.index'), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertDontSee('admin-v2-nav');

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_2fa_verified' => true])
            ->get(route('admin.v2.products.index'))
            ->assertOk()
            ->assertSee('Katalog Produk &amp; Harga', false)
            ->assertSee('Total SKU Aktif');

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_2fa_verified' => true])
            ->get(route('admin.v2.products.index'), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertDontSee('admin-v2-nav');
    }

    public function test_v2_users_finance_providers_monitoring_audit_and_profile_render(): void
    {
        $admin = $this->createSuperAdmin();

        $routes = [
            'admin.v2.users.index' => 'Pengguna &amp; Agen',
            'admin.v2.finance.topups.index' => 'Approval Top Up',
            'admin.v2.finance.ledger.index' => 'Ledger &amp; Mutasi',
            'admin.v2.finance.reconciliation.index' => 'Rekonsiliasi Provider',
            'admin.v2.providers.index' => 'Manajemen Supplier',
            'admin.v2.traffic.index' => 'Monitoring — API Traffic',
            'admin.v2.audit_logs.index' => 'Audit Trail Aktivitas Admin',
            'admin.v2.profile' => 'Pengaturan &amp; Keamanan Akun',
        ];

        foreach ($routes as $name => $expectedText) {
            $this->actingAs($admin, 'admin')
                ->withSession(['admin_2fa_verified' => true])
                ->get(route($name))
                ->assertOk()
                ->assertSee($expectedText, false);
        }

        foreach (['admin.v2.users.index', 'admin.v2.finance.topups.index', 'admin.v2.finance.ledger.index', 'admin.v2.traffic.index', 'admin.v2.audit_logs.index'] as $ajaxRoute) {
            $this->actingAs($admin, 'admin')
                ->withSession(['admin_2fa_verified' => true])
                ->get(route($ajaxRoute), ['X-Requested-With' => 'XMLHttpRequest'])
                ->assertOk()
                ->assertDontSee('admin-v2-nav');
        }
    }

    public function test_profile_form_updates_and_displays_validation_errors_in_v2(): void
    {
        $admin = $this->createSuperAdmin();
        $this->actingAs($admin, 'admin')->withSession(['admin_2fa_verified' => true]);
        $profile = route('admin.v2.profile');
        $update = route('admin.v2.profile.update');

        $this->get($profile)->assertOk()->assertSee('action="'.$update.'"', false);
        $invalid = $this->from($profile)->put($update, ['name' => '', 'email' => 'invalid'])
            ->assertRedirect($profile)->assertSessionHasErrors(['name' => 'Nama wajib diisi.', 'email']);

        $sessionCookie = config('session.cookie');
        $response = $this->withUnencryptedCookie($sessionCookie, $invalid->getCookie($sessionCookie, false)->getValue())
            ->get($profile)->assertOk();
        $this->assertTrue(str_contains((string) $response->getContent(), 'id="profile-name-error"'), 'The V2 profile renders its name validation error.');

        $this->put($update, ['name' => 'Nama profil V2', 'email' => $admin->email])
            ->assertRedirect($profile)->assertSessionHas('success');
        $this->assertDatabaseHas('admins', ['id' => $admin->id, 'name' => 'Nama profil V2']);
    }

    public function test_v2_transaction_list_and_detail_render_with_v2_back_link(): void
    {
        $admin = $this->createSuperAdmin();
        $tier = UserTier::create(['name' => 'reguler', 'label' => 'Reguler']);
        $user = User::create([
            'user_tier_id' => $tier->id,
            'name' => 'Budi Santoso',
            'phone' => '081234567890',
            'email' => 'budi.v2@test.local',
            'password' => Hash::make('password'),
            'role' => 'user',
            'is_active' => true,
            'is_verified' => true,
        ]);
        $provider = Provider::create([
            'name' => 'Digiflazz',
            'code' => 'digiflazz',
            'driver' => 'sandbox',
            'is_active' => true,
        ]);
        $category = ProductCategory::create([
            'name' => 'E-Wallet',
            'code' => 'ewallet',
            'sort_order' => 1,
            'is_active' => true,
        ]);
        $product = Product::create([
            'provider_id' => $provider->id,
            'category_id' => $category->id,
            'sku_code' => 'GP100',
            'name' => 'GoPay 100rb',
            'product_type' => 'prepaid',
            'base_price_cents' => Money::fromRupiah(99650),
            'admin_fee_cents' => Money::fromRupiah(1350),
            'is_active' => true,
        ]);
        $trx = Transaction::create([
            'reference_no' => 'FB-8841',
            'user_id' => $user->id,
            'product_id' => $product->id,
            'supplier_id' => $provider->id,
            'customer_number' => '081234567890',
            'amount_cents' => Money::fromRupiah(99650),
            'sell_price_cents' => Money::fromRupiah(101000),
            'status' => Transaction::STATUS_SUCCESS,
            'idempotency_key' => 'idem-v2-test-8841',
            'provider_response' => [
                'sn' => 'SN9948102A',
                'api_key' => 'private-v2-provider-key',
            ],
        ]);

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_2fa_verified' => true])
            ->get(route('admin.v2.transactions.index'))
            ->assertOk()
            ->assertSee('FB-8841')
            ->assertSee('SN9948102A')
            ->assertSee(route('admin.v2.transactions.show', $trx), false);

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_2fa_verified' => true])
            ->get(route('admin.v2.transactions.show', $trx))
            ->assertOk()
            ->assertSee('Informasi Transaksi & Pelanggan', false)
            ->assertSee('Log Integrasi & Debug', false)
            ->assertSee('FB-8841')
            ->assertSee('Budi Santoso')
            ->assertSee('081234567890')
            ->assertSee('GoPay 100rb')
            ->assertSee('GP100')
            ->assertSee('Digiflazz')
            ->assertSee('Rp 101.000')
            ->assertSee('Rp 99.650')
            ->assertSee('Rp 1.350')
            ->assertSee('SN9948102A')
            ->assertDontSee('private-v2-provider-key')
            ->assertSee('Tindakan Admin')
            ->assertSee(route('admin.v2.transactions.index'), false)
            ->assertSee(route('admin.v2.transactions.requery', $trx), false)
            ->assertSee(route('admin.v2.transactions.override', $trx), false);

        for ($i = 1; $i <= 25; $i++) {
            $newer = $trx->replicate(['reference_no', 'idempotency_key']);
            $newer->forceFill([
                'reference_no' => 'FB-NEW-'.$i,
                'idempotency_key' => 'idem-v2-new-'.$i,
                'created_at' => $trx->created_at->copy()->addSeconds($i),
            ])->save();
        }

        $filters = ['sku_code' => 'GP100', 'status' => Transaction::STATUS_SUCCESS, 'page' => 2];
        $detailUrl = route('admin.v2.transactions.show', ['transaction' => $trx, 'list' => $filters]);
        $listUrl = route('admin.v2.transactions.index', $filters);
        $this->get($listUrl, ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->assertSee('href="'.e($detailUrl).'"', false)
            ->assertDontSee(route('admin.v2.transactions.show', $newer), false);
        $this->get($detailUrl)->assertOk()->assertSee('href="'.e($listUrl).'"', false);
        $this->get(route('admin.v2.transactions.show', ['transaction' => $trx, 'list' => ['page' => 0]]))
            ->assertOk()->assertSee('href="'.route('admin.v2.transactions.index').'"', false);

        $pollHeaders = ['X-Requested-With' => 'XMLHttpRequest', 'X-Transactions-Poll' => '1'];
        foreach ([['tx_id' => $trx->id], ['tx_id' => 'FB-8841']] as $filter) {
            $this->get(route('admin.v2.transactions.index', $filter), $pollHeaders)
                ->assertOk()->assertSee('FB-8841')->assertDontSee('FB-NEW-1')->assertDontSee('admin-v2-nav');
        }
        $this->get(route('admin.v2.transactions.index', ['customer_number' => '081234567890']), $pollHeaders)
            ->assertOk()->assertSee('FB-NEW-25');
        foreach ([['tx_id' => 'FB-884'], ['customer_number' => '08123456789']] as $filter) {
            $this->get(route('admin.v2.transactions.index', $filter), $pollHeaders)
                ->assertOk()->assertSee('Tidak ada transaksi yang cocok');
        }

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_2fa_verified' => true])
            ->post(route('admin.v2.transactions.webhook.retry', $trx))
            ->assertRedirect(route('admin.v2.transactions.show', $trx));

        // Date range max 31 days validation
        $this->actingAs($admin, 'admin')
            ->withSession(['admin_2fa_verified' => true])
            ->get(route('admin.v2.transactions.index', [
                'date_start' => '2026-11-01',
                'date_end' => '2026-12-01',
            ]))
            ->assertOk();

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_2fa_verified' => true])
            ->get(route('admin.v2.transactions.index', [
                'date_start' => '2026-10-31',
                'date_end' => '2026-12-01',
            ]))
            ->assertSessionHasErrors('date_end');
    }

    public function test_v2_finance_topups_ledger_adjustments_and_reconciliation_render_with_data(): void
    {
        $admin = $this->createSuperAdmin();
        $tier = UserTier::create([
            'name' => 'retail_fin',
            'label' => 'Retail Fin',
        ]);
        $user = User::create([
            'name' => 'Agen Keuangan',
            'email' => 'agen.fin@ppob.test',
            'phone' => '081299998888',
            'password' => Hash::make('secret'),
            'user_tier_id' => $tier->id,
        ]);
        $topup = TopupRequest::create([
            'user_id' => $user->id,
            'amount_cents' => Money::fromRupiah(150000),
            'method' => 'manual_transfer',
            'gateway_ref' => 'TOPUP-V2-001',
            'idempotency_key' => 'idem-topup-v2-001',
            'status' => TopupRequest::STATUS_PENDING,
        ]);
        $failedTopup = TopupRequest::create([
            'user_id' => $user->id,
            'amount_cents' => Money::fromRupiah(75000),
            'method' => 'manual_transfer',
            'gateway_ref' => 'TOPUP-V2-FAILED',
            'idempotency_key' => 'idem-topup-v2-failed',
            'status' => TopupRequest::STATUS_FAILED,
        ]);
        $wallet = Wallet::create([
            'user_id' => $user->id,
            'balance_cents' => 15000000,
        ]);
        WalletMutation::create([
            'wallet_id' => $wallet->id,
            'user_id' => $user->id,
            'type' => WalletMutation::TYPE_CREDIT,
            'amount_cents' => Money::fromRupiah(150000),
            'balance_after_cents' => Money::fromRupiah(150000),
            'reference_type' => WalletMutation::REF_TOPUP,
            'reference_id' => $topup->id,
            'note' => 'Topup V2 Test',
        ]);
        Provider::create([
            'name' => 'Digiflazz Fin',
            'code' => 'digiflazz_fin',
            'driver' => 'digiflazz',
            'is_active' => true,
        ]);

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_2fa_verified' => true])
            ->get(route('admin.v2.finance.topups.index'))
            ->assertOk()
            ->assertSee('Gagal')
            ->assertSee('TOPUP-V2-001')
            ->assertSee(route('admin.v2.finance.topups.show', $topup), false);

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_2fa_verified' => true])
            ->get(route('admin.v2.finance.topups.index', ['status' => '']))
            ->assertOk()
            ->assertSee('TOPUP-V2-001')
            ->assertSee('TOPUP-V2-FAILED');

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_2fa_verified' => true])
            ->get(route('admin.v2.finance.topups.index', ['status' => TopupRequest::STATUS_FAILED]))
            ->assertOk()
            ->assertSee('TOPUP-V2-FAILED')
            ->assertDontSee('TOPUP-V2-001');

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_2fa_verified' => true])
            ->get(route('admin.v2.finance.topups.show', $topup))
            ->assertOk()
            ->assertSee('Verifikasi Transfer Manual')
            ->assertSee(route('admin.v2.finance.topups.approve', $topup), false);

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_2fa_verified' => true])
            ->get(route('admin.v2.finance.ledger.index'))
            ->assertOk()
            ->assertSee('Total Mutasi Kredit', false)
            ->assertSee('Total Saldo Mengendap (Float)', false)
            ->assertSee('Topup V2 Test');

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_2fa_verified' => true, 'auth.password_confirmed_at' => time()])
            ->get(route('admin.v2.finance.adjustments.create'))
            ->assertOk()
            ->assertSee('Formulir Pengajuan Penyesuaian Saldo')
            ->assertSee('Riwayat Penyesuaian Terkini');

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_2fa_verified' => true, 'url.intended' => route('admin.v2.finance.adjustments.create')])
            ->get(route('admin.password.confirm'))
            ->assertOk()
            ->assertSee('Otorisasi Keamanan Diperlukan');

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_2fa_verified' => true])
            ->get(route('admin.v2.finance.reconciliation.index'))
            ->assertOk()
            ->assertSee('Transaksi Fill Bill');

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_2fa_verified' => true])
            ->get(route('admin.v2.finance.topups.index', ['start_date' => 'bukan-tanggal']))
            ->assertSessionHasErrors('start_date');

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_2fa_verified' => true])
            ->get(route('admin.v2.users.show', $user))
            ->assertOk()
            ->assertSee('Agen Keuangan')
            ->assertSee('Kembali ke Pengguna &amp; Agen', false)
            ->assertSee(route('admin.v2.users.toggle_kyc', $user), false);
    }

    public function test_v2_product_pricing_rules_and_history_screens_work_end_to_end(): void
    {
        $admin = $this->createSuperAdmin();
        $tier = UserTier::create(['name' => 'reguler_prc', 'label' => 'Reguler Price']);
        $provider = Provider::create([
            'name' => 'Digiflazz Prc',
            'code' => 'digiflazz_prc',
            'driver' => 'sandbox',
            'is_active' => true,
        ]);
        $category = ProductCategory::create([
            'name' => 'Pulsa',
            'code' => 'pulsa_prc',
            'sort_order' => 1,
        ]);
        $product = Product::create([
            'provider_id' => $provider->id,
            'category_id' => $category->id,
            'sku_code' => 'TSEL50-V2',
            'name' => 'Telkomsel 50rb',
            'product_type' => 'prepaid',
            'base_price_cents' => Money::fromRupiah(49500),
            'admin_fee_cents' => Money::fromRupiah(500),
            'is_active' => true,
        ]);

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_2fa_verified' => true])
            ->get(route('admin.v2.products.prices.index'))
            ->assertOk()
            ->assertSee('TSEL50-V2')
            ->assertSee('Atur Harga Massal');

        $this->get(route('admin.v2.products.edit', $product))
            ->assertOk()
            ->assertSee('<dialog x-ref="deleteDialog"', false)
            ->assertSee(route('admin.v2.products.destroy', $product), false)
            ->assertDontSee('onsubmit=', false);

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_2fa_verified' => true])
            ->get(route('admin.v2.products.prices.edit', $product))
            ->assertOk()
            ->assertSee('Konfigurasi &amp; Edit Harga', false)
            ->assertSee('Reguler Price');

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_2fa_verified' => true])
            ->put(route('admin.v2.products.prices.update', $product), [
                'tier_prices' => [$tier->id => 50500],
            ])
            ->assertRedirect(route('admin.v2.products.prices.edit', $product));

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_2fa_verified' => true])
            ->get(route('admin.v2.products.rules.index'))
            ->assertOk()
            ->assertSee('Cara Penetapan Harga')
            ->assertDontSee('Strict Non-Ambiguity');

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_2fa_verified' => true])
            ->get(route('admin.v2.products.history.index'))
            ->assertOk()
            ->assertSee('Update Matriks Tier')
            ->assertSee('TSEL50-V2')
            ->assertSee('Dari tanggal')
            ->assertSee('Sampai tanggal');

        $this->get(route('admin.v2.products.history.index', ['start_date' => now()->addDay()->toDateString()]))
            ->assertOk()
            ->assertDontSee('TSEL50-V2');

        $this->get(route('admin.v2.products.history.index', ['end_date' => 'bukan-tanggal']))
            ->assertSessionHasErrors('end_date');
    }
}
