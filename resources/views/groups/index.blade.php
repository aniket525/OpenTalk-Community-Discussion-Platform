<x-layouts.app title="Groups">
    <div class="adda-page-head">
        <div>
            <p class="adda-kicker">{{ config('app.name', 'Adda') }}</p>
            <h1 class="adda-headline">Groups</h1>
            <p class="adda-subhead">Member-created public, private, and invite-only discussion groups.</p>
        </div>

        @auth
            @if (! auth()->user()->isSuspended() && auth()->user()->hasVerifiedEmail())
                <a href="{{ route('groups.create') }}" class="adda-btn adda-btn--primary">Create group</a>
            @endif
        @endauth
    </div>

    @if ($pendingInvites->isNotEmpty())
        <section class="adda-section" aria-labelledby="pending-invites-heading">
            <h2 id="pending-invites-heading" class="adda-section-title">Pending invitations</h2>
            <ul class="thread-row-list">
                @foreach ($pendingInvites as $invite)
                    <li class="thread-row">
                        <div class="thread-row-main">
                            <strong>{{ $invite->group->name }}</strong>
                            <p class="adda-search-excerpt">Invited by {{ '@'.$invite->inviter->username }}</p>
                        </div>
                        <div style="display: flex; gap: 0.5rem;">
                            <form method="POST" action="{{ route('groups.invitations.respond', $invite) }}">
                                @csrf
                                <input type="hidden" name="decision" value="accept">
                                <button type="submit" class="adda-btn adda-btn--primary">Accept</button>
                            </form>
                            <form method="POST" action="{{ route('groups.invitations.respond', $invite) }}">
                                @csrf
                                <input type="hidden" name="decision" value="decline">
                                <button type="submit" class="adda-btn">Decline</button>
                            </form>
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @auth
        @if ($myGroups->isNotEmpty())
            <section class="adda-section" aria-labelledby="my-groups-heading">
                <h2 id="my-groups-heading" class="adda-section-title">Your groups</h2>
                <ul class="thread-row-list">
                    @foreach ($myGroups as $group)
                        <li class="thread-row">
                            <div class="thread-row-main">
                                <div class="thread-row-title-line">
                                    <a href="{{ route('groups.show', $group) }}" class="thread-row-title">{{ $group->name }}</a>
                                    <span class="adda-badge">{{ $group->visibility->label() }}</span>
                                </div>
                                @if ($group->description)
                                    <p class="adda-search-excerpt">{{ \Illuminate\Support\Str::limit($group->description, 140) }}</p>
                                @endif
                            </div>
                            <div class="thread-row-stats">
                                <span>{{ $group->members_count }} members</span>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    @endauth

    <section class="adda-section" aria-labelledby="discover-groups-heading">
        <h2 id="discover-groups-heading" class="adda-section-title">Discover groups</h2>

        <form method="GET" action="{{ route('groups.index') }}" class="adda-search-form" role="search" style="margin-bottom: 1rem;">
            <div class="adda-search-controls">
                <div class="adda-field" style="flex: 2 1 240px;">
                    <label class="skip-link" for="group-q">Search groups</label>
                    <input id="group-q" name="q" type="search" class="adda-input" value="{{ $searchQuery }}" placeholder="Search groups by name or topic...">
                </div>
                <div class="adda-search-submit">
                    <button type="submit" class="adda-btn adda-btn--primary">Search</button>
                </div>
            </div>
        </form>

        @if ($discoverGroups->isEmpty())
            <x-empty-state title="No discoverable groups yet" body="Create the first public or private group for your community." />
        @else
            <ul class="thread-row-list">
                @foreach ($discoverGroups as $group)
                    <li class="thread-row">
                        <div class="thread-row-main">
                            <div class="thread-row-title-line">
                                <a href="{{ route('groups.show', $group) }}" class="thread-row-title">{{ $group->name }}</a>
                                <span class="adda-badge">{{ $group->visibility->label() }}</span>
                                @if ($group->community)
                                    <span class="adda-chip">{{ $group->community->name }}</span>
                                @endif
                            </div>
                            @if ($group->description)
                                <p class="adda-search-excerpt">{{ \Illuminate\Support\Str::limit($group->description, 160) }}</p>
                            @endif
                        </div>
                        <div class="thread-row-stats">
                            <span>{{ $group->members_count }} members</span>
                        </div>
                    </li>
                @endforeach
            </ul>

            {{ $discoverGroups->links('components.pagination') }}
        @endif
    </section>
</x-layouts.app>
