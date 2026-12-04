<?php

namespace Tests\Feature\Admin;

use App\Domain\Admin\Jobs\ExportAdminDataJob;
use App\Domain\Admin\Models\Admin;
use App\Domain\Admin\Models\AdminAuditLog;
use App\Domain\Admin\Models\ApiTrafficLog;
use App\Domain\Admin\Models\TransactionExportJob;
use App\Domain\Admin\Services\AdminApiTrafficService;
use App\Domain\Admin\Services\AdminAuditLogService;
use App\Domain\Admin\Services\AdminFinanceService;
use App\Domain\Admin\Services\AdminProductManagementService;
use App\Domain\Admin\Services\AdminPromoManagementService;
use App\Domain\Admin\Services\AdminReconciliationService;
use App\Domain\Admin\Services\AdminUserManagementService;
use App\Domain\Auth\Models\User;
use App\Domain\Auth\Models\UserTier;
use App\Domain\Product\Models\Operator;
use App\Domain\Product\Models\Product;
use App\Domain\Product\Models\ProductCategory;
use App\Domain\Product\Models\Provider;
use App\Domain\Promo\Models\Promo;
use App\Domain\Wallet\Models\TopupRequest;
use App\Domain\Wallet\Models\Wallet;
use App\Domain\Wallet\Models\WalletMutation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminAsyncExportTest extends TestCase
{
    use RefreshDatabase;

    private Admin $superAdmin;

    private Admin $opsAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        $this->superAdmin = Admin::create([
            'name' => 'Super Admin',
            'email' => 'super@fillbill.test',
            'password' => bcrypt('password'),
            'role' => 'super_admin',
            'is_active' => true,
        ]);

        $this->opsAdmin = Admin::create([
            'name' => 'Ops Admin',
            'email' => 'ops@fillbill.test',
            'password' => bcrypt('password'),
            'role' => 'ops_admin',
            'is_active' => true,
        ]);
    }

    public function test_v1_and_v2_ledger_views_and_v2_promo_view_use_async_export(): void
    {
        $this->actingAs($this->superAdmin, 'admin');

        $this->get(route('admin.finance.ledger.index'))
            ->assertOk()
            ->assertSee('startAsyncExport()', false);

        $this->get(route('admin.v2.finance.ledger.index'))
            ->assertOk()
            ->assertSee("asyncExport('".route('admin.v2.exports.async', 'ledger')."')", false);

        $this->get(route('admin.v2.promo.index'))
            ->assertOk()
            ->assertSee("asyncExport('".route('admin.v2.exports.async', 'promos')."')", false);
    }

    public function test_non_finance_admin_cannot_dispatch_ledger_async_export(): void
    {
        $this->actingAs($this->opsAdmin, 'admin');

        $this->postJson(route('admin.v2.exports.async', 'ledger'))
            ->assertStatus(403);
    }

    public function test_v1_and_v2_can_dispatch_ledger_and_promo_async_exports(): void
    {
        Queue::fake();
        $this->actingAs($this->superAdmin, 'admin');

        $v1Res = $this->postJson(route('admin.exports.async', 'ledger'), ['type' => 'credit']);
        $v1Res->assertStatus(202)
            ->assertJsonPath('success', true)
            ->assertJsonPath('job.export_type', 'ledger')
            ->assertJsonPath('job.status', 'pending');

        $v2Res = $this->postJson(route('admin.v2.exports.async', 'promos'), ['type' => 'cashback']);
        $v2Res->assertStatus(202)
            ->assertJsonPath('success', true)
            ->assertJsonPath('job.export_type', 'promos')
            ->assertJsonPath('job.status', 'pending');

        Queue::assertPushed(ExportAdminDataJob::class, 2);
    }

    public function test_export_admin_data_job_generates_ledger_and_promo_csv_with_chunking(): void
    {
        $tier = UserTier::create([
            'name' => 'bronze',
            'label' => 'Bronze',
            'discount_bps' => 0,
            'min_monthly_tx' => 0,
        ]);

        $user = User::create([
            'name' => 'Agen Export',
            'phone' => '081299988877',
            'email' => 'agen@fillbill.test',
            'password' => bcrypt('secret'),
            'user_tier_id' => $tier->id,
            'is_active' => true,
        ]);

        $wallet = Wallet::create([
            'user_id' => $user->id,
            'balance_cents' => 15000000,
        ]);

        WalletMutation::create([
            'wallet_id' => $wallet->id,
            'user_id' => $user->id,
            'type' => WalletMutation::TYPE_CREDIT,
            'amount_cents' => 5000000,
            'balance_after_cents' => 15000000,
            'reference_type' => 'topup',
            'reference_id' => 1,
            'description' => 'Topup test export',
        ]);

        Promo::create([
            'code' => 'EXPORT50',
            'name' => 'Promo Export Test',
            'type' => Promo::TYPE_CASHBACK,
            'value_type' => Promo::VALUE_FIXED,
            'value' => 500000,
            'min_transaction_cents' => 1000000,
            'is_active' => true,
        ]);

        $ledgerJobModel = TransactionExportJob::create([
            'admin_id' => $this->superAdmin->id,
            'export_type' => TransactionExportJob::TYPE_LEDGER,
            'filename' => 'ledger-test.csv',
            'filters' => [],
            'status' => TransactionExportJob::STATUS_PENDING,
        ]);

        $this->handleExportJob($ledgerJobModel);

        $ledgerJobModel->refresh();
        $this->assertTrue($ledgerJobModel->isCompleted());
        $this->assertEquals(1, $ledgerJobModel->total_rows);
        $this->assertEquals(1, $ledgerJobModel->processed_rows);
        $ledgerCsv = Storage::disk('local')->get($ledgerJobModel->file_path);
        $this->assertStringContainsString('ID Mutasi', $ledgerCsv);
        $this->assertStringContainsString('Agen Export', $ledgerCsv);

        $promoJobModel = TransactionExportJob::create([
            'admin_id' => $this->superAdmin->id,
            'export_type' => TransactionExportJob::TYPE_PROMOS,
            'filename' => 'promo-test.csv',
            'filters' => [],
            'status' => TransactionExportJob::STATUS_PENDING,
        ]);

        $this->handleExportJob($promoJobModel);

        $promoJobModel->refresh();
        $this->assertTrue($promoJobModel->isCompleted());
        $this->assertEquals(1, $promoJobModel->total_rows);
        $promoCsv = Storage::disk('local')->get($promoJobModel->file_path);
        $this->assertStringContainsString('Kode Promo', $promoCsv);
        $this->assertStringContainsString('EXPORT50', $promoCsv);

        $this->actingAs($this->superAdmin, 'admin');
        $this->get(route('admin.v2.exports.download', $ledgerJobModel))
            ->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename=ledger-test.csv');
    }

    public function test_v1_and_v2_topups_and_reconciliation_views_and_async_exports(): void
    {
        Queue::fake();
        $this->actingAs($this->superAdmin, 'admin');

        $this->get(route('admin.finance.topups.index'))
            ->assertOk()
            ->assertSee("v1AsyncExport('".route('admin.exports.async', 'topups')."')", false);

        $this->get(route('admin.v2.finance.topups.index'))
            ->assertOk()
            ->assertSee("asyncExport('".route('admin.v2.exports.async', 'topups')."')", false);

        $this->get(route('admin.finance.reconciliation.index'))
            ->assertOk()
            ->assertSee("v1AsyncExport('".route('admin.exports.async', 'reconciliation')."')", false);

        $this->get(route('admin.v2.finance.reconciliation.index'))
            ->assertOk()
            ->assertSee("asyncExport('".route('admin.v2.exports.async', 'reconciliation')."')", false);

        $this->postJson(route('admin.exports.async', 'topups'), ['status' => 'pending'])
            ->assertStatus(202)
            ->assertJsonPath('job.export_type', 'topups');

        $this->postJson(route('admin.v2.exports.async', 'reconciliation'), ['resolution' => 'unresolved'])
            ->assertStatus(202)
            ->assertJsonPath('job.export_type', 'reconciliation');

        Queue::assertPushed(ExportAdminDataJob::class, 2);

        $this->actingAs($this->opsAdmin, 'admin');
        $this->postJson(route('admin.v2.exports.async', 'topups'))->assertStatus(403);
        $this->postJson(route('admin.v2.exports.async', 'reconciliation'))->assertStatus(403);
    }

    public function test_export_admin_data_job_generates_topups_and_reconciliation_csv(): void
    {
        $tier = UserTier::create([
            'name' => 'silver',
            'label' => 'Silver',
            'discount_bps' => 0,
            'min_monthly_tx' => 0,
        ]);

        $user = User::create([
            'name' => 'User Topup',
            'phone' => '081377766655',
            'email' => 'topup@fillbill.test',
            'password' => bcrypt('secret'),
            'user_tier_id' => $tier->id,
            'is_active' => true,
        ]);

        TopupRequest::create([
            'user_id' => $user->id,
            'amount_cents' => 25000000,
            'method' => 'manual_transfer',
            'payment_gateway' => 'bca',
            'gateway_ref' => 'TOPUP-TEST-001',
            'status' => TopupRequest::STATUS_PENDING,
        ]);

        $provider = Provider::create([
            'name' => 'MLink Gateway',
            'code' => 'mlink_rekon',
            'driver' => 'MockDriver',
            'is_active' => true,
            'priority' => 1,
        ]);

        $reportId = DB::table('reconciliation_reports')->insertGetId([
            'provider_id' => $provider->id,
            'report_date' => now()->toDateString(),
            'status' => 'discrepancy',
            'total_transactions_local' => 10,
            'total_transactions_supplier' => 9,
            'discrepancy_count' => 1,
            'discrepancy_amount_cents' => 1500000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('reconciliation_discrepancies')->insert([
            'reconciliation_report_id' => $reportId,
            'supplier_ref' => 'SUP-DIFF-999',
            'discrepancy_type' => 'missing_local',
            'local_amount_cents' => 0,
            'supplier_amount_cents' => 1500000,
            'resolution' => 'unresolved',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $topupJob = TransactionExportJob::create([
            'admin_id' => $this->superAdmin->id,
            'export_type' => TransactionExportJob::TYPE_TOPUPS,
            'filename' => 'topups-test.csv',
            'filters' => [],
            'status' => TransactionExportJob::STATUS_PENDING,
        ]);

        $this->handleExportJob($topupJob);

        $topupJob->refresh();
        $this->assertTrue($topupJob->isCompleted());
        $topupCsv = Storage::disk('local')->get($topupJob->file_path);
        $this->assertStringContainsString('TOPUP-TEST-001', $topupCsv);
        $this->assertStringContainsString('User Topup', $topupCsv);

        $reconJob = TransactionExportJob::create([
            'admin_id' => $this->superAdmin->id,
            'export_type' => TransactionExportJob::TYPE_RECONCILIATION,
            'filename' => 'recon-test.csv',
            'filters' => [],
            'status' => TransactionExportJob::STATUS_PENDING,
        ]);

        $this->handleExportJob($reconJob);

        $reconJob->refresh();
        $this->assertTrue($reconJob->isCompleted());
        $reconCsv = Storage::disk('local')->get($reconJob->file_path);
        $this->assertStringContainsString('SUP-DIFF-999', $reconCsv);
        $this->assertStringContainsString('MLink Gateway', $reconCsv);
    }

    public function test_v1_and_v2_users_audit_traffic_and_products_views_and_async_exports(): void
    {
        Queue::fake();
        $this->actingAs($this->superAdmin, 'admin');

        $this->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee("v1AsyncExport('".route('admin.exports.async', 'users')."')", false);
        $this->get(route('admin.v2.users.index'))
            ->assertOk()
            ->assertSee("asyncExport('".route('admin.v2.exports.async', 'users')."')", false);

        $this->get(route('admin.audit_logs.index'))
            ->assertOk()
            ->assertSee("v1AsyncExport('".route('admin.exports.async', 'audit_logs')."')", false);
        $this->get(route('admin.v2.audit_logs.index'))
            ->assertOk()
            ->assertSee("asyncExport('".route('admin.v2.exports.async', 'audit_logs')."')", false);

        $this->get(route('admin.traffic.index'))
            ->assertOk()
            ->assertSee("v1AsyncExport('".route('admin.exports.async', 'traffic')."')", false);
        $this->get(route('admin.v2.traffic.index'))
            ->assertOk()
            ->assertSee("asyncExport('".route('admin.v2.exports.async', 'traffic')."')", false);

        $this->get(route('admin.products.index'))
            ->assertOk()
            ->assertSee("v1AsyncExport('".route('admin.exports.async', 'products')."')", false);
        $this->get(route('admin.v2.products.index'))
            ->assertOk()
            ->assertSee("asyncExport('".route('admin.v2.exports.async', 'products')."')", false);

        foreach (['users', 'audit_logs', 'traffic', 'products'] as $type) {
            $this->postJson(route('admin.v2.exports.async', $type))
                ->assertStatus(202)
                ->assertJsonPath('job.export_type', $type);
        }

        Queue::assertPushed(ExportAdminDataJob::class, 4);
    }

    public function test_export_admin_data_job_generates_users_audit_traffic_and_products_csv(): void
    {
        $tier = UserTier::create([
            'name' => 'gold',
            'label' => 'Gold',
            'discount_bps' => 0,
            'min_monthly_tx' => 0,
        ]);

        User::create([
            'name' => 'Pelanggan Gold',
            'phone' => '081900011122',
            'email' => 'gold@fillbill.test',
            'password' => bcrypt('secret'),
            'user_tier_id' => $tier->id,
            'role' => 'user',
            'is_active' => true,
            'is_verified' => true,
        ]);

        AdminAuditLog::create([
            'admin_id' => $this->superAdmin->id,
            'action' => 'test.audit_export',
            'target_type' => 'User',
            'target_id' => '1',
            'reason' => 'Audit export check',
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
            'created_at' => now(),
        ]);

        $trafficRequestId = 'e42f6c79-177a-4b24-a545-34f536711426';
        ApiTrafficLog::create([
            'request_id' => $trafficRequestId,
            'client_type' => 'mobile',
            'client_name' => 'FillBill App',
            'method' => 'GET',
            'endpoint' => '/api/v1/promos',
            'http_status' => 200,
            'response_time_ms' => 18,
            'ip_address' => '127.0.0.1',
            'created_at' => now(),
        ]);

        $provider = Provider::create([
            'name' => 'Provider Export',
            'code' => 'prov_exp',
            'driver' => 'MockDriver',
            'is_active' => true,
            'priority' => 1,
        ]);
        $category = ProductCategory::create([
            'name' => 'Pulsa',
            'code' => 'pulsa',
            'is_active' => true,
        ]);
        $operator = Operator::create([
            'name' => 'Telkomsel',
            'code' => 'tsel',
            'is_active' => true,
        ]);
        Product::create([
            'provider_id' => $provider->id,
            'category_id' => $category->id,
            'operator_id' => $operator->id,
            'sku_code' => 'TSEL50-EXP',
            'name' => 'Telkomsel 50K',
            'product_type' => 'prepaid',
            'base_price_cents' => 4950000,
            'admin_fee_cents' => 150000,
            'is_active' => true,
        ]);

        $expectations = [
            TransactionExportJob::TYPE_USERS => 'Pelanggan Gold',
            TransactionExportJob::TYPE_AUDIT_LOGS => 'test.audit_export',
            TransactionExportJob::TYPE_TRAFFIC => $trafficRequestId,
            TransactionExportJob::TYPE_PRODUCTS => 'TSEL50-EXP',
        ];

        foreach ($expectations as $type => $needle) {
            $jobModel = TransactionExportJob::create([
                'admin_id' => $this->superAdmin->id,
                'export_type' => $type,
                'filename' => "{$type}-test.csv",
                'filters' => [],
                'status' => TransactionExportJob::STATUS_PENDING,
            ]);

            $this->handleExportJob($jobModel);
            $jobModel->refresh();

            $this->assertTrue($jobModel->isCompleted(), "Job {$type} failed: {$jobModel->error_message}");
            $csv = Storage::disk('local')->get($jobModel->file_path);
            $this->assertStringContainsString($needle, $csv);
        }
    }

    private function handleExportJob(TransactionExportJob $job): void
    {
        (new ExportAdminDataJob($job))->handle(
            app(AdminFinanceService::class),
            app(AdminPromoManagementService::class),
            app(AdminReconciliationService::class),
            app(AdminUserManagementService::class),
            app(AdminAuditLogService::class),
            app(AdminApiTrafficService::class),
            app(AdminProductManagementService::class),
        );
    }
}
