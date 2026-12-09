<?php

namespace App\Services;

use App\Enums\GroupVisibility;
use App\Models\Community;
use App\Models\Group;
use App\Models\Hashtag;
use App\Models\Post;
use App\Models\User;
use App\Notifications\SocialInteractionNotification;
use Illuminate\Http\UploadedFile;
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

        return DB::transaction(function () use ($author, $data, $files): Post {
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

            $this->media->attachMedia($post, $files, [], 'media');

            $this->hashtags->syncPostHashtags($post, $post->body);

            if ($parentPost !== null) {
                $parentPost->increment('comments_count');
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
                Community::query()->whereKey($communityId)->increment('posts_count');
            }
            if ($groupId !== null && $parentPost === null) {
                Group::query()->whereKey($groupId)->increment('posts_count');
            }

            $this->notifyMentionedUsers($post, $author);

            return $post->load(['author.profile', 'hashtags', 'media', 'community', 'group']);
        });
    }

    /**
     * @param  list<UploadedFile>  $files
     * @param  list<int>  $removeMediaIds
     */
    public function updatePost(Post $post, string $body, array $files = [], array $removeMediaIds = []): Post
    {
        return DB::transaction(function () use ($post, $body, $files, $removeMediaIds): Post {
            $post->update([
                'body' => trim($body),
                'edited_at' => now(),
            ]);

            if (! empty($files) || ! empty($removeMediaIds)) {
                $this->media->attachMedia($post, $files, $removeMediaIds, 'media');
            }

            $this->hashtags->syncPostHashtags($post, $post->body);

            return $post->fresh(['hashtags', 'media']);
        });
    }

    public function deletePost(Post $post): void
    {
        DB::transaction(function () use ($post): void {
            if ($post->parent_id !== null) {
                Post::query()->whereKey($post->parent_id)->where('comments_count', '>', 0)->decrement('comments_count');
            }

            $hashtagIds = $post->hashtags()->pluck('hashtags.id')->all();
            $post->delete();
            foreach ($hashtagIds as $tagId) {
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

    public function toggleLike(User $user, Post $post): bool
    {
        return DB::transaction(function () use ($user, $post): bool {
            $exists = $user->likedPosts()->where('posts.id', $post->id)->exists();

            if ($exists) {
                $user->likedPosts()->detach($post->id);
                $liked = false;
            } else {
                $user->likedPosts()->attach($post->id, ['created_at' => now()]);
                $liked = true;
            }

            $count = $post->likes()->count();
            $post->forceFill(['likes_count' => $count])->save();

            if ($liked) {
                $url = $post->thread
                    ? route('threads.show', $post->thread).'#post-'.$post->id
                    : route('social.posts.show', $post);

                $this->notifyUnique(
                    $post->author,
                    $user,
                    'like',
                    "{$user->name} liked your post",
                    Str::limit($post->body, 140),
                    $url,
                    ['post_id' => $post->id]
                );
            }

            return $liked;
        });
    }

    public function toggleRepost(User $user, Post $post): bool
    {
        return DB::transaction(function () use ($user, $post): bool {
            $exists = $user->repostedPosts()->where('posts.id', $post->id)->exists();

            if ($exists) {
                $user->repostedPosts()->detach($post->id);
                $reposted = false;
            } else {
                $user->repostedPosts()->attach($post->id, ['created_at' => now()]);
                $reposted = true;
            }

            $count = $post->reposts()->count();
            $post->forceFill(['reposts_count' => $count])->save();

            if ($reposted) {
                $url = $post->thread
                    ? route('threads.show', $post->thread).'#post-'.$post->id
                    : route('social.posts.show', $post);

                $this->notifyUnique(
                    $post->author,
                    $user,
                    'repost',
                    "{$user->name} reposted your post",
                    Str::limit($post->body, 140),
                    $url,
                    ['post_id' => $post->id]
                );
            }

            return $reposted;
        });
    }

    public function toggleBookmark(User $user, Post $post): bool
    {
        return DB::transaction(function () use ($user, $post): bool {
            $exists = $user->bookmarkedPosts()->where('posts.id', $post->id)->exists();

            if ($exists) {
                $user->bookmarkedPosts()->detach($post->id);

                return false;
            }

            $user->bookmarkedPosts()->attach($post->id, ['created_at' => now()]);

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
