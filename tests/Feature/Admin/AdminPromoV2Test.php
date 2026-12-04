<?php

namespace Tests\Feature\Admin;

use App\Domain\Admin\Enums\AdminRole;
use App\Domain\Admin\Models\Admin;
use App\Domain\Product\Models\ProductCategory;
use App\Domain\Promo\Models\Promo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminPromoV2Test extends TestCase
{
    use RefreshDatabase;

    private function makeAdmin(AdminRole $role): Admin
    {
        return Admin::create([
            'name' => 'Admin '.$role->value,
            'email' => $role->value.'@fillbill.test',
            'password' => 'SecretPass123!',
            'role' => $role,
            'is_active' => true,
        ]);
    }

    public function test_all_admins_can_view_promo_index_and_show(): void
    {
        $ops = $this->makeAdmin(AdminRole::OPS_ADMIN);
        $promo = Promo::create([
            'code' => 'OPSREAD',
            'name' => 'Promo Read Only',
            'type' => Promo::TYPE_DISCOUNT,
            'value_type' => Promo::VALUE_FIXED,
            'value' => 500000,
        ]);

        $this->actingAs($ops, 'admin')
            ->get(route('admin.v2.promo.index'))
            ->assertOk()
            ->assertSee('OPSREAD')
            ->assertDontSee('Buat Promo Baru');

        $this->actingAs($ops, 'admin')
            ->get(route('admin.v2.promo.show', $promo))
            ->assertOk()
            ->assertSee('Promo Read Only');
    }

    public function test_ops_admin_cannot_create_edit_or_toggle_promo(): void
    {
        $ops = $this->makeAdmin(AdminRole::OPS_ADMIN);
        $promo = Promo::create([
            'code' => 'LOCKED10',
            'name' => 'Promo Terkunci',
            'type' => Promo::TYPE_CASHBACK,
            'value_type' => Promo::VALUE_PERCENTAGE,
            'value' => 1000,
        ]);

        $this->actingAs($ops, 'admin')->get(route('admin.v2.promo.create'))->assertForbidden();
        $this->actingAs($ops, 'admin')->post(route('admin.v2.promo.store'), [
            'code' => 'BARU10',
            'name' => 'Test',
            'type' => 'discount',
            'value_type' => 'fixed',
            'value' => 5000,
            'per_user_limit' => 1,
        ])->assertForbidden();
        $this->actingAs($ops, 'admin')->get(route('admin.v2.promo.edit', $promo))->assertForbidden();
        $this->actingAs($ops, 'admin')->post(route('admin.v2.promo.toggle', $promo))->assertForbidden();
    }

    public function test_finance_and_super_admin_can_crud_and_toggle_promo(): void
    {
        $finance = $this->makeAdmin(AdminRole::FINANCE_ADMIN);
        $category = ProductCategory::create(['name' => 'Pulsa', 'code' => 'pulsa', 'is_active' => true]);

        $this->actingAs($finance, 'admin')
            ->post(route('admin.v2.promo.store'), [
                'code' => 'payday50',
                'name' => 'Promo Gajian 50%',
                'type' => 'discount',
                'value_type' => 'percentage',
                'value' => 10,
                'max_discount_rupiah' => 25000,
                'min_transaction_rupiah' => 50000,
                'quota' => 100,
                'per_user_limit' => 2,
                'budget_limit_rupiah' => 1000000,
                'target_category_id' => $category->id,
                'is_active' => 1,
            ])
            ->assertRedirect();

        $promo = Promo::where('code', 'PAYDAY50')->firstOrFail();
        $this->assertSame(1000, $promo->value); // 10% = 1000 bps
        $this->assertSame(2500000, $promo->max_discount_cents->toCents());
        $this->assertSame(100000000, $promo->budget_limit_cents->toCents());

        $this->actingAs($finance, 'admin')
            ->post(route('admin.v2.promo.toggle', $promo), ['reason' => 'Evaluasi'])
            ->assertRedirect();

        $this->assertFalse($promo->fresh()->is_active);
    }

    public function test_promo_csv_export_downloads_successfully(): void
    {
        $super = $this->makeAdmin(AdminRole::SUPER_ADMIN);
        Promo::create([
            'code' => 'CSVTEST',
            'name' => 'Export CSV Test',
            'type' => Promo::TYPE_DISCOUNT,
            'value_type' => Promo::VALUE_FIXED,
            'value' => 200000,
        ]);

        $response = $this->actingAs($super, 'admin')->get(route('admin.v2.promo.export'));
        $response->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));
    }
}
