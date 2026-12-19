<?php

namespace App\Exceptions\CitizenVerification;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * A safe, translated verification error (Member-3).
 *
 * The message is a translation key from lang/{en,bn}/verification.php. It
 * never contains file paths, key material, image bytes or stack traces.
 */
class VerificationException extends RuntimeException
{
    /**
     * @param  array<string, string|int>  $replace
     */
    public function __construct(
        public readonly string $translationKey,
        public readonly int $status = 422,
        public readonly string $field = 'verification',
        public readonly array $replace = [],
    ) {
        parent::__construct($translationKey);
    }

    public static function invalidImage(string $key, array $replace = []): self
    {
        return new self('verification.errors.'.$key, 422, 'nid_image', $replace);
    }

    public static function conflict(string $key): self
    {
        return new self('verification.errors.'.$key, 409);
    }

    public static function unavailable(string $key): self
    {
        return new self('verification.errors.'.$key, 503);
    }

    public function userMessage(): string
    {
        return __($this->translationKey, $this->replace);
    }

    /**
     * Expected user or state errors are not written to the error log.
     * Storage and key failures (5xx) still are, without sensitive details.
     */
    public function report(): bool
    {
        return $this->status < 500;
    }

    public function render(Request $request): JsonResponse|RedirectResponse|Response
    {
        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json([
                'message' => $this->userMessage(),
                'errors' => [$this->field => [$this->userMessage()]],
            ], $this->status);
        }

        // GET requests (e.g. the protected image) get a real status code; forms go back with a message.
        if ($this->status >= 500 || $request->isMethod('GET')) {
            abort($this->status, $this->userMessage());
        }

        return back()->withErrors([$this->field => $this->userMessage()])->withInput($request->except('nid_image'));
    }
}
