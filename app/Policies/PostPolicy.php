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
        $thread = $post->thread;

        if (! $thread) {
            return app(SocialPostService::class)->canViewPost($user, $post);
        }

        if ($post->is_hidden || $thread->is_hidden) {
            return $user !== null && $user->moderatesCategory($thread->category_id);
        }

        return true;
    }

    public function update(User $user, Post $post): bool
    {
        if ($user->isSuspended() || ! $user->hasVerifiedEmail()) {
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
        if ($post->is_opening || $user->isSuspended() || ! $user->hasVerifiedEmail()) {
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
        if ($user->isSuspended() || ! $user->hasVerifiedEmail()) {
            return false;
        }

        $thread = $post->thread;
        if (! $thread) {
            return ! $post->is_hidden && $this->view($user, $post);
        }

        if ($post->is_hidden || $thread->is_hidden || $thread->is_locked) {
            return false;
        }

        return (bool) $thread->category?->is_active;
    }

    public function vote(User $user, Post $post): bool
    {
        if ($user->isSuspended() || ! $user->hasVerifiedEmail() || $post->trashed()) {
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
        if ($user->isSuspended() || ! $user->hasVerifiedEmail() || $post->trashed() || $post->is_hidden) {
            return false;
        }

        return $this->view($user, $post);
    }

    public function moderate(User $user, Post $post): bool
    {
        $thread = $post->thread;

        if (! $thread) {
            return ! $user->isSuspended() && $user->hasVerifiedEmail() && ($user->isModerator() || $user->isAdmin());
        }

        return ! $user->isSuspended()
            && $user->hasVerifiedEmail()
            && $user->moderatesCategory($thread->category_id);
    }

    public function report(User $user, Post $post): bool
    {
        if ($user->isSuspended() || ! $user->hasVerifiedEmail() || $post->is_hidden || $post->trashed() || $user->id === $post->user_id) {
            return false;
        }

        $thread = $post->thread;

        return $thread === null || ! $thread->is_hidden;
    }
}
