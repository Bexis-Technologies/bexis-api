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

/*
| Versioned API. Every route in this group is served under /api/v1 and is
| defined in a per-domain file loaded below.
*/
Route::prefix('v1')->group(function () {
    // NB: `require`, not `require_once` — the test suite rebuilds the app (and
    // re-runs this file) before every test, and `_once` would register the
    // route only on the first boot, 404ing every subsequent test.
    require __DIR__.'/v1/auth.php';
});
