<x-layouts.app title="Admin" :hide-right-rail="true">
    <p class="adda-kicker">{{ config('app.name', 'OpenTalk') }} · Administration</p>
    <h1 class="adda-headline">Admin panel</h1>
    <p class="adda-subhead">Monitor platform metrics, manage users, roles, categories, communities, groups, and audit logs.</p>

    @include('admin._nav')

    <div class="adda-stats-grid" aria-label="Platform statistics">
        <div class="adda-stat">
            <span class="adda-stat-value">{{ $stats['users'] }}</span>
            <span class="adda-stat-label">Total users</span>
        </div>
        <div class="adda-stat">
            <span class="adda-stat-value">{{ $stats['active_users'] }}</span>
            <span class="adda-stat-label">Active users</span>
        </div>
        <div class="adda-stat">
            <span class="adda-stat-value">{{ $stats['suspended_users'] }}</span>
            <span class="adda-stat-label">Suspended users</span>
        </div>
        <div class="adda-stat">
            <span class="adda-stat-value">{{ $stats['posts'] }}</span>
            <span class="adda-stat-label">Posts</span>
        </div>
        <div class="adda-stat">
            <span class="adda-stat-value">{{ $stats['comments'] }}</span>
            <span class="adda-stat-label">Comments</span>
        </div>
        <div class="adda-stat">
            <span class="adda-stat-value">{{ $stats['groups'] }}</span>
            <span class="adda-stat-label">Groups</span>
        </div>
        <div class="adda-stat">
            <span class="adda-stat-value">{{ $stats['communities'] }}</span>
            <span class="adda-stat-label">Communities</span>
        </div>
        <div class="adda-stat">
            <span class="adda-stat-value">{{ $stats['categories'] }}</span>
            <span class="adda-stat-label">Categories</span>
        </div>
        <div class="adda-stat">
            <span class="adda-stat-value">{{ $stats['threads'] }}</span>
            <span class="adda-stat-label">Threads</span>
        </div>
        <div class="adda-stat">
            <span class="adda-stat-value">{{ $stats['open_reports'] }}</span>
            <span class="adda-stat-label">Pending reports</span>
        </div>
        <div class="adda-stat">
            <span class="adda-stat-value">{{ $stats['audit_logs'] }}</span>
            <span class="adda-stat-label">Audit entries</span>
        </div>
    </div>
</x-layouts.app>
