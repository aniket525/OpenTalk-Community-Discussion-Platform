<?php

use App\Enums\ModerationAction;
use App\Enums\ReportStatus;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Comment;
use App\Models\ModerationLog;
use App\Models\Post;
use App\Models\Report;
use App\Models\Thread;
use App\Models\User;
use App\Models\Vote;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

test('all expected forum tables and columns exist', function () {
    $expectedTables = [
        'users' => ['id', 'name', 'username', 'email', 'role', 'bio', 'suspended_until', 'suspended_reason'],
        'categories' => ['id', 'name', 'slug', 'description', 'color', 'sort_order', 'is_active'],
        'category_moderator' => ['id', 'category_id', 'user_id', 'assigned_by'],
        'threads' => ['id', 'category_id', 'user_id', 'title', 'slug', 'opening_post_id', 'is_pinned', 'is_locked', 'is_hidden', 'posts_count', 'views_count', 'last_posted_at', 'deleted_at'],
        'posts' => ['id', 'thread_id', 'user_id', 'body', 'is_opening', 'is_hidden', 'score', 'edited_at', 'deleted_at'],
        'comments' => ['id', 'post_id', 'user_id', 'body', 'is_hidden', 'edited_at', 'deleted_at'],
        'votes' => ['id', 'post_id', 'user_id', 'value'],
        'reports' => ['id', 'reporter_id', 'category_id', 'reportable_type', 'reportable_id', 'reason', 'status', 'resolved_by'],
        'moderation_logs' => ['id', 'moderator_id', 'category_id', 'subject_type', 'subject_id', 'action', 'reason', 'metadata'],
        'notifications' => ['id', 'type', 'notifiable_type', 'notifiable_id', 'data', 'read_at'],
    ];

    foreach ($expectedTables as $table => $columns) {
        expect(Schema::hasTable($table))->toBeTrue()
            ->and(Schema::hasColumns($table, $columns))->toBeTrue();
    }
});

test('eloquent relationships connect users, categories, moderators, threads, posts, comments, votes, reports, and moderation logs', function () {
    $admin = User::factory()->admin()->create();
    $moderator = User::factory()->moderator()->create();
    $member = User::factory()->create();

    $category = Category::factory()->create();
    $category->moderators()->attach($moderator->id, ['assigned_by' => $admin->id]);

    $thread = Thread::factory()->create([
        'category_id' => $category->id,
        'user_id' => $member->id,
    ]);

    $openingPost = $thread->openingPost;
    $reply = Post::factory()->create([
        'thread_id' => $thread->id,
        'user_id' => $admin->id,
    ]);

    $comment = Comment::factory()->create([
        'post_id' => $reply->id,
        'user_id' => $member->id,
    ]);

    $vote = Vote::factory()->upvote()->create([
        'post_id' => $reply->id,
        'user_id' => $member->id,
    ]);

    $report = Report::factory()->create([
        'reporter_id' => $member->id,
        'category_id' => $category->id,
        'reportable_type' => Post::class,
        'reportable_id' => $reply->id,
    ]);

    $log = ModerationLog::factory()->create([
        'moderator_id' => $moderator->id,
        'category_id' => $category->id,
        'subject_type' => Thread::class,
        'subject_id' => $thread->id,
        'action' => ModerationAction::ThreadPinned,
    ]);

    expect($moderator->moderatesCategory($category))->toBeTrue()
        ->and($member->moderatesCategory($category))->toBeFalse()
        ->and($admin->moderatesCategory($category))->toBeTrue()
        ->and($category->moderators->pluck('id')->all())->toBe([$moderator->id])
        ->and($thread->category->is($category))->toBeTrue()
        ->and($thread->author->is($member))->toBeTrue()
        ->and($openingPost)->not->toBeNull()
        ->and($openingPost->is_opening)->toBeTrue()
        ->and($openingPost->thread->is($thread))->toBeTrue()
        ->and($thread->openingPostRecord->is($openingPost))->toBeTrue()
        ->and($thread->replies->pluck('id')->all())->toBe([$reply->id])
        ->and($reply->comments->pluck('id')->all())->toBe([$comment->id])
        ->and($comment->post->is($reply))->toBeTrue()
        ->and($reply->votes->pluck('id')->all())->toBe([$vote->id])
        ->and($reply->reports->pluck('id')->all())->toBe([$report->id])
        ->and($report->reportable->is($reply))->toBeTrue()
        ->and($report->status)->toBe(ReportStatus::Open)
        ->and($thread->moderationLogs->pluck('id')->all())->toBe([$log->id])
        ->and($log->subject->is($thread))->toBeTrue();
});

