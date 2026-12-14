<?php

namespace Tests\Feature\Admin\Finance;

use App\Domain\Admin\Enums\AdminRole;
use App\Domain\Admin\Models\Admin;
use App\Domain\Wallet\Models\ManualTopupDestination;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ManualTopupDestinationTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_manage_multiple_destinations_and_keep_one_active(): void
    {
        $admin = $this->signIn(AdminRole::SUPER_ADMIN);
        $first = [
            'bank_name' => 'Test Bank',
            'account_number' => '0000012345',
            'account_name' => 'Test Recipient',
        ];
        $second = [
            'bank_name' => 'Second Bank',
            'account_number' => '0000098765',
            'account_name' => 'Second Recipient',
        ];
        $indexUrl = route('admin.v2.finance.topup-destination.edit');

        $this->get($indexUrl)->assertOk()->assertSee('Daftar rekening')->assertSee('Tambah rekening');
        $storeUrl = route('admin.v2.finance.topup-destination.store');
        $this->from(route('admin.v2.finance.topup-destination.create'))
            ->post($storeUrl, [...$first, 'current_password' => 'wrong'])
            ->assertSessionHasErrors('current_password');
        $this->post($storeUrl, [...$first, 'current_password' => 'password123'])->assertRedirect($indexUrl);
        $firstDestination = ManualTopupDestination::query()->where('account_number', $first['account_number'])->firstOrFail();
        $this->assertTrue($firstDestination->is_active);

        $this->post($storeUrl, [...$second, 'current_password' => 'password123'])->assertRedirect($indexUrl);
        $secondDestination = ManualTopupDestination::query()->where('account_number', $second['account_number'])->firstOrFail();
        $this->assertFalse($secondDestination->is_active);
        $this->get($indexUrl)->assertOk()->assertSee('Test Bank')->assertSee('Second Bank');

        $updated = [...$second, 'bank_name' => 'Updated Bank', 'current_password' => 'password123'];
        $this->put(route('admin.v2.finance.topup-destination.update', $secondDestination), $updated)
            ->assertRedirect($indexUrl)->assertSessionHas('success');
        $this->post(route('admin.v2.finance.topup-destination.activate', $secondDestination), ['current_password' => 'password123'])
            ->assertRedirect($indexUrl);
        $this->assertFalse($firstDestination->fresh()->is_active);
        $this->assertTrue($secondDestination->fresh()->is_active);
        $this->assertSame('Updated Bank', ManualTopupDestination::current()['bank_name']);

        $this->delete(route('admin.v2.finance.topup-destination.destroy', $secondDestination), ['current_password' => 'password123'])
            ->assertRedirect($indexUrl);
        $this->assertDatabaseMissing('manual_topup_destinations', ['id' => $secondDestination->id]);
        $this->assertTrue($firstDestination->fresh()->is_active);
        $this->from($indexUrl)->delete(route('admin.v2.finance.topup-destination.destroy', $firstDestination), ['current_password' => 'password123'])
            ->assertRedirect($indexUrl)->assertSessionHasErrors('account');
        $this->assertDatabaseHas('manual_topup_destinations', ['id' => $firstDestination->id, 'is_active' => true]);

        $this->assertDatabaseHas('admin_audit_logs', [
            'admin_id' => $admin->id,
            'action' => 'finance.manual_topup_destination_created',
        ]);
        $this->assertDatabaseHas('admin_audit_logs', [
            'admin_id' => $admin->id,
            'action' => 'finance.manual_topup_destination_updated',
        ]);
        $this->assertDatabaseHas('admin_audit_logs', [
            'admin_id' => $admin->id,
            'action' => 'finance.manual_topup_destination_deleted',
        ]);
    }

    public function test_finance_can_view_but_cannot_update_and_ops_cannot_view(): void
    {
        $this->signIn(AdminRole::FINANCE_ADMIN);
        $indexUrl = route('admin.v2.finance.topup-destination.edit');
        $this->get($indexUrl)->assertOk()->assertDontSee('Tambah rekening');
        $this->post(route('admin.v2.finance.topup-destination.store'), [])->assertForbidden();
        $this->assertDatabaseEmpty('manual_topup_destinations');

        $this->signIn(AdminRole::OPS_ADMIN);
        $this->get(route('admin.v2.finance.topup-destination.edit'))->assertForbidden();
    }

    public function test_legacy_panel_can_still_update_the_active_destination(): void
    {
        $this->signIn(AdminRole::SUPER_ADMIN);
        $destination = [
            'bank_name' => 'Legacy Bank',
            'account_number' => '0000012345',
            'account_name' => 'Legacy Recipient',
        ];

        $editUrl = route('admin.finance.topup-destination.edit');
        $this->put(route('admin.finance.topup-destination.update'), [...$destination, 'current_password' => 'password123'])
            ->assertRedirect($editUrl);

        $this->assertDatabaseHas('manual_topup_destinations', [...$destination, 'is_active' => true]);
    }

    private function signIn(AdminRole $role): Admin
    {
        $admin = Admin::create([
            'name' => 'Test Admin',
            'email' => $role->value.'@example.test',
            'password' => Hash::make('password123'),
            'role' => $role,
            'is_active' => true,
        ]);
        $this->actingAs($admin, 'admin')->withSession(['admin_2fa_verified' => true]);

        return $admin;
    }
}
