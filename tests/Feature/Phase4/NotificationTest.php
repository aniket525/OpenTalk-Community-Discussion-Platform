<?php

use App\Models\Post;
use App\Models\Thread;
use App\Models\User;
use App\Notifications\PostCommentedNotification;
use App\Notifications\ThreadRepliedNotification;
use Illuminate\Notifications\DatabaseNotification;

test('replying to a thread and commenting on a post create database notifications for other authors only', function () {
    $threadAuthor = User::factory()->create();
    $replier = User::factory()->create();
    $commenter = User::factory()->create();

    $thread = Thread::factory()->create(['user_id' => $threadAuthor->id]);

    // Self-reply should not notify thread author
    $this->actingAs($threadAuthor)
        ->post(route('posts.store', $thread), ['body' => 'Author follow-up note.'])
        ->assertRedirect();

    expect($threadAuthor->notifications()->count())->toBe(0);

    // Reply from another member notifies thread author
    $this->actingAs($replier)
        ->post(route('posts.store', $thread), ['body' => 'Helpful external reply.'])
        ->assertRedirect();

    expect($threadAuthor->notifications()->count())->toBe(1)
        ->and($threadAuthor->unreadNotifications()->count())->toBe(1)
        ->and($threadAuthor->notifications()->first()->type)->toBe(ThreadRepliedNotification::class);

    $reply = Post::query()->where('thread_id', $thread->id)->where('user_id', $replier->id)->firstOrFail();

    // Comment from another member notifies post author
    $this->actingAs($commenter)
        ->post(route('comments.store', $reply), ['body' => 'Nice explanation!'])
        ->assertRedirect();

    expect($replier->notifications()->count())->toBe(1)
        ->and($replier->notifications()->first()->type)->toBe(PostCommentedNotification::class);
});

test('user can list notifications, mark single or all as read, and visit discussion', function () {
    $author = User::factory()->create();
    $replier = User::factory()->create();
    $thread = Thread::factory()->create(['user_id' => $author->id]);

    $this->actingAs($replier)
        ->post(route('posts.store', $thread), ['body' => 'First reply']);
    $this->actingAs($replier)
        ->post(route('posts.store', $thread), ['body' => 'Second reply']);

    $notifications = $author->notifications()->orderBy('created_at')->get();
    expect($notifications)->toHaveCount(2);

    $this->actingAs($author)
        ->get('/notifications')
        ->assertOk()
        ->assertSee('2 unread notifications')
        ->assertSee($thread->title);

    $first = $notifications[0];
    $this->actingAs($author)
        ->patch(route('notifications.read', $first))
        ->assertRedirect('/notifications');

    expect($first->fresh()->read_at)->not->toBeNull()
        ->and($author->unreadNotifications()->count())->toBe(1);

    $second = $notifications[1];
    $this->actingAs($author)
        ->get(route('notifications.visit', $second))
        ->assertRedirect(route('threads.show', $thread).'#post-'.$second->data['post_id']);

    expect($second->fresh()->read_at)->not->toBeNull();

    // Mark all read
    $this->actingAs($replier)
        ->post(route('posts.store', $thread), ['body' => 'Third reply']);

    expect($author->unreadNotifications()->count())->toBe(1);

    $this->actingAs($author)
        ->post(route('notifications.read-all'))
        ->assertRedirect('/notifications');

    expect($author->unreadNotifications()->count())->toBe(0);
});

test('users cannot view or mark another users notifications', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $replier = User::factory()->create();
    $thread = Thread::factory()->create(['user_id' => $owner->id]);

    $this->actingAs($replier)
        ->post(route('posts.store', $thread), ['body' => 'Trigger notification']);

    /** @var DatabaseNotification $notification */
    $notification = $owner->notifications()->firstOrFail();

    $this->actingAs($other)
        ->get(route('notifications.visit', $notification))
        ->assertForbidden();

    $this->actingAs($other)
        ->patch(route('notifications.read', $notification))
        ->assertForbidden();

    expect($notification->fresh()->read_at)->toBeNull();
});
