<?php

use App\Enums\GroupRole;
use App\Enums\GroupVisibility;
use App\Models\BlockedUser;
use App\Models\Category;
use App\Models\Community;
use App\Models\Group;
use App\Models\GroupInvitation;
use App\Models\GroupMember;
use App\Models\Post;
use App\Models\PostMedia;
use App\Models\ProfilePrivacySetting;
use App\Models\Thread;
use App\Models\User;
use App\Models\UserFollower;
use App\Notifications\SocialInteractionNotification;
use App\Services\GroupService;
use App\Services\SocialPostService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

function phase14PngUpload(string $name = 'secret.png'): UploadedFile
{
    $bytes = base64_decode(
        'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==',
        true
    );

    return UploadedFile::fake()->createWithContent($name, $bytes);
}

test('unauthorized users cannot quote private, followers-only, group, blocked, hidden, or deactivated posts', function () {
    $owner = User::factory()->create(['username' => 'quote_owner']);
    $outsider = User::factory()->create(['username' => 'quote_outsider']);
    $follower = User::factory()->create(['username' => 'quote_follower']);
    $blocked = User::factory()->create(['username' => 'quote_blocked']);

    ProfilePrivacySetting::create([
        'user_id' => $owner->id,
        'is_private' => true,
        'require_follow_approval' => true,
        'profile_visibility' => 'followers',
        'activity_visibility' => 'followers',
        'likes_visibility' => 'followers',
        'message_permission' => 'followers',
    ]);

    UserFollower::create([
        'follower_id' => $follower->id,
        'following_id' => $owner->id,
        'status' => 'accepted',
        'accepted_at' => now(),
    ]);

    BlockedUser::create([
        'user_id' => $owner->id,
        'blocked_user_id' => $blocked->id,
        'created_at' => now(),
    ]);

    $service = app(SocialPostService::class);
    $followersPost = $service->createPost($owner, [
        'body' => 'Top secret followers-only update.',
        'visibility' => 'followers',
    ]);

    $privateGroup = Group::create([
        'owner_id' => $owner->id,
        'name' => 'Secret Quote Guild',
        'slug' => 'secret-quote-guild',
        'visibility' => GroupVisibility::Private,
        'join_policy' => 'approval',
    ]);
    GroupMember::create([
        'group_id' => $privateGroup->id,
        'user_id' => $owner->id,
        'role' => GroupRole::Owner,
        'status' => 'active',
        'joined_at' => now(),
    ]);
    $groupPost = $service->createPost($owner, [
        'body' => 'Private group exclusive post.',
        'group_id' => $privateGroup->id,
    ]);

    // Outsider cannot quote followers-only post or private group post
    $this->actingAs($outsider)
        ->post(route('social.posts.store'), [
            'body' => 'Trying to leak private post',
            'quoted_post_id' => $followersPost->id,
        ])
        ->assertSessionHasErrors('quoted_post_id');

    $this->actingAs($outsider)
        ->post(route('social.posts.store'), [
            'body' => 'Trying to leak group post',
            'quoted_post_id' => $groupPost->id,
        ])
        ->assertSessionHasErrors('quoted_post_id');

    // Blocked user cannot quote owner's posts
    $this->actingAs($blocked)
        ->post(route('social.posts.store'), [
            'body' => 'Blocked quote attempt',
            'quoted_post_id' => $followersPost->id,
        ])
        ->assertSessionHasErrors('quoted_post_id');

    // Accepted follower CAN quote the followers-only post cleanly
    $this->actingAs($follower)
        ->post(route('social.posts.store'), [
            'body' => 'Legitimate follower quote',
            'quoted_post_id' => $followersPost->id,
        ])
        ->assertRedirect();

    $quotePost = Post::where('user_id', $follower->id)->where('quoted_post_id', $followersPost->id)->firstOrFail();

    // Outsider viewing the follower's public quote post must NOT see the private quoted text
    $this->actingAs($outsider)
        ->get(route('social.posts.show', $quotePost))
        ->assertOk()
        ->assertSee('Legitimate follower quote')
        ->assertSee('Original post is unavailable.')
        ->assertDontSee('Top secret followers-only update.');

    // If the original post is hidden or soft-deleted later, even follower sees unavailable placeholder
    $followersPost->forceFill(['is_hidden' => true])->save();
    $this->actingAs($follower)
        ->get(route('social.posts.show', $quotePost))
        ->assertOk()
        ->assertSee('Original post is unavailable.')
        ->assertDontSee('Top secret followers-only update.');
});

