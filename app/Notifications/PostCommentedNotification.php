<?php

namespace App\Notifications;

use App\Models\Comment;
use App\Models\Post;
use App\Models\Thread;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class PostCommentedNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly Thread $thread,
        public readonly Post $post,
        public readonly Comment $comment,
        public readonly User $actor,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'post_commented',
            'thread_id' => $this->thread->id,
            'thread_slug' => $this->thread->slug,
            'thread_title' => $this->thread->title,
            'post_id' => $this->post->id,
            'comment_id' => $this->comment->id,
            'actor_name' => $this->actor->name,
            'actor_username' => $this->actor->username,
            'message' => "{$this->actor->name} commented on your post in \"{$this->thread->title}\".",
        ];
    }
}
