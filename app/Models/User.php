<?php

namespace App\Models;

use App\Enums\GroupRole;
use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $attributes = [
        'is_active' => true,
    ];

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
            'is_active' => 'boolean',
            'deactivated_at' => 'datetime',
            'deletion_requested_at' => 'datetime',
            'onboarding_completed_at' => 'datetime',
            'last_active_at' => 'datetime',
        ];
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === UserRole::SuperAdmin;
    }

    public function isAdmin(): bool
    {
        return in_array($this->role, [UserRole::Admin, UserRole::SuperAdmin], true);
    }

    public function isModerator(): bool
    {
        return $this->role === UserRole::Moderator;
    }

    public function isMember(): bool
    {
        return $this->role === UserRole::Member;
    }

    public function isDeactivated(): bool
    {
        return $this->is_active === false || $this->deactivated_at !== null;
    }

    public function hasRole(UserRole|string ...$roles): bool
    {
        $current = $this->role?->value;

        foreach ($roles as $role) {
            $value = $role instanceof UserRole ? $role->value : $role;
            if ($current === $value) {
                return true;
            }
            if ($value === UserRole::Admin->value && $this->role === UserRole::SuperAdmin) {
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

    public function commentVotes(): HasMany
    {
        return $this->hasMany(CommentVote::class);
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

    public function profile(): HasOne
    {
        return $this->hasOne(UserProfile::class);
    }

    public function privacySettings(): HasOne
    {
        return $this->hasOne(ProfilePrivacySetting::class);
    }

    public function notificationPreferences(): HasOne
    {
        return $this->hasOne(NotificationPreference::class);
    }

    public function preferences(): HasOne
    {
        return $this->hasOne(UserPreference::class);
    }

    public function profileRoles(): HasMany
    {
        return $this->hasMany(ProfileRole::class);
    }

    public function interests(): HasMany
    {
        return $this->hasMany(UserInterest::class);
    }

    public function skills(): HasMany
    {
        return $this->hasMany(UserSkill::class);
    }

    public function followers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'user_followers', 'following_id', 'follower_id')
            ->withPivot(['status', 'accepted_at'])
            ->withTimestamps();
    }

    public function following(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'user_followers', 'follower_id', 'following_id')
            ->withPivot(['status', 'accepted_at'])
            ->withTimestamps();
    }

    public function followedHashtags(): BelongsToMany
    {
        return $this->belongsToMany(Hashtag::class, 'user_hashtags')
            ->withPivot('created_at');
    }

    public function likedPosts(): BelongsToMany
    {
        return $this->belongsToMany(Post::class, 'post_likes')
            ->withPivot('created_at');
    }

    public function repostedPosts(): BelongsToMany
    {
        return $this->belongsToMany(Post::class, 'reposts')
            ->withPivot('created_at');
    }

    public function bookmarkedPosts(): BelongsToMany
    {
        return $this->belongsToMany(Post::class, 'bookmarks')
            ->withPivot('created_at');
    }

    public function mutedWords(): HasMany
    {
        return $this->hasMany(MutedWord::class);
    }

    public function blockedUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'blocked_users', 'user_id', 'blocked_user_id')
            ->withPivot('created_at');
    }

    public function blockedByUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'blocked_users', 'blocked_user_id', 'user_id')
            ->withPivot('created_at');
    }

    public function hasBlockRelationshipWith(?User $other): bool
    {
        if (! $other || $other->id === $this->id) {
            return false;
        }

        return $this->hasBlocked($other) || $other->hasBlocked($this);
    }

    /**
     * @return list<int>
     */
    public function allBlockedUserIds(): array
    {
        $outgoing = $this->blockedUsers()->pluck('users.id')->all();
        $incoming = $this->blockedByUsers()->pluck('users.id')->all();

        return array_values(array_unique(array_map('intval', array_merge($outgoing, $incoming))));
    }

    public function communities(): BelongsToMany
    {
        return $this->belongsToMany(Community::class, 'community_members')
            ->withPivot(['role', 'joined_at'])
            ->withTimestamps();
    }

    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(Group::class, 'group_members')
            ->withPivot(['role', 'status', 'restricted_until', 'joined_at'])
            ->withTimestamps();
    }

    public function ownedGroups(): HasMany
    {
        return $this->hasMany(Group::class, 'owner_id');
    }

    public function conversations(): BelongsToMany
    {
        return $this->belongsToMany(Conversation::class, 'conversation_members')
            ->withPivot('last_read_at')
            ->withTimestamps();
    }

    public function userSessions(): HasMany
    {
        return $this->hasMany(UserSession::class);
    }

    public function warnings(): HasMany
    {
        return $this->hasMany(UserWarning::class);
    }

    public function avatarUrl(): ?string
    {
        return $this->profile?->avatarUrl();
    }

    public function coverUrl(): ?string
    {
        return $this->profile?->coverUrl();
    }

    public function hasFollowed(User $target): bool
    {
        return $this->following()
            ->where('users.id', $target->id)
            ->wherePivot('status', 'accepted')
            ->exists();
    }

    public function hasPendingFollowTo(User $target): bool
    {
        return $this->following()
            ->where('users.id', $target->id)
            ->wherePivot('status', 'pending')
            ->exists();
    }

    public function hasBlocked(User $target): bool
    {
        return $this->blockedUsers()->where('users.id', $target->id)->exists();
    }

    public function isInGroupRole(Group $group, GroupRole ...$roles): bool
    {
        $role = $group->roleFor($this);

        return $role !== null && in_array($role, $roles, true);
    }
}
