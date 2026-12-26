<?php

use App\Http\Controllers\Api\V1\SystemHealthController;
use App\Http\Controllers\Api\V1\RedisLabController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\RabbitMQLabController;

Route::prefix('v1')->group(function () {

    /*
    |--------------------------------------------------------------------------
    | Application Ping
    |--------------------------------------------------------------------------
    */

    Route::get('/ping', function () {
        return response()->json([
            'application' => config('app.name'),
            'status' => 'online',
            'timestamp' => now()->toIso8601String(),
        ]);
    })->name('api.v1.ping');

    /*
    |--------------------------------------------------------------------------
    | System Health
    |--------------------------------------------------------------------------
    */

    Route::get(
        '/system/health',
        SystemHealthController::class
    )->name('api.v1.system.health');

    /*
    |--------------------------------------------------------------------------
    | Redis Lab
    |--------------------------------------------------------------------------
    */

    Route::prefix('redis')
        ->name('api.v1.redis.')
        ->controller(RedisLabController::class)
        ->group(function () {

            Route::get('/stats', 'stats')
                ->name('stats');

            Route::get('/keys', 'keys')
                ->name('keys.index');

            Route::get('/keys/{key}', 'show')
                ->where('key', '[a-zA-Z0-9:_-]{1,150}')
                ->name('keys.show');

            Route::post('/operations', 'execute')
                ->name('operations.execute');

            Route::patch('/keys/{key}/ttl', 'updateTtl')
                ->where('key', '[a-zA-Z0-9:_-]{1,150}')
                ->name('keys.ttl');

            Route::delete('/keys/{key}', 'destroy')
                ->where('key', '[a-zA-Z0-9:_-]{1,150}')
                ->name('keys.destroy');
        });

    /*
    |--------------------------------------------------------------------------
    | RabbitMQ Lab Routes
    |--------------------------------------------------------------------------
    */

    Route::prefix('rabbitmq')
        ->controller(RabbitMQLabController::class)
        ->group(function () {

            // Dashboard
            Route::get('/dashboard', 'dashboard');

            // Exchanges
            Route::get('/exchanges', 'exchanges');
            Route::get('/exchanges/types', 'exchangeTypes');
            Route::get('/exchanges/details', 'exchangeDetails');
            Route::post('/exchanges', 'storeExchange');

            // Queues
            Route::get('/queues', 'queues');
            Route::get('/queues/{name}', 'queueDetails');
            Route::post('/queues', 'storeQueue');

            // Bindings
            Route::post('/bindings', 'storeBinding');

            // Message operations
            Route::post(
                '/queues/{name}/inspect',
                'inspectMessages'
            );

            Route::post(
                '/reliability/acknowledgement',
                [RabbitMQLabController::class, 'runAcknowledgement']
            );

            Route::get(
                '/consumers',
                [RabbitMQLabController::class, 'consumers']
            );
            Route::post(
                '/reliability/dead-letter',
                [RabbitMQLabController::class, 'runDeadLetter']
            );
            Route::post(
                '/reliability/retry',
                [RabbitMQLabController::class, 'runRetry']
            );

            Route::post(
                '/reliability/idempotency',
                [RabbitMQLabController::class, 'runIdempotency']
            );

            Route::post(
                '/reliability/recovery',
                [RabbitMQLabController::class, 'runRecovery']
            );

            Route::post(
                '/reliability/priority',
                [RabbitMQLabController::class, 'runPriority']
            );

            Route::get(
                '/topology',
                [RabbitMQLabController::class, 'topology']
            );
            Route::post('/publish', 'publish');
        });
});
