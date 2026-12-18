<?php

namespace App\Notifications\Moderation;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class UserModerationActionNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly string $actionType,
        public readonly string $eventKind,
        public readonly ?string $expiresAtIso = null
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
            'type' => 'moderation.user_action',
            'action_type' => $this->actionType,
            'event_kind' => $this->eventKind,
            'expires_at' => $this->expiresAtIso,
            'message_key' => 'moderation.notifications.'.$this->eventKind,
        ];
    }
}