test('non-members, banned users, and parent_id manipulation cannot bypass group reply authorization', function () {
    $owner = User::factory()->create(['username' => 'grp_owner_14']);
    $outsider = User::factory()->create(['username' => 'grp_outsider_14']);
    $bannedMember = User::factory()->create(['username' => 'grp_banned_14']);
    $activeMember = User::factory()->create(['username' => 'grp_active_14']);

    $publicGroup = Group::create([
        'owner_id' => $owner->id,
        'name' => 'Public Coding Club',
        'slug' => 'public-coding-club-14',
        'visibility' => GroupVisibility::Public,
        'join_policy' => 'open',
    ]);
    $privateGroup = Group::create([
        'owner_id' => $owner->id,
        'name' => 'Private Guild',
        'slug' => 'private-guild-14',
        'visibility' => GroupVisibility::Private,
        'join_policy' => 'approval',
    ]);

    foreach ([$publicGroup, $privateGroup] as $grp) {
        GroupMember::create([
            'group_id' => $grp->id,
            'user_id' => $owner->id,
            'role' => GroupRole::Owner,
            'status' => 'active',
            'joined_at' => now(),
        ]);
        GroupMember::create([
            'group_id' => $grp->id,
            'user_id' => $bannedMember->id,
            'role' => GroupRole::Member,
            'status' => 'banned',
            'joined_at' => now(),
        ]);
    }
    GroupMember::create([
        'group_id' => $publicGroup->id,
        'user_id' => $activeMember->id,
        'role' => GroupRole::Member,
        'status' => 'active',
        'joined_at' => now(),
    ]);

    $service = app(SocialPostService::class);
    $publicGroupPost = $service->createPost($owner, ['body' => 'Public group post', 'group_id' => $publicGroup->id]);
    $privateGroupPost = $service->createPost($owner, ['body' => 'Private group post', 'group_id' => $privateGroup->id]);

    // Outsider cannot reply to even a PUBLIC group post via HTTP without membership
    $this->actingAs($outsider)
        ->post(route('social.posts.reply', $publicGroupPost), ['body' => 'Drive-by reply'])
        ->assertForbidden();

    // Banned member cannot reply to public or private group posts
    $this->actingAs($bannedMember)
        ->post(route('social.posts.reply', $publicGroupPost), ['body' => 'Banned reply'])
        ->assertForbidden();

    // Direct service call supplying parent_id without group_id cannot bypass group membership
    expect(fn () => $service->createPost($outsider, [
        'body' => 'Parent ID bypass attempt',
        'parent_id' => $privateGroupPost->id,
    ]))->toThrow(ValidationException::class);

    // Supplying mismatched group_id alongside parent_id is rejected
    expect(fn () => $service->createPost($activeMember, [
        'body' => 'Mismatched group bypass',
        'parent_id' => $privateGroupPost->id,
        'group_id' => $publicGroup->id,
    ]))->toThrow(ValidationException::class);

    // Active member CAN legitimately reply to their group post
    $this->actingAs($activeMember)
        ->post(route('social.posts.reply', $publicGroupPost), ['body' => 'Valid member reply'])
        ->assertRedirect();

    $this->assertDatabaseHas('posts', [
        'parent_id' => $publicGroupPost->id,
        'group_id' => $publicGroup->id,
        'user_id' => $activeMember->id,
        'body' => 'Valid member reply',
    ]);
});

