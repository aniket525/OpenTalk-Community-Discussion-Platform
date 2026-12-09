<?php

use App\Enums\GroupVisibility;
use App\Models\Category;
use App\Models\Post;
use App\Models\PostMedia;
use App\Models\Thread;
use App\Models\User;
use App\Services\GroupService;
use App\Services\SocialPostService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

function samplePngUpload(string $name = 'photo.png'): UploadedFile
{
    $bytes = base64_decode(
        'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==',
        true
    );

    return UploadedFile::fake()->createWithContent($name, $bytes);
}

function sampleMp4Upload(string $name = 'clip.mp4', int $extraBytes = 0): UploadedFile
{
    $header = "\x00\x00\x00\x18ftypisom\x00\x00\x02\x00isomiso2avc1mp41\x00\x00\x00\x08free";

    return UploadedFile::fake()->createWithContent($name, $header.str_repeat("\x00", $extraBytes));
}

function sampleWebmUpload(string $name = 'clip.webm'): UploadedFile
{
    $header = "\x1A\x45\xDF\xA3\x9F\x42\x86\x81\x01\x42\xF7\x81\x01\x42\xF2\x81\x04\x42\xF3\x81\x08\x42\x82\x84webm\x42\x87\x81\x02\x42\x85\x81\x02";

    return UploadedFile::fake()->createWithContent($name, $header);
}

function sampleMovUpload(string $name = 'clip.mov'): UploadedFile
{
    $header = "\x00\x00\x00\x14ftypqt  \x00\x00\x02\x00qt  \x00\x00\x00\x08mdat";

    return UploadedFile::fake()->createWithContent($name, $header);
}

