<?php

namespace App\Notifications\CivicRewards;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class BadgeEarnedNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly string $badgeCode,
        public readonly string $nameEn,
        public readonly string $nameBn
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
            'type' => 'civic_rewards.badge_earned',
            'event_key' => 'badge:'.$this->badgeCode,
            'badge_code' => $this->badgeCode,
            'name_en' => $this->nameEn,
            'name_bn' => $this->nameBn,
            'message_key' => 'civic_rewards.notifications.badge_earned',
        ];
    }
}
