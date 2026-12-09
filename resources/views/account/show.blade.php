<x-layouts.app title="Account">
    <div class="adda-auth-shell">
        <p class="adda-kicker">Account</p>
        <h1 class="adda-headline">{{ auth()->user()->name }}</h1>
        <p class="adda-subhead">
            {{ '@'.auth()->user()->username }} ·
            <span class="adda-badge">{{ auth()->user()->role?->label() ?? 'Member' }}</span> ·
            <a href="{{ route('profiles.show', auth()->user()) }}" class="adda-link">View public profile</a>
        </p>

        @if ($errors->updateProfileInformation->any())
            <x-alert type="error">
                {{ $errors->updateProfileInformation->first() }}
            </x-alert>
        @endif

        @if (session('status') === 'profile-information-updated')
            <x-alert type="success">Profile information updated.</x-alert>
        @endif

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
                    value="{{ old('name', auth()->user()->name) }}"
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
                    value="{{ old('username', auth()->user()->username) }}"
                    required
                    autocomplete="username"
                >
            </div>

            <div class="adda-field">
                <label class="adda-label" for="email">Email</label>
                <input
                    id="email"
                    name="email"
                    type="email"
                    class="adda-input"
                    value="{{ old('email', auth()->user()->email) }}"
                    required
                    autocomplete="email"
                >
            </div>

            <div class="adda-field">
                <label class="adda-label" for="bio">Bio</label>
                <textarea id="bio" name="bio" rows="3" class="adda-textarea">{{ old('bio', auth()->user()->bio) }}</textarea>
            </div>

            <div class="adda-form-footer">
                <button type="submit" class="adda-btn adda-btn--primary">Save changes</button>
            </div>
        </form>
    </div>
</x-layouts.app>
