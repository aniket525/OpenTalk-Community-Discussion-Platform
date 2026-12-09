<x-layouts.app title="Admin">
    <p class="adda-kicker">{{ config('app.name', 'Adda') }} · Administration</p>
    <h1 class="adda-headline">Admin panel</h1>
    <p class="adda-subhead">Manage categories, user roles, platform settings, and moderation audit logs.</p>

    @include('admin._nav')

    <div class="adda-stats-grid" aria-label="Platform statistics">
        <div class="adda-stat">
            <span class="adda-stat-value">{{ $stats['users'] }}</span>
            <span class="adda-stat-label">Users</span>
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
