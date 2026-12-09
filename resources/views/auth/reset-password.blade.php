<x-layouts.app title="Choose new password">
    <div class="adda-auth-shell">
        <p class="adda-kicker">{{ config('app.name', 'Adda') }}</p>
        <h1 class="adda-headline">New password</h1>
        <p class="adda-subhead">Choose a new password for your Adda account.</p>

        @if ($errors->any())
            <x-alert type="error">{{ $errors->first() }}</x-alert>
        @endif

        <form method="POST" action="{{ route('password.update') }}" class="adda-form">
            @csrf

            <input type="hidden" name="token" value="{{ $request->route('token') }}">

            <div class="adda-field">
                <label class="adda-label" for="email">Email</label>
                <input
                    id="email"
                    name="email"
                    type="email"
                    class="adda-input"
                    value="{{ old('email', $request->email) }}"
                    required
                    autocomplete="email"
                    aria-invalid="{{ $errors->has('email') ? 'true' : 'false' }}"
                >
                @error('email')
                    <p class="adda-field-error">{{ $message }}</p>
                @enderror
            </div>

            <div class="adda-field">
                <label class="adda-label" for="password">New password</label>
                <input
                    id="password"
                    name="password"
                    type="password"
                    class="adda-input"
                    required
                    autofocus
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
                <button type="submit" class="adda-btn adda-btn--primary">Update password</button>
            </div>
        </form>
    </div>
</x-layouts.app>
