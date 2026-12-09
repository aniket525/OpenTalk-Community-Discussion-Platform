<?php

namespace App\Policies;

use App\Enums\GroupRole;
use App\Models\Post;
use App\Models\User;
use App\Services\SocialPostService;

class PostPolicy
{
    public function view(?User $user, Post $post): bool
    {
        if ($post->trashed()) {
            return false;
        }

        $thread = $post->thread;

        if (! $thread) {
            return app(SocialPostService::class)->canViewPost($user, $post);
        }

        $category = $thread->category;
        if ($thread->trashed() || ! $category || (! $category->is_active && ! ($user?->isAdmin() ?? false))) {
            return false;
        }

        if ($post->is_hidden || $thread->is_hidden) {
            return $user !== null && ! $user->isDeactivated() && $user->moderatesCategory($thread->category_id);
        }

        return true;
    }

    public function update(User $user, Post $post): bool
    {
        if ($user->isDeactivated() || $user->isSuspended() || $post->trashed()) {
            return false;
        }

        $thread = $post->thread;
        if (! $thread) {
            if ($post->is_hidden && ! $user->isAdmin()) {
                return false;
            }

            return $user->id === $post->user_id || $user->isAdmin();
        }

        $isCategoryMod = $user->moderatesCategory($thread->category_id);

        if (($post->is_hidden || $thread->is_hidden || $thread->is_locked) && ! $isCategoryMod) {
            return false;
        }

        return $user->id === $post->user_id || $isCategoryMod;
    }

    public function delete(User $user, Post $post): bool
    {
        if ($post->is_opening || $user->isDeactivated() || $user->isSuspended()) {
            return false;
        }

        $thread = $post->thread;
        if (! $thread) {
            if ($post->group) {
                $isGroupStaff = $user->isInGroupRole($post->group, GroupRole::Owner, GroupRole::Admin, GroupRole::Moderator);
                if ($isGroupStaff) {
                    return true;
                }
            }

            return $user->id === $post->user_id || $user->isAdmin() || $user->isModerator();
        }

        return $user->id === $post->user_id || $user->moderatesCategory($thread->category_id);
    }

    public function comment(User $user, Post $post): bool
    {
        if ($user->isDeactivated() || $user->isSuspended() || $post->trashed()) {
            return false;
        }

        $thread = $post->thread;
        if (! $thread) {
            if ($post->is_hidden || ! $this->view($user, $post)) {
                return false;
            }

            if ($post->group_id !== null) {
                $group = $post->group;

                return $group !== null && $user->can('post', $group);
            }

            return true;
        }

        if ($thread->trashed() || $post->is_hidden || $thread->is_hidden || $thread->is_locked) {
            return false;
        }

        return (bool) $thread->category?->is_active;
    }

    public function vote(User $user, Post $post): bool
    {
        if ($user->isDeactivated() || $user->isSuspended() || $post->trashed()) {
            return false;
        }

        $thread = $post->thread;
        if (! $thread) {
            return ! $post->is_hidden && $this->view($user, $post);
        }

        if ($thread->trashed() || $post->is_hidden || $thread->is_hidden) {
            return false;
        }

        return (bool) $thread->category?->is_active;
    }

    public function interact(User $user, Post $post): bool
    {
        if ($user->isDeactivated() || $user->isSuspended() || $post->trashed() || $post->is_hidden) {
            return false;
        }

        return $this->view($user, $post);
    }

    public function moderate(User $user, Post $post): bool
    {
        if ($user->isDeactivated() || $user->isSuspended()) {
            return false;
        }

        $thread = $post->thread;

        if (! $thread) {
            return $user->isModerator() || $user->isAdmin();
        }

        return $user->moderatesCategory($thread->category_id);
    }

    public function report(User $user, Post $post): bool
    {
        if ($user->isDeactivated() || $user->isSuspended() || $post->is_hidden || $post->trashed() || $user->id === $post->user_id) {
            return false;
        }

        return $this->view($user, $post);
    }
}
