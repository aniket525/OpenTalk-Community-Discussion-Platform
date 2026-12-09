<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Post;
use App\Models\Thread;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ThreadService
{
    /**
     * Create a thread and its opening post atomically.
     *
     * @param  array{title: string, body: string}  $data
     */
    public function createThread(User $author, Category $category, array $data): Thread
    {
        return DB::transaction(function () use ($author, $category, $data): Thread {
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

            return $thread->load(['category', 'author', 'openingPost']);
        });
    }

    /**
     * Update a thread's title, category (optional), and opening post body.
     *
     * @param  array{title: string, body: string, category_id?: int}  $data
     */
    public function updateThread(Thread $thread, array $data): Thread
    {
        return DB::transaction(function () use ($thread, $data): Thread {
            $thread->title = trim($data['title']);

            if (isset($data['category_id'])) {
                $thread->category_id = (int) $data['category_id'];
            }

            $thread->save();

            $openingPost = $thread->openingPost()->first();

            if ($openingPost) {
                $nextBody = trim($data['body']);
                if ($openingPost->body !== $nextBody) {
                    $openingPost->body = $nextBody;
                    $openingPost->edited_at = now();
                    $openingPost->save();
                }
            }

            return $thread->refresh()->load(['category', 'author', 'openingPost']);
        });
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
