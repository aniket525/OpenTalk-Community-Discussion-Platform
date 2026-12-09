<?php

use App\Livewire\PostVote;
use App\Models\Post;
use App\Models\Thread;
use App\Models\User;
use App\Models\Vote;
use App\Services\VoteService;
use Livewire\Livewire;

test('member can upvote, change vote, and remove vote on a post via Livewire', function () {
    $member = User::factory()->create();
    $thread = Thread::factory()->create();
    $post = $thread->openingPost;

    $this->actingAs($member);

    Livewire::test(PostVote::class, ['post' => $post])
        ->assertSet('canVote', true)
        ->assertSet('score', 0)
        ->call('vote', 1)
        ->assertSet('score', 1)
        ->assertSet('userVote', 1)
        ->call('vote', -1)
        ->assertSet('score', -1)
        ->assertSet('userVote', -1)
        ->call('vote', -1)
        ->assertSet('score', 0)
        ->assertSet('userVote', null);

    expect(Vote::where('post_id', $post->id)->where('user_id', $member->id)->count())->toBe(0)
        ->and($post->fresh()->score)->toBe(0);
});

test('vote service enforces one vote per user per post when changing votes', function () {
    $member = User::factory()->create();
    $post = Thread::factory()->create()->openingPost;
    $service = app(VoteService::class);

    $service->toggleVote($member, $post, 1);
    $service->toggleVote($member, $post, -1);

    expect(Vote::where('post_id', $post->id)->where('user_id', $member->id)->count())->toBe(1)
        ->and($post->fresh()->score)->toBe(-1);
});

test('guests cannot vote via Livewire', function () {
    $post = Thread::factory()->create()->openingPost;

    Livewire::test(PostVote::class, ['post' => $post])
        ->assertSet('canVote', false)
        ->call('vote', 1)
        ->assertSet('score', 0)
        ->assertSee('Please log in to vote.');

    expect(Vote::count())->toBe(0);
});

test('suspended users cannot vote', function () {
    $suspended = User::factory()->suspended(now()->addDays(3))->create();
    $post = Thread::factory()->create()->openingPost;

    $this->actingAs($suspended);

    Livewire::test(PostVote::class, ['post' => $post])
        ->assertSet('canVote', false)
        ->call('vote', 1)
        ->assertSet('score', 0)
        ->assertSee('You cannot vote on this post.');

    expect(Vote::count())->toBe(0);
});

test('users cannot vote on hidden or deleted posts', function () {
    $member = User::factory()->create();
    $thread = Thread::factory()->create();
    $hiddenPost = Post::factory()->hidden()->create(['thread_id' => $thread->id]);
    $deletedPost = Post::factory()->create(['thread_id' => $thread->id]);
    $deletedPost->delete();

    $this->actingAs($member);

    Livewire::test(PostVote::class, ['post' => $hiddenPost])
        ->assertSet('canVote', false)
        ->call('vote', 1)
        ->assertSee('You cannot vote on this post.');

    Livewire::test(PostVote::class, ['post' => $deletedPost])
        ->assertSet('canVote', false)
        ->call('vote', 1)
        ->assertSee('You cannot vote on this post.');
});

test('voting is rate limited after thirty actions per minute', function () {
    $member = User::factory()->create();
    $post = Thread::factory()->create()->openingPost;

    $this->actingAs($member);

    $component = Livewire::test(PostVote::class, ['post' => $post]);
    for ($i = 0; $i < 30; $i++) {
        $component->call('vote', $i % 2 === 0 ? 1 : -1);
    }

    $component->call('vote', 1)
        ->assertSee('Too many votes in a short time.');
});
