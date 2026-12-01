<?php

namespace Tests\Feature\Admin;

use App\Domain\Admin\Enums\AdminRole;
use App\Domain\Admin\Models\Admin;
use App\Domain\Admin\Models\ApiTrafficLog;
use App\Domain\Auth\Models\User;
use App\Domain\Auth\Models\UserTier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiTrafficMonitoringTest extends TestCase
{
    use RefreshDatabase;

    public function test_api_request_records_traffic_log_with_request_id_and_duration(): void
    {
        $tier = UserTier::create(['name' => 'regular', 'label' => 'Regular']);
        $user = User::create(['name' => 'Traffic test user', 'phone' => '081234567890', 'user_tier_id' => $tier->id, 'is_active' => true]);
        Sanctum::actingAs($user);

        $response = $this->getJson('/api/v1/products/categories');

        $response->assertStatus(200);
        $this->assertTrue($response->headers->has('X-Request-Id'));

        $this->assertDatabaseHas('api_traffic_logs', [
            'method' => 'GET',
            'endpoint' => '/api/v1/products/categories',
            'http_status' => 200,
        ]);

        $log = ApiTrafficLog::where('endpoint', '/api/v1/products/categories')->first();
        $this->assertNotNull($log);
        $this->assertGreaterThanOrEqual(0, $log->response_time_ms);
        $this->assertSame($response->headers->get('X-Request-Id'), $log->request_id);
    }

    public function test_unauthenticated_api_request_records_401_traffic_log(): void
    {
        $response = $this->getJson('/api/v1/auth/me');

        $response->assertStatus(401);

        $this->assertDatabaseHas('api_traffic_logs', [
            'method' => 'GET',
            'endpoint' => '/api/v1/auth/me',
            'http_status' => 401,
        ]);
    }

    public function test_sensitive_fields_are_masked_in_traffic_log(): void
    {
        $response = $this->postJson('/api/v1/auth/login', [
            'phone' => '081234567890',
            'password' => 'superSecretPassword123!',
            'pin' => '123456',
        ], [
            'Authorization' => 'Bearer secret-raw-token-abc',
            'X-Pin-Token' => 'raw-pin-token-xyz',
        ]);

        $log = ApiTrafficLog::where('endpoint', '/api/v1/auth/login')->latest('id')->first();
        $this->assertNotNull($log);

        // Assert request body sensitive fields masked
        $this->assertEquals('[REDACTED]', $log->request_body['password'] ?? null);
        $this->assertEquals('[REDACTED]', $log->request_body['pin'] ?? null);
        $this->assertEquals('081234567890', $log->request_body['phone'] ?? null);

        // Assert headers masked
        $this->assertEquals('Bearer [REDACTED]', $log->request_headers['authorization'] ?? null);
        $this->assertEquals('[REDACTED]', $log->request_headers['x-pin-token'] ?? null);
    }

    public function test_admin_can_view_traffic_monitoring_page(): void
    {
        $admin = $this->createAdmin();

        $response = $this->actingAs($admin, 'admin')->get(route('admin.traffic.index'));

        $response->assertStatus(200);
        $response->assertSee('API Traffic Monitoring');
        $response->assertSee('Total Permintaan');
    }

    public function test_admin_can_fetch_traffic_log_detail_as_json(): void
    {
        $admin = $this->createAdmin();

        $log = ApiTrafficLog::create([
            'request_id' => 'req-test-uuid-1234',
            'client_type' => 'mobile_user',
            'client_id' => '1',
            'client_name' => 'Test User',
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit Test Agent',
            'method' => 'POST',
            'endpoint' => '/api/v1/inquiry',
            'route_name' => 'api.inquiry',
            'http_status' => 200,
            'response_time_ms' => 45,
            'request_headers' => ['content-type' => 'application/json'],
            'request_body' => ['customer_no' => '123456789'],
            'response_headers' => ['content-type' => 'application/json'],
            'response_body' => ['rc' => '00', 'message' => 'Success'],
            'created_at' => now(),
        ]);

        $response = $this->actingAs($admin, 'admin')
            ->getJson(route('admin.traffic.show', ['id' => $log->id]));

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'data' => [
                'request_id' => 'req-test-uuid-1234',
                'endpoint' => '/api/v1/inquiry',
                'http_status' => 200,
            ],
        ]);
    }

    public function test_prune_command_deletes_old_traffic_records(): void
    {
        // Record older than 30 days
        ApiTrafficLog::create([
            'request_id' => 'old-req-1',
            'client_type' => 'public_guest',
            'ip_address' => '127.0.0.1',
            'method' => 'GET',
            'endpoint' => '/api/v1/test-old',
            'http_status' => 200,
            'response_time_ms' => 10,
            'created_at' => now()->subDays(35),
        ]);

        // Record recent
        ApiTrafficLog::create([
            'request_id' => 'recent-req-1',
            'client_type' => 'public_guest',
            'ip_address' => '127.0.0.1',
            'method' => 'GET',
            'endpoint' => '/api/v1/test-recent',
            'http_status' => 200,
            'response_time_ms' => 12,
            'created_at' => now()->subDays(5),
        ]);

        $this->artisan('ppob:traffic:prune', ['--days' => 30])
            ->assertSuccessful();

        $this->assertDatabaseMissing('api_traffic_logs', [
            'request_id' => 'old-req-1',
        ]);

        $this->assertDatabaseHas('api_traffic_logs', [
            'request_id' => 'recent-req-1',
        ]);
    }

    private function createAdmin(): Admin
    {
        return Admin::create([
            'name' => 'Traffic test admin',
            'email' => 'traffic-admin@example.test',
            'password' => 'traffic-test-password',
            'role' => AdminRole::SUPER_ADMIN,
            'is_active' => true,
        ]);
    }
}
