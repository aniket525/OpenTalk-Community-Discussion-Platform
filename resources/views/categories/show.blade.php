<x-layouts.app :title="$category->name">
    <nav class="adda-breadcrumb" aria-label="Breadcrumb">
        <a href="{{ route('home') }}">Discussions</a>
        <span aria-hidden="true">/</span>
        <span>{{ $category->name }}</span>
    </nav>

    <div class="adda-page-head">
        <div>
            <p class="adda-kicker">{{ config('app.name', 'OpenTalk') }} · Category</p>
            <h1 class="adda-headline">{{ $category->name }}</h1>
            @if ($category->description)
                <p class="adda-subhead">{{ $category->description }}</p>
            @endif
        </div>

        @auth
            @can('create', [\App\Models\Thread::class, $category])
                <a href="{{ route('threads.create', ['category' => $category->slug]) }}" class="adda-btn adda-btn--primary">
                    New thread
                </a>
            @endcan
        @endauth
    </div>

    <div class="adda-meta-row" style="margin-bottom: 1.5rem;">
        <span>{{ $threads->total() }} {{ \Illuminate\Support\Str::plural('thread', $threads->total()) }}</span>
        @if ($category->moderators->isNotEmpty())
            <span>·</span>
            <span>
                Moderators:
                {{ $category->moderators->map(fn ($mod) => '@'.$mod->username)->implode(', ') }}
            </span>
        @endif
    </div>

    <section class="adda-section" aria-labelledby="category-threads-heading">
        <div class="adda-sort-bar">
            <h2 id="category-threads-heading" class="adda-section-title" style="margin-bottom: 0;">Threads</h2>

            <div class="adda-sort-links" aria-label="Sort threads">
                @foreach (['latest' => 'Latest activity', 'popular' => 'Popular', 'newest' => 'Newest', 'replies' => 'Most replies'] as $key => $label)
                    <a
                        href="{{ route('categories.show', ['category' => $category, 'sort' => $key]) }}"
                        class="adda-sort-link"
                        aria-current="{{ $sort === $key ? 'true' : 'false' }}"
                    >
                        {{ $label }}
                    </a>
                @endforeach
            </div>
        </div>

        @if ($threads->isEmpty())
            <x-empty-state
                title="No threads in {{ $category->name }} yet"
                body="Be the first member to open a discussion in this category."
            />
        @else
            <ul class="thread-row-list">
                @foreach ($threads as $thread)
                    <x-thread-row :thread="$thread" :show-category="false" />
                @endforeach
            </ul>

            {{ $threads->links('components.pagination') }}
        @endif
    </section>
</x-layouts.app>
