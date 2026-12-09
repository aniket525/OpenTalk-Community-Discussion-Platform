<?php

namespace App\Services;

use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use App\Notifications\PostCommentedNotification;

class CommentService
{
    public function createComment(User $author, Post $post, string $body): Comment
    {
        $comment = Comment::create([
            'post_id' => $post->id,
            'user_id' => $author->id,
            'body' => trim($body),
        ]);

        $post->loadMissing(['author', 'thread']);
        if ($post->author && $post->thread && $post->author->id !== $author->id) {
            $post->author->notify(new PostCommentedNotification($post->thread, $post, $comment, $author));
        }

        return $comment->load('author');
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
