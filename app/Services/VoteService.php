<?php

namespace App\Services;

use App\Models\Post;
use App\Models\User;
use App\Models\Vote;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class VoteService
{
    /**
     * Cast, toggle, or change a user's vote (+1 or -1) on a post.
     *
     * @return array{score: int, user_vote: int|null}
     */
    public function toggleVote(User $user, Post $post, int $value): array
    {
        if (! in_array($value, [-1, 1], true)) {
            throw new InvalidArgumentException('Vote value must be 1 or -1.');
        }

        return DB::transaction(function () use ($user, $post, $value): array {
            $lockedPost = Post::query()->whereKey($post->id)->lockForUpdate()->firstOrFail();

            $existing = Vote::query()
                ->where('post_id', $lockedPost->id)
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->first();

            $userVote = $value;

            if ($existing) {
                if ((int) $existing->value === $value) {
                    $existing->delete();
                    $userVote = null;
                } else {
                    $existing->value = $value;
                    $existing->save();
                }
            } else {
                try {
                    Vote::create([
                        'post_id' => $lockedPost->id,
                        'user_id' => $user->id,
                        'value' => $value,
                    ]);
                } catch (UniqueConstraintViolationException) {
                    $raced = Vote::query()
                        ->where('post_id', $lockedPost->id)
                        ->where('user_id', $user->id)
                        ->lockForUpdate()
                        ->first();

                    if ($raced) {
                        $raced->value = $value;
                        $raced->save();
                    }
                }
            }

            $score = (int) Vote::query()->where('post_id', $lockedPost->id)->sum('value');

            $lockedPost->forceFill(['score' => $score])->save();
            $post->score = $score;

            return [
                'score' => $score,
                'user_vote' => $userVote,
            ];
        });
    }
}
