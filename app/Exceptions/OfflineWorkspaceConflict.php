<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

class OfflineWorkspaceConflict extends RuntimeException
{
    public function __construct(public readonly string $errorCode, public readonly ?array $draft = null)
    {
        parent::__construct(__('offline.errors.'.$errorCode));
    }

    public function render(): JsonResponse
    {
        return response()->json(array_filter([
            'code' => $this->errorCode,
            'message' => $this->getMessage(),
            'server_version' => $this->draft['client_version'] ?? null,
            'data' => $this->draft,
        ], fn ($value) => $value !== null), 409)->header('Cache-Control', 'private, no-store');
    }

    public function report(): void {}
}
