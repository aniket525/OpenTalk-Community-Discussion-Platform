<x-layouts.app title="Admin · Users" :hide-right-rail="true">
    <p class="adda-kicker">{{ config('app.name', 'OpenTalk') }} · Administration</p>
    <h1 class="adda-headline">Users &amp; roles</h1>
    <p class="adda-subhead">Search members, manage roles, and enforce account suspensions.</p>

    @include('admin._nav')

    @if ($errors->any())
        <x-alert type="error">{{ $errors->first() }}</x-alert>
    @endif

    <form method="GET" action="{{ route('admin.users') }}" class="adda-search-form">
        <div class="adda-search-controls">
            <div class="adda-field" style="flex: 2 1 240px;">
                <label class="adda-label" for="user-q">Search users</label>
                <input id="user-q" name="q" type="search" class="adda-input" value="{{ $search }}" placeholder="Name, username, or email">
            </div>

            <div class="adda-field" style="flex: 1 1 160px;">
                <label class="adda-label" for="user-role-filter">Role</label>
                <select id="user-role-filter" name="role" class="adda-select">
                    <option value="">All roles</option>
                    @foreach ($roles as $role)
                        <option value="{{ $role->value }}" @selected($roleFilter === $role->value)>{{ $role->label() }}</option>
                    @endforeach
                </select>
            </div>

            <div class="adda-search-submit">
                <button type="submit" class="adda-btn adda-btn--primary">Filter</button>
            </div>
        </div>
    </form>

    <section class="adda-section" aria-labelledby="users-list-heading">
        <h2 id="users-list-heading" class="adda-section-title">Users ({{ $users->total() }})</h2>

        @if ($users->isEmpty())
            <x-empty-state title="No matching users" body="Adjust your search query or role filter." />
        @else
            <div class="adda-post-list">
                @foreach ($users as $member)
                    <article class="adda-post">
                        <div class="adda-post-head">
                            <div class="adda-meta-row">
                                <a href="{{ route('profiles.show', $member) }}" class="adda-link">
                                    <strong>{{ $member->name }}</strong>
                                </a>
                                <span>{{ '@'.$member->username }}</span>
                                <span class="adda-badge">{{ $member->role?->label() ?? 'Member' }}</span>
                                @if ($member->isSuspended())
                                    <span class="adda-badge adda-badge--danger">Suspended</span>
                                @endif
                                @if ($member->isDeactivated())
                                    <span class="adda-badge adda-badge--danger">Deactivated</span>
                                @endif
                            </div>

                            <div class="adda-meta-row">
                                <span>{{ $member->threads_count }} threads</span>
                                <span>·</span>
                                <span>{{ $member->posts_count }} posts</span>
                                <span>·</span>
                                <span>Joined {{ $member->created_at->toFormattedDateString() }}</span>
                            </div>
                        </div>

                        <div class="adda-mod-actions">
                            <form method="POST" action="{{ route('admin.users.role', $member) }}" class="adda-inline-form" style="margin-top: 0;">
                                @csrf
                                @method('PATCH')
                                <label class="skip-link" for="role-{{ $member->id }}">Role for {{ $member->username }}</label>
                                <select id="role-{{ $member->id }}" name="role" class="adda-select" style="max-width: 150px;">
                                    @foreach ($roles as $role)
                                        <option value="{{ $role->value }}" @selected($member->role === $role)>
                                            {{ $role->label() }}
                                        </option>
                                    @endforeach
                                </select>
                                <button type="submit" class="adda-btn adda-btn--sm">Update role</button>
                            </form>

                            @if (auth()->user()->can('suspend', $member))
                                @if ($member->isSuspended())
                                    <form method="POST" action="{{ route('moderation.users.unsuspend', $member) }}">
                                        @csrf
                                        <button type="submit" class="adda-btn adda-btn--sm">Unsuspend</button>
                                    </form>
                                @else
                                    <form method="POST" action="{{ route('moderation.users.suspend', $member) }}" class="adda-inline-form" style="margin-top: 0;">
                                        @csrf
                                        <select name="duration" class="adda-select" style="max-width: 140px;" aria-label="Suspension duration">
                                            <option value="1_day">1 day</option>
                                            <option value="7_days" selected>7 days</option>
                                            <option value="30_days">30 days</option>
                                            <option value="permanent">Permanent</option>
                                        </select>
                                        <input type="text" name="reason" class="adda-input" placeholder="Reason" required minlength="3" maxlength="255">
                                        <button type="submit" class="adda-btn adda-btn--danger adda-btn--sm">Suspend</button>
                                    </form>
                                @endif
                            @endif

                            @if ($member->isDeactivated() || $member->isSuspended())
                                <form method="POST" action="{{ route('admin.users.restore', $member) }}">
                                    @csrf
                                    <button type="submit" class="adda-btn adda-btn--sm">Restore account</button>
                                </form>
                            @endif

                            @if (auth()->user()->can('warn', $member))
                                <form method="POST" action="{{ route('moderation.users.warn', $member) }}" class="adda-inline-form" style="margin-top: 0;">
                                    @csrf
                                    <input type="text" name="reason" class="adda-input" placeholder="Warning reason" required minlength="3" maxlength="500">
                                    <button type="submit" class="adda-btn adda-btn--sm">Warn</button>
                                </form>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>

            {{ $users->links('components.pagination') }}
        @endif
    </section>
</x-layouts.app>
