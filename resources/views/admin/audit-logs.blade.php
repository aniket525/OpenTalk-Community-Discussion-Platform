<x-layouts.app title="Admin · Audit Logs" :hide-right-rail="true">
    <p class="adda-kicker">{{ config('app.name', 'OpenTalk') }} · Administration</p>
    <h1 class="adda-headline">Moderation audit logs</h1>
    <p class="adda-subhead">Immutable record of moderation and suspension actions across OpenTalk.</p>

    @include('admin._nav')

    <form method="GET" action="{{ route('admin.audit-logs') }}" class="adda-search-form">
        <div class="adda-search-controls">
            <div class="adda-field" style="flex: 1 1 180px;">
                <label class="adda-label" for="log-mod">Moderator</label>
                <select id="log-mod" name="moderator" class="adda-select">
                    <option value="">All moderators</option>
                    @foreach ($moderators as $mod)
                        <option value="{{ $mod->id }}" @selected($filters['moderator'] === $mod->id)>
                            {{ $mod->name }} ({{ '@'.$mod->username }})
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="adda-field" style="flex: 1 1 180px;">
                <label class="adda-label" for="log-action">Action</label>
                <select id="log-action" name="action" class="adda-select">
                    <option value="">All actions</option>
                    @foreach ($actions as $action)
                        <option value="{{ $action->value }}" @selected($filters['action'] === $action->value)>
                            {{ $action->value }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="adda-field" style="flex: 1 1 150px;">
                <label class="adda-label" for="log-from">From</label>
                <input id="log-from" name="date_from" type="date" class="adda-input" value="{{ $filters['date_from'] }}">
            </div>

            <div class="adda-field" style="flex: 1 1 150px;">
                <label class="adda-label" for="log-to">To</label>
                <input id="log-to" name="date_to" type="date" class="adda-input" value="{{ $filters['date_to'] }}">
            </div>

            <div class="adda-search-submit">
                <button type="submit" class="adda-btn adda-btn--primary">Filter</button>
            </div>
        </div>
    </form>

    <section class="adda-section" aria-labelledby="audit-logs-heading">
        <h2 id="audit-logs-heading" class="adda-section-title">Entries ({{ $logs->total() }})</h2>

        @if ($logs->isEmpty())
            <x-empty-state title="No audit log entries" body="Moderation actions matching the selected filters will appear here." />
        @else
            <ul class="thread-row-list">
                @foreach ($logs as $log)
                    <li class="thread-row">
                        <div class="thread-row-main">
                            <div class="thread-row-title-line">
                                <span class="adda-badge adda-badge--accent">{{ $log->action?->value ?? 'action' }}</span>
                                <span>{{ class_basename($log->subject_type) }} #{{ $log->subject_id }}</span>
                                @if ($log->category)
                                    <span>· {{ $log->category->name }}</span>
                                @endif
                            </div>

                            @if ($log->reason)
                                <p class="adda-search-excerpt">{{ $log->reason }}</p>
                            @endif

                            <div class="thread-row-meta">
                                by {{ $log->moderator?->name ?? 'Unknown' }} ({{ '@'.($log->moderator?->username ?? 'user') }})
                                ·
                                <time datetime="{{ $log->created_at->toIso8601String() }}">
                                    {{ $log->created_at->toDayDateTimeString() }}
                                </time>
                            </div>
                        </div>
                    </li>
                @endforeach
            </ul>

            {{ $logs->links('components.pagination') }}
        @endif
    </section>
</x-layouts.app>
