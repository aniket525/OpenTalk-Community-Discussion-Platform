<?php

namespace App\Policies;

use App\Models\Post;
use App\Models\User;

class PostPolicy
{
    public function view(?User $user, Post $post): bool
    {
        $thread = $post->thread;

        if (! $thread) {
            return false;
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
            return false;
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
            return false;
        }

        return $user->id === $post->user_id || $user->moderatesCategory($thread->category_id);
    }

    public function comment(User $user, Post $post): bool
    {
        if ($user->isSuspended() || ! $user->hasVerifiedEmail()) {
            return false;
        }

        $thread = $post->thread;
        if (! $thread || $post->is_hidden || $thread->is_hidden || $thread->is_locked) {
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
        if (! $thread || $thread->trashed() || $post->is_hidden || $thread->is_hidden) {
            return false;
        }

        return (bool) $thread->category?->is_active;
    }

    public function moderate(User $user, Post $post): bool
    {
        $thread = $post->thread;

        return ! $user->isSuspended()
            && $user->hasVerifiedEmail()
            && $thread !== null
            && $user->moderatesCategory($thread->category_id);
    }

    public function report(User $user, Post $post): bool
    {
        $thread = $post->thread;

        return ! $user->isSuspended()
            && $user->hasVerifiedEmail()
            && ! $post->is_hidden
            && ! $post->trashed()
            && $thread !== null
            && ! $thread->is_hidden
            && $user->id !== $post->user_id;
    }
}
