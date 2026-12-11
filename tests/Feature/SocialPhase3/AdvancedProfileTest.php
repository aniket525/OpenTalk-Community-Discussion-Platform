<?php

use App\Enums\ProfileRoleKey;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Post;
use App\Models\Thread;
use App\Models\User;
use App\Services\ThreadService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

test('member can customize extended profile, avatar, cover, skills, interests, and descriptive badges without changing global role', function () {
    Storage::fake('public');

    $user = User::factory()->create(['username' => 'zoya_dev']);
    $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', true);
    $jpgBytes = base64_decode('/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA=', true);
    $avatar = UploadedFile::fake()->createWithContent('avatar.png', $pngBytes);
    $cover = UploadedFile::fake()->createWithContent('cover.jpg', $jpgBytes);

    $this->actingAs($user)
        ->put(route('profiles.update', $user), [
            'name' => 'Zoya Khan',
            'username' => 'zoya_dev',
            'bio' => 'Principal architect and researcher.',
            'location' => 'Dhaka, BD',
            'website' => 'https://opentalk.example.com',
            'education' => 'MSc Computer Science',
            'profession' => 'Software Architect',
            'role' => 'admin',
            'role_keys' => [
                ProfileRoleKey::Developer->value,
                ProfileRoleKey::Researcher->value,
            ],
            'skills_text' => 'Laravel, MySQL, Livewire',
            'interests_text' => 'Distributed Systems, Cryptography',
            'avatar' => $avatar,
            'cover' => $cover,
        ])
        ->assertRedirect(route('profiles.show', 'zoya_dev'));

    $user->refresh();

    expect($user->role)->toBe(UserRole::Member)
        ->and($user->profile->location)->toBe('Dhaka, BD')
        ->and($user->profile->profession)->toBe('Software Architect')
        ->and($user->profile->avatar_path)->not->toBeNull()
        ->and($user->profile->cover_path)->not->toBeNull()
        ->and($user->profileRoles)->toHaveCount(2)
        ->and($user->skills)->toHaveCount(3)
        ->and($user->interests)->toHaveCount(2);

    Storage::disk('public')->assertExists($user->profile->avatar_path);
    Storage::disk('public')->assertExists($user->profile->cover_path);

    $this->get(route('profiles.show', $user))
        ->assertOk()
        ->assertSee('Developer')
        ->assertSee('Researcher')
        ->assertSee('Laravel')
        ->assertSee('Software Architect');

    $oldAvatar = $user->profile->avatar_path;

    $this->actingAs($user)
        ->put(route('profiles.update', $user), [
            'name' => 'Zoya Khan',
            'username' => 'zoya_dev',
            'remove_avatar' => '1',
        ])
        ->assertRedirect(route('profiles.show', 'zoya_dev'));

    expect($user->fresh()->profile->avatar_path)->toBeNull();
    Storage::disk('public')->assertMissing($oldAvatar);
});

test('fake or malicious file disguised with image extension is rejected on upload', function () {
    Storage::fake('public');
    $user = User::factory()->create();

    $forgedFile = UploadedFile::fake()->createWithContent('payload.jpg', '<?php echo "unsafe"; ?>');

    $this->actingAs($user)
        ->put(route('profiles.update', $user), [
            'name' => $user->name,
            'username' => $user->username,
            'avatar' => $forgedFile,
        ])
        ->assertSessionHasErrors('avatar');

    expect($user->fresh()->profile?->avatar_path)->toBeNull();
});

test('profile privacy settings enforce followers-only profile and likes visibility on backend', function () {
    $owner = User::factory()->create(['username' => 'private_owner']);
    $follower = User::factory()->create(['username' => 'approved_follower']);
    $stranger = User::factory()->create(['username' => 'curious_stranger']);
    $category = Category::factory()->create();

    $thread = Thread::factory()->create([
        'category_id' => $category->id,
        'user_id' => $owner->id,
        'title' => 'Private Owner Secret Thread',
    ]);

    $likedPost = Post::create([
        'user_id' => $follower->id,
        'body' => 'Liked secret post body.',
        'is_opening' => false,
        'visibility' => 'public',
    ]);
    $owner->likedPosts()->attach($likedPost->id, ['created_at' => now()]);

    $owner->privacySettings()->create([
        'is_private' => true,
        'require_follow_approval' => true,
        'profile_visibility' => 'followers',
        'activity_visibility' => 'followers',
        'likes_visibility' => 'private',
    ]);

    $follower->following()->attach($owner->id, [
        'status' => 'accepted',
        'accepted_at' => now(),
    ]);

    // Stranger cannot see private threads or likes
    $this->actingAs($stranger)
        ->get(route('profiles.show', $owner))
        ->assertOk()
        ->assertSee('This profile is restricted')
        ->assertDontSee('Private Owner Secret Thread');

    // Approved follower can view profile and posts tab, but NOT likes tab (likes_visibility = private)
    $this->actingAs($follower)
        ->get(route('profiles.show', $owner))
        ->assertOk()
        ->assertSee('Private Owner Secret Thread');

    $this->actingAs($follower)
        ->get(route('profiles.show', ['user' => $owner, 'tab' => 'likes']))
        ->assertOk()
        ->assertSee('Likes hidden')
        ->assertDontSee('Liked secret post body.');

    // Owner can view everything
    $this->actingAs($owner)
        ->get(route('profiles.show', ['user' => $owner, 'tab' => 'likes']))
        ->assertOk()
        ->assertSee('Liked secret post body.');
});

