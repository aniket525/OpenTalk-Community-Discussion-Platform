<?php

namespace App\Models;

use App\Enums\ModerationAction;
use Database\Factories\ModerationLogFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

class ModerationLog extends Model
{
    /** @use HasFactory<ModerationLogFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'moderator_id',
        'category_id',
        'subject_type',
        'subject_id',
        'action',
        'reason',
        'metadata',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'action' => ModerationAction::class,
            'metadata' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new LogicException('Moderation audit logs are immutable.');
        });

        static::deleting(function (): never {
            throw new LogicException('Moderation audit logs cannot be deleted.');
        });
    }

    public function moderator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'moderator_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }
}
