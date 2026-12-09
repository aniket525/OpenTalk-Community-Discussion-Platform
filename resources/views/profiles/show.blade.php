<x-layouts.app :title="'@'.$profileUser->username">
    <div class="adda-page-head">
        <div>
            <p class="adda-kicker">{{ config('app.name', 'Adda') }} · Member Profile</p>
            <h1 class="adda-headline">{{ $profileUser->name }}</h1>
            <div class="adda-meta-row">
                <span>{{ '@'.$profileUser->username }}</span>
                @if ($profileUser->role)
                    <span class="adda-badge">{{ $profileUser->role->label() }}</span>
                @endif
                <span>·</span>
                <span>Joined {{ $profileUser->created_at->toFormattedDateString() }}</span>
            </div>
        </div>

        @auth
            @can('update', $profileUser)
                <a href="{{ route('profiles.edit', $profileUser) }}" class="adda-btn adda-btn--primary">
                    Edit profile
                </a>
            @endcan
        @endauth
    </div>

    @if ($profileUser->bio)
        <p class="adda-subhead">{{ $profileUser->bio }}</p>
    @else
        <p class="adda-subhead">No bio added yet.</p>
    @endif

    <div class="adda-stats-grid" aria-label="Profile activity summary">
        <div class="adda-stat">
            <span class="adda-stat-value">{{ $threadsCount }}</span>
            <span class="adda-stat-label">{{ \Illuminate\Support\Str::plural('Thread', $threadsCount) }}</span>
        </div>
        <div class="adda-stat">
            <span class="adda-stat-value">{{ $postsCount }}</span>
            <span class="adda-stat-label">{{ \Illuminate\Support\Str::plural('Post', $postsCount) }}</span>
        </div>
    </div>

    <section class="adda-section" aria-labelledby="profile-threads-heading">
        <h2 id="profile-threads-heading" class="adda-section-title">Recent threads</h2>

        @if ($recentThreads->isEmpty())
            <x-empty-state
                title="No threads yet"
                body="This member has not started any public discussions yet."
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

    <section class="adda-section" aria-labelledby="profile-replies-heading">
        <h2 id="profile-replies-heading" class="adda-section-title">Recent replies</h2>

        @if ($recentReplies->isEmpty())
            <x-empty-state
                title="No replies yet"
                body="Replies posted in public discussions will appear here."
            />
        @else
            <ul class="thread-row-list">
                @foreach ($recentReplies as $reply)
                    <li class="thread-row">
                        <div class="thread-row-main">
                            <div class="thread-row-title-line">
                                <a href="{{ route('threads.show', $reply->thread).'#post-'.$reply->id }}" class="thread-row-title">
                                    {{ $reply->thread->title }}
                                </a>
                            </div>
                            <p class="adda-search-excerpt">
                                {{ \Illuminate\Support\Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags($reply->body))), 160) }}
                            </p>
                            <div class="thread-row-meta">
                                @if ($reply->thread->category)
                                    <a href="{{ route('categories.show', $reply->thread->category) }}" class="adda-link">
                                        {{ $reply->thread->category->name }}
                                    </a>
                                    <span>·</span>
                                @endif
                                <time datetime="{{ $reply->created_at->toIso8601String() }}">
                                    {{ $reply->created_at->diffForHumans() }}
                                </time>
                            </div>
                        </div>

                        <div class="thread-row-stats">
                            <span>{{ $reply->score }} {{ \Illuminate\Support\Str::plural('vote', abs((int) $reply->score)) }}</span>
                        </div>
                    </li>
                @endforeach
            </ul>

            {{ $recentReplies->links('components.pagination') }}
        @endif
    </section>
</x-layouts.app>
