<x-layouts.app title="Bookmarks">
    <div class="adda-page-head">
        <div>
            <p class="adda-kicker">{{ config('app.name', 'OpenTalk') }}</p>
            <h1 class="adda-headline">Bookmarks</h1>
            <p class="adda-subhead">Your private collection of saved posts.</p>
        </div>
    </div>

    <section class="adda-timeline" aria-label="Bookmarked posts">
        @if ($posts->isEmpty())
            <x-empty-state title="No bookmarks yet" body="Save posts from your feed or discussions to revisit them privately here." />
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
