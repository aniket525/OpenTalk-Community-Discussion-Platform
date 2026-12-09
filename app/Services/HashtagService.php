<?php

namespace App\Services;

use App\Models\Hashtag;
use App\Models\Post;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class HashtagService
{
    public function __construct(private readonly MarkdownService $markdown) {}

    /**
     * Extract unique normalized hashtag names from post text.
     *
     * @return list<array{name: string, slug: string}>
     */
    public function extractTags(string $body): array
    {
        if (! preg_match_all('/(?<![\w&#])#([A-Za-z][A-Za-z0-9_]{1,49})\b/u', $body, $matches)) {
            return [];
        }

        $unique = [];
        foreach ($matches[1] as $raw) {
            $slug = Str::lower($raw);
            if (! isset($unique[$slug])) {
                $unique[$slug] = [
                    'name' => Str::limit($raw, 80, ''),
                    'slug' => Str::limit($slug, 80, ''),
                ];
            }
        }

        return array_values($unique);
    }

    /**
     * Sync detected hashtags for a post and maintain accurate post counts.
     *
     * @return Collection<int, Hashtag>
     */
    public function syncPostHashtags(Post $post, string $body): Collection
    {
        return DB::transaction(function () use ($post, $body): Collection {
            $existingIds = $post->hashtags()->pluck('hashtags.id')->all();
            $parsed = $this->extractTags($body);

            $tagIds = [];
            $tags = collect();

            foreach ($parsed as $item) {
                try {
                    $tag = Hashtag::query()->firstOrCreate(
                        ['slug' => $item['slug']],
                        ['name' => $item['name'], 'posts_count' => 0, 'followers_count' => 0]
                    );
                } catch (UniqueConstraintViolationException) {
                    $tag = Hashtag::query()->where('slug', $item['slug'])->firstOrFail();
                }

                $tagIds[$tag->id] = ['created_at' => $post->created_at ?? now()];
                $tags->push($tag);
            }

            $post->hashtags()->sync($tagIds);

            $affectedIds = array_values(array_unique([...$existingIds, ...array_keys($tagIds)]));
            $this->refreshPostCounts($affectedIds);

            return $tags;
        });
    }

    public function refreshCountsForPost(Post $post): void
    {
        $ids = $post->hashtags()->pluck('hashtags.id')->all();
        $this->refreshPostCounts($ids);
    }

    public function toggleFollow(User $user, Hashtag $hashtag): bool
    {
        return DB::transaction(function () use ($user, $hashtag): bool {
            $lockedHashtag = Hashtag::query()->whereKey($hashtag->id)->lockForUpdate()->firstOrFail();

            $exists = DB::table('user_hashtags')
                ->where('user_id', $user->id)
                ->where('hashtag_id', $lockedHashtag->id)
                ->lockForUpdate()
                ->exists();

            if ($exists) {
                $user->followedHashtags()->detach($lockedHashtag->id);
                $following = false;
            } else {
                try {
                    $user->followedHashtags()->attach($lockedHashtag->id, ['created_at' => now()]);
                } catch (UniqueConstraintViolationException) {
                    // Concurrent follow request already created row.
                }
                $following = true;
            }

            $count = $lockedHashtag->followers()->count();
            $lockedHashtag->forceFill([
                'followers_count' => $count,
            ])->save();
            $hashtag->followers_count = $count;

            return $following;
        });
    }

    /**
     * Compute trending hashtags using time-decayed engagement and anti-spam guards.
     *
     * @return Collection<int, Hashtag>
     */
    public function trending(int $limit = 10): Collection
    {
        $cutoff = now()->subDays(14);

        $hashtags = Hashtag::query()
            ->withCount([
                'posts as visible_posts_count' => fn ($q) => $q
                    ->where('posts.is_hidden', false)
                    ->whereNull('posts.deleted_at')
                    ->where('posts.visibility', 'public'),
            ])
            ->where(function ($q): void {
                $q->where('posts_count', '>', 0)->orWhere('followers_count', '>', 0);
            })
            ->get();

        $recentScores = DB::table('post_hashtags')
            ->join('posts', 'posts.id', '=', 'post_hashtags.post_id')
            ->where('posts.is_hidden', false)
            ->whereNull('posts.deleted_at')
            ->where('posts.visibility', 'public')
            ->where('posts.created_at', '>=', $cutoff)
            ->select(
                'post_hashtags.hashtag_id',
                DB::raw('COUNT(DISTINCT posts.user_id) as unique_authors'),
                DB::raw('COUNT(posts.id) as recent_posts'),
                DB::raw('SUM(posts.likes_count * 2 + posts.reposts_count * 3 + posts.comments_count * 2) as engagement')
            )
            ->groupBy('post_hashtags.hashtag_id')
            ->get()
            ->keyBy('hashtag_id');

        return $hashtags
            ->map(function (Hashtag $tag) use ($recentScores): Hashtag {
                $stats = $recentScores->get($tag->id);
                $recentPosts = (int) ($stats->recent_posts ?? 0);
                $uniqueAuthors = (int) ($stats->unique_authors ?? 0);
                $engagement = (int) ($stats->engagement ?? 0);

                // Anti-spam dampening: cap posts weight by unique authors * 3
                $effectivePosts = min($recentPosts, max($uniqueAuthors, 1) * 3);
                $score = ($effectivePosts * 5) + $engagement + $tag->followers_count + ($tag->visible_posts_count ?? 0);

                $tag->setAttribute('trend_score', $score);

                return $tag;
            })
            ->sortByDesc('trend_score')
            ->take($limit)
            ->values();
    }

    /**
     * @return Collection<int, Hashtag>
     */
    public function related(Hashtag $hashtag, int $limit = 6): Collection
    {
        $postIds = DB::table('post_hashtags')
            ->where('hashtag_id', $hashtag->id)
            ->pluck('post_id');

        if ($postIds->isEmpty()) {
            return collect();
        }

        return Hashtag::query()
            ->where('id', '!=', $hashtag->id)
            ->whereHas('posts', fn ($q) => $q->whereIn('posts.id', $postIds)->where('posts.is_hidden', false))
            ->orderByDesc('posts_count')
            ->limit($limit)
            ->get();
    }

    /**
     * Render sanitized rich text with clickable #hashtags and @mentions.
     */
    public function formatPostHtml(string $body): string
    {
        $safeHtml = $this->markdown->toHtml($body);
        $parts = preg_split('/(<[^>]+>)/', $safeHtml, -1, PREG_SPLIT_DELIM_CAPTURE);

        if (! is_array($parts)) {
            return $safeHtml;
        }

        $insideLinkOrCode = 0;
        $output = '';

        foreach ($parts as $part) {
            if ($part === '') {
                continue;
            }

            if ($part[0] === '<') {
                if (preg_match('/^<(a|code|pre)\b/i', $part)) {
                    $insideLinkOrCode++;
                } elseif (preg_match('/^<\/(a|code|pre)>/i', $part)) {
                    $insideLinkOrCode = max(0, $insideLinkOrCode - 1);
                }
                $output .= $part;

                continue;
            }

            if ($insideLinkOrCode > 0) {
                $output .= $part;

                continue;
            }

            $withTags = preg_replace_callback(
                '/(?<![\w&#])#([A-Za-z][A-Za-z0-9_]{1,49})\b/u',
                function (array $m): string {
                    $slug = Str::lower($m[1]);
                    $url = route('hashtags.show', ['hashtag' => $slug]);
                    $label = e('#'.$m[1]);

                    return '<a href="'.e($url).'" class="adda-inline-tag">'.$label.'</a>';
                },
                $part
            ) ?? $part;

            $withMentions = preg_replace_callback(
                '/(?<![\w@])@([A-Za-z0-9_-]{3,32})\b/',
                function (array $m): string {
                    $username = Str::lower($m[1]);
                    $url = route('profiles.show', ['user' => $username]);
                    $label = e('@'.$m[1]);

                    return '<a href="'.e($url).'" class="adda-inline-mention">'.$label.'</a>';
                },
                $withTags
            ) ?? $withTags;

            $output .= $withMentions;
        }

        return $output;
    }

    /**
     * @param  list<int>  $hashtagIds
     */
    private function refreshPostCounts(array $hashtagIds): void
    {
        sort($hashtagIds);

        foreach ($hashtagIds as $id) {
            Hashtag::query()->whereKey($id)->lockForUpdate()->first();

            $count = DB::table('post_hashtags')
                ->join('posts', 'posts.id', '=', 'post_hashtags.post_id')
                ->where('post_hashtags.hashtag_id', $id)
                ->whereNull('posts.deleted_at')
                ->where('posts.is_hidden', false)
                ->count();

            Hashtag::query()->whereKey($id)->update(['posts_count' => $count]);
        }
    }
}
