<?php

namespace Tests\Feature\Admin;

use App\Domain\Admin\Enums\AdminRole;
use App\Domain\Admin\Models\Admin;
use App\Domain\Admin\Models\AdminAuditLog;
use App\Domain\Auth\Models\User;
use App\Domain\Auth\Models\UserTier;
use App\Domain\Notification\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminUserPhoneUpdateTest extends TestCase
{
    use RefreshDatabase;

    private function makeAdmin(): Admin
    {
        return Admin::create([
            'name' => 'Super Admin',
            'email' => 'superadmin@fillbill.test',
            'password' => 'SecretPass123!',
            'role' => AdminRole::SUPER_ADMIN,
            'is_active' => true,
        ]);
    }

    private function makeUser(string $phone, string $name = 'User Test'): User
    {
        $tier = UserTier::query()->firstOrCreate(
            ['name' => 'end_user'],
            ['label' => 'End User']
        );

        return User::query()->create([
            'user_tier_id' => $tier->id,
            'name' => $name,
            'phone' => $phone,
            'is_active' => true,
            'is_verified' => true,
        ]);
    }

    public function test_admin_can_update_user_phone_via_v2_and_revokes_tokens_and_logs_audit(): void
    {
        $admin = $this->makeAdmin();
        $user = $this->makeUser('081400000004', 'Budi Pelanggan');
        $user->createToken('mobile-device');
        $this->assertSame(1, $user->tokens()->count());

        $response = $this->actingAs($admin, 'admin')
            ->from(route('admin.v2.users.show', $user))
            ->post(route('admin.v2.users.phone.update', $user), [
                'phone' => '+62 815-9988-7766',
                'reason' => 'Kartu SIM lama mati, verifikasi CS selesai',
            ]);

        $response->assertRedirect(route('admin.v2.users.show', $user))
            ->assertSessionHas('success');

        $user->refresh();
        $this->assertSame('081599887766', $user->phone);
        $this->assertSame(0, $user->tokens()->count());

        $this->assertDatabaseHas('admin_audit_logs', [
            'admin_id' => $admin->id,
            'action' => 'user.phone_updated',
            'target_type' => 'User',
            'target_id' => $user->id,
            'reason' => 'Kartu SIM lama mati, verifikasi CS selesai',
        ]);

        $audit = AdminAuditLog::where('action', 'user.phone_updated')->firstOrFail();
        $this->assertSame('081400000004', $audit->changes['phone']['old'] ?? null);
        $this->assertSame('081599887766', $audit->changes['phone']['new'] ?? null);

        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $user->id,
            'category' => UserNotification::CATEGORY_NOTIFICATION,
            'type' => UserNotification::TYPE_SECURITY,
        ]);
    }

    public function test_admin_can_update_user_phone_via_v1_and_rejects_duplicate_across_formats(): void
    {
        $admin = $this->makeAdmin();
        $userA = $this->makeUser('081200000001', 'User A');
        $this->makeUser('+6281300000002', 'User B');

        // Reject duplicate even when formatted differently (+62 vs 08)
        $dupResponse = $this->actingAs($admin, 'admin')
            ->from(route('admin.users.show', $userA))
            ->post(route('admin.users.phone.update', $userA), [
                'phone' => '0813-0000-0002',
                'reason' => 'Uji bentrok lintas format',
            ]);

        $dupResponse->assertRedirect(route('admin.users.show', $userA))
            ->assertSessionHasErrors('phone');
        $this->assertSame('081200000001', $userA->fresh()->phone);

        // Reject missing reason
        $missingReason = $this->actingAs($admin, 'admin')
            ->from(route('admin.users.show', $userA))
            ->post(route('admin.users.phone.update', $userA), [
                'phone' => '081912345678',
                'reason' => 'abc',
            ]);

        $missingReason->assertSessionHasErrors('reason');

        // Valid update via V1
        $okResponse = $this->actingAs($admin, 'admin')
            ->from(route('admin.users.show', $userA))
            ->post(route('admin.users.phone.update', $userA), [
                'phone' => '081912345678',
                'reason' => 'Pergantian nomor terverifikasi CS',
            ]);

        $okResponse->assertRedirect(route('admin.users.show', $userA))
            ->assertSessionHas('success');
        $this->assertSame('081912345678', $userA->fresh()->phone);
    }

    public function test_v1_and_v2_user_detail_pages_render_update_phone_button(): void
    {
        $admin = $this->makeAdmin();
        $user = $this->makeUser('081400000004');

        $this->actingAs($admin, 'admin')
            ->get(route('admin.v2.users.show', $user))
            ->assertOk()
            ->assertSee('Ubah Nomor HP Pengguna');

        $this->actingAs($admin, 'admin')
            ->get(route('admin.users.show', $user))
            ->assertOk()
            ->assertSee('Ubah No. HP');
    }
}
