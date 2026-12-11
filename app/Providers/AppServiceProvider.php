<?php

namespace App\Providers;

use App\Enums\GroupVisibility;
use App\Models\Category;
use App\Models\Comment;
use App\Models\Community;
use App\Models\Group;
use App\Models\Message;
use App\Models\ModerationLog;
use App\Models\Post;
use App\Models\Report;
use App\Models\Thread;
use App\Models\User;
use App\Policies\CategoryPolicy;
use App\Policies\CommentPolicy;
use App\Policies\GroupPolicy;
use App\Policies\MessagePolicy;
use App\Policies\ModerationLogPolicy;
use App\Policies\PostPolicy;
use App\Policies\ReportPolicy;
use App\Policies\ThreadPolicy;
use App\Policies\UserPolicy;
use App\Services\HashtagService;
use App\Services\SettingService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureRateLimiting();
        $this->configurePolicies();
        $this->configureGates();
        $this->configureViewComposers();
    }

    private function configureViewComposers(): void
    {
        View::composer(['components.layouts.app', 'auth.login'], function ($view): void {
            $settings = app(SettingService::class);

            $view->with('siteName', $settings->siteName());
            $view->with('siteTagline', $settings->siteTagline());
            $view->with('registrationEnabled', $settings->registrationEnabled());
        });

        View::composer('components.layouts.app', function ($view): void {
            $user = auth()->user();
            $user?->loadMissing('profile');
            $themeCookie = request()->cookie('adda_theme');
            $activeTheme = $user?->preferences?->theme
                ?? (in_array($themeCookie, ['dark', 'light', 'system'], true) ? $themeCookie : 'dark');

            $unreadNotificationsCount = $user ? $user->unreadNotifications()->count() : 0;

            $unreadMessagesCount = 0;
            if ($user && Schema::hasTable('messages')) {
                $unreadMessagesCount = Message::query()
                    ->where('sender_id', '!=', $user->id)
                    ->whereNull('read_at')
                    ->whereHas('conversation.memberships', fn ($q) => $q->where('user_id', $user->id))
                    ->count();
            }

            $trendingHashtags = Schema::hasTable('hashtags')
                ? app(HashtagService::class)->trending(5)
                : collect();

            $followedIds = $user && Schema::hasTable('user_followers')
                ? $user->following()->pluck('users.id')->all()
                : [];
            $blockedIds = $user && Schema::hasTable('blocked_users')
                ? $user->allBlockedUserIds()
                : [];

            $suggestedUsers = User::query()
                ->with('profile')
                ->where('is_active', true)
                ->where('is_permanently_suspended', false)
                ->whereDoesntHave('privacySettings', fn ($q) => $q->where('profile_visibility', 'private'))
                ->when($user, fn ($q) => $q->whereKeyNot($user->id))
                ->when(! empty($followedIds), fn ($q) => $q->whereNotIn('id', $followedIds))
                ->when(! empty($blockedIds), fn ($q) => $q->whereNotIn('id', $blockedIds))
                ->latest('created_at')
                ->limit(3)
                ->get();

            $recommendedCommunities = Schema::hasTable('communities')
                ? Community::query()
                    ->where('is_active', true)
                    ->orderByDesc('members_count')
                    ->orderByDesc('posts_count')
                    ->limit(4)
                    ->get()
                : collect();

            $recommendedGroups = Schema::hasTable('groups')
                ? Group::query()
                    ->where('visibility', GroupVisibility::Public->value)
                    ->where('is_archived', false)
                    ->orderByDesc('members_count')
                    ->limit(4)
                    ->get()
                : collect();

            $popularDiscussions = Thread::query()
                ->with(['category', 'author', 'openingPost'])
                ->where('is_hidden', false)
                ->whereHas('category', fn ($q) => $q->where('is_active', true))
                ->whereHas('author', fn ($q) => $q->where('is_active', true))
                ->whereDoesntHave('author.privacySettings', fn ($q) => $q->where('is_private', true)->orWhere('profile_visibility', '!=', 'public'))
                ->when(! empty($blockedIds), fn ($q) => $q->whereNotIn('user_id', $blockedIds))
                ->orderByDesc('is_pinned')
                ->orderByDesc('last_posted_at')
                ->limit(4)
                ->get();

            $view->with([
                'activeTheme' => $activeTheme,
                'unreadNotificationsCount' => $unreadNotificationsCount,
                'unreadMessagesCount' => $unreadMessagesCount,
                'trendingHashtags' => $trendingHashtags,
                'suggestedUsers' => $suggestedUsers,
                'recommendedCommunities' => $recommendedCommunities,
                'recommendedGroups' => $recommendedGroups,
                'popularDiscussions' => $popularDiscussions,
            ]);
        });
    }

    private function configurePolicies(): void
    {
        Gate::policy(Category::class, CategoryPolicy::class);
        Gate::policy(Group::class, GroupPolicy::class);
        Gate::policy(Message::class, MessagePolicy::class);
        Gate::policy(Thread::class, ThreadPolicy::class);
        Gate::policy(Post::class, PostPolicy::class);
        Gate::policy(Comment::class, CommentPolicy::class);
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(Report::class, ReportPolicy::class);
        Gate::policy(ModerationLog::class, ModerationLogPolicy::class);
    }

    private function configureRateLimiting(): void
    {
        RateLimiter::for('posting', function (Request $request) {
            return Limit::perMinute(10)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('voting', function (Request $request) {
            return Limit::perMinute(30)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('reporting', function (Request $request) {
            return Limit::perMinute(5)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('search', function (Request $request) {
            return Limit::perMinute(30)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('moderation', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });
    }

    private function configureGates(): void
    {
        Gate::define('access-moderation', fn (User $user): bool => $user->isModerator() || $user->isAdmin());
        Gate::define('access-admin', fn (User $user): bool => $user->isAdmin());
        Gate::define('participate', fn (User $user): bool => ! $user->isSuspended());
    }
}
