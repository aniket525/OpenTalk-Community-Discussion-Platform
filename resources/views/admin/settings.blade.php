<x-layouts.app title="Admin · Settings" :hide-right-rail="true">
    <p class="adda-kicker">{{ config('app.name', 'OpenTalk') }} · Administration</p>
    <h1 class="adda-headline">Forum settings</h1>
    <p class="adda-subhead">Configure OpenTalk community identity, registration, and pagination defaults.</p>

    @include('admin._nav')

    @if ($errors->any())
        <x-alert type="error">{{ $errors->first() }}</x-alert>
    @endif

    <form method="POST" action="{{ route('admin.settings.update') }}" class="adda-form adda-form-shell">
        @csrf
        @method('PUT')

        <div class="adda-field">
            <label class="adda-label" for="site_name">Community name</label>
            <input id="site_name" name="site_name" type="text" class="adda-input" value="{{ old('site_name', $settings['site_name']) }}" required>
        </div>

        <div class="adda-field">
            <label class="adda-label" for="site_tagline">Community tagline</label>
            <input id="site_tagline" name="site_tagline" type="text" class="adda-input" value="{{ old('site_tagline', $settings['site_tagline']) }}" required>
        </div>

        <div class="adda-field">
            <label class="adda-label" for="registration_enabled">New user registration</label>
            <select id="registration_enabled" name="registration_enabled" class="adda-select">
                <option value="1" @selected(old('registration_enabled', $settings['registration_enabled']) === '1')>Open</option>
                <option value="0" @selected(old('registration_enabled', $settings['registration_enabled']) === '0')>Closed</option>
            </select>
        </div>

        <div class="adda-field">
            <label class="adda-label" for="threads_per_page">Threads per page</label>
            <input id="threads_per_page" name="threads_per_page" type="number" min="5" max="50" class="adda-input" value="{{ old('threads_per_page', $settings['threads_per_page']) }}" required>
        </div>

        <div class="adda-field">
            <label class="adda-label" for="posting_guidelines">Posting guidelines</label>
            <textarea id="posting_guidelines" name="posting_guidelines" rows="4" class="adda-textarea">{{ old('posting_guidelines', $settings['posting_guidelines']) }}</textarea>
        </div>

        <div class="adda-form-footer">
            <button type="submit" class="adda-btn adda-btn--primary" data-loading-text="Saving...">Save settings</button>
        </div>
    </form>
</x-layouts.app>
