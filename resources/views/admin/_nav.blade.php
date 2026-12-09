<nav class="adda-sort-links" aria-label="Admin sections" style="margin-bottom: 1.75rem;">
    <a href="{{ route('admin.index') }}" class="adda-sort-link" aria-current="{{ request()->routeIs('admin.index') ? 'true' : 'false' }}">
        Overview
    </a>
    <a href="{{ route('admin.categories') }}" class="adda-sort-link" aria-current="{{ request()->routeIs('admin.categories') ? 'true' : 'false' }}">
        Categories
    </a>
    <a href="{{ route('admin.users') }}" class="adda-sort-link" aria-current="{{ request()->routeIs('admin.users') ? 'true' : 'false' }}">
        Users &amp; Roles
    </a>
    <a href="{{ route('admin.settings') }}" class="adda-sort-link" aria-current="{{ request()->routeIs('admin.settings') ? 'true' : 'false' }}">
        Settings
    </a>
    <a href="{{ route('admin.audit-logs') }}" class="adda-sort-link" aria-current="{{ request()->routeIs('admin.audit-logs') ? 'true' : 'false' }}">
        Audit Logs
    </a>
</nav>
