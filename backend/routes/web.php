<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| EventFlow SPA Routes
|--------------------------------------------------------------------------
*/

Route::view('/', 'app')->name('home');

Route::view('/{path}', 'app')
    ->where('path', 'products|orders|redis|rabbitmq|kafka|performance|activity|architecture');
