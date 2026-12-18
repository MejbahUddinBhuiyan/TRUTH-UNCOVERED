<?php

namespace App\Services\Notifications;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Response;

/**
 * Minimal client for Brevo's transactional email endpoint
 * (POST https://api.brevo.com/v3/smtp/email, header `api-key`, 201 + messageId).
 *
 * The API key is read from configuration at call time and is only ever placed
 * in the outgoing request header. It is never logged, returned or rendered.
 */
class BrevoEmailService
{
    public function __construct(private readonly HttpFactory $http) {}

    public function isEnabled(): bool
    {
        return (bool) config('services.brevo.enabled') && $this->isConfigured();
    }

    public function isConfigured(): bool
    {
        return filled(config('services.brevo.key')) && filled(config('services.brevo.sender_email'));
    }

    /** @param list<string> $tags */
    public function send(string $toEmail, ?string $toName, string $subject, string $html, string $text, array $tags = []): BrevoSendResult
    {
        $payload = [
            'sender' => array_filter([
                'email' => (string) config('services.brevo.sender_email'),
                'name' => (string) config('services.brevo.sender_name', 'Truth Uncovered'),
            ]),
            'to' => [array_filter(['email' => $toEmail, 'name' => $toName])],
            'subject' => $subject,
            'htmlContent' => $html,
            'textContent' => $text,
        ];
        if ($tags !== []) {
            $payload['tags'] = array_values($tags);
        }

        try {
            $response = $this->http
                ->withHeaders([
                    'api-key' => (string) config('services.brevo.key'),
                    'accept' => 'application/json',
                ])
                ->asJson()
                ->connectTimeout((int) config('services.brevo.connect_timeout', 5))
                ->timeout((int) config('services.brevo.timeout', 15))
                ->post((string) config('services.brevo.endpoint'), $payload);
        } catch (ConnectionException $exception) {
            // A timeout may happen after Brevo accepted the message: never resend blindly.
            $timedOut = str_contains(strtolower($exception->getMessage()), 'timed out')
                || str_contains(strtolower($exception->getMessage()), 'timeout');

            return new BrevoSendResult($timedOut ? BrevoSendResult::UNKNOWN : BrevoSendResult::RETRY, null, null, $timedOut ? 'timeout' : 'connection_failed');
        }

        return $this->interpret($response);
    }

    private function interpret(Response $response): BrevoSendResult
    {
        $status = $response->status();
        $code = $this->safeCode($response);

        if ($status === 201 || $status === 202 || ($status >= 200 && $status < 300)) {
            $messageId = $response->json('messageId');

            return new BrevoSendResult(BrevoSendResult::ACCEPTED, $status, is_string($messageId) ? mb_substr($messageId, 0, 190) : null);
        }
        if ($status === 429) {
            $reset = $response->header('x-sib-ratelimit-reset') ?: $response->header('Retry-After');
            $seconds = is_numeric($reset) ? max(1, (int) $reset) : 60;

            return new BrevoSendResult(BrevoSendResult::RATE_LIMITED, 429, null, 'rate_limited', $seconds);
        }
        if ($status >= 500) {
            return new BrevoSendResult(BrevoSendResult::RETRY, $status, null, $code ?? 'server_error');
        }

        return new BrevoSendResult(BrevoSendResult::FAILED, $status, null, $code ?? 'http_'.$status);
    }

    /** Only a short machine code from the body is kept, never the message text. */
    private function safeCode(Response $response): ?string
    {
        $code = $response->json('code');

        return is_string($code) && preg_match('/^[a-z0-9_]{1,60}$/i', $code) ? strtolower($code) : null;
    }
}
