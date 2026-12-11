<?php

namespace App\Models;

use App\Services\SocialPostService;
use Database\Factories\CommentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Comment extends Model
{
    /** @use HasFactory<CommentFactory> */
    use HasFactory, SoftDeletes;

    protected static function booted(): void
    {
        $syncPostCount = static function (Comment $comment): void {
            $post = Post::withTrashed()->find($comment->post_id);
            if ($post && ! $post->trashed()) {
                app(SocialPostService::class)->syncCommentsCount($post);
            }
        };

        static::created($syncPostCount);
        static::deleted($syncPostCount);
        static::restored($syncPostCount);
        static::updated(function (Comment $comment) use ($syncPostCount): void {
            if ($comment->wasChanged('is_hidden') || $comment->wasChanged('post_id')) {
                $syncPostCount($comment);
            }
        });
    }

    /**
     * @var list<string>
     */
    protected $fillable = [
        'post_id',
        'parent_id',
        'user_id',
        'body',
        'edited_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_hidden' => 'boolean',
            'likes_count' => 'integer',
            'dislikes_count' => 'integer',
            'edited_at' => 'datetime',
        ];
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function user(): BelongsTo
    {
        return $this->author();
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
        return $this->belongsTo(Comment::class, 'parent_id');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(Comment::class, 'parent_id');
    }

    public function visibleReplies(): HasMany
    {
        return $this->hasMany(Comment::class, 'parent_id')
            ->where('is_hidden', false)
            ->whereHas('author', fn ($query) => $query->where('is_active', true));
    }

    public function votes(): HasMany
    {
        return $this->hasMany(CommentVote::class);
    }

    public function likes(): HasMany
    {
        return $this->votes()->where('vote_type', 1);
    }

    public function dislikes(): HasMany
    {
        return $this->votes()->where('vote_type', -1);
    }
}
