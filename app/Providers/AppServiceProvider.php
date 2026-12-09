<?php

namespace App\Providers;

use App\Models\Category;
use App\Models\Comment;
use App\Models\ModerationLog;
use App\Models\Post;
use App\Models\Report;
use App\Models\Thread;
use App\Models\User;
use App\Policies\CategoryPolicy;
use App\Policies\CommentPolicy;
use App\Policies\ModerationLogPolicy;
use App\Policies\PostPolicy;
use App\Policies\ReportPolicy;
use App\Policies\ThreadPolicy;
use App\Policies\UserPolicy;
use App\Services\SettingService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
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
    }

    private function configurePolicies(): void
    {
        Gate::policy(Category::class, CategoryPolicy::class);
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
