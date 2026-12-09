<?php

use App\Models\Category;
use App\Models\Comment;
use App\Models\Post;
use App\Models\Thread;
use App\Models\User;

test('guests can browse home, active categories, and visible threads with pagination', function () {
    $activeCategory = Category::factory()->create(['name' => 'Engineering', 'slug' => 'engineering']);
    $inactiveCategory = Category::factory()->inactive()->create(['name' => 'Archived', 'slug' => 'archived']);

    $pinned = Thread::factory()->pinned()->create([
        'category_id' => $activeCategory->id,
        'title' => 'Pinned Architecture Guide',
    ]);

    Thread::factory()->count(16)->create([
        'category_id' => $activeCategory->id,
    ]);

    Thread::factory()->create([
        'category_id' => $inactiveCategory->id,
        'title' => 'Hidden Inactive Category Thread',
    ]);

    $this->get('/')
        ->assertOk()
        ->assertSee('Engineering')
        ->assertDontSee('Archived')
        ->assertSee('Pinned Architecture Guide')
        ->assertSee('Next');

    $this->get('/categories/engineering')
        ->assertOk()
        ->assertSee('Engineering')
        ->assertSee('Pinned Architecture Guide')
        ->assertSee('Pinned');

    $this->get('/categories/engineering?sort=popular')->assertOk();
    $this->get('/categories/engineering?sort=newest')->assertOk();
    $this->get('/categories/engineering?sort=replies')->assertOk();

    $this->get('/categories/archived')->assertForbidden();

    $this->get(route('threads.show', $pinned))
        ->assertOk()
        ->assertSee('Pinned Architecture Guide')
        ->assertSee(strtok($pinned->openingPost->body, "\n"));
});

test('verified member can create a thread with automatic opening post', function () {
    $member = User::factory()->create();
    $category = Category::factory()->create(['slug' => 'general']);

    $this->actingAs($member)
        ->get('/threads/create?category=general')
        ->assertOk()
        ->assertSee('Start a thread');

    $response = $this->actingAs($member)
        ->post('/threads', [
            'category_id' => $category->id,
            'title' => 'Indexing strategies for forum threads',
            'body' => 'Composite indexes on category, pinned, and last_posted_at keep listings fast.',
        ]);

    $thread = Thread::where('title', 'Indexing strategies for forum threads')->firstOrFail();

    $response->assertRedirect(route('threads.show', $thread));

    expect($thread->user_id)->toBe($member->id)
        ->and($thread->posts_count)->toBe(1)
        ->and($thread->opening_post_id)->not->toBeNull()
        ->and($thread->openingPost)->not->toBeNull()
        ->and($thread->openingPost->is_opening)->toBeTrue()
        ->and($thread->openingPost->thread_id)->toBe($thread->id)
        ->and($thread->openingPost->body)->toContain('Composite indexes');
});

test('thread creation rejects inactive categories and invalid payloads', function () {
    $member = User::factory()->create();
    $inactive = Category::factory()->inactive()->create();

    $this->actingAs($member)
        ->post('/threads', [
            'category_id' => $inactive->id,
            'title' => 'Valid looking title',
            'body' => 'Body with enough characters to pass length.',
        ])
        ->assertSessionHasErrors('category_id');

    $this->actingAs($member)
        ->post('/threads', [
            'category_id' => $inactive->id,
            'title' => 'Hi',
            'body' => 'Short',
        ])
        ->assertSessionHasErrors(['category_id', 'title', 'body']);
});

test('verified member can reply to threads in chronological order with pagination', function () {
    $member = User::factory()->create();
    $thread = Thread::factory()->create();

    $this->actingAs($member)
        ->post(route('posts.store', $thread), [
            'body' => 'First chronological reply.',
        ])
        ->assertRedirect(route('threads.show', $thread));

    $thread->refresh();
    expect($thread->posts_count)->toBe(2);

    Post::factory()->count(16)->create(['thread_id' => $thread->id]);

    $this->get(route('threads.show', $thread))
        ->assertOk()
        ->assertSee('First chronological reply.')
        ->assertSee('Next');
});

test('verified member can comment on opening posts and replies', function () {
    $member = User::factory()->create();
    $thread = Thread::factory()->create();
    $reply = Post::factory()->create(['thread_id' => $thread->id]);

    $this->actingAs($member)
        ->post(route('comments.store', $thread->openingPost), [
            'body' => 'Comment on opening post.',
        ])
        ->assertRedirect(route('threads.show', $thread));

    $this->actingAs($member)
        ->post(route('comments.store', $reply), [
            'body' => 'Comment on reply post.',
        ])
        ->assertRedirect(route('threads.show', $thread));

    $this->get(route('threads.show', $thread))
        ->assertOk()
        ->assertSee('Comment on opening post.')
        ->assertSee('Comment on reply post.');
});

test('member can edit and soft-delete own thread, reply, and comment while preserving relationships', function () {
    $member = User::factory()->create();
    $category = Category::factory()->create();
    $thread = Thread::factory()->create([
        'category_id' => $category->id,
        'user_id' => $member->id,
    ]);
    $reply = Post::factory()->create([
        'thread_id' => $thread->id,
        'user_id' => $member->id,
    ]);
    $thread->update(['posts_count' => 2]);
    $comment = Comment::factory()->create([
        'post_id' => $reply->id,
        'user_id' => $member->id,
    ]);

    // Edit thread & opening post
    $this->actingAs($member)
        ->get(route('threads.edit', $thread))
        ->assertOk();

    $this->actingAs($member)
        ->put(route('threads.update', $thread), [
            'category_id' => $category->id,
            'title' => 'Updated Thread Heading',
            'body' => 'Updated opening post body content.',
        ])
        ->assertRedirect(route('threads.show', $thread));

    expect($thread->fresh()->title)->toBe('Updated Thread Heading')
        ->and($thread->openingPost->fresh()->body)->toBe('Updated opening post body content.')
        ->and($thread->openingPost->fresh()->edited_at)->not->toBeNull();

    // Edit & delete comment
    $this->actingAs($member)
        ->put(route('comments.update', $comment), ['body' => 'Edited comment text'])
        ->assertRedirect(route('threads.show', $thread));

    expect($comment->fresh()->body)->toBe('Edited comment text');

    $this->actingAs($member)
        ->delete(route('comments.destroy', $comment))
        ->assertRedirect(route('threads.show', $thread));

    expect(Comment::find($comment->id))->toBeNull()
        ->and(Comment::withTrashed()->find($comment->id))->not->toBeNull();

    // Edit & delete reply (opening post cannot be deleted directly)
    $this->actingAs($member)
        ->delete(route('posts.destroy', $thread->openingPost))
        ->assertForbidden();

    $this->actingAs($member)
        ->put(route('posts.update', $reply), ['body' => 'Edited reply body'])
        ->assertRedirect(route('threads.show', $thread));

    expect($reply->fresh()->body)->toBe('Edited reply body');

    $this->actingAs($member)
        ->delete(route('posts.destroy', $reply))
        ->assertRedirect(route('threads.show', $thread));

    expect(Post::find($reply->id))->toBeNull()
        ->and(Post::withTrashed()->find($reply->id))->not->toBeNull()
        ->and($thread->fresh()->posts_count)->toBe(1);

    // Delete thread
    $this->actingAs($member)
        ->delete(route('threads.destroy', $thread))
        ->assertRedirect(route('categories.show', $category));

    expect(Thread::find($thread->id))->toBeNull()
        ->and(Thread::withTrashed()->find($thread->id))->not->toBeNull();
});
