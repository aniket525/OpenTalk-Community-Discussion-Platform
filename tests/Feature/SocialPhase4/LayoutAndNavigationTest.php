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

test('guests see login and register actions anchored in sidebar bottom and theme toggle in main header', function () {
    $response = $this->get(route('home'))->assertOk();
    $html = $response->getContent();

    $response->assertSee('OpenTalk')
        ->assertSee('Share. Discuss. Connect.')
        ->assertSee('Log in')
        ->assertSee('Register')
        ->assertSee('Trending hashtags')
        ->assertSee('Suggested members');

    $sidebarBottomPos = strpos($html, 'class="adda-sidebar-bottom"');
    $dockPos = strpos($html, 'class="adda-workspace-dock"');
    $headerThemePos = strpos($html, 'adda-header-theme-toggle');
    $loginPos = strpos($html, 'class="adda-auth-rail-actions"');

    expect($sidebarBottomPos)->not->toBeFalse()
        ->and($dockPos)->not->toBeFalse()
        ->and($headerThemePos)->toBeGreaterThan($dockPos);

    // Ensure sidebar-bottom no longer renders the theme toggle button and places Log in above Register
    $sidebarSection = substr($html, $sidebarBottomPos, $dockPos - $sidebarBottomPos);
    expect($sidebarSection)
        ->not->toContain('data-theme-toggle')
        ->toContain('adda-auth-rail-actions')
        ->toContain('adda-btn--primary">Register');

    $loginOffset = strpos($sidebarSection, 'Log in');
    $registerOffset = strpos($sidebarSection, 'Register');
    expect($loginOffset)->not->toBeFalse()
        ->and($registerOffset)->not->toBeFalse()
        ->and($loginOffset)->toBeLessThan($registerOffset);
});

test('authenticated layout preserves sidebar bottom account section and places theme toggle in main header', function () {
    $user = User::factory()->create(['name' => 'Sidebar Member', 'username' => 'sidebar_member']);

    $response = $this->actingAs($user)->get(route('home'))->assertOk();
    $html = $response->getContent();

    $sidebarBottomPos = strpos($html, 'class="adda-sidebar-bottom"');
    $dockPos = strpos($html, 'class="adda-workspace-dock"');
    $sidebarSection = substr($html, $sidebarBottomPos, $dockPos - $sidebarBottomPos);

    expect($sidebarSection)
        ->not->toContain('data-theme-toggle')
        ->not->toContain('adda-auth-rail-actions')
        ->toContain('adda-user-pill')
        ->toContain('Sidebar Member')
        ->toContain('Log out');

    expect(substr($html, $dockPos))
        ->toContain('adda-header-theme-toggle')
        ->toContain('data-theme-toggle');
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
