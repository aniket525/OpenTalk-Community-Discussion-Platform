<?php

namespace App\Http\Controllers;

use App\Enums\ReportStatus;
use App\Http\Requests\Moderation\ModerationReasonRequest;
use App\Http\Requests\Moderation\ResolveReportRequest;
use App\Http\Requests\Moderation\SuspendUserRequest;
use App\Models\Category;
use App\Models\Comment;
use App\Models\ModerationLog;
use App\Models\Post;
use App\Models\Report;
use App\Models\Thread;
use App\Models\User;
use App\Services\ModerationService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ModerationController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', Report::class);

        $user = $request->user();
        $allowedCategories = $user->isAdmin()
            ? Category::query()->orderBy('sort_order')->orderBy('name')->get()
            : $user->moderatedCategories()->orderBy('sort_order')->orderBy('name')->get();

        $allowedCategoryIds = $allowedCategories->pluck('id')->all();

        $selectedCategorySlug = $request->query('category');
        $selectedCategory = null;

        if ($selectedCategorySlug) {
            $selectedCategory = Category::query()->where('slug', $selectedCategorySlug)->firstOrFail();

            if (! in_array($selectedCategory->id, $allowedCategoryIds, true)) {
                abort(403, 'You are not assigned to moderate this category.');
            }
        }

        $statusFilter = $request->query('status', 'open');
        if (! in_array($statusFilter, ['open', 'resolved', 'dismissed', 'all'], true)) {
            $statusFilter = 'open';
        }

        $reportsQuery = Report::query()
            ->when(
                $selectedCategory !== null,
                fn ($q) => $q->where('category_id', $selectedCategory->id),
                function ($q) use ($user, $allowedCategoryIds): void {
                    if ($user->isAdmin()) {
                        return;
                    }
                    $q->where(function ($sub) use ($allowedCategoryIds): void {
                        $sub->whereIn('category_id', $allowedCategoryIds === [] ? [-1] : $allowedCategoryIds)
                            ->orWhereNull('category_id');
                    });
                }
            )
            ->when($statusFilter !== 'all', fn ($q) => $q->where('status', $statusFilter))
            ->with(['reporter', 'resolver', 'category', 'reportable'])
            ->latest('created_at')
            ->latest('id');

        $reports = $reportsQuery->paginate(15)->withQueryString();

        $recentLogs = ModerationLog::query()
            ->when(! $user->isAdmin(), function ($q) use ($allowedCategoryIds): void {
                $q->where(function ($sub) use ($allowedCategoryIds): void {
                    $sub->whereIn('category_id', $allowedCategoryIds === [] ? [-1] : $allowedCategoryIds)
                        ->orWhereNull('category_id');
                });
            })
            ->with(['moderator', 'category'])
            ->latest('created_at')
            ->latest('id')
            ->limit(10)
            ->get();

        return view('moderation.index', [
            'allowedCategories' => $allowedCategories,
            'selectedCategory' => $selectedCategory,
            'statusFilter' => $statusFilter,
            'reports' => $reports,
            'recentLogs' => $recentLogs,
        ]);
    }

    public function togglePin(ModerationReasonRequest $request, Thread $thread, ModerationService $service): RedirectResponse
    {
        $this->authorize('moderate', $thread);

        $updated = $service->togglePin($request->user(), $thread, $request->validated('reason'));

        return back()->with('status', $updated->is_pinned ? 'Thread pinned.' : 'Thread unpinned.');
    }

    public function toggleLock(ModerationReasonRequest $request, Thread $thread, ModerationService $service): RedirectResponse
    {
        $this->authorize('moderate', $thread);

        $updated = $service->toggleLock($request->user(), $thread, $request->validated('reason'));

        return back()->with('status', $updated->is_locked ? 'Thread locked.' : 'Thread unlocked.');
    }

    public function hideThread(ModerationReasonRequest $request, Thread $thread, ModerationService $service): RedirectResponse
    {
        $this->authorize('moderate', $thread);

        $service->setThreadVisibility($request->user(), $thread, true, $request->validated('reason'));

        return back()->with('status', 'Thread hidden.');
    }

    public function restoreThread(ModerationReasonRequest $request, Thread $thread, ModerationService $service): RedirectResponse
    {
        $this->authorize('moderate', $thread);

        $service->setThreadVisibility($request->user(), $thread, false, $request->validated('reason'));

        return back()->with('status', 'Thread restored.');
    }

    public function hidePost(ModerationReasonRequest $request, Post $post, ModerationService $service): RedirectResponse
    {
        $post->loadMissing('thread');
        $this->authorize('moderate', $post);

        $service->setPostVisibility($request->user(), $post, true, $request->validated('reason'));

        return back()->with('status', 'Post hidden.');
    }

    public function restorePost(ModerationReasonRequest $request, Post $post, ModerationService $service): RedirectResponse
    {
        $post->loadMissing('thread');
        $this->authorize('moderate', $post);

        $service->setPostVisibility($request->user(), $post, false, $request->validated('reason'));

        return back()->with('status', 'Post restored.');
    }

    public function hideComment(ModerationReasonRequest $request, Comment $comment, ModerationService $service): RedirectResponse
    {
        $comment->loadMissing('post.thread');
        $this->authorize('moderate', $comment);

        $service->setCommentVisibility($request->user(), $comment, true, $request->validated('reason'));

        return back()->with('status', 'Comment hidden.');
    }

    public function restoreComment(ModerationReasonRequest $request, Comment $comment, ModerationService $service): RedirectResponse
    {
        $comment->loadMissing('post.thread');
        $this->authorize('moderate', $comment);

        $service->setCommentVisibility($request->user(), $comment, false, $request->validated('reason'));

        return back()->with('status', 'Comment restored.');
    }

    public function resolveReport(ResolveReportRequest $request, Report $report, ModerationService $service): RedirectResponse
    {
        $this->authorize('resolve', $report);

        $status = ReportStatus::from($request->validated('status'));
        $service->resolveReport($request->user(), $report, $status, $request->validated('resolution_note'));

        return back()->with('status', 'Report marked as '.strtolower($status->label()).'.');
    }

    public function suspendUser(SuspendUserRequest $request, User $user, ModerationService $service): RedirectResponse
    {
        $category = $request->filled('category_id')
            ? Category::query()->findOrFail($request->integer('category_id'))
            : null;

        $this->authorize('suspend', [$user, $category]);

        $service->suspendUser(
            actor: $request->user(),
            target: $user,
            duration: $request->validated('duration'),
            reason: $request->validated('reason'),
            category: $category,
        );

        return back()->with('status', "Member @{$user->username} suspended.");
    }

    public function unsuspendUser(ModerationReasonRequest $request, User $user, ModerationService $service): RedirectResponse
    {
        $category = $request->filled('category_id')
            ? Category::query()->findOrFail($request->integer('category_id'))
            : null;

        $this->authorize('unsuspend', [$user, $category]);

        $service->unsuspendUser(
            actor: $request->user(),
            target: $user,
            reason: $request->validated('reason'),
            category: $category,
        );

        return back()->with('status', "Member @{$user->username} unsuspended.");
    }

    public function warnUser(Request $request, User $user, ModerationService $service): RedirectResponse
    {
        $this->authorize('warn', $user);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $service->warnUser($request->user(), $user, $validated['reason']);

        return back()->with('status', "Warning issued to @{$user->username}.");
    }
}
