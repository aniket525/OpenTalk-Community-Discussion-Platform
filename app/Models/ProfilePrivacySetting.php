<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProfilePrivacySetting extends Model
{
    protected $fillable = [
        'user_id',
        'is_private',
        'require_follow_approval',
        'profile_visibility',
        'activity_visibility',
        'likes_visibility',
        'message_permission',
    ];

    protected function casts(): array
    {
        return [
            'is_private' => 'boolean',
            'require_follow_approval' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
