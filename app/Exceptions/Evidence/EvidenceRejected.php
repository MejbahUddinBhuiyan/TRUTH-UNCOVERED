<?php

namespace App\Exceptions\Evidence;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * A user-correctable upload problem (wrong type, too large, limit reached).
 *
 * The message is a translation key from lang/{en,bn}/evidence.php, so it is
 * safe to show in either language. Not written to the error log.
 */
class EvidenceRejected extends EvidenceException
{
    protected int $status = 422;

    /**
     * @param  array<string, string|int>  $replace
     */
    public function __construct(
        public readonly string $translationKey,
        public readonly array $replace = [],
    ) {
        parent::__construct($translationKey);
    }

    public function userMessage(): string
    {
        return __($this->translationKey, $this->replace);
    }

    /**
     * Expected user error: nothing to log.
     */
    public function report(): void {}

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json([
                'message' => $this->userMessage(),
                'errors' => ['file' => [$this->userMessage()]],
            ], 422);
        }

        return back()->withErrors(['file' => $this->userMessage()])->withInput();
    }
}
