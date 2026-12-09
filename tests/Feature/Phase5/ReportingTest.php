<?php

use App\Enums\ReportStatus;
use App\Models\Category;
use App\Models\Comment;
use App\Models\Post;
use App\Models\Report;
use App\Models\Thread;
use App\Models\User;

test('authenticated member can report threads, posts, and comments', function () {
    $author = User::factory()->create();
    $reporter = User::factory()->create();
    $category = Category::factory()->create();

    $thread = Thread::factory()->create(['category_id' => $category->id, 'user_id' => $author->id]);
    $reply = Post::factory()->create(['thread_id' => $thread->id, 'user_id' => $author->id]);
    $comment = Comment::factory()->create(['post_id' => $reply->id, 'user_id' => $author->id]);

    $this->actingAs($reporter)
        ->get(route('reports.create', ['type' => 'thread', 'id' => $thread->id]))
        ->assertOk()
        ->assertSee('Report thread');

    $this->actingAs($reporter)
        ->post(route('reports.store'), [
            'reportable_type' => 'thread',
            'reportable_id' => $thread->id,
            'reason' => 'Spam link in opening message',
            'details' => 'Contains unrelated promotional URLs.',
        ])
        ->assertRedirect(route('threads.show', $thread));

    $this->actingAs($reporter)
        ->post(route('reports.store'), [
            'reportable_type' => 'post',
            'reportable_id' => $reply->id,
            'reason' => 'Abusive language',
        ])
        ->assertRedirect(route('threads.show', $thread));

    $this->actingAs($reporter)
        ->post(route('reports.store'), [
            'reportable_type' => 'comment',
            'reportable_id' => $comment->id,
            'reason' => 'Off-topic noise',
        ])
        ->assertRedirect(route('threads.show', $thread));

    expect(Report::count())->toBe(3)
        ->and(Report::where('status', ReportStatus::Open)->where('category_id', $category->id)->count())->toBe(3);
});

test('user cannot submit duplicate open report for same content', function () {
    $author = User::factory()->create();
    $reporter = User::factory()->create();
    $thread = Thread::factory()->create(['user_id' => $author->id]);

    $this->actingAs($reporter)
        ->post(route('reports.store'), [
            'reportable_type' => 'thread',
            'reportable_id' => $thread->id,
            'reason' => 'First report reason',
        ])
        ->assertRedirect();

    $this->actingAs($reporter)
        ->post(route('reports.store'), [
            'reportable_type' => 'thread',
            'reportable_id' => $thread->id,
            'reason' => 'Duplicate report reason',
        ])
        ->assertSessionHasErrors('reason');

    expect(Report::count())->toBe(1);
});

test('users cannot report their own content', function () {
    $author = User::factory()->create();
    $thread = Thread::factory()->create(['user_id' => $author->id]);
    $reply = Post::factory()->create(['thread_id' => $thread->id, 'user_id' => $author->id]);
    $comment = Comment::factory()->create(['post_id' => $reply->id, 'user_id' => $author->id]);

    $this->actingAs($author)->post(route('reports.store'), [
        'reportable_type' => 'thread',
        'reportable_id' => $thread->id,
        'reason' => 'Self report',
    ])->assertForbidden();

    $this->actingAs($author)->post(route('reports.store'), [
        'reportable_type' => 'post',
        'reportable_id' => $reply->id,
        'reason' => 'Self report',
    ])->assertForbidden();

    $this->actingAs($author)->post(route('reports.store'), [
        'reportable_type' => 'comment',
        'reportable_id' => $comment->id,
        'reason' => 'Self report',
    ])->assertForbidden();
});

test('guests and suspended users cannot submit reports and reporting is rate limited', function () {
    $author = User::factory()->create();
    $category = Category::factory()->create();
    $thread = Thread::factory()->create(['category_id' => $category->id, 'user_id' => $author->id]);

    $this->post(route('reports.store'), [
        'reportable_type' => 'thread',
        'reportable_id' => $thread->id,
        'reason' => 'Guest report',
    ])->assertRedirect('/login');

    $suspended = User::factory()->suspended(now()->addDays(2))->create();
    $this->actingAs($suspended)->post(route('reports.store'), [
        'reportable_type' => 'thread',
        'reportable_id' => $thread->id,
        'reason' => 'Suspended report',
    ])->assertForbidden();

    $reporter = User::factory()->create();
    for ($i = 1; $i <= 5; $i++) {
        $t = Thread::factory()->create(['category_id' => $category->id, 'user_id' => $author->id]);
        $this->actingAs($reporter)->post(route('reports.store'), [
            'reportable_type' => 'thread',
            'reportable_id' => $t->id,
            'reason' => "Rate limit report {$i}",
        ])->assertRedirect();
    }

    $sixth = Thread::factory()->create(['category_id' => $category->id, 'user_id' => $author->id]);
    $this->actingAs($reporter)->post(route('reports.store'), [
        'reportable_type' => 'thread',
        'reportable_id' => $sixth->id,
        'reason' => 'Sixth report',
    ])->assertStatus(429);
});
