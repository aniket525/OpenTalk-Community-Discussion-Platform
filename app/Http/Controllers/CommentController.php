<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCommentRequest;
use App\Http\Requests\UpdateCommentRequest;
use App\Models\Comment;
use App\Models\Post;
use App\Services\CommentService;
use App\Services\CommentVoteService;
use App\Services\SocialPostService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CommentController extends Controller
{
    public function store(StoreCommentRequest $request, Post $post, CommentService $commentService): RedirectResponse|JsonResponse
    {
        $post->load('thread.category');
        $this->authorize('comment', $post);

        $parentId = $request->filled('parent_id') ? $request->integer('parent_id') : null;
        $comment = $commentService->createComment($request->user(), $post, $request->validated('body'), $parentId);

        if ($request->expectsJson()) {
            $depth = $parentId ? max(1, min($request->integer('depth', 1), 8)) : 0;
            $socialPostService = app(SocialPostService::class);
            $postCommentsCount = $socialPostService->countReachableVisibleCommentsForPost($post->id);
            $parentRepliesCount = $parentId !== null
                ? Comment::query()
                    ->where('post_id', $post->id)
                    ->where('parent_id', $parentId)
                    ->where('is_hidden', false)
                    ->whereHas('author', fn ($q) => $q->where('is_active', true))
                    ->count()
                : null;

            return response()->json([
                'id' => $comment->id,
                'post_id' => $post->id,
                'parent_id' => $comment->parent_id,
                'post_comments_count' => $postCommentsCount,
                'parent_replies_count' => $parentRepliesCount,
                'html' => view('components.comment-node', [
                    'comment' => $comment,
                    'post' => $post,
                    'groupedReplies' => collect(),
                    'depth' => $depth,
                ])->render(),
            ], 201);
        }

        return redirect()
            ->route('threads.show', $post->thread)
            ->with('status', 'Comment added.');
    }

    public function vote(Request $request, Comment $comment, CommentVoteService $voteService): RedirectResponse|JsonResponse
    {
        $comment->loadMissing(['post.thread.category', 'author']);
        $this->authorize('vote', $comment);

        $validated = $request->validate([
            'vote_type' => ['required', 'integer', Rule::in([-1, 1])],
        ]);

        $result = $voteService->toggleVote($request->user(), $comment, (int) $validated['vote_type']);

        if ($request->expectsJson()) {
            return response()->json($result);
        }

        return back();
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
