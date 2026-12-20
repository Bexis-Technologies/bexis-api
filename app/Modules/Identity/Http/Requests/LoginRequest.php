<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Requests;

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Repositories\UserRepositoryInterface;
use App\Modules\Identity\Support\PortalRedirectResolver;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\SessionGuard;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Validates and performs a session (web guard) login.
 *
 * This is Inertia-only. The API keeps using Sanctum bearer tokens; no API
 * login endpoint is introduced. Credentials and account eligibility are both
 * verified before calling login(), so rejected accounts never establish a
 * session or fire Laravel's Login event.
 */
final class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge([
                'email' => Str::lower(trim($this->input('email'))),
            ]);
        }
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'remember' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @throws ValidationException
     */
    public function authenticate(
        PortalRedirectResolver $redirects,
        UserRepositoryInterface $users,
    ): User {
        $this->ensureIsNotRateLimited();

        $credentials = [
            'email' => (string) $this->string('email'),
            'password' => (string) $this->string('password'),
        ];

        /** @var SessionGuard $guard */
        $guard = Auth::guard('web');
        $provider = $guard->getProvider();
        $user = $users->findByEmail($credentials['email']);

        if (! $user instanceof User || ! $provider->validateCredentials($user, $credentials)) {
            RateLimiter::hit($this->throttleKey());

            throw ValidationException::withMessages([
                'email' => __('auth.failed'),
            ]);
        }

        $rejectionReason = $redirects->rejectionReason($user);

        if ($rejectionReason !== null) {
            RateLimiter::hit($this->throttleKey());

            throw ValidationException::withMessages([
                'email' => $rejectionReason,
            ]);
        }

        $provider->rehashPasswordIfRequired($user, $credentials);

        RateLimiter::clear($this->throttleKey());
        $guard->login($user, $this->boolean('remember'));

        return $user;
    }

    /**
     * @throws ValidationException
     */
    private function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'email' => __('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    private function throttleKey(): string
    {
        return Str::transliterate(Str::lower((string) $this->string('email')).'|'.$this->ip());
    }
}