test('member can publish social post with single image, multiple images up to four, and view via protected media route', function () {
    Storage::fake(config('adda.media.disk'));
    $user = User::factory()->create(['username' => 'media_img_user']);

    $this->actingAs($user)
        ->post(route('social.posts.store'), [
            'body' => 'Four clean shots from today.',
            'media' => [
                samplePngUpload('1.png'),
                samplePngUpload('2.png'),
                samplePngUpload('3.png'),
                samplePngUpload('4.png'),
            ],
        ])
        ->assertRedirect();

    $post = Post::query()->where('user_id', $user->id)->latest('id')->firstOrFail();
    expect($post->media)->toHaveCount(4);

    foreach ($post->media as $item) {
        expect($item->media_type)->toBe('image');
        Storage::disk($item->disk)->assertExists($item->path);

        $this->get(route('media.show', $item))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    // Five images exceed limit
    $this->actingAs($user)
        ->post(route('social.posts.store'), [
            'body' => 'Too many images.',
            'media' => [
                samplePngUpload('a.png'),
                samplePngUpload('b.png'),
                samplePngUpload('c.png'),
                samplePngUpload('d.png'),
                samplePngUpload('e.png'),
            ],
        ])
        ->assertSessionHasErrors('media');
});

test('member can publish mp4, webm, and mov videos and stream them responsively', function () {
    Storage::fake(config('adda.media.disk'));
    $user = User::factory()->create(['username' => 'media_vid_user']);

    foreach ([sampleMp4Upload(), sampleWebmUpload(), sampleMovUpload()] as $videoFile) {
        $this->actingAs($user)
            ->post(route('social.posts.store'), [
                'body' => 'Video update '.$videoFile->getClientOriginalName(),
                'media' => [$videoFile],
            ])
            ->assertRedirect();

        $post = Post::query()->where('user_id', $user->id)->latest('id')->firstOrFail();
        $media = $post->media->firstOrFail();

        expect($media->isVideo())->toBeTrue();
        Storage::disk($media->disk)->assertExists($media->path);

        $this->actingAs($user)
            ->get(route('social.posts.show', $post))
            ->assertOk()
            ->assertSee('<video', false)
            ->assertSee(route('media.show', $media), false);

        $this->get(route('media.show', $media))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }
});

test('rejects mixed images and videos, oversized uploads, and disguised unsafe files', function () {
    Storage::fake(config('adda.media.disk'));
    config()->set('adda.media.image_max_kb', 1);
    config()->set('adda.media.video_max_kb', 1);

    $user = User::factory()->create(['username' => 'media_sec_user']);

    // Mix image and video
    $this->actingAs($user)
        ->post(route('social.posts.store'), [
            'body' => 'Mixed media attempt',
            'media' => [samplePngUpload(), sampleMp4Upload()],
        ])
        ->assertSessionHasErrors('media');

    // Oversized image (> 1 KB configured above)
    $largePng = UploadedFile::fake()->createWithContent(
        'big.png',
        base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', true).str_repeat('A', 2048)
    );
    $this->actingAs($user)
        ->post(route('social.posts.store'), [
            'body' => 'Oversized image test',
            'media' => [$largePng],
        ])
        ->assertSessionHasErrors('media.*');

    // Oversized video (> 1 KB configured above)
    $this->actingAs($user)
        ->post(route('social.posts.store'), [
            'body' => 'Oversized video test',
            'media' => [sampleMp4Upload('big.mp4', 2048)],
        ])
        ->assertSessionHasErrors('media.*');

    // Disguised executable/script masquerading as mp4/png
    $fakeVideo = UploadedFile::fake()->createWithContent('evil.mp4', '<?php system($_GET["c"]); ?>');
    $this->actingAs($user)
        ->post(route('social.posts.store'), [
            'body' => 'Fake video test',
            'media' => [$fakeVideo],
        ])
        ->assertSessionHasErrors('media');

    $textFile = UploadedFile::fake()->createWithContent('notes.txt', 'plain text');
    $this->actingAs($user)
        ->post(route('social.posts.store'), [
            'body' => 'Text attachment',
            'media' => [$textFile],
        ])
        ->assertSessionHasErrors();
});

test('discussion threads and replies support uploading, editing, removing, and deleting media files', function () {
    Storage::fake(config('adda.media.disk'));
    $user = User::factory()->create(['username' => 'thread_media_user']);
    $category = Category::factory()->create(['is_active' => true]);

    $this->actingAs($user)
        ->post(route('threads.store'), [
            'category_id' => $category->id,
            'title' => 'Discussion with media attachments',
            'body' => 'Here is our architecture diagram and notes for review.',
            'media' => [samplePngUpload('arch.png')],
        ])
        ->assertRedirect();

    $thread = Thread::query()->latest('id')->firstOrFail();
    $opening = $thread->openingPost()->with('media')->firstOrFail();
    expect($opening->media)->toHaveCount(1);
    $originalMedia = $opening->media->first();

    // Post reply with video
    $this->actingAs($user)
        ->post(route('posts.store', $thread), [
            'body' => 'Here is a walkthrough clip.',
            'media' => [sampleMp4Upload('demo.mp4')],
        ])
        ->assertRedirect();

    $reply = $thread->replies()->with('media')->firstOrFail();
    expect($reply->media)->toHaveCount(1);

    $this->get(route('threads.show', $thread))
        ->assertOk()
        ->assertSee(route('media.show', $originalMedia), false)
        ->assertSee(route('media.show', $reply->media->first()), false);

    // Edit thread opening post: remove original image and attach a new image
    $this->actingAs($user)
        ->put(route('threads.update', $thread), [
            'category_id' => $category->id,
            'title' => 'Discussion with replaced media',
            'body' => 'Updated architecture diagram attached cleanly.',
            'remove_media' => [$originalMedia->id],
            'media' => [samplePngUpload('arch-v2.png')],
        ])
        ->assertRedirect();

    Storage::disk($originalMedia->disk)->assertMissing($originalMedia->path);
    expect(PostMedia::find($originalMedia->id))->toBeNull();
    $newMedia = $opening->fresh('media')->media->firstOrFail();
    Storage::disk($newMedia->disk)->assertExists($newMedia->path);

    // Permanent delete cleans up files from storage
    $replyMedia = $reply->media->firstOrFail();
    $thread->forceDelete();
    Storage::disk($newMedia->disk)->assertMissing($newMedia->path);
    Storage::disk($replyMedia->disk)->assertMissing($replyMedia->path);
});

test('media delivery enforces post visibility, group membership, and soft-delete boundaries', function () {
    Storage::fake(config('adda.media.disk'));
    $owner = User::factory()->create(['username' => 'media_owner']);
    $outsider = User::factory()->create(['username' => 'media_outsider']);

    // Private group post media
    $privateGroup = app(GroupService::class)->createGroup($owner, [
        'name' => 'Private Media Builders',
        'visibility' => GroupVisibility::Private->value,
    ]);
    $groupPost = app(SocialPostService::class)->createPost($owner, [
        'body' => 'Internal diagram inside private group',
        'group_id' => $privateGroup->id,
        'visibility' => 'group',
    ], [samplePngUpload('secret.png')]);

    $mediaItem = $groupPost->media->firstOrFail();

    $this->get(route('media.show', $mediaItem))->assertForbidden();
    $this->actingAs($outsider)->get(route('media.show', $mediaItem))->assertForbidden();
    $this->actingAs($owner)->get(route('media.show', $mediaItem))->assertOk();

    // Soft-deleting post blocks access with 404 while preserving file until forceDelete
    $groupPost->delete();
    $this->actingAs($owner)->get(route('media.show', $mediaItem))->assertNotFound();
    Storage::disk($mediaItem->disk)->assertExists($mediaItem->path);

    $groupPost->forceDelete();
    Storage::disk($mediaItem->disk)->assertMissing($mediaItem->path);
});

test('theme toggle endpoint persists user preference and cookie across requests', function () {
    $user = User::factory()->create(['username' => 'theme_tester']);

    $this->actingAs($user)
        ->postJson(route('theme.update'), ['theme' => 'light'])
        ->assertOk()
        ->assertJson(['theme' => 'light'])
        ->assertCookie('adda_theme', 'light');

    expect($user->fresh()->preferences?->theme)->toBe('light');

    $this->actingAs($user)
        ->get(route('home'))
        ->assertOk()
        ->assertSee('data-theme="light"', false);

    $this->postJson(route('theme.update'), ['theme' => 'dark'])
        ->assertOk()
        ->assertJson(['theme' => 'dark'])
        ->assertCookie('adda_theme', 'dark');
});
