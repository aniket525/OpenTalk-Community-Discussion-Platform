<x-layouts.app :title="'@'.$profileUser->username">
    <div class="adda-profile-cover">
        @if ($profileUser->coverUrl())
            <img src="{{ $profileUser->coverUrl() }}" alt="{{ $profileUser->name }} cover image">
        @endif
    </div>

    <div class="adda-profile-identity">
        <div class="adda-avatar-lg" aria-hidden="{{ $profileUser->avatarUrl() ? 'false' : 'true' }}">
            @if ($profileUser->avatarUrl())
                <img src="{{ $profileUser->avatarUrl() }}" alt="{{ $profileUser->name }} avatar">
            @else
                {{ strtoupper(substr($profileUser->name, 0, 1)) }}
            @endif
        </div>

        <div class="adda-action-row" style="display: flex; gap: 0.5rem; flex-wrap: wrap;">
            @auth
                @can('update', $profileUser)
                    <a href="{{ route('profiles.edit', $profileUser) }}" class="adda-btn adda-btn--primary">
                        Edit profile
                    </a>
                    @if ($profileUser->privacySettings?->is_private || $profileUser->privacySettings?->require_follow_approval)
                        <a href="{{ route('follows.requests') }}" class="adda-btn">Follow requests</a>
                    @endif
                @elseif (Route::has('follows.toggle'))
                    <form method="POST" action="{{ route('follows.toggle', $profileUser) }}">
                        @csrf
                        <button type="submit" class="adda-btn {{ $isFollowing ? '' : 'adda-btn--primary' }}">
                            @if ($isFollowing)
                                Following
                            @elseif ($hasPendingFollow)
                                Requested
                            @else
                                Follow
                            @endif
                        </button>
                    </form>
                    @can('report', $profileUser)
                        <a href="{{ route('reports.create', ['type' => 'user', 'id' => $profileUser->id]) }}" class="adda-btn">Report</a>
                    @endcan
                @endcan
            @endauth
        </div>
    </div>

    <div>
        <h1 class="adda-headline" style="margin-bottom: 0.2rem;">{{ $profileUser->name }}</h1>
        <div class="adda-meta-row" style="margin-bottom: 0.75rem;">
            <span>{{ '@'.$profileUser->username }}</span>
            @if ($profileUser->role && $profileUser->role !== \App\Enums\UserRole::Member)
                <span class="adda-badge">{{ $profileUser->role->label() }}</span>
            @endif
            @if ($profileUser->privacySettings?->is_private)
                <span class="adda-badge">Private account</span>
            @endif
        </div>

        @if ($profileUser->bio)
            <p class="adda-subhead" style="margin-bottom: 0.75rem;">{{ $profileUser->bio }}</p>
        @endif

        @if ($profileUser->profileRoles->isNotEmpty())
            <div class="adda-chip-list" aria-label="Professional identities">
                @foreach ($profileUser->profileRoles as $pRole)
                    <span class="adda-chip adda-chip--accent">{{ $pRole->role_key->label() }}</span>
                @endforeach
            </div>
        @endif

        @if ($canViewProfile)
            <div class="adda-meta-row" style="margin: 0.75rem 0; flex-wrap: wrap; gap: 0.5rem 1rem;">
                @if ($profileUser->profile?->profession)
                    <span>{{ $profileUser->profile->profession }}</span>
                @endif
                @if ($profileUser->profile?->education)
                    <span>{{ $profileUser->profile->education }}</span>
                @endif
                @if ($profileUser->profile?->location)
                    <span>{{ $profileUser->profile->location }}</span>
                @endif
                @if ($profileUser->profile?->website)
                    <a href="{{ $profileUser->profile->website }}" class="adda-link" rel="noopener noreferrer nofollow" target="_blank">
                        {{ parse_url($profileUser->profile->website, PHP_URL_HOST) ?: $profileUser->profile->website }}
                    </a>
                @endif
                <span>Joined {{ $profileUser->created_at->toFormattedDateString() }}</span>
            </div>

            @if ($profileUser->skills->isNotEmpty() || $profileUser->interests->isNotEmpty())
                <div class="adda-chip-list" aria-label="Skills and interests">
                    @foreach ($profileUser->skills as $skill)
                        <span class="adda-chip">{{ $skill->name }}</span>
                    @endforeach
                    @foreach ($profileUser->interests as $interest)
                        <span class="adda-chip">#{{ $interest->name }}</span>
                    @endforeach
                </div>
            @endif
        @else
            <x-alert type="info">
                This profile is restricted by the member's privacy settings.
                @if ($hasPendingFollow)
                    Your follow request is pending approval.
                @endif
            </x-alert>
        @endif

        <div class="adda-stats-grid" aria-label="Profile network and activity summary">
            <a href="{{ route('follows.followers', $profileUser) }}" class="adda-stat">
                <span class="adda-stat-value">{{ $followersCount }}</span>
                <span class="adda-stat-label">{{ \Illuminate\Support\Str::plural('Follower', $followersCount) }}</span>
            </a>
            <a href="{{ route('follows.following', $profileUser) }}" class="adda-stat">
                <span class="adda-stat-value">{{ $followingCount }}</span>
                <span class="adda-stat-label">Following</span>
            </a>
            <div class="adda-stat">
                <span class="adda-stat-value">{{ $threadsCount }}</span>
                <span class="adda-stat-label">{{ \Illuminate\Support\Str::plural('Thread', $threadsCount) }}</span>
            </div>
            <div class="adda-stat">
                <span class="adda-stat-value">{{ $postsCount }}</span>
                <span class="adda-stat-label">{{ \Illuminate\Support\Str::plural('Post', $postsCount) }}</span>
            </div>
        </div>
    </div>

    @if ($canViewProfile)
        <nav class="adda-profile-tabs" aria-label="Profile sections">
            @foreach ([
                'posts' => 'Posts',
                'replies' => 'Replies',
                'media' => 'Media',
                'likes' => 'Likes',
                'communities' => 'Communities & Groups',
            ] as $tabKey => $tabLabel)
                <a
                    href="{{ route('profiles.show', ['user' => $profileUser, 'tab' => $tabKey]) }}"
                    class="adda-profile-tab {{ $activeTab === $tabKey ? 'is-active' : '' }}"
                >
                    {{ $tabLabel }}
                </a>
            @endforeach
        </nav>

        @if ($activeTab === 'posts')
            @if (! $canViewActivity)
                <x-empty-state title="Activity hidden" body="Only approved followers can view this member's posts." />
            @else
                <section class="adda-section" aria-labelledby="profile-posts-heading">
                    <h2 id="profile-posts-heading" class="adda-section-title">Posts & discussions</h2>

                    @if ($recentThreads->isEmpty() && $socialPosts->isEmpty())
                        <x-empty-state title="No posts yet" body="This member has not shared any public posts or discussions yet." />
                    @else
                        @if ($recentThreads->isNotEmpty())
                            <ul class="thread-row-list">
                                @foreach ($recentThreads as $thread)
                                    <x-thread-row :thread="$thread" />
                                @endforeach
                            </ul>
                            {{ $recentThreads->links('components.pagination') }}
                        @endif

                        @if ($socialPosts->isNotEmpty())
                            <ul class="thread-row-list">
                                @foreach ($socialPosts as $post)
                                    @if (! $post->is_opening)
                                        <li class="thread-row">
                                            <div class="thread-row-main">
                                                <p class="adda-search-excerpt" style="margin: 0 0 0.35rem 0; color: var(--text-primary);">
                                                    {{ \Illuminate\Support\Str::limit($post->body, 280) }}
                                                </p>
                                                <div class="thread-row-meta">
                                                    <time datetime="{{ $post->created_at->toIso8601String() }}">{{ $post->created_at->diffForHumans() }}</time>
                                                    @if ($post->hashtags->isNotEmpty())
                                                        <span>·</span>
                                                        @foreach ($post->hashtags as $tag)
                                                            <span class="adda-chip adda-chip--accent">#{{ $tag->name }}</span>
                                                        @endforeach
                                                    @endif
                                                </div>
                                            </div>
                                        </li>
                                    @endif
                                @endforeach
                            </ul>
                        @endif
                    @endif
                </section>

                @if ($recentReplies->isNotEmpty())
                    <section class="adda-section" aria-labelledby="profile-replies-heading">
                        <h2 id="profile-replies-heading" class="adda-section-title">Recent replies</h2>
                        <ul class="thread-row-list">
                            @foreach ($recentReplies as $reply)
                                <li class="thread-row">
                                    <div class="thread-row-main">
                                        @if ($reply->thread)
                                            <div class="thread-row-title-line">
                                                <a href="{{ route('threads.show', $reply->thread).'#post-'.$reply->id }}" class="thread-row-title">
                                                    {{ $reply->thread->title }}
                                                </a>
                                            </div>
                                        @endif
                                        <p class="adda-search-excerpt">
                                            {{ \Illuminate\Support\Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags($reply->body))), 160) }}
                                        </p>
                                        <div class="thread-row-meta">
                                            @if ($reply->thread?->category)
                                                <a href="{{ route('categories.show', $reply->thread->category) }}" class="adda-link">
                                                    {{ $reply->thread->category->name }}
                                                </a>
                                                <span>·</span>
                                            @endif
                                            <time datetime="{{ $reply->created_at->toIso8601String() }}">{{ $reply->created_at->diffForHumans() }}</time>
                                        </div>
                                    </div>
                                    <div class="thread-row-stats">
                                        <span>{{ $reply->score }} {{ \Illuminate\Support\Str::plural('vote', abs((int) $reply->score)) }}</span>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                        {{ $recentReplies->links('components.pagination') }}
                    </section>
                @endif
            @endif
        @elseif ($activeTab === 'replies')
            @if (! $canViewActivity)
                <x-empty-state title="Replies hidden" body="Only approved followers can view this member's replies." />
            @elseif ($recentReplies->isEmpty())
                <x-empty-state title="No replies yet" body="Replies posted in public discussions will appear here." />
            @else
                <ul class="thread-row-list">
                    @foreach ($recentReplies as $reply)
                        <li class="thread-row">
                            <div class="thread-row-main">
                                @if ($reply->thread)
                                    <div class="thread-row-title-line">
                                        <a href="{{ route('threads.show', $reply->thread).'#post-'.$reply->id }}" class="thread-row-title">
                                            {{ $reply->thread->title }}
                                        </a>
                                    </div>
                                @endif
                                <p class="adda-search-excerpt">{{ \Illuminate\Support\Str::limit(strip_tags($reply->body), 180) }}</p>
                                <div class="thread-row-meta">
                                    <time datetime="{{ $reply->created_at->toIso8601String() }}">{{ $reply->created_at->diffForHumans() }}</time>
                                </div>
                            </div>
                        </li>
                    @endforeach
                </ul>
                {{ $recentReplies->links('components.pagination') }}
            @endif
        @elseif ($activeTab === 'media')
            @if (! $canViewActivity)
                <x-empty-state title="Media hidden" body="Only approved followers can view this member's media." />
            @elseif ($mediaPosts->isEmpty())
                <x-empty-state title="No media yet" body="Posts with images will appear here." />
            @else
                <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(180px, 1fr)); gap: 0.75rem;">
                    @foreach ($mediaPosts as $post)
                        @foreach ($post->media as $mediaItem)
                            <div style="border: 1px solid var(--border-hairline); overflow: hidden; aspect-ratio: 1 / 1; background: var(--bg-surface);">
                                @if ($mediaItem->isVideo())
                                    <video src="{{ $mediaItem->url() }}" controls playsinline preload="metadata" style="width: 100%; height: 100%; object-fit: cover;"></video>
                                @else
                                    <button
                                        type="button"
                                        class="adda-post-media-trigger"
                                        style="height: 100%; border-radius: 0;"
                                        data-lightbox-src="{{ $mediaItem->url() }}"
                                        data-lightbox-alt="{{ $mediaItem->alt_text ?: 'Post attachment' }}"
                                    >
                                        <img src="{{ $mediaItem->url() }}" alt="{{ $mediaItem->alt_text ?: 'Post attachment' }}" style="width: 100%; height: 100%; object-fit: cover;">
                                    </button>
                                @endif
                            </div>
                        @endforeach
                    @endforeach
                </div>
                {{ $mediaPosts->links('components.pagination') }}
            @endif
        @elseif ($activeTab === 'likes')
            @if (! $canViewLikes)
                <x-empty-state title="Likes hidden" body="This member keeps their liked posts private." />
            @elseif ($likedPosts->isEmpty())
                <x-empty-state title="No likes yet" body="Posts liked by this member will appear here." />
            @else
                <ul class="thread-row-list">
                    @foreach ($likedPosts as $likedPost)
                        <li class="thread-row">
                            <div class="thread-row-main">
                                <div class="thread-row-meta">
                                    <span>{{ $likedPost->author->name }} ({{ '@'.$likedPost->author->username }})</span>
                                </div>
                                <p class="adda-search-excerpt">{{ \Illuminate\Support\Str::limit(strip_tags($likedPost->body), 180) }}</p>
                            </div>
                        </li>
                    @endforeach
                </ul>
                {{ $likedPosts->links('components.pagination') }}
            @endif
        @elseif ($activeTab === 'communities')
            <section class="adda-section">
                <h2 class="adda-section-title">Communities</h2>
                @if ($joinedCommunities->isEmpty())
                    <x-empty-state title="No communities joined" body="Communities this member joins will appear here." />
                @else
                    <div class="adda-chip-list">
                        @foreach ($joinedCommunities as $community)
                            <span class="adda-chip adda-chip--accent">{{ $community->name }}</span>
                        @endforeach
                    </div>
                @endif
            </section>

            <section class="adda-section">
                <h2 class="adda-section-title">Groups & Followed Hashtags</h2>
                @if ($joinedGroups->isEmpty() && $profileUser->followedHashtags->isEmpty())
                    <x-empty-state title="No groups or hashtags yet" body="Joined groups and followed topics will appear here." />
                @else
                    <div class="adda-chip-list">
                        @foreach ($joinedGroups as $group)
                            <span class="adda-chip">{{ $group->name }} ({{ $group->visibility->label() }})</span>
                        @endforeach
                        @foreach ($profileUser->followedHashtags as $tag)
                            <span class="adda-chip adda-chip--accent">#{{ $tag->name }}</span>
                        @endforeach
                    </div>
                @endif
            </section>
        @endif
    @endif
</x-layouts.app>
