<x-layouts.app :title="$group->name">
    <nav class="adda-breadcrumb" aria-label="Breadcrumb">
        <a href="{{ route('groups.index') }}">Groups</a>
        <span aria-hidden="true">/</span>
        <span>{{ $group->name }}</span>
    </nav>

    <div class="adda-profile-cover">
        @if ($group->coverUrl())
            <img src="{{ $group->coverUrl() }}" alt="{{ $group->name }} cover">
        @endif
    </div>

    <div class="adda-profile-identity">
        <div class="adda-avatar-lg">
            @if ($group->avatarUrl())
                <img src="{{ $group->avatarUrl() }}" alt="{{ $group->name }} image">
            @else
                {{ strtoupper(substr($group->name, 0, 2)) }}
            @endif
        </div>

        <div style="display: flex; gap: 0.5rem; flex-wrap: wrap;">
            @auth
                @if ($canManage)
                    <a href="{{ route('groups.edit', $group) }}" class="adda-btn">Settings</a>
                @endif

                @if (! $membership && ! $group->isHidden())
                    <form method="POST" action="{{ route('groups.join', $group) }}">
                        @csrf
                        <button type="submit" class="adda-btn adda-btn--primary" {{ $hasPendingRequest ? 'disabled' : '' }}>
                            @if ($hasPendingRequest)
                                Request pending
                            @elseif ($group->isPublic() && $group->join_policy === 'open')
                                Join group
                            @else
                                Request to join
                            @endif
                        </button>
                    </form>
                @elseif ($membership && $group->owner_id !== auth()->id() && $membership->status !== 'banned')
                    <form method="POST" action="{{ route('groups.leave', $group) }}" data-confirm="Leave this group?">
                        @csrf
                        <button type="submit" class="adda-btn">Leave group</button>
                    </form>
                @endif
                @can('report', $group)
                    <a href="{{ route('reports.create', ['type' => 'group', 'id' => $group->id]) }}" class="adda-btn">Report group</a>
                @endcan
            @endauth
        </div>
    </div>

    <div>
        <h1 class="adda-headline" style="margin-bottom: 0.25rem;">{{ $group->name }}</h1>
        <div class="adda-meta-row" style="margin-bottom: 0.75rem;">
            <span class="adda-badge">{{ $group->visibility->label() }}</span>
            <span>{{ $group->members_count }} {{ \Illuminate\Support\Str::plural('member', $group->members_count) }}</span>
            <span>·</span>
            <span>Owner: <a href="{{ route('profiles.show', $group->owner) }}" class="adda-link">{{ '@'.$group->owner->username }}</a></span>
            @if ($group->community)
                <span>·</span>
                <a href="{{ route('communities.show', $group->community) }}" class="adda-link">{{ $group->community->name }}</a>
            @endif
        </div>

        @if ($group->description)
            <p class="adda-subhead">{{ $group->description }}</p>
        @endif
    </div>

    @if ($canViewDiscussions && $group->announcements->isNotEmpty())
        <section class="adda-section" aria-labelledby="group-announcements-heading">
            <h2 id="group-announcements-heading" class="adda-section-title">Announcements</h2>
            @foreach ($group->announcements as $announcement)
                <x-alert type="info">
                    <strong>{{ $announcement->title }}</strong> — {{ $announcement->body }}
                </x-alert>
            @endforeach
        </section>
    @endif

    <nav class="adda-profile-tabs" aria-label="Group navigation">
        <a href="{{ route('groups.show', ['group' => $group, 'tab' => 'discussions']) }}" class="adda-profile-tab {{ $activeTab === 'discussions' ? 'is-active' : '' }}">Discussions</a>
        @if ($canViewDiscussions)
            <a href="{{ route('groups.show', ['group' => $group, 'tab' => 'members']) }}" class="adda-profile-tab {{ $activeTab === 'members' ? 'is-active' : '' }}">Members</a>
        @endif
        <a href="{{ route('groups.show', ['group' => $group, 'tab' => 'about']) }}" class="adda-profile-tab {{ $activeTab === 'about' ? 'is-active' : '' }}">About</a>
        <a href="{{ route('groups.show', ['group' => $group, 'tab' => 'rules']) }}" class="adda-profile-tab {{ $activeTab === 'rules' ? 'is-active' : '' }}">Rules</a>
        @if ($canModerate)
            <a href="{{ route('groups.show', ['group' => $group, 'tab' => 'moderation']) }}" class="adda-profile-tab {{ $activeTab === 'moderation' ? 'is-active' : '' }}">Moderation</a>
        @endif
    </nav>

    @if ($activeTab === 'discussions')
        @if (! $canViewDiscussions)
            <x-empty-state title="Members-only discussions" body="This group is private. Request membership to participate and view discussions." />
        @else
            @if ($canPost)
                <section class="adda-composer" aria-label="Post in group">
                    @if ($errors->has('body') || $errors->has('media') || $errors->has('media.*') || $errors->has('images') || $errors->has('images.*'))
                        <x-alert type="error">{{ $errors->first() }}</x-alert>
                    @endif
                    <form method="POST" action="{{ route('social.posts.store') }}" enctype="multipart/form-data" class="adda-form">
                        @csrf
                        <input type="hidden" name="group_id" value="{{ $group->id }}">
                        <input type="hidden" name="visibility" value="group">
                        <div class="adda-field" style="margin-bottom: 0.75rem;">
                            <label class="skip-link" for="group-post-body">Write a group post</label>
                            <textarea id="group-post-body" name="body" rows="3" maxlength="500" required class="adda-textarea" placeholder="Start a discussion in {{ $group->name }}..."></textarea>
                        </div>
                        <x-media-upload-field input-id="group-composer-media" label="Photo or video" />
                        <div class="adda-composer-toolbar" style="margin-top: 0.5rem;">
                            <button type="submit" class="adda-btn adda-btn--primary" data-loading-text="Posting...">Post to group</button>
                        </div>
                    </form>
                </section>
            @elseif ($membership?->isRestricted())
                <x-alert type="error">You are temporarily restricted from posting in this group.</x-alert>
            @endif

            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem; margin-bottom: 1rem;">
                <form method="GET" action="{{ route('groups.show', $group) }}" style="display: flex; gap: 0.5rem;">
                    <input type="hidden" name="tab" value="discussions">
                    <input type="hidden" name="sort" value="{{ $sort }}">
                    <input name="q" type="search" value="{{ $searchQuery }}" class="adda-input" placeholder="Search in group...">
                    <button type="submit" class="adda-btn">Search</button>
                </form>

                <div style="display: flex; gap: 0.4rem;">
                    @foreach (['latest' => 'Latest', 'popular' => 'Popular', 'most_discussed' => 'Most Discussed'] as $sKey => $sLabel)
                        <a href="{{ route('groups.show', ['group' => $group, 'tab' => 'discussions', 'sort' => $sKey]) }}" class="adda-chip {{ $sort === $sKey ? 'adda-chip--accent' : '' }}">
                            {{ $sLabel }}
                        </a>
                    @endforeach
                </div>
            </div>

            @if ($posts->isEmpty())
                <x-empty-state title="No group discussions yet" body="Be the first member to post a discussion." />
            @else
                <div class="adda-timeline">
                    @foreach ($posts as $post)
                        <div style="position: relative;">
                            @if ($post->is_pinned)
                                <div class="adda-hint" style="margin: 0.5rem 0 0 0;"><span class="adda-badge adda-badge--accent">Pinned</span></div>
                            @endif
                            <x-social-post-card
                                :post="$post"
                                :liked-ids="$likedIds"
                                :reposted-ids="$repostedIds"
                                :bookmarked-ids="$bookmarkedIds"
                            />
                            @if ($canModerate)
                                <div style="display: flex; gap: 0.5rem; margin: -0.5rem 0 0.75rem 3.5rem;">
                                    <form method="POST" action="{{ route('groups.posts.pin', [$group, $post]) }}">
                                        @csrf
                                        <button type="submit" class="adda-btn" style="padding: 0.25rem 0.6rem; font-size: 0.78rem;">
                                            {{ $post->is_pinned ? 'Unpin' : 'Pin' }}
                                        </button>
                                    </form>
                                    <form method="POST" action="{{ route('groups.posts.remove', [$group, $post]) }}" data-confirm="Remove this post from the group?">
                                        @csrf
                                        <button type="submit" class="adda-btn" style="padding: 0.25rem 0.6rem; font-size: 0.78rem;">Remove</button>
                                    </form>
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
                {{ $posts->links('components.pagination') }}
            @endif
        @endif
    @elseif ($activeTab === 'members' && $canViewDiscussions)
        @if ($canManage)
            <section class="adda-section">
                <h2 class="adda-section-title">Invite member</h2>
                <form method="POST" action="{{ route('groups.invite', $group) }}" style="display: flex; gap: 0.5rem; max-width: 420px;">
                    @csrf
                    <input name="username" type="text" class="adda-input" placeholder="Username to invite..." required>
                    <button type="submit" class="adda-btn adda-btn--primary">Invite</button>
                </form>
            </section>

            @if ($pendingRequests->isNotEmpty())
                <section class="adda-section">
                    <h2 class="adda-section-title">Join requests ({{ $pendingRequests->count() }})</h2>
                    <ul class="thread-row-list">
                        @foreach ($pendingRequests as $req)
                            <li class="thread-row">
                                <div class="thread-row-main">
                                    <strong>{{ $req->user->name }} ({{ '@'.$req->user->username }})</strong>
                                    @if ($req->message)
                                        <p class="adda-search-excerpt">{{ $req->message }}</p>
                                    @endif
                                </div>
                                <div style="display: flex; gap: 0.5rem;">
                                    <form method="POST" action="{{ route('groups.requests.approve', [$group, $req]) }}">
                                        @csrf
                                        <button type="submit" class="adda-btn adda-btn--primary">Approve</button>
                                    </form>
                                    <form method="POST" action="{{ route('groups.requests.reject', [$group, $req]) }}">
                                        @csrf
                                        <button type="submit" class="adda-btn">Reject</button>
                                    </form>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        @endif

        <ul class="thread-row-list">
            @foreach ($members as $memberRow)
                <li class="thread-row">
                    <div class="thread-row-main">
                        <a href="{{ route('profiles.show', $memberRow->user) }}" class="thread-row-title">{{ $memberRow->user->name }}</a>
                        <span class="adda-feed-handle">{{ '@'.$memberRow->user->username }}</span>
                        <span class="adda-badge">{{ $memberRow->role->label() }}</span>
                        @if ($memberRow->status !== 'active')
                            <span class="adda-badge">{{ ucfirst($memberRow->status) }}</span>
                        @endif
                    </div>

                    <div style="display: flex; flex-wrap: wrap; gap: 0.4rem;">
                        @if ($canManage && $memberRow->user_id !== $group->owner_id)
                            <form method="POST" action="{{ route('groups.members.role', [$group, $memberRow->user]) }}" style="display: flex; gap: 0.35rem;">
                                @csrf
                                @method('PATCH')
                                <select name="role" class="adda-input" style="font-size: 0.82rem;">
                                    @foreach ($groupRoles as $gRole)
                                        @if ($gRole !== \App\Enums\GroupRole::Owner)
                                            <option value="{{ $gRole->value }}" {{ $memberRow->role === $gRole ? 'selected' : '' }}>{{ $gRole->label() }}</option>
                                        @endif
                                    @endforeach
                                </select>
                                <button type="submit" class="adda-btn">Update</button>
                            </form>
                        @endif

                        @if ($canModerate && $memberRow->user_id !== $group->owner_id && $memberRow->user_id !== auth()->id())
                            <form method="POST" action="{{ route('groups.members.moderate', [$group, $memberRow->user]) }}" style="display: flex; gap: 0.35rem;">
                                @csrf
                                <select name="action" class="adda-input" style="font-size: 0.82rem;">
                                    <option value="warn">Warn</option>
                                    <option value="restrict">Restrict</option>
                                    <option value="ban">Ban</option>
                                    <option value="unban">Restore</option>
                                    <option value="remove">Remove</option>
                                </select>
                                <input name="reason" type="text" class="adda-input" placeholder="Reason" required style="max-width: 150px; font-size: 0.82rem;">
                                <button type="submit" class="adda-btn">Apply</button>
                            </form>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>
        {{ $members->links('components.pagination') }}
    @elseif ($activeTab === 'about')
        <section class="adda-section">
            <h2 class="adda-section-title">About {{ $group->name }}</h2>
            <p class="adda-subhead">{{ $group->description ?: 'No description added yet.' }}</p>
            <p class="adda-hint">Visibility: {{ $group->visibility->label() }} · Created {{ $group->created_at->toFormattedDateString() }}</p>
        </section>
    @elseif ($activeTab === 'rules')
        <section class="adda-section">
            <h2 class="adda-section-title">Group rules</h2>
            @if ($group->rules->isEmpty())
                <x-empty-state title="No rules listed" body="Standard OpenTalk community guidelines apply." />
            @else
                <ol style="padding-left: 1.25rem;">
                    @foreach ($group->rules as $rule)
                        <li style="margin-bottom: 0.75rem;">
                            <strong>{{ $rule->title }}</strong>
                            @if ($rule->description)
                                <p class="adda-hint" style="margin: 0.25rem 0 0 0;">{{ $rule->description }}</p>
                            @endif
                        </li>
                    @endforeach
                </ol>
            @endif

            @if ($canManage)
                <form method="POST" action="{{ route('groups.rules.store', $group) }}" class="adda-form" style="margin-top: 1.5rem; max-width: 480px;">
                    @csrf
                    <div class="adda-field">
                        <label class="adda-label" for="rule-title">Add rule title</label>
                        <input id="rule-title" name="title" type="text" class="adda-input" required maxlength="140">
                    </div>
                    <div class="adda-field">
                        <label class="adda-label" for="rule-desc">Details (optional)</label>
                        <textarea id="rule-desc" name="description" rows="2" class="adda-textarea" maxlength="500"></textarea>
                    </div>
                    <button type="submit" class="adda-btn adda-btn--primary">Add rule</button>
                </form>
            @endif
        </section>
    @elseif ($activeTab === 'moderation' && $canModerate)
        <section class="adda-section">
            <h2 class="adda-section-title">Publish announcement</h2>
            <form method="POST" action="{{ route('groups.announcements.store', $group) }}" class="adda-form" style="max-width: 560px;">
                @csrf
                <div class="adda-field">
                    <label class="adda-label" for="ann-title">Title</label>
                    <input id="ann-title" name="title" type="text" class="adda-input" required maxlength="160">
                </div>
                <div class="adda-field">
                    <label class="adda-label" for="ann-body">Announcement</label>
                    <textarea id="ann-body" name="body" rows="3" class="adda-textarea" required maxlength="2000"></textarea>
                </div>
                <button type="submit" class="adda-btn adda-btn--primary">Publish announcement</button>
            </form>
        </section>

        <section class="adda-section">
            <h2 class="adda-section-title">Group moderation log</h2>
            @if ($modLogs->isEmpty())
                <x-empty-state title="No moderation actions yet" body="Group moderation history will appear here." />
            @else
                <ul class="thread-row-list">
                    @foreach ($modLogs as $log)
                        <li class="thread-row">
                            <div class="thread-row-main">
                                <strong>{{ $log->action }}</strong>
                                @if ($log->targetUser)
                                    <span>· target {{ '@'.$log->targetUser->username }}</span>
                                @endif
                                @if ($log->reason)
                                    <p class="adda-search-excerpt">{{ $log->reason }}</p>
                                @endif
                                <div class="thread-row-meta">
                                    <span>by {{ '@'.($log->moderator?->username ?? 'system') }}</span>
                                    <span>·</span>
                                    <span>{{ $log->created_at?->diffForHumans() }}</span>
                                </div>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    @endif
</x-layouts.app>
