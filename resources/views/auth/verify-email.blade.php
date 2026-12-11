<x-layouts.app title="Verify email">
    <div class="adda-auth-shell">
        <p class="adda-kicker">{{ config('app.name', 'OpenTalk') }}</p>
        <h1 class="adda-headline">Verify your email</h1>
        <p class="adda-subhead">
            Check your inbox for a verification link before posting or interacting on OpenTalk.
        </p>

        @if (session('status') === 'verification-link-sent')
            <x-alert type="success">
                A new verification link has been sent to your email address.
            </x-alert>
        @endif

        <div class="adda-form-footer">
            <form method="POST" action="{{ route('verification.send') }}">
                @csrf
                <button type="submit" class="adda-btn adda-btn--primary">Resend verification email</button>
            </form>

            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="adda-btn adda-btn--ghost">Log out</button>
            </form>
        </div>
    </div>
</x-layouts.app>
