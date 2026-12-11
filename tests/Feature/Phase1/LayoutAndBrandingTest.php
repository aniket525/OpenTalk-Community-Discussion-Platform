<?php

test('home page renders with OpenTalk branding for guests', function () {
    $response = $this->get('/');

    $response->assertOk()
        ->assertSee('OpenTalk', false)
        ->assertSee('Share. Discuss. Connect.')
        ->assertSee('Discussions')
        ->assertSee('Log in')
        ->assertSee('Register')
        ->assertDontSee('<title>Laravel</title>', false);
});

test('authentication pages render with OpenTalk branding', function (string $uri, string $expectedText) {
    $response = $this->get($uri);

    $response->assertOk()
        ->assertSee('OpenTalk', false)
        ->assertSee($expectedText);
})->with([
    ['/login', 'Log in'],
    ['/register', 'Create account'],
    ['/forgot-password', 'Reset password'],
]);
