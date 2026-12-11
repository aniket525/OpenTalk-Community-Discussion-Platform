<?php

namespace App\Services;

use App\Enums\GroupVisibility;
use App\Models\Comment;
use App\Models\Community;
use App\Models\Group;
use App\Models\Hashtag;
use App\Models\Post;
use App\Models\User;
use App\Notifications\SocialInteractionNotification;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SocialPostService
{
    public function __construct(
        private readonly HashtagService $hashtags,
        private readonly MediaUploadService $media,
    ) {}

    /**
     * @param  array{body: string, community_id?: int|null, group_id?: int|null, parent_id?: int|null, quoted_post_id?: int|null, visibility?: string|null}  $data
     * @param  list<UploadedFile>  $files
     */
    public function createPost(User $author, array $data, array $files = []): Post
    {
        if ($author->isDeactivated() || $author->isSuspended()) {
            throw ValidationException::withMessages(['body' => 'Your account is not permitted to publish posts right now.']);
        }

        $storedMediaPaths = [];

        try {
            return DB::transaction(function () use ($author, $data, $files, &$storedMediaPaths): Post {
                $communityId = ! empty($data['community_id']) ? (int) $data['community_id'] : null;
                $groupId = ! empty($data['group_id']) ? (int) $data['group_id'] : null;
                $parentId = ! empty($data['parent_id']) ? (int) $data['parent_id'] : null;
                $quotedPostId = ! empty($data['quoted_post_id']) ? (int) $data['quoted_post_id'] : null;

                $visibility = in_array($data['visibility'] ?? 'public', ['public', 'followers', 'community', 'group'], true)
                    ? (string) ($data['visibility'] ?? 'public')
                    : 'public';

                $parentPost = null;
                if ($parentId !== null) {
                    $parentPost = Post::query()
                        ->with(['thread.category', 'group', 'community', 'author.privacySettings'])
                        ->where('is_hidden', false)
                        ->find($parentId);

                    if (
                        ! $parentPost
                        || $parentPost->trashed()
                        || $parentPost->thread_id !== null
                        || ! $this->canViewPost($author, $parentPost)
                    ) {
                        throw ValidationException::withMessages(['parent_id' => 'Parent post is unavailable.']);
                    }

                    if ($groupId !== null && (int) $parentPost->group_id !== $groupId) {
                        throw ValidationException::withMessages(['group_id' => 'Reply group does not match the parent post.']);
                    }

                    if ($communityId !== null && (int) $parentPost->community_id !== $communityId) {
                        throw ValidationException::withMessages(['community_id' => 'Reply community does not match the parent post.']);
                    }

                    $communityId ??= $parentPost->community_id;
                    $groupId ??= $parentPost->group_id;

                    if ($parentPost->visibility === 'followers' && $groupId === null) {
                        $visibility = 'followers';
                    }
                }

                if ($communityId !== null) {
                    $community = Community::query()->where('is_active', true)->find($communityId);
                    if (! $community) {
                        throw ValidationException::withMessages(['community_id' => 'Selected community is unavailable.']);
                    }
                    if ($groupId === null && $visibility !== 'followers') {
                        $visibility = 'community';
                    }
                } elseif ($visibility === 'community') {
                    throw ValidationException::withMessages(['community_id' => 'A community post must target an active community.']);
                }

                if ($groupId !== null) {
                    $group = Group::query()->find($groupId);
                    if (! $group || $group->is_archived || ! $author->can('post', $group)) {
                        throw ValidationException::withMessages(['group_id' => 'You cannot post in this group right now.']);
                    }
                    $visibility = 'group';
                } elseif ($visibility === 'group') {
                    throw ValidationException::withMessages(['group_id' => 'A group post must target a valid group.']);
                }

                if ($quotedPostId !== null) {
                    $quoted = Post::query()
                        ->with(['thread.category', 'group', 'community', 'author.privacySettings'])
                        ->where('is_hidden', false)
                        ->find($quotedPostId);

                    if (
                        ! $quoted
                        || $quoted->trashed()
                        || $quoted->visibility === 'group'
                        || $quoted->group_id !== null
                        || ! $this->canViewPost($author, $quoted)
                    ) {
                        throw ValidationException::withMessages(['quoted_post_id' => 'Quoted post cannot be referenced.']);
                    }
                }

                $post = Post::create([
                    'user_id' => $author->id,
                    'parent_id' => $parentId,
                    'quoted_post_id' => $quotedPostId,
                    'community_id' => $communityId,
                    'group_id' => $groupId,
                    'body' => trim($data['body']),
                    'is_opening' => false,
                    'visibility' => $visibility,
                ]);

                $storedMediaPaths = $this->media->attachMedia($post, $files, [], 'media');

                $this->hashtags->syncPostHashtags($post, $post->body);

                if ($parentPost !== null) {
                    $lockedParent = Post::query()->whereKey($parentPost->id)->lockForUpdate()->first();
                    if ($lockedParent) {
                        $this->syncCommentsCount($lockedParent);
                    }

                    if ($parentPost->author && $this->canViewPost($parentPost->author, $post)) {
                        $this->notifyUnique(
                            $parentPost->author,
                            $author,
                            'reply',
                            "{$author->name} replied to your post",
                            Str::limit($post->body, 140),
                            route('social.posts.show', $parentPost),
                            ['post_id' => $parentPost->id, 'reply_id' => $post->id]
                        );
                    }
                }

                if ($communityId !== null && $parentPost === null) {
                    $lockedCommunity = Community::query()->whereKey($communityId)->lockForUpdate()->first();
                    if ($lockedCommunity) {
                        $this->syncCommunityPostsCount($lockedCommunity);
                    }
                }
                if ($groupId !== null && $parentPost === null) {
                    $lockedGroup = Group::query()->whereKey($groupId)->lockForUpdate()->first();
                    if ($lockedGroup) {
                        $this->syncGroupPostsCount($lockedGroup);
                    }
                }

                $this->notifyMentionedUsers($post, $author);

                return $post->load(['author.profile', 'hashtags', 'media', 'community', 'group']);
            });
        } catch (\Throwable $e) {
            $this->media->deleteMediaPaths($storedMediaPaths);

            throw $e;
        }
    }

    /**
     * @param  list<UploadedFile>  $files
     * @param  list<int>  $removeMediaIds
     */
    public function updatePost(Post $post, string $body, array $files = [], array $removeMediaIds = []): Post
    {
        $storedMediaPaths = [];

        try {
            return DB::transaction(function () use ($post, $body, $files, $removeMediaIds, &$storedMediaPaths): Post {
                $post->update([
                    'body' => trim($body),
                    'edited_at' => now(),
                ]);

                if (! empty($files) || ! empty($removeMediaIds)) {
                    $storedMediaPaths = $this->media->attachMedia($post, $files, $removeMediaIds, 'media');
                }

                $this->hashtags->syncPostHashtags($post, $post->body);

                return $post->fresh(['hashtags', 'media']);
            });
        } catch (\Throwable $e) {
            $this->media->deleteMediaPaths($storedMediaPaths);

            throw $e;
        }
    }

    public function deletePost(Post $post): void
    {
        DB::transaction(function () use ($post): void {
            $lockedPost = Post::query()->whereKey($post->id)->lockForUpdate()->first();
            if (! $lockedPost || $lockedPost->trashed()) {
                return;
            }

            $parentId = $lockedPost->parent_id;
            $communityId = $lockedPost->community_id;
            $groupId = $lockedPost->group_id;
            $hashtagIds = $lockedPost->hashtags()->pluck('hashtags.id')->all();

            $lockedPost->delete();

            if ($parentId !== null) {
                $lockedParent = Post::query()->whereKey($parentId)->lockForUpdate()->first();
                if ($lockedParent) {
                    $this->syncCommentsCount($lockedParent);
                }
            }

            if ($communityId !== null && $parentId === null) {
                $lockedCommunity = Community::query()->whereKey($communityId)->lockForUpdate()->first();
                if ($lockedCommunity) {
                    $this->syncCommunityPostsCount($lockedCommunity);
                }
            }

            if ($groupId !== null && $parentId === null) {
                $lockedGroup = Group::query()->whereKey($groupId)->lockForUpdate()->first();
                if ($lockedGroup) {
                    $this->syncGroupPostsCount($lockedGroup);
                }
            }

            sort($hashtagIds);
            foreach ($hashtagIds as $tagId) {
                Hashtag::query()->whereKey($tagId)->lockForUpdate()->first();
                $count = DB::table('post_hashtags')
                    ->join('posts', 'posts.id', '=', 'post_hashtags.post_id')
                    ->where('post_hashtags.hashtag_id', $tagId)
                    ->whereNull('posts.deleted_at')
                    ->where('posts.is_hidden', false)
                    ->count();
                Hashtag::query()->whereKey($tagId)->update(['posts_count' => $count]);
            }
        });
    }

    public function syncCommentsCount(Post $post): int
    {
        if ($post->thread_id !== null && $post->is_opening) {
            $visibleThreadPosts = Post::query()
                ->select(['id', 'is_opening'])
                ->where('thread_id', $post->thread_id)
                ->where('is_hidden', false)
                ->whereHas('author', fn ($q) => $q->where('is_active', true))
                ->get();

            $secondaryPostsCount = $visibleThreadPosts->where('is_opening', false)->count();
            $visiblePostIds = $visibleThreadPosts->pluck('id')->all();

            $commentsByPost = empty($visiblePostIds)
                ? collect()
                : Comment::query()
                    ->select(['id', 'post_id', 'parent_id'])
                    ->whereIn('post_id', $visiblePostIds)
                    ->where('is_hidden', false)
                    ->whereHas('author', fn ($q) => $q->where('is_active', true))
                    ->get()
                    ->groupBy('post_id');

            $commentsCount = 0;
            foreach ($visiblePostIds as $postId) {
                $commentsCount += $this->countReachableCommentNodes($commentsByPost->get($postId, collect()));
            }

            $count = $secondaryPostsCount + $commentsCount;
            $post->forceFill(['comments_count' => $count])->save();

            return $count;
        }

        if ($post->thread_id !== null) {
            $count = $this->countReachableVisibleCommentsForPost($post->id);
            $post->forceFill(['comments_count' => $count])->save();

            $openingPost = Post::query()
                ->where('thread_id', $post->thread_id)
                ->where('is_opening', true)
                ->where('is_hidden', false)
                ->first();

            if ($openingPost && $openingPost->id !== $post->id) {
                $this->syncCommentsCount($openingPost);
            }

            return $count;
        }

        $childPostsCount = Post::query()
            ->where('parent_id', $post->id)
            ->where('is_hidden', false)
            ->whereHas('author', fn ($q) => $q->where('is_active', true))
            ->count();

        $commentsCount = $this->countReachableVisibleCommentsForPost($post->id);
        $count = $childPostsCount + $commentsCount;

        $post->forceFill(['comments_count' => $count])->save();

        return $count;
    }

    public function countReachableVisibleCommentsForPost(int $postId): int
    {
        $rows = Comment::query()
            ->select(['id', 'parent_id'])
            ->where('post_id', $postId)
            ->where('is_hidden', false)
            ->whereHas('author', fn ($q) => $q->where('is_active', true))
            ->get();

        return $this->countReachableCommentNodes($rows);
    }

    /**
     * Count comments & nested replies reachable from root comments so hidden or deleted parents never leave ghost counts.
     *
     * @param  Collection<int, Comment>  $comments
     */
    public function countReachableCommentNodes(Collection $comments): int
    {
        if ($comments->isEmpty()) {
            return 0;
        }

        $grouped = $comments->groupBy(fn ($comment) => (int) ($comment->parent_id ?? 0));
        $queue = $grouped->get(0, collect())->pluck('id')->all();
        $visited = [];
        $count = 0;

        while (! empty($queue)) {
            $id = array_shift($queue);
            if (isset($visited[$id])) {
                continue;
            }
            $visited[$id] = true;
            $count++;

            foreach ($grouped->get($id, collect()) as $child) {
                $queue[] = $child->id;
            }
        }

        return $count;
    }

    public function syncCommunityPostsCount(Community $community): int
    {
        $count = Post::query()
            ->where('community_id', $community->id)
            ->whereNull('parent_id')
            ->where('is_hidden', false)
            ->count();

        $community->forceFill(['posts_count' => $count])->save();

        return $count;
    }

    public function syncGroupPostsCount(Group $group): int
    {
        $count = Post::query()
            ->where('group_id', $group->id)
            ->whereNull('parent_id')
            ->where('is_hidden', false)
            ->count();

        $group->forceFill(['posts_count' => $count])->save();

        return $count;
    }

    public function toggleLike(User $user, Post $post): bool
    {
        return DB::transaction(function () use ($user, $post): bool {
            $lockedPost = Post::query()->whereKey($post->id)->lockForUpdate()->firstOrFail();

            $exists = DB::table('post_likes')
                ->where('post_id', $lockedPost->id)
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->exists();

            if ($exists) {
                $user->likedPosts()->detach($lockedPost->id);
                $liked = false;
            } else {
                try {
                    $user->likedPosts()->attach($lockedPost->id, ['created_at' => now()]);
                } catch (UniqueConstraintViolationException) {
                    // Concurrent like already persisted.
                }
                $liked = true;
            }

            $count = $lockedPost->likes()->count();
            $lockedPost->forceFill(['likes_count' => $count])->save();
            $post->likes_count = $count;

            if ($liked) {
                $url = $lockedPost->thread
                    ? route('threads.show', $lockedPost->thread).'#post-'.$lockedPost->id
                    : route('social.posts.show', $lockedPost);

                $this->notifyUnique(
                    $lockedPost->author,
                    $user,
                    'like',
                    "{$user->name} liked your post",
                    Str::limit($lockedPost->body, 140),
                    $url,
                    ['post_id' => $lockedPost->id]
                );
            }

            return $liked;
        });
    }

    public function toggleRepost(User $user, Post $post): bool
    {
        return DB::transaction(function () use ($user, $post): bool {
            $lockedPost = Post::query()->whereKey($post->id)->lockForUpdate()->firstOrFail();

            $exists = DB::table('reposts')
                ->where('post_id', $lockedPost->id)
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->exists();

            if ($exists) {
                $user->repostedPosts()->detach($lockedPost->id);
                $reposted = false;
            } else {
                try {
                    $user->repostedPosts()->attach($lockedPost->id, ['created_at' => now()]);
                } catch (UniqueConstraintViolationException) {
                    // Concurrent repost already persisted.
                }
                $reposted = true;
            }

            $count = $lockedPost->reposts()->count();
            $lockedPost->forceFill(['reposts_count' => $count])->save();
            $post->reposts_count = $count;

            if ($reposted) {
                $url = $lockedPost->thread
                    ? route('threads.show', $lockedPost->thread).'#post-'.$lockedPost->id
                    : route('social.posts.show', $lockedPost);

                $this->notifyUnique(
                    $lockedPost->author,
                    $user,
                    'repost',
                    "{$user->name} reposted your post",
                    Str::limit($lockedPost->body, 140),
                    $url,
                    ['post_id' => $lockedPost->id]
                );
            }

            return $reposted;
        });
    }

    public function toggleBookmark(User $user, Post $post): bool
    {
        return DB::transaction(function () use ($user, $post): bool {
            $exists = DB::table('bookmarks')
                ->where('post_id', $post->id)
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->exists();

            if ($exists) {
                $user->bookmarkedPosts()->detach($post->id);

                return false;
            }

            try {
                $user->bookmarkedPosts()->attach($post->id, ['created_at' => now()]);
            } catch (UniqueConstraintViolationException) {
                // Concurrent bookmark already persisted.
            }

            return true;
        });
    }

    public function canViewPost(?User $viewer, Post $post): bool
    {
        if ($post->trashed()) {
            return false;
        }

        if ($viewer && $viewer->isDeactivated()) {
            return false;
        }

        if ($post->thread_id !== null) {
            $post->loadMissing(['thread.category', 'author']);
            $thread = $post->thread;
            if (! $thread || $thread->trashed()) {
                return false;
            }

            $category = $thread->category;
            if (! $category || (! $category->is_active && ! ($viewer?->isAdmin() ?? false))) {
                return false;
            }

            if ($post->is_hidden || $thread->is_hidden) {
                return $viewer !== null && $viewer->moderatesCategory($thread->category_id);
            }

            if ($post->author && ($post->author->isDeactivated() || ($viewer && $post->author->hasBlockRelationshipWith($viewer)))) {
                return false;
            }

            return true;
        }

        if ($post->is_hidden) {
            return $viewer !== null && ($viewer->isModerator() || $viewer->isAdmin());
        }

        if ($post->parent_id !== null) {
            $post->loadMissing('parent');
            if (! $post->parent || $post->parent->trashed() || $post->parent->is_hidden) {
                return $viewer !== null && ($viewer->isModerator() || $viewer->isAdmin());
            }
        }

        $author = $post->author;
        if (! $author || $author->isDeactivated()) {
            return false;
        }

        if ($viewer && $author->hasBlockRelationshipWith($viewer)) {
            return false;
        }

        if ($post->community_id !== null) {
            $post->loadMissing('community');
            if (! $post->community || (! $post->community->is_active && ! ($viewer?->isAdmin() ?? false))) {
                return false;
            }
        }

        if ($post->group_id !== null) {
            $post->loadMissing('group');
            $group = $post->group;
            if (! $group || $group->trashed()) {
                return false;
            }
            if ($group->visibility === GroupVisibility::Public) {
                return true;
            }

            return $viewer !== null && ($viewer->isAdmin() || $group->hasActiveMember($viewer));
        }

        $privacy = $author->privacySettings;
        $restrictedAuthor = $privacy && ($privacy->is_private || $privacy->profile_visibility !== 'public' || $privacy->activity_visibility !== 'public');

        if ($post->visibility === 'followers' || $restrictedAuthor) {
            return $viewer !== null && ($viewer->id === $author->id || $viewer->isAdmin() || $viewer->hasFollowed($author));
        }

        return true;
    }

    private function notifyMentionedUsers(Post $post, User $author): void
    {
        if (! preg_match_all('/(?<![\w@])@([A-Za-z0-9_-]{3,32})\b/', $post->body, $matches)) {
            return;
        }

        $usernames = collect($matches[1])
            ->map(fn ($u) => Str::lower($u))
            ->unique()
            ->take(5)
            ->values();

        if ($usernames->isEmpty()) {
            return;
        }

        $recipients = User::query()
            ->whereIn('username', $usernames)
            ->whereKeyNot($author->id)
            ->where('is_active', true)
            ->get();

        foreach ($recipients as $recipient) {
            if ($recipient->isDeactivated() || ! $this->canViewPost($recipient, $post)) {
                continue;
            }

            $this->notifyUnique(
                $recipient,
                $author,
                'mention',
                "{$author->name} mentioned you in a post",
                Str::limit($post->body, 140),
                route('social.posts.show', $post),
                ['post_id' => $post->id]
            );
        }
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function notifyUnique(?User $recipient, User $actor, string $type, string $title, string $excerpt, string $url, array $meta = []): void
    {
        if (! $recipient || $recipient->id === $actor->id || $recipient->isDeactivated()) {
            return;
        }

        if ($recipient->hasBlockRelationshipWith($actor)) {
            return;
        }

        $alreadyNotified = $recipient->notifications()
            ->where('type', SocialInteractionNotification::class)
            ->where('data->type', $type)
            ->where('data->actor_username', $actor->username)
            ->when(isset($meta['post_id']), fn ($q) => $q->where('data->post_id', $meta['post_id']))
            ->exists();

        if ($alreadyNotified && in_array($type, ['like', 'repost'], true)) {
            return;
        }

        $recipient->notify(new SocialInteractionNotification(
            $type,
            $actor->name,
            $actor->username,
            $title,
            $excerpt,
            $url,
            $meta
        ));
    }
}
