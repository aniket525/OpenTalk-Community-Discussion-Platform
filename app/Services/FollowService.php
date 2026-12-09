<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserFollower;
use App\Notifications\SocialInteractionNotification;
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
            $existing = UserFollower::query()
                ->where('follower_id', $follower->id)
                ->where('following_id', $target->id)
                ->first();

            if ($existing) {
                $existing->delete();

                return 'unfollowed';
            }

            $requiresApproval = (bool) ($target->privacySettings?->is_private || $target->privacySettings?->require_follow_approval);
            $status = $requiresApproval ? 'pending' : 'accepted';

            UserFollower::create([
                'follower_id' => $follower->id,
                'following_id' => $target->id,
                'status' => $status,
                'accepted_at' => $status === 'accepted' ? now() : null,
            ]);

            $eventType = $status === 'pending' ? 'follow_request' : 'follow';
            $alreadyNotified = $target->notifications()
                ->where('type', SocialInteractionNotification::class)
                ->where('data->type', $eventType)
                ->where('data->actor_username', $follower->username)
                ->whereNull('read_at')
                ->exists();

            if (! $alreadyNotified) {
                $target->notify(new SocialInteractionNotification(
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
        $record = UserFollower::query()
            ->where('follower_id', $requester->id)
            ->where('following_id', $owner->id)
            ->where('status', 'pending')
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
    }

    public function rejectRequest(User $owner, User $requester): void
    {
        UserFollower::query()
            ->where('follower_id', $requester->id)
            ->where('following_id', $owner->id)
            ->where('status', 'pending')
            ->delete();
    }
}
