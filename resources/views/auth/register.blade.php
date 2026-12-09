<x-layouts.app title="Register">
    <div class="adda-auth-shell">
        <p class="adda-kicker">{{ config('app.name', 'Adda') }}</p>
        <h1 class="adda-headline">Create account</h1>
        <p class="adda-subhead">Join Adda as a community member.</p>

        @if ($errors->any())
            <x-alert type="error">{{ $errors->first() }}</x-alert>
        @endif

        <form method="POST" action="{{ route('register') }}" class="adda-form">
            @csrf

            <div class="adda-field">
                <label class="adda-label" for="name">Display name</label>
                <input
                    id="name"
                    name="name"
                    type="text"
                    class="adda-input"
                    value="{{ old('name') }}"
                    required
                    autofocus
                    autocomplete="name"
                    aria-invalid="{{ $errors->has('name') ? 'true' : 'false' }}"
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
                    value="{{ old('username') }}"
                    required
                    autocomplete="username"
                    aria-invalid="{{ $errors->has('username') ? 'true' : 'false' }}"
                >
                <p class="adda-hint">3–32 characters: letters, numbers, hyphens, or underscores.</p>
                @error('username')
                    <p class="adda-field-error">{{ $message }}</p>
                @enderror
            </div>

            <div class="adda-field">
                <label class="adda-label" for="email">Email</label>
                <input
                    id="email"
                    name="email"
                    type="email"
                    class="adda-input"
                    value="{{ old('email') }}"
                    required
                    autocomplete="email"
                    aria-invalid="{{ $errors->has('email') ? 'true' : 'false' }}"
                >
                @error('email')
                    <p class="adda-field-error">{{ $message }}</p>
                @enderror
            </div>

            <div class="adda-field">
                <label class="adda-label" for="password">Password</label>
                <input
                    id="password"
                    name="password"
                    type="password"
                    class="adda-input"
                    required
                    autocomplete="new-password"
                    aria-invalid="{{ $errors->has('password') ? 'true' : 'false' }}"
                >
                @error('password')
                    <p class="adda-field-error">{{ $message }}</p>
                @enderror
            </div>

            <div class="adda-field">
                <label class="adda-label" for="password_confirmation">Confirm password</label>
                <input
                    id="password_confirmation"
                    name="password_confirmation"
                    type="password"
                    class="adda-input"
                    required
                    autocomplete="new-password"
                >
            </div>

            <div class="adda-form-footer">
                <button type="submit" class="adda-btn adda-btn--primary">Create account</button>
                <a href="{{ route('login') }}" class="adda-link">Already registered?</a>
            </div>
        </form>
    </div>
</x-layouts.app>
