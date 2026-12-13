<?php

declare(strict_types=1);

namespace App\Modules\Company\Routes;

use App\Modules\Company\Http\Controllers\RegisterCompanyController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Company module - v1 API routes
|--------------------------------------------------------------------------
|
| Loaded from routes/api.php inside the /api/v1 prefix group. Route names and
| throttle limits are part of the public contract; do not change them without
| coordinating with the frontend and documenting the change.
|
*/

Route::post('/register', RegisterCompanyController::class)
    ->middleware('throttle:5,1') // 5 requests per minute, keyed by IP for guests
    ->name('register');
