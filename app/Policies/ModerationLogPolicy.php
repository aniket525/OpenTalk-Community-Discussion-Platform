<?php

namespace App\Policies;

use App\Models\ModerationLog;
use App\Models\User;

class ModerationLogPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, ModerationLog $log): bool
    {
        return false;
    }

    public function delete(User $user, ModerationLog $log): bool
    {
        return false;
    }
}
