<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreSocialPostRequest;
use App\Http\Requests\UpdateSocialPostRequest;
use App\Models\Post;
use App\Services\SocialPostService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SocialPostController extends Controller
{
    public function __construct(private readonly SocialPostService $posts) {}

    public function store(StoreSocialPostRequest $request): RedirectResponse
    {
        $post = $this->posts->createPost(
            $request->user(),
            $request->validated(),
            $request->uploadedMediaFiles()
        );

        if ($post->group_id !== null && $post->group) {
            return redirect()->route('groups.show', $post->group)->with('status', 'Post published to group.');
        }

        if ($post->community_id !== null && $post->community) {
            return back()->with('status', 'Post published.');
        }

        return back()->with('status', 'Post published.');
    }

    public function show(Request $request, Post $post): View|RedirectResponse
    {
        if ($post->thread_id !== null && $post->thread) {
            return redirect()->route('threads.show', $post->thread);
        }

        $this->authorize('view', $post);

        $post->load([
            'author.profile',
            'author.privacySettings',
            'hashtags',
            'media',
            'community',
            'group',
            'thread.category',
            'quotedPost.author.profile',
            'quotedPost.author.privacySettings',
            'quotedPost.group',
            'quotedPost.community',
            'quotedPost.thread.category',
        ]);

        $viewer = $request->user();
        $blockedIds = $viewer ? $viewer->allBlockedUserIds() : [];

        $replies = $post->replies()
            ->where('is_hidden', false)
            ->whereHas('author', fn ($a) => $a->where('is_active', true))
            ->when(! empty($blockedIds), fn ($q) => $q->whereNotIn('user_id', $blockedIds))
            ->with(['author.profile', 'hashtags', 'media'])
            ->oldest('created_at')
            ->paginate(20);

        $viewer = $request->user();
        $likedIds = $viewer ? $viewer->likedPosts()->pluck('posts.id')->all() : [];
        $repostedIds = $viewer ? $viewer->repostedPosts()->pluck('posts.id')->all() : [];
        $bookmarkedIds = $viewer ? $viewer->bookmarkedPosts()->pluck('posts.id')->all() : [];

        return view('social-posts.show', [
            'post' => $post,
            'replies' => $replies,
            'likedIds' => $likedIds,
            'repostedIds' => $repostedIds,
            'bookmarkedIds' => $bookmarkedIds,
        ]);
    }

    public function edit(Post $post): View
    {
        $this->authorize('update', $post);
        $post->load('media');

        return view('social-posts.edit', [
            'post' => $post,
        ]);
    }

    public function update(UpdateSocialPostRequest $request, Post $post): RedirectResponse
    {
        $this->authorize('update', $post);

        $this->posts->updatePost(
            $post,
            $request->validated()['body'],
            $request->uploadedMediaFiles(),
            $request->removedMediaIds()
        );

        return redirect()
            ->route('social.posts.show', $post)
            ->with('status', 'Post updated.');
    }

    public function destroy(Post $post): RedirectResponse
    {
        $this->authorize('delete', $post);

        $this->posts->deletePost($post);

        return redirect()
            ->route('home')
            ->with('status', 'Post deleted.');
    }

    public function reply(Request $request, Post $post): RedirectResponse
    {
        $this->authorize('comment', $post);

        $validated = $request->validate([
            'body' => ['required', 'string', 'min:1', 'max:500'],
        ]);

        $this->posts->createPost($request->user(), [
            'body' => $validated['body'],
            'parent_id' => $post->id,
        ]);

        return back()->with('status', 'Reply posted.');
    }

    public function toggleLike(Request $request, Post $post): RedirectResponse
    {
        $this->authorize('interact', $post);
        $this->posts->toggleLike($request->user(), $post);

        return back();
    }

    public function toggleRepost(Request $request, Post $post): RedirectResponse
    {
        $this->authorize('interact', $post);
        $this->posts->toggleRepost($request->user(), $post);

        return back();
    }

    public function toggleBookmark(Request $request, Post $post): RedirectResponse
    {
        $this->authorize('interact', $post);
        $this->posts->toggleBookmark($request->user(), $post);

        return back();
    }
}
