<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePostRequest;
use App\Http\Requests\UpdatePostRequest;
use App\Models\Post;
use App\Models\Thread;
use App\Services\PostService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class PostController extends Controller
{
    public function store(StorePostRequest $request, Thread $thread, PostService $postService): RedirectResponse
    {
        $thread->load('category');
        $this->authorize('reply', $thread);

        $postService->createReply(
            $request->user(),
            $thread,
            $request->validated('body'),
            $request->uploadedMediaFiles()
        );

        return redirect()
            ->route('threads.show', $thread)
            ->with('status', 'Reply posted.');
    }

    public function edit(Post $post): View|RedirectResponse
    {
        $post->load(['thread.category', 'media']);
        $this->authorize('update', $post);

        if ($post->is_opening) {
            return redirect()->route('threads.edit', $post->thread);
        }

        return view('posts.edit', [
            'post' => $post,
        ]);
    }

    public function update(UpdatePostRequest $request, Post $post, PostService $postService): RedirectResponse
    {
        $post->load('thread.category');
        $this->authorize('update', $post);

        $postService->updatePost(
            $post,
            $request->validated('body'),
            $request->uploadedMediaFiles(),
            $request->removedMediaIds()
        );

        return redirect()
            ->route('threads.show', $post->thread)
            ->with('status', 'Reply updated.');
    }

    public function destroy(Post $post, PostService $postService): RedirectResponse
    {
        $post->load('thread.category');
        $this->authorize('delete', $post);

        $thread = $post->thread;
        $postService->deletePost($post);

        return redirect()
            ->route('threads.show', $thread)
            ->with('status', 'Reply deleted.');
    }
}
