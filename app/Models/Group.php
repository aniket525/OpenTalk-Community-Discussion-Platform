<?php

namespace App\Models;

use App\Enums\GroupRole;
use App\Enums\GroupVisibility;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

class Group extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'owner_id',
        'community_id',
        'name',
        'slug',
        'description',
        'avatar_path',
        'cover_path',
        'visibility',
        'join_policy',
        'members_count',
        'posts_count',
        'is_archived',
    ];

    protected function casts(): array
    {
        return [
            'visibility' => GroupVisibility::class,
            'members_count' => 'integer',
            'posts_count' => 'integer',
            'is_archived' => 'boolean',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function community(): BelongsTo
    {
        return $this->belongsTo(Community::class);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(GroupMember::class);
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'group_members')
            ->withPivot(['role', 'status', 'restricted_until', 'joined_at'])
            ->withTimestamps();
    }

    public function joinRequests(): HasMany
    {
        return $this->hasMany(GroupJoinRequest::class);
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(GroupInvitation::class);
    }

    public function announcements(): HasMany
    {
        return $this->hasMany(GroupAnnouncement::class)->latest();
    }

    public function rules(): HasMany
    {
        return $this->hasMany(GroupRule::class)->orderBy('sort_order');
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    public function moderationLogs(): HasMany
    {
        return $this->hasMany(GroupModerationLog::class)->latest('created_at');
    }

    public function isPublic(): bool
    {
        return $this->visibility === GroupVisibility::Public;
    }

    public function isPrivate(): bool
    {
        return $this->visibility === GroupVisibility::Private;
    }

    public function isHidden(): bool
    {
        return $this->visibility === GroupVisibility::Hidden;
    }

    public function memberRecord(?User $user): ?GroupMember
    {
        if (! $user) {
            return null;
        }

        return $this->memberships()
            ->where('user_id', $user->id)
            ->first();
    }

    public function hasActiveMember(?User $user): bool
    {
        $record = $this->memberRecord($user);

        return $record !== null && $record->status !== 'banned';
    }

    public function roleFor(?User $user): ?GroupRole
    {
        if (! $user) {
            return null;
        }

        if ($this->owner_id === $user->id) {
            return GroupRole::Owner;
        }

        $record = $this->memberRecord($user);

        return $record && $record->status !== 'banned' ? $record->role : null;
    }

    public function avatarUrl(): ?string
    {
        $path = UserProfile::normalizePublicPath($this->avatar_path);

        return $path ? Storage::disk('public')->url($path) : null;
    }

    public function coverUrl(): ?string
    {
        $path = UserProfile::normalizePublicPath($this->cover_path);

        return $path ? Storage::disk('public')->url($path) : null;
    }
}
