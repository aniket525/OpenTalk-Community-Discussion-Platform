<?php

namespace App\Http\Controllers;

use App\Enums\GroupRole;
use App\Models\Group;
use App\Models\GroupJoinRequest;
use App\Models\Post;
use App\Models\User;
use App\Services\GroupService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class GroupModerationController extends Controller
{
    public function __construct(private readonly GroupService $groups) {}

    public function approveRequest(Request $request, Group $group, GroupJoinRequest $joinRequest): RedirectResponse
    {
        $this->authorize('manageMembers', $group);
        abort_unless($joinRequest->group_id === $group->id, 404);

        $this->groups->approveJoinRequest($request->user(), $group, $joinRequest);

        return back()->with('status', 'Member request approved.');
    }

    public function rejectRequest(Request $request, Group $group, GroupJoinRequest $joinRequest): RedirectResponse
    {
        $this->authorize('manageMembers', $group);
        abort_unless($joinRequest->group_id === $group->id, 404);

        $this->groups->rejectJoinRequest($request->user(), $group, $joinRequest);

        return back()->with('status', 'Member request declined.');
    }

    public function invite(Request $request, Group $group): RedirectResponse
    {
        $this->authorize('manageMembers', $group);

        $validated = $request->validate([
            'username' => ['required', 'string', 'exists:users,username'],
        ]);

        $invitee = User::where('username', $validated['username'])->firstOrFail();
        $this->groups->inviteUser($request->user(), $group, $invitee);

        return back()->with('status', "Invited @{$invitee->username} to {$group->name}.");
    }

    public function assignRole(Request $request, Group $group, User $user): RedirectResponse
    {
        $this->authorize('manageMembers', $group);

        $validated = $request->validate([
            'role' => ['required', Rule::in([GroupRole::Admin->value, GroupRole::Moderator->value, GroupRole::Member->value])],
        ]);

        $this->groups->assignRole($request->user(), $group, $user, GroupRole::from($validated['role']));

        return back()->with('status', "Updated group role for @{$user->username}.");
    }

    public function moderateMember(Request $request, Group $group, User $user): RedirectResponse
    {
        $this->authorize('moderate', $group);

        $validated = $request->validate([
            'action' => ['required', Rule::in(['warn', 'restrict', 'ban', 'unban', 'unrestrict', 'remove'])],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            'days' => ['nullable', 'integer', 'min:1', 'max:90'],
        ]);

        $this->groups->moderateMember(
            $request->user(),
            $group,
            $user,
            $validated['action'],
            $validated['reason'],
            $validated['days'] ?? 3
        );

        return back()->with('status', 'Group moderation action recorded.');
    }

    public function storeAnnouncement(Request $request, Group $group): RedirectResponse
    {
        $this->authorize('moderate', $group);

        $validated = $request->validate([
            'title' => ['required', 'string', 'min:3', 'max:160'],
            'body' => ['required', 'string', 'min:3', 'max:2000'],
        ]);

        $this->groups->createAnnouncement($request->user(), $group, $validated['title'], $validated['body']);

        return back()->with('status', 'Announcement published.');
    }

    public function storeRule(Request $request, Group $group): RedirectResponse
    {
        $this->authorize('manageSettings', $group);

        $validated = $request->validate([
            'title' => ['required', 'string', 'min:3', 'max:140'],
            'description' => ['nullable', 'string', 'max:500'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
        ]);

        $this->groups->createRule(
            $request->user(),
            $group,
            $validated['title'],
            $validated['description'] ?? null,
            (int) ($validated['sort_order'] ?? 0)
        );

        return back()->with('status', 'Group rule added.');
    }

    public function togglePinPost(Request $request, Group $group, Post $post): RedirectResponse
    {
        $this->authorize('moderate', $group);
        $this->groups->togglePinPost($request->user(), $group, $post);

        return back()->with('status', 'Discussion pin state updated.');
    }

    public function removePost(Request $request, Group $group, Post $post): RedirectResponse
    {
        $this->authorize('moderate', $group);

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $this->groups->removeGroupPost($request->user(), $group, $post, $validated['reason'] ?? 'Removed by group moderator.');

        return back()->with('status', 'Post removed from group.');
    }
}
