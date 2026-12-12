<?php

use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Preserve English/Bangla localization.
        $middleware->web(append: [
            SetLocale::class,
        ]);

        // Register middleware for new admin routes.
        $middleware->alias([
            'admin' => EnsureAdmin::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->respond(function (Response $response) {
            if (request()->is('reports/offline-api/*')) {
                if ($response->getStatusCode() >= 500) {
                    $response = response()->json([
                        'code' => 'SERVER_ERROR',
                        'message' => __('offline.errors.SERVER_ERROR'),
                    ], $response->getStatusCode());
                }
                $response->headers->set('Cache-Control', 'private, no-store');
                $response->headers->set('Referrer-Policy', 'same-origin');
            }

            return $response;
        });
    })->create();
