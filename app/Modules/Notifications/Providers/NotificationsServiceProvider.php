<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Providers;

use App\Modules\Company\Events\CompanyRegistered;
use App\Modules\Identity\Events\CandidateRegistered;
use App\Modules\Notifications\Contracts\NotificationSender;
use App\Modules\Notifications\Listeners\SendEmailVerificationCode;
use App\Modules\Notifications\MailNotificationSender;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/**
 * Wires the Notifications module.
 *
 * Registration-event -> SendEmailVerificationCode bindings are explicit because
 * Laravel's event auto-discovery only scans app/Listeners, and listeners now
 * live inside their module. Registering them in one place also makes the
 * cross-module dependency visible instead of magic.
 */
final class NotificationsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(NotificationSender::class, MailNotificationSender::class);
    }

    public function boot(): void
    {
        Event::listen(CompanyRegistered::class, SendEmailVerificationCode::class);
        Event::listen(CandidateRegistered::class, SendEmailVerificationCode::class);
    }
}
