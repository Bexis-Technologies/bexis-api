<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Waitlist\Repositories\WaitlistRepositoryInterface;
use App\Infrastructure\Persistence\EloquentWaitlistRepository;
use App\Domain\Company\Repositories\CompanyRepositoryInterface;
use App\Domain\Identity\Repositories\EmailVerificationTokenRepositoryInterface;
use App\Domain\Identity\Repositories\PasswordResetTokenRepositoryInterface;
use App\Domain\Identity\Repositories\UserRepositoryInterface;
use App\Infrastructure\Persistence\EloquentCompanyRepository;
use App\Infrastructure\Persistence\EloquentEmailVerificationTokenRepository;
use App\Infrastructure\Persistence\EloquentPasswordResetTokenRepository;
use App\Infrastructure\Persistence\EloquentUserRepository;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{       
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(CompanyRepositoryInterface::class, EloquentCompanyRepository::class);
        $this->app->bind(UserRepositoryInterface::class, EloquentUserRepository::class);
        $this->app->bind(EmailVerificationTokenRepositoryInterface::class, EloquentEmailVerificationTokenRepository::class);
        $this->app->bind(PasswordResetTokenRepositoryInterface::class, EloquentPasswordResetTokenRepository::class);
        $this->app->bind(WaitlistRepositoryInterface::class, EloquentWaitlistRepository::class); 
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Listeners in app/Listeners are auto-discovered by Laravel from their
        // handle() type-hint, so the CompanyRegistered → SendEmailVerificationCode
        // wire needs no explicit registration. (Adding one here would DOUBLE it —
        // the listener would run twice.)
    }
}
