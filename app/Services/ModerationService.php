<?php

namespace App\Services;

use App\Enums\ModerationAction;
use App\Enums\ReportStatus;
use App\Models\Category;
use App\Models\Comment;
use App\Models\ModerationLog;
use App\Models\Post;
use App\Models\Report;
use App\Models\Thread;
use App\Models\User;
use App\Notifications\AccountSuspendedNotification;
use App\Notifications\ContentModeratedNotification;
use App\Notifications\ReportResolvedNotification;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ModerationService
{
    public function __construct(private readonly PostService $postService) {}

    public function togglePin(User $moderator, Thread $thread, ?string $reason = null): Thread
    {
        return DB::transaction(function () use ($moderator, $thread, $reason): Thread {
            $nextState = ! $thread->is_pinned;
            $thread->is_pinned = $nextState;
            $thread->save();

            $this->recordLog(
                moderator: $moderator,
                categoryId: $thread->category_id,
                subject: $thread,
                action: $nextState ? ModerationAction::ThreadPinned : ModerationAction::ThreadUnpinned,
                reason: $reason,
                metadata: ['thread_slug' => $thread->slug]
            );

            return $thread;
        });
    }

    public function toggleLock(User $moderator, Thread $thread, ?string $reason = null): Thread
    {
        return DB::transaction(function () use ($moderator, $thread, $reason): Thread {
            $nextState = ! $thread->is_locked;
            $thread->is_locked = $nextState;
            $thread->save();

            $this->recordLog(
                moderator: $moderator,
                categoryId: $thread->category_id,
                subject: $thread,
                action: $nextState ? ModerationAction::ThreadLocked : ModerationAction::ThreadUnlocked,
                reason: $reason,
                metadata: ['thread_slug' => $thread->slug]
            );

            return $thread;
        });
    }

    public function setThreadVisibility(User $moderator, Thread $thread, bool $hidden, ?string $reason = null): Thread
    {
        DB::transaction(function () use ($moderator, $thread, $hidden, $reason): void {
            $thread->is_hidden = $hidden;
            $thread->save();

            $this->recordLog(
                moderator: $moderator,
                categoryId: $thread->category_id,
                subject: $thread,
                action: $hidden ? ModerationAction::ThreadHidden : ModerationAction::ThreadRestored,
                reason: $reason,
                metadata: ['thread_slug' => $thread->slug]
            );
        });

        $author = $thread->author;
        if ($author && $author->id !== $moderator->id) {
            $author->notify(new ContentModeratedNotification(
                contentType: 'thread',
                actionLabel: $hidden ? 'hidden' : 'restored',
                thread: $thread,
                reason: $reason,
                moderator: $moderator,
            ));
        }

        return $thread;
    }

    public function setPostVisibility(User $moderator, Post $post, bool $hidden, ?string $reason = null): Post
    {
        $post->loadMissing('thread');
        $thread = $post->thread;

        DB::transaction(function () use ($moderator, $post, $thread, $hidden, $reason): void {
            $post->is_hidden = $hidden;
            $post->save();

            if ($thread) {
                $this->postService->syncThreadActivity($thread);
            }

            $this->recordLog(
                moderator: $moderator,
                categoryId: $thread?->category_id,
                subject: $post,
                action: $hidden ? ModerationAction::PostHidden : ModerationAction::PostRestored,
                reason: $reason,
                metadata: ['thread_id' => $post->thread_id]
            );
        });

        $author = $post->author;
        if ($author && $thread && $author->id !== $moderator->id) {
            $author->notify(new ContentModeratedNotification(
                contentType: 'post',
                actionLabel: $hidden ? 'hidden' : 'restored',
                thread: $thread,
                reason: $reason,
                moderator: $moderator,
                postId: $post->id,
            ));
        }

        return $post;
    }

    public function setCommentVisibility(User $moderator, Comment $comment, bool $hidden, ?string $reason = null): Comment
    {
        $comment->loadMissing('post.thread');
        $thread = $comment->post?->thread;

        DB::transaction(function () use ($moderator, $comment, $thread, $hidden, $reason): void {
            $comment->is_hidden = $hidden;
            $comment->save();

            $this->recordLog(
                moderator: $moderator,
                categoryId: $thread?->category_id,
                subject: $comment,
                action: $hidden ? ModerationAction::CommentHidden : ModerationAction::CommentRestored,
                reason: $reason,
                metadata: ['post_id' => $comment->post_id]
            );
        });

        $author = $comment->author;
        if ($author && $thread && $author->id !== $moderator->id) {
            $author->notify(new ContentModeratedNotification(
                contentType: 'comment',
                actionLabel: $hidden ? 'hidden' : 'restored',
                thread: $thread,
                reason: $reason,
                moderator: $moderator,
                postId: $comment->post_id,
            ));
        }

        return $comment;
    }

    public function resolveReport(User $moderator, Report $report, ReportStatus $status, ?string $note = null): Report
    {
        if (! in_array($status, [ReportStatus::Resolved, ReportStatus::Dismissed], true)) {
            throw new InvalidArgumentException('Report status must be resolved or dismissed.');
        }

        $report->loadMissing('reportable');

        DB::transaction(function () use ($moderator, $report, $status, $note): void {
            $report->status = $status;
            $report->resolved_by = $moderator->id;
            $report->resolution_note = $note !== null && trim($note) !== '' ? trim($note) : null;
            $report->resolved_at = now();
            $report->save();

            $this->recordLog(
                moderator: $moderator,
                categoryId: $report->category_id,
                subject: $report,
                action: $status === ReportStatus::Resolved
                    ? ModerationAction::ReportResolved
                    : ModerationAction::ReportDismissed,
                reason: $report->resolution_note,
                metadata: [
                    'reportable_type' => $report->reportable_type,
                    'reportable_id' => $report->reportable_id,
                ]
            );
        });

        $reporter = $report->reporter;
        if ($reporter && $reporter->id !== $moderator->id) {
            $thread = $this->extractThreadFromReport($report);
            $reporter->notify(new ReportResolvedNotification(
                report: $report,
                status: $status,
                threadId: $thread?->id,
                threadTitle: $thread?->title,
            ));
        }

        return $report;
    }

    public function suspendUser(
        User $actor,
        User $target,
        string $duration,
        string $reason,
        ?Category $category = null
    ): User {
        $isPermanent = $duration === 'permanent';
        $until = match ($duration) {
            '1_day' => CarbonImmutable::now()->addDay(),
            '3_days' => CarbonImmutable::now()->addDays(3),
            '7_days' => CarbonImmutable::now()->addDays(7),
            '30_days' => CarbonImmutable::now()->addDays(30),
            'permanent' => null,
            default => throw new InvalidArgumentException('Invalid suspension duration.'),
        };

        $cleanReason = trim($reason);

        DB::transaction(function () use ($actor, $target, $category, $duration, $until, $isPermanent, $cleanReason): void {
            $target->suspended_until = $until;
            $target->is_permanently_suspended = $isPermanent;
            $target->suspended_reason = $cleanReason;
            $target->save();

            $this->recordLog(
                moderator: $actor,
                categoryId: $category?->id,
                subject: $target,
                action: ModerationAction::UserSuspended,
                reason: $cleanReason,
                metadata: [
                    'duration' => $duration,
                    'permanent' => $isPermanent,
                    'suspended_until' => $until?->toIso8601String(),
                ]
            );
        });

        $target->notify(new AccountSuspendedNotification(
            suspended: true,
            until: $until,
            reason: $cleanReason,
            permanent: $isPermanent,
        ));

        return $target;
    }

    public function unsuspendUser(User $actor, User $target, ?string $reason = null, ?Category $category = null): User
    {
        $cleanReason = $reason !== null && trim($reason) !== '' ? trim($reason) : null;

        DB::transaction(function () use ($actor, $target, $category, $cleanReason): void {
            $target->suspended_until = null;
            $target->is_permanently_suspended = false;
            $target->suspended_reason = null;
            $target->save();

            $this->recordLog(
                moderator: $actor,
                categoryId: $category?->id,
                subject: $target,
                action: ModerationAction::UserUnsuspended,
                reason: $cleanReason
            );
        });

        $target->notify(new AccountSuspendedNotification(suspended: false));

        return $target;
    }

    /**
     * @param  array<string, mixed>|null  $metadata
     */
    private function recordLog(
        User $moderator,
        ?int $categoryId,
        Model $subject,
        ModerationAction $action,
        ?string $reason = null,
        ?array $metadata = null,
    ): ModerationLog {
        return ModerationLog::create([
            'moderator_id' => $moderator->id,
            'category_id' => $categoryId,
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'action' => $action,
            'reason' => $reason !== null && trim($reason) !== '' ? trim($reason) : null,
            'metadata' => $metadata,
        ]);
    }

    private function extractThreadFromReport(Report $report): ?Thread
    {
        $reportable = $report->reportable;

        return match (true) {
            $reportable instanceof Thread => $reportable,
            $reportable instanceof Post => $reportable->thread,
            $reportable instanceof Comment => $reportable->post?->thread,
            default => null,
        };
    }
}
