<?php

namespace App\Services;

use App\Enums\GroupRole;
use App\Enums\GroupVisibility;
use App\Models\Comment;
use App\Models\Group;
use App\Models\GroupAnnouncement;
use App\Models\GroupInvitation;
use App\Models\GroupJoinRequest;
use App\Models\GroupMember;
use App\Models\GroupModerationLog;
use App\Models\GroupRule;
use App\Models\Post;
use App\Models\User;
use App\Models\UserWarning;
use App\Notifications\SocialInteractionNotification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class GroupService
{
    public function __construct(private readonly MediaUploadService $media) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function createGroup(User $owner, array $data, ?UploadedFile $avatar = null, ?UploadedFile $cover = null): Group
    {
        return DB::transaction(function () use ($owner, $data, $avatar, $cover): Group {
            $slug = $this->uniqueSlug(! empty($data['slug']) ? (string) $data['slug'] : (string) $data['name']);
            $visibility = GroupVisibility::from($data['visibility']);
            $joinPolicy = $visibility === GroupVisibility::Hidden
                ? 'invite_only'
                : ($visibility === GroupVisibility::Private ? 'approval' : ($data['join_policy'] ?? 'open'));

            $avatarPath = $avatar ? $this->media->storeImage($avatar, 'groups', 2048, 'avatar')['path'] : null;
            $coverPath = $cover ? $this->media->storeImage($cover, 'groups', 4096, 'cover')['path'] : null;

            $group = Group::create([
                'owner_id' => $owner->id,
                'community_id' => ! empty($data['community_id']) ? (int) $data['community_id'] : null,
                'name' => trim((string) $data['name']),
                'slug' => $slug,
                'description' => isset($data['description']) ? trim((string) $data['description']) ?: null : null,
                'avatar_path' => $avatarPath,
                'cover_path' => $coverPath,
                'visibility' => $visibility,
                'join_policy' => $joinPolicy,
                'members_count' => 1,
                'posts_count' => 0,
            ]);

            GroupMember::create([
                'group_id' => $group->id,
                'user_id' => $owner->id,
                'role' => GroupRole::Owner,
                'status' => 'active',
                'joined_at' => now(),
            ]);

            if (! empty($data['initial_rule'])) {
                GroupRule::create([
                    'group_id' => $group->id,
                    'title' => Str::limit(trim((string) $data['initial_rule']), 140, ''),
                    'sort_order' => 1,
                ]);
            }

            return $group;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateGroup(Group $group, array $data, ?UploadedFile $avatar = null, ?UploadedFile $cover = null): Group
    {
        $oldPathsToDelete = [];
        $newlyStoredPaths = [];

        try {
            $updated = DB::transaction(function () use ($group, $data, $avatar, $cover, &$oldPathsToDelete, &$newlyStoredPaths): Group {
                if ($avatar) {
                    $stored = $this->media->storeImage($avatar, 'groups', 2048, 'avatar');
                    $newlyStoredPaths[] = $stored['path'];
                    if ($group->avatar_path && $group->avatar_path !== $stored['path']) {
                        $oldPathsToDelete[] = $group->avatar_path;
                    }
                    $group->avatar_path = $stored['path'];
                }

                if ($cover) {
                    $stored = $this->media->storeImage($cover, 'groups', 4096, 'cover');
                    $newlyStoredPaths[] = $stored['path'];
                    if ($group->cover_path && $group->cover_path !== $stored['path']) {
                        $oldPathsToDelete[] = $group->cover_path;
                    }
                    $group->cover_path = $stored['path'];
                }

                $visibility = isset($data['visibility']) ? GroupVisibility::from($data['visibility']) : $group->visibility;
                $joinPolicy = $visibility === GroupVisibility::Hidden
                    ? 'invite_only'
                    : ($visibility === GroupVisibility::Private ? 'approval' : ($data['join_policy'] ?? $group->join_policy));

                $group->fill([
                    'name' => trim((string) ($data['name'] ?? $group->name)),
                    'description' => array_key_exists('description', $data)
                        ? (trim((string) $data['description']) ?: null)
                        : $group->description,
                    'community_id' => array_key_exists('community_id', $data)
                        ? (! empty($data['community_id']) ? (int) $data['community_id'] : null)
                        : $group->community_id,
                    'visibility' => $visibility,
                    'join_policy' => $joinPolicy,
                ])->save();

                return $group;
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

        return $updated;
    }

    /**
     * @return 'joined'|'requested'
     */
    public function joinOrRequest(User $user, Group $group, ?string $message = null): string
    {
        $existing = $group->memberRecord($user);
        if ($existing) {
            if ($existing->status === 'banned') {
                throw ValidationException::withMessages(['group' => 'You cannot join this group.']);
            }

            return 'joined';
        }

        if ($group->isHidden()) {
            throw ValidationException::withMessages(['group' => 'Hidden groups are invitation-only.']);
        }

        return DB::transaction(function () use ($user, $group, $message): string {
            if ($group->isPublic() && $group->join_policy === 'open') {
                GroupMember::create([
                    'group_id' => $group->id,
                    'user_id' => $user->id,
                    'role' => GroupRole::Member,
                    'status' => 'active',
                    'joined_at' => now(),
                ]);

                $this->syncMembersCount($group);

                return 'joined';
            }

            GroupJoinRequest::updateOrCreate(
                ['group_id' => $group->id, 'user_id' => $user->id],
                ['status' => 'pending', 'message' => $message ? Str::limit(trim($message), 500, '') : null, 'reviewed_by' => null, 'reviewed_at' => null]
            );

            return 'requested';
        });
    }

    public function leaveGroup(User $user, Group $group): void
    {
        if ($group->owner_id === $user->id) {
            throw ValidationException::withMessages([
                'group' => 'Group owners cannot leave their own group. Delete the group instead.',
            ]);
        }

        $group->memberships()->where('user_id', $user->id)->where('status', '!=', 'banned')->delete();
        $this->syncMembersCount($group);
    }

    public function approveJoinRequest(User $actor, Group $group, GroupJoinRequest $joinRequest): void
    {
        DB::transaction(function () use ($actor, $group, $joinRequest): void {
            $joinRequest->update([
                'status' => 'approved',
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
            ]);

            GroupMember::updateOrCreate(
                ['group_id' => $group->id, 'user_id' => $joinRequest->user_id],
                ['role' => GroupRole::Member, 'status' => 'active', 'restricted_until' => null, 'joined_at' => now()]
            );

            $this->syncMembersCount($group);
            $this->log($group, $actor, 'member.approved', $joinRequest->user, null, 'Join request approved.');

            $joinRequest->user?->notify(new SocialInteractionNotification(
                'group_approved',
                $actor->name,
                $actor->username,
                "Your request to join {$group->name} was approved",
                $group->name,
                route('groups.show', $group),
                ['group_id' => $group->id]
            ));
        });
    }

    public function rejectJoinRequest(User $actor, Group $group, GroupJoinRequest $joinRequest): void
    {
        DB::transaction(function () use ($actor, $group, $joinRequest): void {
            $joinRequest->update([
                'status' => 'rejected',
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
            ]);

            $this->log($group, $actor, 'member.rejected', $joinRequest->user, null, 'Join request declined.');
        });
    }

    public function inviteUser(User $actor, Group $group, User $invitee): GroupInvitation
    {
        if ($invitee->isDeactivated() || $invitee->hasBlockRelationshipWith($actor)) {
            throw ValidationException::withMessages(['username' => 'This user cannot be invited.']);
        }

        $existingMember = $group->memberRecord($invitee);
        if ($existingMember?->status === 'banned') {
            throw ValidationException::withMessages(['username' => 'Banned users cannot be invited to this group.']);
        }

        if ($group->hasActiveMember($invitee)) {
            throw ValidationException::withMessages(['username' => 'This user is already a group member.']);
        }

        return DB::transaction(function () use ($actor, $group, $invitee): GroupInvitation {
            $invitation = GroupInvitation::updateOrCreate(
                ['group_id' => $group->id, 'invitee_id' => $invitee->id],
                ['inviter_id' => $actor->id, 'status' => 'pending', 'responded_at' => null]
            );

            $invitee->notify(new SocialInteractionNotification(
                'group_invite',
                $actor->name,
                $actor->username,
                "{$actor->name} invited you to join {$group->name}",
                $group->name,
                route('groups.show', $group),
                ['group_id' => $group->id, 'invitation_id' => $invitation->id]
            ));

            return $invitation;
        });
    }

    public function respondInvitation(User $invitee, GroupInvitation $invitation, bool $accept): void
    {
        if ($invitee->isDeactivated() || $invitation->invitee_id !== $invitee->id || $invitation->status !== 'pending') {
            throw ValidationException::withMessages(['invitation' => 'This invitation is no longer valid.']);
        }

        $group = $invitation->group;
        $existingMember = $group?->memberRecord($invitee);
        if ($existingMember && $existingMember->status === 'banned') {
            throw ValidationException::withMessages(['invitation' => 'You cannot join this group.']);
        }

        DB::transaction(function () use ($invitee, $invitation, $accept): void {
            $invitation->update([
                'status' => $accept ? 'accepted' : 'declined',
                'responded_at' => now(),
            ]);

            if ($accept) {
                GroupMember::updateOrCreate(
                    ['group_id' => $invitation->group_id, 'user_id' => $invitee->id],
                    ['role' => GroupRole::Member, 'status' => 'active', 'restricted_until' => null, 'joined_at' => now()]
                );

                $this->syncMembersCount($invitation->group);
            }
        });
    }

    public function assignRole(User $actor, Group $group, User $target, GroupRole $nextRole): void
    {
        if ($target->id === $group->owner_id || $nextRole === GroupRole::Owner) {
            throw ValidationException::withMessages(['role' => 'Group owner role cannot be changed this way.']);
        }

        $actorRole = $group->roleFor($actor);
        $targetRole = $group->roleFor($target);

        if (! $actor->isAdmin() && $actorRole !== GroupRole::Owner && ($nextRole === GroupRole::Admin || $targetRole === GroupRole::Admin)) {
            throw ValidationException::withMessages(['role' => 'Only the group owner can assign or modify Group Admins.']);
        }

        $membership = $group->memberRecord($target);
        if (! $membership || $membership->status === 'banned') {
            throw ValidationException::withMessages(['role' => 'User must be an active member first.']);
        }

        DB::transaction(function () use ($actor, $group, $target, $membership, $nextRole): void {
            $membership->update(['role' => $nextRole]);
            $this->log($group, $actor, 'member.role_updated', $target, null, "Assigned role: {$nextRole->label()}");

            $target->notify(new SocialInteractionNotification(
                'group_role',
                $actor->name,
                $actor->username,
                "Your role in {$group->name} is now {$nextRole->label()}",
                $group->name,
                route('groups.show', $group),
                ['group_id' => $group->id]
            ));
        });
    }

    public function moderateMember(User $actor, Group $group, User $target, string $action, string $reason, ?int $days = 3): void
    {
        $actorRole = $group->roleFor($actor);
        $targetRole = $group->roleFor($target);

        if ($target->id === $group->owner_id || (! $actor->isAdmin() && $actorRole && $targetRole && $targetRole->rank() >= $actorRole->rank())) {
            throw ValidationException::withMessages(['member' => 'Cannot moderate a group member with equal or higher group rank.']);
        }

        $membership = $group->memberRecord($target);
        if (! $membership) {
            throw ValidationException::withMessages(['member' => 'Member not found in group.']);
        }

        DB::transaction(function () use ($actor, $group, $target, $membership, $action, $reason, $days): void {
            if ($action === 'warn') {
                UserWarning::create([
                    'user_id' => $target->id,
                    'issued_by' => $actor->id,
                    'reason' => "[Group: {$group->name}] {$reason}",
                ]);
                $this->log($group, $actor, 'member.warned', $target, null, $reason);
            } elseif ($action === 'restrict') {
                $membership->update([
                    'status' => 'restricted',
                    'restricted_until' => now()->addDays(max(1, min($days ?? 3, 90))),
                ]);
                $this->log($group, $actor, 'member.restricted', $target, null, $reason);
            } elseif ($action === 'ban') {
                $membership->update([
                    'status' => 'banned',
                    'restricted_until' => null,
                ]);
                $this->syncMembersCount($group);
                $this->log($group, $actor, 'member.banned', $target, null, $reason);
            } elseif ($action === 'unban' || $action === 'unrestrict') {
                $membership->update([
                    'status' => 'active',
                    'restricted_until' => null,
                ]);
                $this->syncMembersCount($group);
                $this->log($group, $actor, 'member.restored', $target, null, $reason);
            } elseif ($action === 'remove') {
                $membership->delete();
                $this->syncMembersCount($group);
                $this->log($group, $actor, 'member.removed', $target, null, $reason);
            }
        });
    }

    public function createAnnouncement(User $actor, Group $group, string $title, string $body): GroupAnnouncement
    {
        return DB::transaction(function () use ($actor, $group, $title, $body): GroupAnnouncement {
            $announcement = GroupAnnouncement::create([
                'group_id' => $group->id,
                'user_id' => $actor->id,
                'title' => trim($title),
                'body' => trim($body),
                'is_pinned' => true,
            ]);

            $this->log($group, $actor, 'announcement.created', null, $announcement, $title);

            $members = $group->members()->wherePivot('status', 'active')->where('users.id', '!=', $actor->id)->get();
            foreach ($members as $member) {
                $member->notify(new SocialInteractionNotification(
                    'group_announcement',
                    $actor->name,
                    $actor->username,
                    "New announcement in {$group->name}: {$announcement->title}",
                    Str::limit($announcement->body, 140),
                    route('groups.show', $group),
                    ['group_id' => $group->id, 'announcement_id' => $announcement->id]
                ));
            }

            return $announcement;
        });
    }

    public function createRule(User $actor, Group $group, string $title, ?string $description, int $sortOrder = 0): GroupRule
    {
        $rule = GroupRule::create([
            'group_id' => $group->id,
            'title' => trim($title),
            'description' => $description ? trim($description) : null,
            'sort_order' => $sortOrder,
        ]);

        $this->log($group, $actor, 'rule.created', null, $rule, $title);

        return $rule;
    }

    public function togglePinPost(User $actor, Group $group, Post $post): void
    {
        if ($post->group_id !== $group->id) {
            abort(404);
        }

        $next = ! $post->is_pinned;
        $post->forceFill(['is_pinned' => $next])->save();
        $this->log($group, $actor, $next ? 'post.pinned' : 'post.unpinned', $post->author, $post, 'Updated group pin status.');
    }

    public function removeGroupPost(User $actor, Group $group, Post $post, string $reason): void
    {
        if ($post->group_id !== $group->id) {
            abort(404);
        }

        DB::transaction(function () use ($actor, $group, $post, $reason): void {
            $post->forceFill(['is_hidden' => true])->save();
            $this->log($group, $actor, 'post.removed', $post->author, $post, $reason);
        });
    }

    public function removeGroupComment(User $actor, Group $group, Comment $comment, string $reason): void
    {
        if ($comment->post?->group_id !== $group->id) {
            abort(404);
        }

        DB::transaction(function () use ($actor, $group, $comment, $reason): void {
            $comment->forceFill(['is_hidden' => true])->save();
            $this->log($group, $actor, 'comment.removed', $comment->author, $comment, $reason);
        });
    }

    private function log(Group $group, User $moderator, string $action, ?User $targetUser, ?object $subject, ?string $reason): void
    {
        GroupModerationLog::create([
            'group_id' => $group->id,
            'moderator_id' => $moderator->id,
            'target_user_id' => $targetUser?->id,
            'subject_type' => $subject ? $subject::class : null,
            'subject_id' => $subject?->id,
            'action' => $action,
            'reason' => $reason ? Str::limit(trim($reason), 500, '') : null,
            'created_at' => now(),
        ]);
    }

    private function syncMembersCount(Group $group): void
    {
        $count = $group->memberships()->where('status', '!=', 'banned')->count();
        $group->forceFill(['members_count' => $count])->save();
    }

    private function uniqueSlug(string $seed): string
    {
        $base = Str::slug($seed) ?: 'group';
        $slug = Str::limit($base, 110, '');
        $suffix = 2;

        while (Group::withTrashed()->where('slug', $slug)->exists()) {
            $slug = Str::limit($base, 100, '').'-'.$suffix;
            $suffix++;
        }

        return $slug;
    }
}
