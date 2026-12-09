<x-layouts.app :title="$community->name">
    <nav class="adda-breadcrumb" aria-label="Breadcrumb">
        <a href="{{ route('communities.index') }}">Communities</a>
        <span aria-hidden="true">/</span>
        <span>{{ $community->name }}</span>
    </nav>

    <div class="adda-page-head">
        <div>
            <p class="adda-kicker">Community</p>
            <h1 class="adda-headline">{{ $community->name }}</h1>
            @if ($community->description)
                <p class="adda-subhead">{{ $community->description }}</p>
            @endif
            <div class="adda-meta-row">
                <span>{{ $community->members_count }} {{ \Illuminate\Support\Str::plural('member', $community->members_count) }}</span>
                <span>·</span>
                <span>{{ $community->posts_count }} {{ \Illuminate\Support\Str::plural('post', $community->posts_count) }}</span>
            </div>
        </div>

        <div style="display: flex; gap: 0.5rem; flex-wrap: wrap;">
            @auth
                <form method="POST" action="{{ route('communities.join', $community) }}">
                    @csrf
                    <button type="submit" class="adda-btn {{ $isMember ? '' : 'adda-btn--primary' }}">
                        {{ $isMember ? 'Leave community' : 'Join community' }}
                    </button>
                </form>

                @if ($community->category)
                    <a href="{{ route('threads.create', ['category' => $community->category->slug]) }}" class="adda-btn">New thread</a>
                @endif
            @endauth
        </div>
    </div>

    <nav class="adda-profile-tabs" aria-label="Community tabs">
        <a href="{{ route('communities.show', ['community' => $community, 'tab' => 'posts']) }}" class="adda-profile-tab {{ $activeTab === 'posts' ? 'is-active' : '' }}">Posts</a>
        <a href="{{ route('communities.show', ['community' => $community, 'tab' => 'discussions']) }}" class="adda-profile-tab {{ $activeTab === 'discussions' ? 'is-active' : '' }}">Discussions</a>
        <a href="{{ route('communities.show', ['community' => $community, 'tab' => 'members']) }}" class="adda-profile-tab {{ $activeTab === 'members' ? 'is-active' : '' }}">Members</a>
    </nav>

    @if ($activeTab === 'posts')
        @auth
            @if (! auth()->user()->isSuspended())
                <section class="adda-composer" aria-label="Post in community">
                    @if ($errors->has('body') || $errors->has('media') || $errors->has('media.*') || $errors->has('images') || $errors->has('images.*'))
                        <x-alert type="error">{{ $errors->first() }}</x-alert>
                    @endif
                    <form method="POST" action="{{ route('social.posts.store') }}" enctype="multipart/form-data" class="adda-form">
                        @csrf
                        <input type="hidden" name="community_id" value="{{ $community->id }}">
                        <input type="hidden" name="visibility" value="community">
                        <div class="adda-field" style="margin-bottom: 0.75rem;">
                            <label class="skip-link" for="community-post-body">Post to {{ $community->name }}</label>
                            <textarea id="community-post-body" name="body" rows="3" maxlength="500" required class="adda-textarea" placeholder="Share something in {{ $community->name }}..."></textarea>
                        </div>
                        <x-media-upload-field input-id="community-composer-media" label="Photo or video" />
                        <div class="adda-composer-toolbar" style="margin-top: 0.5rem;">
                            <button type="submit" class="adda-btn adda-btn--primary" data-loading-text="Posting...">Post to community</button>
                        </div>
                    </form>
                </section>
            @endif
        @endauth

        @if ($posts->isEmpty())
            <x-empty-state title="No community posts yet" body="Be the first member to post in {{ $community->name }}." />
        @else
            <div class="adda-timeline">
                @foreach ($posts as $post)
                    <x-social-post-card
                        :post="$post"
                        :liked-ids="$likedIds"
                        :reposted-ids="$repostedIds"
                        :bookmarked-ids="$bookmarkedIds"
                    />
                @endforeach
            </div>
            {{ $posts->links('components.pagination') }}
        @endif
    @elseif ($activeTab === 'discussions')
        @if ($threads->isEmpty())
            <x-empty-state title="No discussion threads yet" body="Start a structured discussion thread in this community." />
        @else
            <ul class="thread-row-list">
                @foreach ($threads as $thread)
                    <x-thread-row :thread="$thread" />
                @endforeach
            </ul>
            {{ $threads->links('components.pagination') }}
        @endif
    @else
        @if ($members->isEmpty())
            <x-empty-state title="No members yet" body="Join this community to appear in the members list." />
        @else
            <ul class="thread-row-list">
                @foreach ($members as $member)
                    <li class="thread-row">
                        <div class="thread-row-main">
                            <a href="{{ route('profiles.show', $member) }}" class="thread-row-title">{{ $member->name }}</a>
                            <span class="adda-feed-handle">{{ '@'.$member->username }}</span>
                        </div>
                    </li>
                @endforeach
            </ul>
            {{ $members->links('components.pagination') }}
        @endif
    @endif
</x-layouts.app>
