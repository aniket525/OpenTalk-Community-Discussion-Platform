<?php

namespace App\Http\Controllers;

use App\Enums\ProfileRoleKey;
use App\Http\Requests\UpdateProfileRequest;
use App\Models\User;
use App\Services\ProfileService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    public function __construct(private readonly ProfileService $profiles) {}

    public function show(Request $request, User $user): View
    {
        $viewer = $request->user();
        $user->load(['profile', 'profileRoles', 'skills', 'interests', 'privacySettings', 'followedHashtags']);

        $activeTab = in_array($request->query('tab'), ['posts', 'replies', 'media', 'likes', 'communities'], true)
            ? (string) $request->query('tab')
            : 'posts';

        $canViewProfile = $this->profiles->canViewFullProfile($viewer, $user);
        $canViewActivity = $this->profiles->canViewActivity($viewer, $user);
        $canViewLikes = $this->profiles->canViewLikes($viewer, $user);

        $followersCount = $user->followers()->wherePivot('status', 'accepted')->count();
        $followingCount = $user->following()->wherePivot('status', 'accepted')->count();

        $visibleThreadsBase = $user->threads()
            ->where('is_hidden', false)
            ->whereHas('category', fn (Builder $q) => $q->where('is_active', true));

        $visiblePostsBase = $user->posts()
            ->where('is_hidden', false)
            ->where(function (Builder $query): void {
                $query->whereNull('thread_id')
                    ->orWhereHas('thread', function (Builder $t): void {
                        $t->where('is_hidden', false)
                            ->whereHas('category', fn (Builder $c) => $c->where('is_active', true));
                    });
            });

        $threadsCount = $canViewActivity ? (clone $visibleThreadsBase)->count() : 0;
        $postsCount = $canViewActivity ? (clone $visiblePostsBase)->count() : 0;

        $recentThreads = $canViewActivity
            ? (clone $visibleThreadsBase)
                ->with(['category', 'author.profile', 'openingPost'])
                ->withSum(['posts as votes_total' => fn ($q) => $q->where('is_hidden', false)], 'score')
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->paginate(10, ['*'], 'threads_page')
                ->withQueryString()
            : collect();

        $socialPosts = $canViewActivity
            ? (clone $visiblePostsBase)
                ->whereNull('parent_id')
                ->where(function (Builder $q): void {
                    $q->whereNull('thread_id')->orWhere('is_opening', true);
                })
                ->with(['author.profile', 'hashtags', 'media', 'community', 'group', 'thread.category', 'quotedPost.author.profile'])
                ->latest('created_at')
                ->paginate(12, ['*'], 'posts_page')
                ->withQueryString()
            : collect();

        $recentReplies = $canViewActivity
            ? (clone $visiblePostsBase)
                ->where(function (Builder $q): void {
                    $q->whereNotNull('parent_id')->orWhere('is_opening', false);
                })
                ->with(['thread.category', 'parent.author'])
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->paginate(10, ['*'], 'replies_page')
                ->withQueryString()
            : collect();

        $mediaPosts = $canViewActivity
            ? (clone $visiblePostsBase)
                ->whereHas('media')
                ->with(['media', 'author.profile'])
                ->latest('created_at')
                ->paginate(12, ['*'], 'media_page')
                ->withQueryString()
            : collect();

        $likedPosts = $canViewLikes
            ? $user->likedPosts()
                ->where('posts.is_hidden', false)
                ->with(['author.profile', 'hashtags', 'media', 'thread'])
                ->orderByDesc('post_likes.created_at')
                ->paginate(10, ['*'], 'likes_page')
                ->withQueryString()
            : collect();

        $joinedCommunities = $canViewProfile
            ? $user->communities()->where('communities.is_active', true)->orderBy('communities.name')->get()
            : collect();

        $joinedGroups = $canViewProfile
            ? $user->groups()
                ->wherePivot('status', '!=', 'banned')
                ->where('groups.visibility', '!=', 'hidden')
                ->orderBy('groups.name')
                ->get()
            : collect();

        return view('profiles.show', [
            'profileUser' => $user,
            'activeTab' => $activeTab,
            'canViewProfile' => $canViewProfile,
            'canViewActivity' => $canViewActivity,
            'canViewLikes' => $canViewLikes,
            'followersCount' => $followersCount,
            'followingCount' => $followingCount,
            'isFollowing' => $viewer ? $viewer->hasFollowed($user) : false,
            'hasPendingFollow' => $viewer ? $viewer->hasPendingFollowTo($user) : false,
            'threadsCount' => $threadsCount,
            'postsCount' => $postsCount,
            'recentThreads' => $recentThreads,
            'socialPosts' => $socialPosts,
            'recentReplies' => $recentReplies,
            'mediaPosts' => $mediaPosts,
            'likedPosts' => $likedPosts,
            'joinedCommunities' => $joinedCommunities,
            'joinedGroups' => $joinedGroups,
        ]);
    }

    public function edit(User $user): View
    {
        $this->authorize('update', $user);
        $user->load(['profile', 'profileRoles', 'skills', 'interests', 'privacySettings']);

        return view('profiles.edit', [
            'profileUser' => $user,
            'roleOptions' => ProfileRoleKey::cases(),
            'selectedRoles' => $user->profileRoles->map(fn ($r) => $r->role_key->value)->all(),
            'skillsInput' => $user->skills->pluck('name')->implode(', '),
            'interestsInput' => $user->interests->pluck('name')->implode(', '),
        ]);
    }

    public function update(UpdateProfileRequest $request, User $user): RedirectResponse
    {
        $this->authorize('update', $user);

        $validated = $request->validated();

        $this->profiles->updateProfile(
            $user,
            $validated,
            $request->file('avatar'),
            $request->file('cover')
        );

        $user->refresh();

        return redirect()
            ->route('profiles.show', $user)
            ->with('status', 'Profile updated.');
    }
}
