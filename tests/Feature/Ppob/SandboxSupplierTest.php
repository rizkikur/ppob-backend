<?php

namespace Tests\Feature\Ppob;

use App\Domain\Admin\Enums\AdminRole;
use App\Domain\Admin\Models\Admin;
use App\Domain\Auth\Models\User;
use App\Domain\Auth\Models\UserTier;
use App\Domain\Ppob\Drivers\SandboxDriver;
use App\Domain\Ppob\Services\PpobService;
use App\Domain\Product\Models\Product;
use App\Domain\Product\Models\Provider;
use App\Domain\Security\Models\PinVerificationToken;
use App\Domain\Transaction\Jobs\CheckTransactionStatusJob;
use App\Domain\Transaction\Jobs\ProcessTransactionJob;
use App\Domain\Transaction\Models\Transaction;
use App\Domain\Transaction\Services\TransactionService;
use App\Domain\Wallet\Models\Wallet;
use App\Domain\Wallet\Models\WalletMutation;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\SandboxSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SandboxSupplierTest extends TestCase
{
    use RefreshDatabase;

    public function test_one_supplier_handles_multiple_operators_and_completes_a_pending_test_order(): void
    {
        config(['ppob.sandbox.enabled' => true]);
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);
        $supplier = Provider::sole();
        $this->assertSame(SandboxDriver::PROVIDER_CODE, $supplier->code);
        $this->assertDatabaseCount('products', 8);

        Http::preventStrayRequests();
        Queue::fake();

        $user = User::create(['name' => 'Sandbox customer', 'phone' => '081380312009', 'is_active' => true, 'user_tier_id' => UserTier::where('name', 'end_user')->value('id')]);
        $wallet = Wallet::create(['user_id' => $user->id, 'balance_cents' => 10000000]);
        PinVerificationToken::create(['user_id' => $user->id, 'token' => 'sandbox-pin', 'purpose' => 'transaction', 'expires_at' => now()->addMinutes(5)]);
        Sanctum::actingAs($user);

        DB::enableQueryLog();
        try {
            $this->getJson('/api/v1/products')->assertOk()->assertJsonCount(8, 'data');
            $priceQueries = collect(DB::getQueryLog())->filter(fn ($query) => str_contains($query['query'], 'product_tier_prices'))->count();
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        $this->assertSame(1, $priceQueries);

        $this->getJson('/api/v1/products/operator-prefix?phone=085700000000')
            ->assertOk()
            ->assertJsonPath('data.provider.code', SandboxDriver::PROVIDER_CODE)
            ->assertJsonCount(1, 'data.products')
            ->assertJsonPath('data.products.0.sku_code', 'SBX-ISAT-DATA');

        $product = Product::where('sku_code', 'PLN-SBX-TOKEN')->firstOrFail();
        $this->postJson('/api/v1/transactions', ['sku_code' => $product->sku_code, 'customer_number' => '12000000003'], [
            'Idempotency-Key' => 'sandbox-pending-order',
            'X-Pin-Token' => 'sandbox-pin',
        ])->assertCreated();

        $transaction = Transaction::sole();
        Queue::assertPushedOn(SandboxDriver::QUEUE, ProcessTransactionJob::class);
        $this->assertSame($supplier->id, $transaction->supplier_id);

        $transactions = app(TransactionService::class);
        $ppob = app(PpobService::class);
        (new ProcessTransactionJob($transaction))->handle($ppob, $transactions);
        $this->assertSame(Transaction::STATUS_PROCESSING, $transaction->fresh()->status);
        Queue::assertPushedOn(SandboxDriver::QUEUE, CheckTransactionStatusJob::class, fn ($job) => $job->sandboxCallback);

        (new CheckTransactionStatusJob($transaction, sandboxCallback: true))->handle($ppob, $transactions);
        $this->assertSame(Transaction::STATUS_SUCCESS, $transaction->fresh()->status);
        $this->assertSame('1234-5678-9012-3456-7890', $transaction->fresh()->serial_number);
        $this->assertSame(7850000, $wallet->fresh()->balance_cents->toCents());
        Http::assertNothingSent();
    }

    public function test_bpjs_sandbox_inquiry_and_pending_payment_use_one_wallet_debit(): void
    {
        config(['ppob.sandbox.enabled' => true]);
        $this->seed(DatabaseSeeder::class);
        Http::preventStrayRequests();
        Queue::fake();

        $user = User::create([
            'name' => 'BPJS Sandbox customer',
            'phone' => '081380312009',
            'is_active' => true,
            'user_tier_id' => UserTier::where('name', 'end_user')->value('id'),
        ]);
        $wallet = Wallet::create(['user_id' => $user->id, 'balance_cents' => 10000000]);
        PinVerificationToken::create([
            'user_id' => $user->id,
            'token' => 'sandbox-bpjs-pin',
            'purpose' => 'transaction',
            'expires_at' => now()->addMinutes(5),
        ]);
        Sanctum::actingAs($user);

        $sku = 'SBX-BPJS-TAGIHAN';
        $this->getJson('/api/v1/products?category=bpjs&product_type=postpaid')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.sku_code', $sku);

        $this->postJson('/api/v1/inquiry', [
            'sku_code' => $sku,
            'customer_number' => '9900000000000099',
        ])->assertJsonPath('error_code', 'SANDBOX_DESTINATION_INVALID');

        $customerNumber = '9900000000000003';
        $inquiry = $this->postJson('/api/v1/inquiry', [
            'sku_code' => $sku,
            'customer_number' => $customerNumber,
        ])->assertOk()
            ->assertJsonPath('data.customer_number', $customerNumber)
            ->assertJsonPath('data.total_amount', 2150000)
            ->json('data');

        $payload = [
            'sku_code' => $sku,
            'customer_number' => $customerNumber,
            'inquiry_id' => $inquiry['id'],
            'amount' => $inquiry['amount'],
        ];
        $headers = ['Idempotency-Key' => 'sandbox-bpjs-pending', 'X-Pin-Token' => 'sandbox-bpjs-pin'];
        $this->postJson('/api/v1/transactions', $payload, $headers)->assertCreated();

        $transaction = Transaction::sole();
        $ppob = app(PpobService::class);
        $transactions = app(TransactionService::class);
        (new ProcessTransactionJob($transaction))->handle($ppob, $transactions);
        $this->assertSame(Transaction::STATUS_PROCESSING, $transaction->fresh()->status);
        Queue::assertPushed(CheckTransactionStatusJob::class);

        (new CheckTransactionStatusJob($transaction, sandboxCallback: true))->handle($ppob, $transactions);
        $this->getJson("/api/v1/transactions/{$transaction->id}")
            ->assertOk()
            ->assertJsonPath('data.status', Transaction::STATUS_SUCCESS);
        $this->postJson('/api/v1/transactions', $payload, $headers)
            ->assertConflict()
            ->assertJsonPath('data.data.id', $transaction->id);
        $this->assertDatabaseCount('transactions', 1);
        $this->assertDatabaseCount('wallet_mutations', 1);
        $this->assertSame(7850000, $wallet->fresh()->balance_cents->toCents());
        Http::assertNothingSent();
    }

    public function test_dana_sandbox_uses_requested_open_denom_amount_and_admin_fee(): void
    {
        config(['ppob.sandbox.enabled' => true]);
        $this->seed(DatabaseSeeder::class);
        Http::preventStrayRequests();
        Queue::fake();

        $user = User::create([
            'name' => 'DANA Sandbox customer',
            'phone' => '081380312009',
            'is_active' => true,
            'user_tier_id' => UserTier::where('name', 'end_user')->value('id'),
        ]);
        $wallet = Wallet::create(['user_id' => $user->id, 'balance_cents' => 10000000]);
        PinVerificationToken::create([
            'user_id' => $user->id,
            'token' => 'sandbox-dana-pin',
            'purpose' => 'transaction',
            'expires_at' => now()->addMinutes(5),
        ]);
        Sanctum::actingAs($user);

        $sku = 'SBX-DANA-OPEN';
        $this->getJson('/api/v1/products?category=emoney')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.sku_code', $sku)
            ->assertJsonPath('data.0.admin_fee', 150000)
            ->assertJsonPath('data.0.open_amount', true)
            ->assertJsonPath('data.0.operator_code', 'DANA')
            ->assertJsonPath('data.0.min_amount', 1000000)
            ->assertJsonPath('data.0.max_amount', 1000000000);

        $this->postJson('/api/v1/inquiry', [
            'sku_code' => $sku,
            'customer_number' => '081900000099',
        ])->assertJsonPath('error_code', 'SANDBOX_DESTINATION_INVALID');

        $inquiry = $this->postJson('/api/v1/inquiry', [
            'sku_code' => $sku,
            'customer_number' => '081900000001',
        ])->assertOk()->assertJsonPath('data.customer_number', '081900000001')->json('data');

        Product::where('sku_code', $sku)->firstOrFail()->update(['admin_fee_cents' => 200000]);

        $payload = [
            'sku_code' => $sku,
            'customer_number' => '081900000001',
            'amount' => 2345600,
            'inquiry_id' => $inquiry['id'],
        ];
        $headers = ['Idempotency-Key' => 'sandbox-dana-open', 'X-Pin-Token' => 'sandbox-dana-pin'];
        foreach ([999900, 1000000100, 1000001] as $invalid) {
            $this->postJson('/api/v1/transactions', array_replace($payload, ['amount' => $invalid]), $headers)
                ->assertUnprocessable()
                ->assertJsonPath('error_code', 'OPEN_AMOUNT_OUT_OF_RANGE');
        }
        $this->postJson('/api/v1/transactions', array_replace($payload, ['customer_number' => '081900000003']), $headers)
            ->assertUnprocessable()
            ->assertJsonPath('error_code', 'INQUIRY_REQUIRED');
        $this->assertDatabaseCount('wallet_mutations', 0);
        $id = $this->postJson('/api/v1/transactions', $payload, $headers)
            ->assertCreated()
            ->assertJsonPath('data.amount', 2345600)
            ->assertJsonPath('data.sell_price', 2495600)
            ->json('data.id');

        $transaction = Transaction::sole();
        (new ProcessTransactionJob($transaction))->handle(app(PpobService::class), app(TransactionService::class));
        $this->getJson("/api/v1/transactions/{$id}")
            ->assertOk()
            ->assertJsonPath('data.status', Transaction::STATUS_SUCCESS);
        $this->postJson('/api/v1/transactions', $payload, $headers)
            ->assertConflict()
            ->assertJsonPath('data.data.id', $id);
        $this->assertDatabaseCount('wallet_mutations', 1);
        $this->assertSame(7504400, $wallet->fresh()->balance_cents->toCents());
        Http::assertNothingSent();
    }

    public function test_all_active_sandbox_products_support_the_five_checkout_scenarios(): void
    {
        config(['ppob.sandbox.enabled' => true]);
        $this->seed(SandboxSeeder::class);
        Http::preventStrayRequests();
        Queue::fake();

        $user = User::create([
            'name' => 'Sandbox matrix customer',
            'phone' => '081380312009',
            'is_active' => true,
            'user_tier_id' => UserTier::where('name', 'end_user')->value('id'),
        ]);
        $wallet = Wallet::create(['user_id' => $user->id, 'balance_cents' => 1000000000]);
        Sanctum::actingAs($user);
        $ppob = app(PpobService::class);
        $transactionService = app(TransactionService::class);

        $products = $this->getJson('/api/v1/products/sandbox-scenarios')
            ->assertOk()
            ->assertJsonPath('data.profile', 'development')
            ->assertJsonCount(8, 'data.products')
            ->json('data.products');

        foreach ($products as $product) {
            $this->assertSame(['success', 'failed', 'pending', 'callback_failed', 'callback_success'], array_keys($product['scenarios']));
            foreach ($product['scenarios'] as $scenario => $customerNumber) {
                $key = $product['sku_code'].'-'.$scenario;
                $payload = ['sku_code' => $product['sku_code'], 'customer_number' => $customerNumber];
                if ($product['requires_inquiry']) {
                    $inquiry = $this->postJson('/api/v1/inquiry', $payload)->assertOk()->json('data');
                    $payload += ['inquiry_id' => $inquiry['id'], 'amount' => $inquiry['amount']];
                }
                PinVerificationToken::create([
                    'user_id' => $user->id, 'token' => $key, 'purpose' => 'transaction', 'expires_at' => now()->addMinutes(5),
                ]);
                $balanceBefore = $wallet->fresh()->balance_cents->toCents();
                $id = $this->postJson('/api/v1/transactions', $payload, [
                    'Idempotency-Key' => $key, 'X-Pin-Token' => $key,
                ])->assertCreated()->json('data.id');

                $transaction = Transaction::findOrFail($id);
                (new ProcessTransactionJob($transaction))->handle($ppob, $transactionService);
                $initialStatus = match ($scenario) {
                    'success' => Transaction::STATUS_SUCCESS,
                    'failed' => Transaction::STATUS_FAILED,
                    default => Transaction::STATUS_PROCESSING,
                };
                $this->assertSame($initialStatus, $transaction->fresh()->status, $key);

                $callback = Queue::pushed(CheckTransactionStatusJob::class, fn ($job) => $job->transaction->id === $id);
                if (str_starts_with($scenario, 'callback_')) {
                    $this->assertCount(1, $callback, $key);
                    $job = $callback->sole();
                    $this->assertSame(SandboxDriver::QUEUE, $job->queue);
                    $this->assertTrue($job->sandboxCallback);
                    $this->assertSame('pending', $ppob->checkStatus($transaction->product, (string) $id, $transaction->supplier)['status']);
                    $job->handle($ppob, $transactionService);
                    $job->handle($ppob, $transactionService);
                } else {
                    $this->assertCount(0, $callback, $key);
                }

                $refunded = in_array($scenario, ['failed', 'callback_failed'], true);
                $finalStatus = $refunded ? Transaction::STATUS_FAILED
                    : ($scenario === 'pending' ? Transaction::STATUS_PROCESSING : Transaction::STATUS_SUCCESS);
                $this->getJson('/api/v1/transactions/'.$id)->assertOk()->assertJsonPath('data.status', $finalStatus);
                $this->assertSame($refunded ? $balanceBefore : $balanceBefore - $transaction->sell_price_cents->toCents(), $wallet->fresh()->balance_cents->toCents(), $key);
                $this->assertSame($refunded ? 1 : 0, WalletMutation::where('reference_id', $id)->where('reference_type', WalletMutation::REF_REFUND)->count(), $key);
            }
        }

        Http::assertNothingSent();
    }

    public function test_sandbox_scenarios_are_hidden_when_development_mode_is_off(): void
    {
        config(['ppob.sandbox.enabled' => false]);
        Sanctum::actingAs(new User);

        $this->getJson('/api/v1/products/sandbox-scenarios')->assertNotFound();
    }

    public function test_admin_v2_links_development_supplier_to_product_scenarios(): void
    {
        config(['ppob.sandbox.enabled' => true]);
        $this->seed(SandboxSeeder::class);
        $admin = Admin::create([
            'name' => 'Development Admin', 'email' => 'development-admin@test.example',
            'password' => 'password', 'role' => AdminRole::SUPER_ADMIN, 'is_active' => true,
        ]);
        $this->actingAs($admin, 'admin')->withSession(['admin_2fa_verified' => true]);

        $this->get(route('admin.v2.providers.index'))
            ->assertOk()
            ->assertSee(route('admin.v2.products.index').'#development-scenarios', false);
        $this->get(route('admin.v2.products.index'))
            ->assertOk()
            ->assertSee('Nomor dan ID uji Flutter')
            ->assertSee('9900000000000005');
    }

    public function test_sandbox_seeding_is_rejected_in_production(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        config(['ppob.sandbox.enabled' => true]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('FillBill Sandbox requires');
        (new SandboxSeeder)->run();
    }
}
