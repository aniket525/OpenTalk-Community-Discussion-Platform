@props([
    'post',
    'likedIds' => [],
    'repostedIds' => [],
    'bookmarkedIds' => [],
])

@php
    $author = $post->author;
    $isLiked = in_array($post->id, $likedIds, true);
    $isReposted = in_array($post->id, $repostedIds, true);
    $isBookmarked = in_array($post->id, $bookmarkedIds, true);
    $postUrl = $post->thread ? route('threads.show', $post->thread) : route('social.posts.show', $post);
    $formattedHtml = app(\App\Services\HashtagService::class)->formatPostHtml($post->body);
@endphp

<article class="adda-feed-post" id="feed-post-{{ $post->id }}">
    <div class="adda-feed-post-avatar">
        <a href="{{ route('profiles.show', $author) }}" class="adda-avatar-sm">
            @if ($author->avatarUrl())
                <img src="{{ $author->avatarUrl() }}" alt="{{ $author->name }}">
            @else
                {{ strtoupper(substr($author->name, 0, 1)) }}
            @endif
        </a>
    </div>

    <div class="adda-feed-post-main">
        <header class="adda-feed-post-header">
            <div class="adda-feed-author-line">
                <a href="{{ route('profiles.show', $author) }}" class="adda-feed-author-name">{{ $author->name }}</a>
                <span class="adda-feed-handle">{{ '@'.$author->username }}</span>
                @if ($author->role && $author->role !== \App\Enums\UserRole::Member)
                    <span class="adda-badge">{{ $author->role->label() }}</span>
                @endif
                <span aria-hidden="true">·</span>
                <a href="{{ $postUrl }}" class="adda-feed-time">
                    <time datetime="{{ $post->created_at->toIso8601String() }}">
                        {{ $post->created_at->diffForHumans(short: true) }}
                    </time>
                </a>
            </div>

            @auth
                <details class="adda-post-more">
                    <summary class="adda-icon-btn" aria-label="More options for post">···</summary>
                    <div class="adda-post-more-menu">
                        @if ($post->thread_id === null)
                            @can('update', $post)
                                <a href="{{ route('social.posts.edit', $post) }}">Edit post</a>
                            @endcan
                            @can('delete', $post)
                                <form method="POST" action="{{ route('social.posts.destroy', $post) }}" data-confirm="Delete this post?">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit">Delete post</button>
                                </form>
                            @endcan
                        @endif
                        @can('report', $post)
                            <a href="{{ route('reports.create', ['type' => 'post', 'id' => $post->id]) }}">Report post</a>
                        @endcan
                    </div>
                </details>
            @endauth
        </header>

        @if ($post->community || $post->group || $post->thread?->category)
            <div>
                @if ($post->community)
                    <span class="adda-chip">{{ $post->community->name }}</span>
                @elseif ($post->group)
                    <span class="adda-chip">{{ $post->group->name }}</span>
                @elseif ($post->thread?->category)
                    <span class="adda-chip">{{ $post->thread->category->name }}</span>
                @endif
            </div>
        @endif

        @if ($post->thread && $post->is_opening)
            <div class="adda-feed-thread-title">
                <a href="{{ route('threads.show', $post->thread) }}">{{ $post->thread->title }}</a>
            </div>
        @endif

        <div class="adda-feed-post-body">
            {!! $formattedHtml !!}
        </div>

        <x-post-media-gallery :post="$post" />

        @if ($post->quotedPost)
            @if (app(\App\Services\SocialPostService::class)->canViewPost(auth()->user(), $post->quotedPost))
                <div class="adda-quoted-box">
                    <div class="adda-feed-author-line" style="font-size: 0.85rem; margin-bottom: 0.25rem;">
                        <strong>{{ $post->quotedPost->author->name }}</strong>
                        <span class="adda-feed-handle">{{ '@'.$post->quotedPost->author->username }}</span>
                    </div>
                    <a href="{{ $post->quotedPost->thread ? route('threads.show', $post->quotedPost->thread) : route('social.posts.show', $post->quotedPost) }}">
                        {{ \Illuminate\Support\Str::limit(strip_tags($post->quotedPost->body), 160) }}
                    </a>
                </div>
            @else
                <div class="adda-quoted-box">
                    <span class="adda-muted" style="font-size: 0.85rem;">Original post is unavailable.</span>
                </div>
            @endif
        @elseif ($post->quoted_post_id !== null)
            <div class="adda-quoted-box">
                <span class="adda-muted" style="font-size: 0.85rem;">Original post is unavailable.</span>
            </div>
        @endif

        <footer class="adda-action-bar">
            <a href="{{ $postUrl }}" class="adda-action-btn" aria-label="Comments and replies">
                Reply <span>{{ $post->comments_count }}</span>
            </a>

            @auth
                <form method="POST" action="{{ route('social.posts.repost', $post) }}">
                    @csrf
                    <button type="submit" class="adda-action-btn {{ $isReposted ? 'is-active' : '' }}" aria-pressed="{{ $isReposted ? 'true' : 'false' }}">
                        Repost <span>{{ $post->reposts_count }}</span>
                    </button>
                </form>

                <button
                    type="button"
                    class="adda-action-btn"
                    data-quote-post-id="{{ $post->id }}"
                    data-quote-author="{{ '@'.$author->username }}"
                >
                    Quote
                </button>

                <form method="POST" action="{{ route('social.posts.like', $post) }}">
                    @csrf
                    <button type="submit" class="adda-action-btn {{ $isLiked ? 'is-active' : '' }}" aria-pressed="{{ $isLiked ? 'true' : 'false' }}">
                        Like <span>{{ $post->likes_count }}</span>
                    </button>
                </form>

                <form method="POST" action="{{ route('social.posts.bookmark', $post) }}">
                    @csrf
                    <button type="submit" class="adda-action-btn {{ $isBookmarked ? 'is-active' : '' }}" aria-pressed="{{ $isBookmarked ? 'true' : 'false' }}">
                        {{ $isBookmarked ? 'Saved' : 'Bookmark' }}
                    </button>
                </form>
            @else
                <span class="adda-action-btn">Repost <span>{{ $post->reposts_count }}</span></span>
                <span class="adda-action-btn">Like <span>{{ $post->likes_count }}</span></span>
            @endauth

            <button type="button" class="adda-action-btn" data-copy-link="{{ $postUrl }}">
                Copy link
            </button>

            <a href="{{ $postUrl }}" class="adda-action-btn">
                View Discussion →
            </a>
        </footer>
    </div>
</article>
