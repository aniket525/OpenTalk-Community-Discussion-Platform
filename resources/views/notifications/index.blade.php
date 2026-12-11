<x-layouts.app title="Notifications">
    <div class="adda-page-head">
        <div>
            <p class="adda-kicker">{{ config('app.name', 'OpenTalk') }}</p>
            <h1 class="adda-headline">Notifications</h1>
            <p class="adda-subhead">
                {{ $unreadCount }} unread {{ \Illuminate\Support\Str::plural('notification', $unreadCount) }}.
            </p>
        </div>

        <div style="display: flex; gap: 0.5rem; align-items: center;">
            <a href="{{ route('settings.index', ['tab' => 'notifications']) }}" class="adda-btn">Preferences</a>
            @if ($unreadCount > 0)
                <form method="POST" action="{{ route('notifications.read-all') }}">
                    @csrf
                    <button type="submit" class="adda-btn adda-btn--primary" data-loading-text="Updating...">
                        Mark all as read
                    </button>
                </form>
            @endif
        </div>
    </div>

    <section class="adda-section" aria-labelledby="notifications-list-heading">
        <h2 id="notifications-list-heading" class="adda-section-title">Activity</h2>

        @if ($notifications->isEmpty())
            <x-empty-state
                title="No notifications yet"
                body="Replies to your threads and comments on your posts will appear here."
            />
        @else
            <ul class="thread-row-list">
                @foreach ($notifications as $notification)
                    @php
                        $isUnread = $notification->read_at === null;
                        $message = $notification->data['title'] ?? $notification->data['message'] ?? 'New activity.';
                        $excerpt = $notification->data['excerpt'] ?? null;
                    @endphp
                    <li class="thread-row {{ $isUnread ? 'adda-notification--unread' : '' }}">
                        <div class="thread-row-main">
                            <div class="thread-row-title-line">
                                <a href="{{ route('notifications.visit', $notification) }}" class="thread-row-title">
                                    {{ $message }}
                                </a>
                                @if ($isUnread)
                                    <span class="adda-badge adda-badge--accent">Unread</span>
                                @endif
                            </div>

                            @if ($excerpt)
                                <p class="adda-search-excerpt">{{ $excerpt }}</p>
                            @endif

                            <div class="thread-row-meta">
                                <time datetime="{{ $notification->created_at->toIso8601String() }}">
                                    {{ $notification->created_at->diffForHumans() }}
                                </time>
                            </div>
                        </div>

                        <div class="adda-post-actions">
                            <a href="{{ route('notifications.visit', $notification) }}" class="adda-btn adda-btn--sm">
                                Open
                            </a>

                            @if ($isUnread)
                                <form method="POST" action="{{ route('notifications.read', $notification) }}">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="adda-btn adda-btn--ghost adda-btn--sm">
                                        Mark read
                                    </button>
                                </form>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>

            {{ $notifications->links('components.pagination') }}
        @endif
    </section>
</x-layouts.app>
