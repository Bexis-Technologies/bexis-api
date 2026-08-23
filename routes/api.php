<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Routes are organised by domain in separate route files and
| loaded here. Add a new require_once per domain as it is introduced.
|
| All routes in this file are prefixed with /api by the framework.
|
*/

Route::get('/health', fn () => ['status' => 'ok', 'timestamp' => now()->toIso8601String()]);