test('community visibility enforces active community checks and preserves public active community access', function () {
    $author = User::factory()->create(['username' => 'comm_author_14']);
    $viewer = User::factory()->create(['username' => 'comm_viewer_14']);

    $activeCommunity = Community::create([
        'name' => 'Active Systems',
        'slug' => 'active-systems-14',
        'is_active' => true,
    ]);
    $inactiveCommunity = Community::create([
        'name' => 'Archived Community',
        'slug' => 'archived-community-14',
        'is_active' => false,
    ]);

    $service = app(SocialPostService::class);
    $activePost = $service->createPost($author, [
        'body' => 'Public active community discussion',
        'community_id' => $activeCommunity->id,
        'visibility' => 'community',
    ]);

    $inactivePost = Post::create([
        'user_id' => $author->id,
        'community_id' => $inactiveCommunity->id,
        'body' => 'Post in deactivated community',
        'visibility' => 'community',
        'is_opening' => false,
    ]);

    // Posting with visibility=community without active community_id fails validation
    $this->actingAs($author)
        ->post(route('social.posts.store'), [
            'body' => 'Orphan community post',
            'visibility' => 'community',
        ])
        ->assertSessionHasErrors('community_id');

    $this->actingAs($author)
        ->post(route('social.posts.store'), [
            'body' => 'Inactive community post',
            'community_id' => $inactiveCommunity->id,
            'visibility' => 'community',
        ])
        ->assertSessionHasErrors('community_id');

    // Active community post remains browsable by public viewers per product design
    $this->actingAs($viewer)
        ->get(route('social.posts.show', $activePost))
        ->assertOk()
        ->assertSee('Public active community discussion');

    // Inactive community post is forbidden to regular users and hidden from search/profile
    $this->actingAs($viewer)
        ->get(route('social.posts.show', $inactivePost))
        ->assertForbidden();

    $this->actingAs($viewer)
        ->get(route('profiles.show', $author))
        ->assertOk()
        ->assertDontSee('Post in deactivated community');
});

test('bidirectional blocking hides content, blocks direct URLs, search, explore, and notifications', function () {
    $alice = User::factory()->create(['username' => 'alice_block_14']);
    $bob = User::factory()->create(['username' => 'bob_block_14']);

    $category = Category::factory()->create(['is_active' => true]);
    $thread = Thread::factory()->for($alice, 'author')->for($category)->create([
        'title' => 'Alice Secret Thread Title 14',
    ]);

    $service = app(SocialPostService::class);
    $alicePost = $service->createPost($alice, ['body' => 'Alice social update xyz14']);

    // Bob likes Alice's post BEFORE blocking
    $this->actingAs($bob)->post(route('social.posts.like', $alicePost));

    // Alice blocks Bob via settings
    $this->actingAs($alice)
        ->post(route('settings.blocked.store'), ['username' => $bob->username])
        ->assertRedirect();

    // Neither Alice nor Bob can access each other's direct post URL or thread or follow
    $this->actingAs($bob)->get(route('social.posts.show', $alicePost))->assertForbidden();
    $this->actingAs($alice)->get(route('social.posts.show', $alicePost))->assertOk();
    $this->actingAs($bob)->get(route('threads.show', $thread))->assertForbidden();

    // Bidirectional: Alice also cannot view a post created by Bob
    $bobPost = $service->createPost($bob, ['body' => 'Bob social update xyz14']);
    $this->actingAs($alice)->get(route('social.posts.show', $bobPost))->assertForbidden();

    // Search and Explore do not expose blocked user's threads, posts, or profile
    $this->actingAs($bob)
        ->get(route('search.index', ['q' => 'xyz14', 'type' => 'posts']))
        ->assertOk()
        ->assertDontSee('Alice social update xyz14');

    $this->actingAs($bob)
        ->get(route('search.index', ['q' => 'Alice Secret Thread', 'type' => 'threads']))
        ->assertOk()
        ->assertDontSee('Alice Secret Thread Title 14');

    $this->actingAs($bob)
        ->get(route('search.index', ['q' => 'alice_block_14', 'type' => 'users']))
        ->assertOk()
        ->assertSee('Results (0)')
        ->assertDontSee('@alice_block_14');

    // Bob mentions Alice: Alice must NOT receive a mention notification from a blocked user
    $notifCountBeforeMention = $alice->fresh()->notifications()->count();
    $service->createPost($bob, ['body' => 'Hey @alice_block_14 notice me']);
    expect($alice->fresh()->notifications()->count())->toBe($notifCountBeforeMention)
        ->and($alice->fresh()->notifications()->where('data->type', 'mention')->count())->toBe(0);
});

