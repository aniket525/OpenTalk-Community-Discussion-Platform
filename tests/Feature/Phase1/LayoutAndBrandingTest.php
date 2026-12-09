<?php

test('home page renders with Adda branding for guests', function () {
    $response = $this->get('/');

    $response->assertOk()
        ->assertSee('Adda', false)
        ->assertSee('Discussions')
        ->assertSee('Log in')
        ->assertSee('Register')
        ->assertDontSee('<title>Laravel</title>', false);
});

test('authentication pages render with Adda branding', function (string $uri, string $expectedText) {
    $response = $this->get($uri);

    $response->assertOk()
        ->assertSee('Adda', false)
        ->assertSee($expectedText);
})->with([
    ['/login', 'Log in'],
    ['/register', 'Create account'],
    ['/forgot-password', 'Reset password'],
]);
