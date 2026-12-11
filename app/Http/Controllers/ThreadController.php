<?php

namespace App\Http\Controllers;

use App\Enums\ReportStatus;
use App\Http\Requests\StoreThreadRequest;
use App\Http\Requests\UpdateThreadRequest;
use App\Models\Category;
use App\Models\Thread;
use App\Services\ThreadService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ThreadController extends Controller
{
    public function create(Request $request): View
    {
        $this->authorize('create', Thread::class);

        $categories = Category::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $selectedCategoryId = $categories->firstWhere('slug', $request->query('category'))?->id;

        return view('threads.create', [
            'categories' => $categories,
            'selectedCategoryId' => $selectedCategoryId,
        ]);
    }

    public function store(StoreThreadRequest $request, ThreadService $threadService): RedirectResponse
    {
        $category = Category::query()->findOrFail($request->integer('category_id'));
        $this->authorize('create', [Thread::class, $category]);

        $thread = $threadService->createThread(
            $request->user(),
            $category,
            $request->validated(),
            $request->uploadedMediaFiles()
        );

        return redirect()
            ->route('threads.show', $thread)
            ->with('status', 'Thread created.');
    }

    public function show(Request $request, Thread $thread, ThreadService $threadService): View
    {
        $thread->load(['category.moderators', 'author']);
        $this->authorize('view', $thread);

        $threadService->recordView($thread);

        $viewer = $request->user();
        $canSeeHidden = $viewer?->moderatesCategory($thread->category_id) ?? false;
        $viewerId = $viewer?->id;
        $blockedIds = $viewer ? $viewer->allBlockedUserIds() : [];

        $commentLoader = fn ($query) => $query
            ->when(! $canSeeHidden, fn ($c) => $c->where('is_hidden', false))
            ->whereHas('author', fn ($a) => $a->where('is_active', true))
            ->when(! empty($blockedIds), fn ($c) => $c->whereNotIn('user_id', $blockedIds))
            ->with(['author.profile'])
            ->when($viewerId, fn ($c) => $c->with(['votes' => fn ($v) => $v->where('user_id', $viewerId)]))
            ->orderBy('created_at')
            ->orderBy('id');

        $openingPost = $thread->openingPost()
            ->with(['author.profile', 'media', 'comments' => $commentLoader])
            ->when($viewerId, fn ($q) => $q->with(['votes' => fn ($v) => $v->where('user_id', $viewerId)]))
            ->first();

        $replies = $thread->replies()
            ->when(! $canSeeHidden, fn ($q) => $q->where('is_hidden', false))
            ->with(['author.profile', 'media', 'comments' => $commentLoader])
            ->when($viewerId, fn ($q) => $q->with(['votes' => fn ($v) => $v->where('user_id', $viewerId)]))
            ->orderBy('created_at')
            ->orderBy('id')
            ->paginate(15);

        $hasResolvedReports = $canSeeHidden
            ? $thread->reports()->where('status', ReportStatus::Resolved)->exists()
            : false;

        return view('threads.show', [
            'thread' => $thread,
            'openingPost' => $openingPost,
            'replies' => $replies,
            'hasResolvedReports' => $hasResolvedReports,
        ]);
    }

    public function edit(Thread $thread): View
    {
        $thread->load(['category', 'openingPost.media']);
        $this->authorize('update', $thread);

        $categories = Category::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        return view('threads.edit', [
            'thread' => $thread,
            'categories' => $categories,
        ]);
    }

    public function update(UpdateThreadRequest $request, Thread $thread, ThreadService $threadService): RedirectResponse
    {
        $thread->load('category');
        $this->authorize('update', $thread);

        $thread = $threadService->updateThread(
            $thread,
            $request->validated(),
            $request->uploadedMediaFiles(),
            $request->removedMediaIds()
        );

        return redirect()
            ->route('threads.show', $thread)
            ->with('status', 'Thread updated.');
    }

    public function destroy(Thread $thread, ThreadService $threadService): RedirectResponse
    {
        $thread->load('category');
        $this->authorize('delete', $thread);

        $category = $thread->category;
        $threadService->deleteThread($thread);

        return redirect()
            ->route('categories.show', $category)
            ->with('status', 'Thread deleted.');
    }
}
