<?php

namespace App\Models;

use Database\Factories\CategoryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Category extends Model
{
    /** @use HasFactory<CategoryFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'slug',
        'description',
        'color',
        'sort_order',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function moderators(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'category_moderator')
            ->withPivot('assigned_by')
            ->withTimestamps();
    }

    public function threads(): HasMany
    {
        return $this->hasMany(Thread::class);
    }

    public function latestVisibleThread(): HasOne
    {
        return $this->hasOne(Thread::class)
            ->ofMany(
                ['last_posted_at' => 'max', 'id' => 'max'],
                fn ($query) => $query->where('is_hidden', false)
            );
    }

    public function reports(): HasMany
    {
        return $this->hasMany(Report::class);
    }

    public function moderationLogs(): HasMany
    {
        return $this->hasMany(ModerationLog::class);
    }

    public function community(): HasOne
    {
        return $this->hasOne(Community::class);
    }
}