test('deactivated and suspended users cannot bypass restrictions or keep active sessions', function () {
    $deactivated = User::factory()->create(['username' => 'deact_14', 'is_active' => false]);
    $suspended = User::factory()->create([
        'username' => 'susp_14',
        'suspended_until' => now()->addDays(3),
        'suspended_reason' => 'Spam test',
    ]);
    $author = User::factory()->create(['username' => 'active_author_14']);
    $post = app(SocialPostService::class)->createPost($author, ['body' => 'Target post for checks']);

    // Deactivated user's profile returns 404 to normal viewers
    $this->actingAs($author)
        ->get(route('profiles.show', $deactivated))
        ->assertNotFound();

    // Session tracking middleware immediately logs out deactivated account on authenticated request
    $this->actingAs($deactivated)
        ->get(route('settings.index'))
        ->assertRedirect(route('login'));
    $this->assertGuest();

    // Suspended user cannot publish posts, reply, like, repost, or follow
    $this->actingAs($suspended)->post(route('social.posts.store'), ['body' => 'Bypass'])->assertForbidden();
    $this->actingAs($suspended)->post(route('social.posts.reply', $post), ['body' => 'Bypass'])->assertForbidden();
    $this->actingAs($suspended)->post(route('social.posts.like', $post))->assertForbidden();
    $this->actingAs($suspended)->post(route('follows.toggle', $author))->assertForbidden();
});

test('private and restricted media cannot be downloaded by unauthorized users', function () {
    Storage::fake('public');

    $owner = User::factory()->create(['username' => 'media_owner_14']);
    $outsider = User::factory()->create(['username' => 'media_outsider_14']);
    $follower = User::factory()->create(['username' => 'media_follower_14']);

    UserFollower::create([
        'follower_id' => $follower->id,
        'following_id' => $owner->id,
        'status' => 'accepted',
        'accepted_at' => now(),
    ]);

    $service = app(SocialPostService::class);
    $followersMediaPost = $service->createPost($owner, [
        'body' => 'Followers photo',
        'visibility' => 'followers',
    ], [phase14PngUpload('followers.png')]);

    $media = PostMedia::where('post_id', $followersMediaPost->id)->firstOrFail();

    // Outsider gets 403 on private media URL
    $this->actingAs($outsider)
        ->get(route('media.show', $media))
        ->assertForbidden();

    // Accepted follower gets 200
    $this->actingAs($follower)
        ->get(route('media.show', $media))
        ->assertOk();

    // After owner blocks follower, follower immediately gets 403
    BlockedUser::create([
        'user_id' => $owner->id,
        'blocked_user_id' => $follower->id,
        'created_at' => now(),
    ]);

    $this->actingAs($follower)
        ->get(route('media.show', $media))
        ->assertForbidden();
});

test('notification visit blocks access to unauthorized posts and liked-post tabs respect visibility', function () {
    $owner = User::factory()->create(['username' => 'notif_owner_14']);
    $viewer = User::factory()->create(['username' => 'notif_viewer_14']);

    $privateGroup = Group::create([
        'owner_id' => $owner->id,
        'name' => 'Private Notif Group',
        'slug' => 'private-notif-group-14',
        'visibility' => GroupVisibility::Private,
        'join_policy' => 'approval',
    ]);
    GroupMember::create([
        'group_id' => $privateGroup->id,
        'user_id' => $owner->id,
        'role' => GroupRole::Owner,
        'status' => 'active',
        'joined_at' => now(),
    ]);
    $secretGroupPost = app(SocialPostService::class)->createPost($owner, [
        'body' => 'Hidden group discussion secret14',
        'group_id' => $privateGroup->id,
    ]);

    // Simulate an old notification pointing at the private group post
    $viewer->notify(new SocialInteractionNotification(
        eventType: 'reply',
        actorName: $owner->name,
        actorUsername: $owner->username,
        title: 'New reply',
        excerpt: 'replied to a discussion',
        url: route('social.posts.show', $secretGroupPost),
        meta: ['post_id' => $secretGroupPost->id],
    ));
    $notification = $viewer->notifications()->firstOrFail();

    $this->actingAs($viewer)
        ->get(route('notifications.visit', $notification))
        ->assertRedirect(route('notifications.index'))
        ->assertSessionHas('error', 'The referenced discussion is no longer available.');

    // Viewer liked a followers-only post while following, later unfollowed -> profile likes tab must not leak it
    $likedPrivate = app(SocialPostService::class)->createPost($owner, [
        'body' => 'Liked secret followers post 14',
        'visibility' => 'followers',
    ]);
    $viewer->likedPosts()->attach($likedPrivate->id, ['created_at' => now()]);

    $this->actingAs(User::factory()->create())
        ->get(route('profiles.show', ['user' => $viewer, 'tab' => 'likes']))
        ->assertOk()
        ->assertDontSee('Liked secret followers post 14');
});

