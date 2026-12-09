<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Community;
use App\Models\Thread;
use App\Services\FeedService;
use App\Services\SettingService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    public function index(Request $request, SettingService $settingService, FeedService $feedService): View
    {
        $viewer = $request->user();
        $preferredFeed = $viewer?->preferences?->default_feed;
        $fallbackTab = in_array($preferredFeed, ['for_you', 'following', 'latest'], true) ? $preferredFeed : 'for_you';

        $tab = in_array($request->query('tab'), ['for_you', 'following', 'latest', 'discussions'], true)
            ? (string) $request->query('tab')
            : ($request->query('view') === 'discussions' ? 'discussions' : $fallbackTab);

        if ($tab === 'following' && ! $viewer) {
            $tab = 'for_you';
        }

        $feedPosts = $feedService->getFeed($viewer, $tab === 'discussions' ? 'latest' : $tab, 15);

        $categories = Category::query()
            ->where('is_active', true)
            ->withCount(['threads' => fn ($q) => $q->where('is_hidden', false)])
            ->with('latestVisibleThread')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $communities = Community::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $featuredThreads = Thread::query()
            ->where('is_hidden', false)
            ->whereHas('category', fn ($q) => $q->where('is_active', true))
            ->with(['category', 'author', 'openingPost'])
            ->withSum(['posts as votes_total' => fn ($q) => $q->where('is_hidden', false)], 'score')
            ->orderByDesc('is_pinned')
            ->orderByDesc('posts_count')
            ->orderByDesc('last_posted_at')
            ->limit(5)
            ->get();

        $recentThreads = Thread::query()
            ->where('is_hidden', false)
            ->whereHas('category', fn ($q) => $q->where('is_active', true))
            ->with(['category', 'author', 'openingPost'])
            ->withSum(['posts as votes_total' => fn ($q) => $q->where('is_hidden', false)], 'score')
            ->orderByDesc('last_posted_at')
            ->orderByDesc('id')
            ->paginate($settingService->threadsPerPage());

        return view('home', [
            'activeTab' => $tab,
            'feedPosts' => $feedPosts,
            'communities' => $communities,
            'categories' => $categories,
            'featuredThreads' => $featuredThreads,
            'recentThreads' => $recentThreads,
            'likedIds' => $viewer ? $viewer->likedPosts()->pluck('posts.id')->all() : [],
            'repostedIds' => $viewer ? $viewer->repostedPosts()->pluck('posts.id')->all() : [],
            'bookmarkedIds' => $viewer ? $viewer->bookmarkedPosts()->pluck('posts.id')->all() : [],
        ]);
    }
}
