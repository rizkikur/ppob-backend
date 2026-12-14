<?php

namespace Tests\Feature\Transaction;

use App\Domain\Auth\Models\User;
use App\Domain\Auth\Models\UserTier;
use App\Domain\Ppob\Services\PpobService;
use App\Domain\Product\Models\Product;
use App\Domain\Product\Models\ProductCategory;
use App\Domain\Product\Models\Provider;
use App\Domain\Security\Models\PinVerificationToken;
use App\Domain\Transaction\Jobs\ProcessTransactionJob;
use App\Domain\Transaction\Models\Transaction;
use App\Domain\Transaction\Services\TransactionService;
use App\Domain\Wallet\Models\Wallet;
use App\Domain\Wallet\Models\WalletMutation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\WorkerOptions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

class TransactionFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $tier = UserTier::firstOrCreate(
            ['name' => 'end_user'],
            ['label' => 'Pengguna Akhir', 'description' => 'Pelanggan regular']
        );

        $this->user = User::create([
            'user_tier_id' => $tier->id,
            'name' => 'Flow User',
            'phone' => '081299990005',
            'email' => 'flowuser@example.com',
            'role' => 'user',
            'is_active' => true,
            'is_verified' => true,
        ]);

        Wallet::create([
            'user_id' => $this->user->id,
            'balance_cents' => 50000000,
        ]);

        $category = ProductCategory::create([
            'name' => 'Pulsa',
            'code' => 'pulsa',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $provider = Provider::create([
            'name' => 'Telkomsel',
            'code' => 'telkomsel',
            'driver' => 'PlnDriver',
            'queue_name' => 'supplier_telkomsel',
            'is_active' => true,
        ]);

        $this->product = Product::create([
            'provider_id' => $provider->id,
            'category_id' => $category->id,
            'sku_code' => 'TLS-5000',
            'name' => 'Pulsa Telkomsel 5.000',
            'product_type' => Product::TYPE_PREPAID,
            'base_price_cents' => 550000,
            'admin_fee_cents' => 0,
            'is_active' => true,
        ]);
    }

    private function createPinToken(User $user): string
    {
        $token = Str::random(40);
        PinVerificationToken::create([
            'user_id' => $user->id,
            'token' => $token,
            'purpose' => 'transaction',
            'expires_at' => now()->addMinutes(5),
        ]);

        return $token;
    }

    public function test_create_transaction_and_view_detail(): void
    {
        Queue::fake();

        Sanctum::actingAs($this->user);
        $pinToken = $this->createPinToken($this->user);

        $response = $this->withHeaders([
            'Idempotency-Key' => 'IDEMP-'.Str::uuid(),
            'X-Pin-Token' => $pinToken,
        ])->postJson('/transactions', [
            'sku_code' => $this->product->sku_code,
            'customer_number' => '081234567890',
        ]);

        $response->assertStatus(201);
        $txId = $response->json('data.id');

        Queue::assertPushed(ProcessTransactionJob::class);

        // GET /transactions/{id}
        $detailResponse = $this->getJson("/transactions/{$txId}");
        $detailResponse->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'id' => $txId,
                    'customer_number' => '081234567890',
                    'amount' => 550000,
                    'sell_price' => 550000,
                    'status' => 'pending',
                    'product' => [
                        'sku_code' => 'TLS-5000',
                        'name' => 'Pulsa Telkomsel 5.000',
                    ],
                ],
            ]);
    }

    public function test_order_recovers_from_an_uncertain_queue_ack_without_a_second_payment(): void
    {
        $dispatcher = Bus::getFacadeRoot();
        $firstJob = null;
        Bus::shouldReceive('dispatch')->once()->andReturnUsing(function (ProcessTransactionJob $job) use (&$firstJob): never {
            $firstJob = $job;
            throw new RuntimeException('Queue acknowledgement lost');
        });
        Sanctum::actingAs($this->user);

        $response = $this->withHeaders([
            'Idempotency-Key' => 'IDEMP-'.Str::uuid(),
            'X-Pin-Token' => $this->createPinToken($this->user),
        ])->postJson('/transactions', [
            'sku_code' => $this->product->sku_code,
            'customer_number' => '081234567890',
        ])->assertCreated();
        $transactionId = $response->json('data.id');

        $this->assertInstanceOf(ProcessTransactionJob::class, $firstJob);
        $this->assertDatabaseHas('transactions', ['id' => $transactionId, 'status' => Transaction::STATUS_PENDING]);
        $this->assertDatabaseHas('wallets', ['user_id' => $this->user->id, 'balance_cents' => 49450000]);
        $this->assertDatabaseHas('transaction_dispatch_outbox', ['transaction_id' => $transactionId, 'queue' => 'supplier_telkomsel']);

        Bus::swap($dispatcher);
        Queue::fake([ProcessTransactionJob::class]);
        $this->artisan('ppob:transactions:publish-outbox')->assertSuccessful();
        Queue::assertNothingPushed();

        $this->travel(61)->seconds();
        $this->artisan('ppob:transactions:publish-outbox')->assertSuccessful();
        $this->artisan('ppob:transactions:publish-outbox')->assertSuccessful();
        Queue::assertPushedOn('supplier_telkomsel', ProcessTransactionJob::class);
        Queue::assertPushedTimes(ProcessTransactionJob::class, 1);
        $this->assertDatabaseHas('transaction_dispatch_outbox', ['transaction_id' => $transactionId, 'publish_count' => 1]);

        $this->mock(PpobService::class)
            ->shouldReceive('pay')->once()->andReturn(['status' => 'success', 'provider_ref' => 'SUPPLIER-TEST']);
        $retriedJob = Queue::pushed(ProcessTransactionJob::class)->sole();
        app()->call([$firstJob, 'handle']);
        app()->call([$retriedJob, 'handle']);

        $this->assertDatabaseHas('transactions', ['id' => $transactionId, 'status' => Transaction::STATUS_SUCCESS]);
        $this->assertDatabaseMissing('transaction_dispatch_outbox', ['transaction_id' => $transactionId]);
        $this->assertSame(1, WalletMutation::where('reference_type', WalletMutation::REF_TRANSACTION)
            ->where('reference_id', $transactionId)->count());
    }

    public function test_order_is_republished_if_an_acknowledged_job_is_lost_before_worker_claim(): void
    {
        config(['queue.default' => 'database']);
        Sanctum::actingAs($this->user);
        $queue = 'supplier_telkomsel';
        $transactionId = $this->withHeaders([
            'Idempotency-Key' => 'IDEMP-'.Str::uuid(),
            'X-Pin-Token' => $this->createPinToken($this->user),
        ])->postJson('/transactions', [
            'sku_code' => $this->product->sku_code,
            'customer_number' => '081234567890',
        ])->assertCreated()->json('data.id');

        $this->assertDatabaseCount('jobs', 1);
        $this->assertDatabaseHas('transaction_dispatch_outbox', [
            'transaction_id' => $transactionId, 'queue' => $queue, 'publish_count' => 1,
        ]);
        $this->assertNotNull(DB::table('transaction_dispatch_outbox')->where('transaction_id', $transactionId)->value('published_at'));
        $this->assertSame(1, DB::table('jobs')->where('queue', $queue)->delete());

        $this->travel(4)->minutes();
        $this->artisan('ppob:transactions:publish-outbox')->assertSuccessful();
        $this->assertDatabaseCount('jobs', 0);

        $this->travel(61)->seconds();
        $this->artisan('ppob:transactions:publish-outbox')->assertSuccessful();
        $this->artisan('ppob:transactions:publish-outbox')->assertSuccessful();
        $this->assertDatabaseCount('jobs', 1);
        $this->assertDatabaseHas('jobs', ['queue' => $queue]);
        $this->assertDatabaseHas('transaction_dispatch_outbox', ['transaction_id' => $transactionId, 'publish_count' => 2]);

        Bus::dispatch((new ProcessTransactionJob(Transaction::findOrFail($transactionId)))->onQueue($queue));
        $this->mock(PpobService::class)->shouldReceive('pay')->once()
            ->andReturnUsing(function () use ($transactionId): array {
                $this->assertDatabaseHas('transactions', ['id' => $transactionId, 'status' => Transaction::STATUS_PROCESSING]);
                $this->assertDatabaseMissing('transaction_dispatch_outbox', ['transaction_id' => $transactionId]);

                return ['status' => 'success', 'provider_ref' => 'SUPPLIER-RECOVERED'];
            });

        $worker = app('queue.worker');
        $worker->runNextJob('database', $queue, new WorkerOptions(sleep: 0));
        $worker->runNextJob('database', $queue, new WorkerOptions(sleep: 0));

        $this->assertDatabaseHas('transactions', ['id' => $transactionId, 'status' => Transaction::STATUS_SUCCESS]);
        $this->assertDatabaseHas('wallets', ['user_id' => $this->user->id, 'balance_cents' => 49450000]);
        $this->assertSame(1, WalletMutation::where('reference_type', WalletMutation::REF_TRANSACTION)
            ->where('reference_id', $transactionId)->count());
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('failed_jobs', 0);
    }

    public function test_order_rollback_also_rolls_back_debit_and_dispatch_outbox(): void
    {
        Queue::fake();

        try {
            DB::transaction(function () {
                $transaction = app(TransactionService::class)->create($this->user, $this->product, '081234567890');
                $this->assertDatabaseHas('transaction_dispatch_outbox', ['transaction_id' => $transaction->id]);
                Queue::assertNothingPushed();
                throw new RuntimeException('Rollback order');
            });
        } catch (RuntimeException $exception) {
            $this->assertSame('Rollback order', $exception->getMessage());
        }

        $this->assertDatabaseCount('transactions', 0);
        $this->assertDatabaseCount('wallet_mutations', 0);
        $this->assertDatabaseCount('transaction_dispatch_outbox', 0);
        $this->assertDatabaseHas('wallets', ['user_id' => $this->user->id, 'balance_cents' => 50000000]);
        Queue::assertNothingPushed();
    }

    public function test_list_transactions_history_with_status_filter(): void
    {
        Sanctum::actingAs($this->user);

        // Buat 3 transaksi: 2 success, 1 pending
        Transaction::create([
            'user_id' => $this->user->id,
            'product_id' => $this->product->id,
            'customer_number' => '081234567891',
            'amount_cents' => 550000,
            'sell_price_cents' => 550000,
            'status' => Transaction::STATUS_SUCCESS,
            'idempotency_key' => 'TX-01',
        ]);

        Transaction::create([
            'user_id' => $this->user->id,
            'product_id' => $this->product->id,
            'customer_number' => '081234567892',
            'amount_cents' => 550000,
            'sell_price_cents' => 550000,
            'status' => Transaction::STATUS_SUCCESS,
            'idempotency_key' => 'TX-02',
        ]);

        Transaction::create([
            'user_id' => $this->user->id,
            'product_id' => $this->product->id,
            'customer_number' => '081234567893',
            'amount_cents' => 550000,
            'sell_price_cents' => 550000,
            'status' => Transaction::STATUS_PENDING,
            'idempotency_key' => 'TX-03',
        ]);

        // GET all
        $allResponse = $this->getJson('/transactions');
        $allResponse->assertStatus(200);
        $this->assertCount(3, $allResponse->json('data'));

        // GET filtered by status=success
        $filteredResponse = $this->getJson('/transactions?status=success');
        $filteredResponse->assertStatus(200);
        $this->assertCount(2, $filteredResponse->json('data'));

        // GET filtered by status=pending
        $pendingResponse = $this->getJson('/transactions?status=pending');
        $pendingResponse->assertStatus(200);
        $this->assertCount(1, $pendingResponse->json('data'));
    }

    public function test_history_cursor_returns_changes_after_a_server_snapshot(): void
    {
        Sanctum::actingAs($this->user);
        $this->freezeSecond();
        $emptyHistory = $this->getJson('/transactions')->assertOk();
        $cursor = $emptyHistory->json('meta.sync_cursor');
        $this->assertSame(now()->subSeconds(2)->toISOString(), $cursor);

        $transaction = Transaction::create([
            'user_id' => $this->user->id,
            'product_id' => $this->product->id,
            'customer_number' => '081234567891',
            'amount_cents' => 550000,
            'sell_price_cents' => 550000,
            'status' => Transaction::STATUS_PENDING,
            'idempotency_key' => 'TX-CURSOR-01',
        ]);

        $this->getJson('/transactions?'.http_build_query(['updated_since' => $cursor]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $transaction->id);
    }

    public function test_cannot_view_other_users_transaction(): void
    {
        // Transaksi milik user A
        $tx = Transaction::create([
            'user_id' => $this->user->id,
            'product_id' => $this->product->id,
            'customer_number' => '081234567891',
            'amount_cents' => 550000,
            'sell_price_cents' => 550000,
            'status' => Transaction::STATUS_PENDING,
            'idempotency_key' => 'TX-USER-A',
        ]);

        // User B login
        $userB = User::create([
            'user_tier_id' => $this->user->user_tier_id,
            'name' => 'User B',
            'phone' => '081299990006',
            'email' => 'userbflow@example.com',
            'role' => 'user',
            'is_active' => true,
            'is_verified' => true,
        ]);
        Sanctum::actingAs($userB);

        $response = $this->getJson("/transactions/{$tx->id}");
        $response->assertStatus(404)
            ->assertJson([
                'success' => false,
                'error_code' => 'TRANSACTION_NOT_FOUND',
            ]);
    }

    public function test_inactive_product_rejected(): void
    {
        Sanctum::actingAs($this->user);
        $pinToken = $this->createPinToken($this->user);

        $this->product->update(['is_active' => false]);

        $response = $this->withHeaders([
            'Idempotency-Key' => 'IDEMP-'.Str::uuid(),
            'X-Pin-Token' => $pinToken,
        ])->postJson('/transactions', [
            'sku_code' => $this->product->sku_code,
            'customer_number' => '081234567890',
        ]);

        $response->assertStatus(422)
            ->assertJson([
                'success' => false,
                'error_code' => 'PRODUCT_INACTIVE',
            ]);
    }

    public function test_nonexistent_product_rejected(): void
    {
        Sanctum::actingAs($this->user);
        $pinToken = $this->createPinToken($this->user);

        $response = $this->withHeaders([
            'Idempotency-Key' => 'IDEMP-'.Str::uuid(),
            'X-Pin-Token' => $pinToken,
        ])->postJson('/transactions', [
            'sku_code' => 'SKU-TIDAK-ADA',
            'customer_number' => '081234567890',
        ]);

        $response->assertStatus(404)
            ->assertJson([
                'success' => false,
                'error_code' => 'PRODUCT_NOT_FOUND',
            ]);
    }

    public function test_fail_and_refund_guards_against_double_refund(): void
    {
        $service = app(TransactionService::class);
        $wallet = Wallet::where('user_id', $this->user->id)->first();
        $initialBalance = $wallet->balance_cents->toCents();

        $tx = Transaction::create([
            'user_id' => $this->user->id,
            'product_id' => $this->product->id,
            'customer_number' => '081234567890',
            'amount_cents' => 1050000,
            'sell_price_cents' => 1050000,
            'status' => Transaction::STATUS_PROCESSING,
            'idempotency_key' => 'TX-FAIL-REFUND-GUARD-1',
        ]);

        // Panggilan pertama failAndRefund: harus me-refund
        $service->failAndRefund($tx, 'Supplier down');
        $tx->refresh();
        $wallet->refresh();

        $this->assertEquals(Transaction::STATUS_FAILED, $tx->status);
        $this->assertEquals($initialBalance + 1050000, $wallet->balance_cents->toCents());
        $this->assertDatabaseCount('wallet_mutations', 1);

        // Panggilan kedua failAndRefund: TIDAK boleh me-refund lagi
        $service->failAndRefund($tx, 'Duplicate fail call');
        $wallet->refresh();

        $this->assertEquals($initialBalance + 1050000, $wallet->balance_cents->toCents());
        $this->assertDatabaseCount('wallet_mutations', 1);
    }

    public function test_fail_and_refund_does_not_refund_already_successful_transaction(): void
    {
        $service = app(TransactionService::class);
        $wallet = Wallet::where('user_id', $this->user->id)->first();
        $initialBalance = $wallet->balance_cents->toCents();

        $tx = Transaction::create([
            'user_id' => $this->user->id,
            'product_id' => $this->product->id,
            'customer_number' => '081234567890',
            'amount_cents' => 1050000,
            'sell_price_cents' => 1050000,
            'status' => Transaction::STATUS_SUCCESS,
            'provider_ref' => 'REF-SUCCESS-GUARD-1',
            'idempotency_key' => 'TX-FAIL-ON-SUCCESS',
        ]);

        // Coba failAndRefund pada transaksi yang sudah SUCCESS
        $service->failAndRefund($tx, 'Late failure attempt');
        $tx->refresh();
        $wallet->refresh();

        $this->assertEquals(Transaction::STATUS_SUCCESS, $tx->status);
        $this->assertEquals($initialBalance, $wallet->balance_cents->toCents());
        $this->assertDatabaseCount('wallet_mutations', 0);
    }
}
