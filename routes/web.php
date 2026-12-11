<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\BookmarkController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CommentController;
use App\Http\Controllers\CommunityController;
use App\Http\Controllers\ExploreController;
use App\Http\Controllers\FollowController;
use App\Http\Controllers\GroupController;
use App\Http\Controllers\GroupModerationController;
use App\Http\Controllers\HashtagController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\ModerationController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\PostController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SocialAuthController;
use App\Http\Controllers\SocialPostController;
use App\Http\Controllers\ThemeController;
use App\Http\Controllers\ThreadController;
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class, 'index'])->name('home');
Route::post('/theme', ThemeController::class)->name('theme.update');
Route::get('/categories/{category:slug}', [CategoryController::class, 'show'])->name('categories.show');
Route::get('/explore', [ExploreController::class, 'index'])->name('explore.index');
Route::get('/communities', [CommunityController::class, 'index'])->name('communities.index');
Route::get('/communities/{community:slug}', [CommunityController::class, 'show'])->name('communities.show');
Route::get('/groups', [GroupController::class, 'index'])->name('groups.index');
Route::get('/groups/create', [GroupController::class, 'create'])->middleware(['auth', 'not.suspended'])->name('groups.create');
Route::get('/groups/{group:slug}', [GroupController::class, 'show'])->name('groups.show');
Route::get('/search', [SearchController::class, 'index'])
    ->middleware('throttle:search')
    ->name('search.index');
Route::get('/u/{user:username}', [ProfileController::class, 'show'])->name('profiles.show');
Route::get('/u/{user:username}/followers', [FollowController::class, 'followers'])->name('follows.followers');
Route::get('/u/{user:username}/following', [FollowController::class, 'following'])->name('follows.following');
Route::get('/hashtag/{hashtag}', [HashtagController::class, 'show'])->name('hashtags.show');
Route::get('/feed/posts/{post}', [SocialPostController::class, 'show'])->name('social.posts.show');
Route::get('/media/{postMedia}', [MediaController::class, 'show'])->name('media.show');

