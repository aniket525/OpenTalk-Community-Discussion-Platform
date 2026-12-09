<?php

use App\Models\Category;
use App\Models\Post;
use App\Models\Thread;
use App\Models\User;

test('public profile displays user info, stats, and public threads without exposing email', function () {
    $member = User::factory()->create([
        'name' => 'Ananya Rao',
        'username' => 'ananya_rao',
        'email' => 'secret-ananya@example.com',
        'bio' => 'Backend systems writer.',
    ]);
    $category = Category::factory()->create();

    $visibleThread = Thread::factory()->create([
        'category_id' => $category->id,
        'user_id' => $member->id,
        'title' => 'Public Systems Thread',
    ]);

    $hiddenThread = Thread::factory()->hidden()->create([
        'category_id' => $category->id,
        'user_id' => $member->id,
        'title' => 'Hidden Profile Thread',
    ]);

    $deletedThread = Thread::factory()->create([
        'category_id' => $category->id,
        'user_id' => $member->id,
        'title' => 'Deleted Profile Thread',
    ]);
    $deletedThread->delete();

    $otherThread = Thread::factory()->create(['category_id' => $category->id]);
    Post::factory()->create([
        'thread_id' => $otherThread->id,
        'user_id' => $member->id,
        'body' => 'Public reply excerpt on another thread.',
    ]);

    $response = $this->get(route('profiles.show', $member));

    $response->assertOk()
        ->assertSee('Ananya Rao')
        ->assertSee('@ananya_rao')
        ->assertSee('Backend systems writer.')
        ->assertSee('Public Systems Thread')
        ->assertSee('Public reply excerpt on another thread.')
        ->assertDontSee('secret-ananya@example.com')
        ->assertDontSee('Hidden Profile Thread')
        ->assertDontSee('Deleted Profile Thread');
});

test('member can edit own profile but cannot edit another users profile', function () {
    $owner = User::factory()->create(['username' => 'owner_user']);
    $other = User::factory()->create(['username' => 'other_user']);

    $this->actingAs($owner)
        ->get(route('profiles.edit', $owner))
        ->assertOk()
        ->assertSee('Edit profile');

    $this->actingAs($owner)
        ->put(route('profiles.update', $owner), [
            'name' => 'Updated Owner',
            'username' => 'updated_owner',
            'bio' => 'Updated public biography.',
        ])
        ->assertRedirect(route('profiles.show', 'updated_owner'));

    expect($owner->fresh()->name)->toBe('Updated Owner')
        ->and($owner->fresh()->username)->toBe('updated_owner')
        ->and($owner->fresh()->bio)->toBe('Updated public biography.');

    $this->actingAs($other)
        ->get(route('profiles.edit', $owner->fresh()))
        ->assertForbidden();

    $this->actingAs($other)
        ->put(route('profiles.update', $owner->fresh()), [
            'name' => 'Hijacked',
            'username' => 'hijacked_user',
            'bio' => 'Hijacked bio',
        ])
        ->assertForbidden();
});
