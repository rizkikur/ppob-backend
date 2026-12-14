<?php

namespace Tests\Feature\Wallet;

use App\Domain\Auth\Models\User;
use App\Domain\Auth\Models\UserTier;
use App\Domain\Shared\ValueObjects\Money;
use App\Domain\Wallet\Models\ManualTopupDestination;
use App\Domain\Wallet\Models\TopupRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TopupIdempotencyTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private UserTier $tier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tier = UserTier::firstOrCreate(
            ['name' => 'end_user'],
            ['label' => 'Pengguna Akhir', 'description' => 'Pelanggan regular']
        );

        $this->user = User::create([
            'user_tier_id' => $this->tier->id,
            'name' => 'Idempotency User',
            'phone' => '081255556666',
            'email' => 'idempotency@example.com',
            'role' => 'user',
            'is_active' => true,
            'is_verified' => true,
        ]);
    }

    /**
     * Endpoint topup wajib menyertakan header Idempotency-Key.
     */
    public function test_topup_requires_idempotency_key_header(): void
    {
        Sanctum::actingAs($this->user);

        $response = $this->postJson('/wallet/topup', [
            'amount' => 5000000,
            'method' => 'manual_transfer',
        ]);

        $response->assertStatus(422)
            ->assertJson([
                'success' => false,
                'error_code' => 'IDEMPOTENCY_KEY_REQUIRED',
            ]);
    }

    /**
     * Idempotency-Key melebihi 100 karakter ditolak dengan VALIDATION_ERROR.
     */
    public function test_topup_rejects_idempotency_key_exceeding_100_chars(): void
    {
        Sanctum::actingAs($this->user);

        $tooLongKey = str_repeat('a', 101);

        $response = $this->withHeader('Idempotency-Key', $tooLongKey)
            ->postJson('/wallet/topup', [
                'amount' => 5000000,
                'method' => 'manual_transfer',
            ]);

        $response->assertStatus(422)
            ->assertJson([
                'success' => false,
                'error_code' => 'VALIDATION_ERROR',
            ]);
    }

    /**
     * Request kedua dengan Idempotency-Key yang sama mengembalikan HTTP 409 dan data transaksi pertama.
     */
    public function test_duplicate_idempotency_key_returns_409_and_identical_data(): void
    {
        Sanctum::actingAs($this->user);

        $key = 'UNIQUE-IDEMP-KEY-999';

        // Request pertama: Berhasil (201 Created)
        $firstResponse = $this->withHeader('Idempotency-Key', $key)
            ->postJson('/wallet/topup', [
                'amount' => 7500000, // Rp 75.000,00
                'method' => 'manual_transfer',
            ]);

        $firstResponse->assertStatus(201);
        $topupId = $firstResponse->json('data.id');
        $this->assertNotNull($topupId);

        // Hanya 1 record dibuat di database
        $this->assertEquals(1, TopupRequest::where('user_id', $this->user->id)->count());

        // Request kedua dengan key yang sama persis: Ditolak dengan 409 IDEMPOTENCY_CONFLICT
        $secondResponse = $this->withHeader('Idempotency-Key', $key)
            ->postJson('/wallet/topup', [
                'amount' => 7500000,
                'method' => 'manual_transfer',
            ]);

        $secondResponse->assertStatus(409)
            ->assertJson([
                'success' => false,
                'error_code' => 'IDEMPOTENCY_CONFLICT',
            ]);

        // Memastikan data yang dikembalikan pada response 409 memuat data asli request pertama
        $secondResponseData = $secondResponse->json('data');
        $this->assertNotNull($secondResponseData);
        $this->assertEquals($firstResponse->json(), $secondResponseData);

        // Pastikan tabel topup_requests tetap hanya memiliki 1 baris (tidak ada duplikasi)
        $this->assertEquals(1, TopupRequest::where('user_id', $this->user->id)->count());
    }

    public function test_topup_detail_returns_current_status_only_for_its_owner(): void
    {
        Sanctum::actingAs($this->user);
        $topup = TopupRequest::create([
            'user_id' => $this->user->id,
            'amount_cents' => Money::fromCents(5000000),
            'method' => 'manual_transfer',
            'status' => TopupRequest::STATUS_PENDING,
        ]);

        $this->getJson("/wallet/topup/{$topup->id}")
            ->assertOk()
            ->assertJsonPath('data.status', TopupRequest::STATUS_PENDING)
            ->assertJsonPath('data.transfer_destination', null);

        $topup->update(['status' => TopupRequest::STATUS_PAID]);
        $this->getJson("/wallet/topup/{$topup->id}")
            ->assertOk()
            ->assertJsonPath('data.status', TopupRequest::STATUS_PAID);

        $other = $this->user->replicate();
        $other->phone = '081255556667';
        $other->email = 'another-topup-user@example.com';
        $other->save();
        Sanctum::actingAs($other);
        $this->getJson("/wallet/topup/{$topup->id}")->assertNotFound();
    }

    public function test_manual_topup_keeps_its_original_transfer_destination(): void
    {
        Sanctum::actingAs($this->user);
        $destination = [
            'bank_name' => 'Test Bank',
            'account_number' => '0000000001',
            'account_name' => 'Test Recipient',
        ];
        config(['ppob.manual_topup_destination' => $destination]);

        $created = $this->withHeader('Idempotency-Key', 'manual-destination')
            ->postJson('/wallet/topup', [
                'amount' => 5000000,
                'method' => 'manual_transfer',
            ])
            ->assertCreated()
            ->assertJsonPath('data.transfer_destination', $destination);

        $updatedDestination = [...$destination, 'account_number' => '0000000002'];
        ManualTopupDestination::query()->forceCreate([
            'id' => ManualTopupDestination::ACTIVE_ID,
            ...$updatedDestination,
        ]);
        $this->getJson('/wallet/channels')->assertOk()->assertJsonFragment([
            'account_number' => $updatedDestination['account_number'],
        ]);
        $this->withHeader('Idempotency-Key', 'manual-destination-updated')
            ->postJson('/wallet/topup', ['amount' => 5000000, 'method' => 'manual_transfer'])
            ->assertCreated()
            ->assertJsonPath('data.transfer_destination', $updatedDestination);

        $topupId = $created->json('data.id');
        $this->getJson("/wallet/topup/{$topupId}")
            ->assertOk()
            ->assertJsonPath('data.transfer_destination', $destination);
    }
}
