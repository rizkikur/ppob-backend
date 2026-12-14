<?php

namespace App\Domain\Notification\Http\Resources;

use App\Domain\Notification\Models\UserNotification;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin UserNotification */
class UserNotificationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $isRead = $this->user_id !== null
            ? $this->read_at !== null
            : (bool) ($this->broadcast_is_read ?? false);

        return [
            'id' => $this->id,
            'category' => $this->category,
            'type' => $this->type,
            'title' => $this->title,
            'body' => $this->body,
            'meta' => $this->meta ?? (object) [],
            'is_read' => $isRead,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
