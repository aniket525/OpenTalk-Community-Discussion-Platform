<x-layouts.app :title="'#'.$hashtag->name">
    <div class="adda-page-head">
        <div>
            <p class="adda-kicker">Hashtag</p>
            <h1 class="adda-headline">#{{ $hashtag->name }}</h1>
            <div class="adda-meta-row">
                <span>{{ $hashtag->posts_count }} {{ \Illuminate\Support\Str::plural('post', $hashtag->posts_count) }}</span>
                <span>·</span>
                <span>{{ $hashtag->followers_count }} {{ \Illuminate\Support\Str::plural('follower', $hashtag->followers_count) }}</span>
            </div>
        </div>

        @auth
            <form method="POST" action="{{ route('hashtags.follow', $hashtag->slug) }}">
                @csrf
                <button type="submit" class="adda-btn {{ $isFollowing ? '' : 'adda-btn--primary' }}">
                    {{ $isFollowing ? 'Following hashtag' : 'Follow hashtag' }}
                </button>
            </form>
        @endauth
    </div>

    <nav class="adda-profile-tabs" aria-label="Hashtag sorting">
        <a href="{{ route('hashtags.show', ['hashtag' => $hashtag->slug, 'sort' => 'latest']) }}" class="adda-profile-tab {{ $sort === 'latest' ? 'is-active' : '' }}">Latest</a>
        <a href="{{ route('hashtags.show', ['hashtag' => $hashtag->slug, 'sort' => 'popular']) }}" class="adda-profile-tab {{ $sort === 'popular' ? 'is-active' : '' }}">Popular</a>
    </nav>

    @if ($relatedHashtags->isNotEmpty())
        <div class="adda-chip-list" aria-label="Related hashtags" style="margin-bottom: 1rem;">
            @foreach ($relatedHashtags as $related)
                <a href="{{ route('hashtags.show', $related->slug) }}" class="adda-chip adda-chip--accent">#{{ $related->name }}</a>
            @endforeach
        </div>
    @endif

    <section class="adda-timeline" aria-label="Hashtag posts">
        @if ($posts->isEmpty())
            <x-empty-state title="No posts yet" body="Posts tagged with #{{ $hashtag->name }} will appear here." />
        @else
            @foreach ($posts as $post)
                <x-social-post-card
                    :post="$post"
                    :liked-ids="$likedIds"
                    :reposted-ids="$repostedIds"
                    :bookmarked-ids="$bookmarkedIds"
                />
            @endforeach

            {{ $posts->links('components.pagination') }}
        @endif
    </section>
</x-layouts.app>