Route::middleware(['auth', 'not.suspended'])->group(function () {
    Route::post('/u/{user:username}/follow', [FollowController::class, 'toggle'])
        ->middleware('throttle:voting')
        ->name('follows.toggle');
    Route::get('/follows/requests', [FollowController::class, 'requests'])->name('follows.requests');
    Route::post('/follows/requests/{follower}/approve', [FollowController::class, 'approve'])->name('follows.approve');
    Route::post('/follows/requests/{follower}/reject', [FollowController::class, 'reject'])->name('follows.reject');
    Route::post('/feed/posts', [SocialPostController::class, 'store'])
        ->middleware('throttle:posting')
        ->name('social.posts.store');
    Route::get('/feed/posts/{post}/edit', [SocialPostController::class, 'edit'])->name('social.posts.edit');
    Route::put('/feed/posts/{post}', [SocialPostController::class, 'update'])->name('social.posts.update');
    Route::delete('/feed/posts/{post}', [SocialPostController::class, 'destroy'])->name('social.posts.destroy');
    Route::post('/feed/posts/{post}/reply', [SocialPostController::class, 'reply'])
        ->middleware('throttle:posting')
        ->name('social.posts.reply');
    Route::post('/feed/posts/{post}/like', [SocialPostController::class, 'toggleLike'])
        ->middleware('throttle:voting')
        ->name('social.posts.like');
    Route::post('/feed/posts/{post}/repost', [SocialPostController::class, 'toggleRepost'])
        ->middleware('throttle:voting')
        ->name('social.posts.repost');
    Route::post('/feed/posts/{post}/bookmark', [SocialPostController::class, 'toggleBookmark'])
        ->middleware('throttle:voting')
        ->name('social.posts.bookmark');

    Route::post('/hashtag/{hashtag}/follow', [HashtagController::class, 'toggleFollow'])
        ->middleware('throttle:voting')
        ->name('hashtags.follow');

    Route::post('/communities/{community:slug}/join', [CommunityController::class, 'toggleMembership'])
        ->middleware('throttle:voting')
        ->name('communities.join');

    Route::post('/groups', [GroupController::class, 'store'])
        ->middleware('throttle:posting')
        ->name('groups.store');
    Route::get('/groups/{group:slug}/edit', [GroupController::class, 'edit'])->name('groups.edit');
    Route::put('/groups/{group:slug}', [GroupController::class, 'update'])->name('groups.update');
    Route::delete('/groups/{group:slug}', [GroupController::class, 'destroy'])->name('groups.destroy');
    Route::post('/groups/{group:slug}/join', [GroupController::class, 'join'])
        ->middleware('throttle:voting')
        ->name('groups.join');
    Route::post('/groups/{group:slug}/leave', [GroupController::class, 'leave'])->name('groups.leave');
    Route::post('/group-invitations/{invitation}/respond', [GroupController::class, 'respondInvite'])->name('groups.invitations.respond');

    Route::post('/groups/{group:slug}/requests/{joinRequest}/approve', [GroupModerationController::class, 'approveRequest'])->name('groups.requests.approve');
    Route::post('/groups/{group:slug}/requests/{joinRequest}/reject', [GroupModerationController::class, 'rejectRequest'])->name('groups.requests.reject');
    Route::post('/groups/{group:slug}/invite', [GroupModerationController::class, 'invite'])->name('groups.invite');
    Route::patch('/groups/{group:slug}/members/{user}/role', [GroupModerationController::class, 'assignRole'])->name('groups.members.role');
    Route::post('/groups/{group:slug}/members/{user}/moderate', [GroupModerationController::class, 'moderateMember'])->name('groups.members.moderate');
    Route::post('/groups/{group:slug}/announcements', [GroupModerationController::class, 'storeAnnouncement'])->name('groups.announcements.store');
    Route::post('/groups/{group:slug}/rules', [GroupModerationController::class, 'storeRule'])->name('groups.rules.store');
    Route::post('/groups/{group:slug}/posts/{post}/pin', [GroupModerationController::class, 'togglePinPost'])->name('groups.posts.pin');
    Route::post('/groups/{group:slug}/posts/{post}/remove', [GroupModerationController::class, 'removePost'])->name('groups.posts.remove');
    Route::get('/threads/create', [ThreadController::class, 'create'])->name('threads.create');
    Route::post('/threads', [ThreadController::class, 'store'])
        ->middleware('throttle:posting')
        ->name('threads.store');
    Route::get('/threads/{thread:slug}/edit', [ThreadController::class, 'edit'])->name('threads.edit');
    Route::put('/threads/{thread:slug}', [ThreadController::class, 'update'])->name('threads.update');
    Route::delete('/threads/{thread:slug}', [ThreadController::class, 'destroy'])->name('threads.destroy');

    Route::post('/threads/{thread:slug}/posts', [PostController::class, 'store'])
        ->middleware('throttle:posting')
        ->name('posts.store');
    Route::get('/posts/{post}/edit', [PostController::class, 'edit'])->name('posts.edit');
    Route::put('/posts/{post}', [PostController::class, 'update'])->name('posts.update');
    Route::delete('/posts/{post}', [PostController::class, 'destroy'])->name('posts.destroy');

    Route::post('/posts/{post}/comments', [CommentController::class, 'store'])
        ->middleware('throttle:posting')
        ->name('comments.store');
    Route::post('/comments/{comment}/vote', [CommentController::class, 'vote'])
        ->middleware('throttle:voting')
        ->name('comments.vote');
    Route::get('/comments/{comment}/edit', [CommentController::class, 'edit'])->name('comments.edit');
    Route::put('/comments/{comment}', [CommentController::class, 'update'])->name('comments.update');
    Route::delete('/comments/{comment}', [CommentController::class, 'destroy'])->name('comments.destroy');

    Route::get('/reports/create', [ReportController::class, 'create'])->name('reports.create');
    Route::post('/reports', [ReportController::class, 'store'])
        ->middleware('throttle:reporting')
        ->name('reports.store');

    Route::post('/messages/start', [MessageController::class, 'start'])
        ->middleware('throttle:posting')
        ->name('messages.start');
    Route::post('/messages/{conversation}', [MessageController::class, 'store'])
        ->middleware('throttle:posting')
        ->name('messages.store');
    Route::delete('/messages/items/{message}', [MessageController::class, 'destroy'])
        ->name('messages.destroy');
});

Route::get('/threads/{thread:slug}', [ThreadController::class, 'show'])->name('threads.show');
Route::redirect('/email/verify', '/')->name('verification.notice');

Route::middleware('guest')->group(function () {
    Route::get('/auth/google/redirect', [SocialAuthController::class, 'redirectToGoogle'])->name('auth.google.redirect');
    Route::get('/auth/google/callback', [SocialAuthController::class, 'handleGoogleCallback'])->name('auth.google.callback');
});

