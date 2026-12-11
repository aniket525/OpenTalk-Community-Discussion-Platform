<x-layouts.app :title="'Edit profile: @'.$profileUser->username">
    <nav class="adda-breadcrumb" aria-label="Breadcrumb">
        <a href="{{ route('profiles.show', $profileUser) }}">{{ '@'.$profileUser->username }}</a>
        <span aria-hidden="true">/</span>
        <span>Edit profile</span>
    </nav>

    <div class="adda-auth-shell" style="max-width: 720px;">
        <p class="adda-kicker">{{ config('app.name', 'OpenTalk') }}</p>
        <h1 class="adda-headline">Edit profile</h1>
        <p class="adda-subhead">Customize your identity, avatar, cover banner, skills, and privacy.</p>

        @if ($errors->any())
            <x-alert type="error">{{ $errors->first() }}</x-alert>
        @endif

        <form method="POST" action="{{ route('profiles.update', $profileUser) }}" enctype="multipart/form-data" class="adda-form">
            @csrf
            @method('PUT')

            <section class="adda-section">
                <h2 class="adda-section-title">Profile images</h2>

                <div class="adda-field">
                    <label class="adda-label" for="avatar">Profile picture (JPG, PNG, WebP · max 2 MB)</label>
                    <div style="display: flex; align-items: center; gap: 1rem; margin: 0.5rem 0;">
                        <img
                            id="avatar-preview"
                            src="{{ $profileUser->avatarUrl() ?: '' }}"
                            alt="Avatar preview"
                            style="width: 64px; height: 64px; border-radius: 50%; object-fit: cover; border: 1px solid var(--border-hairline);"
                            {{ $profileUser->avatarUrl() ? '' : 'hidden' }}
                        >
                        <input id="avatar" name="avatar" type="file" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" class="adda-input" data-image-preview="avatar-preview">
                    </div>
                    @if ($profileUser->avatarUrl())
                        <label class="adda-checkbox-row" for="remove_avatar">
                            <input id="remove_avatar" name="remove_avatar" type="checkbox" value="1">
                            <span>Remove current profile picture</span>
                        </label>
                    @endif
                    @error('avatar')
                        <p class="adda-field-error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="adda-field">
                    <label class="adda-label" for="cover">Cover image (JPG, PNG, WebP · max 4 MB)</label>
                    <img
                        id="cover-preview"
                        src="{{ $profileUser->coverUrl() ?: '' }}"
                        alt="Cover preview"
                        style="width: 100%; height: 120px; object-fit: cover; border: 1px solid var(--border-hairline); margin: 0.5rem 0;"
                        {{ $profileUser->coverUrl() ? '' : 'hidden' }}
                    >
                    <input id="cover" name="cover" type="file" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" class="adda-input" data-image-preview="cover-preview">
                    @if ($profileUser->coverUrl())
                        <label class="adda-checkbox-row" for="remove_cover">
                            <input id="remove_cover" name="remove_cover" type="checkbox" value="1">
                            <span>Remove current cover image</span>
                        </label>
                    @endif
                    @error('cover')
                        <p class="adda-field-error">{{ $message }}</p>
                    @enderror
                </div>
            </section>

            <section class="adda-section">
                <h2 class="adda-section-title">Basic details</h2>

                <div class="adda-field">
                    <label class="adda-label" for="name">Display name</label>
                    <input id="name" name="name" type="text" class="adda-input" value="{{ old('name', $profileUser->name) }}" required maxlength="255">
                    @error('name')
                        <p class="adda-field-error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="adda-field">
                    <label class="adda-label" for="username">Username</label>
                    <input id="username" name="username" type="text" class="adda-input" value="{{ old('username', $profileUser->username) }}" required minlength="3" maxlength="32">
                    @error('username')
                        <p class="adda-field-error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="adda-field">
                    <label class="adda-label" for="bio">Bio</label>
                    <textarea id="bio" name="bio" rows="4" class="adda-textarea" maxlength="500">{{ old('bio', $profileUser->bio) }}</textarea>
                    @error('bio')
                        <p class="adda-field-error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="adda-field">
                    <label class="adda-label" for="profession">Profession</label>
                    <input id="profession" name="profession" type="text" class="adda-input" maxlength="180" value="{{ old('profession', $profileUser->profile?->profession) }}">
                </div>

                <div class="adda-field">
                    <label class="adda-label" for="education">Education</label>
                    <input id="education" name="education" type="text" class="adda-input" maxlength="180" value="{{ old('education', $profileUser->profile?->education) }}">
                </div>

                <div class="adda-field">
                    <label class="adda-label" for="location">Location</label>
                    <input id="location" name="location" type="text" class="adda-input" maxlength="120" value="{{ old('location', $profileUser->profile?->location) }}">
                </div>

                <div class="adda-field">
                    <label class="adda-label" for="website">Website (https://...)</label>
                    <input id="website" name="website" type="url" class="adda-input" maxlength="255" value="{{ old('website', $profileUser->profile?->website) }}">
                </div>

                <div class="adda-field">
                    <label class="adda-label" for="birth_date">Date of birth (optional)</label>
                    <input id="birth_date" name="birth_date" type="date" class="adda-input" value="{{ old('birth_date', $profileUser->profile?->birth_date?->format('Y-m-d')) }}">
                </div>
            </section>

            <section class="adda-section">
                <h2 class="adda-section-title">Professional identities, skills & interests</h2>
                <p class="adda-hint">Descriptive badges appear on your profile and do not affect platform permissions.</p>

                <div class="adda-field">
                    <span class="adda-label">Roles (up to 5)</span>
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 0.5rem; margin-top: 0.5rem;">
                        @foreach ($roleOptions as $option)
                            <label class="adda-checkbox-row" style="margin: 0;">
                                <input
                                    type="checkbox"
                                    name="role_keys[]"
                                    value="{{ $option->value }}"
                                    {{ in_array($option->value, old('role_keys', $selectedRoles), true) ? 'checked' : '' }}
                                >
                                <span>{{ $option->label() }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>

                <div class="adda-field">
                    <label class="adda-label" for="skills_text">Skills (comma-separated)</label>
                    <input id="skills_text" name="skills_text" type="text" class="adda-input" value="{{ old('skills_text', $skillsInput) }}" placeholder="PHP, Laravel, Livewire, MySQL">
                </div>

                <div class="adda-field">
                    <label class="adda-label" for="interests_text">Interests (comma-separated)</label>
                    <input id="interests_text" name="interests_text" type="text" class="adda-input" value="{{ old('interests_text', $interestsInput) }}" placeholder="Open Source, AI, Photography">
                </div>
            </section>

            <section class="adda-section">
                <h2 class="adda-section-title">Privacy preferences</h2>
                @php($privacy = $profileUser->privacySettings)

                <label class="adda-checkbox-row" for="is_private">
                    <input type="hidden" name="is_private" value="0">
                    <input id="is_private" name="is_private" type="checkbox" value="1" {{ old('is_private', $privacy?->is_private) ? 'checked' : '' }}>
                    <span>Private account (restrict full profile and require follow approval)</span>
                </label>

                <label class="adda-checkbox-row" for="require_follow_approval">
                    <input type="hidden" name="require_follow_approval" value="0">
                    <input id="require_follow_approval" name="require_follow_approval" type="checkbox" value="1" {{ old('require_follow_approval', $privacy?->require_follow_approval) ? 'checked' : '' }}>
                    <span>Require approval for new followers</span>
                </label>

                <div class="adda-field">
                    <label class="adda-label" for="profile_visibility">Profile visibility</label>
                    <select id="profile_visibility" name="profile_visibility" class="adda-input">
                        @php($pv = old('profile_visibility', $privacy?->profile_visibility ?? 'public'))
                        <option value="public" {{ $pv === 'public' ? 'selected' : '' }}>Public</option>
                        <option value="followers" {{ $pv === 'followers' ? 'selected' : '' }}>Followers only</option>
                        <option value="private" {{ $pv === 'private' ? 'selected' : '' }}>Only me</option>
                    </select>
                </div>

                <div class="adda-field">
                    <label class="adda-label" for="activity_visibility">Posts & activity visibility</label>
                    <select id="activity_visibility" name="activity_visibility" class="adda-input">
                        @php($av = old('activity_visibility', $privacy?->activity_visibility ?? 'public'))
                        <option value="public" {{ $av === 'public' ? 'selected' : '' }}>Public</option>
                        <option value="followers" {{ $av === 'followers' ? 'selected' : '' }}>Followers only</option>
                        <option value="private" {{ $av === 'private' ? 'selected' : '' }}>Only me</option>
                    </select>
                </div>

                <div class="adda-field">
                    <label class="adda-label" for="likes_visibility">Liked posts visibility</label>
                    <select id="likes_visibility" name="likes_visibility" class="adda-input">
                        @php($lv = old('likes_visibility', $privacy?->likes_visibility ?? 'public'))
                        <option value="public" {{ $lv === 'public' ? 'selected' : '' }}>Public</option>
                        <option value="followers" {{ $lv === 'followers' ? 'selected' : '' }}>Followers only</option>
                        <option value="private" {{ $lv === 'private' ? 'selected' : '' }}>Only me</option>
                    </select>
                </div>

                <div class="adda-field">
                    <label class="adda-label" for="message_permission">Who can send direct messages</label>
                    <select id="message_permission" name="message_permission" class="adda-input">
                        @php($mp = old('message_permission', $privacy?->message_permission ?? 'everyone'))
                        <option value="everyone" {{ $mp === 'everyone' ? 'selected' : '' }}>Everyone</option>
                        <option value="followers" {{ $mp === 'followers' ? 'selected' : '' }}>People you follow / approved</option>
                        <option value="nobody" {{ $mp === 'nobody' ? 'selected' : '' }}>Nobody</option>
                    </select>
                </div>
            </section>

            <div class="adda-form-footer">
                <button type="submit" class="adda-btn adda-btn--primary" data-loading-text="Saving...">Save profile</button>
                <a href="{{ route('profiles.show', $profileUser) }}" class="adda-link">Cancel</a>
            </div>
        </form>
    </div>
</x-layouts.app>
