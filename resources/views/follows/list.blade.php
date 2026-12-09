<x-layouts.app :title="ucfirst($mode).' · @'.$profileUser->username">
    <nav class="adda-breadcrumb" aria-label="Breadcrumb">
        <a href="{{ route('profiles.show', $profileUser) }}">{{ '@'.$profileUser->username }}</a>
        <span aria-hidden="true">/</span>
        <span>{{ ucfirst($mode) }}</span>
    </nav>

    <h1 class="adda-headline">{{ $profileUser->name }} · {{ ucfirst($mode) }}</h1>

    @if ($users->isEmpty())
        <x-empty-state
            title="No {{ $mode }} yet"
            body="{{ $mode === 'followers' ? 'No one follows this member yet.' : 'This member is not following anyone yet.' }}"
        />
    @else
        <ul class="thread-row-list">
            @foreach ($users as $listedUser)
                <li class="thread-row">
                    <div class="thread-row-main">
                        <a href="{{ route('profiles.show', $listedUser) }}" class="thread-row-title">{{ $listedUser->name }}</a>
                        <span class="adda-feed-handle">{{ '@'.$listedUser->username }}</span>
                        @if ($listedUser->bio)
                            <p class="adda-search-excerpt">{{ \Illuminate\Support\Str::limit($listedUser->bio, 120) }}</p>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>

        {{ $users->links('components.pagination') }}
    @endif
</x-layouts.app>
