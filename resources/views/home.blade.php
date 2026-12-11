<x-layouts.app title="Discussions">
    <section class="adda-rail-box" aria-label="Welcome to {{ config('app.name', 'OpenTalk') }}">
        <div class="adda-feed-post-header">
            <div>
                <p class="adda-kicker">{{ config('app.name', 'OpenTalk') }}</p>
                <h1 class="adda-headline">Welcome to {{ config('app.name', 'OpenTalk') }}</h1>
                <p class="adda-search-excerpt">Share. Discuss. Connect.</p>
            </div>

            <x-adda-logo :size="48" />
        </div>

        <div class="adda-mod-actions">
            @auth
                @can('create', \App\Models\Thread::class)
                    <a href="{{ route('threads.create') }}" class="adda-btn adda-btn--primary">Start a Discussion →</a>
                @endcan
                @if (! auth()->user()->isSuspended() && $activeTab !== 'discussions')
                    <a href="#composer" class="adda-btn adda-btn--ghost">Create Post</a>
                @endif
            @else
                <a href="{{ route('threads.create') }}" class="adda-btn adda-btn--primary">Start a Discussion →</a>
                <a href="{{ route('explore.index') }}" class="adda-btn adda-btn--ghost">Explore</a>
            @endauth
        </div>
    </section>

    <section class="adda-section" aria-label="Feed filters and stream">
        <div class="adda-sort-bar">
            <nav class="adda-sort-links" aria-label="Feed navigation">
                <a href="{{ route('home', ['tab' => 'for_you']) }}" class="adda-sort-link" @if($activeTab === 'for_you') aria-current="true" @endif>For You</a>
                @auth
                    <a href="{{ route('home', ['tab' => 'following']) }}" class="adda-sort-link" @if($activeTab === 'following') aria-current="true" @endif>Following</a>
                @endauth
                <a href="{{ route('home', ['tab' => 'latest']) }}" class="adda-sort-link" @if($activeTab === 'latest') aria-current="true" @endif>Latest</a>
                <a href="{{ route('home', ['tab' => 'discussions']) }}" class="adda-sort-link" @if($activeTab === 'discussions') aria-current="true" @endif>Discussions</a>
            </nav>

            @if ($categories->isNotEmpty())
                <details class="adda-post-more">
                    <summary class="adda-sort-link">All Categories ▾</summary>
                    <div class="adda-post-more-menu">
                        @foreach ($categories as $category)
                            <a href="{{ route('categories.show', $category) }}">{{ $category->name }}</a>
                        @endforeach
                    </div>
                </details>
            @endif
        </div>

        @auth
            @if (auth()->user()->onboarding_completed_at === null)
                <x-alert type="info">
                    New to OpenTalk? <a href="{{ route('onboarding.profile') }}" class="adda-link">Complete your profile setup</a> to personalize your feed.
                </x-alert>
            @endif

            @if (! auth()->user()->isSuspended() && $activeTab !== 'discussions')
                <section class="adda-composer" id="composer" aria-label="Create a post">
                    @if ($errors->has('body') || $errors->has('media') || $errors->has('media.*') || $errors->has('images') || $errors->has('images.*'))
                        <x-alert type="error">{{ $errors->first() }}</x-alert>
                    @endif

                    <form method="POST" action="{{ route('social.posts.store') }}" enctype="multipart/form-data" class="adda-form">
                        @csrf
                        <input type="hidden" name="quoted_post_id" id="composer-quoted-post-id" value="{{ old('quoted_post_id') }}">

                        <div id="composer-quote-banner" class="adda-hint" hidden>
                            Quoting <strong id="composer-quote-label"></strong>
                        </div>

                        <div class="adda-field" style="margin-bottom: 0.75rem;">
                            <label for="composer-body" class="skip-link">What is on your mind?</label>
                            <textarea
                                id="composer-body"
                                name="body"
                                rows="3"
                                maxlength="500"
                                required
                                class="adda-textarea"
                                placeholder="Share an update, use #hashtags or @mentions..."
                            >{{ old('body') }}</textarea>
                        </div>

                        <x-media-upload-field input-id="home-composer-media" label="Photo or video" />

                        <div class="adda-composer-toolbar" style="margin-top: 0.5rem;">
                            <div class="adda-composer-options">

                                @if ($communities->isNotEmpty())
                                    <select name="community_id" class="adda-input" style="max-width: 170px; font-size: 0.85rem;" aria-label="Community">
                                        <option value="">All feed (Public)</option>
                                        @foreach ($communities as $community)
                                            <option value="{{ $community->id }}" {{ (string) old('community_id') === (string) $community->id ? 'selected' : '' }}>
                                                {{ $community->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                @endif

                                <select name="visibility" class="adda-input" style="max-width: 140px; font-size: 0.85rem;" aria-label="Visibility">
                                    <option value="public" {{ old('visibility', 'public') === 'public' ? 'selected' : '' }}>Everyone</option>
                                    <option value="followers" {{ old('visibility') === 'followers' ? 'selected' : '' }}>Followers</option>
                                </select>
                            </div>

                            <button type="submit" class="adda-btn adda-btn--primary" data-loading-text="Posting...">Post</button>
                        </div>
                    </form>
                </section>
            @endif
        @endauth

        @if ($activeTab !== 'discussions')
            <div class="adda-timeline" aria-label="Social timeline">
                @if ($feedPosts->isEmpty())
                    <x-empty-state
                        title="No posts in this feed yet"
                        body="{{ $activeTab === 'following' ? 'Follow members, hashtags, or communities to fill your Following timeline.' : 'Be the first to share a post with the community.' }}"
                    />
                @else
                    @foreach ($feedPosts as $feedPost)
                        <x-social-post-card
                            :post="$feedPost"
                            :liked-ids="$likedIds"
                            :reposted-ids="$repostedIds"
                            :bookmarked-ids="$bookmarkedIds"
                        />
                    @endforeach

                    {{ $feedPosts->links('components.pagination') }}
                @endif
            </div>
        @endif
    </section>

    @if ($featuredThreads->isNotEmpty())
        <section class="adda-section" aria-labelledby="featured-heading">
            <h2 id="featured-heading" class="adda-section-title">Pinned &amp; Popular</h2>
            <ul class="thread-row-list">
                @foreach ($featuredThreads as $thread)
                    <x-thread-row :thread="$thread" />
                @endforeach
            </ul>
        </section>
    @endif

    <section class="adda-section" aria-labelledby="recent-heading">
        <h2 id="recent-heading" class="adda-section-title">Recent Discussions</h2>

        @if ($recentThreads->isEmpty())
            <x-empty-state
                title="No discussions yet"
                body="Start the first thread in an active category to begin the conversation."
            />
        @else
            <ul class="thread-row-list">
                @foreach ($recentThreads as $thread)
                    <x-thread-row :thread="$thread" />
                @endforeach
            </ul>

            {{ $recentThreads->links('components.pagination') }}
        @endif
    </section>

    <section class="adda-section" aria-labelledby="categories-heading">
        <h2 id="categories-heading" class="adda-section-title">Categories</h2>

        @if ($categories->isEmpty())
            <x-empty-state
                title="No categories available"
                body="Active discussion categories will appear here once configured."
            />
        @else
            <ul class="category-circle-grid">
                @foreach ($categories as $category)
                    @php
                        $safeColor = preg_match('/^#[0-9a-fA-F]{6}$/', (string) $category->color) ? $category->color : '#0a99ff';
                        $initials = strtoupper(substr($category->name, 0, 2));
                        $latest = $category->latestVisibleThread;
                    @endphp
                    <li>
                        <a href="{{ route('categories.show', $category) }}" class="category-circle-link">
                            <span
                                class="category-circle-orb"
                                style="background: radial-gradient(circle at 30% 30%, {{ $safeColor }}55 0%, var(--bg-elevated) 72%, var(--bg-canvas) 100%);"
                                aria-hidden="true"
                            >
                                {{ $initials }}
                            </span>
                            <span>{{ $category->name }}</span>
                            <span class="category-circle-count">
                                {{ $category->threads_count }} {{ \Illuminate\Support\Str::plural('thread', $category->threads_count) }}
                            </span>
                            @if ($latest)
                                <span class="category-circle-count">
                                    {{ ($latest->last_posted_at ?? $latest->created_at)?->diffForHumans(short: true) }}
                                </span>
                            @endif
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</x-layouts.app>
