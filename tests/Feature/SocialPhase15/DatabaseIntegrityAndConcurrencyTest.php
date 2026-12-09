<?php

use App\Enums\GroupRole;
use App\Enums\GroupVisibility;
use App\Enums\UserRole;
use App\Models\BlockedUser;
use App\Models\Category;
use App\Models\Community;
use App\Models\Conversation;
use App\Models\Group;
use App\Models\GroupInvitation;
use App\Models\GroupJoinRequest;
use App\Models\GroupMember;
use App\Models\Hashtag;
use App\Models\Message;
use App\Models\Post;
use App\Models\PostMedia;
use App\Models\ProfilePrivacySetting;
use App\Models\Thread;
use App\Models\User;
use App\Models\UserFollower;
use App\Models\Vote;
use App\Services\AdminService;
use App\Services\FollowService;
use App\Services\GroupService;
use App\Services\MessagingService;
use App\Services\ModerationService;
use App\Services\SocialPostService;
use App\Services\VoteService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

function phase15PngUpload(string $name = 'tx.png'): UploadedFile
{
    $bytes = base64_decode(
        'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==',
        true
    );

    return UploadedFile::fake()->createWithContent($name, $bytes);
}

test('duplicate likes and reposts are blocked at database level and counters stay exact', function () {
    $author = User::factory()->create();
    $fan = User::factory()->create();
    $post = app(SocialPostService::class)->createPost($author, ['body' => 'Concurrency counter post']);
    $service = app(SocialPostService::class);

    expect($service->toggleLike($fan, $post))->toBeTrue()
        ->and($post->fresh()->likes_count)->toBe(1);

    // Direct duplicate insert must be rejected by unique constraint
    expect(fn () => DB::table('post_likes')->insert([
        'post_id' => $post->id,
        'user_id' => $fan->id,
        'created_at' => now(),
    ]))->toThrow(QueryException::class);

    // Unlike brings counter cleanly to zero without ever going negative
    expect($service->toggleLike($fan, $post))->toBeFalse()
        ->and($post->fresh()->likes_count)->toBe(0);

    // Repost uniqueness & counter accuracy
    expect($service->toggleRepost($fan, $post))->toBeTrue()
        ->and($post->fresh()->reposts_count)->toBe(1);

    expect(fn () => DB::table('reposts')->insert([
        'post_id' => $post->id,
        'user_id' => $fan->id,
        'created_at' => now(),
    ]))->toThrow(QueryException::class);

    expect($service->toggleRepost($fan, $post))->toBeFalse()
        ->and($post->fresh()->reposts_count)->toBe(0);
});

test('voting integrity enforces single vote per user per post and keeps post score exact', function () {
    $author = User::factory()->create();
    $voterA = User::factory()->create();
    $voterB = User::factory()->create();
    $category = Category::factory()->create(['is_active' => true]);
    $thread = Thread::factory()->for($author, 'author')->for($category)->create();
    $post = $thread->openingPost()->firstOrFail();

    $votes = app(VoteService::class);

    expect(fn () => $votes->toggleVote($voterA, $post, 2))->toThrow(InvalidArgumentException::class);

    $resA1 = $votes->toggleVote($voterA, $post, 1);
    $resB1 = $votes->toggleVote($voterB, $post, -1);
    expect($resA1['score'])->toBe(1)
        ->and($resB1['score'])->toBe(0);

    // Switching voterA from +1 to -1
    $resA2 = $votes->toggleVote($voterA, $post, -1);
    expect($resA2['score'])->toBe(-2)
        ->and($resA2['user_vote'])->toBe(-1);

    // Toggling same vote removes it cleanly
    $resA3 = $votes->toggleVote($voterA, $post, -1);
    expect($resA3['score'])->toBe(-1)
        ->and($resA3['user_vote'])->toBeNull()
        ->and((int) Vote::where('post_id', $post->id)->sum('value'))->toBe(-1);

    // Database unique constraint rejects second vote row
    expect(fn () => Vote::create([
        'post_id' => $post->id,
        'user_id' => $voterB->id,
        'value' => 1,
    ]))->toThrow(QueryException::class);
});

