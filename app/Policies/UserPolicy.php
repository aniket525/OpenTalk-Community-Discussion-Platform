<?php

namespace App\Policies;

use App\Models\Category;
use App\Models\User;

class UserPolicy
{
    public function view(?User $actor, User $target): bool
    {
        return true;
    }

    public function update(User $actor, User $target): bool
    {
        return $actor->id === $target->id && $actor->hasVerifiedEmail();
    }

    public function suspend(User $actor, User $target, ?Category $category = null): bool
    {
        if ($actor->isSuspended() || ! $actor->hasVerifiedEmail() || $actor->id === $target->id) {
            return false;
        }

        if ($actor->isSuperAdmin()) {
            return true;
        }

        if ($actor->isAdmin()) {
            return ! $target->isAdmin();
        }

        if (! $actor->isModerator() || ! $target->isMember()) {
            return false;
        }

        return $category !== null && $actor->moderatesCategory($category);
    }

    public function unsuspend(User $actor, User $target, ?Category $category = null): bool
    {
        return $this->suspend($actor, $target, $category);
    }

    public function warn(User $actor, User $target): bool
    {
        if ($actor->isSuspended() || ! $actor->hasVerifiedEmail() || $actor->id === $target->id) {
            return false;
        }

        if ($actor->isSuperAdmin()) {
            return true;
        }

        if ($actor->isAdmin()) {
            return ! $target->isAdmin();
        }

        return $actor->isModerator() && $target->isMember();
    }

    public function report(User $actor, User $target): bool
    {
        return ! $actor->isSuspended()
            && $actor->hasVerifiedEmail()
            && $actor->id !== $target->id;
    }
}
