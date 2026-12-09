<?php

use App\Enums\ModerationAction;
use App\Livewire\PostVote;
use App\Models\Category;
use App\Models\ModerationLog;
use App\Models\Thread;
use App\Models\User;
use App\Notifications\AccountSuspendedNotification;
use Livewire\Livewire;

test('category moderator can suspend and unsuspend a member in assigned category only', function () {
    $assigned = Category::factory()->create();
    $other = Category::factory()->create();
    $moderator = User::factory()->moderator()->create();
    $member = User::factory()->create();
    $assigned->moderators()->attach($moderator->id);

    // Cannot suspend without assigned category or in unassigned category
    $this->actingAs($moderator)
        ->post(route('moderation.users.suspend', $member), [
            'duration' => '7_days',
            'reason' => 'Missing category',
        ])
        ->assertForbidden();

    $this->actingAs($moderator)
        ->post(route('moderation.users.suspend', $member), [
            'category_id' => $other->id,
            'duration' => '7_days',
            'reason' => 'Wrong category',
        ])
        ->assertForbidden();

    // Can suspend in assigned category
    $this->actingAs($moderator)
        ->post(route('moderation.users.suspend', $member), [
            'category_id' => $assigned->id,
            'duration' => '7_days',
            'reason' => 'Repeated spam',
        ])
        ->assertRedirect();

    expect($member->fresh()->isSuspended())->toBeTrue()
        ->and($member->fresh()->suspended_reason)->toBe('Repeated spam')
        ->and(ModerationLog::where('action', ModerationAction::UserSuspended)->exists())->toBeTrue()
        ->and($member->notifications()->where('type', AccountSuspendedNotification::class)->count())->toBe(1);

    // Unsuspend
    $this->actingAs($moderator)
        ->post(route('moderation.users.unsuspend', $member), [
            'category_id' => $assigned->id,
        ])
        ->assertRedirect();

    expect($member->fresh()->isSuspended())->toBeFalse()
        ->and(ModerationLog::where('action', ModerationAction::UserUnsuspended)->exists())->toBeTrue()
        ->and($member->notifications()->where('type', AccountSuspendedNotification::class)->count())->toBe(2);
});

test('moderators cannot suspend other moderators or admins', function () {
    $category = Category::factory()->create();
    $moderator = User::factory()->moderator()->create();
    $otherModerator = User::factory()->moderator()->create();
    $admin = User::factory()->admin()->create();
    $category->moderators()->attach($moderator->id);

    $this->actingAs($moderator)
        ->post(route('moderation.users.suspend', $otherModerator), [
            'category_id' => $category->id,
            'duration' => '7_days',
            'reason' => 'Privilege test',
        ])
        ->assertForbidden();

    $this->actingAs($moderator)
        ->post(route('moderation.users.suspend', $admin), [
            'category_id' => $category->id,
            'duration' => '7_days',
            'reason' => 'Privilege test',
        ])
        ->assertForbidden();
});

test('admin can permanently suspend and unsuspend users while suspended users can still read', function () {
    $admin = User::factory()->admin()->create();
    $member = User::factory()->create();
    $category = Category::factory()->create();
    $thread = Thread::factory()->create(['category_id' => $category->id]);

    $this->actingAs($admin)
        ->post(route('moderation.users.suspend', $member), [
            'duration' => 'permanent',
            'reason' => 'Severe abuse',
        ])
        ->assertRedirect();

    $member->refresh();
    expect($member->isSuspended())->toBeTrue()
        ->and($member->isPermanentlySuspended())->toBeTrue();

    // Suspended member can still log in and read public discussions
    $this->actingAs($member)
        ->get(route('threads.show', $thread))
        ->assertOk()
        ->assertSee('Your account is suspended');

    // Suspended member cannot create, reply, comment, or vote
    $this->actingAs($member)->post('/threads', [
        'category_id' => $category->id,
        'title' => 'Blocked',
        'body' => 'Blocked thread body.',
    ])->assertForbidden();

    $this->actingAs($member)->post(route('posts.store', $thread), ['body' => 'Blocked'])->assertForbidden();
    $this->actingAs($member)->post(route('comments.store', $thread->openingPost), ['body' => 'Blocked'])->assertForbidden();

    $this->actingAs($member);
    Livewire::test(PostVote::class, ['post' => $thread->openingPost])
        ->call('vote', 1)
        ->assertSee('You cannot vote on this post.');
});

test('expired suspension restores member participation rights', function () {
    $expired = User::factory()->suspended(now()->subMinute(), 'Old suspension')->create();
    $category = Category::factory()->create();

    expect($expired->isSuspended())->toBeFalse();

    $this->actingAs($expired)
        ->post('/threads', [
            'category_id' => $category->id,
            'title' => 'Allowed after expiry',
            'body' => 'Suspension has expired so this succeeds.',
        ])
        ->assertRedirect();
});
