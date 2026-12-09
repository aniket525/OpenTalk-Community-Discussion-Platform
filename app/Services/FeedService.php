<?php

namespace App\Services;

use App\Enums\GroupVisibility;
use App\Models\Post;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class FeedService
{
    public function getFeed(?User $viewer, string $tab = 'for_you', int $perPage = 15): LengthAwarePaginator
    {
        $query = $this->baseVisibleQuery($viewer);

        if ($tab === 'following' && $viewer) {
            $followedUserIds = $viewer->following()
                ->wherePivot('status', 'accepted')
                ->pluck('users.id')
                ->all();
            $followedTagIds = $viewer->followedHashtags()->pluck('hashtags.id')->all();
            $joinedCommunityIds = $viewer->communities()->pluck('communities.id')->all();

            $query->where(function (Builder $q) use ($viewer, $followedUserIds, $followedTagIds, $joinedCommunityIds): void {
                $q->where('user_id', $viewer->id);

                if (! empty($followedUserIds)) {
                    $q->orWhereIn('user_id', $followedUserIds);
                }
                if (! empty($followedTagIds)) {
                    $q->orWhereHas('hashtags', fn (Builder $hq) => $hq->whereIn('hashtags.id', $followedTagIds));
                }
                if (! empty($joinedCommunityIds)) {
                    $q->orWhereIn('community_id', $joinedCommunityIds);
                }
            });
        }

        if ($tab === 'for_you') {
            if ($viewer) {
                $followedUserIds = $viewer->following()
                    ->wherePivot('status', 'accepted')
                    ->pluck('users.id')
                    ->all();
                $followedTagIds = $viewer->followedHashtags()->pluck('hashtags.id')->all();

                $boostCases = [];
                if (! empty($followedUserIds)) {
                    $idList = implode(',', array_map('intval', $followedUserIds));
                    $boostCases[] = "WHEN user_id IN ({$idList}) THEN 25";
                }
                $engagementExpr = '(likes_count * 2 + reposts_count * 3 + comments_count * 2)';
                if (! empty($boostCases)) {
                    $caseSql = 'CASE '.implode(' ', $boostCases).' ELSE 0 END';
                    $query->orderByRaw("({$caseSql} + {$engagementExpr}) DESC");
                } else {
                    $query->orderByRaw("{$engagementExpr} DESC");
                }

                if (! empty($followedTagIds)) {
                    $query->withCount([
                        'hashtags as followed_tags_match' => fn (Builder $hq) => $hq->whereIn('hashtags.id', $followedTagIds),
                    ])->orderByDesc('followed_tags_match');
                }
            } else {
                $query->orderByRaw('(likes_count * 2 + reposts_count * 3 + comments_count * 2) DESC');
            }
        }

        return $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function baseVisibleQuery(?User $viewer): Builder
    {
        $query = Post::query()
            ->with([
                'author.profile',
                'hashtags',
                'media',
                'community',
                'group',
                'quotedPost.author.profile',
                'quotedPost.author.privacySettings',
                'quotedPost.group',
                'quotedPost.community',
                'quotedPost.thread.category',
                'thread.category',
            ])
            ->where('posts.is_hidden', false)
            ->whereNull('posts.parent_id')
            ->where(function (Builder $cq): void {
                $cq->whereNull('posts.community_id')
                    ->orWhereHas('community', fn (Builder $c) => $c->where('is_active', true));
            })
            ->where(function (Builder $q): void {
                // Include standalone social posts and thread opening posts
                $q->whereNull('posts.thread_id')
                    ->orWhere(function (Builder $tq): void {
                        $tq->where('posts.is_opening', true)
                            ->whereHas('thread', fn (Builder $t) => $t->where('is_hidden', false)
                                ->whereHas('category', fn (Builder $c) => $c->where('is_active', true)));
                    });
            })
            ->whereHas('author', fn (Builder $u) => $u->where('is_active', true));

        if ($viewer) {
            $blockedIds = $viewer->allBlockedUserIds();
            if (! empty($blockedIds)) {
                $query->whereNotIn('posts.user_id', $blockedIds);
            }

            $followedIds = $viewer->following()
                ->wherePivot('status', 'accepted')
                ->pluck('users.id')
                ->all();

            $joinedGroupIds = $viewer->groups()
                ->wherePivot('status', '!=', 'banned')
                ->pluck('groups.id')
                ->all();

            $query->where(function (Builder $q) use ($viewer, $followedIds): void {
                $q->where('posts.user_id', $viewer->id)
                    ->orWhereNotNull('posts.group_id')
                    ->orWhere(function (Builder $pub): void {
                        $pub->whereIn('posts.visibility', ['public', 'community'])
                            ->whereDoesntHave('author.privacySettings', fn (Builder $p) => $p
                                ->where('is_private', true)
                                ->orWhere('profile_visibility', '!=', 'public')
                                ->orWhere('activity_visibility', '!=', 'public'));
                    });

                if (! empty($followedIds)) {
                    $q->orWhere(function (Builder $fol) use ($followedIds): void {
                        $fol->whereIn('posts.user_id', $followedIds)
                            ->whereIn('posts.visibility', ['public', 'followers', 'community']);
                    });
                }
            });

            $query->where(function (Builder $gq) use ($joinedGroupIds): void {
                $gq->whereNull('posts.group_id')
                    ->orWhereHas('group', fn (Builder $g) => $g->where('visibility', GroupVisibility::Public->value));

                if (! empty($joinedGroupIds)) {
                    $gq->orWhereIn('posts.group_id', $joinedGroupIds);
                }
            });

            $mutedWords = $viewer->mutedWords()->pluck('word')->all();
            foreach ($mutedWords as $word) {
                $escaped = str_replace(['%', '_'], ['\%', '\_'], trim($word));
                if ($escaped !== '') {
                    $query->where('posts.body', 'not like', '%'.$escaped.'%');
                }
            }
        } else {
            $query->where(function (Builder $q): void {
                $q->whereIn('posts.visibility', ['public', 'community'])
                    ->orWhereNotNull('posts.group_id');
            })
                ->whereDoesntHave('author.privacySettings', fn (Builder $p) => $p
                    ->where('is_private', true)
                    ->orWhere('profile_visibility', '!=', 'public')
                    ->orWhere('activity_visibility', '!=', 'public'))
                ->where(function (Builder $gq): void {
                    $gq->whereNull('posts.group_id')
                        ->orWhereHas('group', fn (Builder $g) => $g->where('visibility', GroupVisibility::Public->value));
                });
        }

        return $query;
    }
}
