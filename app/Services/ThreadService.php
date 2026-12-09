<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Post;
use App\Models\Thread;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ThreadService
{
    public function __construct(private readonly MediaUploadService $media) {}

    /**
     * Create a thread and its opening post atomically.
     *
     * @param  array{title: string, body: string}  $data
     * @param  list<UploadedFile>  $files
     */
    public function createThread(User $author, Category $category, array $data, array $files = []): Thread
    {
        $storedMediaPaths = [];

        try {
            return DB::transaction(function () use ($author, $category, $data, $files, &$storedMediaPaths): Thread {
                $now = now();

                $thread = new Thread([
                    'category_id' => $category->id,
                    'user_id' => $author->id,
                    'title' => trim($data['title']),
                    'slug' => $this->generateUniqueSlug($data['title']),
                    'last_posted_at' => $now,
                ]);
                $thread->posts_count = 1;
                $thread->save();

                $openingPost = Post::create([
                    'thread_id' => $thread->id,
                    'user_id' => $author->id,
                    'body' => trim($data['body']),
                    'is_opening' => true,
                ]);

                $thread->attachOpeningPost($openingPost);

                if (! empty($files)) {
                    $storedMediaPaths = $this->media->attachMedia($openingPost, $files, [], 'media');
                }

                return $thread->load(['category', 'author', 'openingPost.media']);
            });
        } catch (\Throwable $e) {
            $this->media->deleteMediaPaths($storedMediaPaths);

            throw $e;
        }
    }

    /**
     * Update a thread's title, category (optional), and opening post body/media.
     *
     * @param  array{title: string, body: string, category_id?: int}  $data
     * @param  list<UploadedFile>  $files
     * @param  list<int>  $removeMediaIds
     */
    public function updateThread(Thread $thread, array $data, array $files = [], array $removeMediaIds = []): Thread
    {
        $storedMediaPaths = [];

        try {
            return DB::transaction(function () use ($thread, $data, $files, $removeMediaIds, &$storedMediaPaths): Thread {
                $thread->title = trim($data['title']);

                if (isset($data['category_id'])) {
                    $thread->category_id = (int) $data['category_id'];
                }

                $thread->save();

                $openingPost = $thread->openingPost()->first();

                if ($openingPost) {
                    $nextBody = trim($data['body']);
                    $hasMediaChanges = ! empty($files) || ! empty($removeMediaIds);
                    if ($openingPost->body !== $nextBody || $hasMediaChanges) {
                        $openingPost->body = $nextBody;
                        $openingPost->edited_at = now();
                        $openingPost->save();
                    }

                    if ($hasMediaChanges) {
                        $storedMediaPaths = $this->media->attachMedia($openingPost, $files, $removeMediaIds, 'media');
                    }
                }

                return $thread->refresh()->load(['category', 'author', 'openingPost.media']);
            });
        } catch (\Throwable $e) {
            $this->media->deleteMediaPaths($storedMediaPaths);

            throw $e;
        }
    }

    /**
     * Soft-delete a thread while preserving database history.
     */
    public function deleteThread(Thread $thread): void
    {
        DB::transaction(function () use ($thread): void {
            $thread->delete();
        });
    }

    public function recordView(Thread $thread): void
    {
        $thread->increment('views_count');
    }

    private function generateUniqueSlug(string $title): string
    {
        $base = Str::slug($title);
        $base = $base !== '' ? Str::limit($base, 175, '') : 'thread';
        $slug = $base;
        $suffix = 2;

        while (Thread::withTrashed()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix;
            $suffix++;
        }

        return $slug;
    }
}
