<?php

namespace App\Exceptions\Evidence;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Base class for every Evidence Vault failure.
 *
 * Messages are written for logs only. They never contain key material,
 * plaintext or storage paths. Users see a generic translated message.
 */
abstract class EvidenceException extends RuntimeException
{
    protected int $status = 500;

    protected string $userMessageKey = 'evidence.errors.server';

    public function render(Request $request): Response|JsonResponse
    {
        $message = __($this->userMessageKey);

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json(['message' => $message], $this->status);
        }

        abort($this->status, $message);
    }
}
