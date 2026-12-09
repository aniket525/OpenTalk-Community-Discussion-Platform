@props(['title' => null])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ $title ? $title.' — '.$siteName : $siteName }}</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Schibsted+Grotesk:wght@400;500;600;700&display=swap" rel="stylesheet">

    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @else
        <style>{!! file_get_contents(resource_path('css/forum.css')) !!}</style>
    @endif
    @livewireStyles
</head>
<body>
    <a class="skip-link" href="#main-content">Skip to content</a>

    <header class="adda-header">
        <div class="adda-container adda-header-inner">
            <a href="{{ route('home') }}" class="adda-brand">{{ $siteName }}</a>

            <nav class="adda-nav" aria-label="Primary navigation">
                <a
                    href="{{ route('home') }}"
                    class="adda-nav-link"
                    @if(request()->routeIs('home', 'categories.*', 'threads.*')) aria-current="page" @endif
                >
                    Discussions
                </a>

                <a
                    href="{{ route('search.index') }}"
                    class="adda-nav-link"
                    @if(request()->routeIs('search.*')) aria-current="page" @endif
                >
                    Search
                </a>

                @auth
                    @php
                        $unreadNotificationsCount = auth()->user()->unreadNotifications()->count();
                    @endphp
                    <a
                        href="{{ route('notifications.index') }}"
                        class="adda-nav-link"
                        @if(request()->routeIs('notifications.*')) aria-current="page" @endif
                    >
                        Notifications
                        @if ($unreadNotificationsCount > 0)
                            <span class="adda-nav-count">({{ $unreadNotificationsCount }})</span>
                        @endif
                    </a>

                    @can('access-moderation')
                        <a
                            href="{{ route('moderation.index') }}"
                            class="adda-nav-link"
                            @if(request()->routeIs('moderation.*')) aria-current="page" @endif
                        >
                            Moderation
                        </a>
                    @endcan

                    @can('access-admin')
                        <a
                            href="{{ route('admin.index') }}"
                            class="adda-nav-link"
                            @if(request()->routeIs('admin.*')) aria-current="page" @endif
                        >
                            Admin
                        </a>
                    @endcan

                    <a
                        href="{{ route('profiles.show', auth()->user()) }}"
                        class="adda-nav-link"
                        @if(request()->routeIs('profiles.*')) aria-current="page" @endif
                    >
                        Profile
                    </a>

                    <a
                        href="{{ route('account.show') }}"
                        class="adda-nav-link"
                        @if(request()->routeIs('account.*')) aria-current="page" @endif
                    >
                        {{ auth()->user()->username ?? auth()->user()->name }}
                    </a>
                @endauth
            </nav>

            <div class="adda-nav-actions">
                @auth
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="adda-btn adda-btn--ghost">Log out</button>
                    </form>
                @else
                    <a href="{{ route('login') }}" class="adda-btn adda-btn--ghost">Log in</a>
                    @if (Route::has('register') && $registrationEnabled)
                        <a href="{{ route('register') }}" class="adda-btn adda-btn--primary">Register</a>
                    @endif
                @endauth
            </div>
        </div>
    </header>

    <main id="main-content" class="adda-main">
        <div class="adda-container">
            @auth
                @if (auth()->user()->isSuspended())
                    <x-alert type="error">
                        Your account is suspended
                        @if (auth()->user()->isPermanentlySuspended())
                            permanently.
                        @else
                            until {{ auth()->user()->suspended_until?->toDayDateTimeString() }}.
                        @endif
                        @if (auth()->user()->suspended_reason)
                            Reason: {{ auth()->user()->suspended_reason }}
                        @endif
                    </x-alert>
                @endif
            @endauth

            @if (session('status'))
                <x-alert type="success">{{ session('status') }}</x-alert>
            @endif

            @if (session('error'))
                <x-alert type="error">{{ session('error') }}</x-alert>
            @endif

            {{ $slot }}
        </div>
    </main>

    <footer class="adda-footer">
        <div class="adda-container adda-footer-inner">
            <span>{{ $siteName }}</span>
            <span>{{ $siteTagline }}</span>
        </div>
    </footer>

    @livewireScripts
</body>
</html>
