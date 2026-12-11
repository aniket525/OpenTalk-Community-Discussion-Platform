<x-layouts.app title="Reset password">
    <div class="adda-auth-shell">
        <p class="adda-kicker">{{ config('app.name', 'OpenTalk') }}</p>
        <h1 class="adda-headline">Reset password</h1>
        <p class="adda-subhead">Enter your email address to receive a password reset link.</p>

        @if ($errors->any())
            <x-alert type="error">{{ $errors->first() }}</x-alert>
        @endif

        <form method="POST" action="{{ route('password.email') }}" class="adda-form">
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

            <div class="adda-form-footer">
                <button type="submit" class="adda-btn adda-btn--primary">Send reset link</button>
                <a href="{{ route('login') }}" class="adda-link">Back to log in</a>
            </div>
        </form>
    </div>
</x-layouts.app>
