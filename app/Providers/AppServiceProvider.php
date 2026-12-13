<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

/**
 * Application-level provider.
 *
 * Module bindings live in each module's own provider; cross-cutting shared
 * bindings live in SharedServiceProvider. This class is reserved for genuinely
 * app-wide concerns (and is intentionally empty today).
 */
class AppServiceProvider extends ServiceProvider
{
    //
}
