<x-layouts.app :title="$thread->title">
    <nav class="adda-breadcrumb" aria-label="Breadcrumb">
        <a href="{{ route('home') }}">Discussions</a>
        <span aria-hidden="true">/</span>
        <a href="{{ route('categories.show', $thread->category) }}">{{ $thread->category->name }}</a>
        <span aria-hidden="true">/</span>
        <span>{{ \Illuminate\Support\Str::limit($thread->title, 48) }}</span>
    </nav>

    <div class="adda-page-head">
        <div>
            <div class="adda-meta-row" style="margin-bottom: 0.75rem;">
                @if ($thread->is_pinned)
                    <span class="adda-badge adda-badge--accent">Pinned</span>
                @endif
                @if ($thread->is_locked)
                    <span class="adda-badge">Locked</span>
                @endif
                @if ($thread->is_hidden)
                    <span class="adda-badge adda-badge--danger">Hidden</span>
                @endif
                @if ($hasResolvedReports)
                    <span class="adda-badge adda-badge--success">Resolved</span>
                @endif
            </div>

            <h1 class="adda-headline">{{ $thread->title }}</h1>

            <div class="adda-meta-row">
                @if ($thread->author)
                    <span>
                        Started by
                        <a href="{{ route('profiles.show', $thread->author) }}" class="adda-link">{{ $thread->author->name }}</a>
                        ({{ '@'.$thread->author->username }})
                    </span>
                @else
                    <span>Started by Unknown</span>
                @endif
                @if ($thread->author?->role)
                    <span class="adda-badge">{{ $thread->author->role->label() }}</span>
                @endif
                <span>·</span>
                <time datetime="{{ $thread->created_at->toIso8601String() }}">
                    {{ $thread->created_at->toDayDateTimeString() }}
                </time>
                <span>·</span>
                <span>{{ max(0, (int) $thread->posts_count - 1) }} {{ \Illuminate\Support\Str::plural('reply', max(0, (int) $thread->posts_count - 1)) }}</span>
            </div>
        </div>

        @auth
            <div class="adda-post-actions">
                @can('update', $thread)
                    <a href="{{ route('threads.edit', $thread) }}" class="adda-btn adda-btn--sm">Edit thread</a>
                @endcan
                @can('moderate', $thread)
                    <form method="POST" action="{{ route('moderation.threads.pin', $thread) }}">
                        @csrf
                        <button type="submit" class="adda-btn adda-btn--sm">{{ $thread->is_pinned ? 'Unpin' : 'Pin' }}</button>
                    </form>
                    <form method="POST" action="{{ route('moderation.threads.lock', $thread) }}">
                        @csrf
                        <button type="submit" class="adda-btn adda-btn--sm">{{ $thread->is_locked ? 'Unlock' : 'Lock' }}</button>
                    </form>
                    <form method="POST" action="{{ $thread->is_hidden ? route('moderation.threads.restore', $thread) : route('moderation.threads.hide', $thread) }}">
                        @csrf
                        <button type="submit" class="adda-btn adda-btn--sm">{{ $thread->is_hidden ? 'Restore' : 'Hide' }}</button>
                    </form>
                @endcan
                @can('report', $thread)
                    <a href="{{ route('reports.create', ['type' => 'thread', 'id' => $thread->id]) }}" class="adda-btn adda-btn--ghost adda-btn--sm">
                        Report
                    </a>
                @endcan
                @can('delete', $thread)
                    <form method="POST" action="{{ route('threads.destroy', $thread) }}" data-confirm="Delete this thread?">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="adda-btn adda-btn--sm adda-btn--danger" data-loading-text="Deleting...">
                            Delete thread
                        </button>
                    </form>
                @endcan
            </div>
        @endauth
    </div>

    @if ($thread->is_locked)
        <x-alert type="info">
            This thread is locked and no longer accepting new replies or comments.
        </x-alert>
    @endif

    @if ($thread->is_hidden)
        <x-alert type="error">
            This thread is hidden from public view and visible only to category moderators and administrators.
        </x-alert>
    @endif

    @if ($errors->any())
        <x-alert type="error">{{ $errors->first() }}</x-alert>
    @endif

    @if ($openingPost)
        <section class="adda-post-list" aria-label="Opening message">
            <article class="adda-post adda-post--opening" id="post-{{ $openingPost->id }}">
                <header class="adda-post-head">
                    <div class="adda-meta-row">
                        @if ($openingPost->author)
                            <a href="{{ route('profiles.show', $openingPost->author) }}" class="adda-avatar-xs">
                                @if ($openingPost->author->avatarUrl())
                                    <img src="{{ $openingPost->author->avatarUrl() }}" alt="{{ $openingPost->author->name }}">
                                @else
                                    {{ strtoupper(substr($openingPost->author->name, 0, 1)) }}
                                @endif
                            </a>
                            <a href="{{ route('profiles.show', $openingPost->author) }}" class="adda-link">
                                <strong>{{ $openingPost->author->name }}</strong>
                            </a>
                            <span>{{ '@'.$openingPost->author->username }}</span>
                        @else
                            <strong>Unknown</strong>
                        @endif
                        @if ($openingPost->author?->role)
                            <span class="adda-badge">{{ $openingPost->author->role->label() }}</span>
                        @endif
                        <span>·</span>
                        <time datetime="{{ $openingPost->created_at->toIso8601String() }}">
                            {{ $openingPost->created_at->diffForHumans() }}
                        </time>
                        @if ($openingPost->edited_at)
                            <span>(edited {{ $openingPost->edited_at->diffForHumans() }})</span>
                        @endif
                    </div>

                    <div class="adda-post-actions">
                        <livewire:post-vote
                            :post="$openingPost"
                            :initial-user-vote="$openingPost->votes->first()?->value"
                            :key="'vote-'.$openingPost->id"
                        />

                        @auth
                            @can('report', $openingPost)
                                <a href="{{ route('reports.create', ['type' => 'post', 'id' => $openingPost->id]) }}" class="adda-btn adda-btn--ghost adda-btn--sm">
                                    Report
                                </a>
                            @endcan
                        @endauth
                    </div>
                </header>

                <x-markdown :content="$openingPost->body" />

                <x-post-media-gallery :post="$openingPost" />

                <div class="adda-comments" aria-label="Comments on opening post">
                    @foreach ($openingPost->comments as $comment)
                        <div class="adda-comment" id="comment-{{ $comment->id }}">
                            <div>{{ $comment->body }}</div>
                            <div class="adda-comment-meta">
                                <span>
                                    {{ $comment->author?->name ?? 'Unknown' }} ({{ '@'.($comment->author?->username ?? 'user') }})
                                    ·
                                    <time datetime="{{ $comment->created_at->toIso8601String() }}">{{ $comment->created_at->diffForHumans() }}</time>
                                    @if ($comment->edited_at)
                                        · edited
                                    @endif
                                </span>

                                @auth
                                    <div class="adda-post-actions">
                                        @can('update', $comment)
                                            <a href="{{ route('comments.edit', $comment) }}" class="adda-link">Edit</a>
                                        @endcan
                                        @can('moderate', $comment)
                                            <form method="POST" action="{{ $comment->is_hidden ? route('moderation.comments.restore', $comment) : route('moderation.comments.hide', $comment) }}">
                                                @csrf
                                                <button type="submit" class="adda-btn adda-btn--ghost adda-btn--sm">
                                                    {{ $comment->is_hidden ? 'Restore' : 'Hide' }}
                                                </button>
                                            </form>
                                        @endcan
                                        @can('report', $comment)
                                            <a href="{{ route('reports.create', ['type' => 'comment', 'id' => $comment->id]) }}" class="adda-link">
                                                Report
                                            </a>
                                        @endcan
                                        @can('delete', $comment)
                                            <form method="POST" action="{{ route('comments.destroy', $comment) }}">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="adda-btn adda-btn--ghost adda-btn--sm">Delete</button>
                                            </form>
                                        @endcan
                                    </div>
                                @endauth
                            </div>
                        </div>
                    @endforeach

                    @auth
                        @can('comment', $openingPost)
                            <form method="POST" action="{{ route('comments.store', $openingPost) }}" class="adda-inline-form">
                                @csrf
                                <label class="skip-link" for="comment-body-{{ $openingPost->id }}">Add a comment</label>
                                <input
                                    id="comment-body-{{ $openingPost->id }}"
                                    name="body"
                                    type="text"
                                    class="adda-input"
                                    placeholder="Add a brief comment..."
                                    required
                                    maxlength="2000"
                                >
                                <button type="submit" class="adda-btn adda-btn--sm" data-loading-text="Posting...">Comment</button>
                            </form>
                        @endcan
                    @endauth
                </div>
            </article>
        </section>
    @endif

    <section class="adda-section" aria-labelledby="replies-heading">
        <h2 id="replies-heading" class="adda-section-title">
            Replies ({{ $replies->total() }})
        </h2>

        @if ($replies->isEmpty())
            <x-empty-state
                title="No replies yet"
                body="Share the first reply to continue this discussion."
            />
        @else
            <div class="adda-post-list">
                @foreach ($replies as $post)
                    <article class="adda-post" id="post-{{ $post->id }}">
                        <header class="adda-post-head">
                            <div class="adda-meta-row">
                                @if ($post->author)
                                    <a href="{{ route('profiles.show', $post->author) }}" class="adda-avatar-xs">
                                        @if ($post->author->avatarUrl())
                                            <img src="{{ $post->author->avatarUrl() }}" alt="{{ $post->author->name }}">
                                        @else
                                            {{ strtoupper(substr($post->author->name, 0, 1)) }}
                                        @endif
                                    </a>
                                    <a href="{{ route('profiles.show', $post->author) }}" class="adda-link">
                                        <strong>{{ $post->author->name }}</strong>
                                    </a>
                                    <span>{{ '@'.$post->author->username }}</span>
                                @else
                                    <strong>Unknown</strong>
                                @endif
                                @if ($post->author?->role)
                                    <span class="adda-badge">{{ $post->author->role->label() }}</span>
                                @endif
                                <span>·</span>
                                <time datetime="{{ $post->created_at->toIso8601String() }}">
                                    {{ $post->created_at->diffForHumans() }}
                                </time>
                                @if ($post->edited_at)
                                    <span>(edited {{ $post->edited_at->diffForHumans() }})</span>
                                @endif
                                @if ($post->is_hidden)
                                    <span class="adda-badge adda-badge--danger">Hidden</span>
                                @endif
                            </div>

                            <div class="adda-post-actions">
                                <livewire:post-vote
                                    :post="$post"
                                    :initial-user-vote="$post->votes->first()?->value"
                                    :key="'vote-'.$post->id"
                                />

                                @auth
                                    @can('update', $post)
                                        <a href="{{ route('posts.edit', $post) }}" class="adda-btn adda-btn--sm">Edit</a>
                                    @endcan
                                    @can('moderate', $post)
                                        <form method="POST" action="{{ $post->is_hidden ? route('moderation.posts.restore', $post) : route('moderation.posts.hide', $post) }}">
                                            @csrf
                                            <button type="submit" class="adda-btn adda-btn--sm">
                                                {{ $post->is_hidden ? 'Restore' : 'Hide' }}
                                            </button>
                                        </form>
                                    @endcan
                                    @can('report', $post)
                                        <a href="{{ route('reports.create', ['type' => 'post', 'id' => $post->id]) }}" class="adda-btn adda-btn--ghost adda-btn--sm">
                                            Report
                                        </a>
                                    @endcan
                                    @can('delete', $post)
                                        <form method="POST" action="{{ route('posts.destroy', $post) }}" data-confirm="Delete this reply?">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="adda-btn adda-btn--sm adda-btn--danger" data-loading-text="Deleting...">
                                                Delete
                                            </button>
                                        </form>
                                    @endcan
                                @endauth
                            </div>
                        </header>

                        <x-markdown :content="$post->body" />

                        <x-post-media-gallery :post="$post" />

                        <div class="adda-comments" aria-label="Comments on reply">
                            @foreach ($post->comments as $comment)
                                <div class="adda-comment" id="comment-{{ $comment->id }}">
                                    <div>{{ $comment->body }}</div>
                                    <div class="adda-comment-meta">
                                        <span>
                                            {{ $comment->author?->name ?? 'Unknown' }} ({{ '@'.($comment->author?->username ?? 'user') }})
                                            ·
                                            <time datetime="{{ $comment->created_at->toIso8601String() }}">{{ $comment->created_at->diffForHumans() }}</time>
                                            @if ($comment->edited_at)
                                                · edited
                                            @endif
                                        </span>

                                        @auth
                                            <div class="adda-post-actions">
                                                @can('update', $comment)
                                                    <a href="{{ route('comments.edit', $comment) }}" class="adda-link">Edit</a>
                                                @endcan
                                                @can('moderate', $comment)
                                                    <form method="POST" action="{{ $comment->is_hidden ? route('moderation.comments.restore', $comment) : route('moderation.comments.hide', $comment) }}">
                                                        @csrf
                                                        <button type="submit" class="adda-btn adda-btn--ghost adda-btn--sm">
                                                            {{ $comment->is_hidden ? 'Restore' : 'Hide' }}
                                                        </button>
                                                    </form>
                                                @endcan
                                                @can('report', $comment)
                                                    <a href="{{ route('reports.create', ['type' => 'comment', 'id' => $comment->id]) }}" class="adda-link">
                                                        Report
                                                    </a>
                                                @endcan
                                                @can('delete', $comment)
                                                    <form method="POST" action="{{ route('comments.destroy', $comment) }}">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="adda-btn adda-btn--ghost adda-btn--sm">Delete</button>
                                                    </form>
                                                @endcan
                                            </div>
                                        @endauth
                                    </div>
                                </div>
                            @endforeach

                            @auth
                                @can('comment', $post)
                                    <form method="POST" action="{{ route('comments.store', $post) }}" class="adda-inline-form">
                                        @csrf
                                        <label class="skip-link" for="comment-body-{{ $post->id }}">Add a comment</label>
                                        <input
                                            id="comment-body-{{ $post->id }}"
                                            name="body"
                                            type="text"
                                            class="adda-input"
                                            placeholder="Add a brief comment..."
                                            required
                                            maxlength="2000"
                                        >
                                        <button type="submit" class="adda-btn adda-btn--sm" data-loading-text="Posting...">Comment</button>
                                    </form>
                                @endcan
                            @endauth
                        </div>
                    </article>
                @endforeach
            </div>

            {{ $replies->links('components.pagination') }}
        @endif
    </section>

    <section class="adda-section" aria-labelledby="reply-form-heading">
        <h2 id="reply-form-heading" class="adda-section-title">Reply to thread</h2>

        @auth
            @if (auth()->user()->isSuspended())
                <x-alert type="error">Suspended accounts cannot post new replies.</x-alert>
            @elseif ($thread->is_locked)
                <p class="adda-hint">Replies are disabled because this thread is locked.</p>
            @else
                <form method="POST" action="{{ route('posts.store', $thread) }}" enctype="multipart/form-data" class="adda-form adda-form-shell">
                    @csrf

                    <div class="adda-field">
                        <label class="adda-label" for="reply-body">Your reply</label>
                        <textarea
                            id="reply-body"
                            name="body"
                            rows="5"
                            class="adda-textarea"
                            required
                            aria-invalid="{{ $errors->has('body') ? 'true' : 'false' }}"
                        >{{ old('body') }}</textarea>
                        <p class="adda-hint">Supports basic Markdown. Raw HTML is stripped.</p>
                        @error('body')
                            <p class="adda-field-error">{{ $message }}</p>
                        @enderror
                    </div>

                    <x-media-upload-field input-id="thread-reply-media" label="Attach photos or video" />

                    <div class="adda-form-footer">
                        <button type="submit" class="adda-btn adda-btn--primary" data-loading-text="Posting...">Post reply</button>
                    </div>
                </form>
            @endif
        @else
            <p class="adda-hint">
                <a href="{{ route('login') }}" class="adda-link">Log in</a> to reply or comment on this thread.
            </p>
        @endauth
    </section>
</x-layouts.app>
