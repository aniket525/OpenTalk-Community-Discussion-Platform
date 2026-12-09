<?php

namespace App\Http\Controllers;

use App\Models\Community;
use App\Services\CommunityService;
use App\Services\FeedService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CommunityController extends Controller
{
    public function __construct(
        private readonly CommunityService $communities,
        private readonly FeedService $feed,
    ) {}

    public function index(Request $request): View
    {
        $viewer = $request->user();
        $query = trim((string) $request->query('q', ''));

        $communities = Community::query()
            ->where('is_active', true)
            ->when($query !== '', function ($q) use ($query): void {
                $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $query);
                $q->where(fn ($sub) => $sub
                    ->where('name', 'like', '%'.$escaped.'%')
                    ->orWhere('description', 'like', '%'.$escaped.'%'));
            })
            ->orderByDesc('members_count')
            ->orderBy('name')
            ->paginate(16)
            ->withQueryString();

        $joinedIds = $viewer ? $viewer->communities()->pluck('communities.id')->all() : [];

        return view('communities.index', [
            'communities' => $communities,
            'joinedIds' => $joinedIds,
            'searchQuery' => $query,
        ]);
    }

    public function show(Request $request, Community $community): View
    {
        abort_unless($community->is_active || $request->user()?->isAdmin(), 403, 'This community is currently inactive.');

        $viewer = $request->user();
        $tab = in_array($request->query('tab'), ['posts', 'discussions', 'members'], true)
            ? (string) $request->query('tab')
            : 'posts';

        $isMember = $viewer
            ? $community->members()->where('users.id', $viewer->id)->exists()
            : false;

        $posts = $this->feed->baseVisibleQuery($viewer)
            ->where('posts.community_id', $community->id)
            ->orderByDesc('posts.created_at')
            ->paginate(15, ['*'], 'posts_page')
            ->withQueryString();

        $threads = $community->category
            ? $community->category->threads()
                ->where('is_hidden', false)
                ->with(['category', 'author', 'openingPost'])
                ->withSum(['posts as votes_total' => fn ($q) => $q->where('is_hidden', false)], 'score')
                ->orderByDesc('is_pinned')
                ->orderByDesc('last_posted_at')
                ->paginate(12, ['*'], 'threads_page')
                ->withQueryString()
            : collect();

        $members = $community->members()
            ->with('profile')
            ->orderByDesc('community_members.joined_at')
            ->paginate(20, ['*'], 'members_page')
            ->withQueryString();

        return view('communities.show', [
            'community' => $community,
            'activeTab' => $tab,
            'isMember' => $isMember,
            'posts' => $posts,
            'threads' => $threads,
            'members' => $members,
            'likedIds' => $viewer ? $viewer->likedPosts()->pluck('posts.id')->all() : [],
            'repostedIds' => $viewer ? $viewer->repostedPosts()->pluck('posts.id')->all() : [],
            'bookmarkedIds' => $viewer ? $viewer->bookmarkedPosts()->pluck('posts.id')->all() : [],
        ]);
    }

    public function toggleMembership(Request $request, Community $community): RedirectResponse
    {
        $joined = $this->communities->toggleMembership($request->user(), $community);

        return back()->with('status', $joined ? "Joined {$community->name}." : "Left {$community->name}.");
    }
}
