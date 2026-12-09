<?php

use App\Models\Category;
use App\Models\Comment;
use App\Models\Post;
use App\Models\Thread;
use App\Models\User;

test('guests cannot access thread, post, or comment mutation endpoints', function () {
    $thread = Thread::factory()->create();
    $reply = Post::factory()->create(['thread_id' => $thread->id]);
    $comment = Comment::factory()->create(['post_id' => $reply->id]);

    $this->get('/threads/create')->assertRedirect('/login');
    $this->post('/threads', [])->assertRedirect('/login');
    $this->get(route('threads.edit', $thread))->assertRedirect('/login');
    $this->put(route('threads.update', $thread), [])->assertRedirect('/login');
    $this->delete(route('threads.destroy', $thread))->assertRedirect('/login');
    $this->post(route('posts.store', $thread), [])->assertRedirect('/login');
    $this->put(route('posts.update', $reply), [])->assertRedirect('/login');
    $this->delete(route('posts.destroy', $reply))->assertRedirect('/login');
    $this->post(route('comments.store', $reply), [])->assertRedirect('/login');
    $this->put(route('comments.update', $comment), [])->assertRedirect('/login');
    $this->delete(route('comments.destroy', $comment))->assertRedirect('/login');
});

test('members cannot edit or delete another users thread, reply, or comment', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $thread = Thread::factory()->create(['user_id' => $owner->id]);
    $reply = Post::factory()->create(['thread_id' => $thread->id, 'user_id' => $owner->id]);
    $comment = Comment::factory()->create(['post_id' => $reply->id, 'user_id' => $owner->id]);

    $this->actingAs($other)->get(route('threads.edit', $thread))->assertForbidden();
    $this->actingAs($other)->put(route('threads.update', $thread), [
        'title' => 'Hijacked title',
        'body' => 'Hijacked body content here.',
    ])->assertForbidden();
    $this->actingAs($other)->delete(route('threads.destroy', $thread))->assertForbidden();

    $this->actingAs($other)->get(route('posts.edit', $reply))->assertForbidden();
    $this->actingAs($other)->put(route('posts.update', $reply), ['body' => 'Hijacked reply'])->assertForbidden();
    $this->actingAs($other)->delete(route('posts.destroy', $reply))->assertForbidden();

    $this->actingAs($other)->get(route('comments.edit', $comment))->assertForbidden();
    $this->actingAs($other)->put(route('comments.update', $comment), ['body' => 'Hijacked comment'])->assertForbidden();
    $this->actingAs($other)->delete(route('comments.destroy', $comment))->assertForbidden();
});

test('suspended users cannot create, edit, reply, comment, or delete content', function () {
    $suspended = User::factory()->suspended(now()->addDays(5), 'Policy breach')->create();
    $category = Category::factory()->create();
    $ownThread = Thread::factory()->create(['category_id' => $category->id, 'user_id' => $suspended->id]);
    $ownReply = Post::factory()->create(['thread_id' => $ownThread->id, 'user_id' => $suspended->id]);
    $ownComment = Comment::factory()->create(['post_id' => $ownReply->id, 'user_id' => $suspended->id]);

    $this->actingAs($suspended)->get('/threads/create')->assertForbidden();
    $this->actingAs($suspended)->post('/threads', [
        'category_id' => $category->id,
        'title' => 'Suspended attempt',
        'body' => 'Should be blocked by middleware and policy.',
    ])->assertForbidden();

    $this->actingAs($suspended)->post(route('posts.store', $ownThread), ['body' => 'Blocked reply'])->assertForbidden();
    $this->actingAs($suspended)->post(route('comments.store', $ownReply), ['body' => 'Blocked comment'])->assertForbidden();
    $this->actingAs($suspended)->put(route('threads.update', $ownThread), [
        'title' => 'Blocked edit',
        'body' => 'Blocked edit body content.',
    ])->assertForbidden();
    $this->actingAs($suspended)->delete(route('comments.destroy', $ownComment))->assertForbidden();
});

