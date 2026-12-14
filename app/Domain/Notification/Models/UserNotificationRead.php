<?php

namespace App\Domain\Notification\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Mencatat status sudah dibaca untuk notifikasi/pesan broadcast (user_id IS NULL).
 */
class UserNotificationRead extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'notification_id',
        'read_at',
    ];

    protected $casts = [
        'user_id' => 'integer',
        'notification_id' => 'integer',
        'read_at' => 'datetime',
    ];
}
