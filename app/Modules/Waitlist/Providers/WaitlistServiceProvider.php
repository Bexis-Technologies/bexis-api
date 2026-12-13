<?php

declare(strict_types=1);

namespace App\Modules\Waitlist\Providers;

use App\Modules\Waitlist\Repositories\EloquentWaitlistRepository;
use App\Modules\Waitlist\Repositories\WaitlistRepositoryInterface;
use Illuminate\Support\ServiceProvider;

/**
 * Wires the Waitlist module. Waitlist stays independent of Identity and
 * Company: it has no relationship to users or companies and its own provider
 * only binds its repository.
 */
final class WaitlistServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(WaitlistRepositoryInterface::class, EloquentWaitlistRepository::class);
    }
}
