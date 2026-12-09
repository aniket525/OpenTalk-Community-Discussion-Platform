<x-layouts.app :title="'Chat with '.($otherUser?->name ?? 'Member')">
    <nav class="adda-breadcrumb" aria-label="Breadcrumb">
        <a href="{{ route('messages.index') }}">Messages</a>
        <span aria-hidden="true">/</span>
        <span>{{ $otherUser ? '@'.$otherUser->username : 'Conversation' }}</span>
    </nav>

    <div class="adda-page-head">
        <div>
            <h1 class="adda-headline" style="font-size: 1.75rem;">
                {{ $otherUser?->name ?? 'Direct Message' }}
            </h1>
            @if ($otherUser)
                <p class="adda-subhead">
                    <a href="{{ route('profiles.show', $otherUser) }}" class="adda-link">{{ '@'.$otherUser->username }}</a>
                </p>
            @endif
        </div>
    </div>

    @if ($errors->any())
        <x-alert type="error">{{ $errors->first() }}</x-alert>
    @endif

    <section class="adda-section" aria-label="Message history">
        @if ($messages->isEmpty())
            <x-empty-state title="No messages yet" body="Send the first message below." />
        @else
            <ul class="thread-row-list">
                @foreach ($messages as $message)
                    <li class="thread-row" style="{{ $message->sender_id === auth()->id() ? 'background: var(--bg-surface);' : '' }}">
                        <div class="thread-row-main">
                            <div class="thread-row-meta">
                                <strong>{{ $message->sender->name }}</strong>
                                <span>{{ '@'.$message->sender->username }}</span>
                                <span>·</span>
                                <time datetime="{{ $message->created_at->toIso8601String() }}">{{ $message->created_at->diffForHumans() }}</time>
                                @if ($message->sender_id === auth()->id() && $message->read_at)
                                    <span>· Read</span>
                                @endif
                            </div>
                            <p style="margin: 0.35rem 0 0 0; white-space: pre-wrap;">{{ $message->body }}</p>
                        </div>

                        @if ($message->sender_id === auth()->id())
                            <form method="POST" action="{{ route('messages.destroy', $message) }}" data-confirm="Delete this message?">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="adda-btn" style="font-size: 0.78rem; padding: 0.25rem 0.6rem;">Delete</button>
                            </form>
                        @else
                            @can('report', $message)
                                <a href="{{ route('reports.create', ['type' => 'message', 'id' => $message->id]) }}" class="adda-btn" style="font-size: 0.78rem; padding: 0.25rem 0.6rem;">Report</a>
                            @endcan
                        @endif
                    </li>
                @endforeach
            </ul>

            {{ $messages->links('components.pagination') }}
        @endif
    </section>

    <section class="adda-section" aria-label="Send message">
        @if (! $canMessage)
            <x-alert type="info">You cannot send messages to this member due to privacy settings, blocking, or suspension.</x-alert>
        @else
            <form method="POST" action="{{ route('messages.store', $conversation) }}" class="adda-form">
                @csrf
                <div class="adda-field">
                    <label class="adda-label" for="dm-body">Message</label>
                    <textarea id="dm-body" name="body" rows="3" maxlength="2000" required class="adda-textarea" placeholder="Write a direct message..."></textarea>
                </div>
                <button type="submit" class="adda-btn adda-btn--primary" data-loading-text="Sending...">Send message</button>
            </form>
        @endif
    </section>
</x-layouts.app>
