<?php

namespace App\Notifications;

use App\Enums\CitizenVerificationStatus;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a citizen that their verification status changed (Member-3).
 *
 * Contains no document, no image, no NID details and no internal note: only
 * the new status and a link to the private status page.
 * Uses the project's ordinary mail setup (MAIL_MAILER=log locally).
 */
class CitizenVerificationStatusChanged extends Notification
{
    use Queueable;

    public function __construct(public readonly CitizenVerificationStatus $status) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('verification.notifications.subject'))
            ->greeting(__('verification.notifications.greeting'))
            ->line(__('verification.notifications.status_line', ['status' => $this->status->label()]))
            ->line(__('verification.notifications.'.$this->status->value))
            ->action(__('verification.notifications.action'), route('citizen.verification.index'))
            ->line(__('verification.notifications.privacy'));
    }
}
