<?php

use App\Models\Conversation;
use App\Models\Message;
use App\Models\MutedWord;
use App\Models\User;
use App\Services\SocialPostService;

test('users can hold private 1-to-1 conversations, mark messages read, delete own messages, and enforce participant isolation', function () {
    $alice = User::factory()->create(['username' => 'alice_dm']);
    $bob = User::factory()->create(['username' => 'bob_dm']);
    $eve = User::factory()->create(['username' => 'eve_snooper']);

    $this->actingAs($alice)
        ->post(route('messages.start'), ['username' => '@bob_dm'])
        ->assertRedirect();

    $conversation = Conversation::firstOrFail();

    // Starting again reuses existing conversation without duplicates
    $this->actingAs($alice)->post(route('messages.start'), ['username' => 'bob_dm'])->assertRedirect();
    expect(Conversation::count())->toBe(1);

    $this->actingAs($alice)
        ->post(route('messages.store', $conversation), ['body' => 'Hello Bob!'])
        ->assertRedirect(route('messages.show', $conversation));

    $message = Message::firstOrFail();
    expect($bob->notifications()->where('data->type', 'message')->count())->toBe(1);

    // Snooper cannot access or post
    $this->actingAs($eve)->get(route('messages.show', $conversation))->assertForbidden();
    $this->actingAs($eve)->post(route('messages.store', $conversation), ['body' => 'Snooping'])->assertForbidden();

    // Bob reads conversation -> read_at updated
    $this->actingAs($bob)
        ->get(route('messages.show', $conversation))
        ->assertOk()
        ->assertSee('Hello Bob!');

    expect($message->fresh()->read_at)->not->toBeNull();

    // Bob cannot delete Alice's message; Alice can delete own message
    $this->actingAs($bob)->delete(route('messages.destroy', $message))->assertForbidden();
    $this->actingAs($alice)->delete(route('messages.destroy', $message))->assertRedirect();
    expect(Message::withTrashed()->find($message->id)->trashed())->toBeTrue();
});

test('messaging respects privacy settings and blocked users', function () {
    $sender = User::factory()->create(['username' => 'dm_sender']);
    $recipient = User::factory()->create(['username' => 'dm_recipient']);

    $recipient->privacySettings()->create(['message_permission' => 'nobody']);

    $this->actingAs($sender)
        ->post(route('messages.start'), ['username' => $recipient->username])
        ->assertSessionHasErrors('username');

    $recipient->privacySettings()->update(['message_permission' => 'followers']);
    $this->actingAs($sender)
        ->post(route('messages.start'), ['username' => $recipient->username])
        ->assertSessionHasErrors('username');

    $recipient->following()->attach($sender->id, ['status' => 'accepted', 'accepted_at' => now()]);
    $this->actingAs($sender)
        ->post(route('messages.start'), ['username' => $recipient->username])
        ->assertRedirect();

    // Blocking terminates messaging and follows cleanly
    $this->actingAs($recipient)
        ->post(route('settings.blocked.store'), ['username' => $sender->username])
        ->assertRedirect();

    expect($recipient->hasBlocked($sender))->toBeTrue()
        ->and($recipient->hasFollowed($sender))->toBeFalse();

    $conversation = Conversation::firstOrFail();
    $this->actingAs($sender)
        ->post(route('messages.store', $conversation), ['body' => 'Blocked attempt'])
        ->assertSessionHasErrors('body');
});

test('bookmarks are strictly private per owner and exclude hidden posts', function () {
    $alice = User::factory()->create(['username' => 'alice_bm']);
    $bob = User::factory()->create(['username' => 'bob_bm']);
    $service = app(SocialPostService::class);

    $visiblePost = $service->createPost($bob, ['body' => 'Saved engineering guide']);
    $hiddenPost = $service->createPost($bob, ['body' => 'Hidden engineering secret']);
    $alice->bookmarkedPosts()->attach($visiblePost->id, ['created_at' => now()]);
    $alice->bookmarkedPosts()->attach($hiddenPost->id, ['created_at' => now()]);
    $hiddenPost->forceFill(['is_hidden' => true])->save();

    $this->actingAs($alice)
        ->get(route('bookmarks.index'))
        ->assertOk()
        ->assertSee('Saved engineering guide')
        ->assertDontSee('Hidden engineering secret');

    $this->actingAs($bob)
        ->get(route('bookmarks.index'))
        ->assertOk()
        ->assertDontSee('Saved engineering guide');
});

test('settings tabs update privacy, notification preferences, appearance, muted words, and blocks', function () {
    $user = User::factory()->create(['username' => 'prefs_user']);
    $other = User::factory()->create(['username' => 'other_prefs']);

    $this->actingAs($user)
        ->put(route('settings.notifications.update'), [
            'follow_notifications' => '1',
            'comment_notifications' => '1',
        ])
        ->assertRedirect();

    expect($user->fresh()->notificationPreferences->like_notifications)->toBeFalse()
        ->and($user->fresh()->notificationPreferences->follow_notifications)->toBeTrue();

    // Disabled like notification should not deliver database notification
    $post = app(SocialPostService::class)->createPost($user, ['body' => 'Testing notification preferences']);
    app(SocialPostService::class)->toggleLike($other, $post);
    expect($user->notifications()->where('data->type', 'like')->count())->toBe(0);

    $this->actingAs($user)
        ->put(route('settings.appearance.update'), [
            'theme' => 'light',
            'default_feed' => 'latest',
        ])
        ->assertRedirect()
        ->assertCookie('adda_theme', 'light');

    expect($user->fresh()->preferences->theme)->toBe('light')
        ->and($user->fresh()->preferences->default_feed)->toBe('latest');

    $this->actingAs($user)->post(route('settings.muted-words.store'), ['word' => 'Crypto'])->assertRedirect();
    $muted = MutedWord::where('user_id', $user->id)->where('word', 'crypto')->firstOrFail();

    $this->actingAs($user)->delete(route('settings.muted-words.destroy', $muted))->assertRedirect();
    expect(MutedWord::find($muted->id))->toBeNull();
});
