<?php

namespace App\Notifications\Moderation;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class ModerationOutcomeNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly string $reportReference,
        public readonly string $actionCode
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * Never discloses flagger identities or sensitive report descriptions.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'moderation.report_outcome',
            'reference' => $this->reportReference,
            'action' => $this->actionCode,
            'message_key' => 'moderation.notifications.report_outcome',
        ];
    }
}
