<?php

namespace App\Http\Controllers;

use App\Models\BlockedUser;
use App\Models\MutedWord;
use App\Models\User;
use App\Models\UserFollower;
use App\Models\UserSession;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SettingsController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user()->load([
            'privacySettings',
            'notificationPreferences',
            'preferences',
            'followedHashtags',
            'mutedWords',
            'blockedUsers',
        ]);

        $tab = in_array($request->query('tab'), ['account', 'privacy', 'notifications', 'appearance', 'content'], true)
            ? (string) $request->query('tab')
            : 'account';

        $sessions = UserSession::query()
            ->where('user_id', $user->id)
            ->whereNull('revoked_at')
            ->latest('last_active_at')
            ->get();

        return view('settings.index', [
            'user' => $user,
            'activeTab' => $tab,
            'sessions' => $sessions,
            'currentSessionId' => $request->session()->getId(),
        ]);
    }

    public function updatePrivacy(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'is_private' => ['nullable', 'boolean'],
            'require_follow_approval' => ['nullable', 'boolean'],
            'profile_visibility' => ['required', Rule::in(['public', 'followers', 'private'])],
            'activity_visibility' => ['required', Rule::in(['public', 'followers', 'private'])],
            'likes_visibility' => ['required', Rule::in(['public', 'followers', 'private'])],
            'message_permission' => ['required', Rule::in(['everyone', 'followers', 'nobody'])],
        ]);

        $request->user()->privacySettings()->updateOrCreate(
            ['user_id' => $request->user()->id],
            [
                'is_private' => (bool) ($validated['is_private'] ?? false),
                'require_follow_approval' => (bool) ($validated['require_follow_approval'] ?? false),
                'profile_visibility' => $validated['profile_visibility'],
                'activity_visibility' => $validated['activity_visibility'],
                'likes_visibility' => $validated['likes_visibility'],
                'message_permission' => $validated['message_permission'],
            ]
        );

        return redirect()->route('settings.index', ['tab' => 'privacy'])->with('status', 'Privacy settings saved.');
    }

    public function updateNotifications(Request $request): RedirectResponse
    {
        $keys = [
            'follow_notifications',
            'like_notifications',
            'comment_notifications',
            'mention_notifications',
            'repost_notifications',
            'group_notifications',
            'message_notifications',
        ];

        $payload = [];
        foreach ($keys as $key) {
            $payload[$key] = $request->boolean($key);
        }

        $request->user()->notificationPreferences()->updateOrCreate(
            ['user_id' => $request->user()->id],
            $payload
        );

        return redirect()->route('settings.index', ['tab' => 'notifications'])->with('status', 'Notification preferences saved.');
    }

    public function updateAppearance(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'theme' => ['required', Rule::in(['light', 'dark', 'system'])],
            'default_feed' => ['required', Rule::in(['for_you', 'following', 'latest'])],
        ]);

        $request->user()->preferences()->updateOrCreate(
            ['user_id' => $request->user()->id],
            $validated
        );

        return redirect()
            ->route('settings.index', ['tab' => 'appearance'])
            ->withCookie(cookie('adda_theme', $validated['theme'], 60 * 24 * 365))
            ->with('status', 'Appearance preferences updated.');
    }

    public function addMutedWord(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'word' => ['required', 'string', 'min:2', 'max:80'],
        ]);

        $word = Str::lower(trim($validated['word']));

        MutedWord::query()->firstOrCreate([
            'user_id' => $request->user()->id,
            'word' => $word,
        ]);

        return redirect()->route('settings.index', ['tab' => 'content'])->with('status', "Muted '{$word}'.");
    }

    public function removeMutedWord(Request $request, MutedWord $mutedWord): RedirectResponse
    {
        abort_unless((int) $mutedWord->user_id === (int) $request->user()->id, 403);
        $mutedWord->delete();

        return redirect()->route('settings.index', ['tab' => 'content'])->with('status', 'Muted word removed.');
    }

    public function blockUser(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'username' => ['required', 'string', 'max:32'],
        ]);

        $handle = Str::lower(ltrim(trim($validated['username']), '@'));
        $target = User::query()->where('username', $handle)->first();

        if (! $target || $target->id === $request->user()->id) {
            return redirect()->route('settings.index', ['tab' => 'content'])
                ->withErrors(['username' => 'Enter another valid username to block.']);
        }

        $actor = $request->user();

        DB::transaction(function () use ($actor, $target): void {
            BlockedUser::query()->firstOrCreate([
                'user_id' => $actor->id,
                'blocked_user_id' => $target->id,
            ], ['created_at' => now()]);

            UserFollower::query()
                ->where(function ($q) use ($actor, $target): void {
                    $q->where('follower_id', $actor->id)->where('following_id', $target->id);
                })
                ->orWhere(function ($q) use ($actor, $target): void {
                    $q->where('follower_id', $target->id)->where('following_id', $actor->id);
                })
                ->delete();
        });

        return redirect()->route('settings.index', ['tab' => 'content'])->with('status', "Blocked @{$target->username}.");
    }

    public function unblockUser(Request $request, User $user): RedirectResponse
    {
        $request->user()->blockedUsers()->detach($user->id);

        return redirect()->route('settings.index', ['tab' => 'content'])->with('status', "Unblocked @{$user->username}.");
    }
}
