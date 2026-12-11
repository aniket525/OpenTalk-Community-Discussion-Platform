<x-layouts.app title="Moderation" :hide-right-rail="true">
    <p class="adda-kicker">{{ config('app.name', 'OpenTalk') }} · Moderation</p>
    <h1 class="adda-headline">Moderation dashboard</h1>
    <p class="adda-subhead">
        @if (auth()->user()->isAdmin())
            Global moderation queue across all categories.
        @else
            Scoped to your assigned categories:
            {{ $allowedCategories->isNotEmpty() ? $allowedCategories->pluck('name')->implode(', ') : 'None assigned' }}.
        @endif
    </p>

    <form method="GET" action="{{ route('moderation.index') }}" class="adda-search-form">
        <div class="adda-search-controls">
            <div class="adda-field" style="flex: 1 1 200px;">
                <label class="adda-label" for="mod-category">Category</label>
                <select id="mod-category" name="category" class="adda-select">
                    <option value="">All assigned categories</option>
                    @foreach ($allowedCategories as $cat)
                        <option value="{{ $cat->slug }}" @selected($selectedCategory?->id === $cat->id)>
                            {{ $cat->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="adda-field" style="flex: 1 1 180px;">
                <label class="adda-label" for="mod-status">Status</label>
                <select id="mod-status" name="status" class="adda-select">
                    <option value="open" @selected($statusFilter === 'open')>Pending</option>
                    <option value="resolved" @selected($statusFilter === 'resolved')>Resolved</option>
                    <option value="dismissed" @selected($statusFilter === 'dismissed')>Dismissed</option>
                    <option value="all" @selected($statusFilter === 'all')>All</option>
                </select>
            </div>

            <div class="adda-search-submit">
                <button type="submit" class="adda-btn adda-btn--primary">Filter</button>
            </div>
        </div>
    </form>

    <section class="adda-section" aria-labelledby="mod-reports-heading">
        <h2 id="mod-reports-heading" class="adda-section-title">Reports ({{ $reports->total() }})</h2>

        @if ($reports->isEmpty())
            <x-empty-state
                title="No reports match the current filter"
                body="Pending and resolved reports for your assigned categories will appear here."
            />
        @else
            <div class="adda-post-list">
                @foreach ($reports as $report)
                    @php
                        $target = $report->reportable;
                        $targetThread = match (true) {
                            $target instanceof \App\Models\Thread => $target,
                            $target instanceof \App\Models\Post => $target->thread,
                            $target instanceof \App\Models\Comment => $target->post?->thread,
                            default => null,
                        };
                        $targetAuthor = match (true) {
                            $target instanceof \App\Models\User => $target,
                            $target instanceof \App\Models\Group => $target->owner,
                            $target instanceof \App\Models\Message => $target->sender,
                            default => $target?->author,
                        };
                    @endphp
                    <article class="adda-post" id="report-{{ $report->id }}">
                        <header class="adda-post-head">
                            <div class="adda-meta-row">
                                <span class="adda-badge {{ $report->status === \App\Enums\ReportStatus::Open ? 'adda-badge--accent' : '' }}">
                                    {{ $report->status->label() }}
                                </span>
                                <span>{{ $report->category?->name ?? 'Platform' }}</span>
                                <span>·</span>
                                <span>Reported by {{ '@'.($report->reporter?->username ?? 'user') }}</span>
                                <span>·</span>
                                <time datetime="{{ $report->created_at->toIso8601String() }}">
                                    {{ $report->created_at->diffForHumans() }}
                                </time>
                            </div>

                            @if ($targetThread)
                                <a href="{{ route('threads.show', $targetThread) }}" class="adda-link">
                                    View thread
                                </a>
                            @elseif ($target instanceof \App\Models\Post)
                                <a href="{{ route('social.posts.show', $target) }}" class="adda-link">
                                    View post
                                </a>
                            @elseif ($target instanceof \App\Models\User)
                                <a href="{{ route('profiles.show', $target) }}" class="adda-link">
                                    View user
                                </a>
                            @elseif ($target instanceof \App\Models\Group)
                                <a href="{{ route('groups.show', $target) }}" class="adda-link">
                                    View group
                                </a>
                            @endif
                        </header>

                        <p><strong>Reason:</strong> {{ $report->reason }}</p>
                        @if ($report->details)
                            <p class="adda-hint">{{ $report->details }}</p>
                        @endif

                        @if ($target)
                            <div class="adda-alert adda-alert--info" style="margin-top: 0.875rem;">
                                <strong>Reported {{ class_basename($target) }}</strong>
                                @if ($targetAuthor)
                                    by {{ '@'.$targetAuthor->username }}
                                @endif
                                @if ($target instanceof \App\Models\Thread)
                                    <div>{{ $target->title }}</div>
                                @elseif ($target instanceof \App\Models\User)
                                    <div>{{ $target->name }} ({{ '@'.$target->username }})</div>
                                @elseif ($target instanceof \App\Models\Group)
                                    <div>{{ $target->name }} — {{ \Illuminate\Support\Str::limit((string) $target->description, 160) }}</div>
                                @else
                                    <div>{{ \Illuminate\Support\Str::limit((string) $target->body, 220) }}</div>
                                @endif
                            </div>
                        @endif

                        <div class="adda-mod-actions">
                            @if ($target instanceof \App\Models\Thread)
                                <form method="POST" action="{{ $target->is_hidden ? route('moderation.threads.restore', $target) : route('moderation.threads.hide', $target) }}">
                                    @csrf
                                    <input type="hidden" name="reason" value="{{ $report->reason }}">
                                    <button type="submit" class="adda-btn adda-btn--sm">
                                        {{ $target->is_hidden ? 'Restore thread' : 'Hide thread' }}
                                    </button>
                                </form>

                                <form method="POST" action="{{ route('moderation.threads.pin', $target) }}">
                                    @csrf
                                    <button type="submit" class="adda-btn adda-btn--sm">
                                        {{ $target->is_pinned ? 'Unpin' : 'Pin' }}
                                    </button>
                                </form>

                                <form method="POST" action="{{ route('moderation.threads.lock', $target) }}">
                                    @csrf
                                    <button type="submit" class="adda-btn adda-btn--sm">
                                        {{ $target->is_locked ? 'Unlock' : 'Lock' }}
                                    </button>
                                </form>
                            @elseif ($target instanceof \App\Models\Post)
                                <form method="POST" action="{{ $target->is_hidden ? route('moderation.posts.restore', $target) : route('moderation.posts.hide', $target) }}">
                                    @csrf
                                    <input type="hidden" name="reason" value="{{ $report->reason }}">
                                    <button type="submit" class="adda-btn adda-btn--sm">
                                        {{ $target->is_hidden ? 'Restore post' : 'Hide post' }}
                                    </button>
                                </form>
                            @elseif ($target instanceof \App\Models\Comment)
                                <form method="POST" action="{{ $target->is_hidden ? route('moderation.comments.restore', $target) : route('moderation.comments.hide', $target) }}">
                                    @csrf
                                    <input type="hidden" name="reason" value="{{ $report->reason }}">
                                    <button type="submit" class="adda-btn adda-btn--sm">
                                        {{ $target->is_hidden ? 'Restore comment' : 'Hide comment' }}
                                    </button>
                                </form>
                            @endif

                            @if ($report->status === \App\Enums\ReportStatus::Open)
                                <form method="POST" action="{{ route('moderation.reports.resolve', $report) }}" class="adda-inline-form" style="margin-top: 0;">
                                    @csrf
                                    <input type="hidden" name="status" value="resolved">
                                    <input
                                        type="text"
                                        name="resolution_note"
                                        class="adda-input"
                                        placeholder="Resolution note (optional)"
                                        maxlength="500"
                                    >
                                    <button type="submit" class="adda-btn adda-btn--primary adda-btn--sm">Resolve</button>
                                </form>

                                <form method="POST" action="{{ route('moderation.reports.resolve', $report) }}">
                                    @csrf
                                    <input type="hidden" name="status" value="dismissed">
                                    <button type="submit" class="adda-btn adda-btn--ghost adda-btn--sm">Dismiss</button>
                                </form>
                            @endif
                        </div>

                        @if ($targetAuthor && auth()->user()->can('suspend', [$targetAuthor, $report->category]))
                            <div class="adda-mod-suspend">
                                @if ($targetAuthor->isSuspended())
                                    <form method="POST" action="{{ route('moderation.users.unsuspend', $targetAuthor) }}">
                                        @csrf
                                        <input type="hidden" name="category_id" value="{{ $report->category_id }}">
                                        <button type="submit" class="adda-btn adda-btn--sm">
                                            Unsuspend {{ '@'.$targetAuthor->username }}
                                        </button>
                                    </form>
                                @else
                                    <form method="POST" action="{{ route('moderation.users.suspend', $targetAuthor) }}" class="adda-inline-form">
                                        @csrf
                                        <input type="hidden" name="category_id" value="{{ $report->category_id }}">
                                        <select name="duration" class="adda-select" style="max-width: 150px;" aria-label="Suspension duration">
                                            <option value="1_day">1 day</option>
                                            <option value="3_days">3 days</option>
                                            <option value="7_days" selected>7 days</option>
                                            <option value="30_days">30 days</option>
                                            <option value="permanent">Permanent</option>
                                        </select>
                                        <input
                                            type="text"
                                            name="reason"
                                            class="adda-input"
                                            placeholder="Suspension reason for {{ '@'.$targetAuthor->username }}"
                                            required
                                            minlength="3"
                                            maxlength="255"
                                        >
                                        <button type="submit" class="adda-btn adda-btn--danger adda-btn--sm">
                                            Suspend author
                                        </button>
                                    </form>
                                @endif

                                @if (auth()->user()->can('warn', $targetAuthor))
                                    <form method="POST" action="{{ route('moderation.users.warn', $targetAuthor) }}" class="adda-inline-form" style="margin-top: 0.5rem;">
                                        @csrf
                                        <input type="text" name="reason" class="adda-input" placeholder="Warning reason" required minlength="3" maxlength="500">
                                        <button type="submit" class="adda-btn adda-btn--sm">Warn member</button>
                                    </form>
                                @endif
                            </div>
                        @endif
                    </article>
                @endforeach
            </div>

            {{ $reports->links('components.pagination') }}
        @endif
    </section>

    <section class="adda-section" aria-labelledby="mod-recent-logs-heading">
        <h2 id="mod-recent-logs-heading" class="adda-section-title">Recent category actions</h2>

        @if ($recentLogs->isEmpty())
            <x-empty-state
                title="No moderation actions recorded"
                body="Moderation actions taken in your assigned categories will be logged here."
            />
        @else
            <ul class="thread-row-list">
                @foreach ($recentLogs as $log)
                    <li class="thread-row">
                        <div class="thread-row-main">
                            <div class="thread-row-title-line">
                                <span class="adda-badge">{{ $log->action?->value ?? 'action' }}</span>
                                <span>{{ $log->category?->name ?? 'Global' }}</span>
                                @if ($log->reason)
                                    <span class="adda-hint">— {{ $log->reason }}</span>
                                @endif
                            </div>
                            <div class="thread-row-meta">
                                by {{ '@'.($log->moderator?->username ?? 'moderator') }} ·
                                <time datetime="{{ $log->created_at->toIso8601String() }}">{{ $log->created_at->diffForHumans() }}</time>
                            </div>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</x-layouts.app>
