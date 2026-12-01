<?php

use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');

        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        $middleware->web(append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->respond(function (Response $response, Throwable $exception, Request $request) {
            // Preserve raw JSON responses on API/internal routes so consumers and tests never receive Inertia HTML.
            if ($request->is('internal/*', 'api/*') || ($request->expectsJson() && ! $request->header('X-Inertia'))) {
                return $response;
            }

            $status = $response->getStatusCode();
            $alwaysCustomStatuses = [403, 404, 409, 419, 429];
            $productionOnlyStatuses = [500, 503];

            $shouldRenderCustom = in_array($status, $alwaysCustomStatuses, true)
                || (in_array($status, $productionOnlyStatuses, true) && ! config('app.debug'));

            if (! $shouldRenderCustom) {
                return $response;
            }

            // Guarantee minimal shared props if exception occurred before HandleInertiaRequests ran
            try {
                if (! Inertia::getShared('name')) {
                    Inertia::share('name', config('app.name'));
                }
                if (! Inertia::getShared('auth')) {
                    Inertia::share('auth', ['user' => $request->user()]);
                }
            } catch (Throwable) {
                Inertia::share('auth', ['user' => null]);
            }

            $retryAfter = $status === 429
                ? max(1, (int) ($response->headers->get('Retry-After') ?: 60))
                : null;

            return Inertia::render('errors/error', [
                'status' => $status,
                'message' => $status >= 500 ? null : ($exception->getMessage() ?: null),
                'requestPath' => '/'.ltrim($request->path(), '/'),
                'timestamp' => now()->toIso8601String(),
                'retryAfter' => $retryAfter,
            ])->toResponse($request)->setStatusCode($status);
        });
    })->create();
