<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\FollowService;
use App\Services\ProfileService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class FollowController extends Controller
{
    public function __construct(
        private readonly FollowService $follows,
        private readonly ProfileService $profiles,
    ) {}

    public function toggle(Request $request, User $user): RedirectResponse
    {
        $status = $this->follows->toggleFollow($request->user(), $user);

        $message = match ($status) {
            'accepted' => "You are now following @{$user->username}.",
            'pending' => "Follow request sent to @{$user->username}.",
            default => "Unfollowed @{$user->username}.",
        };

        return back()->with('status', $message);
    }

    public function followers(Request $request, User $user): View
    {
        abort_if($user->isDeactivated() && ! $request->user()?->isAdmin(), 404);
        abort_unless($this->profiles->canViewFullProfile($request->user(), $user), 403, 'Followers list is private.');

        $list = $user->followers()
            ->wherePivot('status', 'accepted')
            ->with('profile')
            ->orderByDesc('user_followers.accepted_at')
            ->paginate(20);

        return view('follows.list', [
            'profileUser' => $user,
            'mode' => 'followers',
            'users' => $list,
        ]);
    }

    public function following(Request $request, User $user): View
    {
        abort_if($user->isDeactivated() && ! $request->user()?->isAdmin(), 404);
        abort_unless($this->profiles->canViewFullProfile($request->user(), $user), 403, 'Following list is private.');

        $list = $user->following()
            ->wherePivot('status', 'accepted')
            ->with('profile')
            ->orderByDesc('user_followers.accepted_at')
            ->paginate(20);

        return view('follows.list', [
            'profileUser' => $user,
            'mode' => 'following',
            'users' => $list,
        ]);
    }

    public function requests(Request $request): View
    {
        $pending = $request->user()
            ->followers()
            ->wherePivot('status', 'pending')
            ->with('profile')
            ->orderByDesc('user_followers.created_at')
            ->paginate(20);

        return view('follows.requests', [
            'requests' => $pending,
        ]);
    }

    public function approve(Request $request, User $follower): RedirectResponse
    {
        $this->follows->approveRequest($request->user(), $follower);

        return back()->with('status', "Approved @{$follower->username}.");
    }

    public function reject(Request $request, User $follower): RedirectResponse
    {
        $this->follows->rejectRequest($request->user(), $follower);

        return back()->with('status', "Declined @{$follower->username}.");
    }
}
