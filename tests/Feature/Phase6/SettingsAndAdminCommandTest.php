<?php

use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Setting;
use App\Models\Thread;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

test('adda:create-admin creates the first administrator interactively and blocks duplicates', function () {
    $this->artisan('adda:create-admin')
        ->expectsQuestion('Display name', 'First Admin')
        ->expectsQuestion('Username', 'First_Admin')
        ->expectsQuestion('Email address', 'first-admin@adda.local')
        ->expectsQuestion('Password (minimum 8 characters)', 'StrongAdminPass#2026')
        ->expectsQuestion('Confirm password', 'StrongAdminPass#2026')
        ->expectsOutputToContain('@first_admin')
        ->assertSuccessful();

    $admin = User::where('email', 'first-admin@adda.local')->firstOrFail();

    expect($admin->username)->toBe('first_admin')
        ->and($admin->role)->toBe(UserRole::Admin)
        ->and($admin->hasVerifiedEmail())->toBeTrue()
        ->and(Hash::check('StrongAdminPass#2026', $admin->password))->toBeTrue();

    // Duplicate admin creation must be prevented
    $this->artisan('adda:create-admin')
        ->expectsOutputToContain('administrator account already exists')
        ->assertFailed();

    expect(User::where('role', UserRole::Admin)->count())->toBe(1);
});

test('closing registration in admin settings disables register routes and hides register links', function () {
    Setting::create(['key' => 'registration_enabled', 'value' => '0']);

    $this->get('/')
        ->assertOk()
        ->assertDontSee('Register');

    $this->get('/login')
        ->assertOk()
        ->assertSee('New account registration is currently closed.');

    $this->get('/register')->assertForbidden();

    $this->post('/register', [
        'name' => 'Blocked User',
        'username' => 'blocked_user',
        'email' => 'blocked@example.com',
        'password' => 'StrongPass#2026',
        'password_confirmation' => 'StrongPass#2026',
    ])->assertForbidden();

    expect(User::where('email', 'blocked@example.com')->exists())->toBeFalse();
});

test('threads_per_page and site_name settings apply dynamically with safe clamping', function () {
    Setting::create(['key' => 'site_name', 'value' => 'OpenTalk Community']);
    Setting::create(['key' => 'threads_per_page', 'value' => '5']);

    $category = Category::factory()->create(['slug' => 'general']);
    Thread::factory()->count(6)->create(['category_id' => $category->id]);

    $this->get('/')
        ->assertOk()
        ->assertSee('<title>Discussions — OpenTalk Community</title>', false)
        ->assertSee('Next');

    $this->get(route('categories.show', $category))
        ->assertOk()
        ->assertSee('Next');

    // Out-of-bounds invalid setting falls back safely without crashing
    Setting::query()->where('key', 'threads_per_page')->update(['value' => 'not-a-number']);

    $this->get('/')
        ->assertOk()
        ->assertDontSee('Next');
});

test('permanent suspension uses explicit boolean flag without arbitrary expiry date', function () {
    $admin = User::factory()->admin()->create();
    $member = User::factory()->create();

    $this->actingAs($admin)
        ->post(route('moderation.users.suspend', $member), [
            'duration' => 'permanent',
            'reason' => 'Repeated severe violations',
        ])
        ->assertRedirect();

    $member->refresh();

    expect($member->is_permanently_suspended)->toBeTrue()
        ->and($member->suspended_until)->toBeNull()
        ->and($member->isSuspended())->toBeTrue()
        ->and($member->isPermanentlySuspended())->toBeTrue();

    $this->actingAs($member)
        ->get('/')
        ->assertOk()
        ->assertSee('permanently.');

    $this->actingAs($admin)
        ->post(route('moderation.users.unsuspend', $member))
        ->assertRedirect();

    $member->refresh();

    expect($member->is_permanently_suspended)->toBeFalse()
        ->and($member->suspended_until)->toBeNull()
        ->and($member->isSuspended())->toBeFalse();
});