test('avatar and cover URLs use root-relative storage paths across profile, sidebar, posts, discussions, and suggested members', function () {
    Storage::fake('public');

    $user = User::factory()->create(['username' => 'img_everywhere']);
    $viewer = User::factory()->create(['username' => 'img_viewer']);
    $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', true);

    $this->actingAs($user)
        ->put(route('profiles.update', $user), [
            'name' => 'Everywhere Avatar',
            'username' => 'img_everywhere',
            'avatar' => UploadedFile::fake()->createWithContent('avatar.png', $pngBytes),
            'cover' => UploadedFile::fake()->createWithContent('cover.png', $pngBytes),
        ])
        ->assertRedirect(route('profiles.show', 'img_everywhere'));

    $user->refresh();
    $avatarUrl = $user->avatarUrl();
    $coverUrl = $user->coverUrl();

    expect($avatarUrl)->toStartWith('/storage/avatars/')
        ->and($coverUrl)->toStartWith('/storage/covers/');

    // Sidebar avatar + profile page + edit preview
    $this->actingAs($user)->get(route('profiles.show', $user))->assertOk()->assertSee($avatarUrl, false)->assertSee($coverUrl, false);
    $this->actingAs($user)->get(route('profiles.edit', $user))->assertOk()->assertSee($avatarUrl, false)->assertSee($coverUrl, false);

    // Posts & Discussions render author avatar
    $category = Category::factory()->create(['is_active' => true]);
    $thread = app(ThreadService::class)->createThread($user, $category, [
        'title' => 'Discussion with author avatar',
        'body' => 'Thread opening body for avatar check.',
    ]);
    $this->actingAs($viewer)->get(route('threads.show', $thread))->assertOk()->assertSee($avatarUrl, false);
    $this->actingAs($viewer)->get(route('explore.index'))->assertOk()->assertSee($avatarUrl, false);
});

test('failed profile image update preserves existing stored avatar and cleans up only after successful replacement', function () {
    Storage::fake('public');
    $user = User::factory()->create(['username' => 'atomic_img_user']);
    $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', true);

    $this->actingAs($user)
        ->put(route('profiles.update', $user), [
            'name' => 'Atomic User',
            'username' => 'atomic_img_user',
            'avatar' => UploadedFile::fake()->createWithContent('orig-avatar.png', $pngBytes),
            'cover' => UploadedFile::fake()->createWithContent('orig-cover.png', $pngBytes),
        ])
        ->assertRedirect();

    $origAvatar = $user->fresh()->profile->avatar_path;
    $origCover = $user->fresh()->profile->cover_path;

    // Upload a valid new avatar alongside a forged cover image
    $forgedCover = UploadedFile::fake()->createWithContent('bad-cover.jpg', '<?php echo "evil"; ?>');
    $this->actingAs($user)
        ->put(route('profiles.update', $user), [
            'name' => 'Atomic User',
            'username' => 'atomic_img_user',
            'avatar' => UploadedFile::fake()->createWithContent('new-avatar.png', $pngBytes),
            'cover' => $forgedCover,
        ])
        ->assertSessionHasErrors('cover');

    expect($user->fresh()->profile->avatar_path)->toBe($origAvatar)
        ->and($user->fresh()->profile->cover_path)->toBe($origCover);
    Storage::disk('public')->assertExists($origAvatar);
    Storage::disk('public')->assertExists($origCover);

    // Replace both validly -> old files deleted and new files present
    $this->actingAs($user)
        ->put(route('profiles.update', $user), [
            'name' => 'Atomic User',
            'username' => 'atomic_img_user',
            'avatar' => UploadedFile::fake()->createWithContent('replaced-avatar.png', $pngBytes),
            'cover' => UploadedFile::fake()->createWithContent('replaced-cover.png', $pngBytes),
        ])
        ->assertRedirect();

    $newAvatar = $user->fresh()->profile->avatar_path;
    $newCover = $user->fresh()->profile->cover_path;

    expect($newAvatar)->not->toBe($origAvatar)
        ->and($newCover)->not->toBe($origCover);
    Storage::disk('public')->assertMissing($origAvatar);
    Storage::disk('public')->assertMissing($origCover);
    Storage::disk('public')->assertExists($newAvatar);
    Storage::disk('public')->assertExists($newCover);
});

test('repair-media-paths command normalizes malformed path prefixes safely', function () {
    $user = User::factory()->create(['username' => 'repair_path_user']);
    $profile = $user->profile()->create([
        'avatar_path' => '/storage/avatars\\sample.png',
        'cover_path' => 'public/covers/banner.png',
    ]);

    expect($user->fresh()->avatarUrl())->toBe('/storage/avatars/sample.png')
        ->and($user->fresh()->coverUrl())->toBe('/storage/covers/banner.png');

    $this->artisan('adda:repair-media-paths')->assertSuccessful();

    $profile->refresh();
    expect($profile->avatar_path)->toBe('avatars/sample.png')
        ->and($profile->cover_path)->toBe('covers/banner.png');
});
