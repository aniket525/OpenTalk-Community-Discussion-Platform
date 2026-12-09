<?php

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

test('user can register as a member and receives verification email', function () {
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
        ->and($user->role)->toBe(UserRole::Member)
        ->and($user->hasVerifiedEmail())->toBeFalse();

    Notification::assertSentTo($user, VerifyEmail::class);
});

test('unverified user is redirected to verification notice on protected pages', function () {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)
        ->get('/account')
        ->assertRedirect('/email/verify');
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
