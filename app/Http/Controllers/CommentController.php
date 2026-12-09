<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCommentRequest;
use App\Http\Requests\UpdateCommentRequest;
use App\Models\Comment;
use App\Models\Post;
use App\Services\CommentService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class CommentController extends Controller
{
    public function store(StoreCommentRequest $request, Post $post, CommentService $commentService): RedirectResponse
    {
        $post->load('thread.category');
        $this->authorize('comment', $post);

        $commentService->createComment($request->user(), $post, $request->validated('body'));

        return redirect()
            ->route('threads.show', $post->thread)
            ->with('status', 'Comment added.');
    }

    public function edit(Comment $comment): View
    {
        $comment->load('post.thread.category');
        $this->authorize('update', $comment);

        return view('comments.edit', [
            'comment' => $comment,
        ]);
    }

    public function update(UpdateCommentRequest $request, Comment $comment, CommentService $commentService): RedirectResponse
    {
        $comment->load('post.thread.category');
        $this->authorize('update', $comment);

        $commentService->updateComment($comment, $request->validated('body'));

        return redirect()
            ->route('threads.show', $comment->post->thread)
            ->with('status', 'Comment updated.');
    }

    public function destroy(Comment $comment, CommentService $commentService): RedirectResponse
    {
        $comment->load('post.thread.category');
        $this->authorize('delete', $comment);

        $thread = $comment->post->thread;
        $commentService->deleteComment($comment);

        return redirect()
            ->route('threads.show', $thread)
            ->with('status', 'Comment deleted.');
    }
}
