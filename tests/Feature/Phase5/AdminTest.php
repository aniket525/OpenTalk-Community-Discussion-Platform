<?php

use App\Enums\ModerationAction;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\ModerationLog;
use App\Models\Setting;
use App\Models\User;

test('non-admins cannot access admin panel routes', function () {
    $member = User::factory()->create();
    $moderator = User::factory()->moderator()->create();

    foreach ([$member, $moderator] as $user) {
        $this->actingAs($user)->get(route('admin.index'))->assertForbidden();
        $this->actingAs($user)->get(route('admin.categories'))->assertForbidden();
        $this->actingAs($user)->post(route('admin.categories.store'), [])->assertForbidden();
        $this->actingAs($user)->get(route('admin.users'))->assertForbidden();
        $this->actingAs($user)->get(route('admin.settings'))->assertForbidden();
        $this->actingAs($user)->get(route('admin.audit-logs'))->assertForbidden();
    }
});

test('admin can create, update, reorder, deactivate categories and assign moderators', function () {
    $admin = User::factory()->admin()->create();
    $moderator = User::factory()->moderator()->create();

    $this->actingAs($admin)
        ->post(route('admin.categories.store'), [
            'name' => 'Announcements',
            'slug' => 'announcements',
            'description' => 'Official platform updates.',
            'color' => '#0a99ff',
            'sort_order' => 1,
            'is_active' => '1',
            'moderator_ids' => [$moderator->id],
        ])
        ->assertRedirect(route('admin.categories'));

    $category = Category::where('slug', 'announcements')->firstOrFail();

    expect($category->is_active)->toBeTrue()
        ->and($moderator->moderatesCategory($category))->toBeTrue();

    $this->actingAs($admin)
        ->put(route('admin.categories.update', $category), [
            'name' => 'Announcements Archive',
            'slug' => 'announcements',
            'description' => 'Archived updates.',
            'color' => '#123456',
            'sort_order' => 99,
            'moderator_ids' => [],
        ])
        ->assertRedirect(route('admin.categories'));

    $category->refresh();
    expect($category->name)->toBe('Announcements Archive')
        ->and($category->sort_order)->toBe(99)
        ->and($category->is_active)->toBeFalse()
        ->and($moderator->moderatesCategory($category))->toBeFalse();
});

test('admin can search users, manage roles, and cannot remove the last administrator', function () {
    $onlyAdmin = User::factory()->admin()->create(['username' => 'sole_admin']);
    $member = User::factory()->create(['name' => 'Searchable Member', 'username' => 'search_member']);

    $this->actingAs($onlyAdmin)
        ->get(route('admin.users', ['q' => 'Searchable']))
        ->assertOk()
        ->assertSee('@search_member');

    // Prevent removing the last admin
    $this->actingAs($onlyAdmin)
        ->patch(route('admin.users.role', $onlyAdmin), ['role' => 'member'])
        ->assertSessionHasErrors('role');

    expect($onlyAdmin->fresh()->isAdmin())->toBeTrue();

    // Promote member to moderator, then admin, then demote original admin safely
    $this->actingAs($onlyAdmin)
        ->patch(route('admin.users.role', $member), ['role' => UserRole::Moderator->value])
        ->assertRedirect(route('admin.users'));

    expect($member->fresh()->isModerator())->toBeTrue();

    $this->actingAs($onlyAdmin)
        ->patch(route('admin.users.role', $member), ['role' => UserRole::Admin->value])
        ->assertRedirect(route('admin.users'));

    expect($member->fresh()->isAdmin())->toBeTrue();

    $this->actingAs($member->fresh())
        ->patch(route('admin.users.role', $onlyAdmin), ['role' => UserRole::Member->value])
        ->assertRedirect(route('admin.users'));

    expect($onlyAdmin->fresh()->isMember())->toBeTrue();
});

test('admin can update forum settings and filter audit logs', function () {
    $admin = User::factory()->admin()->create();
    $moderator = User::factory()->moderator()->create();

    $this->actingAs($admin)
        ->put(route('admin.settings.update'), [
            'site_name' => 'OpenTalk',
            'site_tagline' => 'Focused technical discussions',
            'registration_enabled' => '1',
            'threads_per_page' => 20,
            'posting_guidelines' => 'Be respectful.',
        ])
        ->assertRedirect(route('admin.settings'));

    expect(Setting::find('threads_per_page')?->value)->toBe('20');

    ModerationLog::factory()->create([
        'moderator_id' => $moderator->id,
        'action' => ModerationAction::ThreadPinned,
        'reason' => 'Pinned important thread',
    ]);

    ModerationLog::factory()->create([
        'moderator_id' => $admin->id,
        'action' => ModerationAction::ThreadLocked,
        'reason' => 'Locked old thread',
    ]);

    $this->actingAs($admin)
        ->get(route('admin.audit-logs', ['moderator' => $moderator->id, 'action' => ModerationAction::ThreadPinned->value]))
        ->assertOk()
        ->assertSee('Pinned important thread')
        ->assertDontSee('Locked old thread');
});
