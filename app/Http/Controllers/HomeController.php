<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Thread;
use App\Services\SettingService;
use Illuminate\Contracts\View\View;

class HomeController extends Controller
{
    public function index(SettingService $settingService): View
    {
        $categories = Category::query()
            ->where('is_active', true)
            ->withCount(['threads' => fn ($q) => $q->where('is_hidden', false)])
            ->with('latestVisibleThread')
            ->orderBy('sort_order')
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
            'categories' => $categories,
            'featuredThreads' => $featuredThreads,
            'recentThreads' => $recentThreads,
        ]);
    }
}
