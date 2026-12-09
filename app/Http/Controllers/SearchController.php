<?php

namespace App\Http\Controllers;

use App\Http\Requests\SearchRequest;
use App\Models\Category;
use App\Services\SearchService;
use App\Services\SettingService;
use Illuminate\Contracts\View\View;

class SearchController extends Controller
{
    public function index(SearchRequest $request, SearchService $searchService, SettingService $settingService): View
    {
        $query = (string) ($request->validated('q') ?? '');
        $categorySlug = $request->validated('category');
        $type = (string) ($request->validated('type') ?? 'threads');
        $viewer = $request->user();

        $categories = Category::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $results = null;
        if ($query !== '') {
            $results = match ($type) {
                'posts' => $searchService->searchSocialPosts($query, $viewer, 15),
                'users' => $searchService->searchUsers($query, $viewer, 15),
                'hashtags' => $searchService->searchHashtags($query, 15),
                'communities' => $searchService->searchCommunities($query, 15),
                'groups' => $searchService->searchGroups($query, $viewer, 15),
                default => $searchService->search($query, $categorySlug, $settingService->threadsPerPage(), $viewer),
            };
        }

        return view('search.index', [
            'query' => $query,
            'categorySlug' => $categorySlug,
            'type' => $type,
            'categories' => $categories,
            'results' => $results,
            'searchService' => $searchService,
            'likedIds' => $viewer ? $viewer->likedPosts()->pluck('posts.id')->all() : [],
            'repostedIds' => $viewer ? $viewer->repostedPosts()->pluck('posts.id')->all() : [],
            'bookmarkedIds' => $viewer ? $viewer->bookmarkedPosts()->pluck('posts.id')->all() : [],
        ]);
    }
}
