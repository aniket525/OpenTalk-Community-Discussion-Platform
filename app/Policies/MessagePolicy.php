<?php

namespace App\Policies;

use App\Models\Message;
use App\Models\User;

class MessagePolicy
{
    public function report(User $user, Message $message): bool
    {
        if ($user->isSuspended() || ! $user->hasVerifiedEmail() || (int) $message->sender_id === (int) $user->id) {
            return false;
        }

        return $message->conversation
            ->memberships()
            ->where('user_id', $user->id)
            ->exists();
    }
}
