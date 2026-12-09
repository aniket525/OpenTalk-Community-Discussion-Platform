<?php

use App\Enums\GroupVisibility;
use App\Models\Community;
use App\Models\Group;
use App\Models\User;
use App\Services\SocialPostService;

test('explore page renders trending hashtags, popular posts, suggested users, communities, and public groups', function () {
    $author = User::factory()->create(['username' => 'explore_author', 'name' => 'Explore Author']);
    app(SocialPostService::class)->createPost($author, [
        'body' => 'Discovering #OpenSource architecture patterns!',
    ]);

    Community::create(['name' => 'AI Engineering', 'slug' => 'ai-engineering', 'is_active' => true]);
    Group::create([
        'owner_id' => $author->id,
        'name' => 'Systems Guild',
        'slug' => 'systems-guild',
        'visibility' => GroupVisibility::Public,
        'join_policy' => 'open',
    ]);
    Group::create([
        'owner_id' => $author->id,
        'name' => 'Secret Stealth Group',
        'slug' => 'secret-stealth-group',
        'visibility' => GroupVisibility::Hidden,
        'join_policy' => 'invite_only',
    ]);

    $this->get(route('explore.index'))
        ->assertOk()
        ->assertSee('#OpenSource')
        ->assertSee('Explore Author')
        ->assertSee('AI Engineering')
        ->assertSee('Systems Guild')
        ->assertDontSee('Secret Stealth Group');
});

test('global search finds users, posts, hashtags, communities, and non-hidden groups while enforcing privacy', function () {
    $member = User::factory()->create(['username' => 'lina_search', 'name' => 'Lina Searchable']);
    $privateUser = User::factory()->create(['username' => 'secret_user', 'name' => 'Secret Person']);
    $privateUser->privacySettings()->create(['is_private' => true, 'profile_visibility' => 'private']);

    $postService = app(SocialPostService::class);
    $postService->createPost($member, ['body' => 'Microservices telemetry notes #Telemetry']);
    $postService->createPost($privateUser, ['body' => 'Private secret telemetry note']);

    Community::create(['name' => 'Telemetry Lab', 'slug' => 'telemetry-lab', 'is_active' => true]);
    Group::create([
        'owner_id' => $member->id,
        'name' => 'Telemetry Crew',
        'slug' => 'telemetry-crew',
        'visibility' => GroupVisibility::Public,
    ]);
    Group::create([
        'owner_id' => $privateUser->id,
        'name' => 'Hidden Telemetry Cabal',
        'slug' => 'hidden-telemetry-cabal',
        'visibility' => GroupVisibility::Hidden,
    ]);

    $this->get('/search?q=Lina&type=users')->assertOk()->assertSee('@lina_search');
    $this->get('/search?q=Secret&type=users')->assertOk()->assertDontSee('@secret_user');

    $this->get('/search?q=telemetry&type=posts')
        ->assertOk()
        ->assertSee('Microservices telemetry notes')
        ->assertDontSee('Private secret telemetry note');

    $this->get('/search?q=telemetry&type=hashtags')->assertOk()->assertSee('#Telemetry');
    $this->get('/search?q=Telemetry&type=communities')->assertOk()->assertSee('Telemetry Lab');
    $this->get('/search?q=Telemetry&type=groups')
        ->assertOk()
        ->assertSee('Telemetry Crew')
        ->assertDontSee('Hidden Telemetry Cabal');
});

test('users can follow and unfollow public accounts and manage follow requests for private accounts', function () {
    $alice = User::factory()->create(['username' => 'alice_net']);
    $publicTarget = User::factory()->create(['username' => 'public_target', 'name' => 'Public Target']);
    $privateTarget = User::factory()->create(['username' => 'private_target', 'name' => 'Private Target']);
    $privateTarget->privacySettings()->create(['is_private' => true, 'require_follow_approval' => true, 'profile_visibility' => 'followers']);

    // Cannot self-follow
    $this->actingAs($alice)->post(route('follows.toggle', $alice))->assertSessionHasErrors('user');

    // Follow & unfollow public target
    $this->actingAs($alice)->post(route('follows.toggle', $publicTarget))->assertRedirect();
    expect($alice->hasFollowed($publicTarget))->toBeTrue();

    $this->get(route('follows.followers', $publicTarget))->assertOk()->assertSee('@alice_net');

    $this->actingAs($alice)->post(route('follows.toggle', $publicTarget))->assertRedirect();
    expect($alice->hasFollowed($publicTarget))->toBeFalse();

    // Private target creates pending request -> approve restores access
    $this->actingAs($alice)->post(route('follows.toggle', $privateTarget))->assertRedirect();
    expect($alice->hasPendingFollowTo($privateTarget))->toBeTrue()
        ->and($alice->hasFollowed($privateTarget))->toBeFalse();

    $this->actingAs($alice)->get(route('follows.followers', $privateTarget))->assertForbidden();

    $this->actingAs($privateTarget)->get(route('follows.requests'))->assertOk()->assertSee('@alice_net');
    $this->actingAs($privateTarget)->post(route('follows.approve', $alice))->assertRedirect();

    expect($alice->hasFollowed($privateTarget))->toBeTrue();
    $this->actingAs($alice)->get(route('follows.followers', $privateTarget))->assertOk()->assertSee('@alice_net');
});
