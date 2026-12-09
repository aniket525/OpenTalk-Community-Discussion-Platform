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
        if ($thread->trashed()) {
            return false;
        }

        if ($user && $user->isDeactivated()) {
            return false;
        }

        $thread->loadMissing(['category', 'author']);
        $category = $thread->category;

        if (! $category || (! $category->is_active && ! ($user?->isAdmin() ?? false))) {
            return false;
        }

        if ($thread->is_hidden) {
            return $user !== null && $user->moderatesCategory($thread->category_id);
        }

        $author = $thread->author;
        if ($author) {
            if ($author->isDeactivated() && ! ($user?->isAdmin() ?? false)) {
                return false;
            }

            if ($user && $author->hasBlockRelationshipWith($user)) {
                return false;
            }
        }

        return true;
    }

    public function create(User $user, ?Category $category = null): bool
    {
        if ($user->isDeactivated() || $user->isSuspended()) {
            return false;
        }

        if ($category !== null && ! $category->is_active) {
            return false;
        }

        return true;
    }

    public function update(User $user, Thread $thread): bool
    {
        if ($user->isDeactivated() || $user->isSuspended() || $thread->trashed()) {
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
        if ($user->isDeactivated() || $user->isSuspended() || $thread->trashed()) {
            return false;
        }

        return $user->id === $thread->user_id || $user->moderatesCategory($thread->category_id);
    }

    public function reply(User $user, Thread $thread): bool
    {
        if ($user->isDeactivated() || $user->isSuspended() || $thread->trashed()) {
            return false;
        }

        if ($thread->is_hidden || $thread->is_locked) {
            return false;
        }

        return (bool) $thread->category?->is_active;
    }

    public function moderate(User $user, Thread $thread): bool
    {
        return ! $user->isDeactivated()
            && ! $user->isSuspended()
            && $user->moderatesCategory($thread->category_id);
    }

    public function report(User $user, Thread $thread): bool
    {
        return ! $user->isDeactivated()
            && ! $user->isSuspended()
            && $this->view($user, $thread)
            && $user->id !== $thread->user_id;
    }
}
