<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Services\SettingService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class CategoryController extends Controller
{
    public function show(Request $request, Category $category, SettingService $settingService): View
    {
        $this->authorize('view', $category);

        $sort = $request->query('sort', 'latest');
        if (! in_array($sort, ['latest', 'popular', 'newest', 'replies'], true)) {
            $sort = 'latest';
        }

        $canSeeHidden = $request->user()?->moderatesCategory($category) ?? false;

        $category->load('moderators');

        $query = $category->threads()
            ->when(! $canSeeHidden, fn ($q) => $q->where('is_hidden', false))
            ->with(['author', 'openingPost', 'category'])
            ->withSum(['posts as votes_total' => fn ($q) => $q->where('is_hidden', false)], 'score')
            ->orderByDesc('is_pinned');

        match ($sort) {
            'popular' => $query->orderByDesc('votes_total')->orderByDesc('posts_count')->orderByDesc('last_posted_at'),
            'newest' => $query->orderByDesc('created_at')->orderByDesc('id'),
            'replies' => $query->orderByDesc('posts_count')->orderByDesc('last_posted_at'),
            default => $query->orderByDesc('last_posted_at')->orderByDesc('id'),
        };

        $threads = $query->paginate($settingService->threadsPerPage())->withQueryString();

        return view('categories.show', [
            'category' => $category,
            'threads' => $threads,
            'sort' => $sort,
        ]);
    }
}
