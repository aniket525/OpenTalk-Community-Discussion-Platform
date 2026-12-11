<x-layouts.app title="Confirm password">
    <div class="adda-auth-shell">
        <p class="adda-kicker">{{ config('app.name', 'OpenTalk') }}</p>
        <h1 class="adda-headline">Confirm password</h1>
        <p class="adda-subhead">Please confirm your password before continuing.</p>

        @if ($errors->any())
            <x-alert type="error">{{ $errors->first() }}</x-alert>
        @endif

        <form method="POST" action="{{ route('password.confirm.store') }}" class="adda-form">
            @csrf

            <div class="adda-field">
                <label class="adda-label" for="password">Password</label>
                <input
                    id="password"
                    name="password"
                    type="password"
                    class="adda-input"
                    required
                    autofocus
                    autocomplete="current-password"
                >
            </div>

            <div class="adda-form-footer">
                <button type="submit" class="adda-btn adda-btn--primary">Confirm</button>
            </div>
        </form>
    </div>
</x-layouts.app>
