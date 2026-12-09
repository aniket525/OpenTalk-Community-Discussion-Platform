<?php

namespace App\Services;

use App\Models\Post;
use App\Models\Thread;
use App\Models\User;
use App\Notifications\ThreadRepliedNotification;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class PostService
{
    public function createReply(User $author, Thread $thread, string $body): Post
    {
        $post = DB::transaction(function () use ($author, $thread, $body): Post {
            $post = Post::create([
                'thread_id' => $thread->id,
                'user_id' => $author->id,
                'body' => trim($body),
                'is_opening' => false,
            ]);

            $this->syncThreadActivity($thread);

            return $post->load('author');
        });

        $threadAuthor = $thread->author;
        if ($threadAuthor && $threadAuthor->id !== $author->id) {
            $threadAuthor->notify(new ThreadRepliedNotification($thread, $post, $author));
        }

        return $post;
    }

    public function updatePost(Post $post, string $body): Post
    {
        $nextBody = trim($body);

        if ($post->body !== $nextBody) {
            $post->body = $nextBody;
            $post->edited_at = now();
            $post->save();
        }

        return $post;
    }

    public function deletePost(Post $post): void
    {
        if ($post->is_opening) {
            throw new InvalidArgumentException('Opening posts cannot be deleted independently; delete the thread instead.');
        }

        DB::transaction(function () use ($post): void {
            $thread = $post->thread;
            $post->delete();

            if ($thread) {
                $this->syncThreadActivity($thread);
            }
        });
    }

    public function syncThreadActivity(Thread $thread): void
    {
        $visiblePosts = $thread->posts()->where('is_hidden', false);

        $count = (clone $visiblePosts)->count();
        $latestCreatedAt = (clone $visiblePosts)->latest('created_at')->value('created_at');

        $thread->posts_count = $count;
        $thread->last_posted_at = $latestCreatedAt ?? $thread->created_at;
        $thread->save();
    }
}
