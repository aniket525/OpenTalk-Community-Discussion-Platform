<?php

use App\Models\Category;
use App\Models\Post;
use App\Models\Thread;
use App\Models\User;

test('guests can search across thread titles, post content, and category names', function () {
    $engineering = Category::factory()->create(['name' => 'Backend Systems', 'slug' => 'backend-systems']);
    $design = Category::factory()->create(['name' => 'Visual Craft', 'slug' => 'visual-craft']);

    $titleMatch = Thread::factory()->withoutOpeningPost()->create([
        'category_id' => $design->id,
        'title' => 'Query optimization notes',
    ]);
    $titleOpening = Post::factory()->opening()->create([
        'thread_id' => $titleMatch->id,
        'user_id' => $titleMatch->user_id,
        'body' => 'Opening post body.',
    ]);
    $titleMatch->attachOpeningPost($titleOpening);

    $replyMatch = Thread::factory()->create([
        'category_id' => $design->id,
        'title' => 'General architecture thread',
    ]);
    Post::factory()->create([
        'thread_id' => $replyMatch->id,
        'body' => 'We solved this with composite indexing and pagination.',
    ]);

    $categoryMatch = Thread::factory()->create([
        'category_id' => $engineering->id,
        'title' => 'Connection pooling discussion',
    ]);

    $this->get('/search?q=optimization')
        ->assertOk()
        ->assertSee('Query')
        ->assertSee('<mark class="adda-mark">optimization</mark>', false)
        ->assertDontSee('Connection pooling discussion');

    $this->get('/search?q=composite+indexing')
        ->assertOk()
        ->assertSee('General architecture thread');

    $this->get('/search?q=Backend')
        ->assertOk()
        ->assertSee('Connection pooling discussion');
});

test('search excludes hidden threads, hidden posts, inactive categories, and deleted threads', function () {
    $active = Category::factory()->create();
    $inactive = Category::factory()->inactive()->create();

    $hiddenThread = Thread::factory()->hidden()->create([
        'category_id' => $active->id,
        'title' => 'Phantom Secret Topic',
    ]);

    $deletedThread = Thread::factory()->create([
        'category_id' => $active->id,
        'title' => 'Phantom Deleted Topic',
    ]);
    $deletedThread->delete();

    $inactiveThread = Thread::factory()->create([
        'category_id' => $inactive->id,
        'title' => 'Phantom Inactive Topic',
    ]);

    $visibleThread = Thread::factory()->create([
        'category_id' => $active->id,
        'title' => 'Public Thread',
    ]);
    Post::factory()->hidden()->create([
        'thread_id' => $visibleThread->id,
        'body' => 'Phantom Hidden Reply Keyword',
    ]);

    $this->get('/search?q=Phantom')
        ->assertOk()
        ->assertSee('No matching discussions')
        ->assertDontSee('Phantom Secret Topic')
        ->assertDontSee('Phantom Deleted Topic')
        ->assertDontSee('Phantom Inactive Topic')
        ->assertDontSee('Public Thread');
});

test('search validates short queries, handles empty results, and paginates matches', function () {
    $category = Category::factory()->create();
    $author = User::factory()->create();

    for ($i = 1; $i <= 17; $i++) {
        Thread::factory()->create([
            'category_id' => $category->id,
            'user_id' => $author->id,
            'title' => "Laravel Pagination Guide {$i}",
        ]);
    }

    $this->get('/search?q=a')
        ->assertSessionHasErrors('q');

    $this->get('/search?q=nonexistentkeyword999')
        ->assertOk()
        ->assertSee('No matching discussions');

    $this->get('/search?q=Laravel')
        ->assertOk()
        ->assertSee('Results (17)')
        ->assertSee('Next');
});

test('search escapes unsafe markup before highlighting', function () {
    $category = Category::factory()->create();
    Thread::factory()->create([
        'category_id' => $category->id,
        'title' => 'Alert <script>alert(1)</script> topic',
    ]);

    $this->get('/search?q=script')
        ->assertOk()
        ->assertDontSee('<script>alert(1)</script>', false)
        ->assertSee('<mark class="adda-mark">script</mark>', false);
});
