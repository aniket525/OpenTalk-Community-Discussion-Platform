<?php

namespace App\Http\Controllers;

use App\Models\Hashtag;
use App\Services\FeedService;
use App\Services\HashtagService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class HashtagController extends Controller
{
    public function __construct(
        private readonly HashtagService $hashtags,
        private readonly FeedService $feed,
    ) {}

    public function show(Request $request, Hashtag $hashtag): View
    {
        $viewer = $request->user();
        $sort = $request->query('sort') === 'popular' ? 'popular' : 'latest';

        $postsQuery = $this->feed->baseVisibleQuery($viewer)
            ->whereHas('hashtags', fn ($q) => $q->where('hashtags.id', $hashtag->id));

        if ($sort === 'popular') {
            $postsQuery->orderByRaw('(likes_count * 2 + reposts_count * 3 + comments_count * 2) DESC');
        }

        $posts = $postsQuery
            ->orderByDesc('posts.created_at')
            ->paginate(15)
            ->withQueryString();

        $isFollowing = $viewer
            ? $viewer->followedHashtags()->where('hashtags.id', $hashtag->id)->exists()
            : false;

        $relatedHashtags = $this->hashtags->related($hashtag, 6);

        return view('hashtags.show', [
            'hashtag' => $hashtag,
            'posts' => $posts,
            'sort' => $sort,
            'isFollowing' => $isFollowing,
            'relatedHashtags' => $relatedHashtags,
            'likedIds' => $viewer ? $viewer->likedPosts()->pluck('posts.id')->all() : [],
            'repostedIds' => $viewer ? $viewer->repostedPosts()->pluck('posts.id')->all() : [],
            'bookmarkedIds' => $viewer ? $viewer->bookmarkedPosts()->pluck('posts.id')->all() : [],
        ]);
    }

    public function toggleFollow(Request $request, Hashtag $hashtag): RedirectResponse
    {
        $following = $this->hashtags->toggleFollow($request->user(), $hashtag);

        return back()->with('status', $following ? "Following #{$hashtag->name}." : "Unfollowed #{$hashtag->name}.");
    }
}
