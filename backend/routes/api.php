<?php

use App\Http\Controllers\Api\V1\SystemHealthController;
use App\Http\Controllers\Api\V1\RedisLabController;
use Illuminate\Support\Facades\Route;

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
});
