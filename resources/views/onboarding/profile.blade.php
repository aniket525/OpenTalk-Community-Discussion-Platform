<x-layouts.app title="Complete your profile">
    <div class="adda-auth-shell" style="max-width: 680px;">
        <p class="adda-kicker">{{ config('app.name', 'OpenTalk') }} Onboarding</p>
        <h1 class="adda-headline">Set up your profile</h1>
        <p class="adda-subhead">Tell the community who you are and personalize your experience.</p>

        @if ($errors->any())
            <x-alert type="error">{{ $errors->first() }}</x-alert>
        @endif

        <form method="POST" action="{{ route('onboarding.profile.store') }}" class="adda-form">
            @csrf

            <div class="adda-field">
                <label class="adda-label" for="bio">Short bio</label>
                <textarea id="bio" name="bio" rows="3" class="adda-textarea" placeholder="What are you building, learning, or interested in?">{{ old('bio', $user->bio) }}</textarea>
            </div>

            <div class="adda-field">
                <label class="adda-label" for="profession">Profession / Headline</label>
                <input id="profession" name="profession" type="text" class="adda-input" value="{{ old('profession', $user->profile?->profession) }}" placeholder="e.g. Full-stack Developer">
            </div>

            <div class="adda-field">
                <label class="adda-label" for="location">Location</label>
                <input id="location" name="location" type="text" class="adda-input" value="{{ old('location', $user->profile?->location) }}" placeholder="City, Country">
            </div>

            <div class="adda-field">
                <span class="adda-label">Professional roles (select up to 5)</span>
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
                <label class="adda-label" for="interests_text">Interests (comma-separated)</label>
                <input id="interests_text" name="interests_text" type="text" class="adda-input" value="{{ old('interests_text', $interestsInput) }}" placeholder="Laravel, AI, Design, Gaming">
            </div>

            <div class="adda-field">
                <label class="adda-label" for="theme">Preferred theme</label>
                <select id="theme" name="theme" class="adda-input">
                    @php($currentTheme = old('theme', $user->preferences?->theme ?? 'dark'))
                    <option value="dark" {{ $currentTheme === 'dark' ? 'selected' : '' }}>Dark mode</option>
                    <option value="light" {{ $currentTheme === 'light' ? 'selected' : '' }}>Light mode</option>
                    <option value="system" {{ $currentTheme === 'system' ? 'selected' : '' }}>System default</option>
                </select>
            </div>

            <div class="adda-form-footer">
                <button type="submit" class="adda-btn adda-btn--primary">Finish setup</button>
                <a href="{{ route('home') }}" class="adda-link">Skip for now</a>
            </div>
        </form>
    </div>
</x-layouts.app>
