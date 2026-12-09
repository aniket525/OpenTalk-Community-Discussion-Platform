<x-layouts.app title="Follow requests">
    <nav class="adda-breadcrumb" aria-label="Breadcrumb">
        <a href="{{ route('profiles.show', auth()->user()) }}">Profile</a>
        <span aria-hidden="true">/</span>
        <span>Follow requests</span>
    </nav>

    <h1 class="adda-headline">Follow requests</h1>
    <p class="adda-subhead">Approve or decline pending requests to follow your private account.</p>

    @if ($requests->isEmpty())
        <x-empty-state title="No pending follow requests" body="New requests will appear here when members ask to follow you." />
    @else
        <ul class="thread-row-list">
            @foreach ($requests as $requester)
                <li class="thread-row">
                    <div class="thread-row-main">
                        <a href="{{ route('profiles.show', $requester) }}" class="thread-row-title">{{ $requester->name }}</a>
                        <span class="adda-feed-handle">{{ '@'.$requester->username }}</span>
                    </div>
                    <div style="display: flex; gap: 0.5rem;">
                        <form method="POST" action="{{ route('follows.approve', $requester) }}">
                            @csrf
                            <button type="submit" class="adda-btn adda-btn--primary">Approve</button>
                        </form>
                        <form method="POST" action="{{ route('follows.reject', $requester) }}">
                            @csrf
                            <button type="submit" class="adda-btn">Decline</button>
                        </form>
                    </div>
                </li>
            @endforeach
        </ul>

        {{ $requests->links('components.pagination') }}
    @endif
</x-layouts.app>
