<x-layouts.app :title="$query !== '' ? 'Search: '.$query : 'Search'">
    <p class="adda-kicker">{{ config('app.name', 'OpenTalk') }}</p>
    <h1 class="adda-headline">Search OpenTalk</h1>
    <p class="adda-subhead">Search across discussions, posts, people, hashtags, communities, and groups.</p>

    <form method="GET" action="{{ route('search.index') }}" class="adda-search-form" role="search" aria-label="Search OpenTalk">
        <input type="hidden" name="type" value="{{ $type }}">
        <div class="adda-search-controls">
            <div class="adda-field" style="flex: 2 1 260px;">
                <label class="adda-label" for="search-q">Keywords</label>
                <input
                    id="search-q"
                    name="q"
                    type="search"
                    class="adda-input"
                    value="{{ old('q', $query) }}"
                    placeholder="Search posts, @users, #hashtags, or discussions..."
                    maxlength="100"
                    aria-invalid="{{ $errors->has('q') ? 'true' : 'false' }}"
                >
                @error('q')
                    <p class="adda-field-error">{{ $message }}</p>
                @enderror
            </div>

            @if ($type === 'threads')
                <div class="adda-field" style="flex: 1 1 180px;">
                    <label class="adda-label" for="search-category">Category</label>
                    <select id="search-category" name="category" class="adda-select">
                        <option value="">All categories</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->slug }}" @selected($categorySlug === $category->slug)>
                                {{ $category->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
            @endif

            <div class="adda-search-submit">
                <button type="submit" class="adda-btn adda-btn--primary" data-loading-text="Searching...">Search</button>
            </div>
        </div>
    </form>

    <nav class="adda-profile-tabs" aria-label="Search result types">
        @foreach ([
            'threads' => 'Discussions',
            'posts' => 'Posts',
            'users' => 'People',
            'hashtags' => 'Hashtags',
            'communities' => 'Communities',
            'groups' => 'Groups',
        ] as $typeKey => $typeLabel)
            <a
                href="{{ route('search.index', array_filter(['q' => $query ?: null, 'type' => $typeKey, 'category' => $typeKey === 'threads' ? $categorySlug : null])) }}"
                class="adda-profile-tab {{ $type === $typeKey ? 'is-active' : '' }}"
            >
                {{ $typeLabel }}
            </a>
        @endforeach
    </nav>

    <section class="adda-section" aria-labelledby="search-results-heading">
        @if ($query === '')
            <h2 id="search-results-heading" class="adda-section-title">Results</h2>
            <x-empty-state
                title="Enter a search term"
                body="Type at least two characters to find matching discussions, posts, members, hashtags, communities, or groups."
            />
        @elseif ($results->isEmpty())
            <h2 id="search-results-heading" class="adda-section-title">Results (0)</h2>
            <x-empty-state
                title="{{ $type === 'threads' ? 'No matching discussions' : 'No matching results' }}"
                body="Try a broader keyword or switch tabs to search other sections."
            />
        @else
            <h2 id="search-results-heading" class="adda-section-title">
                Results ({{ $results->total() }})
            </h2>

            @if ($type === 'posts')
                <div class="adda-timeline">
                    @foreach ($results as $post)
                        <x-social-post-card
                            :post="$post"
                            :liked-ids="$likedIds"
                            :reposted-ids="$repostedIds"
                            :bookmarked-ids="$bookmarkedIds"
                        />
                    @endforeach
                </div>
            @elseif ($type === 'users')
                <ul class="thread-row-list">
                    @foreach ($results as $foundUser)
                        <li class="thread-row">
                            <div class="thread-row-main">
                                <div class="thread-row-title-line">
                                    <a href="{{ route('profiles.show', $foundUser) }}" class="thread-row-title">
                                        {!! $searchService->highlight($foundUser->name, $query, 120) !!}
                                    </a>
                                    <span class="adda-feed-handle">{{ '@'.$foundUser->username }}</span>
                                </div>
                                @if ($foundUser->bio)
                                    <p class="adda-search-excerpt">{{ \Illuminate\Support\Str::limit($foundUser->bio, 140) }}</p>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            @elseif ($type === 'hashtags')
                <ul class="thread-row-list">
                    @foreach ($results as $tag)
                        <li class="thread-row">
                            <div class="thread-row-main">
                                <a href="{{ route('hashtags.show', $tag->slug) }}" class="thread-row-title">#{{ $tag->name }}</a>
                            </div>
                            <div class="thread-row-stats">
                                <span>{{ $tag->posts_count }} {{ \Illuminate\Support\Str::plural('post', $tag->posts_count) }}</span>
                                <span>{{ $tag->followers_count }} {{ \Illuminate\Support\Str::plural('follower', $tag->followers_count) }}</span>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @elseif ($type === 'communities')
                <ul class="thread-row-list">
                    @foreach ($results as $community)
                        <li class="thread-row">
                            <div class="thread-row-main">
                                <a href="{{ Route::has('communities.show') ? route('communities.show', $community) : route('categories.show', $community->slug) }}" class="thread-row-title">
                                    {!! $searchService->highlight($community->name, $query, 120) !!}
                                </a>
                                @if ($community->description)
                                    <p class="adda-search-excerpt">{{ \Illuminate\Support\Str::limit($community->description, 160) }}</p>
                                @endif
                            </div>
                            <div class="thread-row-stats">
                                <span>{{ $community->members_count }} members</span>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @elseif ($type === 'groups')
                <ul class="thread-row-list">
                    @foreach ($results as $group)
                        <li class="thread-row">
                            <div class="thread-row-main">
                                <a href="{{ Route::has('groups.show') ? route('groups.show', $group) : route('home') }}" class="thread-row-title">
                                    {!! $searchService->highlight($group->name, $query, 120) !!}
                                </a>
                                @if ($group->description)
                                    <p class="adda-search-excerpt">{{ \Illuminate\Support\Str::limit($group->description, 160) }}</p>
                                @endif
                            </div>
                            <div class="thread-row-stats">
                                <span class="adda-badge">{{ $group->visibility->label() }}</span>
                                <span>{{ $group->members_count }} members</span>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @else
                <ul class="thread-row-list">
                    @foreach ($results as $thread)
                        @php
                            $replyCount = (int) ($thread->openingPost?->comments_count ?? max(0, (int) $thread->posts_count - 1));
                            $voteTotal = (int) ($thread->votes_total ?? $thread->openingPost?->score ?? 0);
                        @endphp
                        <li class="thread-row">
                            <div class="thread-row-main">
                                <div class="thread-row-title-line">
                                    <a href="{{ route('threads.show', $thread) }}" class="thread-row-title">
                                        {!! $searchService->highlight($thread->title, $query, 180) !!}
                                    </a>
                                    @if ($thread->is_pinned)
                                        <span class="adda-badge adda-badge--accent">Pinned</span>
                                    @endif
                                    @if ($thread->is_locked)
                                        <span class="adda-badge">Locked</span>
                                    @endif
                                </div>

                                @if ($thread->openingPost)
                                    <p class="adda-search-excerpt">
                                        {!! $searchService->highlight($thread->openingPost->body, $query, 180, true) !!}
                                    </p>
                                @endif

                                <div class="thread-row-meta">
                                    @if ($thread->category)
                                        <a href="{{ route('categories.show', $thread->category) }}" class="adda-link">
                                            {!! $searchService->highlight($thread->category->name, $query, 80) !!}
                                        </a>
                                        <span>·</span>
                                    @endif
                                    @if ($thread->author)
                                        <span>
                                            by <a href="{{ route('profiles.show', $thread->author) }}" class="adda-link">{{ $thread->author->name }}</a>
                                            ({{ '@'.$thread->author->username }})
                                        </span>
                                        <span>·</span>
                                    @endif
                                    <time datetime="{{ ($thread->last_posted_at ?? $thread->created_at)?->toIso8601String() }}">
                                        {{ ($thread->last_posted_at ?? $thread->created_at)?->diffForHumans() }}
                                    </time>
                                </div>
                            </div>

                            <div class="thread-row-stats">
                                <span>{{ $replyCount }} {{ \Illuminate\Support\Str::plural('reply', $replyCount) }}</span>
                                <span>{{ $voteTotal }} {{ \Illuminate\Support\Str::plural('vote', abs($voteTotal)) }}</span>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif

            {{ $results->links('components.pagination') }}
        @endif
    </section>
</x-layouts.app>
