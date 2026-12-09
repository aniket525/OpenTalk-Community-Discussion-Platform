<x-layouts.app title="Log in">
    <div class="adda-auth-shell">
        <p class="adda-kicker">{{ config('app.name', 'Adda') }}</p>
        <h1 class="adda-headline">Log in</h1>
        <p class="adda-subhead">Sign in to your Adda account to join discussions.</p>

        @if ($errors->any())
            <x-alert type="error">{{ $errors->first() }}</x-alert>
        @endif

        <form method="POST" action="{{ route('login') }}" class="adda-form">
            @csrf

            <div class="adda-field">
                <label class="adda-label" for="email">Email</label>
                <input
                    id="email"
                    name="email"
                    type="email"
                    class="adda-input"
                    value="{{ old('email') }}"
                    required
                    autofocus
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
                    autocomplete="current-password"
                    aria-invalid="{{ $errors->has('password') ? 'true' : 'false' }}"
                >
                @error('password')
                    <p class="adda-field-error">{{ $message }}</p>
                @enderror
            </div>

            <label class="adda-checkbox-row" for="remember">
                <input id="remember" name="remember" type="checkbox" {{ old('remember') ? 'checked' : '' }}>
                <span>Keep me signed in</span>
            </label>

            <div class="adda-form-footer">
                <button type="submit" class="adda-btn adda-btn--primary">Log in</button>

                @if (Route::has('password.request'))
                    <a href="{{ route('password.request') }}" class="adda-link">Forgot password?</a>
                @endif
            </div>
        </form>

        @if (Route::has('register') && $registrationEnabled)
            <p class="adda-hint" style="margin-top: 2rem;">
                Need an account? <a href="{{ route('register') }}" class="adda-link">Register for {{ $siteName }}</a>
            </p>
        @elseif (! $registrationEnabled)
            <p class="adda-hint" style="margin-top: 2rem;">
                New account registration is currently closed.
            </p>
        @endif
    </div>
</x-layouts.app>
