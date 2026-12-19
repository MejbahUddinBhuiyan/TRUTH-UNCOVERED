<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class EnsureOfflineCitizen
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()) {
            return response()->json(['code' => 'AUTH_REQUIRED', 'message' => __('offline.errors.AUTH_REQUIRED')], 401)
                ->header('Cache-Control', 'private, no-store');
        }
        if ($request->user()->isAdmin()) {
            return response()->json(['code' => 'CITIZEN_REQUIRED', 'message' => __('offline.errors.CITIZEN_REQUIRED')], 403)
                ->header('Cache-Control', 'private, no-store');
        }

        $request->headers->set('Accept', 'application/json');
        try {
            $response = $next($request);
        } catch (Throwable $exception) {
            $handler = app(ExceptionHandler::class);
            $handler->report($exception);
            $response = $handler->render($request, $exception);
        }
        if ($response->getStatusCode() >= 500) {
            $response = response()->json(['code' => 'SERVER_ERROR', 'message' => __('offline.errors.SERVER_ERROR')], $response->getStatusCode());
        }
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('Referrer-Policy', 'same-origin');
        if ($correlation = $request->attributes->get('safe_error_correlation')) {
            $response->headers->set('X-Correlation-ID', $correlation);
        }

        return $response;
    }
}