Route::middleware(['auth'])->group(function () {
    Route::get('/onboarding/profile', [OnboardingController::class, 'show'])->name('onboarding.profile');
    Route::post('/onboarding/profile', [OnboardingController::class, 'store'])->name('onboarding.profile.store');

    Route::get('/account', [AccountController::class, 'show'])->name('account.show');
    Route::delete('/account/sessions/{sessionId}', [AccountController::class, 'revokeSession'])->name('account.sessions.revoke');
    Route::post('/account/logout-other-devices', [AccountController::class, 'logoutOtherDevices'])->name('account.sessions.logout-others');
    Route::post('/account/deactivate', [AccountController::class, 'deactivate'])->name('account.deactivate');
    Route::post('/account/delete-request', [AccountController::class, 'requestDeletion'])->name('account.delete-request');

    Route::get('/u/{user:username}/edit', [ProfileController::class, 'edit'])->name('profiles.edit');
    Route::put('/u/{user:username}', [ProfileController::class, 'update'])->name('profiles.update');

    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
    Route::get('/notifications/{notification}', [NotificationController::class, 'visit'])->name('notifications.visit');
    Route::patch('/notifications/{notification}/read', [NotificationController::class, 'markAsRead'])->name('notifications.read');

    Route::get('/messages', [MessageController::class, 'index'])->name('messages.index');
    Route::get('/messages/{conversation}', [MessageController::class, 'show'])->name('messages.show');

    Route::get('/bookmarks', [BookmarkController::class, 'index'])->name('bookmarks.index');

    Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');
    Route::put('/settings/privacy', [SettingsController::class, 'updatePrivacy'])->name('settings.privacy.update');
    Route::put('/settings/notifications', [SettingsController::class, 'updateNotifications'])->name('settings.notifications.update');
    Route::put('/settings/appearance', [SettingsController::class, 'updateAppearance'])->name('settings.appearance.update');
    Route::post('/settings/muted-words', [SettingsController::class, 'addMutedWord'])->name('settings.muted-words.store');
    Route::delete('/settings/muted-words/{mutedWord}', [SettingsController::class, 'removeMutedWord'])->name('settings.muted-words.destroy');
    Route::post('/settings/blocked-users', [SettingsController::class, 'blockUser'])->name('settings.blocked.store');
    Route::delete('/settings/blocked-users/{user}', [SettingsController::class, 'unblockUser'])->name('settings.blocked.destroy');

    Route::middleware(['role:moderator,admin', 'not.suspended'])->group(function () {
        Route::get('/moderation', [ModerationController::class, 'index'])->name('moderation.index');

        Route::middleware('throttle:moderation')->group(function () {
            Route::post('/moderation/threads/{thread:slug}/pin', [ModerationController::class, 'togglePin'])->name('moderation.threads.pin');
            Route::post('/moderation/threads/{thread:slug}/lock', [ModerationController::class, 'toggleLock'])->name('moderation.threads.lock');
            Route::post('/moderation/threads/{thread:slug}/hide', [ModerationController::class, 'hideThread'])->name('moderation.threads.hide');
            Route::post('/moderation/threads/{thread:slug}/restore', [ModerationController::class, 'restoreThread'])->name('moderation.threads.restore');

            Route::post('/moderation/posts/{post}/hide', [ModerationController::class, 'hidePost'])->name('moderation.posts.hide');
            Route::post('/moderation/posts/{post}/restore', [ModerationController::class, 'restorePost'])->name('moderation.posts.restore');

            Route::post('/moderation/comments/{comment}/hide', [ModerationController::class, 'hideComment'])->name('moderation.comments.hide');
            Route::post('/moderation/comments/{comment}/restore', [ModerationController::class, 'restoreComment'])->name('moderation.comments.restore');

            Route::post('/moderation/reports/{report}/resolve', [ModerationController::class, 'resolveReport'])->name('moderation.reports.resolve');

            Route::post('/moderation/users/{user}/suspend', [ModerationController::class, 'suspendUser'])->name('moderation.users.suspend');
            Route::post('/moderation/users/{user}/unsuspend', [ModerationController::class, 'unsuspendUser'])->name('moderation.users.unsuspend');
            Route::post('/moderation/users/{user}/warn', [ModerationController::class, 'warnUser'])->name('moderation.users.warn');
        });
    });

    Route::middleware(['role:admin'])->prefix('admin')->name('admin.')->group(function () {
        Route::get('/', [AdminController::class, 'index'])->name('index');
        Route::get('/categories', [AdminController::class, 'categories'])->name('categories');
        Route::post('/categories', [AdminController::class, 'storeCategory'])->name('categories.store');
        Route::put('/categories/{category}', [AdminController::class, 'updateCategory'])->name('categories.update');

        Route::get('/users', [AdminController::class, 'users'])->name('users');
        Route::patch('/users/{user}/role', [AdminController::class, 'updateUserRole'])->name('users.role');
        Route::post('/users/{user}/restore', [AdminController::class, 'restoreUser'])->name('users.restore');

        Route::get('/settings', [AdminController::class, 'settings'])->name('settings');
        Route::put('/settings', [AdminController::class, 'updateSettings'])->name('settings.update');

        Route::get('/audit-logs', [AdminController::class, 'auditLogs'])->name('audit-logs');
    });
});
