<x-layouts.app title="Explore">
    <p class="adda-kicker">{{ config('app.name', 'OpenTalk') }}</p>
    <h1 class="adda-headline">Explore</h1>
    <p class="adda-subhead">Discover trending hashtags, popular posts, people, communities, and groups.</p>

    <form action="{{ route('search.index') }}" method="GET" class="adda-search-form" role="search" style="margin-bottom: 1.5rem;">
        <div class="adda-search-controls">
            <div class="adda-field" style="flex: 2 1 260px;">
                <label class="skip-link" for="explore-q">Search OpenTalk</label>
                <input id="explore-q" name="q" type="search" class="adda-input" placeholder="Search users, posts, #hashtags, communities, or groups..." maxlength="100" required>
            </div>
            <div class="adda-search-submit">
                <button type="submit" class="adda-btn adda-btn--primary">Search</button>
            </div>
        </div>
    </form>

    <section class="adda-section" aria-labelledby="explore-trending-heading">
        <h2 id="explore-trending-heading" class="adda-section-title">Trending hashtags</h2>
        @if ($trendingHashtags->isEmpty())
            <x-empty-state title="No trending hashtags yet" body="Use #hashtags in your posts to start tracking topics." />
        @else
            <div class="adda-chip-list">
                @foreach ($trendingHashtags as $tag)
                    <a href="{{ route('hashtags.show', $tag->slug) }}" class="adda-chip adda-chip--accent">
                        #{{ $tag->name }} ({{ $tag->posts_count }})
                    </a>
                @endforeach
            </div>
        @endif
    </section>

    <section class="adda-section" aria-labelledby="explore-posts-heading">
        <h2 id="explore-posts-heading" class="adda-section-title">Popular posts</h2>
        @if ($popularPosts->isEmpty())
            <x-empty-state title="No popular posts yet" body="Social updates and discussions will surface here." />
        @else
            <div class="adda-timeline">
                @foreach ($popularPosts as $post)
                    <x-social-post-card
                        :post="$post"
                        :liked-ids="$likedIds"
                        :reposted-ids="$repostedIds"
                        :bookmarked-ids="$bookmarkedIds"
                    />
                @endforeach
            </div>
        @endif
    </section>

    <section class="adda-section" aria-labelledby="explore-users-heading">
        <h2 id="explore-users-heading" class="adda-section-title">Suggested members</h2>
        @if ($suggestedUsers->isEmpty())
            <x-empty-state title="No suggested users" body="Check back as more members join OpenTalk." />
        @else
            <ul class="thread-row-list">
                @foreach ($suggestedUsers as $suggestedUser)
                    <li class="thread-row">
                        <div class="thread-row-main" style="display: flex; align-items: flex-start; gap: 0.75rem;">
                            <a href="{{ route('profiles.show', $suggestedUser) }}" class="adda-avatar-sm" style="flex-shrink: 0;">
                                @if ($suggestedUser->avatarUrl())
                                    <img src="{{ $suggestedUser->avatarUrl() }}" alt="{{ $suggestedUser->name }}">
                                @else
                                    {{ strtoupper(substr($suggestedUser->name, 0, 1)) }}
                                @endif
                            </a>
                            <div style="min-width: 0;">
                                <a href="{{ route('profiles.show', $suggestedUser) }}" class="thread-row-title">{{ $suggestedUser->name }}</a>
                                <span class="adda-feed-handle">{{ '@'.$suggestedUser->username }}</span>
                                @if ($suggestedUser->bio)
                                    <p class="adda-search-excerpt">{{ \Illuminate\Support\Str::limit($suggestedUser->bio, 120) }}</p>
                                @endif
                            </div>
                        </div>
                        @auth
                            <form method="POST" action="{{ route('follows.toggle', $suggestedUser) }}">
                                @csrf
                                <button type="submit" class="adda-btn adda-btn--primary">Follow</button>
                            </form>
                        @endauth
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <section class="adda-section" aria-labelledby="explore-communities-heading">
        <h2 id="explore-communities-heading" class="adda-section-title">Recommended communities &amp; groups</h2>
        @if ($recommendedCommunities->isEmpty() && $recommendedGroups->isEmpty())
            <x-empty-state title="No communities or groups yet" body="Communities and user groups will appear here once active." />
        @else
            <ul class="thread-row-list">
                @foreach ($recommendedCommunities as $community)
                    <li class="thread-row">
                        <div class="thread-row-main">
                            <a href="{{ Route::has('communities.show') ? route('communities.show', $community) : route('categories.show', $community->slug) }}" class="thread-row-title">
                                {{ $community->name }}
                            </a>
                            <p class="adda-search-excerpt">{{ \Illuminate\Support\Str::limit((string) $community->description, 120) }}</p>
                        </div>
                        <span class="adda-badge">Community</span>
                    </li>
                @endforeach
                @foreach ($recommendedGroups as $group)
                    <li class="thread-row">
                        <div class="thread-row-main">
                            <a href="{{ Route::has('groups.show') ? route('groups.show', $group) : route('home') }}" class="thread-row-title">
                                {{ $group->name }}
                            </a>
                            <p class="adda-search-excerpt">{{ \Illuminate\Support\Str::limit((string) $group->description, 120) }}</p>
                        </div>
                        <span class="adda-badge">Group · {{ $group->members_count }} members</span>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</x-layouts.app>
