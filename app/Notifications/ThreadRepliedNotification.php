<?php

namespace App\Notifications;

use App\Models\Post;
use App\Models\Thread;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class ThreadRepliedNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly Thread $thread,
        public readonly Post $post,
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
            'kind' => 'thread_replied',
            'thread_id' => $this->thread->id,
            'thread_slug' => $this->thread->slug,
            'thread_title' => $this->thread->title,
            'post_id' => $this->post->id,
            'actor_name' => $this->actor->name,
            'actor_username' => $this->actor->username,
            'message' => "{$this->actor->name} replied to \"{$this->thread->title}\".",
        ];
    }
}
