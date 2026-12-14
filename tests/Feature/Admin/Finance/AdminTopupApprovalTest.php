<?php

namespace Tests\Feature\Admin\Finance;

use App\Domain\Admin\Enums\AdminRole;
use App\Domain\Admin\Models\Admin;
use App\Domain\Auth\Models\User;
use App\Domain\Auth\Models\UserTier;
use App\Domain\Shared\Exceptions\BusinessException;
use App\Domain\Shared\ValueObjects\Money;
use App\Domain\Wallet\Models\TopupRequest;
use App\Domain\Wallet\Models\Wallet;
use App\Domain\Wallet\Models\WalletMutation;
use App\Domain\Wallet\Services\TopupService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminTopupApprovalTest extends TestCase
{
    use RefreshDatabase;

    private Admin $financeAdmin;

    private Admin $opsAdmin;

    private User $user;

    private TopupRequest $topup;

    protected function setUp(): void
    {
        parent::setUp();

        $this->financeAdmin = Admin::create([
            'name' => 'Finance Officer',
            'email' => 'finance@ppob.test',
            'password' => Hash::make('password123'),
            'role' => AdminRole::FINANCE_ADMIN,
            'is_active' => true,
        ]);

        $this->opsAdmin = Admin::create([
            'name' => 'Ops Officer',
            'email' => 'ops@ppob.test',
            'password' => Hash::make('password123'),
            'role' => AdminRole::OPS_ADMIN,
            'is_active' => true,
        ]);

        $tier = UserTier::firstOrCreate(
            ['name' => 'regular'],
            ['label' => 'Regular', 'description' => 'Pengguna Regular']
        );

        $this->user = User::create([
            'user_tier_id' => $tier->id,
            'name' => 'Pelanggan Setia',
            'email' => 'user@ppob.test',
            'phone' => '08123456789',
            'password' => Hash::make('secret'),
            'role' => 'user',
            'is_active' => true,
        ]);

        Wallet::create([
            'user_id' => $this->user->id,
            'balance_cents' => 10000000, // 100.000 IDR
        ]);

        $this->topup = TopupRequest::create([
            'user_id' => $this->user->id,
            'amount_cents' => 25000000, // 250.000 IDR
            'method' => 'manual_transfer',
            'payment_gateway' => 'bca_manual',
            'status' => TopupRequest::STATUS_PENDING,
        ]);
    }

    public function test_ops_admin_cannot_access_finance_topups(): void
    {
        $this->actingAs($this->opsAdmin, 'admin');

        $response = $this->get('/admin/finance/topups');
        $response->assertForbidden();
    }

    public function test_finance_admin_can_view_topup_requests_and_metrics(): void
    {
        $this->actingAs($this->financeAdmin, 'admin');

        $response = $this->get('/admin/finance/topups');
        $response->assertOk()
            ->assertSee('Pelanggan Setia')
            ->assertSee('250.000');

        $this->get(route('admin.finance.topups.index', ['search' => $this->topup->id]))
            ->assertOk()
            ->assertSee(route('admin.finance.topups.show', $this->topup));
    }

    public function test_approving_topup_requires_password_confirmation(): void
    {
        $this->actingAs($this->financeAdmin, 'admin');

        $response = $this->post("/admin/finance/topups/{$this->topup->id}/approve");
        $response->assertSessionHasErrors('admin_password');
    }

    public function test_confirmed_admin_can_approve_topup_and_credits_wallet(): void
    {
        $this->actingAs($this->financeAdmin, 'admin');

        // Confirm password
        $this->post('/admin/confirm-password', ['password' => 'password123']);

        $response = $this->post("/admin/finance/topups/{$this->topup->id}/approve", [
            'notes' => 'Transfer mutasi BCA telah sesuai nominal',
            'admin_password' => 'password123',
        ]);

        $response->assertSessionHas('success');

        $this->topup->refresh();
        $this->assertEquals(TopupRequest::STATUS_PAID, $this->topup->status);
        $this->assertEquals($this->financeAdmin->id, $this->topup->confirmed_by);
        $this->assertNotNull($this->topup->paid_at);

        // Wallet credited: 100.000 + 250.000 = 350.000 IDR (35.000.000 cents)
        $this->assertEquals(35000000, $this->user->wallet->fresh()->balance_cents->toCents());

        // Audit log created
        $this->assertDatabaseHas('admin_audit_logs', [
            'admin_id' => $this->financeAdmin->id,
            'action' => 'finance.topup_approved',
            'target_id' => (string) $this->topup->id,
        ]);

        $this->post(route('admin.finance.topups.approve', $this->topup), ['admin_password' => 'password123'])
            ->assertRedirect(route('admin.finance.topups.show', $this->topup));

        $this->assertSame(35000000, $this->user->wallet->fresh()->balance_cents->toCents());
        $this->assertSame(1, WalletMutation::query()
            ->where('reference_type', 'topup')
            ->where('reference_id', $this->topup->id)
            ->count());

        $this->get(route('admin.finance.topups.show', $this->topup))
            ->assertOk()
            ->assertSee('Saldo setelah mutasi')
            ->assertSee('Transfer mutasi BCA telah sesuai nominal')
            ->assertDontSee('Setujui dan tambah saldo');
    }

    public function test_v2_approval_submits_admin_password_credits_wallet_and_shows_success(): void
    {
        $this->actingAs($this->financeAdmin, 'admin')
            ->withSession(['admin_2fa_verified' => true]);

        $showUrl = route('admin.v2.finance.topups.show', $this->topup);
        $this->get($showUrl)
            ->assertOk()
            ->assertSee('name="admin_password"', false)
            ->assertSee('Setujui &amp; Tambah Saldo', false);

        $this->post(route('admin.v2.finance.topups.approve', $this->topup), [
            'admin_password' => 'password123',
        ])->assertRedirect($showUrl)->assertSessionHas('success');

        $this->assertSame(TopupRequest::STATUS_PAID, $this->topup->fresh()->status);
        $this->assertSame(35000000, $this->user->wallet->fresh()->balance_cents->toCents());
        $this->get($showUrl)->assertOk()->assertSee('Top-up sudah disetujui.');
    }

    public function test_confirmed_admin_can_reject_topup_with_reason(): void
    {
        $this->actingAs($this->financeAdmin, 'admin');

        $this->post('/admin/confirm-password', ['password' => 'password123']);

        $response = $this->post("/admin/finance/topups/{$this->topup->id}/reject", [
            'reason' => 'Bukti struk palsu dan tidak ada mutasi bank masuk',
        ]);

        $response->assertSessionHas('success');

        $this->topup->refresh();
        $this->assertEquals(TopupRequest::STATUS_FAILED, $this->topup->status);
        $this->assertEquals($this->financeAdmin->id, $this->topup->confirmed_by);

        // Wallet saldo tetap tidak berubah
        $this->assertEquals(10000000, $this->user->wallet->fresh()->balance_cents->toCents());

        $this->assertDatabaseHas('admin_audit_logs', [
            'admin_id' => $this->financeAdmin->id,
            'action' => 'finance.topup_rejected',
            'reason' => 'Penolakan tiket topup #'.$this->topup->id.': Bukti struk palsu dan tidak ada mutasi bank masuk',
        ]);
    }

    public function test_payment_gateway_topup_cannot_be_approved_or_rejected_manually(): void
    {
        $this->topup->update(['method' => 'payment_gateway', 'payment_gateway' => 'midtrans']);
        $this->actingAs($this->financeAdmin, 'admin');
        $this->post('/admin/confirm-password', ['password' => 'password123']);

        $this->get(route('admin.finance.topups.show', $this->topup))
            ->assertOk()
            ->assertSee('Saldo ditambahkan setelah gateway mengonfirmasi pembayaran.')
            ->assertDontSee('Setujui dan tambah saldo');

        $this->post(route('admin.finance.topups.approve', $this->topup), ['admin_password' => 'password123'])->assertSessionHas('error');
        $this->post(route('admin.finance.topups.reject', $this->topup), ['reason' => 'Pembayaran belum masuk'])
            ->assertSessionHas('error');

        $this->assertSame(TopupRequest::STATUS_PENDING, $this->topup->fresh()->status);
        $this->assertSame(10000000, $this->user->wallet->fresh()->balance_cents->toCents());
    }

    public function test_manual_topup_generates_unique_code_1_to_99_and_enforces_pending_limit(): void
    {
        $topupService = app(TopupService::class);
        $amount = Money::fromCents(10000000); // Rp 100.000

        // Note: setUp() already created 1 pending manual topup for $this->user, so user can create 2 more (total 3)
        $first = $topupService->createTopup($this->user, $amount, 'manual_transfer');
        $second = $topupService->createTopup($this->user, $amount, 'manual_transfer');

        $this->assertGreaterThanOrEqual(1, $first->unique_code);
        $this->assertLessThanOrEqual(99, $first->unique_code);
        $this->assertSame(10000000 + ($first->unique_code * 100), $first->total_transfer_cents->toCents());
        $this->assertNotNull($first->expires_at);
        $this->assertNotSame($first->total_transfer_cents->toCents(), $second->total_transfer_cents->toCents());

        $this->expectException(BusinessException::class);
        $topupService->createTopup($this->user, $amount, 'manual_transfer');
    }

    public function test_user_can_upload_proof_and_admin_records_verified_amount_and_unique_code_revenue(): void
    {
        Storage::fake('local');

        $topupService = app(TopupService::class);
        $manualTopup = $topupService->createTopup(
            $this->user,
            Money::fromCents(10000000),
            'manual_transfer'
        );

        $this->actingAs($this->user, 'sanctum')
            ->postJson("/api/v1/wallet/topup/{$manualTopup->id}/proof", [
                'proof' => UploadedFile::fake()->image('bukti-bca.jpg', 400, 600),
            ])
            ->assertOk()
            ->assertJsonPath('data.has_proof', true);

        $manualTopup->refresh();
        $this->assertTrue($manualTopup->hasProof());
        Storage::disk('local')->assertExists($manualTopup->proof_path);

        $this->actingAs($this->financeAdmin, 'admin');
        $this->post('/admin/confirm-password', ['password' => 'password123']);

        $this->get(route('admin.finance.topups.proof', $manualTopup))->assertOk();

        $expectedRupiah = (int) round($manualTopup->expectedTransferCents() / 100);
        $this->post(route('admin.finance.topups.approve', $manualTopup), [
            'verified_amount_rupiah' => $expectedRupiah,
            'notes' => 'Sesuai mutasi BCA',
            'bank_received_at' => $manualTopup->created_at->copy()->timezone('Asia/Jakarta')->format('Y-m-d\TH:i:s'),
            'bank_transfer_reference' => 'BCA-APPROVAL-1',
            'admin_password' => 'password123',
        ])->assertSessionHas('success');

        $manualTopup->refresh();
        $this->assertSame(TopupRequest::STATUS_PAID, $manualTopup->status);
        $this->assertSame($manualTopup->expectedTransferCents(), $manualTopup->verified_amount_cents->toCents());
        $this->assertSame($manualTopup->unique_code * 100, $manualTopup->unique_code_revenue_cents->toCents());
        // Wallet hanya bertambah nominal pokok Rp 100.000 (100.000 + 100.000 = 200.000)
        $this->assertSame(20000000, $this->user->wallet->fresh()->balance_cents->toCents());
    }

    public function test_expired_manual_topup_requires_bank_verification(): void
    {
        $this->topup->update(['expires_at' => now()->subMinute()]);

        $this->actingAs($this->financeAdmin, 'admin');
        $this->post('/admin/confirm-password', ['password' => 'password123']);

        $this->post(route('admin.finance.topups.approve', $this->topup), ['admin_password' => 'password123'])
            ->assertSessionHas('error');

        $this->assertSame(TopupRequest::STATUS_PENDING, $this->topup->fresh()->status);
        $this->assertSame(10000000, $this->user->wallet->fresh()->balance_cents->toCents());
    }

    public function test_cutoff_and_proof_status_follow_server_time(): void
    {
        Storage::fake('local');
        $deadline = CarbonImmutable::parse('2026-12-11 23:30:00', 'Asia/Jakarta');
        $this->topup->update(['expires_at' => $deadline->setTimezone(config('app.timezone'))]);
        $this->actingAs($this->user, 'sanctum');
        $url = '/api/v1/wallet/topup/'.$this->topup->id;

        $this->travelTo($deadline->subSecond());
        $this->getJson($url)->assertOk()->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.transfer_window_closed', false);

        $this->travelTo($deadline);
        $this->getJson($url)->assertOk()->assertJsonPath('data.status', 'expired')
            ->assertJsonPath('data.transfer_window_closed', true)
            ->assertJsonPath('data.expires_at', '2026-12-11T16:30:00.000000Z')
            ->assertJsonPath('data.server_now', '2026-12-11T16:30:00.000000Z')
            ->assertJsonPath('data.can_upload_proof', true);

        $this->topup->update(['status' => TopupRequest::STATUS_EXPIRED]);
        $this->postJson($url.'/proof', ['proof' => UploadedFile::fake()->image('transfer.png')])
            ->assertOk()->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.transfer_window_closed', true)
            ->assertJsonPath('data.can_upload_proof', false);
    }

    public function test_finance_can_verify_an_on_time_transfer_after_expiry_and_reference_is_single_use(): void
    {
        $deadline = CarbonImmutable::parse('2026-12-11 23:30:00', 'Asia/Jakarta');
        $this->travelTo($deadline->addDay());
        $this->topup->forceFill([
            'created_at' => $deadline->subDay()->setTimezone(config('app.timezone')),
            'expires_at' => $deadline->setTimezone(config('app.timezone')),
            'status' => TopupRequest::STATUS_EXPIRED,
        ])->save();
        $this->actingAs($this->financeAdmin, 'admin');
        $this->withSession(['auth.password_confirmed_at' => now()->timestamp]);
        $approve = route('admin.finance.topups.approve', $this->topup);

        foreach ([$deadline, $deadline->addSecond()] as $index => $lateTime) {
            $late = $this->topup->replicate();
            $late->forceFill(['created_at' => $this->topup->created_at])->save();
            $this->post(route('admin.finance.topups.approve', $late), [
                'bank_received_at' => $lateTime->format('Y-m-d\TH:i:s'),
                'bank_transfer_reference' => "BANK-LATE-{$index}",
                'admin_password' => 'password123',
            ])->assertSessionHas('success');
            $this->assertTrue($late->fresh()->requiresReconciliation());
            $this->assertSame(TopupRequest::STATUS_PENDING, $late->fresh()->displayStatus(now()));
        }
        $this->assertSame(10000000, $this->user->wallet->fresh()->balance_cents->toCents());

        $onTime = [
            'bank_received_at' => $deadline->subSecond()->format('Y-m-d\TH:i:s'),
            'bank_transfer_reference' => 'BANK-MUTATION-01',
            'admin_password' => 'password123',
        ];
        $this->post($approve, $onTime)->assertSessionHas('success');
        $this->post($approve, $onTime)->assertSessionHas('success');
        $this->assertSame('2026-12-11T16:29:59.000000Z', $this->topup->fresh()->bank_received_at->toISOString());

        $other = $this->topup->fresh()->replicate(['bank_transfer_reference', 'bank_received_at', 'paid_at', 'confirmed_at', 'confirmed_by']);
        $other->status = TopupRequest::STATUS_EXPIRED;
        $other->forceFill(['created_at' => $this->topup->created_at])->save();
        $this->post(route('admin.finance.topups.approve', $other), [
            ...$onTime,
            'bank_transfer_reference' => 'bank-mutation-01',
        ])->assertSessionHas('error', 'Referensi mutasi bank sudah dipakai. Periksa kembali sebelum menyetujui tiket.');
        $this->assertSame(35000000, $this->user->wallet->fresh()->balance_cents->toCents());
    }
}
