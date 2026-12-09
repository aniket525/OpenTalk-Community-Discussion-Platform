<x-layouts.app :title="'Edit profile: @'.$profileUser->username">
    <nav class="adda-breadcrumb" aria-label="Breadcrumb">
        <a href="{{ route('profiles.show', $profileUser) }}">{{ '@'.$profileUser->username }}</a>
        <span aria-hidden="true">/</span>
        <span>Edit profile</span>
    </nav>

    <div class="adda-auth-shell">
        <p class="adda-kicker">{{ config('app.name', 'Adda') }}</p>
        <h1 class="adda-headline">Edit profile</h1>
        <p class="adda-subhead">Update your public name, handle, and bio.</p>

        @if ($errors->any())
            <x-alert type="error">{{ $errors->first() }}</x-alert>
        @endif

        <form method="POST" action="{{ route('profiles.update', $profileUser) }}" class="adda-form">
            @csrf
            @method('PUT')

            <div class="adda-field">
                <label class="adda-label" for="name">Display name</label>
                <input
                    id="name"
                    name="name"
                    type="text"
                    class="adda-input"
                    value="{{ old('name', $profileUser->name) }}"
                    required
                    maxlength="255"
                >
                @error('name')
                    <p class="adda-field-error">{{ $message }}</p>
                @enderror
            </div>

            <div class="adda-field">
                <label class="adda-label" for="username">Username</label>
                <input
                    id="username"
                    name="username"
                    type="text"
                    class="adda-input"
                    value="{{ old('username', $profileUser->username) }}"
                    required
                    minlength="3"
                    maxlength="32"
                >
                @error('username')
                    <p class="adda-field-error">{{ $message }}</p>
                @enderror
            </div>

            <div class="adda-field">
                <label class="adda-label" for="bio">Bio</label>
                <textarea id="bio" name="bio" rows="4" class="adda-textarea" maxlength="500">{{ old('bio', $profileUser->bio) }}</textarea>
                <p class="adda-hint">Up to 500 characters shown on your public profile.</p>
                @error('bio')
                    <p class="adda-field-error">{{ $message }}</p>
                @enderror
            </div>

            <div class="adda-form-footer">
                <button type="submit" class="adda-btn adda-btn--primary" data-loading-text="Saving...">Save profile</button>
                <a href="{{ route('profiles.show', $profileUser) }}" class="adda-link">Cancel</a>
            </div>
        </form>
    </div>
</x-layouts.app>
