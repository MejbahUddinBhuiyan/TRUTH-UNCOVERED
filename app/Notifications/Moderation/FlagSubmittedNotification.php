<?php

namespace App\Notifications\Moderation;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class FlagSubmittedNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly string $reportReference,
        public readonly string $reasonCode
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
            'type' => 'moderation.flag_received',
            'reference' => $this->reportReference,
            'reason' => $this->reasonCode,
            'message_key' => 'moderation.notifications.flag_received',
        ];
    }
}
