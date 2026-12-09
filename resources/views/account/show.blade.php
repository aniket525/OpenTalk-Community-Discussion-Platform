<x-layouts.app title="Account">
    <div class="adda-auth-shell" style="max-width: 720px;">
        <p class="adda-kicker">Account</p>
        <h1 class="adda-headline">{{ $user->name }}</h1>
        <p class="adda-subhead">
            {{ '@'.$user->username }} ·
            <span class="adda-badge">{{ $user->role?->label() ?? 'Member' }}</span> ·
            <a href="{{ route('profiles.show', $user) }}" class="adda-link">View public profile</a>
            @if ($user->onboarding_completed_at === null)
                · <a href="{{ route('onboarding.profile') }}" class="adda-link">Complete profile setup</a>
            @endif
        </p>

        @if (session('status'))
            <x-alert type="success">
                {{ session('status') === 'profile-information-updated' ? 'Profile information updated.' : (session('status') === 'password-updated' ? 'Password updated.' : session('status')) }}
            </x-alert>
        @endif

        @if ($errors->any())
            <x-alert type="error">{{ $errors->first() }}</x-alert>
        @endif

        @if ($errors->updateProfileInformation->any())
            <x-alert type="error">{{ $errors->updateProfileInformation->first() }}</x-alert>
        @endif

        @if ($errors->updatePassword->any())
            <x-alert type="error">{{ $errors->updatePassword->first() }}</x-alert>
        @endif

        <section class="adda-section">
            <h2 class="adda-section-title">Account identity</h2>
            <form method="POST" action="{{ route('user-profile-information.update') }}" class="adda-form">
                @csrf
                @method('PUT')

                <div class="adda-field">
                    <label class="adda-label" for="name">Name</label>
                    <input
                        id="name"
                        name="name"
                        type="text"
                        class="adda-input"
                        value="{{ old('name', $user->name) }}"
                        required
                        autocomplete="name"
                    >
                </div>

                <div class="adda-field">
                    <label class="adda-label" for="username">Username</label>
                    <input
                        id="username"
                        name="username"
                        type="text"
                        class="adda-input"
                        value="{{ old('username', $user->username) }}"
                        required
                        autocomplete="username"
                    >
                </div>

                <div class="adda-field">
                    <label class="adda-label" for="email">Email (changing requires re-verification)</label>
                    <input
                        id="email"
                        name="email"
                        type="email"
                        class="adda-input"
                        value="{{ old('email', $user->email) }}"
                        required
                        autocomplete="email"
                    >
                </div>

                <div class="adda-field">
                    <label class="adda-label" for="bio">Bio</label>
                    <textarea id="bio" name="bio" rows="3" class="adda-textarea">{{ old('bio', $user->bio) }}</textarea>
                </div>

                <div class="adda-form-footer">
                    <button type="submit" class="adda-btn adda-btn--primary">Save changes</button>
                </div>
            </form>
        </section>

        <section class="adda-section" style="margin-top: 2rem; padding-top: 1.5rem; border-top: 1px solid var(--border-hairline);">
            <h2 class="adda-section-title">Change password</h2>
            <form method="POST" action="{{ route('user-password.update') }}" class="adda-form">
                @csrf
                @method('PUT')

                <div class="adda-field">
                    <label class="adda-label" for="current_password">Current password</label>
                    <div class="adda-password-wrap">
                        <input id="current_password" name="current_password" type="password" class="adda-input" required autocomplete="current-password">
                        <button type="button" class="adda-password-toggle" data-toggle-password="current_password" aria-pressed="false">Show</button>
                    </div>
                </div>

                <div class="adda-field">
                    <label class="adda-label" for="new_password">New password</label>
                    <div class="adda-password-wrap">
                        <input id="new_password" name="password" type="password" class="adda-input" required autocomplete="new-password">
                        <button type="button" class="adda-password-toggle" data-toggle-password="new_password" aria-pressed="false">Show</button>
                    </div>
                </div>

                <div class="adda-field">
                    <label class="adda-label" for="new_password_confirmation">Confirm new password</label>
                    <div class="adda-password-wrap">
                        <input id="new_password_confirmation" name="password_confirmation" type="password" class="adda-input" required autocomplete="new-password">
                        <button type="button" class="adda-password-toggle" data-toggle-password="new_password_confirmation" aria-pressed="false">Show</button>
                    </div>
                </div>

                <div class="adda-form-footer">
                    <button type="submit" class="adda-btn">Update password</button>
                </div>
            </form>
        </section>

        <section class="adda-section" style="margin-top: 2rem; padding-top: 1.5rem; border-top: 1px solid var(--border-hairline);">
            <h2 class="adda-section-title">Active sessions</h2>

            @if ($sessions->isEmpty())
                <p class="adda-hint">Your current session will appear here after your next page request.</p>
            @else
                <ul class="adda-list" style="list-style: none; padding: 0; margin: 0 0 1.25rem 0;">
                    @foreach ($sessions as $session)
                        <li style="display: flex; justify-content: space-between; align-items: center; gap: 1rem; padding: 0.75rem 0; border-bottom: 1px solid var(--border-hairline);">
                            <div>
                                <div style="font-size: 0.9rem;">
                                    {{ $session->ip_address ?: 'Unknown IP' }}
                                    @if ($session->session_id === $currentSessionId)
                                        <span class="adda-badge">Current device</span>
                                    @endif
                                </div>
                                <div class="adda-hint" style="margin: 0.25rem 0 0 0;">
                                    {{ Str::limit($session->user_agent ?: 'Browser session', 90) }} ·
                                    Active {{ $session->last_active_at?->diffForHumans() ?? 'recently' }}
                                </div>
                            </div>
                            <form method="POST" action="{{ route('account.sessions.revoke', $session->session_id) }}">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="adda-btn">Revoke</button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            @endif

            <form method="POST" action="{{ route('account.sessions.logout-others') }}" class="adda-form">
                @csrf
                <div class="adda-field">
                    <label class="adda-label" for="logout_others_password">Confirm password to log out all other devices</label>
                    <input id="logout_others_password" name="current_password" type="password" class="adda-input" required>
                </div>
                <button type="submit" class="adda-btn">Log out from all other devices</button>
            </form>
        </section>

        <section class="adda-section" style="margin-top: 2rem; padding-top: 1.5rem; border-top: 1px solid var(--border-hairline);">
            <h2 class="adda-section-title">Deactivate or delete account</h2>
            <p class="adda-hint">Deactivating signs you out and disables login. Requesting deletion marks your account for removal while preserving referential integrity.</p>

            <form method="POST" action="{{ route('account.deactivate') }}" class="adda-form" data-confirm="Deactivate your Adda account now?" style="margin-bottom: 1.5rem;">
                @csrf
                <div class="adda-field">
                    <label class="adda-label" for="deactivate_password">Current password</label>
                    <input id="deactivate_password" name="current_password" type="password" class="adda-input" required>
                </div>
                <button type="submit" class="adda-btn">Deactivate account</button>
            </form>

            <form method="POST" action="{{ route('account.delete-request') }}" class="adda-form" data-confirm="Request permanent account deletion? You will be signed out immediately.">
                @csrf
                <div class="adda-field">
                    <label class="adda-label" for="delete_password">Current password</label>
                    <input id="delete_password" name="current_password" type="password" class="adda-input" required>
                </div>
                <label class="adda-checkbox-row" for="confirm_deletion">
                    <input id="confirm_deletion" name="confirm_deletion" type="checkbox" value="1" required>
                    <span>I understand this deactivates my account and queues deletion</span>
                </label>
                <div class="adda-form-footer">
                    <button type="submit" class="adda-btn">Request account deletion</button>
                </div>
            </form>
        </section>
    </div>
</x-layouts.app>
