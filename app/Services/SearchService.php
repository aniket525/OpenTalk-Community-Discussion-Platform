<?php

namespace App\Services;

use App\Enums\GroupVisibility;
use App\Models\Community;
use App\Models\Group;
use App\Models\Hashtag;
use App\Models\Thread;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class SearchService
{
    public function search(string $query, ?string $categorySlug = null, int $perPage = 15): LengthAwarePaginator
    {
        $tokens = $this->tokenize($query);

        $builder = Thread::query()
            ->where('is_hidden', false)
            ->whereHas('category', function (Builder $q) use ($categorySlug): void {
                $q->where('is_active', true);

                if ($categorySlug !== null && $categorySlug !== '') {
                    $q->where('slug', $categorySlug);
                }
            })
            ->with(['category', 'author', 'openingPost'])
            ->withSum(['posts as votes_total' => fn ($q) => $q->where('is_hidden', false)], 'score');

        foreach ($tokens as $token) {
            $pattern = '%'.$this->escapeLike($token).'%';

            $builder->where(function (Builder $q) use ($pattern): void {
                $q->where('title', 'like', $pattern)
                    ->orWhereHas('category', fn (Builder $c) => $c->where('name', 'like', $pattern))
                    ->orWhereHas('posts', function (Builder $p) use ($pattern): void {
                        $p->where('is_hidden', false)
                            ->where('body', 'like', $pattern);
                    });
            });
        }

        if ($tokens !== []) {
            $firstPattern = '%'.$this->escapeLike($tokens[0]).'%';
            $builder->orderByRaw('CASE WHEN title LIKE ? THEN 0 ELSE 1 END', [$firstPattern]);
        }

        return $builder
            ->orderByDesc('is_pinned')
            ->orderByDesc('last_posted_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Safely escape text and highlight search terms with <mark>.
     */
    public function highlight(string $text, string $query, int $limit = 220, bool $stripTags = false): string
    {
        $source = $stripTags ? strip_tags($text) : $text;
        $plain = trim((string) preg_replace('/\s+/', ' ', $source));
        $snippet = Str::limit($plain, $limit);
        $escaped = e($snippet);

        $tokens = $this->tokenize($query);
        if ($tokens === []) {
            return $escaped;
        }

        $patterns = array_map(
            fn (string $token): string => preg_quote(e($token), '/'),
            $tokens
        );

        $regex = '/('.implode('|', $patterns).')/iu';

        return preg_replace($regex, '<mark class="adda-mark">$1</mark>', $escaped) ?? $escaped;
    }

    /**
     * @return list<string>
     */
    public function tokenize(string $query): array
    {
        $parts = preg_split('/\s+/u', trim($query), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_slice(array_unique($parts), 0, 5));
    }

    public function searchSocialPosts(string $query, ?User $viewer, int $perPage = 15): LengthAwarePaginator
    {
        $tokens = $this->tokenize($query);
        $builder = app(FeedService::class)->baseVisibleQuery($viewer);

        foreach ($tokens as $token) {
            $pattern = '%'.$this->escapeLike($token).'%';
            $builder->where('posts.body', 'like', $pattern);
        }

        return $builder->latest('posts.created_at')->paginate($perPage)->withQueryString();
    }

    public function searchUsers(string $query, ?User $viewer, int $perPage = 15): LengthAwarePaginator
    {
        $tokens = $this->tokenize($query);
        $builder = User::query()
            ->with(['profile', 'profileRoles'])
            ->where('is_active', true)
            ->where('is_permanently_suspended', false)
            ->whereDoesntHave('privacySettings', fn (Builder $p) => $p->where('profile_visibility', 'private'));

        if ($viewer) {
            $blockedIds = $viewer->blockedUsers()->pluck('users.id')->all();
            if (! empty($blockedIds)) {
                $builder->whereNotIn('id', $blockedIds);
            }
        }

        foreach ($tokens as $token) {
            $pattern = '%'.$this->escapeLike(ltrim($token, '@')).'%';
            $builder->where(function (Builder $q) use ($pattern): void {
                $q->where('name', 'like', $pattern)
                    ->orWhere('username', 'like', $pattern)
                    ->orWhereHas('profile', fn (Builder $p) => $p->where('profession', 'like', $pattern));
            });
        }

        return $builder->orderBy('name')->paginate($perPage)->withQueryString();
    }

    public function searchHashtags(string $query, int $perPage = 15): LengthAwarePaginator
    {
        $tokens = $this->tokenize($query);
        $builder = Hashtag::query();

        foreach ($tokens as $token) {
            $pattern = '%'.$this->escapeLike(ltrim($token, '#')).'%';
            $builder->where(fn (Builder $q) => $q->where('name', 'like', $pattern)->orWhere('slug', 'like', $pattern));
        }

        return $builder->orderByDesc('posts_count')->paginate($perPage)->withQueryString();
    }

    public function searchCommunities(string $query, int $perPage = 15): LengthAwarePaginator
    {
        $tokens = $this->tokenize($query);
        $builder = Community::query()->where('is_active', true);

        foreach ($tokens as $token) {
            $pattern = '%'.$this->escapeLike($token).'%';
            $builder->where(fn (Builder $q) => $q->where('name', 'like', $pattern)->orWhere('description', 'like', $pattern));
        }

        return $builder->orderByDesc('members_count')->paginate($perPage)->withQueryString();
    }

    public function searchGroups(string $query, ?User $viewer, int $perPage = 15): LengthAwarePaginator
    {
        $tokens = $this->tokenize($query);
        $builder = Group::query()
            ->where('is_archived', false)
            ->where(function (Builder $q) use ($viewer): void {
                $q->whereIn('visibility', [GroupVisibility::Public->value, GroupVisibility::Private->value]);
                if ($viewer) {
                    $q->orWhereHas('memberships', fn (Builder $m) => $m
                        ->where('user_id', $viewer->id)
                        ->where('status', '!=', 'banned'));
                }
            });

        foreach ($tokens as $token) {
            $pattern = '%'.$this->escapeLike($token).'%';
            $builder->where(fn (Builder $q) => $q->where('name', 'like', $pattern)->orWhere('description', 'like', $pattern));
        }

        return $builder->orderByDesc('members_count')->paginate($perPage)->withQueryString();
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
