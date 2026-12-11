@props(['title' => null, 'hideRightRail' => false])

@php
    $exploreUrl = Route::has('explore.index') ? route('explore.index') : route('search.index');
    $messagesUrl = Route::has('messages.index') ? route('messages.index') : route('account.show');
    $bookmarksUrl = Route::has('bookmarks.index') ? route('bookmarks.index') : route('account.show');
    $communitiesUrl = Route::has('communities.index') ? route('communities.index') : route('home');
    $groupsUrl = Route::has('groups.index') ? route('groups.index') : route('home');
    $settingsUrl = Route::has('settings.index') ? route('settings.index') : route('account.show');
    $composerUrl = Route::has('threads.create') ? route('threads.create') : route('home');
    $themeValue = $activeTheme ?? 'dark';
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ $themeValue }}">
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
<body class="adda-body">
    <a class="skip-link" href="#main-content">Skip to content</a>

    {{-- Mobile & Tablet compact top bar --}}
    <header class="adda-mobile-topbar">
        <div class="adda-mobile-topbar-inner">
            <div style="display: flex; align-items: center; gap: 0.75rem;">
                <button type="button" class="adda-icon-btn" data-drawer-toggle aria-label="Toggle navigation menu" aria-expanded="false">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path d="M4 6h16M4 12h16M4 18h16" stroke-linecap="round" />
                    </svg>
                </button>
                <a href="{{ route('home') }}" class="adda-brand">
                    <x-adda-logo :size="24" />
                    <span>{{ $siteName }}</span>
                </a>
            </div>

            <div class="adda-nav-actions">
                <button type="button" class="adda-icon-btn" data-theme-toggle title="Toggle light or dark mode" aria-label="Toggle light or dark mode">
                    <span data-theme-label>{{ ($activeTheme ?? 'dark') === 'light' ? 'Dark mode' : 'Light mode' }}</span>
                </button>
                @auth
                    <a href="{{ route('profiles.show', auth()->user()) }}" class="adda-btn adda-btn--ghost" style="padding: 0.35rem 0.75rem;">
                        {{ '@'.auth()->user()->username }}
                    </a>
                @else
                    <a href="{{ route('login') }}" class="adda-btn adda-btn--ghost" style="padding: 0.35rem 0.75rem;">Log in</a>
                    @if (Route::has('register') && $registrationEnabled)
                        <a href="{{ route('register') }}" class="adda-btn adda-btn--primary" style="padding: 0.35rem 0.75rem;">Register</a>
                    @endif
                @endauth
            </div>
        </div>
    </header>

    <div class="adda-drawer-backdrop" id="adda-drawer-backdrop" data-drawer-close aria-hidden="true"></div>

    <div class="adda-shell {{ $hideRightRail ? 'adda-shell--wide' : '' }}" id="adda-workspace-shell">
        {{-- Left Sticky Sidebar --}}
        <aside class="adda-sidebar-left" id="adda-left-sidebar" aria-label="Primary navigation">
            <div class="adda-sidebar-left-inner">
                <div class="adda-sidebar-brand-row">
                    <a href="{{ route('home') }}" class="adda-brand adda-brand--desktop">
                        <x-adda-logo :size="30" />
                        <span class="adda-nav-label">{{ $siteName }}</span>
                    </a>
                    <div style="display: inline-flex; align-items: center; gap: 0.25rem;">
                        <button type="button" class="adda-icon-btn adda-tablet-collapse-btn" data-sidebar-collapse aria-label="Toggle sidebar labels" title="Toggle sidebar labels">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path d="M15 18l-6-6 6-6" stroke-linecap="round" stroke-linejoin="round" />
                            </svg>
                        </button>
                        <button
                            type="button"
                            class="adda-icon-btn adda-sidebar-collapse-btn"
                            data-toggle-left
                            aria-label="Collapse left sidebar"
                            aria-controls="adda-left-sidebar"
                            aria-expanded="true"
                            title="Collapse left sidebar"
                        >
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path d="M15 18l-6-6 6-6" stroke-linecap="round" stroke-linejoin="round" />
                            </svg>
                        </button>
                    </div>
                </div>

                <nav class="adda-side-nav">
                    <p class="adda-kicker adda-nav-label">Discover</p>

                    <a href="{{ route('home') }}" class="adda-side-link {{ request()->routeIs('home') ? 'is-active' : '' }}" @if(request()->routeIs('home')) aria-current="page" @endif>
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" aria-hidden="true"><path d="M3 10.5L12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z" stroke-linejoin="round"/></svg>
                        <span class="adda-nav-label">Home</span>
                    </a>

                    <a href="{{ $exploreUrl }}" class="adda-side-link {{ request()->routeIs('explore.*', 'search.*') ? 'is-active' : '' }}" @if(request()->routeIs('explore.*', 'search.*')) aria-current="page" @endif>
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5" stroke-linecap="round"/></svg>
                        <span class="adda-nav-label">Explore</span>
                    </a>

                    <a href="{{ route('home', ['view' => 'discussions']) }}" class="adda-side-link {{ request()->routeIs('categories.*', 'threads.*') ? 'is-active' : '' }}" @if(request()->routeIs('categories.*', 'threads.*')) aria-current="page" @endif>
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" aria-hidden="true"><path d="M4 6h16M4 12h12M4 18h8" stroke-linecap="round"/></svg>
                        <span class="adda-nav-label">Discussions</span>
                    </a>

                    <a href="{{ $communitiesUrl }}" class="adda-side-link {{ request()->routeIs('communities.*') ? 'is-active' : '' }}">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" aria-hidden="true"><circle cx="9" cy="8" r="3"/><circle cx="17" cy="9" r="2.5"/><path d="M3 20c0-3.3 2.7-6 6-6s6 2.7 6 6M14 20c.3-2.5 2.1-4.5 4.5-4.5 1.7 0 3 1 3.5 2.5" stroke-linecap="round"/></svg>
                        <span class="adda-nav-label">Communities</span>
                    </a>

                    <a href="{{ $groupsUrl }}" class="adda-side-link {{ request()->routeIs('groups.*') ? 'is-active' : '' }}">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="3"/><path d="M7 9h10M7 13h6" stroke-linecap="round"/></svg>
                        <span class="adda-nav-label">Groups</span>
                    </a>

                    @auth
                        <a href="{{ $bookmarksUrl }}" class="adda-side-link {{ request()->routeIs('bookmarks.*') ? 'is-active' : '' }}">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" aria-hidden="true"><path d="M6 3h12a1 1 0 0 1 1 1v17l-7-4-7 4V4a1 1 0 0 1 1-1z" stroke-linejoin="round"/></svg>
                            <span class="adda-nav-label">Bookmarks</span>
                        </a>

                        <p class="adda-kicker adda-nav-label">Your Activity</p>

                        <a href="{{ route('notifications.index') }}" class="adda-side-link {{ request()->routeIs('notifications.*') ? 'is-active' : '' }}" @if(request()->routeIs('notifications.*')) aria-current="page" @endif>
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" aria-hidden="true"><path d="M18 8a6 6 0 1 0-12 0c0 7-3 8-3 8h18s-3-1-3-8"/><path d="M13.73 21a2 2 0 0 1-3.46 0" stroke-linecap="round"/></svg>
                            <span class="adda-nav-label">Notifications</span>
                            @if ($unreadNotificationsCount > 0)
                                <span class="adda-pill-count">{{ $unreadNotificationsCount }}</span>
                            @endif
                        </a>

                        <a href="{{ $messagesUrl }}" class="adda-side-link {{ request()->routeIs('messages.*') ? 'is-active' : '' }}">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" aria-hidden="true"><path d="M4 5h16a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2z"/><path d="m22 7-10 6L2 7" stroke-linecap="round"/></svg>
                            <span class="adda-nav-label">Messages</span>
                            @if ($unreadMessagesCount > 0)
                                <span class="adda-pill-count">{{ $unreadMessagesCount }}</span>
                            @endif
                        </a>

                        <a href="{{ route('profiles.show', auth()->user()) }}" class="adda-side-link {{ request()->routeIs('profiles.*') ? 'is-active' : '' }}" @if(request()->routeIs('profiles.*')) aria-current="page" @endif>
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 20c0-4.4 3.6-7 8-7s8 2.6 8 7" stroke-linecap="round"/></svg>
                            <span class="adda-nav-label">Profile</span>
                        </a>

                        <a href="{{ $settingsUrl }}" class="adda-side-link {{ request()->routeIs('settings.*', 'account.*') ? 'is-active' : '' }}">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09a1.65 1.65 0 0 0-1-1.51 1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09a1.65 1.65 0 0 0 1.51-1 1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
                            <span class="adda-nav-label">Settings</span>
                        </a>

                        @if (auth()->user()->isModerator() || auth()->user()->isAdmin())
                            <details class="adda-more-menu">
                                <summary class="adda-side-link">
                                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" aria-hidden="true"><circle cx="12" cy="12" r="9"/><circle cx="8.5" cy="12" r="1" fill="currentColor"/><circle cx="12" cy="12" r="1" fill="currentColor"/><circle cx="15.5" cy="12" r="1" fill="currentColor"/></svg>
                                    <span class="adda-nav-label">More</span>
                                </summary>
                                <div class="adda-more-links">
                                    @can('access-moderation')
                                        <a href="{{ route('moderation.index') }}" class="adda-side-link {{ request()->routeIs('moderation.*') ? 'is-active' : '' }}">
                                            <span class="adda-nav-label">Moderation</span>
                                        </a>
                                    @endcan
                                    @can('access-admin')
                                        <a href="{{ route('admin.index') }}" class="adda-side-link {{ request()->routeIs('admin.*') ? 'is-active' : '' }}">
                                            <span class="adda-nav-label">Admin</span>
                                        </a>
                                    @endcan
                                </div>
                            </details>
                        @endif

                        <a href="{{ $composerUrl }}" class="adda-btn adda-btn--primary adda-post-cta">
                            <span class="adda-nav-label">Create Post</span>
                        </a>
                    @endauth
                </nav>

                <div class="adda-sidebar-bottom">
                    @auth
                        <div class="adda-user-pill">
                            <a href="{{ route('account.show') }}" class="adda-user-pill-info">
                                <span class="adda-avatar-xs">
                                    @if (auth()->user()->avatarUrl())
                                        <img src="{{ auth()->user()->avatarUrl() }}" alt="{{ auth()->user()->name }}">
                                    @else
                                        {{ strtoupper(substr(auth()->user()->name, 0, 1)) }}
                                    @endif
                                </span>
                                <span class="adda-nav-label adda-user-pill-names">
                                    <strong>{{ auth()->user()->name }}</strong>
                                    <small>{{ '@'.(auth()->user()->username ?? 'member') }}</small>
                                </span>
                            </a>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="adda-btn adda-btn--ghost" style="padding: 0.35rem 0.65rem; font-size: 0.8rem;">Log out</button>
                            </form>
                        </div>
                    @else
                        <div class="adda-auth-rail-actions">
                            <a href="{{ route('login') }}" class="adda-btn adda-btn--ghost">Log in</a>
                            @if (Route::has('register') && $registrationEnabled)
                                <a href="{{ route('register') }}" class="adda-btn adda-btn--primary">Register</a>
                            @endif
                        </div>
                    @endauth
                </div>
            </div>
        </aside>

        {{-- Left Draggable Divider --}}
        <div
            class="adda-splitter"
            data-resizer="left"
            role="separator"
            aria-orientation="vertical"
            aria-label="Resize left navigation sidebar"
            aria-controls="adda-left-sidebar"
            aria-valuemin="0"
            aria-valuemax="360"
            aria-valuenow="240"
            tabindex="0"
            title="Drag to resize left sidebar, double-click to reset"
        ></div>

        {{-- Center Feed / Main Content Column --}}
        <main id="main-content" class="adda-center-col">
            <div class="adda-workspace-dock">
                <button
                    type="button"
                    class="adda-restore-pill adda-restore-pill--left"
                    data-toggle-left
                    data-restore-left
                    aria-label="Expand left sidebar"
                    aria-controls="adda-left-sidebar"
                    aria-expanded="false"
                    title="Expand left sidebar"
                    hidden
                >
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                        <path d="M9 18l6-6-6-6" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                    <span>Menu</span>
                </button>

                <div class="adda-workspace-dock-right">
                    @unless ($hideRightRail)
                        <button
                            type="button"
                            class="adda-restore-pill adda-restore-pill--right"
                            data-toggle-right
                            data-restore-right
                            aria-label="Expand right sidebar"
                            aria-controls="adda-right-sidebar"
                            aria-expanded="false"
                            title="Expand right sidebar"
                            hidden
                        >
                            <span>Trends</span>
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                                <path d="M15 18l-6-6 6-6" stroke-linecap="round" stroke-linejoin="round" />
                            </svg>
                        </button>
                    @endunless

                    <button
                        type="button"
                        class="adda-icon-btn adda-header-theme-toggle"
                        data-theme-toggle
                        title="Toggle light or dark mode"
                        aria-label="Toggle light or dark mode"
                    >
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" aria-hidden="true">
                            <circle cx="12" cy="12" r="4"/>
                            <path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M4.93 19.07l1.41-1.41M17.66 6.34l1.41-1.41" stroke-linecap="round"/>
                        </svg>
                        <span data-theme-label>{{ ($activeTheme ?? 'dark') === 'light' ? 'Dark mode' : 'Light mode' }}</span>
                    </button>
                </div>
            </div>

            <div class="adda-center-inner">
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

                @if (session('success'))
                    <x-alert type="success">{{ session('success') }}</x-alert>
                @endif

                @if (session('error'))
                    <x-alert type="error">{{ session('error') }}</x-alert>
                @endif

                {{ $slot }}
            </div>

            <footer class="adda-footer">
                <div class="adda-footer-inner">
                    <span>{{ $siteName }}</span>
                    <span>{{ $siteTagline }}</span>
                </div>
            </footer>
        </main>

        {{-- Right Sticky Discovery Sidebar --}}
        @unless ($hideRightRail)
            {{-- Right Draggable Divider --}}
            <div
                class="adda-splitter"
                data-resizer="right"
                role="separator"
                aria-orientation="vertical"
                aria-label="Resize right discovery sidebar"
                aria-controls="adda-right-sidebar"
                aria-valuemin="0"
                aria-valuemax="440"
                aria-valuenow="300"
                tabindex="0"
                title="Drag to resize right sidebar, double-click to reset"
            ></div>

            <aside class="adda-sidebar-right" id="adda-right-sidebar" aria-label="Discovery and trends">
                <div class="adda-sidebar-right-inner">
                    <div class="adda-rail-top-row">
                        <form action="{{ route('search.index') }}" method="GET" class="adda-rail-search" role="search" style="flex: 1 1 auto; min-width: 0;">
                            <label class="skip-link" for="rail-search-input">Search OpenTalk</label>
                            <input
                                id="rail-search-input"
                                name="q"
                                type="search"
                                value="{{ request('q') }}"
                                placeholder="Search OpenTalk..."
                                class="adda-rail-search-input"
                            >
                        </form>
                        <button
                            type="button"
                            class="adda-icon-btn adda-rail-collapse-btn"
                            data-toggle-right
                            aria-label="Collapse right sidebar"
                            aria-controls="adda-right-sidebar"
                            aria-expanded="true"
                            title="Collapse right sidebar"
                        >
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path d="M9 18l6-6-6-6" stroke-linecap="round" stroke-linejoin="round" />
                            </svg>
                        </button>
                    </div>

                    <section class="adda-rail-box" aria-label="Trending hashtags" aria-labelledby="rail-trending-heading">
                        <div class="adda-feed-post-header">
                            <h2 id="rail-trending-heading" class="adda-rail-title">Trending Topics</h2>
                            <a href="{{ $exploreUrl }}" class="adda-link">See all →</a>
                        </div>
                        @if ($trendingHashtags->isEmpty())
                            <p class="adda-hint" style="margin: 0;">Trending topics appear as conversations grow.</p>
                        @else
                            <ul class="adda-rail-list">
                                @foreach ($trendingHashtags as $tag)
                                    <li>
                                        <a href="{{ Route::has('hashtags.show') ? route('hashtags.show', $tag->slug) : route('search.index', ['q' => $tag->name]) }}" class="adda-rail-item">
                                            <strong>#{{ $tag->name }}</strong>
                                            <span>{{ $tag->posts_count }} {{ \Illuminate\Support\Str::plural('post', $tag->posts_count) }}</span>
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </section>

                    <section class="adda-rail-box" aria-labelledby="rail-communities-heading">
                        <div class="adda-feed-post-header">
                            <h2 id="rail-communities-heading" class="adda-rail-title">Popular Communities</h2>
                            <a href="{{ $communitiesUrl }}" class="adda-link">See all →</a>
                        </div>
                        @if ($recommendedCommunities->isEmpty() && $recommendedGroups->isEmpty())
                            <p class="adda-hint" style="margin: 0;">Explore active communities and user groups.</p>
                        @else
                            <ul class="adda-rail-list">
                                @foreach ($recommendedCommunities as $community)
                                    <li>
                                        <a href="{{ Route::has('communities.show') ? route('communities.show', $community) : route('categories.show', $community->slug) }}" class="adda-rail-item">
                                            <strong>{{ $community->name }}</strong>
                                            <span>{{ $community->members_count }} {{ \Illuminate\Support\Str::plural('member', $community->members_count) }}</span>
                                        </a>
                                    </li>
                                @endforeach
                                @foreach ($recommendedGroups as $group)
                                    <li>
                                        <a href="{{ Route::has('groups.show') ? route('groups.show', $group) : route('home') }}" class="adda-rail-item">
                                            <strong>{{ $group->name }}</strong>
                                            <span>Group · {{ $group->members_count }} {{ \Illuminate\Support\Str::plural('member', $group->members_count) }}</span>
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </section>

                    <section class="adda-rail-box" aria-labelledby="rail-users-heading">
                        <h2 id="rail-users-heading" class="adda-rail-title">Suggested members</h2>
                        @if ($suggestedUsers->isEmpty())
                            <p class="adda-hint" style="margin: 0;">You are caught up with everyone here.</p>
                        @else
                            <ul class="adda-rail-list">
                                @foreach ($suggestedUsers as $suggestedUser)
                                    <li class="adda-rail-user-row">
                                        <a href="{{ route('profiles.show', $suggestedUser) }}" class="adda-rail-item" style="flex-direction: row; align-items: center; gap: 0.6rem;">
                                            <span class="adda-avatar-xs">
                                                @if ($suggestedUser->avatarUrl())
                                                    <img src="{{ $suggestedUser->avatarUrl() }}" alt="{{ $suggestedUser->name }}">
                                                @else
                                                    {{ strtoupper(substr($suggestedUser->name, 0, 1)) }}
                                                @endif
                                            </span>
                                            <span style="display: flex; flex-direction: column; min-width: 0;">
                                                <strong>{{ $suggestedUser->name }}</strong>
                                                <span>{{ '@'.$suggestedUser->username }}</span>
                                            </span>
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </section>

                    @if ($popularDiscussions->isNotEmpty() && ! request()->routeIs('search.*', 'profiles.*'))
                        <section class="adda-rail-box" aria-labelledby="rail-popular-heading">
                            <h2 id="rail-popular-heading" class="adda-rail-title">Popular discussions</h2>
                            <ul class="adda-rail-list">
                                @foreach ($popularDiscussions as $discussion)
                                    <li>
                                        <a href="{{ route('threads.show', $discussion) }}" class="adda-rail-item">
                                            <strong>{{ \Illuminate\Support\Str::limit($discussion->title, 55) }}</strong>
                                            <span>{{ $discussion->category?->name }} · {{ (int) ($discussion->openingPost?->comments_count ?? max(0, (int) $discussion->posts_count - 1)) }} {{ \Illuminate\Support\Str::plural('reply', (int) ($discussion->openingPost?->comments_count ?? max(0, (int) $discussion->posts_count - 1))) }}</span>
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        </section>
                    @endif
                </div>
            </aside>
        @endunless
    </div>

    {{-- Mobile Bottom Navigation --}}
    <nav class="adda-mobile-bottom-nav" aria-label="Mobile quick navigation">
        <a href="{{ route('home') }}" class="adda-mobile-nav-item {{ request()->routeIs('home') ? 'is-active' : '' }}" aria-label="Home">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 10.5L12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/></svg>
            <span>Home</span>
        </a>
        <a href="{{ $exploreUrl }}" class="adda-mobile-nav-item {{ request()->routeIs('explore.*', 'search.*') ? 'is-active' : '' }}" aria-label="Explore">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
            <span>Explore</span>
        </a>
        @auth
            <a href="{{ route('notifications.index') }}" class="adda-mobile-nav-item {{ request()->routeIs('notifications.*') ? 'is-active' : '' }}" aria-label="Notifications">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M18 8a6 6 0 1 0-12 0c0 7-3 8-3 8h18s-3-1-3-8"/></svg>
                <span>Alerts</span>
            </a>
            <a href="{{ $messagesUrl }}" class="adda-mobile-nav-item {{ request()->routeIs('messages.*') ? 'is-active' : '' }}" aria-label="Messages">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 5h16a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2z"/><path d="m22 7-10 6L2 7"/></svg>
                <span>Messages</span>
            </a>
            <a href="{{ route('profiles.show', auth()->user()) }}" class="adda-mobile-nav-item {{ request()->routeIs('profiles.*') ? 'is-active' : '' }}" aria-label="Profile">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 20c0-4.4 3.6-7 8-7s8 2.6 8 7"/></svg>
                <span>Profile</span>
            </a>
        @else
            <a href="{{ $communitiesUrl }}" class="adda-mobile-nav-item" aria-label="Communities">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="9" cy="8" r="3"/><path d="M3 20c0-3.3 2.7-6 6-6s6 2.7 6 6"/></svg>
                <span>Topics</span>
            </a>
            <a href="{{ route('login') }}" class="adda-mobile-nav-item" aria-label="Log in">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4M10 17l5-5-5-5M15 12H3"/></svg>
                <span>Log in</span>
            </a>
        @endauth
    </nav>

    <div class="adda-lightbox" id="adda-lightbox" hidden role="dialog" aria-modal="true" aria-label="Image viewer">
        <div class="adda-lightbox-inner">
            <button type="button" class="adda-lightbox-close" data-lightbox-close aria-label="Close image viewer">Close</button>
            <img src="" alt="" class="adda-lightbox-img" id="adda-lightbox-img">
        </div>
    </div>

    @livewireScripts
</body>
</html>
