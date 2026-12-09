<?php

namespace App\Policies;

use App\Enums\GroupRole;
use App\Models\Group;
use App\Models\User;

class GroupPolicy
{
    public function discover(?User $user, Group $group): bool
    {
        if (! $group->isHidden()) {
            return true;
        }

        if (! $user) {
            return false;
        }

        return $user->isAdmin()
            || $group->hasActiveMember($user)
            || $group->invitations()->where('invitee_id', $user->id)->where('status', 'pending')->exists();
    }

    public function viewDiscussions(?User $user, Group $group): bool
    {
        if ($group->isPublic()) {
            return true;
        }

        if (! $user) {
            return false;
        }

        return $user->isAdmin() || $group->hasActiveMember($user);
    }

    public function post(User $user, Group $group): bool
    {
        if ($user->isSuspended() || ! $user->hasVerifiedEmail() || $group->is_archived) {
            return false;
        }

        $member = $group->memberRecord($user);

        return $member !== null && $member->status !== 'banned' && ! $member->isRestricted();
    }

    public function manageSettings(User $user, Group $group): bool
    {
        if ($user->isSuspended() || ! $user->hasVerifiedEmail()) {
            return false;
        }

        return $user->isAdmin() || $user->isInGroupRole($group, GroupRole::Owner, GroupRole::Admin);
    }

    public function deleteGroup(User $user, Group $group): bool
    {
        if ($user->isSuspended() || ! $user->hasVerifiedEmail()) {
            return false;
        }

        return $group->owner_id === $user->id || $user->isAdmin();
    }

    public function manageMembers(User $user, Group $group): bool
    {
        return $this->manageSettings($user, $group);
    }

    public function moderate(User $user, Group $group): bool
    {
        if ($user->isSuspended() || ! $user->hasVerifiedEmail()) {
            return false;
        }

        return $user->isAdmin()
            || $user->isInGroupRole($group, GroupRole::Owner, GroupRole::Admin, GroupRole::Moderator);
    }

    public function report(User $user, Group $group): bool
    {
        return ! $user->isSuspended()
            && $user->hasVerifiedEmail()
            && $this->discover($user, $group)
            && $group->owner_id !== $user->id;
    }
}
