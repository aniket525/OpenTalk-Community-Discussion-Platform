<x-layouts.app title="Discussions">
    <div class="adda-page-head">
        <div>
            <p class="adda-kicker">{{ config('app.name', 'Adda') }}</p>
            <h1 class="adda-headline">Discussions</h1>
            <p class="adda-subhead">Community threads organized by category.</p>
        </div>

        @auth
            @can('create', \App\Models\Thread::class)
                <a href="{{ route('threads.create') }}" class="adda-btn adda-btn--primary">New thread</a>
            @endcan
        @endauth
    </div>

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
                                style="background: radial-gradient(circle at 30% 30%, {{ $safeColor }}4d 0%, #09131c 70%, #000000 100%);"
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
</x-layouts.app>
