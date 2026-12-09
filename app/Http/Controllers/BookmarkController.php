<?php

namespace App\Http\Controllers;

use App\Services\FeedService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class BookmarkController extends Controller
{
    public function index(Request $request, FeedService $feed): View
    {
        $viewer = $request->user();

        $bookmarks = $feed->baseVisibleQuery($viewer)
            ->whereHas('bookmarks', fn ($q) => $q->where('bookmarks.user_id', $viewer->id))
            ->orderByDesc('posts.created_at')
            ->paginate(15);

        return view('bookmarks.index', [
            'posts' => $bookmarks,
            'likedIds' => $viewer->likedPosts()->pluck('posts.id')->all(),
            'repostedIds' => $viewer->repostedPosts()->pluck('posts.id')->all(),
            'bookmarkedIds' => $viewer->bookmarkedPosts()->pluck('posts.id')->all(),
        ]);
    }
}