test('group admins cannot demote peer admins, banned users cannot accept old invites, and post is_pinned cannot be mass assigned', function () {
    $owner = User::factory()->create(['username' => 'g_owner_14']);
    $adminA = User::factory()->create(['username' => 'g_admin_a_14']);
    $adminB = User::factory()->create(['username' => 'g_admin_b_14']);
    $bannedUser = User::factory()->create(['username' => 'g_banned_inv_14']);

    $group = Group::create([
        'owner_id' => $owner->id,
        'name' => 'Peer Admin Guard Group',
        'slug' => 'peer-admin-guard-14',
        'visibility' => GroupVisibility::Private,
        'join_policy' => 'approval',
    ]);

    foreach ([[$owner, GroupRole::Owner, 'active'], [$adminA, GroupRole::Admin, 'active'], [$adminB, GroupRole::Admin, 'active'], [$bannedUser, GroupRole::Member, 'banned']] as [$u, $role, $status]) {
        GroupMember::create([
            'group_id' => $group->id,
            'user_id' => $u->id,
            'role' => $role,
            'status' => $status,
            'joined_at' => now(),
        ]);
    }

    // Peer Group Admin cannot demote another Group Admin
    $this->actingAs($adminA)
        ->patch(route('groups.members.role', [$group, $adminB]), ['role' => GroupRole::Member->value])
        ->assertSessionHasErrors('role');

    expect($group->roleFor($adminB))->toBe(GroupRole::Admin);

    // Old pending invitation cannot restore/unban a banned group member
    $oldInvite = GroupInvitation::create([
        'group_id' => $group->id,
        'inviter_id' => $owner->id,
        'invitee_id' => $bannedUser->id,
        'status' => 'pending',
        'token' => Str::random(32),
        'expires_at' => now()->addDays(3),
    ]);

    expect(fn () => app(GroupService::class)->respondInvitation($bannedUser, $oldInvite, true))
        ->toThrow(ValidationException::class);

    // Mass-assignment check: creating a post with is_pinned = true cannot set pin flag
    $post = Post::create([
        'user_id' => $owner->id,
        'body' => 'Attempt mass-assigned pin',
        'is_pinned' => true,
    ]);
    expect((bool) $post->fresh()->is_pinned)->toBeFalse();
});

