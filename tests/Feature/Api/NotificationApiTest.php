<?php

namespace Tests\Feature\Api;

use App\Domain\Auth\Models\User;
use App\Domain\Auth\Models\UserTier;
use App\Domain\Notification\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class NotificationApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_sync_notifications_incrementally_and_mark_read(): void
    {
        $tier = UserTier::query()->firstOrCreate(
            ['name' => 'end_user'],
            ['label' => 'End User']
        );
        $user = User::query()->create([
            'user_tier_id' => $tier->id,
            'name' => 'User Test',
            'phone' => '081234567890',
            'is_active' => true,
            'is_verified' => true,
        ]);
        $otherUser = User::query()->create([
            'user_tier_id' => $tier->id,
            'name' => 'Other User',
            'phone' => '081234567891',
            'is_active' => true,
            'is_verified' => true,
        ]);

        $personal1 = UserNotification::create([
            'user_id' => $user->id,
            'category' => UserNotification::CATEGORY_NOTIFICATION,
            'type' => UserNotification::TYPE_TRANSACTION,
            'title' => 'Transaksi Pulsa Sukses',
            'body' => 'Telkomsel 10.000 berhasil.',
        ]);

        $broadcast = UserNotification::create([
            'user_id' => null,
            'category' => UserNotification::CATEGORY_MESSAGE,
            'type' => UserNotification::TYPE_SYSTEM,
            'title' => 'Info Pemeliharaan',
            'body' => 'Sistem normal.',
        ]);

        UserNotification::create([
            'user_id' => $otherUser->id,
            'category' => UserNotification::CATEGORY_NOTIFICATION,
            'type' => UserNotification::TYPE_TOPUP,
            'title' => 'Milik User Lain',
            'body' => 'Tidak boleh terlihat.',
        ]);

        Sanctum::actingAs($user);

        // 1. Initial fetch returns only user's + broadcast
        $res = $this->getJson('/api/v1/notifications');
        $res->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.unread_count', 2)
            ->assertJsonPath('data.latest_id', $broadcast->id)
            ->assertJsonCount(2, 'data.items');

        // 2. Incremental sync with after_id returns empty when no newer items
        $this->getJson('/api/v1/notifications?after_id='.$broadcast->id)
            ->assertOk()
            ->assertJsonCount(0, 'data.items');

        // 3. New notification arrives -> incremental sync returns only the new one
        $personal2 = UserNotification::create([
            'user_id' => $user->id,
            'category' => UserNotification::CATEGORY_NOTIFICATION,
            'type' => UserNotification::TYPE_TOPUP,
            'title' => 'Top Up Masuk',
            'body' => 'Rp 50.000 diterima.',
        ]);

        $this->getJson('/api/v1/notifications?after_id='.$broadcast->id)
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $personal2->id)
            ->assertJsonPath('data.unread_count', 3);

        // 4. Mark broadcast read
        $this->postJson("/api/v1/notifications/{$broadcast->id}/read")
            ->assertOk()
            ->assertJsonPath('data.is_read', true);

        $this->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('data.unread_count', 2);

        // 5. Mark all read
        $this->postJson('/api/v1/notifications/read-all')
            ->assertOk()
            ->assertJsonPath('data.marked_all', true);

        $this->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('data.unread_count', 0);

        // 6. Cannot access another user's notification
        $otherNotif = UserNotification::where('user_id', $otherUser->id)->firstOrFail();
        $this->postJson("/api/v1/notifications/{$otherNotif->id}/read")
            ->assertNotFound();
    }
}
