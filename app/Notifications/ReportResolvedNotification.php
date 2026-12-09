<?php

namespace App\Notifications;

use App\Enums\ReportStatus;
use App\Models\Report;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class ReportResolvedNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly Report $report,
        public readonly ReportStatus $status,
        public readonly ?int $threadId = null,
        public readonly ?string $threadTitle = null,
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
        $label = strtolower($this->status->label());
        $note = $this->report->resolution_note ? " Note: {$this->report->resolution_note}" : '';

        return [
            'kind' => 'report_resolved',
            'report_id' => $this->report->id,
            'status' => $this->status->value,
            'thread_id' => $this->threadId,
            'thread_title' => $this->threadTitle,
            'message' => "Your report #{$this->report->id} was {$label}.{$note}",
        ];
    }
}