test('deactivated accounts cannot access followers or following lists and other users receive not found', function () {
    $deactivated = User::factory()->create(['username' => 'deact_follow_14', 'is_active' => false]);
    $active = User::factory()->create(['username' => 'active_follow_14', 'is_active' => true]);

    UserFollower::create([
        'follower_id' => $active->id,
        'following_id' => $deactivated->id,
        'status' => 'accepted',
        'accepted_at' => now(),
    ]);

    // Deactivated account attempting to access its own followers list is logged out and redirected to login
    $this->actingAs($deactivated)
        ->get(route('follows.followers', $deactivated))
        ->assertRedirect(route('login'));
    $this->assertGuest();

    // Deactivated account attempting to access its own following list is logged out and redirected to login
    $this->actingAs($deactivated)
        ->get(route('follows.following', $deactivated))
        ->assertRedirect(route('login'));
    $this->assertGuest();

    // Deactivated account attempting to access another user's followers/following lists is also rejected
    $this->actingAs($deactivated)
        ->get(route('follows.followers', $active))
        ->assertRedirect(route('login'));
    $this->assertGuest();

    // Deactivated account attempting to access follow requests is logged out and redirected
    $this->actingAs($deactivated)
        ->get(route('follows.requests'))
        ->assertRedirect(route('login'));
    $this->assertGuest();

    // Another active user or guest requesting the deactivated user's follow lists receives 404
    $this->actingAs($active)
        ->get(route('follows.followers', $deactivated))
        ->assertNotFound();
    $this->actingAs($active)
        ->get(route('follows.following', $deactivated))
        ->assertNotFound();
    $this->get(route('follows.followers', $deactivated))->assertNotFound();
    $this->get(route('follows.following', $deactivated))->assertNotFound();

    // Legitimate active user can access their own followers and following lists
    $this->actingAs($active)->get(route('follows.followers', $active))->assertOk();
    $this->actingAs($active)->get(route('follows.following', $active))->assertOk();
});

test('group image update rolls back database and cleans orphaned uploads on failure without losing previous images', function () {
    Storage::fake('public');

    $owner = User::factory()->create(['username' => 'grp_tx_owner_14']);
    $groupService = app(GroupService::class);

    $group = $groupService->createGroup(
        $owner,
        [
            'name' => 'Tx Image Guild',
            'description' => 'Initial description',
            'visibility' => GroupVisibility::Public->value,
        ],
        phase14PngUpload('initial-avatar.png'),
        phase14PngUpload('initial-cover.png')
    );

    $initialAvatar = $group->avatar_path;
    $initialCover = $group->cover_path;

    expect($initialAvatar)->not->toBeNull()
        ->and($initialCover)->not->toBeNull();

    Storage::disk('public')->assertExists($initialAvatar);
    Storage::disk('public')->assertExists($initialCover);

    $shouldFail = true;
    Group::saving(function () use (&$shouldFail): void {
        if ($shouldFail) {
            throw new RuntimeException('Simulated DB failure after image upload');
        }
    });

    expect(fn () => $groupService->updateGroup(
        $group,
        [
            'name' => 'Should Rollback Name',
            'description' => 'Should rollback desc',
            'visibility' => GroupVisibility::Public->value,
        ],
        phase14PngUpload('failed-avatar.png'),
        phase14PngUpload('failed-cover.png')
    ))->toThrow(RuntimeException::class, 'Simulated DB failure after image upload');

    // Database record must remain unchanged
    $freshGroup = $group->fresh();
    expect($freshGroup->name)->toBe('Tx Image Guild')
        ->and($freshGroup->avatar_path)->toBe($initialAvatar)
        ->and($freshGroup->cover_path)->toBe($initialCover);

    // Previous images remain intact and no orphaned upload files remain
    Storage::disk('public')->assertExists($initialAvatar);
    Storage::disk('public')->assertExists($initialCover);
    expect(Storage::disk('public')->allFiles('groups'))
        ->toHaveCount(2)
        ->toContain($initialAvatar, $initialCover);

    // Subsequent valid update commits cleanly and deletes previous images
    $shouldFail = false;
    $updated = $groupService->updateGroup(
        $freshGroup,
        [
            'name' => 'Committed Image Guild',
            'description' => 'Updated desc',
            'visibility' => GroupVisibility::Public->value,
        ],
        phase14PngUpload('new-avatar.png'),
        phase14PngUpload('new-cover.png')
    );

    expect($updated->name)->toBe('Committed Image Guild')
        ->and($updated->avatar_path)->not->toBe($initialAvatar)
        ->and($updated->cover_path)->not->toBe($initialCover);

    Storage::disk('public')->assertExists($updated->avatar_path);
    Storage::disk('public')->assertExists($updated->cover_path);
    Storage::disk('public')->assertMissing($initialAvatar);
    Storage::disk('public')->assertMissing($initialCover);
    expect(Storage::disk('public')->allFiles('groups'))->toHaveCount(2);
});
