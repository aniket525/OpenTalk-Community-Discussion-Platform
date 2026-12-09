<?php

namespace App\Models;

use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'username',
        'email',
        'password',
        'bio',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'suspended_until' => 'datetime',
            'is_permanently_suspended' => 'boolean',
            'last_active_at' => 'datetime',
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    public function isModerator(): bool
    {
        return $this->role === UserRole::Moderator;
    }

    public function isMember(): bool
    {
        return $this->role === UserRole::Member;
    }

    public function hasRole(UserRole|string ...$roles): bool
    {
        $current = $this->role?->value;

        foreach ($roles as $role) {
            $value = $role instanceof UserRole ? $role->value : $role;
            if ($current === $value) {
                return true;
            }
        }

        return false;
    }

    public function isSuspended(): bool
    {
        return $this->is_permanently_suspended
            || ($this->suspended_until !== null && $this->suspended_until->isFuture());
    }

    public function isPermanentlySuspended(): bool
    {
        return (bool) $this->is_permanently_suspended;
    }

    public function moderatedCategories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'category_moderator')
            ->withPivot('assigned_by')
            ->withTimestamps();
    }

    public function moderatesCategory(Category|int $category): bool
    {
        if ($this->isAdmin()) {
            return true;
        }

        if (! $this->isModerator()) {
            return false;
        }

        $categoryId = $category instanceof Category ? $category->id : $category;

        return $this->moderatedCategories()->where('categories.id', $categoryId)->exists();
    }

    public function threads(): HasMany
    {
        return $this->hasMany(Thread::class);
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    public function votes(): HasMany
    {
        return $this->hasMany(Vote::class);
    }

    public function reportsFiled(): HasMany
    {
        return $this->hasMany(Report::class, 'reporter_id');
    }

    public function reportsResolved(): HasMany
    {
        return $this->hasMany(Report::class, 'resolved_by');
    }

    public function moderationLogs(): HasMany
    {
        return $this->hasMany(ModerationLog::class, 'moderator_id');
    }
}
