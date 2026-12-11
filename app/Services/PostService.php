<?php

namespace App\Services;

use App\Models\Post;
use App\Models\Thread;
use App\Models\User;
use App\Notifications\ThreadRepliedNotification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class PostService
{
    public function __construct(private readonly MediaUploadService $media) {}

    /**
     * @param  list<UploadedFile>  $files
     */
    public function createReply(User $author, Thread $thread, string $body, array $files = []): Post
    {
        $storedMediaPaths = [];

        try {
            $post = DB::transaction(function () use ($author, $thread, $body, $files, &$storedMediaPaths): Post {
                $post = Post::create([
                    'thread_id' => $thread->id,
                    'user_id' => $author->id,
                    'body' => trim($body),
                    'is_opening' => false,
                ]);

                if (! empty($files)) {
                    $storedMediaPaths = $this->media->attachMedia($post, $files, [], 'media');
                }

                $this->syncThreadActivity($thread);

                return $post->load(['author', 'media']);
            });
        } catch (\Throwable $e) {
            $this->media->deleteMediaPaths($storedMediaPaths);

            throw $e;
        }

        $threadAuthor = $thread->author;
        if ($threadAuthor && $threadAuthor->id !== $author->id) {
            $threadAuthor->notify(new ThreadRepliedNotification($thread, $post, $author));
        }

        return $post;
    }

    /**
     * @param  list<UploadedFile>  $files
     * @param  list<int>  $removeMediaIds
     */
    public function updatePost(Post $post, string $body, array $files = [], array $removeMediaIds = []): Post
    {
        $storedMediaPaths = [];

        try {
            return DB::transaction(function () use ($post, $body, $files, $removeMediaIds, &$storedMediaPaths): Post {
                $nextBody = trim($body);
                $hasMediaChanges = ! empty($files) || ! empty($removeMediaIds);

                if ($post->body !== $nextBody || $hasMediaChanges) {
                    $post->body = $nextBody;
                    $post->edited_at = now();
                    $post->save();
                }

                if ($hasMediaChanges) {
                    $storedMediaPaths = $this->media->attachMedia($post, $files, $removeMediaIds, 'media');
                }

                return $post->fresh(['media']);
            });
        } catch (\Throwable $e) {
            $this->media->deleteMediaPaths($storedMediaPaths);

            throw $e;
        }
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

        $openingPost = $thread->openingPost()->first();
        if ($openingPost) {
            app(SocialPostService::class)->syncCommentsCount($openingPost);
        }
    }
}
