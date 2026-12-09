<?php

namespace App\Policies;

use App\Models\Category;
use App\Models\Thread;
use App\Models\User;

class ThreadPolicy
{
    public function viewAny(?User $user): bool
    {
        return true;
    }

    public function view(?User $user, Thread $thread): bool
    {
        $category = $thread->category;

        if (! $category || (! $category->is_active && ! ($user?->isAdmin() ?? false))) {
            return false;
        }

        if ($thread->is_hidden) {
            return $user !== null && $user->moderatesCategory($thread->category_id);
        }

        return true;
    }

    public function create(User $user, ?Category $category = null): bool
    {
        if ($user->isSuspended() || ! $user->hasVerifiedEmail()) {
            return false;
        }

        if ($category !== null && ! $category->is_active) {
            return false;
        }

        return true;
    }

    public function update(User $user, Thread $thread): bool
    {
        if ($user->isSuspended() || ! $user->hasVerifiedEmail()) {
            return false;
        }

        $isCategoryMod = $user->moderatesCategory($thread->category_id);

        if ($thread->is_hidden && ! $isCategoryMod) {
            return false;
        }

        if ($thread->is_locked && ! $isCategoryMod) {
            return false;
        }

        return $user->id === $thread->user_id || $isCategoryMod;
    }

    public function delete(User $user, Thread $thread): bool
    {
        if ($user->isSuspended() || ! $user->hasVerifiedEmail()) {
            return false;
        }

        return $user->id === $thread->user_id || $user->moderatesCategory($thread->category_id);
    }

    public function reply(User $user, Thread $thread): bool
    {
        if ($user->isSuspended() || ! $user->hasVerifiedEmail()) {
            return false;
        }

        if ($thread->is_hidden || $thread->is_locked) {
            return false;
        }

        return (bool) $thread->category?->is_active;
    }

    public function moderate(User $user, Thread $thread): bool
    {
        return ! $user->isSuspended()
            && $user->hasVerifiedEmail()
            && $user->moderatesCategory($thread->category_id);
    }

    public function report(User $user, Thread $thread): bool
    {
        return ! $user->isSuspended()
            && $user->hasVerifiedEmail()
            && ! $thread->is_hidden
            && ! $thread->trashed()
            && $user->id !== $thread->user_id;
    }
}
