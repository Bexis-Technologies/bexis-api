<?php

declare(strict_types=1);

namespace App\Modules\Waitlist\Routes;

use App\Modules\Waitlist\Http\Controllers\JoinWaitlistController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Waitlist module - v1 API routes
|--------------------------------------------------------------------------
|
| Loaded from routes/api.php inside the /api/v1 prefix group. The public
| signup is part of the API contract; route name and throttle must be kept.
|
*/

Route::post('/waitlist', JoinWaitlistController::class)
    ->middleware('throttle:5,1')
    ->name('waitlist.join');
