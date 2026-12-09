<?php

use App\Models\Hashtag;
use App\Models\User;

test('desktop shell renders three-column navigation, discovery rail, and theme attribute', function () {
    $user = User::factory()->create(['username' => 'nav_tester']);
    $user->preferences()->create(['theme' => 'light', 'default_feed' => 'for_you']);

    Hashtag::create(['name' => 'Laravel', 'slug' => 'laravel', 'posts_count' => 12]);

    $this->actingAs($user)
        ->get(route('home'))
        ->assertOk()
        ->assertSee('data-theme="light"', false)
        ->assertSee('adda-sidebar-left', false)
        ->assertSee('adda-sidebar-right', false)
        ->assertSee('adda-mobile-bottom-nav', false)
        ->assertSee('#Laravel')
        ->assertSee('Communities')
        ->assertSee('Groups');
});

test('guests see login and register actions cleanly in the layout', function () {
    $this->get(route('home'))
        ->assertOk()
        ->assertSee('ADDA')
        ->assertSee('Log in')
        ->assertSee('Register')
        ->assertSee('Trending hashtags')
        ->assertSee('Suggested members');
});

test('three-column shell includes accessible draggable splitters and collapse or restore controls', function () {
    $this->get(route('home'))
        ->assertOk()
        ->assertSee('data-resizer="left"', false)
        ->assertSee('data-resizer="right"', false)
        ->assertSee('role="separator"', false)
        ->assertSee('data-toggle-left', false)
        ->assertSee('data-toggle-right', false)
        ->assertSee('data-restore-left', false)
        ->assertSee('data-restore-right', false);
});
