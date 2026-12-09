<?php

namespace App\Models;

use App\Services\MediaUploadService;
use Database\Factories\ThreadFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use InvalidArgumentException;

class Thread extends Model
{
    /** @use HasFactory<ThreadFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'category_id',
        'user_id',
        'title',
        'slug',
        'last_posted_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_pinned' => 'boolean',
            'is_locked' => 'boolean',
            'is_hidden' => 'boolean',
            'posts_count' => 'integer',
            'views_count' => 'integer',
            'last_posted_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Thread $thread): void {
            if ($thread->opening_post_id !== null && $thread->isDirty('opening_post_id')) {
                $post = Post::withTrashed()->find($thread->opening_post_id);

                if (! $post || $post->thread_id !== $thread->id || ! $post->is_opening) {
                    throw new InvalidArgumentException('Opening post must belong to this thread and be marked as an opening post.');
                }
            }
        });

        static::forceDeleting(function (Thread $thread): void {
            $uploadService = app(MediaUploadService::class);
            $posts = $thread->posts()->withTrashed()->with('media')->get();
            foreach ($posts as $post) {
                foreach ($post->media as $mediaItem) {
                    $uploadService->deletePostMediaFile($mediaItem);
                }
            }
        });
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function user(): BelongsTo
    {
        return $this->author();
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    public function openingPost(): HasOne
    {
        return $this->hasOne(Post::class)->where('is_opening', true);
    }

    public function openingPostRecord(): BelongsTo
    {
        return $this->belongsTo(Post::class, 'opening_post_id');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(Post::class)->where('is_opening', false);
    }

    public function reports(): MorphMany
    {
        return $this->morphMany(Report::class, 'reportable');
    }

    public function moderationLogs(): MorphMany
    {
        return $this->morphMany(ModerationLog::class, 'subject');
    }

    /**
     * Link the thread's first post as its verified opening message.
     */
    public function attachOpeningPost(Post $post): void
    {
        if ($post->thread_id !== $this->id) {
            throw new InvalidArgumentException('Opening post must belong to the target thread.');
        }

        if (! $post->is_opening) {
            $post->is_opening = true;
            $post->save();
        }

        $this->opening_post_id = $post->id;
        $this->save();
    }
}
