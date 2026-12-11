<?php

use App\Enums\GroupRole;
use App\Enums\GroupVisibility;
use App\Enums\ProfileRoleKey;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Community;
use App\Models\Conversation;
use App\Models\Group;
use App\Models\Hashtag;
use App\Models\Post;
use App\Models\User;
use App\Models\UserSession;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Schema;

test('social platform schema tables and backfilled communities exist', function () {
    foreach ([
        'user_profiles',
        'profile_roles',
        'user_interests',
        'user_skills',
        'profile_privacy_settings',
        'communities',
        'community_members',
        'groups',
        'group_members',
        'group_join_requests',
        'group_invitations',
        'group_announcements',
        'group_rules',
        'group_moderation_logs',
        'post_media',
        'user_followers',
        'hashtags',
        'post_hashtags',
        'user_hashtags',
        'post_likes',
        'reposts',
        'bookmarks',
        'muted_words',
        'blocked_users',
        'conversations',
        'conversation_members',
        'messages',
        'notification_preferences',
        'user_preferences',
        'user_sessions',
        'user_warnings',
    ] as $table) {
        expect(Schema::hasTable($table))->toBeTrue();
    }

    $category = Category::factory()->create(['name' => 'Programming', 'slug' => 'programming']);
    $community = Community::create([
        'category_id' => $category->id,
        'name' => $category->name,
        'slug' => $category->slug,
        'icon_color' => $category->color,
    ]);

    expect($category->community?->id)->toBe($community->id);
});

test('database unique constraints prevent duplicate follows, likes, bookmarks, and conversations', function () {
    $alice = User::factory()->create();
    $bob = User::factory()->create();

    $alice->following()->attach($bob->id, ['status' => 'accepted', 'accepted_at' => now()]);

    expect(fn () => $alice->following()->attach($bob->id, ['status' => 'accepted']))
        ->toThrow(QueryException::class);

    $post = Post::create([
        'user_id' => $bob->id,
        'body' => 'Standalone social update',
        'is_opening' => false,
        'visibility' => 'public',
    ]);

    $alice->likedPosts()->attach($post->id, ['created_at' => now()]);
    expect(fn () => $alice->likedPosts()->attach($post->id))
        ->toThrow(QueryException::class);

    $alice->bookmarkedPosts()->attach($post->id, ['created_at' => now()]);
    expect(fn () => $alice->bookmarkedPosts()->attach($post->id))
        ->toThrow(QueryException::class);

    $key = Conversation::directKeyFor($alice, $bob);
    Conversation::create(['direct_key' => $key]);

    expect(fn () => Conversation::create(['direct_key' => $key]))
        ->toThrow(QueryException::class);

    $tag = Hashtag::create(['name' => 'Laravel', 'slug' => 'laravel']);
    $post->hashtags()->attach($tag->id);
    expect(fn () => $post->hashtags()->attach($tag->id))
        ->toThrow(QueryException::class);

    $group = Group::create([
        'owner_id' => $alice->id,
        'name' => 'Laravel Builders',
        'slug' => 'laravel-builders',
        'visibility' => GroupVisibility::Public,
        'join_policy' => 'open',
    ]);
    $group->memberships()->create([
        'user_id' => $alice->id,
        'role' => GroupRole::Owner,
        'joined_at' => now(),
    ]);
    expect(fn () => $group->memberships()->create([
        'user_id' => $alice->id,
        'role' => GroupRole::Member,
    ]))->toThrow(QueryException::class);
});

test('user can log in using either username or email and generic errors are returned', function () {
    $user = User::factory()->create([
        'username' => 'tariq_dev',
        'email' => 'tariq@example.com',
    ]);

    $this->post('/login', [
        'email' => 'TARIQ_DEV',
        'password' => 'password',
    ])->assertRedirect('/');

    $this->assertAuthenticatedAs($user);
    $this->post('/logout')->assertRedirect('/');

    $this->post('/login', [
        'email' => 'unknown_user',
        'password' => 'wrong',
    ])->assertSessionHasErrors('email');
});

test('super admin role hierarchy prevents privilege escalation by standard admin', function () {
    $superAdmin = User::factory()->create(['role' => UserRole::SuperAdmin]);
    $admin = User::factory()->admin()->create();
    $member = User::factory()->create();

    expect($superAdmin->isSuperAdmin())->toBeTrue()
        ->and($superAdmin->isAdmin())->toBeTrue()
        ->and($superAdmin->hasRole('admin'))->toBeTrue();

    $this->actingAs($admin)
        ->patch(route('admin.users.role', $member), ['role' => UserRole::SuperAdmin->value])
        ->assertSessionHasErrors('role');

    expect($member->fresh()->role)->toBe(UserRole::Member);

    $this->actingAs($superAdmin)
        ->patch(route('admin.users.role', $member), ['role' => UserRole::Admin->value])
        ->assertRedirect(route('admin.users'));

    expect($member->fresh()->role)->toBe(UserRole::Admin);
});

test('verified user can complete onboarding and manage active sessions and account deactivation', function () {
    $user = User::factory()->create(['username' => 'maya_builder']);

    $this->actingAs($user)
        ->get(route('onboarding.profile'))
        ->assertOk()
        ->assertSee('Set up your profile');

    $this->actingAs($user)
        ->post(route('onboarding.profile.store'), [
            'bio' => 'Building software in OpenTalk.',
            'location' => 'Dhaka',
            'profession' => 'Software Engineer',
            'role_keys' => [ProfileRoleKey::SoftwareEngineer->value, ProfileRoleKey::Designer->value],
            'interests_text' => 'Laravel, Security, Systems',
            'theme' => 'light',
        ])
        ->assertRedirect(route('home'));

    $user->refresh();
    expect($user->onboarding_completed_at)->not->toBeNull()
        ->and($user->bio)->toBe('Building software in OpenTalk.')
        ->and($user->profile->location)->toBe('Dhaka')
        ->and($user->profileRoles)->toHaveCount(2)
        ->and($user->interests)->toHaveCount(3)
        ->and($user->preferences->theme)->toBe('light');

    // Session tracking and revocation
    $this->actingAs($user)->get(route('account.show'))->assertOk()->assertSee('Active sessions');

    UserSession::create([
        'session_id' => 'other-device-session',
        'user_id' => $user->id,
        'ip_address' => '10.0.0.5',
        'user_agent' => 'Other Browser',
        'last_active_at' => now()->subMinutes(5),
    ]);

    $this->actingAs($user)
        ->post(route('account.sessions.logout-others'), ['current_password' => 'password'])
        ->assertSessionHasNoErrors();

    expect(UserSession::where('session_id', 'other-device-session')->first()->revoked_at)->not->toBeNull();

    // Account deactivation signs out and blocks future logins
    $this->actingAs($user)
        ->post(route('account.deactivate'), ['current_password' => 'password'])
        ->assertRedirect(route('login'));

    $this->assertGuest();
    expect($user->fresh()->isDeactivated())->toBeTrue();

    $this->post('/login', [
        'email' => $user->email,
        'password' => 'password',
    ])->assertSessionHasErrors('email');

    $this->assertGuest();
});

test('google oauth endpoint is unavailable when credentials are not configured', function () {
    config([
        'services.google.client_id' => null,
        'services.google.client_secret' => null,
        'services.google.redirect' => null,
    ]);

    $this->get(route('auth.google.redirect'))->assertNotFound();
    $this->get(route('login'))->assertOk()->assertDontSee('Continue with Google');
});
