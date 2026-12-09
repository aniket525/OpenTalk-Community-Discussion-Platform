<?php

namespace App\Notifications;

use App\Models\Thread;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class ContentModeratedNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly string $contentType,
        public readonly string $actionLabel,
        public readonly Thread $thread,
        public readonly ?string $reason,
        public readonly User $moderator,
        public readonly ?int $postId = null,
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
        $suffix = $this->reason ? " Reason: {$this->reason}" : '';

        return [
            'kind' => 'content_moderated',
            'content_type' => $this->contentType,
            'action' => $this->actionLabel,
            'thread_id' => $this->thread->id,
            'thread_slug' => $this->thread->slug,
            'thread_title' => $this->thread->title,
            'post_id' => $this->postId,
            'message' => "Your {$this->contentType} in \"{$this->thread->title}\" was {$this->actionLabel}.{$suffix}",
        ];
    }
}
