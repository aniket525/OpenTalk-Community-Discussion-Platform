<?php

namespace App\Models;

use App\Services\MediaUploadService;
use Database\Factories\PostFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use InvalidArgumentException;

class Post extends Model
{
    /** @use HasFactory<PostFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'thread_id',
        'parent_id',
        'quoted_post_id',
        'community_id',
        'group_id',
        'user_id',
        'body',
        'is_opening',
        'visibility',
        'is_pinned',
        'edited_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_opening' => 'boolean',
            'is_hidden' => 'boolean',
            'is_pinned' => 'boolean',
            'score' => 'integer',
            'likes_count' => 'integer',
            'reposts_count' => 'integer',
            'comments_count' => 'integer',
            'edited_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Post $post): void {
            if ($post->is_opening && $post->thread_id !== null) {
                $existingOpening = static::withTrashed()
                    ->where('thread_id', $post->thread_id)
                    ->where('is_opening', true)
                    ->when($post->exists, fn ($q) => $q->whereKeyNot($post->getKey()))
                    ->exists();

                if ($existingOpening) {
                    throw new InvalidArgumentException('A thread can only have one opening post.');
                }
            }
        });

        static::forceDeleting(function (Post $post): void {
            $post->loadMissing('media');
            $uploadService = app(MediaUploadService::class);
            foreach ($post->media as $mediaItem) {
                $uploadService->deletePostMediaFile($mediaItem);
            }
        });
    }

    public function thread(): BelongsTo
    {
        return $this->belongsTo(Thread::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function user(): BelongsTo
    {
        return $this->author();
    }

    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    public function votes(): HasMany
    {
        return $this->hasMany(Vote::class);
    }

    public function reports(): MorphMany
    {
        return $this->morphMany(Report::class, 'reportable');
    }

    public function moderationLogs(): MorphMany
    {
        return $this->morphMany(ModerationLog::class, 'subject');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Post::class, 'parent_id');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(Post::class, 'parent_id');
    }

    public function quotedPost(): BelongsTo
    {
        return $this->belongsTo(Post::class, 'quoted_post_id');
    }

    public function quotes(): HasMany
    {
        return $this->hasMany(Post::class, 'quoted_post_id');
    }

    public function community(): BelongsTo
    {
        return $this->belongsTo(Community::class);
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    public function media(): HasMany
    {
        return $this->hasMany(PostMedia::class)->orderBy('sort_order');
    }

    public function hashtags(): BelongsToMany
    {
        return $this->belongsToMany(Hashtag::class, 'post_hashtags')
            ->withPivot('created_at');
    }

    public function likes(): HasMany
    {
        return $this->hasMany(PostLike::class);
    }

    public function reposts(): HasMany
    {
        return $this->hasMany(Repost::class);
    }

    public function bookmarks(): HasMany
    {
        return $this->hasMany(Bookmark::class);
    }
}
