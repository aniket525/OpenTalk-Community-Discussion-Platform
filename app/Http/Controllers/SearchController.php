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

        $categories = Category::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $results = $query !== ''
            ? $searchService->search($query, $categorySlug, $settingService->threadsPerPage())
            : null;

        return view('search.index', [
            'query' => $query,
            'categorySlug' => $categorySlug,
            'categories' => $categories,
            'results' => $results,
            'searchService' => $searchService,
        ]);
    }
}
