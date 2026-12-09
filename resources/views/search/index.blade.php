<x-layouts.app :title="$query !== '' ? 'Search: '.$query : 'Search'">
    <p class="adda-kicker">{{ config('app.name', 'Adda') }}</p>
    <h1 class="adda-headline">Search discussions</h1>
    <p class="adda-subhead">Search across thread titles, posts, and categories.</p>

    <form method="GET" action="{{ route('search.index') }}" class="adda-search-form" role="search" aria-label="Search discussions">
        <div class="adda-search-controls">
            <div class="adda-field" style="flex: 2 1 260px;">
                <label class="adda-label" for="search-q">Keywords</label>
                <input
                    id="search-q"
                    name="q"
                    type="search"
                    class="adda-input"
                    value="{{ old('q', $query) }}"
                    placeholder="Search titles, replies, or categories..."
                    maxlength="100"
                    aria-invalid="{{ $errors->has('q') ? 'true' : 'false' }}"
                >
                @error('q')
                    <p class="adda-field-error">{{ $message }}</p>
                @enderror
            </div>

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

            <div class="adda-search-submit">
                <button type="submit" class="adda-btn adda-btn--primary" data-loading-text="Searching...">Search</button>
            </div>
        </div>
    </form>

    <section class="adda-section" aria-labelledby="search-results-heading">
        @if ($query === '')
            <h2 id="search-results-heading" class="adda-section-title">Results</h2>
            <x-empty-state
                title="Enter a search term"
                body="Type at least two characters to find matching threads, replies, or categories."
            />
        @elseif ($results->isEmpty())
            <h2 id="search-results-heading" class="adda-section-title">Results (0)</h2>
            <x-empty-state
                title="No matching discussions"
                body="Try a broader keyword or clear the category filter."
            />
        @else
            <h2 id="search-results-heading" class="adda-section-title">
                Results ({{ $results->total() }})
            </h2>

            <ul class="thread-row-list">
                @foreach ($results as $thread)
                    @php
                        $replyCount = max(0, (int) $thread->posts_count - 1);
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

            {{ $results->links('components.pagination') }}
        @endif
    </section>
</x-layouts.app>
