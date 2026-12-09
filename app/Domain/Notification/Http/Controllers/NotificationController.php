<?php

namespace App\Domain\Notification\Http\Controllers;

use App\Domain\Notification\Http\Resources\UserNotificationResource;
use App\Domain\Notification\Models\UserNotification;
use App\Domain\Notification\Models\UserNotificationRead;
use App\Domain\Shared\Http\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class NotificationController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'after_id' => ['sometimes', 'integer', 'min:0'],
            'category' => ['sometimes', 'string', Rule::in([
                UserNotification::CATEGORY_NOTIFICATION,
                UserNotification::CATEGORY_MESSAGE,
            ])],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $userId = (int) $request->user()->id;
        $afterId = (int) ($filters['after_id'] ?? 0);
        $limit = (int) ($filters['limit'] ?? 50);

        $visibleBase = UserNotification::query()
            ->where(function ($q) use ($userId) {
                $q->where('user_id', $userId)->orWhereNull('user_id');
            })
            ->when(
                $filters['category'] ?? null,
                fn ($q, $category) => $q->where('category', $category)
            );

        $items = (clone $visibleBase)
            ->when($afterId > 0, fn ($q) => $q->where('id', '>', $afterId))
            ->orderByDesc('id')
            ->limit($limit)
            ->get();

        $broadcastIds = $items
            ->whereNull('user_id')
            ->pluck('id')
            ->all();

        $readBroadcastMap = empty($broadcastIds)
            ? []
            : UserNotificationRead::query()
                ->where('user_id', $userId)
                ->whereIn('notification_id', $broadcastIds)
                ->pluck('read_at', 'notification_id')
                ->all();

        foreach ($items as $item) {
            if ($item->user_id === null) {
                $item->setAttribute('broadcast_is_read', isset($readBroadcastMap[$item->id]));
            }
        }

        $latestId = (int) (UserNotification::query()
            ->where(function ($q) use ($userId) {
                $q->where('user_id', $userId)->orWhereNull('user_id');
            })
            ->max('id') ?? 0);

        $personalUnread = UserNotification::query()
            ->where('user_id', $userId)
            ->whereNull('read_at')
            ->count();

        $broadcastUnread = UserNotification::query()
            ->whereNull('user_id')
            ->whereNotIn('id', function ($sub) use ($userId) {
                $sub->select('notification_id')
                    ->from('user_notification_reads')
                    ->where('user_id', $userId);
            })
            ->count();

        return $this->success([
            'items' => UserNotificationResource::collection($items)->resolve($request),
            'latest_id' => $latestId,
            'unread_count' => $personalUnread + $broadcastUnread,
        ]);
    }

    public function markAsRead(Request $request, int $id): JsonResponse
    {
        $userId = (int) $request->user()->id;

        $notification = UserNotification::query()
            ->whereKey($id)
            ->where(function ($q) use ($userId) {
                $q->where('user_id', $userId)->orWhereNull('user_id');
            })
            ->firstOrFail();

        $now = now();
        if ($notification->user_id !== null) {
            if ($notification->read_at === null) {
                $notification->update(['read_at' => $now]);
            }
        } else {
            UserNotificationRead::query()->firstOrCreate(
                ['user_id' => $userId, 'notification_id' => $notification->id],
                ['read_at' => $now]
            );
            $notification->setAttribute('broadcast_is_read', true);
        }

        return $this->success(new UserNotificationResource($notification));
    }

    public function markAllAsRead(Request $request): JsonResponse
    {
        $userId = (int) $request->user()->id;
        $now = now();

        DB::transaction(function () use ($userId, $now) {
            UserNotification::query()
                ->where('user_id', $userId)
                ->whereNull('read_at')
                ->update(['read_at' => $now]);

            $unreadBroadcastIds = UserNotification::query()
                ->whereNull('user_id')
                ->whereNotIn('id', function ($sub) use ($userId) {
                    $sub->select('notification_id')
                        ->from('user_notification_reads')
                        ->where('user_id', $userId);
                })
                ->pluck('id');

            foreach ($unreadBroadcastIds as $notifId) {
                UserNotificationRead::query()->firstOrCreate(
                    ['user_id' => $userId, 'notification_id' => $notifId],
                    ['read_at' => $now]
                );
            }
        });

        return $this->success(['marked_all' => true]);
    }
}
