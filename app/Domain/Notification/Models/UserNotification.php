<?php

namespace App\Domain\Notification\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Model notifikasi & pesan pengguna (personal maupun broadcast).
 */
class UserNotification extends Model
{
    public const CATEGORY_NOTIFICATION = 'notification';
    public const CATEGORY_MESSAGE = 'message';

    public const TYPE_TRANSACTION = 'transaction';
    public const TYPE_TOPUP = 'topup';
    public const TYPE_SECURITY = 'security';
    public const TYPE_PROMO = 'promo';
    public const TYPE_SYSTEM = 'system';

    protected $fillable = [
        'user_id',
        'category',
        'type',
        'title',
        'body',
        'meta',
        'read_at',
    ];

    protected $casts = [
        'user_id' => 'integer',
        'meta' => 'array',
        'read_at' => 'datetime',
    ];
}
