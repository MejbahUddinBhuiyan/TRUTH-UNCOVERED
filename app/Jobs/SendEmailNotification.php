<?php

namespace App\Jobs;

use App\Models\EmailNotification;
use App\Services\Notifications\BrevoEmailService;
use App\Services\Notifications\BrevoSendResult;
use App\Services\Notifications\EmailContentRenderer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

/**
 * Sends one queued email through Brevo. Retries only temporary failures
 * (5xx, refused connections, 429 after the advertised reset). Permanent 4xx
 * errors fail immediately; timeouts become "delivery unknown" and are not
 * resent automatically.
 */
class SendEmailNotification implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    /** @var list<int> */
    public const BACKOFF = [60, 300, 900, 1800];

    public const MAX_RATE_LIMIT_DELAY = 3600;

    public function __construct(public readonly int $notificationId) {}

    public function handle(BrevoEmailService $brevo, EmailContentRenderer $renderer): void
    {
        $notification = DB::transaction(function (): ?EmailNotification {
            $record = EmailNotification::query()->whereKey($this->notificationId)->lockForUpdate()->first();
            if ($record === null || ! in_array($record->status, [EmailNotification::QUEUED, EmailNotification::PENDING], true)) {
                return null; // already handled: never send twice
            }
            // Claim before releasing the lock. If the worker dies during the
            // HTTP request, leave delivery uncertain instead of sending twice.
            $record->forceFill([
                'status' => EmailNotification::DELIVERY_UNKNOWN,
                'attempts' => $record->attempts + 1,
            ])->save();

            return $record;
        });
        if ($notification === null) {
            return;
        }

        $recipient = $notification->user;
        if ($notification->is_demo) {
            $notification->forceFill(['status' => EmailNotification::SKIPPED, 'skip_reason' => 'demo'])->save();

            return;
        }
        if ($recipient === null || blank($recipient->email) || ! $brevo->isEnabled()) {
            $notification->forceFill(['status' => EmailNotification::SKIPPED, 'skip_reason' => $recipient === null ? 'no_recipient' : 'disabled'])->save();

            return;
        }

        $content = $renderer->render($notification);
        $result = $brevo->send($recipient->email, null, $content['subject'], $content['html'], $content['text'], [str_replace('.', '_', $notification->event)]);

        $notification->last_http_status = $result->httpStatus;
        $notification->last_error_code = $result->errorCode;

        match ($result->outcome) {
            BrevoSendResult::ACCEPTED => $notification->forceFill([
                'status' => EmailNotification::ACCEPTED,
                'provider_message_id' => $result->messageId,
                'accepted_at' => now(),
                'last_error_code' => null,
            ])->save(),
            BrevoSendResult::UNKNOWN => $notification->forceFill(['status' => EmailNotification::DELIVERY_UNKNOWN])->save(),
            BrevoSendResult::FAILED => $this->fail_($notification),
            BrevoSendResult::RATE_LIMITED => $this->retryOrFail($notification, min(self::MAX_RATE_LIMIT_DELAY, (int) $result->retryAfterSeconds)),
            default => $this->retryOrFail($notification, self::BACKOFF[min($notification->attempts - 1, count(self::BACKOFF) - 1)]),
        };
    }

    private function retryOrFail(EmailNotification $notification, int $delay): void
    {
        if ($notification->attempts >= $this->tries) {
            $this->fail_($notification);

            return;
        }
        $notification->forceFill(['status' => EmailNotification::QUEUED])->save();
        $this->release($delay);
    }

    private function fail_(EmailNotification $notification): void
    {
        $notification->forceFill(['status' => EmailNotification::FAILED, 'failed_at' => now()])->save();
    }
}
