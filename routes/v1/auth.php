<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\RegisterCompanyController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| v1 Authentication & Registration
|--------------------------------------------------------------------------
|
| Loaded from routes/api.php inside the `v1` prefix group, so every path
| here is served under /api/v1. These routes are public (no auth:sanctum);
| abuse is bounded by rate limiting.
|
*/

Route::post('/register', RegisterCompanyController::class)
    ->middleware('throttle:5,1') // 5 requests per minute, keyed by IP for guests
    ->name('register');
