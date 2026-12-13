<?php

declare(strict_types=1);

namespace App\Shared\Providers;

use App\Shared\Contracts\EntitlementsContract;
use App\Shared\Entitlements\NullEntitlements;
use Illuminate\Support\ServiceProvider;

/**
 * Shared is not a domain module. It holds cross-cutting primitives (the API
 * response envelope, base exceptions, HTTP middleware, Inertia middleware and
 * cross-module contracts) that every module may depend on, while never
 * depending on a module itself.
 */
final class SharedServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Permissive default until the Billing module ships a real
        // subscription/plan-backed implementation.
        $this->app->singleton(EntitlementsContract::class, NullEntitlements::class);
    }
}
