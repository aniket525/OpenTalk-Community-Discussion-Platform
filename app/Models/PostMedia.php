<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class PostMedia extends Model
{
    protected $table = 'post_media';

    protected $fillable = [
        'post_id',
        'disk',
        'path',
        'media_type',
        'original_name',
        'mime_type',
        'size_bytes',
        'alt_text',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    public function isVideo(): bool
    {
        return $this->media_type === 'video' || Str::startsWith((string) $this->mime_type, 'video/');
    }

    public function isImage(): bool
    {
        return ! $this->isVideo();
    }

    public function humanSize(): string
    {
        if ($this->size_bytes >= 1048576) {
            return number_format($this->size_bytes / 1048576, 1).' MB';
        }

        return max(1, (int) round($this->size_bytes / 1024)).' KB';
    }

    public function url(): string
    {
        return route('media.show', $this);
    }
}
