<?php

namespace App\Services;

use App\Models\Comment;
use App\Models\CommentVote;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class CommentVoteService
{
    /**
     * Toggle or switch a user's like (+1) or dislike (-1) on a comment or reply.
     *
     * @return array{likes_count: int, dislikes_count: int, user_vote: int|null}
     */
    public function toggleVote(User $user, Comment $comment, int $voteType): array
    {
        if (! in_array($voteType, [-1, 1], true)) {
            throw new InvalidArgumentException('Vote type must be 1 or -1.');
        }

        return DB::transaction(function () use ($user, $comment, $voteType): array {
            $lockedComment = Comment::query()->whereKey($comment->id)->lockForUpdate()->firstOrFail();

            $existing = CommentVote::query()
                ->where('comment_id', $lockedComment->id)
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->first();

            $userVote = $voteType;

            if ($existing) {
                if ((int) $existing->vote_type === $voteType) {
                    $existing->delete();
                    $userVote = null;
                } else {
                    $existing->vote_type = $voteType;
                    $existing->save();
                }
            } else {
                try {
                    CommentVote::create([
                        'comment_id' => $lockedComment->id,
                        'user_id' => $user->id,
                        'vote_type' => $voteType,
                    ]);
                } catch (UniqueConstraintViolationException) {
                    $raced = CommentVote::query()
                        ->where('comment_id', $lockedComment->id)
                        ->where('user_id', $user->id)
                        ->lockForUpdate()
                        ->first();

                    if ($raced) {
                        $raced->vote_type = $voteType;
                        $raced->save();
                    }
                }
            }

            $likesCount = CommentVote::query()
                ->where('comment_id', $lockedComment->id)
                ->where('vote_type', 1)
                ->count();

            $dislikesCount = CommentVote::query()
                ->where('comment_id', $lockedComment->id)
                ->where('vote_type', -1)
                ->count();

            $lockedComment->forceFill([
                'likes_count' => $likesCount,
                'dislikes_count' => $dislikesCount,
            ])->save();

            $comment->likes_count = $likesCount;
            $comment->dislikes_count = $dislikesCount;

            return [
                'likes_count' => $likesCount,
                'dislikes_count' => $dislikesCount,
                'user_vote' => $userVote,
            ];
        });
    }
}
