<?php

namespace App\Notifications;

use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class AccountSuspendedNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly bool $suspended,
        public readonly ?CarbonInterface $until = null,
        public readonly ?string $reason = null,
        public readonly bool $permanent = false,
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
        if (! $this->suspended) {
            return [
                'kind' => 'account_unsuspended',
                'message' => 'Your OpenTalk account suspension has been lifted.',
            ];
        }

        $durationText = $this->permanent
            ? 'permanently'
            : 'until '.($this->until?->toDayDateTimeString() ?? 'further notice');

        $reasonText = $this->reason ? " Reason: {$this->reason}" : '';

        return [
            'kind' => 'account_suspended',
            'permanent' => $this->permanent,
            'suspended_until' => $this->until?->toIso8601String(),
            'reason' => $this->reason,
            'message' => "Your OpenTalk account has been suspended {$durationText}.{$reasonText}",
        ];
    }
}
