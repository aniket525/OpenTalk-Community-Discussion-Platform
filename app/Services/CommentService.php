<?php

namespace App\Services;

use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use App\Notifications\PostCommentedNotification;
use App\Notifications\SocialInteractionNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CommentService
{
    public function createComment(User $author, Post $post, string $body, ?int $parentId = null): Comment
    {
        return DB::transaction(function () use ($author, $post, $body, $parentId): Comment {
            $parent = null;

            if ($parentId !== null) {
                $parent = Comment::query()->with(['post', 'author'])->find($parentId);

                if (
                    ! $parent
                    || $parent->trashed()
                    || $parent->is_hidden
                    || (int) $parent->post_id !== (int) $post->id
                ) {
                    throw ValidationException::withMessages([
                        'parent_id' => 'The comment you are replying to is unavailable for this post.',
                    ]);
                }

                if ($parent->author && ($parent->author->isDeactivated() || $parent->author->hasBlockRelationshipWith($author))) {
                    throw ValidationException::withMessages([
                        'parent_id' => 'You cannot reply to this comment.',
                    ]);
                }
            }

            $comment = Comment::create([
                'post_id' => $post->id,
                'parent_id' => $parent?->id,
                'user_id' => $author->id,
                'body' => trim($body),
            ]);

            $post->loadMissing(['author', 'thread']);

            if (
                $post->author
                && $post->thread
                && $post->author->id !== $author->id
                && ! $post->author->isDeactivated()
                && ! $post->author->hasBlockRelationshipWith($author)
            ) {
                $post->author->notify(new PostCommentedNotification($post->thread, $post, $comment, $author));
            }

            if (
                $parent?->author
                && $post->thread
                && $parent->author->id !== $author->id
                && $parent->author->id !== $post->author?->id
                && ! $parent->author->isDeactivated()
                && ! $parent->author->hasBlockRelationshipWith($author)
            ) {
                $parent->author->notify(new SocialInteractionNotification(
                    'reply',
                    $author->name,
                    $author->username,
                    "{$author->name} replied to your comment",
                    Str::limit($comment->body, 140),
                    route('threads.show', $post->thread).'#comment-'.$comment->id,
                    [
                        'thread_id' => $post->thread->id,
                        'post_id' => $post->id,
                        'comment_id' => $comment->id,
                    ]
                ));
            }

            return $comment->load(['author.profile', 'votes', 'post.thread.category']);
        });
    }

    public function updateComment(Comment $comment, string $body): Comment
    {
        $nextBody = trim($body);

        if ($comment->body !== $nextBody) {
            $comment->body = $nextBody;
            $comment->edited_at = now();
            $comment->save();
        }

        return $comment;
    }

    public function deleteComment(Comment $comment): void
    {
        $comment->delete();
    }
}
