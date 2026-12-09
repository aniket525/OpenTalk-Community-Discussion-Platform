<?php

namespace App\Enums;

enum ModerationAction: string
{
    case ThreadPinned = 'thread.pin';
    case ThreadUnpinned = 'thread.unpin';
    case ThreadLocked = 'thread.lock';
    case ThreadUnlocked = 'thread.unlock';
    case ThreadHidden = 'thread.hide';
    case ThreadRestored = 'thread.restore';
    case PostHidden = 'post.hide';
    case PostRestored = 'post.restore';
    case CommentHidden = 'comment.hide';
    case CommentRestored = 'comment.restore';
    case ReportResolved = 'report.resolve';
    case ReportDismissed = 'report.dismiss';
    case UserWarned = 'user.warn';
    case UserSuspended = 'user.suspend';
    case UserUnsuspended = 'user.unsuspend';
    case AccountRestored = 'account.restore';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