test('locked threads cannot receive new replies or comments', function () {
    $member = User::factory()->create();
    $admin = User::factory()->admin()->create();
    $thread = Thread::factory()->locked()->create();

    $this->actingAs($member)
        ->post(route('posts.store', $thread), ['body' => 'Reply on locked thread'])
        ->assertForbidden();

    $this->actingAs($admin)
        ->post(route('posts.store', $thread), ['body' => 'Even admin cannot reply while locked'])
        ->assertForbidden();

    $this->actingAs($member)
        ->post(route('comments.store', $thread->openingPost), ['body' => 'Comment on locked thread'])
        ->assertForbidden();

    $this->get(route('threads.show', $thread))
        ->assertOk()
        ->assertSee('Locked')
        ->assertSee('This thread is locked');
});

test('hidden threads, posts, and comments are restricted to assigned moderators and admins', function () {
    $category = Category::factory()->create();
    $assignedMod = User::factory()->moderator()->create();
    $otherMod = User::factory()->moderator()->create();
    $member = User::factory()->create();
    $category->moderators()->attach($assignedMod->id);

    $hiddenThread = Thread::factory()->hidden()->create([
        'category_id' => $category->id,
        'title' => 'Secret Hidden Thread',
    ]);

    $visibleThread = Thread::factory()->create(['category_id' => $category->id]);
    $hiddenReply = Post::factory()->hidden()->create([
        'thread_id' => $visibleThread->id,
        'body' => 'Secret Hidden Reply Body',
    ]);
    $hiddenComment = Comment::factory()->hidden()->create([
        'post_id' => $visibleThread->openingPost->id,
        'body' => 'Secret Hidden Comment Body',
    ]);

    // Guests, members, and unassigned moderators cannot view hidden thread or see hidden replies/comments
    $this->get(route('threads.show', $hiddenThread))->assertForbidden();
    $this->actingAs($member)->get(route('threads.show', $hiddenThread))->assertForbidden();
    $this->actingAs($otherMod)->get(route('threads.show', $hiddenThread))->assertForbidden();

    $this->get('/')->assertOk()->assertDontSee('Secret Hidden Thread');
    $this->get(route('categories.show', $category))->assertOk()->assertDontSee('Secret Hidden Thread');

    $this->actingAs($member)
        ->get(route('threads.show', $visibleThread))
        ->assertOk()
        ->assertDontSee('Secret Hidden Reply Body')
        ->assertDontSee('Secret Hidden Comment Body');

    // Assigned moderator can view hidden thread and hidden posts/comments
    $this->actingAs($assignedMod)
        ->get(route('threads.show', $hiddenThread))
        ->assertOk()
        ->assertSee('Secret Hidden Thread')
        ->assertSee('Hidden');

    $this->actingAs($assignedMod)
        ->get(route('threads.show', $visibleThread))
        ->assertOk()
        ->assertSee('Secret Hidden Reply Body')
        ->assertSee('Secret Hidden Comment Body');
});

test('markdown is sanitized and user generated titles and comments are escaped', function () {
    $member = User::factory()->create();
    $category = Category::factory()->create();

    $this->actingAs($member)
        ->post('/threads', [
            'category_id' => $category->id,
            'title' => 'Safe Title <script>alert(1)</script>',
            'body' => "**Bold text**\n\n<script>alert('xss')</script>\n\n[Bad link](javascript:alert(1))\n\n[Good link](https://example.com)",
        ]);

    $thread = Thread::latest('id')->firstOrFail();

    $this->actingAs($member)
        ->post(route('comments.store', $thread->openingPost), [
            'body' => '<img src=x onerror=alert(1)> hello',
        ]);

    $response = $this->get(route('threads.show', $thread));

    $response->assertOk()
        ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
        ->assertSee('<strong>Bold text</strong>', false)
        ->assertSee('https://example.com', false)
        ->assertDontSee('<script>', false)
        ->assertDontSee('javascript:alert', false)
        ->assertDontSee('<img src=x', false)
        ->assertSee('&lt;img src=x onerror=alert(1)&gt; hello', false);
});

test('posting rate limit throttles excessive thread creation', function () {
    $member = User::factory()->create();
    $category = Category::factory()->create();

    for ($i = 1; $i <= 10; $i++) {
        $this->actingAs($member)
            ->post('/threads', [
                'category_id' => $category->id,
                'title' => "Rate limit test thread {$i}",
                'body' => 'Testing posting rate limit enforcement cleanly.',
            ])
            ->assertRedirect();
    }

    $this->actingAs($member)
        ->post('/threads', [
            'category_id' => $category->id,
            'title' => 'Rate limit test thread 11',
            'body' => 'This eleventh request within one minute must be throttled.',
        ])
        ->assertStatus(429);
});
