<?php

namespace App\Http\Controllers;

use App\Enums\GroupVisibility;
use App\Models\Community;
use App\Models\Group;
use App\Models\Thread;
use App\Models\User;
use App\Services\FeedService;
use App\Services\HashtagService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class ExploreController extends Controller
{
    public function index(Request $request, HashtagService $hashtags, FeedService $feed): View
    {
        $viewer = $request->user();

        $trendingHashtags = $hashtags->trending(10);
        $popularPosts = $feed->getFeed($viewer, 'for_you', 8);

        $blockedIds = $viewer ? $viewer->allBlockedUserIds() : [];

        $recentDiscussions = Thread::query()
            ->with(['category', 'author', 'openingPost'])
            ->where('is_hidden', false)
            ->whereHas('category', fn ($q) => $q->where('is_active', true))
            ->whereHas('author', fn ($q) => $q->where('is_active', true))
            ->whereDoesntHave('author.privacySettings', fn ($q) => $q->where('is_private', true)->orWhere('profile_visibility', '!=', 'public'))
            ->when(! empty($blockedIds), fn ($q) => $q->whereNotIn('user_id', $blockedIds))
            ->latest('last_posted_at')
            ->limit(6)
            ->get();

        $followedIds = $viewer ? $viewer->following()->pluck('users.id')->all() : [];

        $suggestedUsers = User::query()
            ->with(['profile', 'profileRoles'])
            ->where('is_active', true)
            ->where('is_permanently_suspended', false)
            ->whereDoesntHave('privacySettings', fn ($q) => $q->where('profile_visibility', 'private'))
            ->when($viewer, fn ($q) => $q->whereKeyNot($viewer->id))
            ->when(! empty($followedIds), fn ($q) => $q->whereNotIn('id', $followedIds))
            ->when(! empty($blockedIds), fn ($q) => $q->whereNotIn('id', $blockedIds))
            ->latest('created_at')
            ->limit(6)
            ->get();

        $recommendedCommunities = Community::query()
            ->where('is_active', true)
            ->orderByDesc('members_count')
            ->orderByDesc('posts_count')
            ->limit(6)
            ->get();

        $recommendedGroups = Group::query()
            ->where('visibility', GroupVisibility::Public->value)
            ->where('is_archived', false)
            ->orderByDesc('members_count')
            ->limit(6)
            ->get();

        return view('explore.index', [
            'trendingHashtags' => $trendingHashtags,
            'popularPosts' => $popularPosts,
            'recentDiscussions' => $recentDiscussions,
            'suggestedUsers' => $suggestedUsers,
            'recommendedCommunities' => $recommendedCommunities,
            'recommendedGroups' => $recommendedGroups,
            'likedIds' => $viewer ? $viewer->likedPosts()->pluck('posts.id')->all() : [],
            'repostedIds' => $viewer ? $viewer->repostedPosts()->pluck('posts.id')->all() : [],
            'bookmarkedIds' => $viewer ? $viewer->bookmarkedPosts()->pluck('posts.id')->all() : [],
        ]);
    }
}
