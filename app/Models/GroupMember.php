<?php

namespace App\Models;

use App\Enums\GroupRole;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GroupMember extends Model
{
    protected $fillable = [
        'group_id',
        'user_id',
        'role',
        'status',
        'restricted_until',
        'joined_at',
    ];

    protected function casts(): array
    {
        return [
            'role' => GroupRole::class,
            'restricted_until' => 'datetime',
            'joined_at' => 'datetime',
        ];
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isRestricted(): bool
    {
        return $this->status === 'restricted'
            && ($this->restricted_until === null || $this->restricted_until->isFuture());
    }
}
