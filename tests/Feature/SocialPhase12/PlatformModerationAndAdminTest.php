<?php

use App\Enums\GroupVisibility;
use App\Enums\ModerationAction;
use App\Enums\ReportStatus;
use App\Models\Community;
use App\Models\Group;
use App\Models\ModerationLog;
use App\Models\Report;
use App\Models\User;
use App\Models\UserWarning;
use App\Services\MessagingService;
use App\Services\SocialPostService;

test('admin dashboard reports complete social and community metrics', function () {
    $admin = User::factory()->admin()->create();
    $member = User::factory()->create();

    Community::create(['name' => 'Tech', 'slug' => 'tech', 'is_active' => true]);
    Group::create([
        'owner_id' => $member->id,
        'name' => 'Tech Guild',
        'slug' => 'tech-guild',
        'visibility' => GroupVisibility::Public,
    ]);
    app(SocialPostService::class)->createPost($member, ['body' => 'Metric feed post']);

    $this->actingAs($admin)
        ->get(route('admin.index'))
        ->assertOk()
        ->assertSee('Total users')
        ->assertSee('Active users')
        ->assertSee('Suspended users')
        ->assertSee('Groups')
        ->assertSee('Communities')
        ->assertSee('Posts');
});

test('members can report social posts, users, groups, and received messages with privacy and moderation resolution', function () {
    $moderator = User::factory()->moderator()->create();
    $reporter = User::factory()->create(['username' => 'safe_reporter']);
    $offender = User::factory()->create(['username' => 'bad_actor']);
    $outsider = User::factory()->create(['username' => 'non_participant']);

    $socialPost = app(SocialPostService::class)->createPost($offender, ['body' => 'Spammy feed post']);
    $group = Group::create([
        'owner_id' => $offender->id,
        'name' => 'Suspicious Group',
        'slug' => 'suspicious-group',
        'visibility' => GroupVisibility::Public,
    ]);

    $messaging = app(MessagingService::class);
    $conversation = $messaging->startOrGetConversation($offender, $reporter);
    $dm = $messaging->sendMessage($offender, $conversation, 'Unwanted spam DM');

    // Non-participant cannot report private DM
    $this->actingAs($outsider)
        ->post(route('reports.store'), [
            'reportable_type' => 'message',
            'reportable_id' => $dm->id,
            'reason' => 'Spying attempt',
        ])
        ->assertForbidden();

    // Reporter submits social post, user, group, and received message reports
    foreach ([
        ['post', $socialPost->id, 'Spam link'],
        ['user', $offender->id, 'Harassment'],
        ['group', $group->id, 'Policy violation'],
        ['message', $dm->id, 'Abusive direct message'],
    ] as [$type, $id, $reason]) {
        $this->actingAs($reporter)
            ->post(route('reports.store'), [
                'reportable_type' => $type,
                'reportable_id' => $id,
                'reason' => $reason,
            ])
            ->assertRedirect();
    }

    expect(Report::whereNull('category_id')->where('status', ReportStatus::Open)->count())->toBe(4);

    // Moderator sees global reports and can resolve, hide post, and warn offender
    $this->actingAs($moderator)
        ->get(route('moderation.index'))
        ->assertOk()
        ->assertSee('Spam link')
        ->assertSee('Harassment');

    $postReport = Report::where('reason', 'Spam link')->firstOrFail();

    $this->actingAs($moderator)
        ->post(route('moderation.posts.hide', $socialPost), ['reason' => 'Confirmed spam'])
        ->assertRedirect();

    $this->actingAs($moderator)
        ->post(route('moderation.reports.resolve', $postReport), [
            'status' => ReportStatus::Resolved->value,
            'resolution_note' => 'Removed spam content',
        ])
        ->assertRedirect();

    $this->actingAs($moderator)
        ->post(route('moderation.users.warn', $offender), ['reason' => 'First official warning'])
        ->assertRedirect();

    expect($socialPost->fresh()->is_hidden)->toBeTrue()
        ->and($postReport->fresh()->status)->toBe(ReportStatus::Resolved)
        ->and(UserWarning::where('user_id', $offender->id)->count())->toBe(1)
        ->and(ModerationLog::where('action', ModerationAction::UserWarned)->count())->toBe(1);
});

test('admin can restore deactivated or suspended accounts cleanly with audit entry', function () {
    $admin = User::factory()->admin()->create();
    $member = User::factory()->create([
        'is_active' => false,
        'deactivated_at' => now(),
        'deletion_requested_at' => now(),
        'is_permanently_suspended' => true,
        'suspended_reason' => 'Manual review',
    ]);

    $this->actingAs($admin)
        ->post(route('admin.users.restore', $member), ['reason' => 'Appeal accepted'])
        ->assertRedirect(route('admin.users'));

    $member->refresh();
    expect($member->is_active)->toBeTrue()
        ->and($member->deactivated_at)->toBeNull()
        ->and($member->deletion_requested_at)->toBeNull()
        ->and($member->isSuspended())->toBeFalse()
        ->and(ModerationLog::where('action', ModerationAction::AccountRestored)->count())->toBe(1);
});
