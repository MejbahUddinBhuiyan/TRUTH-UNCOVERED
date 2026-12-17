<?php

namespace App\Support;

use App\Exceptions\Evidence\EvidenceException;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/** Logs operational categories, never exception messages, bindings or bodies. */
class SensitiveExceptionReporter
{
    public static function sensitiveRequest(?Request $request): bool
    {
        return $request !== null && $request->is(
            'reports', 'reports/*', 'evidence/*', 'api/v1/reports',
            'api/v1/reports/*', 'api/v1/evidence/*', 'api/v1/offline-drafts*',
            'admin/reports/*/case-stage', 'admin/reports/*/tracking',
            'login', 'register', 'logout'
        );
    }

    public static function report(Throwable $exception, ?Request $request = null): bool
    {
        $sensitive = $exception instanceof QueryException
            || $exception instanceof EvidenceException
            || self::sensitiveRequest($request);
        // Background report/evidence jobs also need the same policy.
        if (! $sensitive) {
            foreach ($exception->getTrace() as $frame) {
                if (preg_match('~[\\\\/]app[\\\\/]Services[\\\\/](?:Reports|Evidence|Offline)~', $frame['file'] ?? '')) {
                    $sensitive = true;
                    break;
                }
            }
        }
        if (! $sensitive) {
            return false;
        }

        $correlation = $request?->attributes->get('safe_error_correlation') ?? (string) Str::uuid();
        $request?->attributes->set('safe_error_correlation', $correlation);
        Log::error('Sensitive operation failed.', [
            'category' => $exception::class,
            'safe_code' => $exception instanceof QueryException ? 'DATABASE_OPERATION_FAILED' : 'SENSITIVE_OPERATION_FAILED',
            'correlation_id' => $correlation,
        ]);

        return true;
    }
}
