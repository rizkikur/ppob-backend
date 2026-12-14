<?php

namespace Tests\Feature;

use App\Domain\Admin\Enums\AdminRole;
use App\Domain\Admin\Models\Admin;
use App\Domain\Admin\Models\ApiAvailabilityControl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ApiAvailabilityControlTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    public function test_global_and_endpoint_controls_reject_new_requests_with_a_standard_503_response(): void
    {
        ApiAvailabilityControl::query()->create(['key' => 'app', 'is_enabled' => false]);

        $this->getJson('/api/v1/products')
            ->assertStatus(503)
            ->assertJsonPath('success', false)
            ->assertJsonPath('error_code', 'API_MAINTENANCE')
            ->assertHeader('Retry-After', '60');
        $this->getJson('/products')->assertStatus(503);

        ApiAvailabilityControl::query()->where('key', 'app')->update(['is_enabled' => true]);
        Cache::forget('api-availability-control:app');
        ApiAvailabilityControl::query()->create(['key' => 'app.wallet', 'is_enabled' => false]);

        $this->getJson('/api/v1/wallet')->assertStatus(503);
        $this->getJson('/api/v1/products')->assertUnauthorized();
    }

    public function test_partner_and_inbound_webhooks_have_independent_controls(): void
    {
        ApiAvailabilityControl::query()->create(['key' => 'partner', 'is_enabled' => false]);
        $this->getJson('/partner/products')->assertStatus(503);
        $this->getJson('/api/v1/partner/products')->assertStatus(503);

        ApiAvailabilityControl::query()->create(['key' => 'webhooks', 'is_enabled' => false]);
        $this->postJson('/api/v1/ppob/callback', [])->assertStatus(503);

        ApiAvailabilityControl::query()->where('key', 'webhooks')->update(['is_enabled' => true]);
        Cache::forget('api-availability-control:webhooks');
        $this->postJson('/api/v1/ppob/callback', [])->assertJsonMissing(['error_code' => 'API_MAINTENANCE']);
    }

    public function test_super_admin_can_toggle_a_control_immediately_and_the_change_is_audited(): void
    {
        $admin = Admin::create([
            'name' => 'Super Admin',
            'email' => 'api-controls@example.test',
            'password' => Hash::make('password123'),
            'role' => AdminRole::SUPER_ADMIN,
            'is_active' => true,
        ]);

        $this->actingAs($admin, 'admin')->withSession(['admin_2fa_verified' => true]);
        $indexUrl = route('admin.v2.api_controls.index');
        $this->get($indexUrl)->assertOk()->assertSee('Kontrol API')->assertSee('API Aplikasi (Global)');

        $this->put(route('admin.v2.api_controls.update', ['key' => 'app']), [
            'is_enabled' => '0',
            'current_password' => 'password123',
        ])->assertRedirect($indexUrl)->assertSessionHas('success');

        $this->getJson('/api/v1/products')->assertStatus(503);
        $this->assertDatabaseHas('admin_audit_logs', [
            'admin_id' => $admin->id,
            'action' => 'system.api_availability_updated',
        ]);

        $this->put(route('admin.v2.api_controls.update', ['key' => 'app']), [
            'is_enabled' => '1',
            'current_password' => 'password123',
        ])->assertRedirect($indexUrl);

        $this->getJson('/api/v1/products')->assertUnauthorized();
    }

    public function test_non_super_admin_cannot_open_or_change_api_controls(): void
    {
        $admin = Admin::create([
            'name' => 'Finance Admin',
            'email' => 'finance-api-controls@example.test',
            'password' => Hash::make('password123'),
            'role' => AdminRole::FINANCE_ADMIN,
            'is_active' => true,
        ]);

        $this->actingAs($admin, 'admin')->withSession(['admin_2fa_verified' => true]);
        $this->get(route('admin.v2.api_controls.index'))->assertForbidden();
        $this->put(route('admin.v2.api_controls.update', ['key' => 'app']), [
            'is_enabled' => '0',
            'current_password' => 'password123',
        ])->assertForbidden();
    }
}
