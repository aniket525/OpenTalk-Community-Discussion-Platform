<?php

use App\Models\Hashtag;
use App\Models\Post;
use App\Models\User;
use App\Notifications\SocialInteractionNotification;
use App\Services\HashtagService;
use App\Services\SocialPostService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

test('verified member can create social post with image, hashtags, and mentions', function () {
    Storage::fake(config('adda.media.disk'));

    $author = User::factory()->create(['username' => 'nadia_writes']);
    $mentioned = User::factory()->create(['username' => 'rafi_codes']);

    $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', true);
    $image = UploadedFile::fake()->createWithContent('photo.png', $pngBytes);

    $this->actingAs($author)
        ->post(route('social.posts.store'), [
            'body' => 'Shipping #ArtificialIntelligence tools with @rafi_codes #Python #python',
            'visibility' => 'public',
            'images' => [$image],
        ])
        ->assertRedirect();

    $post = Post::query()->where('user_id', $author->id)->latest('id')->firstOrFail();

    expect($post->hashtags)->toHaveCount(2)
        ->and($post->media)->toHaveCount(1)
        ->and(Hashtag::where('slug', 'artificialintelligence')->value('posts_count'))->toBe(1)
        ->and(Hashtag::where('slug', 'python')->value('posts_count'))->toBe(1);

    Storage::disk(config('adda.media.disk'))->assertExists($post->media->first()->path);

    expect($mentioned->notifications()->where('type', SocialInteractionNotification::class)->count())->toBe(1);

    $this->get(route('hashtags.show', 'ArtificialIntelligence'))
        ->assertOk()
        ->assertSee('#ArtificialIntelligence')
        ->assertSee('Shipping');
});

test('member can like, repost, reply, quote, bookmark, edit, and delete social posts cleanly', function () {
    $author = User::factory()->create(['username' => 'sami_author']);
    $reader = User::factory()->create(['username' => 'tara_reader']);

    $post = app(SocialPostService::class)->createPost($author, [
        'body' => 'First timeline post #Laravel',
        'visibility' => 'public',
    ]);

    // Like and toggle unlike
    $this->actingAs($reader)->post(route('social.posts.like', $post))->assertRedirect();
    expect($post->fresh()->likes_count)->toBe(1);

    $this->actingAs($reader)->post(route('social.posts.like', $post))->assertRedirect();
    expect($post->fresh()->likes_count)->toBe(0);

    // Re-like twice should only send one notification
    $this->actingAs($reader)->post(route('social.posts.like', $post))->assertRedirect();
    expect($author->notifications()->where('data->type', 'like')->count())->toBe(1);

    // Repost & bookmark
    $this->actingAs($reader)->post(route('social.posts.repost', $post))->assertRedirect();
    $this->actingAs($reader)->post(route('social.posts.bookmark', $post))->assertRedirect();
    expect($post->fresh()->reposts_count)->toBe(1)
        ->and($reader->bookmarkedPosts()->where('posts.id', $post->id)->exists())->toBeTrue();

    // Reply
    $this->actingAs($reader)->post(route('social.posts.reply', $post), [
        'body' => 'Great post @sami_author!',
    ])->assertRedirect();
    expect($post->fresh()->comments_count)->toBe(1);

    // Quote post
    $this->actingAs($reader)->post(route('social.posts.store'), [
        'body' => 'Adding my perspective here.',
        'quoted_post_id' => $post->id,
    ])->assertRedirect();

    $quote = Post::query()->where('quoted_post_id', $post->id)->firstOrFail();
    $this->get(route('social.posts.show', $quote))
        ->assertOk()
        ->assertSee('First timeline post');

    // Unauthorized edit/delete blocked; owner can edit and delete
    $this->actingAs($reader)->put(route('social.posts.update', $post), ['body' => 'Hacked'])->assertForbidden();
    $this->actingAs($reader)->delete(route('social.posts.destroy', $post))->assertForbidden();

    $this->actingAs($author)->put(route('social.posts.update', $post), [
        'body' => 'Edited timeline post #Livewire',
    ])->assertRedirect(route('social.posts.show', $post));

    expect($post->fresh()->body)->toBe('Edited timeline post #Livewire')
        ->and(Hashtag::where('slug', 'laravel')->value('posts_count'))->toBe(0)
        ->and(Hashtag::where('slug', 'livewire')->value('posts_count'))->toBe(1);

    $this->actingAs($author)->delete(route('social.posts.destroy', $post))->assertRedirect(route('home'));
    expect(Post::withTrashed()->find($post->id)->trashed())->toBeTrue();
});

test('hashtag follow, trending ranking, following feed, and muted words filter properly', function () {
    $alice = User::factory()->create(['username' => 'alice_follow']);
    $bob = User::factory()->create(['username' => 'bob_writer']);
    $charlie = User::factory()->create(['username' => 'charlie_muted']);

    $alice->following()->attach($bob->id, ['status' => 'accepted', 'accepted_at' => now()]);
    $alice->mutedWords()->create(['word' => 'spoiler']);

    $service = app(SocialPostService::class);
    $bobPost = $service->createPost($bob, ['body' => 'Learning #Rust today']);
    $spoilerPost = $service->createPost($charlie, ['body' => 'Huge movie spoiler #Cinema']);
    $privateAuthor = User::factory()->create(['username' => 'private_author']);
    $privateAuthor->privacySettings()->create(['is_private' => true, 'profile_visibility' => 'followers']);
    $service->createPost($privateAuthor, ['body' => 'Followers-only secret #Rust']);

    $rustTag = Hashtag::where('slug', 'rust')->firstOrFail();

    $this->actingAs($alice)
        ->post(route('hashtags.follow', $rustTag->slug))
        ->assertRedirect();

    expect($rustTag->fresh()->followers_count)->toBe(1);

    // Following feed includes bobPost and excludes spoilerPost / privateAuthor
    $this->actingAs($alice)
        ->get(route('home', ['tab' => 'following']))
        ->assertOk()
        ->assertSee('Learning')
        ->assertDontSee('Huge movie spoiler')
        ->assertDontSee('Followers-only secret');

    // Muted word hides spoilerPost from For You & Latest feeds too
    $this->actingAs($alice)
        ->get(route('home', ['tab' => 'latest']))
        ->assertOk()
        ->assertDontSee('Huge movie spoiler')
        ->assertDontSee('Followers-only secret');

    $trending = app(HashtagService::class)->trending(5);
    expect($trending->pluck('slug')->contains('rust'))->toBeTrue();
});
