<?php

namespace App\Notifications\CivicRewards;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Private achievement notification stored in database notifications.
 * Contains no private incident narrative, report reference, or identity metadata.
 */
class CivicPointsEarnedNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly int $points,
        public readonly string $contributionType,
        public readonly string $eventKey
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
            'type' => 'civic_rewards.points_earned',
            'event_key' => $this->eventKey,
            'points' => $this->points,
            'contribution_type' => $this->contributionType,
            'message_key' => 'civic_rewards.notifications.points_earned',
        ];
    }
}
