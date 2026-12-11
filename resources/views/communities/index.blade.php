<x-layouts.app title="Communities">
    <div class="adda-page-head">
        <div>
            <p class="adda-kicker">{{ config('app.name', 'OpenTalk') }}</p>
            <h1 class="adda-headline">Communities</h1>
            <p class="adda-subhead">Topic-focused spaces for structured discussions and community posts.</p>
        </div>
    </div>

    <form method="GET" action="{{ route('communities.index') }}" class="adda-search-form" role="search" style="margin-bottom: 1.5rem;">
        <div class="adda-search-controls">
            <div class="adda-field" style="flex: 2 1 240px;">
                <label class="skip-link" for="community-q">Search communities</label>
                <input id="community-q" name="q" type="search" class="adda-input" value="{{ $searchQuery }}" placeholder="Search communities...">
            </div>
            <div class="adda-search-submit">
                <button type="submit" class="adda-btn adda-btn--primary">Filter</button>
            </div>
        </div>
    </form>

    @if ($communities->isEmpty())
        <x-empty-state title="No communities found" body="Try clearing your filter or check back soon." />
    @else
        <ul class="thread-row-list">
            @foreach ($communities as $community)
                @php($isJoined = in_array($community->id, $joinedIds, true))
                <li class="thread-row">
                    <div class="thread-row-main">
                        <div class="thread-row-title-line">
                            <a href="{{ route('communities.show', $community) }}" class="thread-row-title">{{ $community->name }}</a>
                            <span class="adda-chip">{{ $community->members_count }} {{ \Illuminate\Support\Str::plural('member', $community->members_count) }}</span>
                        </div>
                        @if ($community->description)
                            <p class="adda-search-excerpt">{{ \Illuminate\Support\Str::limit($community->description, 160) }}</p>
                        @endif
                    </div>

                    @auth
                        <form method="POST" action="{{ route('communities.join', $community) }}">
                            @csrf
                            <button type="submit" class="adda-btn {{ $isJoined ? '' : 'adda-btn--primary' }}">
                                {{ $isJoined ? 'Joined' : 'Join' }}
                            </button>
                        </form>
                    @endauth
                </li>
            @endforeach
        </ul>

        {{ $communities->links('components.pagination') }}
    @endif
</x-layouts.app>
