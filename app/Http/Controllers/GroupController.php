<?php

namespace App\Http\Controllers;

use App\Enums\GroupRole;
use App\Enums\GroupVisibility;
use App\Models\Community;
use App\Models\Group;
use App\Models\GroupInvitation;
use App\Services\FeedService;
use App\Services\GroupService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class GroupController extends Controller
{
    public function __construct(
        private readonly GroupService $groups,
        private readonly FeedService $feed,
    ) {}

    public function index(Request $request): View
    {
        $viewer = $request->user();
        $search = trim((string) $request->query('q', ''));

        $discoverGroups = Group::query()
            ->where('is_archived', false)
            ->whereIn('visibility', [GroupVisibility::Public->value, GroupVisibility::Private->value])
            ->when($search !== '', function ($q) use ($search): void {
                $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
                $q->where(fn ($sub) => $sub
                    ->where('name', 'like', '%'.$escaped.'%')
                    ->orWhere('description', 'like', '%'.$escaped.'%'));
            })
            ->with(['owner', 'community'])
            ->orderByDesc('members_count')
            ->paginate(12)
            ->withQueryString();

        $myGroups = $viewer
            ? $viewer->groups()
                ->wherePivot('status', '!=', 'banned')
                ->orderBy('groups.name')
                ->get()
            : collect();

        $pendingInvites = $viewer
            ? GroupInvitation::query()
                ->where('invitee_id', $viewer->id)
                ->where('status', 'pending')
                ->with(['group', 'inviter'])
                ->latest()
                ->get()
            : collect();

        return view('groups.index', [
            'discoverGroups' => $discoverGroups,
            'myGroups' => $myGroups,
            'pendingInvites' => $pendingInvites,
            'searchQuery' => $search,
        ]);
    }

    public function create(): View
    {
        return view('groups.create', [
            'communities' => Community::query()->where('is_active', true)->orderBy('name')->get(),
            'visibilities' => GroupVisibility::cases(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:120'],
            'slug' => ['nullable', 'string', 'max:120', 'alpha_dash:ascii'],
            'description' => ['nullable', 'string', 'max:1000'],
            'community_id' => ['nullable', 'integer', Rule::exists('communities', 'id')->where('is_active', true)],
            'visibility' => ['required', Rule::in(GroupVisibility::values())],
            'join_policy' => ['nullable', Rule::in(['open', 'approval', 'invite_only'])],
            'initial_rule' => ['nullable', 'string', 'max:140'],
            'avatar' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'cover' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ]);

        $group = $this->groups->createGroup(
            $request->user(),
            $validated,
            $request->file('avatar'),
            $request->file('cover')
        );

        return redirect()
            ->route('groups.show', $group)
            ->with('status', 'Group created.');
    }

    public function show(Request $request, Group $group): View
    {
        $viewer = $request->user();
        $this->authorize('discover', $group);

        $group->load(['owner', 'community', 'rules', 'announcements.author']);

        $canViewDiscussions = $viewer
            ? $viewer->can('viewDiscussions', $group)
            : $group->isPublic();

        $canPost = $viewer && $viewer->can('post', $group);
        $canManage = $viewer && $viewer->can('manageSettings', $group);
        $canModerate = $viewer && $viewer->can('moderate', $group);

        $tab = in_array($request->query('tab'), ['discussions', 'members', 'about', 'rules', 'moderation'], true)
            ? (string) $request->query('tab')
            : 'discussions';
        $sort = in_array($request->query('sort'), ['latest', 'popular', 'most_discussed'], true)
            ? (string) $request->query('sort')
            : 'latest';
        $search = trim((string) $request->query('q', ''));

        $posts = collect();
        if ($canViewDiscussions) {
            $postsQuery = $this->feed->baseVisibleQuery($viewer)
                ->where('posts.group_id', $group->id)
                ->when($search !== '', function ($q) use ($search): void {
                    $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
                    $q->where('posts.body', 'like', '%'.$escaped.'%');
                })
                ->orderByDesc('posts.is_pinned');

            if ($sort === 'popular') {
                $postsQuery->orderByRaw('(likes_count * 2 + reposts_count * 3 + comments_count * 2) DESC');
            } elseif ($sort === 'most_discussed') {
                $postsQuery->orderByDesc('posts.comments_count');
            }

            $posts = $postsQuery
                ->orderByDesc('posts.created_at')
                ->paginate(15, ['*'], 'posts_page')
                ->withQueryString();
        }

        $members = $canViewDiscussions
            ? $group->memberships()->with('user.profile')->orderBy('joined_at')->paginate(25, ['*'], 'members_page')->withQueryString()
            : collect();

        $pendingRequests = $canManage
            ? $group->joinRequests()->where('status', 'pending')->with('user')->latest()->get()
            : collect();

        $modLogs = $canModerate
            ? $group->moderationLogs()->with(['moderator', 'targetUser'])->limit(30)->get()
            : collect();

        $membership = $group->memberRecord($viewer);
        $hasPendingRequest = $viewer
            ? $group->joinRequests()->where('user_id', $viewer->id)->where('status', 'pending')->exists()
            : false;

        return view('groups.show', [
            'group' => $group,
            'activeTab' => $tab,
            'sort' => $sort,
            'searchQuery' => $search,
            'canViewDiscussions' => $canViewDiscussions,
            'canPost' => $canPost,
            'canManage' => $canManage,
            'canModerate' => $canModerate,
            'membership' => $membership,
            'hasPendingRequest' => $hasPendingRequest,
            'posts' => $posts,
            'members' => $members,
            'pendingRequests' => $pendingRequests,
            'modLogs' => $modLogs,
            'groupRoles' => GroupRole::cases(),
            'likedIds' => $viewer ? $viewer->likedPosts()->pluck('posts.id')->all() : [],
            'repostedIds' => $viewer ? $viewer->repostedPosts()->pluck('posts.id')->all() : [],
            'bookmarkedIds' => $viewer ? $viewer->bookmarkedPosts()->pluck('posts.id')->all() : [],
        ]);
    }

    public function edit(Group $group): View
    {
        $this->authorize('manageSettings', $group);

        return view('groups.edit', [
            'group' => $group,
            'communities' => Community::query()->where('is_active', true)->orderBy('name')->get(),
            'visibilities' => GroupVisibility::cases(),
        ]);
    }

    public function update(Request $request, Group $group): RedirectResponse
    {
        $this->authorize('manageSettings', $group);

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'community_id' => ['nullable', 'integer', Rule::exists('communities', 'id')->where('is_active', true)],
            'visibility' => ['required', Rule::in(GroupVisibility::values())],
            'join_policy' => ['nullable', Rule::in(['open', 'approval', 'invite_only'])],
            'avatar' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'cover' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ]);

        $this->groups->updateGroup($group, $validated, $request->file('avatar'), $request->file('cover'));

        return redirect()->route('groups.show', $group)->with('status', 'Group settings updated.');
    }

    public function destroy(Group $group): RedirectResponse
    {
        $this->authorize('deleteGroup', $group);
        $group->delete();

        return redirect()->route('groups.index')->with('status', 'Group deleted.');
    }

    public function join(Request $request, Group $group): RedirectResponse
    {
        $this->authorize('discover', $group);

        $validated = $request->validate([
            'message' => ['nullable', 'string', 'max:500'],
        ]);

        $outcome = $this->groups->joinOrRequest($request->user(), $group, $validated['message'] ?? null);

        return back()->with('status', $outcome === 'joined' ? "Joined {$group->name}." : 'Join request submitted for review.');
    }

    public function leave(Request $request, Group $group): RedirectResponse
    {
        $this->groups->leaveGroup($request->user(), $group);

        return back()->with('status', "Left {$group->name}.");
    }

    public function respondInvite(Request $request, GroupInvitation $invitation): RedirectResponse
    {
        $validated = $request->validate([
            'decision' => ['required', Rule::in(['accept', 'decline'])],
        ]);

        $accept = $validated['decision'] === 'accept';
        $this->groups->respondInvitation($request->user(), $invitation, $accept);

        return $accept
            ? redirect()->route('groups.show', $invitation->group)->with('status', "Joined {$invitation->group->name}.")
            : back()->with('status', 'Group invitation declined.');
    }
}
