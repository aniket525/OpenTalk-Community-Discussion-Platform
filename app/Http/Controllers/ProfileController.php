<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateProfileRequest;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;

class ProfileController extends Controller
{
    public function show(User $user): View
    {
        $visibleThreadsBase = $user->threads()
            ->where('is_hidden', false)
            ->whereHas('category', fn (Builder $q) => $q->where('is_active', true));

        $visiblePostsBase = $user->posts()
            ->where('is_hidden', false)
            ->whereHas('thread', function (Builder $t): void {
                $t->where('is_hidden', false)
                    ->whereHas('category', fn (Builder $c) => $c->where('is_active', true));
            });

        $threadsCount = (clone $visibleThreadsBase)->count();
        $postsCount = (clone $visiblePostsBase)->count();

        $recentThreads = (clone $visibleThreadsBase)
            ->with(['category', 'author', 'openingPost'])
            ->withSum(['posts as votes_total' => fn ($q) => $q->where('is_hidden', false)], 'score')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(10, ['*'], 'threads_page')
            ->withQueryString();

        $recentReplies = (clone $visiblePostsBase)
            ->where('is_opening', false)
            ->with(['thread.category'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(10, ['*'], 'replies_page')
            ->withQueryString();

        return view('profiles.show', [
            'profileUser' => $user,
            'threadsCount' => $threadsCount,
            'postsCount' => $postsCount,
            'recentThreads' => $recentThreads,
            'recentReplies' => $recentReplies,
        ]);
    }

    public function edit(User $user): View
    {
        $this->authorize('update', $user);

        return view('profiles.edit', [
            'profileUser' => $user,
        ]);
    }

    public function update(UpdateProfileRequest $request, User $user): RedirectResponse
    {
        $this->authorize('update', $user);

        $validated = $request->validated();

        $user->update([
            'name' => trim($validated['name']),
            'username' => $validated['username'],
            'bio' => isset($validated['bio']) ? trim((string) $validated['bio']) : null,
        ]);

        return redirect()
            ->route('profiles.show', $user)
            ->with('status', 'Profile updated.');
    }
}
