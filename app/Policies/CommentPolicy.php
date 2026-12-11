<?php

namespace App\Policies;

use App\Models\Comment;
use App\Models\User;

class CommentPolicy
{
    public function view(?User $user, Comment $comment): bool
    {
        if ($comment->trashed()) {
            return false;
        }

        $post = $comment->post;
        $thread = $post?->thread;

        if (! $post || ! $thread || $post->trashed() || $thread->trashed()) {
            return false;
        }

        if (! $thread->category?->is_active && ! ($user?->isAdmin() ?? false)) {
            return false;
        }

        $comment->loadMissing('author');
        if ($comment->author) {
            if ($comment->author->isDeactivated() && ! ($user?->isAdmin() ?? false)) {
                return false;
            }

            if ($user && $comment->author->hasBlockRelationshipWith($user)) {
                return false;
            }
        }

        if ($comment->is_hidden || $post->is_hidden || $thread->is_hidden) {
            return $user !== null && ! $user->isDeactivated() && $user->moderatesCategory($thread->category_id);
        }

        return true;
    }

    public function update(User $user, Comment $comment): bool
    {
        if ($user->isDeactivated() || $user->isSuspended() || $comment->trashed()) {
            return false;
        }

        $post = $comment->post;
        $thread = $post?->thread;
        if (! $post || ! $thread || $post->trashed() || $thread->trashed()) {
            return false;
        }

        $isCategoryMod = $user->moderatesCategory($thread->category_id);

        if (($comment->is_hidden || $post->is_hidden || $thread->is_hidden || $thread->is_locked) && ! $isCategoryMod) {
            return false;
        }

        return $user->id === $comment->user_id || $isCategoryMod;
    }

    public function delete(User $user, Comment $comment): bool
    {
        if ($user->isDeactivated() || $user->isSuspended() || $comment->trashed()) {
            return false;
        }

        $post = $comment->post;
        $thread = $post?->thread;
        if (! $post || ! $thread || $post->trashed() || $thread->trashed()) {
            return false;
        }

        return $user->id === $comment->user_id || $user->moderatesCategory($thread->category_id);
    }

    public function moderate(User $user, Comment $comment): bool
    {
        $thread = $comment->post?->thread;

        return ! $user->isDeactivated()
            && ! $user->isSuspended()
            && $thread !== null
            && $user->moderatesCategory($thread->category_id);
    }

    public function report(User $user, Comment $comment): bool
    {
        return ! $user->isDeactivated()
            && ! $user->isSuspended()
            && $this->view($user, $comment)
            && ! $comment->is_hidden
            && ! $comment->post?->is_hidden
            && ! $comment->post?->thread?->is_hidden
            && $user->id !== $comment->user_id;
    }

    public function vote(User $user, Comment $comment): bool
    {
        return ! $user->isDeactivated()
            && ! $user->isSuspended()
            && $this->view($user, $comment)
            && ! $comment->is_hidden
            && ! $comment->post?->is_hidden
            && ! $comment->post?->thread?->is_hidden;
    }
}
