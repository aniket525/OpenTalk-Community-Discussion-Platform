<?php

use App\Http\Middleware\EnsureUserIsNotSuspended;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpKernel\Exception\HttpException;

test('guests are redirected from protected routes', function (string $uri) {
    $this->get($uri)->assertRedirect('/login');
})->with(['/account', '/moderation', '/admin']);

test('members cannot access moderation or admin panels', function () {
    $member = User::factory()->create();

    $this->actingAs($member)->get('/account')->assertOk();
    $this->actingAs($member)->get('/moderation')->assertForbidden();
    $this->actingAs($member)->get('/admin')->assertForbidden();
});

test('moderators can access moderation panel but not admin panel', function () {
    $moderator = User::factory()->moderator()->create();

    $this->actingAs($moderator)->get('/moderation')->assertOk()->assertSee('Moderation dashboard');
    $this->actingAs($moderator)->get('/admin')->assertForbidden();
});

test('admins can access both moderation and admin panels', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->get('/moderation')->assertOk();
    $this->actingAs($admin)->get('/admin')->assertOk()->assertSee('Admin panel');
});

test('suspended user sees suspension banner and is blocked by suspension middleware', function () {
    $suspended = User::factory()->suspended(now()->addDays(3), 'Spamming threads')->create();

    $this->actingAs($suspended)
        ->get('/')
        ->assertOk()
        ->assertSee('Your account is suspended')
        ->assertSee('Spamming threads');

    $middleware = new EnsureUserIsNotSuspended;
    $request = Request::create('/test-action', 'POST');
    $request->setUserResolver(fn () => $suspended);

    expect(fn () => $middleware->handle($request, fn () => response('ok')))
        ->toThrow(HttpException::class);
});

test('active user passes suspension middleware', function () {
    $member = User::factory()->create();

    $middleware = new EnsureUserIsNotSuspended;
    $request = Request::create('/test-action', 'POST');
    $request->setUserResolver(fn () => $member);

    $response = $middleware->handle($request, fn () => response('ok'));

    expect($response->getStatusCode())->toBe(200);
});

test('forum rate limiters are registered', function (string $limiter) {
    expect(RateLimiter::limiter($limiter))->not->toBeNull();
})->with(['login', 'posting', 'voting', 'reporting']);
