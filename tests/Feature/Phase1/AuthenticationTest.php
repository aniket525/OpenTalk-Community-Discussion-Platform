<?php

use App\Enums\UserRole;
use App\Models\Post;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

test('user can register as a member and immediately access account without email verification', function () {
    Notification::fake();

    $response = $this->post('/register', [
        'name' => 'Aarav Sen',
        'username' => 'Aarav_Sen',
        'email' => 'aarav@example.com',
        'password' => 'SecurePass#2026',
        'password_confirmation' => 'SecurePass#2026',
        'role' => 'admin',
    ]);

    $response->assertRedirect('/');

    $user = User::where('email', 'aarav@example.com')->firstOrFail();

    expect($user->username)->toBe('aarav_sen')
        ->and($user->role)->toBe(UserRole::Member);

    Notification::assertNotSentTo($user, VerifyEmail::class);
});

test('newly registered unverified user can access protected pages and participate immediately', function () {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)
        ->get('/account')
        ->assertOk()
        ->assertSee($user->username);
});

test('verified user can view and update account profile information', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/account')
        ->assertOk()
        ->assertSee($user->username);

    $this->actingAs($user)
        ->put('/user/profile-information', [
            'name' => 'Updated Name',
            'username' => 'updated_handle',
            'email' => $user->email,
            'bio' => 'Community builder.',
        ])
        ->assertSessionHasNoErrors();

    $user->refresh();
    expect($user->name)->toBe('Updated Name')
        ->and($user->username)->toBe('updated_handle')
        ->and($user->bio)->toBe('Community builder.');
});

test('user can log in and log out', function () {
    $user = User::factory()->create();

    $this->post('/login', [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect('/');

    $this->assertAuthenticatedAs($user);

    $this->post('/logout')->assertRedirect('/');

    $this->assertGuest();
});

test('login attempts are rate limited after five failures', function () {
    $user = User::factory()->create();

    for ($i = 0; $i < 5; $i++) {
        $this->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ])->assertSessionHasErrors('email');
    }

    $response = $this->post('/login', [
        'email' => $user->email,
        'password' => 'wrong-password',
    ]);

    $response->assertStatus(429);
});

test('user can reset password using valid token', function () {
    $user = User::factory()->create();
    $token = Password::createToken($user);

    $this->get('/reset-password/'.$token.'?email='.urlencode($user->email))
        ->assertOk()
        ->assertSee('New password');

    $this->post('/reset-password', [
        'token' => $token,
        'email' => $user->email,
        'password' => 'NewSecurePass#2026',
        'password_confirmation' => 'NewSecurePass#2026',
    ])->assertRedirect('/login');
});

test('newly registered unverified user can immediately create posts, like, reply, follow, and message', function () {
    $other = User::factory()->create(['username' => 'verified_peer']);

    $this->post('/register', [
        'name' => 'Instant Member',
        'username' => 'instant_member',
        'email' => 'instant@example.com',
        'password' => 'SecurePass#2026',
        'password_confirmation' => 'SecurePass#2026',
    ])->assertRedirect('/');

    $newUser = User::where('email', 'instant@example.com')->firstOrFail();

    $this->actingAs($newUser)
        ->post(route('social.posts.store'), ['body' => 'Posting right after registration!'])
        ->assertRedirect();

    $post = Post::where('user_id', $newUser->id)->firstOrFail();

    $this->actingAs($newUser)->post(route('social.posts.like', $post))->assertRedirect();
    $this->actingAs($newUser)->post(route('social.posts.reply', $post), ['body' => 'Instant reply!'])->assertRedirect();
    $this->actingAs($newUser)->post(route('follows.toggle', $other))->assertRedirect();
    $this->actingAs($newUser)->post(route('messages.start'), ['username' => $other->username])->assertRedirect();

    expect($post->fresh()->likes_count)->toBe(1)
        ->and($post->fresh()->comments_count)->toBe(1)
        ->and($newUser->hasFollowed($other))->toBeTrue();
});
