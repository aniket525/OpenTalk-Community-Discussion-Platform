<?php

use App\Enums\ModerationAction;
use App\Enums\ReportStatus;
use App\Models\Category;
use App\Models\Comment;
use App\Models\ModerationLog;
use App\Models\Post;
use App\Models\Report;
use App\Models\Thread;
use App\Models\User;
use App\Notifications\ContentModeratedNotification;
use App\Notifications\ReportResolvedNotification;

test('moderator can moderate content and resolve reports in assigned category with audit logs and notifications', function () {
    $category = Category::factory()->create(['slug' => 'engineering']);
    $moderator = User::factory()->moderator()->create();
    $author = User::factory()->create();
    $reporter = User::factory()->create();

    $category->moderators()->attach($moderator->id);

    $thread = Thread::factory()->create(['category_id' => $category->id, 'user_id' => $author->id]);
    $reply = Post::factory()->create(['thread_id' => $thread->id, 'user_id' => $author->id]);
    $comment = Comment::factory()->create(['post_id' => $reply->id, 'user_id' => $author->id]);

    $report = Report::factory()->create([
        'reporter_id' => $reporter->id,
        'category_id' => $category->id,
        'reportable_type' => Post::class,
        'reportable_id' => $reply->id,
        'reason' => 'Needs review',
    ]);

    $this->actingAs($moderator)
        ->get(route('moderation.index', ['category' => 'engineering']))
        ->assertOk()
        ->assertSee('Needs review');

    // Pin & lock thread
    $this->actingAs($moderator)->post(route('moderation.threads.pin', $thread))->assertRedirect();
    $this->actingAs($moderator)->post(route('moderation.threads.lock', $thread))->assertRedirect();
    expect($thread->fresh()->is_pinned)->toBeTrue()
        ->and($thread->fresh()->is_locked)->toBeTrue();

    // Hide & restore thread, post, comment
    $this->actingAs($moderator)->post(route('moderation.posts.hide', $reply), ['reason' => 'Rule 2'])->assertRedirect();
    expect($reply->fresh()->is_hidden)->toBeTrue();

    $this->actingAs($moderator)->post(route('moderation.posts.restore', $reply), ['reason' => 'Edited cleanly'])->assertRedirect();
    expect($reply->fresh()->is_hidden)->toBeFalse();

    $this->actingAs($moderator)->post(route('moderation.comments.hide', $comment), ['reason' => 'Noise'])->assertRedirect();
    expect($comment->fresh()->is_hidden)->toBeTrue();

    $this->actingAs($moderator)->post(route('moderation.comments.restore', $comment))->assertRedirect();
    expect($comment->fresh()->is_hidden)->toBeFalse();

    $this->actingAs($moderator)->post(route('moderation.threads.hide', $thread), ['reason' => 'Temporary review'])->assertRedirect();
    expect($thread->fresh()->is_hidden)->toBeTrue();

    $this->actingAs($moderator)->post(route('moderation.threads.restore', $thread))->assertRedirect();
    expect($thread->fresh()->is_hidden)->toBeFalse();

    // Resolve report
    $this->actingAs($moderator)->post(route('moderation.reports.resolve', $report), [
        'status' => 'resolved',
        'resolution_note' => 'Addressed with author.',
    ])->assertRedirect();

    expect($report->fresh()->status)->toBe(ReportStatus::Resolved)
        ->and($report->fresh()->resolved_by)->toBe($moderator->id)
        ->and(ModerationLog::where('moderator_id', $moderator->id)->count())->toBe(9)
        ->and(ModerationLog::where('action', ModerationAction::ReportResolved)->exists())->toBeTrue()
        ->and($author->notifications()->where('type', ContentModeratedNotification::class)->count())->toBe(6)
        ->and($reporter->notifications()->where('type', ReportResolvedNotification::class)->count())->toBe(1);
});

test('moderator cannot access or act on unassigned categories while admins have global access', function () {
    $assigned = Category::factory()->create(['slug' => 'assigned-cat']);
    $other = Category::factory()->create(['slug' => 'other-cat']);
    $moderator = User::factory()->moderator()->create();
    $admin = User::factory()->admin()->create();
    $assigned->moderators()->attach($moderator->id);

    $otherThread = Thread::factory()->create(['category_id' => $other->id]);
    $otherReply = Post::factory()->create(['thread_id' => $otherThread->id]);
    $otherComment = Comment::factory()->create(['post_id' => $otherReply->id]);
    $otherReport = Report::factory()->create([
        'category_id' => $other->id,
        'reportable_type' => Thread::class,
        'reportable_id' => $otherThread->id,
        'reason' => 'Other category report',
    ]);

    // Moderator queue omits other category and blocks direct filter
    $this->actingAs($moderator)
        ->get(route('moderation.index'))
        ->assertOk()
        ->assertDontSee('Other category report');

    $this->actingAs($moderator)
        ->get(route('moderation.index', ['category' => 'other-cat']))
        ->assertForbidden();

    // Moderator blocked from all moderation actions on unassigned category
    $this->actingAs($moderator)->post(route('moderation.threads.pin', $otherThread))->assertForbidden();
    $this->actingAs($moderator)->post(route('moderation.threads.lock', $otherThread))->assertForbidden();
    $this->actingAs($moderator)->post(route('moderation.threads.hide', $otherThread))->assertForbidden();
    $this->actingAs($moderator)->post(route('moderation.posts.hide', $otherReply))->assertForbidden();
    $this->actingAs($moderator)->post(route('moderation.comments.hide', $otherComment))->assertForbidden();
    $this->actingAs($moderator)->post(route('moderation.reports.resolve', $otherReport), [
        'status' => 'dismissed',
    ])->assertForbidden();

    // Admin has global permissions
    $this->actingAs($admin)->post(route('moderation.threads.pin', $otherThread))->assertRedirect();
    $this->actingAs($admin)->post(route('moderation.reports.resolve', $otherReport), [
        'status' => 'dismissed',
    ])->assertRedirect();

    expect($otherThread->fresh()->is_pinned)->toBeTrue()
        ->and($otherReport->fresh()->status)->toBe(ReportStatus::Dismissed);
});

test('moderation audit logs are immutable and protected against modification or deletion', function () {
    $log = ModerationLog::factory()->create();

    expect(fn () => $log->update(['reason' => 'Tampered']))->toThrow(LogicException::class)
        ->and(fn () => $log->delete())->toThrow(LogicException::class);
});
