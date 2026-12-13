<?php

use App\Modules\Company\Providers\CompanyServiceProvider;
use App\Modules\Identity\Providers\IdentityServiceProvider;
use App\Modules\Notifications\Providers\NotificationsServiceProvider;
use App\Modules\Waitlist\Providers\WaitlistServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\Filament\AdminPanelProvider;
use App\Shared\Providers\SharedServiceProvider;

return [
    AppServiceProvider::class,
    SharedServiceProvider::class,
    IdentityServiceProvider::class,
    CompanyServiceProvider::class,
    WaitlistServiceProvider::class,
    NotificationsServiceProvider::class,
    AdminPanelProvider::class,
];
