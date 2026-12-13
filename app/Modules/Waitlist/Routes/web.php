<?php

declare(strict_types=1);

namespace App\Modules\Waitlist\Routes;

use App\Modules\Waitlist\Http\Controllers\ExportWaitlistController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Waitlist module - web routes
|--------------------------------------------------------------------------
|
| Loaded from routes/web.php. The CSV export is an internal admin tool and
| must never be publicly reachable: `auth` establishes a session user and
| `can:access-admin-panel` restricts it to Bexis staff.
|
*/

Route::middleware(['auth', 'can:access-admin-panel'])
    ->get('/admin/waitlist/export', ExportWaitlistController::class)
    ->name('admin.waitlist.export');
