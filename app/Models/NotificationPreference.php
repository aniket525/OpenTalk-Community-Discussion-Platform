<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotificationPreference extends Model
{
    protected $fillable = [
        'user_id',
        'follow_notifications',
        'like_notifications',
        'comment_notifications',
        'mention_notifications',
        'repost_notifications',
        'group_notifications',
        'message_notifications',
    ];

    protected function casts(): array
    {
        return [
            'follow_notifications' => 'boolean',
            'like_notifications' => 'boolean',
            'comment_notifications' => 'boolean',
            'mention_notifications' => 'boolean',
            'repost_notifications' => 'boolean',
            'group_notifications' => 'boolean',
            'message_notifications' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