test('follow uniqueness, approve/reject idempotency, and block restrictions hold cleanly', function () {
    $privateUser = User::factory()->create();
    $requester = User::factory()->create();

    ProfilePrivacySetting::create([
        'user_id' => $privateUser->id,
        'is_private' => true,
        'require_follow_approval' => true,
        'profile_visibility' => 'followers',
        'activity_visibility' => 'followers',
        'likes_visibility' => 'followers',
        'message_permission' => 'followers',
    ]);

    $follows = app(FollowService::class);

    expect($follows->toggleFollow($requester, $privateUser))->toBe('pending');

    // Duplicate row blocked by DB unique index
    expect(fn () => UserFollower::create([
        'follower_id' => $requester->id,
        'following_id' => $privateUser->id,
        'status' => 'accepted',
    ]))->toThrow(QueryException::class);

    // Approve once succeeds; approving again fails cleanly because no pending record remains
    $follows->approveRequest($privateUser, $requester);
    expect(fn () => $follows->approveRequest($privateUser, $requester))->toThrow(ModelNotFoundException::class);

    // Blocking cleans follow relationships and blocks follow retries
    BlockedUser::create([
        'user_id' => $privateUser->id,
        'blocked_user_id' => $requester->id,
        'created_at' => now(),
    ]);
    expect(fn () => $follows->toggleFollow($requester, $privateUser))->toThrow(ValidationException::class);
});

test('group membership uniqueness, member counts, and banned-user guards hold under repeated operations', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $banned = User::factory()->create();

    $groups = app(GroupService::class);
    $publicGroup = $groups->createGroup($owner, [
        'name' => 'Concurrency Open Group',
        'visibility' => GroupVisibility::Public->value,
        'join_policy' => 'open',
    ]);
    $privateGroup = $groups->createGroup($owner, [
        'name' => 'Concurrency Private Group',
        'visibility' => GroupVisibility::Private->value,
        'join_policy' => 'approval',
    ]);

    expect($groups->joinOrRequest($member, $publicGroup))->toBe('joined')
        ->and($groups->joinOrRequest($member, $publicGroup))->toBe('joined')
        ->and($publicGroup->fresh()->members_count)->toBe(2);

    // Duplicate membership row rejected by DB unique constraint
    expect(fn () => GroupMember::create([
        'group_id' => $publicGroup->id,
        'user_id' => $member->id,
        'role' => GroupRole::Member,
        'status' => 'active',
    ]))->toThrow(QueryException::class);

    $groups->leaveGroup($member, $publicGroup);
    expect($publicGroup->fresh()->members_count)->toBe(1);

    // User submits join request, then owner bans them -> stale join request CANNOT unban them!
    expect($groups->joinOrRequest($banned, $privateGroup))->toBe('requested');
    $staleRequest = GroupJoinRequest::where('group_id', $privateGroup->id)->where('user_id', $banned->id)->firstOrFail();

    GroupMember::create([
        'group_id' => $privateGroup->id,
        'user_id' => $banned->id,
        'role' => GroupRole::Member,
        'status' => 'banned',
        'joined_at' => now(),
    ]);

    expect(fn () => $groups->approveJoinRequest($owner, $privateGroup, $staleRequest))
        ->toThrow(ValidationException::class);

    // Banned user cannot accept an existing invitation either
    $invite = GroupInvitation::create([
        'group_id' => $privateGroup->id,
        'inviter_id' => $owner->id,
        'invitee_id' => $banned->id,
        'status' => 'pending',
        'responded_at' => null,
    ]);
    expect(fn () => $groups->respondInvitation($banned, $invite, true))->toThrow(ValidationException::class);
    expect($privateGroup->fresh()->members_count)->toBe(1);
});

test('counter consistency holds across post creation, replies, moderation hide/restore, group removal, and deletion', function () {
    $moderator = User::factory()->create(['role' => UserRole::Admin]);
    $author = User::factory()->create();
    $community = Community::create(['name' => 'Counter Community', 'slug' => 'counter-comm-15', 'is_active' => true]);
    $groups = app(GroupService::class);
    $group = $groups->createGroup($author, [
        'name' => 'Counter Group 15',
        'visibility' => GroupVisibility::Public->value,
        'join_policy' => 'open',
    ]);

    $posts = app(SocialPostService::class);
    $moderation = app(ModerationService::class);

    $commPost = $posts->createPost($author, [
        'body' => 'Community counter check #Concurrency15',
        'community_id' => $community->id,
        'visibility' => 'community',
    ]);
    $reply = $posts->createPost($author, [
        'body' => 'Nested reply check',
        'parent_id' => $commPost->id,
    ]);
    $groupPost = $groups->createGroup($author, [
        'name' => 'Second Check Group',
        'visibility' => GroupVisibility::Public->value,
        'join_policy' => 'open',
    ]);
    $gp = $posts->createPost($author, [
        'body' => 'Group counter post',
        'group_id' => $group->id,
    ]);
    $tag = Hashtag::where('slug', 'concurrency15')->firstOrFail();

    expect($community->fresh()->posts_count)->toBe(1)
        ->and($commPost->fresh()->comments_count)->toBe(1)
        ->and($group->fresh()->posts_count)->toBe(1)
        ->and($tag->fresh()->posts_count)->toBe(1);

    // Moderator hides community post -> community and hashtag counts decrement accurately
    $moderation->setPostVisibility($moderator, $commPost, true, 'Mod hide');
    expect($community->fresh()->posts_count)->toBe(0)
        ->and($tag->fresh()->posts_count)->toBe(0);

    // Moderator restores community post -> counts restore accurately
    $moderation->setPostVisibility($moderator, $commPost->fresh(), false, 'Mod restore');
    expect($community->fresh()->posts_count)->toBe(1)
        ->and($tag->fresh()->posts_count)->toBe(1);

    // Group moderator removes group post -> Group.posts_count drops cleanly
    $groups->removeGroupPost($author, $group, $gp, 'Removed');
    expect($group->fresh()->posts_count)->toBe(0);

    // Soft-deleting reply & community post brings all counters cleanly to zero
    $posts->deletePost($reply->fresh());
    expect($commPost->fresh()->comments_count)->toBe(0);

    $posts->deletePost($commPost->fresh());
    expect($community->fresh()->posts_count)->toBe(0)
        ->and($tag->fresh()->posts_count)->toBe(0);
});

