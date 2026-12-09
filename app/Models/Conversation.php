<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Conversation extends Model
{
    protected $fillable = [
        'direct_key',
        'last_message_at',
    ];

    protected function casts(): array
    {
        return [
            'last_message_at' => 'datetime',
        ];
    }

    public static function directKeyFor(User|int $a, User|int $b): string
    {
        $first = $a instanceof User ? $a->id : $a;
        $second = $b instanceof User ? $b->id : $b;

        return $first < $second ? "{$first}:{$second}" : "{$second}:{$first}";
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(ConversationMember::class);
    }

    public function participants(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'conversation_members')
            ->withPivot('last_read_at')
            ->withTimestamps();
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class)->latest('created_at');
    }

    public function otherParticipant(User $user): ?User
    {
        return $this->participants->firstWhere('id', '!=', $user->id);
    }
}
