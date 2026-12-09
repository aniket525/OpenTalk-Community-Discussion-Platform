<?php

namespace App\Services;

use App\Enums\ModerationAction;
use App\Enums\ReportStatus;
use App\Models\Category;
use App\Models\Comment;
use App\Models\Community;
use App\Models\Group;
use App\Models\ModerationLog;
use App\Models\Post;
use App\Models\Report;
use App\Models\Thread;
use App\Models\User;
use App\Models\UserWarning;
use App\Notifications\AccountSuspendedNotification;
use App\Notifications\ContentModeratedNotification;
use App\Notifications\ReportResolvedNotification;
use App\Notifications\SocialInteractionNotification;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ModerationService
{
    public function __construct(
        private readonly PostService $postService,
        private readonly SocialPostService $socialPostService,
        private readonly HashtagService $hashtagService,
    ) {}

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
            $lockedPost = Post::query()->whereKey($post->id)->lockForUpdate()->firstOrFail();
            $lockedPost->is_hidden = $hidden;
            $lockedPost->save();
            $post->is_hidden = $hidden;

            if ($thread) {
                $this->postService->syncThreadActivity($thread);
            }

            if ($lockedPost->parent_id !== null) {
                $lockedParent = Post::query()->whereKey($lockedPost->parent_id)->lockForUpdate()->first();
                if ($lockedParent) {
                    $this->socialPostService->syncCommentsCount($lockedParent);
                }
            }

            if ($lockedPost->community_id !== null && $lockedPost->parent_id === null) {
                $lockedCommunity = Community::query()->whereKey($lockedPost->community_id)->lockForUpdate()->first();
                if ($lockedCommunity) {
                    $this->socialPostService->syncCommunityPostsCount($lockedCommunity);
                }
            }

            if ($lockedPost->group_id !== null && $lockedPost->parent_id === null) {
                $lockedGroup = Group::query()->whereKey($lockedPost->group_id)->lockForUpdate()->first();
                if ($lockedGroup) {
                    $this->socialPostService->syncGroupPostsCount($lockedGroup);
                }
            }

            $this->hashtagService->refreshCountsForPost($lockedPost);

            $this->recordLog(
                moderator: $moderator,
                categoryId: $thread?->category_id,
                subject: $lockedPost,
                action: $hidden ? ModerationAction::PostHidden : ModerationAction::PostRestored,
                reason: $reason,
                metadata: ['thread_id' => $lockedPost->thread_id]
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
            $lockedReport = Report::query()->whereKey($report->id)->lockForUpdate()->firstOrFail();
            $lockedReport->status = $status;
            $lockedReport->resolved_by = $moderator->id;
            $lockedReport->resolution_note = $note !== null && trim($note) !== '' ? trim($note) : null;
            $lockedReport->resolved_at = now();
            $lockedReport->save();
            $report->status = $status;

            $this->recordLog(
                moderator: $moderator,
                categoryId: $lockedReport->category_id,
                subject: $lockedReport,
                action: $status === ReportStatus::Resolved
                    ? ModerationAction::ReportResolved
                    : ModerationAction::ReportDismissed,
                reason: $lockedReport->resolution_note,
                metadata: [
                    'reportable_type' => $lockedReport->reportable_type,
                    'reportable_id' => $lockedReport->reportable_id,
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

    public function warnUser(User $actor, User $target, string $reason): UserWarning
    {
        $cleanReason = trim($reason);

        $warning = DB::transaction(function () use ($actor, $target, $cleanReason): UserWarning {
            $warning = UserWarning::create([
                'user_id' => $target->id,
                'issued_by' => $actor->id,
                'reason' => $cleanReason,
            ]);

            $this->recordLog(
                moderator: $actor,
                categoryId: null,
                subject: $target,
                action: ModerationAction::UserWarned,
                reason: $cleanReason,
                metadata: ['warning_id' => $warning->id]
            );

            return $warning;
        });

        $target->notify(new SocialInteractionNotification(
            'warning',
            $actor->name,
            $actor->username,
            'You received an official moderation warning',
            $cleanReason,
            route('notifications.index'),
            ['warning_id' => $warning->id]
        ));

        return $warning;
    }

    public function restoreAccount(User $admin, User $target, ?string $reason = null): User
    {
        $cleanReason = $reason !== null && trim($reason) !== '' ? trim($reason) : 'Account restored by administrator.';

        DB::transaction(function () use ($admin, $target, $cleanReason): void {
            $target->forceFill([
                'is_active' => true,
                'deactivated_at' => null,
                'deletion_requested_at' => null,
                'is_permanently_suspended' => false,
                'suspended_until' => null,
                'suspended_reason' => null,
            ])->save();

            $this->recordLog(
                moderator: $admin,
                categoryId: null,
                subject: $target,
                action: ModerationAction::AccountRestored,
                reason: $cleanReason
            );
        });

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
