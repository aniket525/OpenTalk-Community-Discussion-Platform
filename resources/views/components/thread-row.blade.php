@props(['thread', 'showCategory' => true])

@php
    $replyCount = (int) ($thread->openingPost?->comments_count ?? max(0, (int) $thread->posts_count - 1));
    $voteTotal = (int) ($thread->votes_total ?? $thread->openingPost?->score ?? 0);
@endphp

<li class="thread-row">
    <div class="thread-row-main">
        <div class="thread-row-title-line">
            <a href="{{ route('threads.show', $thread) }}" class="thread-row-title">
                {{ $thread->title }}
            </a>

            @if ($thread->is_pinned)
                <span class="adda-badge adda-badge--accent">Pinned</span>
            @endif

            @if ($thread->is_locked)
                <span class="adda-badge">Locked</span>
            @endif

            @if ($thread->is_hidden)
                <span class="adda-badge adda-badge--danger">Hidden</span>
            @endif
        </div>

        <div class="thread-row-meta">
            @if ($showCategory && $thread->category)
                <a href="{{ route('categories.show', $thread->category) }}" class="adda-link">{{ $thread->category->name }}</a>
                <span>·</span>
            @endif
            @if ($thread->author)
                <span>
                    by <a href="{{ route('profiles.show', $thread->author) }}" class="adda-link">{{ $thread->author->name }}</a>
                    ({{ '@'.$thread->author->username }})
                </span>
            @else
                <span>by Unknown</span>
            @endif
            <span>·</span>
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
