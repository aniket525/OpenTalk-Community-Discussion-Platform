<?php

use App\Enums\GroupRole;
use App\Enums\GroupVisibility;
use App\Enums\UserRole;
use App\Models\Community;
use App\Models\Group;
use App\Models\GroupInvitation;
use App\Models\GroupJoinRequest;
use App\Models\Post;
use App\Models\User;
use App\Services\SocialPostService;

test('users can discover, join, leave, and post inside communities', function () {
    $member = User::factory()->create(['username' => 'comm_member']);
    $community = Community::create([
        'name' => 'Programming',
        'slug' => 'programming',
        'description' => 'All things software engineering.',
        'is_active' => true,
    ]);

    $this->get(route('communities.index'))
        ->assertOk()
        ->assertSee('Programming');

    $this->actingAs($member)
        ->post(route('communities.join', $community))
        ->assertRedirect();

    expect($community->fresh()->members_count)->toBe(1);

    $this->actingAs($member)
        ->post(route('social.posts.store'), [
            'body' => 'Community discussion on #PHP8',
            'community_id' => $community->id,
            'visibility' => 'community',
        ])
        ->assertRedirect();

    $this->get(route('communities.show', $community))
        ->assertOk()
        ->assertSee('Community discussion on');

    $this->actingAs($member)
        ->post(route('communities.join', $community))
        ->assertRedirect();

    expect($community->fresh()->members_count)->toBe(0);
});

test('regular user can create groups and backend enforces public, private, and hidden group boundaries', function () {
    $owner = User::factory()->create(['username' => 'group_owner']);
    $outsider = User::factory()->create(['username' => 'group_outsider']);
    $invited = User::factory()->create(['username' => 'group_invited']);

    // Regular member owns a private group without escalating platform role
    $this->actingAs($owner)
        ->post(route('groups.store'), [
            'name' => 'Private Architecture Guild',
            'description' => 'Deep architecture reviews.',
            'visibility' => GroupVisibility::Private->value,
            'initial_rule' => 'Be respectful.',
        ])
        ->assertRedirect();

    $privateGroup = Group::where('slug', 'private-architecture-guild')->firstOrFail();
    expect($owner->fresh()->role)->toBe(UserRole::Member)
        ->and($privateGroup->roleFor($owner))->toBe(GroupRole::Owner);

    $secretPost = app(SocialPostService::class)->createPost($owner, [
        'body' => 'Confidential private group post.',
        'group_id' => $privateGroup->id,
    ]);

    // Outsider can discover private group summary, but CANNOT view discussions or post
    $this->actingAs($outsider)
        ->get(route('groups.show', $privateGroup))
        ->assertOk()
        ->assertSee('Members-only discussions')
        ->assertDontSee('Confidential private group post.');

    $this->actingAs($outsider)
        ->post(route('social.posts.store'), [
            'body' => 'Unauthorized post in private group.',
            'group_id' => $privateGroup->id,
        ])
        ->assertSessionHasErrors('group_id');

    // Outsider requests to join -> owner approves -> outsider sees discussions
    $this->actingAs($outsider)->post(route('groups.join', $privateGroup))->assertRedirect();
    $joinRequest = GroupJoinRequest::where('group_id', $privateGroup->id)->where('user_id', $outsider->id)->firstOrFail();

    $this->actingAs($owner)
        ->post(route('groups.requests.approve', [$privateGroup, $joinRequest]))
        ->assertRedirect();

    $this->actingAs($outsider)
        ->get(route('groups.show', $privateGroup))
        ->assertOk()
        ->assertSee('Confidential private group post.');

    // Hidden group is invisible unless invited/member
    $this->actingAs($owner)
        ->post(route('groups.store'), [
            'name' => 'Hidden Security Circle',
            'visibility' => GroupVisibility::Hidden->value,
        ])
        ->assertRedirect();

    $hiddenGroup = Group::where('slug', 'hidden-security-circle')->firstOrFail();

    $this->actingAs($outsider)->get(route('groups.index'))->assertOk()->assertDontSee('Hidden Security Circle');
    $this->actingAs($outsider)->get(route('groups.show', $hiddenGroup))->assertForbidden();

    // Invite & accept grants access
    $this->actingAs($owner)
        ->post(route('groups.invite', $hiddenGroup), ['username' => $invited->username])
        ->assertRedirect();

    $invitation = GroupInvitation::where('group_id', $hiddenGroup->id)->where('invitee_id', $invited->id)->firstOrFail();
    $this->actingAs($invited)
        ->post(route('groups.invitations.respond', $invitation), ['decision' => 'accept'])
        ->assertRedirect(route('groups.show', $hiddenGroup));

    expect($hiddenGroup->hasActiveMember($invited))->toBeTrue();
});

test('group owner, admin, and moderator roles enforce permissions, announcements, restrictions, and immutable logs', function () {
    $owner = User::factory()->create(['username' => 'g_owner']);
    $mod = User::factory()->create(['username' => 'g_mod']);
    $member = User::factory()->create(['username' => 'g_member']);
    $nonMember = User::factory()->create(['username' => 'g_outsider']);

    $this->actingAs($owner)->post(route('groups.store'), [
        'name' => 'Builders Collective',
        'visibility' => GroupVisibility::Public->value,
    ])->assertRedirect();

    $group = Group::where('slug', 'builders-collective')->firstOrFail();

    $this->actingAs($mod)->post(route('groups.join', $group))->assertRedirect();
    $this->actingAs($member)->post(route('groups.join', $group))->assertRedirect();

    // Member cannot assign roles or edit group settings
    $this->actingAs($member)
        ->patch(route('groups.members.role', [$group, $mod]), ['role' => GroupRole::Admin->value])
        ->assertForbidden();

    // Owner appoints moderator
    $this->actingAs($owner)
        ->patch(route('groups.members.role', [$group, $mod]), ['role' => GroupRole::Moderator->value])
        ->assertRedirect();

    // Moderator cannot delete group (owner only) or moderate owner
    $this->actingAs($mod)->delete(route('groups.destroy', $group))->assertForbidden();
    $this->actingAs($mod)
        ->post(route('groups.members.moderate', [$group, $owner]), [
            'action' => 'ban',
            'reason' => 'Mutiny attempt',
        ])
        ->assertSessionHasErrors('member');

    // Moderator can publish announcements, pin/remove posts, and restrict members
    $this->actingAs($mod)
        ->post(route('groups.announcements.store', $group), [
            'title' => 'Release Freeze',
            'body' => 'Please review PRs before Friday.',
        ])
        ->assertRedirect();

    $post = app(SocialPostService::class)->createPost($member, [
        'body' => 'Discussion in Builders Collective',
        'group_id' => $group->id,
    ]);

    $this->actingAs($mod)->post(route('groups.posts.pin', [$group, $post]))->assertRedirect();
    expect($post->fresh()->is_pinned)->toBeTrue();

    $this->actingAs($mod)->post(route('groups.posts.remove', [$group, $post]), ['reason' => 'Off topic'])->assertRedirect();
    expect($post->fresh()->is_hidden)->toBeTrue();

    $this->actingAs($mod)->post(route('groups.members.moderate', [$group, $member]), [
        'action' => 'restrict',
        'reason' => 'Cooldown required',
        'days' => 2,
    ])->assertRedirect();

    expect($member->can('post', $group))->toBeFalse();
    expect($group->moderationLogs()->count())->toBeGreaterThanOrEqual(4);
});
