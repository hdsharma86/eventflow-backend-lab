<?php

use App\Http\Controllers\Api\V1\SystemHealthController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {

    Route::get('/ping', function () {
        return response()->json([
            'application' => config('app.name'),
            'status' => 'online',
            'timestamp' => now()->toIso8601String(),
        ]);
    })->name('api.v1.ping');

    Route::get('/system/health', SystemHealthController::class)
        ->name('api.v1.system.health');

});
