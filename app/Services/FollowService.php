<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserFollower;
use App\Notifications\SocialInteractionNotification;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FollowService
{
    /**
     * Toggle following status between two users.
     *
     * @return 'accepted'|'pending'|'unfollowed'
     */
    public function toggleFollow(User $follower, User $target): string
    {
        if ($follower->id === $target->id) {
            throw ValidationException::withMessages([
                'user' => 'You cannot follow your own account.',
            ]);
        }

        if ($target->isDeactivated() || $target->hasBlocked($follower) || $follower->hasBlocked($target)) {
            throw ValidationException::withMessages([
                'user' => 'Unable to follow this user.',
            ]);
        }

        return DB::transaction(function () use ($follower, $target): string {
            $freshTarget = User::query()->with('privacySettings')->whereKey($target->id)->lockForUpdate()->firstOrFail();

            if ($freshTarget->isDeactivated() || $freshTarget->hasBlockRelationshipWith($follower)) {
                throw ValidationException::withMessages([
                    'user' => 'Unable to follow this user.',
                ]);
            }

            $existing = UserFollower::query()
                ->where('follower_id', $follower->id)
                ->where('following_id', $freshTarget->id)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                $existing->delete();

                return 'unfollowed';
            }

            $requiresApproval = (bool) ($freshTarget->privacySettings?->is_private || $freshTarget->privacySettings?->require_follow_approval);
            $status = $requiresApproval ? 'pending' : 'accepted';

            try {
                UserFollower::create([
                    'follower_id' => $follower->id,
                    'following_id' => $freshTarget->id,
                    'status' => $status,
                    'accepted_at' => $status === 'accepted' ? now() : null,
                ]);
            } catch (UniqueConstraintViolationException) {
                $raced = UserFollower::query()
                    ->where('follower_id', $follower->id)
                    ->where('following_id', $freshTarget->id)
                    ->first();

                return $raced?->status ?? $status;
            }

            $eventType = $status === 'pending' ? 'follow_request' : 'follow';
            $alreadyNotified = $freshTarget->notifications()
                ->where('type', SocialInteractionNotification::class)
                ->where('data->type', $eventType)
                ->where('data->actor_username', $follower->username)
                ->whereNull('read_at')
                ->exists();

            if (! $alreadyNotified) {
                $freshTarget->notify(new SocialInteractionNotification(
                    $eventType,
                    $follower->name,
                    $follower->username,
                    $status === 'pending'
                        ? "{$follower->name} requested to follow you"
                        : "{$follower->name} started following you",
                    '@'.$follower->username,
                    $status === 'pending'
                        ? route('follows.requests')
                        : route('profiles.show', $follower),
                    ['follower_id' => $follower->id]
                ));
            }

            return $status;
        });
    }

    public function approveRequest(User $owner, User $requester): void
    {
        DB::transaction(function () use ($owner, $requester): void {
            if ($owner->hasBlockRelationshipWith($requester) || $requester->isDeactivated()) {
                UserFollower::query()
                    ->where('follower_id', $requester->id)
                    ->where('following_id', $owner->id)
                    ->delete();

                throw ValidationException::withMessages([
                    'user' => 'Cannot approve follow request from this user.',
                ]);
            }

            $record = UserFollower::query()
                ->where('follower_id', $requester->id)
                ->where('following_id', $owner->id)
                ->where('status', 'pending')
                ->lockForUpdate()
                ->firstOrFail();

            $record->update([
                'status' => 'accepted',
                'accepted_at' => now(),
            ]);

            $requester->notify(new SocialInteractionNotification(
                'follow',
                $owner->name,
                $owner->username,
                "{$owner->name} approved your follow request",
                '@'.$owner->username,
                route('profiles.show', $owner),
                ['following_id' => $owner->id]
            ));
        });
    }

    public function rejectRequest(User $owner, User $requester): void
    {
        DB::transaction(function () use ($owner, $requester): void {
            UserFollower::query()
                ->where('follower_id', $requester->id)
                ->where('following_id', $owner->id)
                ->where('status', 'pending')
                ->lockForUpdate()
                ->delete();
        });
    }
}
