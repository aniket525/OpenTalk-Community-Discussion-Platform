<?php

namespace App\Http\Controllers;

use App\Models\Post;
use App\Models\Thread;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Gate;

class NotificationController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        $notifications = $user->notifications()->paginate(15);
        $unreadCount = $user->unreadNotifications()->count();

        return view('notifications.index', [
            'notifications' => $notifications,
            'unreadCount' => $unreadCount,
        ]);
    }

    public function visit(Request $request, DatabaseNotification $notification): RedirectResponse
    {
        $this->authorizeOwnership($request->user(), $notification);

        $notification->markAsRead();

        $threadId = $notification->data['thread_id'] ?? null;
        $postId = $notification->data['post_id'] ?? null;

        if ($threadId) {
            $thread = Thread::query()->with('category')->find($threadId);

            if ($thread && Gate::forUser($request->user())->allows('view', $thread)) {
                $url = route('threads.show', $thread);

                if ($postId) {
                    $post = Post::query()->with(['thread.category', 'group', 'community', 'author.privacySettings'])->find($postId);
                    if (! $post || ! Gate::forUser($request->user())->allows('view', $post)) {
                        return redirect()
                            ->route('notifications.index')
                            ->with('error', 'The referenced discussion is no longer available.');
                    }
                    $url .= '#post-'.$postId;
                }

                return redirect($url);
            }

            return redirect()
                ->route('notifications.index')
                ->with('error', 'The referenced discussion is no longer available.');
        }

        if ($postId) {
            $post = Post::query()
                ->with(['thread.category', 'group', 'community', 'author.privacySettings'])
                ->find($postId);

            if (! $post || ! Gate::forUser($request->user())->allows('view', $post)) {
                return redirect()
                    ->route('notifications.index')
                    ->with('error', 'The referenced discussion is no longer available.');
            }
        }

        $targetUrl = $notification->data['url'] ?? null;
        if (is_string($targetUrl) && $targetUrl !== '') {
            $parsed = parse_url($targetUrl);
            $appHost = parse_url(config('app.url', 'http://localhost'), PHP_URL_HOST);

            if (! isset($parsed['host']) || $parsed['host'] === $appHost || $parsed['host'] === $request->getHost()) {
                return redirect($targetUrl);
            }
        }

        return redirect()
            ->route('notifications.index')
            ->with('error', 'The referenced discussion is no longer available.');
    }

    public function markAsRead(Request $request, DatabaseNotification $notification): RedirectResponse
    {
        $this->authorizeOwnership($request->user(), $notification);

        $notification->markAsRead();

        return redirect()
            ->route('notifications.index')
            ->with('status', 'Notification marked as read.');
    }

    public function markAllRead(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return redirect()
            ->route('notifications.index')
            ->with('status', 'All notifications marked as read.');
    }

    private function authorizeOwnership(User $user, DatabaseNotification $notification): void
    {
        if (
            $notification->notifiable_type !== User::class
            || (int) $notification->notifiable_id !== (int) $user->id
        ) {
            abort(403, 'You cannot access another user\'s notifications.');
        }
    }
}
