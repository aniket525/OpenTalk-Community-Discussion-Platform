<?php

namespace App\Http\Controllers;

use App\Enums\ModerationAction;
use App\Enums\ReportStatus;
use App\Enums\UserRole;
use App\Http\Requests\Admin\StoreCategoryRequest;
use App\Http\Requests\Admin\UpdateCategoryRequest;
use App\Http\Requests\Admin\UpdateSettingsRequest;
use App\Http\Requests\Admin\UpdateUserRoleRequest;
use App\Models\Category;
use App\Models\Comment;
use App\Models\Community;
use App\Models\Group;
use App\Models\ModerationLog;
use App\Models\Post;
use App\Models\Report;
use App\Models\Thread;
use App\Models\User;
use App\Services\AdminService;
use App\Services\ModerationService;
use App\Services\SettingService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AdminController extends Controller
{
    public function index(): View
    {
        return view('admin.index', [
            'stats' => [
                'users' => User::query()->count(),
                'active_users' => User::query()->where('is_active', true)->where('is_permanently_suspended', false)->count(),
                'suspended_users' => User::query()
                    ->where(function ($q): void {
                        $q->where('is_permanently_suspended', true)
                            ->orWhere('suspended_until', '>', now());
                    })->count(),
                'categories' => Category::query()->count(),
                'communities' => Community::query()->count(),
                'groups' => Group::query()->count(),
                'threads' => Thread::query()->count(),
                'posts' => Post::query()->count(),
                'comments' => Comment::query()->count(),
                'open_reports' => Report::query()->where('status', ReportStatus::Open)->count(),
                'audit_logs' => ModerationLog::query()->count(),
            ],
        ]);
    }

    public function categories(): View
    {
        $categories = Category::query()
            ->withCount('threads')
            ->with('moderators')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $staffUsers = User::query()
            ->whereIn('role', [UserRole::Moderator->value, UserRole::Admin->value])
            ->orderBy('name')
            ->get();

        return view('admin.categories', [
            'categories' => $categories,
            'staffUsers' => $staffUsers,
        ]);
    }

    public function storeCategory(StoreCategoryRequest $request, AdminService $adminService): RedirectResponse
    {
        $validated = $request->validated();
        $moderatorIds = array_map('intval', $validated['moderator_ids'] ?? []);

        $adminService->createCategory($validated, $request->user(), $moderatorIds);

        return redirect()
            ->route('admin.categories')
            ->with('status', 'Category created.');
    }

    public function updateCategory(UpdateCategoryRequest $request, Category $category, AdminService $adminService): RedirectResponse
    {
        $validated = $request->validated();
        $moderatorIds = array_map('intval', $validated['moderator_ids'] ?? []);

        $adminService->updateCategory($category, $validated, $request->user(), $moderatorIds);

        return redirect()
            ->route('admin.categories')
            ->with('status', 'Category updated.');
    }

    public function users(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $roleFilter = $request->query('role', '');

        $users = User::query()
            ->when($search !== '', function ($q) use ($search): void {
                $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
                $pattern = '%'.$escaped.'%';
                $q->where(function ($sub) use ($pattern): void {
                    $sub->where('name', 'like', $pattern)
                        ->orWhere('username', 'like', $pattern)
                        ->orWhere('email', 'like', $pattern);
                });
            })
            ->when(in_array($roleFilter, UserRole::values(), true), fn ($q) => $q->where('role', $roleFilter))
            ->withCount(['threads', 'posts'])
            ->with('moderatedCategories')
            ->orderByDesc('created_at')
            ->paginate(15)
            ->withQueryString();

        return view('admin.users', [
            'users' => $users,
            'search' => $search,
            'roleFilter' => $roleFilter,
            'roles' => UserRole::cases(),
        ]);
    }

    public function updateUserRole(UpdateUserRoleRequest $request, User $user, AdminService $adminService): RedirectResponse
    {
        $nextRole = UserRole::from($request->validated('role'));

        $adminService->updateUserRole($request->user(), $user, $nextRole);

        return redirect()
            ->route('admin.users')
            ->with('status', "Updated @{$user->username} role to {$nextRole->label()}.");
    }

    public function restoreUser(Request $request, User $user, ModerationService $moderation): RedirectResponse
    {
        $moderation->restoreAccount($request->user(), $user, $request->input('reason'));

        return redirect()
            ->route('admin.users')
            ->with('status', "Restored account @{$user->username}.");
    }

    public function settings(SettingService $settingService): View
    {
        return view('admin.settings', [
            'settings' => $settingService->all(),
        ]);
    }

    public function updateSettings(UpdateSettingsRequest $request, SettingService $settingService): RedirectResponse
    {
        $validated = $request->validated();

        $settingService->updateMany([
            'site_name' => $validated['site_name'],
            'site_tagline' => $validated['site_tagline'],
            'registration_enabled' => $validated['registration_enabled'],
            'threads_per_page' => (string) $validated['threads_per_page'],
            'posting_guidelines' => $validated['posting_guidelines'] ?? '',
        ]);

        return redirect()
            ->route('admin.settings')
            ->with('status', 'Settings saved.');
    }

    public function auditLogs(Request $request): View
    {
        $this->authorize('viewAny', ModerationLog::class);

        $moderatorId = $request->integer('moderator');
        $action = (string) $request->query('action', '');
        $dateFrom = $request->query('date_from');
        $dateTo = $request->query('date_to');

        $logs = ModerationLog::query()
            ->when($moderatorId > 0, fn ($q) => $q->where('moderator_id', $moderatorId))
            ->when(in_array($action, ModerationAction::values(), true), fn ($q) => $q->where('action', $action))
            ->when($dateFrom, fn ($q) => $q->whereDate('created_at', '>=', $dateFrom))
            ->when($dateTo, fn ($q) => $q->whereDate('created_at', '<=', $dateTo))
            ->with(['moderator', 'category'])
            ->latest('created_at')
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        $moderators = User::query()
            ->whereIn('role', [UserRole::Moderator->value, UserRole::Admin->value, UserRole::SuperAdmin->value])
            ->orderBy('name')
            ->get();

        return view('admin.audit-logs', [
            'logs' => $logs,
            'moderators' => $moderators,
            'actions' => ModerationAction::cases(),
            'filters' => [
                'moderator' => $moderatorId,
                'action' => $action,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
            ],
        ]);
    }
}
