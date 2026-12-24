<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

return Application::configure(
    basePath: dirname(__DIR__)
)
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {

        /*
        |--------------------------------------------------------------------------
        | Redis Lab Input Preservation
        |--------------------------------------------------------------------------
        */

        $middleware->trimStrings(except: [
            fn (Request $request): bool =>
                $request->is('api/v1/redis/operations'),

            fn (Request $request): bool =>
                $request->is('api/v1/redis/keys/*/ttl'),
        ]);

        $middleware->convertEmptyStringsToNull(except: [
            fn (Request $request): bool =>
                $request->is('api/v1/redis/operations'),

            fn (Request $request): bool =>
                $request->is('api/v1/redis/keys/*/ttl'),
        ]);

    })
    ->withExceptions(function (Exceptions $exceptions): void {

        /*
        |--------------------------------------------------------------------------
        | API JSON Responses
        |--------------------------------------------------------------------------
        */

        $exceptions->shouldRenderJsonWhen(
            function (Request $request, \Throwable $exception): bool {
                return $request->is('api/*')
                    || $request->expectsJson();
            }
        );

        /*
        |--------------------------------------------------------------------------
        | API Validation Exception
        |--------------------------------------------------------------------------
        */

        $exceptions->render(
            function (
                ValidationException $exception,
                Request $request
            ) {
                if (!$request->is('api/*')) {
                    return null;
                }

                return response()
                    ->json([
                        'success' => false,
                        'message' => 'Validation failed.',
                        'errors' => $exception->errors(),
                    ], 422)
                    ->header('Cache-Control', 'no-store');
            }
        );

    })
    ->create();
