<x-layouts.app title="Messages">
    <div class="adda-page-head">
        <div>
            <p class="adda-kicker">{{ config('app.name', 'OpenTalk') }}</p>
            <h1 class="adda-headline">Messages</h1>
            <p class="adda-subhead">Private one-to-one conversations.</p>
        </div>
    </div>

    @if ($errors->any())
        <x-alert type="error">{{ $errors->first() }}</x-alert>
    @endif

    @if (! auth()->user()->isSuspended())
        <section class="adda-section" aria-label="Start conversation">
            <h2 class="adda-section-title">New message</h2>
            <form method="POST" action="{{ route('messages.start') }}" style="display: flex; gap: 0.5rem; flex-wrap: wrap; max-width: 440px;">
                @csrf
                <label class="skip-link" for="dm-username">Recipient username</label>
                <input id="dm-username" name="username" type="text" class="adda-input" placeholder="Enter @username..." required style="flex: 1 1 200px;">
                <button type="submit" class="adda-btn adda-btn--primary">Open chat</button>
            </form>
        </section>
    @endif

    <section class="adda-section" aria-labelledby="conversations-heading">
        <h2 id="conversations-heading" class="adda-section-title">Conversations</h2>

        @if ($conversations->isEmpty())
            <x-empty-state title="No conversations yet" body="Enter a member's username above to start a private conversation." />
        @else
            <ul class="thread-row-list">
                @foreach ($conversations as $conversation)
                    @php($other = $conversation->otherParticipant($viewer))
                    <li class="thread-row">
                        <div class="thread-row-main">
                            <div class="thread-row-title-line">
                                <a href="{{ route('messages.show', $conversation) }}" class="thread-row-title">
                                    {{ $other?->name ?? 'Conversation' }}
                                </a>
                                @if ($other)
                                    <span class="adda-feed-handle">{{ '@'.$other->username }}</span>
                                @endif
                                @if ($conversation->unread_count > 0)
                                    <span class="adda-badge adda-badge--accent">{{ $conversation->unread_count }} unread</span>
                                @endif
                            </div>
                            <div class="thread-row-meta">
                                <span>Updated {{ $conversation->last_message_at?->diffForHumans() ?? 'recently' }}</span>
                            </div>
                        </div>
                    </li>
                @endforeach
            </ul>

            {{ $conversations->links('components.pagination') }}
        @endif
    </section>
</x-layouts.app>
