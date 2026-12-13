<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| All routes in this file are prefixed with /api by the framework. Versioned
| routes are grouped under /api/v1 and loaded from each module's Routes/api.php
| file, so a module owns its own public surface.
|
*/

Route::get('/health', fn () => ['status' => 'ok', 'timestamp' => now()->toIso8601String()]);

Route::prefix('v1')->group(function () {
    // NB: `require`, not `require_once` - the test suite rebuilds the app (and
    // re-runs this file) before every test, and `_once` would register the
    // routes only on the first boot, 404ing every subsequent test.
    require app_path('Modules/Company/Routes/api.php');
    require app_path('Modules/Identity/Routes/api.php');
    require app_path('Modules/Waitlist/Routes/api.php');
});
