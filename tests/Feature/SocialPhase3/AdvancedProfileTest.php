<?php

use App\Enums\ProfileRoleKey;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Post;
use App\Models\Thread;
use App\Models\User;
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
            'website' => 'https://adda.example.com',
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
