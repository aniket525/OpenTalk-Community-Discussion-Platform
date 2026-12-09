<?php

namespace App\Models;

use App\Enums\ProfileRoleKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProfileRole extends Model
{
    protected $fillable = [
        'user_id',
        'role_key',
    ];

    protected function casts(): array
    {
        return [
            'role_key' => ProfileRoleKey::class,
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
