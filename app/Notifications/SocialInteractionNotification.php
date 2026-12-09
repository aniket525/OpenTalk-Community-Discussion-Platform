<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class SocialInteractionNotification extends Notification
{
    use Queueable;

    /**
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        private readonly string $eventType,
        private readonly string $actorName,
        private readonly string $actorUsername,
        private readonly string $title,
        private readonly string $excerpt,
        private readonly string $url,
        private readonly array $meta = [],
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        $prefs = $notifiable->notificationPreferences;

        if ($prefs) {
            $allowed = match ($this->eventType) {
                'follow', 'follow_request' => $prefs->follow_notifications,
                'like' => $prefs->like_notifications,
                'comment', 'reply' => $prefs->comment_notifications,
                'mention' => $prefs->mention_notifications,
                'repost' => $prefs->repost_notifications,
                'group_invite', 'group_approved', 'group_announcement', 'group_role' => $prefs->group_notifications,
                'message' => $prefs->message_notifications,
                default => true,
            };

            if (! $allowed) {
                return [];
            }
        }

        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => $this->eventType,
            'actor_name' => $this->actorName,
            'actor_username' => $this->actorUsername,
            'title' => $this->title,
            'excerpt' => $this->excerpt,
            'url' => $this->url,
            ...$this->meta,
        ];
    }
}
