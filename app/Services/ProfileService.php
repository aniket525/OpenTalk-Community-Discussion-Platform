<?php

namespace App\Services;

use App\Enums\ProfileRoleKey;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ProfileService
{
    public function __construct(private readonly MediaUploadService $media) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateProfile(
        User $user,
        array $data,
        ?UploadedFile $avatar = null,
        ?UploadedFile $cover = null
    ): User {
        $oldPathsToDelete = [];
        $newlyStoredPaths = [];

        try {
            $updatedUser = DB::transaction(function () use ($user, $data, $avatar, $cover, &$oldPathsToDelete, &$newlyStoredPaths): User {
                $user->forceFill([
                    'name' => trim((string) $data['name']),
                    'username' => Str::lower(trim((string) $data['username'])),
                    'bio' => isset($data['bio']) ? (trim((string) $data['bio']) ?: null) : $user->bio,
                ])->save();

                $profile = $user->profile()->firstOrNew(['user_id' => $user->id]);

                if ($avatar !== null) {
                    $stored = $this->media->storeImage($avatar, 'avatars', 2048, 'avatar');
                    $newlyStoredPaths[] = $stored['path'];
                    if ($profile->avatar_path && $profile->avatar_path !== $stored['path']) {
                        $oldPathsToDelete[] = $profile->avatar_path;
                    }
                    $profile->avatar_path = $stored['path'];
                } elseif (! empty($data['remove_avatar'])) {
                    if ($profile->avatar_path) {
                        $oldPathsToDelete[] = $profile->avatar_path;
                    }
                    $profile->avatar_path = null;
                }

                if ($cover !== null) {
                    $stored = $this->media->storeImage($cover, 'covers', 4096, 'cover');
                    $newlyStoredPaths[] = $stored['path'];
                    if ($profile->cover_path && $profile->cover_path !== $stored['path']) {
                        $oldPathsToDelete[] = $profile->cover_path;
                    }
                    $profile->cover_path = $stored['path'];
                } elseif (! empty($data['remove_cover'])) {
                    if ($profile->cover_path) {
                        $oldPathsToDelete[] = $profile->cover_path;
                    }
                    $profile->cover_path = null;
                }

                $profile->location = array_key_exists('location', $data)
                    ? (trim((string) $data['location']) ?: null)
                    : $profile->location;
                $profile->website = array_key_exists('website', $data)
                    ? (trim((string) $data['website']) ?: null)
                    : $profile->website;
                $profile->education = array_key_exists('education', $data)
                    ? (trim((string) $data['education']) ?: null)
                    : $profile->education;
                $profile->profession = array_key_exists('profession', $data)
                    ? (trim((string) $data['profession']) ?: null)
                    : $profile->profession;
                if (array_key_exists('birth_date', $data)) {
                    $profile->birth_date = $data['birth_date'] ?: null;
                }
                $profile->save();

                if (array_key_exists('role_keys', $data)) {
                    $roleKeys = collect($data['role_keys'] ?? [])
                        ->filter(fn ($key) => in_array($key, ProfileRoleKey::values(), true))
                        ->unique()
                        ->take(5)
                        ->values();

                    $user->profileRoles()->delete();
                    foreach ($roleKeys as $key) {
                        $user->profileRoles()->create(['role_key' => $key]);
                    }
                }

                if (array_key_exists('skills_text', $data)) {
                    $skills = collect(explode(',', (string) ($data['skills_text'] ?? '')))
                        ->map(fn ($s) => Str::limit(trim($s), 64, ''))
                        ->filter()
                        ->unique(fn ($s) => Str::lower($s))
                        ->take(15)
                        ->values();

                    $user->skills()->delete();
                    foreach ($skills as $skill) {
                        $user->skills()->create(['name' => $skill]);
                    }
                }

                if (array_key_exists('interests_text', $data)) {
                    $interests = collect(explode(',', (string) ($data['interests_text'] ?? '')))
                        ->map(fn ($s) => Str::limit(trim($s), 64, ''))
                        ->filter()
                        ->unique(fn ($s) => Str::lower($s))
                        ->take(15)
                        ->values();

                    $user->interests()->delete();
                    foreach ($interests as $interest) {
                        $user->interests()->create(['name' => $interest]);
                    }
                }

                if ($this->hasPrivacyPayload($data)) {
                    $user->privacySettings()->updateOrCreate(
                        ['user_id' => $user->id],
                        [
                            'is_private' => (bool) ($data['is_private'] ?? false),
                            'require_follow_approval' => (bool) ($data['require_follow_approval'] ?? ($data['is_private'] ?? false)),
                            'profile_visibility' => $data['profile_visibility'] ?? 'public',
                            'activity_visibility' => $data['activity_visibility'] ?? 'public',
                            'likes_visibility' => $data['likes_visibility'] ?? 'public',
                            'message_permission' => $data['message_permission'] ?? 'everyone',
                        ]
                    );
                }

                return $user->fresh(['profile', 'profileRoles', 'skills', 'interests', 'privacySettings']);
            });
        } catch (\Throwable $e) {
            foreach (array_unique($newlyStoredPaths) as $orphanPath) {
                $this->media->deletePath($orphanPath);
            }

            throw $e;
        }

        foreach (array_unique($oldPathsToDelete) as $oldPath) {
            $this->media->deletePath($oldPath);
        }

        return $updatedUser;
    }

    public function canViewFullProfile(?User $viewer, User $target): bool
    {
        if ($viewer && ($viewer->id === $target->id || $viewer->isAdmin())) {
            return true;
        }

        if ($viewer && ($target->hasBlocked($viewer) || $viewer->hasBlocked($target))) {
            return false;
        }

        $privacy = $target->privacySettings;
        if (! $privacy) {
            return true;
        }

        if ($privacy->profile_visibility === 'private') {
            return false;
        }

        if ($privacy->is_private || $privacy->profile_visibility === 'followers') {
            return $viewer !== null && $viewer->hasFollowed($target);
        }

        return true;
    }

    public function canViewActivity(?User $viewer, User $target): bool
    {
        if (! $this->canViewFullProfile($viewer, $target)) {
            return false;
        }

        if ($viewer && ($viewer->id === $target->id || $viewer->isAdmin())) {
            return true;
        }

        $visibility = $target->privacySettings?->activity_visibility ?? 'public';

        return match ($visibility) {
            'private' => false,
            'followers' => $viewer !== null && $viewer->hasFollowed($target),
            default => true,
        };
    }

    public function canViewLikes(?User $viewer, User $target): bool
    {
        if (! $this->canViewFullProfile($viewer, $target)) {
            return false;
        }

        if ($viewer && ($viewer->id === $target->id || $viewer->isAdmin())) {
            return true;
        }

        $visibility = $target->privacySettings?->likes_visibility ?? 'public';

        return match ($visibility) {
            'private' => false,
            'followers' => $viewer !== null && $viewer->hasFollowed($target),
            default => true,
        };
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function hasPrivacyPayload(array $data): bool
    {
        foreach (['is_private', 'require_follow_approval', 'profile_visibility', 'activity_visibility', 'likes_visibility', 'message_permission'] as $key) {
            if (array_key_exists($key, $data)) {
                return true;
            }
        }

        return false;
    }
}
