<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Routes for the Filament admin panel and any other web-facing pages.
|
*/

Route::get('/health', fn () => ['status' => 'ok', 'timestamp' => now()->toIso8601String()]);


