<x-layouts.app title="Settings">
    <p class="adda-kicker">{{ config('app.name', 'OpenTalk') }}</p>
    <h1 class="adda-headline">Settings</h1>
    <p class="adda-subhead">Manage your account, privacy, notifications, appearance, and content preferences.</p>

    <nav class="adda-profile-tabs" aria-label="Settings categories">
        @foreach ([
            'account' => 'Account',
            'privacy' => 'Privacy',
            'notifications' => 'Notifications',
            'appearance' => 'Appearance',
            'content' => 'Content',
        ] as $tKey => $tLabel)
            <a href="{{ route('settings.index', ['tab' => $tKey]) }}" class="adda-profile-tab {{ $activeTab === $tKey ? 'is-active' : '' }}">
                {{ $tLabel }}
            </a>
        @endforeach
    </nav>

    @if ($errors->any())
        <x-alert type="error">{{ $errors->first() }}</x-alert>
    @endif

    @if ($activeTab === 'account')
        <section class="adda-section">
            <h2 class="adda-section-title">Account security &amp; sessions</h2>
            <p class="adda-hint">Update your email, password, active device sessions, or deactivate your account.</p>
            <div style="display: flex; gap: 0.75rem; flex-wrap: wrap; margin-bottom: 1.5rem;">
                <a href="{{ route('account.show') }}" class="adda-btn adda-btn--primary">Open full Account Controls</a>
                <a href="{{ route('profiles.edit', $user) }}" class="adda-btn">Edit public profile</a>
            </div>
            <p class="adda-hint">Active device sessions tracked: {{ $sessions->count() }}</p>
        </section>
    @elseif ($activeTab === 'privacy')
        @php($privacy = $user->privacySettings)
        <section class="adda-section" style="max-width: 600px;">
            <h2 class="adda-section-title">Privacy controls</h2>
            <form method="POST" action="{{ route('settings.privacy.update') }}" class="adda-form">
                @csrf
                @method('PUT')

                <label class="adda-checkbox-row" for="s_is_private">
                    <input type="hidden" name="is_private" value="0">
                    <input id="s_is_private" name="is_private" type="checkbox" value="1" {{ old('is_private', $privacy?->is_private) ? 'checked' : '' }}>
                    <span>Private account</span>
                </label>

                <label class="adda-checkbox-row" for="s_req_approval">
                    <input type="hidden" name="require_follow_approval" value="0">
                    <input id="s_req_approval" name="require_follow_approval" type="checkbox" value="1" {{ old('require_follow_approval', $privacy?->require_follow_approval) ? 'checked' : '' }}>
                    <span>Require follow approval</span>
                </label>

                <div class="adda-field">
                    <label class="adda-label" for="s_profile_vis">Profile visibility</label>
                    <select id="s_profile_vis" name="profile_visibility" class="adda-input">
                        @php($pv = $privacy?->profile_visibility ?? 'public')
                        <option value="public" {{ $pv === 'public' ? 'selected' : '' }}>Public</option>
                        <option value="followers" {{ $pv === 'followers' ? 'selected' : '' }}>Followers only</option>
                        <option value="private" {{ $pv === 'private' ? 'selected' : '' }}>Only me</option>
                    </select>
                </div>

                <div class="adda-field">
                    <label class="adda-label" for="s_activity_vis">Activity visibility</label>
                    <select id="s_activity_vis" name="activity_visibility" class="adda-input">
                        @php($av = $privacy?->activity_visibility ?? 'public')
                        <option value="public" {{ $av === 'public' ? 'selected' : '' }}>Public</option>
                        <option value="followers" {{ $av === 'followers' ? 'selected' : '' }}>Followers only</option>
                        <option value="private" {{ $av === 'private' ? 'selected' : '' }}>Only me</option>
                    </select>
                </div>

                <div class="adda-field">
                    <label class="adda-label" for="s_likes_vis">Likes visibility</label>
                    <select id="s_likes_vis" name="likes_visibility" class="adda-input">
                        @php($lv = $privacy?->likes_visibility ?? 'public')
                        <option value="public" {{ $lv === 'public' ? 'selected' : '' }}>Public</option>
                        <option value="followers" {{ $lv === 'followers' ? 'selected' : '' }}>Followers only</option>
                        <option value="private" {{ $lv === 'private' ? 'selected' : '' }}>Only me</option>
                    </select>
                </div>

                <div class="adda-field">
                    <label class="adda-label" for="s_msg_perm">Direct messages permission</label>
                    <select id="s_msg_perm" name="message_permission" class="adda-input">
                        @php($mp = $privacy?->message_permission ?? 'everyone')
                        <option value="everyone" {{ $mp === 'everyone' ? 'selected' : '' }}>Everyone</option>
                        <option value="followers" {{ $mp === 'followers' ? 'selected' : '' }}>Followers / following only</option>
                        <option value="nobody" {{ $mp === 'nobody' ? 'selected' : '' }}>Nobody</option>
                    </select>
                </div>

                <button type="submit" class="adda-btn adda-btn--primary">Save privacy settings</button>
            </form>
        </section>
    @elseif ($activeTab === 'notifications')
        @php($np = $user->notificationPreferences)
        <section class="adda-section" style="max-width: 560px;">
            <h2 class="adda-section-title">Notification preferences</h2>
            <form method="POST" action="{{ route('settings.notifications.update') }}" class="adda-form">
                @csrf
                @method('PUT')

                @foreach ([
                    'follow_notifications' => 'New followers and follow requests',
                    'like_notifications' => 'Likes on your posts',
                    'comment_notifications' => 'Comments and replies',
                    'mention_notifications' => '@Mentions in posts',
                    'repost_notifications' => 'Reposts of your content',
                    'group_notifications' => 'Group invitations, approvals, roles, and announcements',
                    'message_notifications' => 'Direct messages',
                ] as $field => $label)
                    <label class="adda-checkbox-row" for="np_{{ $field }}">
                        <input id="np_{{ $field }}" name="{{ $field }}" type="checkbox" value="1" {{ ($np?->{$field} ?? true) ? 'checked' : '' }}>
                        <span>{{ $label }}</span>
                    </label>
                @endforeach

                <div class="adda-form-footer">
                    <button type="submit" class="adda-btn adda-btn--primary">Save preferences</button>
                </div>
            </form>
        </section>
    @elseif ($activeTab === 'appearance')
        @php($pref = $user->preferences)
        <section class="adda-section" style="max-width: 520px;">
            <h2 class="adda-section-title">Appearance &amp; Feed defaults</h2>
            <form method="POST" action="{{ route('settings.appearance.update') }}" class="adda-form">
                @csrf
                @method('PUT')

                <div class="adda-field">
                    <label class="adda-label" for="s_theme">Color theme</label>
                    <select id="s_theme" name="theme" class="adda-input">
                        @php($th = $pref?->theme ?? 'dark')
                        <option value="dark" {{ $th === 'dark' ? 'selected' : '' }}>Dark mode</option>
                        <option value="light" {{ $th === 'light' ? 'selected' : '' }}>Light mode</option>
                        <option value="system" {{ $th === 'system' ? 'selected' : '' }}>System preference</option>
                    </select>
                </div>

                <div class="adda-field">
                    <label class="adda-label" for="s_default_feed">Default timeline tab</label>
                    <select id="s_default_feed" name="default_feed" class="adda-input">
                        @php($df = $pref?->default_feed ?? 'for_you')
                        <option value="for_you" {{ $df === 'for_you' ? 'selected' : '' }}>For You</option>
                        <option value="following" {{ $df === 'following' ? 'selected' : '' }}>Following</option>
                        <option value="latest" {{ $df === 'latest' ? 'selected' : '' }}>Latest</option>
                    </select>
                </div>

                <button type="submit" class="adda-btn adda-btn--primary">Save appearance</button>
            </form>
        </section>
    @elseif ($activeTab === 'content')
        <section class="adda-section">
            <h2 class="adda-section-title">Followed hashtags</h2>
            @if ($user->followedHashtags->isEmpty())
                <x-empty-state title="No followed hashtags" body="Follow hashtags from posts or Explore to customize your feed." />
            @else
                <div class="adda-chip-list">
                    @foreach ($user->followedHashtags as $tag)
                        <div style="display: inline-flex; align-items: center; gap: 0.35rem;">
                            <a href="{{ route('hashtags.show', $tag->slug) }}" class="adda-chip adda-chip--accent">#{{ $tag->name }}</a>
                            <form method="POST" action="{{ route('hashtags.follow', $tag->slug) }}">
                                @csrf
                                <button type="submit" class="adda-btn" style="padding: 0.15rem 0.45rem; font-size: 0.72rem;">Unfollow</button>
                            </form>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>

        <section class="adda-section">
            <h2 class="adda-section-title">Muted words</h2>
            <form method="POST" action="{{ route('settings.muted-words.store') }}" style="display: flex; gap: 0.5rem; max-width: 420px; margin-bottom: 1rem;">
                @csrf
                <input name="word" type="text" class="adda-input" placeholder="Mute word or phrase..." required minlength="2" maxlength="80">
                <button type="submit" class="adda-btn adda-btn--primary">Mute</button>
            </form>

            @if ($user->mutedWords->isEmpty())
                <p class="adda-hint">No muted words configured.</p>
            @else
                <ul class="thread-row-list">
                    @foreach ($user->mutedWords as $muted)
                        <li class="thread-row">
                            <div class="thread-row-main"><strong>{{ $muted->word }}</strong></div>
                            <form method="POST" action="{{ route('settings.muted-words.destroy', $muted) }}">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="adda-btn">Remove</button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="adda-section">
            <h2 class="adda-section-title">Blocked accounts</h2>
            <form method="POST" action="{{ route('settings.blocked.store') }}" style="display: flex; gap: 0.5rem; max-width: 420px; margin-bottom: 1rem;">
                @csrf
                <input name="username" type="text" class="adda-input" placeholder="Enter @username to block..." required>
                <button type="submit" class="adda-btn adda-btn--primary">Block</button>
            </form>

            @if ($user->blockedUsers->isEmpty())
                <p class="adda-hint">You have not blocked any accounts.</p>
            @else
                <ul class="thread-row-list">
                    @foreach ($user->blockedUsers as $blocked)
                        <li class="thread-row">
                            <div class="thread-row-main">
                                <strong>{{ $blocked->name }}</strong> ({{ '@'.$blocked->username }})
                            </div>
                            <form method="POST" action="{{ route('settings.blocked.destroy', $blocked) }}">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="adda-btn">Unblock</button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    @endif
</x-layouts.app>