test('duplicate vote for same user and post is rejected at database level', function () {
    $user = User::factory()->create();
    $post = Post::factory()->create();

    Vote::create([
        'post_id' => $post->id,
        'user_id' => $user->id,
        'value' => 1,
    ]);

    expect(fn () => DB::table('votes')->insert([
        'post_id' => $post->id,
        'user_id' => $user->id,
        'value' => -1,
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);
});

test('vote value rejects anything other than +1 or -1', function () {
    $user = User::factory()->create();
    $post = Post::factory()->create();

    expect(fn () => Vote::create([
        'post_id' => $post->id,
        'user_id' => $user->id,
        'value' => 5,
    ]))->toThrow(InvalidArgumentException::class);
});

test('duplicate category moderator assignment is rejected at database level', function () {
    $category = Category::factory()->create();
    $moderator = User::factory()->moderator()->create();

    $category->moderators()->attach($moderator->id);

    expect(fn () => DB::table('category_moderator')->insert([
        'category_id' => $category->id,
        'user_id' => $moderator->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);
});

test('opening post invariant ensures first post belongs to its thread and only one opening post exists', function () {
    $threadA = Thread::factory()->create();
    $threadB = Thread::factory()->create();

    expect(fn () => $threadA->attachOpeningPost($threadB->openingPost))
        ->toThrow(InvalidArgumentException::class);

    expect(fn () => Post::factory()->opening()->create([
        'thread_id' => $threadA->id,
    ]))->toThrow(InvalidArgumentException::class);
});

test('threads, posts, and comments support soft deletes and restoration', function () {
    $thread = Thread::factory()->create();
    $reply = Post::factory()->create(['thread_id' => $thread->id]);
    $comment = Comment::factory()->create(['post_id' => $reply->id]);

    $comment->delete();
    $reply->delete();
    $thread->delete();

    expect(Comment::find($comment->id))->toBeNull()
        ->and(Post::find($reply->id))->toBeNull()
        ->and(Thread::find($thread->id))->toBeNull()
        ->and(Comment::withTrashed()->find($comment->id))->not->toBeNull()
        ->and(Post::withTrashed()->find($reply->id))->not->toBeNull()
        ->and(Thread::withTrashed()->find($thread->id))->not->toBeNull();

    $thread->restore();
    $reply->restore();
    $comment->restore();

    expect(Thread::find($thread->id))->not->toBeNull()
        ->and(Post::find($reply->id))->not->toBeNull()
        ->and(Comment::find($comment->id))->not->toBeNull();
});

test('database seeder populates realistic forum data idempotently', function () {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    expect(Category::count())->toBe(5)
        ->and(User::where('role', UserRole::Admin)->count())->toBe(1)
        ->and(User::where('role', UserRole::Moderator)->count())->toBe(2)
        ->and(Thread::count())->toBe(7)
        ->and(Post::where('is_opening', true)->count())->toBe(7)
        ->and(Post::where('is_opening', false)->count())->toBeGreaterThanOrEqual(7)
        ->and(Comment::count())->toBeGreaterThanOrEqual(5)
        ->and(Vote::count())->toBeGreaterThan(0)
        ->and(Report::count())->toBe(2)
        ->and(ModerationLog::count())->toBe(2)
        ->and(DB::table('notifications')->count())->toBe(1);
});