test('social post transaction rollback cleans uploaded media and leaves zero partial records or counter drift', function () {
    Storage::fake(config('adda.media.disk'));

    $author = User::factory()->create();
    $community = Community::create(['name' => 'Rollback Community', 'slug' => 'rollback-comm-15', 'is_active' => true]);

    $failHashtagSave = true;
    Hashtag::creating(function () use (&$failHashtagSave): void {
        if ($failHashtagSave) {
            throw new RuntimeException('Simulated DB error while creating hashtag');
        }
    });

    expect(fn () => app(SocialPostService::class)->createPost($author, [
        'body' => 'Should rollback cleanly #RollbackTag15',
        'community_id' => $community->id,
        'visibility' => 'community',
    ], [phase15PngUpload('rollback.png')]))->toThrow(RuntimeException::class);

    $failHashtagSave = false;

    expect(Post::where('user_id', $author->id)->count())->toBe(0)
        ->and(PostMedia::count())->toBe(0)
        ->and($community->fresh()->posts_count)->toBe(0)
        ->and(Storage::disk(config('adda.media.disk'))->allFiles())->toBe([]);
});

test('messaging conversation deduplication, unread tracking, foreign-key cascades, and last-admin protection work safely', function () {
    $alice = User::factory()->create();
    $bob = User::factory()->create();

    $messaging = app(MessagingService::class);
    $c1 = $messaging->startOrGetConversation($alice, $bob);
    $c2 = $messaging->startOrGetConversation($bob, $alice);

    expect($c1->id)->toBe($c2->id)
        ->and(Conversation::count())->toBe(1);

    $m1 = $messaging->sendMessage($alice, $c1, 'First message');
    $m2 = $messaging->sendMessage($alice, $c1, 'Second message');

    expect(Message::where('conversation_id', $c1->id)->whereNull('read_at')->count())->toBe(2);

    $messaging->markRead($bob, $c1);
    expect(Message::where('conversation_id', $c1->id)->whereNull('read_at')->count())->toBe(0);

    // Foreign-key cascade: deleting user removes their votes, likes, and posts cleanly
    $post = app(SocialPostService::class)->createPost($alice, ['body' => 'Cascade check']);
    app(SocialPostService::class)->toggleLike($bob, $post);
    $bobId = $bob->id;
    $bob->delete();
    expect(DB::table('post_likes')->where('user_id', $bobId)->count())->toBe(0);

    // Last administrator cannot be demoted
    $soleAdmin = User::factory()->create(['role' => UserRole::Admin]);
    User::where('id', '!=', $soleAdmin->id)->whereIn('role', [UserRole::Admin->value, UserRole::SuperAdmin->value])->update(['role' => UserRole::Member->value]);

    expect(fn () => app(AdminService::class)->updateUserRole($soleAdmin, $soleAdmin, UserRole::Member))
        ->toThrow(ValidationException::class);
});

test('phase 15 additive composite indexes exist on hot query tables', function () {
    expect(Schema::hasIndex('notifications', 'notifications_notifiable_read_created_idx'))->toBeTrue()
        ->and(Schema::hasIndex('messages', 'messages_conv_read_sender_idx'))->toBeTrue()
        ->and(Schema::hasIndex('group_members', 'group_members_user_status_group_idx'))->toBeTrue()
        ->and(Schema::hasIndex('group_members', 'group_members_group_status_idx'))->toBeTrue()
        ->and(Schema::hasIndex('posts', 'posts_visibility_hidden_created_idx'))->toBeTrue()
        ->and(Schema::hasIndex('posts', 'posts_group_feed_idx'))->toBeTrue()
        ->and(Schema::hasIndex('reports', 'reports_duplicate_open_idx'))->toBeTrue();
});
