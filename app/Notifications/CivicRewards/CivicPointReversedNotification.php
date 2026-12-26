<?php

namespace App\Notifications\CivicRewards;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class CivicPointReversedNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly int $pointsDelta,
        public readonly string $eventKey,
        public readonly string $kind = 'point_reversed'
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
            'type' => 'civic_rewards.'.$this->kind,
            'event_key' => $this->eventKey,
            'points_delta' => $this->pointsDelta,
            'message_key' => 'civic_rewards.notifications.'.$this->kind,
        ];
    }
}
