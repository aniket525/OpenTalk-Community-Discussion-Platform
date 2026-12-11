@props([
    'comment',
    'post',
    'groupedReplies',
    'depth' => 0,
])

@php
    $author = $comment->author;
    $userVote = auth()->check() ? $comment->votes->first()?->vote_type : null;
    $childReplies = $groupedReplies->get($comment->id, collect());
    $directRepliesCount = $childReplies->count();
    $visualDepth = min((int) $depth, 4);
@endphp

<article
    class="adda-comment {{ $depth > 0 ? 'adda-comment--reply' : '' }}"
    id="comment-{{ $comment->id }}"
    data-comment-depth="{{ $depth }}"
    style="--comment-visual-depth: {{ $visualDepth }};"
>
    <header class="adda-comment-header">
        @if ($author)
            <a href="{{ route('profiles.show', $author) }}" class="adda-comment-avatar">
                @if ($author->avatarUrl())
                    <img src="{{ $author->avatarUrl() }}" alt="{{ $author->name }}">
                @else
                    {{ strtoupper(substr($author->name, 0, 1)) }}
                @endif
            </a>
        @else
            <span class="adda-comment-avatar" aria-hidden="true">?</span>
        @endif

        <div class="adda-comment-author-line">
            @if ($author)
                <a href="{{ route('profiles.show', $author) }}" class="adda-comment-author-name">{{ $author->name }}</a>
                <span class="adda-comment-sep" aria-hidden="true">·</span>
                <span class="adda-comment-handle">{{ '@'.$author->username }}</span>
            @else
                <span class="adda-comment-author-name">Unknown</span>
            @endif
            <span class="adda-comment-sep" aria-hidden="true">·</span>
            <time class="adda-comment-time" datetime="{{ $comment->created_at->toIso8601String() }}">
                {{ $comment->created_at->diffForHumans() }}
            </time>
            @if ($comment->edited_at)
                <span class="adda-comment-time">· edited</span>
            @endif
            @if ($comment->is_hidden)
                <span class="adda-badge adda-badge--danger">Hidden</span>
            @endif
        </div>
    </header>

    <div class="adda-comment-body">{{ $comment->body }}</div>

    <footer class="adda-comment-actions">
        @if (auth()->check() && auth()->user()->can('comment', $post) && ! $comment->is_hidden)
            <button
                type="button"
                class="adda-comment-action-btn"
                data-comment-reply-toggle="{{ $comment->id }}"
                data-reply-username="{{ $author?->username ?? '' }}"
                aria-expanded="false"
                aria-controls="comment-reply-panel-{{ $comment->id }}"
            >
                <span aria-hidden="true">&#8617;</span>
                <span>Reply</span>
                <span class="adda-reply-count" data-comment-reply-count="{{ $comment->id }}">{{ $directRepliesCount }}</span>
            </button>
        @else
            <span class="adda-comment-action-stat" aria-label="Direct replies count">
                <span aria-hidden="true">&#8617;</span>
                <span>Reply</span>
                <span class="adda-reply-count" data-comment-reply-count="{{ $comment->id }}">{{ $directRepliesCount }}</span>
            </span>
        @endif

        <button
            type="button"
            class="adda-comment-action-btn adda-comment-replies-toggle"
            data-comment-replies-toggle="{{ $comment->id }}"
            data-replies-count="{{ $directRepliesCount }}"
            aria-expanded="false"
            aria-controls="comment-replies-{{ $comment->id }}"
            @if ($directRepliesCount === 0) hidden @endif
        >
            Show replies ({{ $directRepliesCount }})
        </button>

        @auth

            @can('vote', $comment)
                <form
                    method="POST"
                    action="{{ route('comments.vote', $comment) }}"
                    class="adda-c-vote-group"
                    data-comment-vote-form
                    data-comment-id="{{ $comment->id }}"
                >
                    @csrf
                    <button
                        type="submit"
                        name="vote_type"
                        value="1"
                        class="adda-c-vote-btn {{ $userVote === 1 ? 'is-liked' : '' }}"
                        data-vote-btn="1"
                        aria-label="Like comment"
                        aria-pressed="{{ $userVote === 1 ? 'true' : 'false' }}"
                    >
                        <svg width="11" height="11" viewBox="0 0 12 12" fill="currentColor" aria-hidden="true">
                            <path d="M6 2L11 9H1L6 2Z" />
                        </svg>
                        <span data-likes-count>{{ (int) $comment->likes_count }}</span>
                    </button>

                    <button
                        type="submit"
                        name="vote_type"
                        value="-1"
                        class="adda-c-vote-btn {{ $userVote === -1 ? 'is-disliked' : '' }}"
                        data-vote-btn="-1"
                        aria-label="Dislike comment"
                        aria-pressed="{{ $userVote === -1 ? 'true' : 'false' }}"
                    >
                        <svg width="11" height="11" viewBox="0 0 12 12" fill="currentColor" aria-hidden="true">
                            <path d="M6 10L1 3H11L6 10Z" />
                        </svg>
                        <span data-dislikes-count>{{ (int) $comment->dislikes_count }}</span>
                    </button>
                </form>
            @else
                <span class="adda-c-vote-static" aria-label="Comment votes">
                    <span>▲ {{ (int) $comment->likes_count }}</span>
                    <span>▼ {{ (int) $comment->dislikes_count }}</span>
                </span>
            @endcan

            @can('update', $comment)
                <a href="{{ route('comments.edit', $comment) }}" class="adda-comment-action-link">Edit</a>
            @endcan

            @can('moderate', $comment)
                <form method="POST" action="{{ $comment->is_hidden ? route('moderation.comments.restore', $comment) : route('moderation.comments.hide', $comment) }}" class="adda-inline-action-form">
                    @csrf
                    <button type="submit" class="adda-comment-action-btn">
                        {{ $comment->is_hidden ? 'Restore' : 'Hide' }}
                    </button>
                </form>
            @endcan

            @can('report', $comment)
                <a href="{{ route('reports.create', ['type' => 'comment', 'id' => $comment->id]) }}" class="adda-comment-action-link">
                    Report
                </a>
            @endcan

            @can('delete', $comment)
                <form method="POST" action="{{ route('comments.destroy', $comment) }}" class="adda-inline-action-form" data-confirm="Delete this comment?">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="adda-comment-action-btn adda-comment-action-btn--danger">Delete</button>
                </form>
            @endcan
        @else
            <span class="adda-c-vote-static" aria-label="Comment votes">
                <span>▲ {{ (int) $comment->likes_count }}</span>
                <span>▼ {{ (int) $comment->dislikes_count }}</span>
            </span>
        @endauth
    </footer>

    @auth
        @can('comment', $post)
            @if (! $comment->is_hidden)
                <div class="adda-comment-reply-panel" id="comment-reply-panel-{{ $comment->id }}" hidden>
                    <p class="adda-comment-replying-to">
                        Replying to <strong>{{ '@'.($author?->username ?? 'user') }}</strong>
                    </p>
                    <form
                        method="POST"
                        action="{{ route('comments.store', $post) }}"
                        class="adda-comment-reply-form"
                        data-comment-ajax-form
                        data-target-container="comment-replies-{{ $comment->id }}"
                    >
                        @csrf
                        <input type="hidden" name="parent_id" value="{{ $comment->id }}">
                        <input type="hidden" name="depth" value="{{ $depth + 1 }}">
                        <label class="skip-link" for="reply-body-{{ $comment->id }}">Reply to {{ $author?->username ?? 'comment' }}</label>
                        <textarea
                            id="reply-body-{{ $comment->id }}"
                            name="body"
                            rows="2"
                            minlength="2"
                            maxlength="2000"
                            required
                            class="adda-textarea adda-comment-reply-input"
                            placeholder="Write your reply..."
                        ></textarea>
                        <p class="adda-field-error" data-comment-error hidden role="alert"></p>
                        <div class="adda-comment-reply-buttons">
                            <button type="submit" class="adda-btn adda-btn--primary adda-btn--sm" data-loading-text="Replying...">Reply</button>
                            <button type="button" class="adda-btn adda-btn--ghost adda-btn--sm" data-comment-reply-cancel="{{ $comment->id }}">Cancel</button>
                        </div>
                    </form>
                </div>
            @endif
        @endcan
    @endauth

    <div class="adda-comment-children" id="comment-replies-{{ $comment->id }}" hidden>
        @foreach ($childReplies as $childReply)
            <x-comment-node
                :comment="$childReply"
                :post="$post"
                :grouped-replies="$groupedReplies"
                :depth="$depth + 1"
            />
        @endforeach
    </div>
</article>
