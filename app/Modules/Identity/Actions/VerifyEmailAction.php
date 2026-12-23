<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Data\VerifyEmailData;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Repositories\EmailVerificationTokenRepositoryInterface;
use App\Shared\Exceptions\InvalidVerificationCodeException;
use App\Shared\Exceptions\TooManyVerificationAttemptsException;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\DB;

/**
 * Verifies a user's email from a submitted 6-digit code.
 *
 * Receives the authenticated user (from the controller) and a VerifyEmailData
 * DTO (from the Form Request) - never the HTTP request. Returns the freshly
 * verified user, or throws InvalidVerificationCodeException (-> 422).
 *
 * A 6-digit code has a small keyspace, so wrong guesses are counted on the
 * current token row and the endpoint refuses further tries past MAX_ATTEMPTS
 * (-> 429). Requesting a new code resets the counter because it creates a new
 * row.
 */
final class VerifyEmailAction
{
    /** Wrong guesses allowed against a single verification code. */
    public const int MAX_ATTEMPTS = 5;

    public function __construct(
        private readonly EmailVerificationTokenRepositoryInterface $tokens,
    ) {}

    public function execute(User $user, VerifyEmailData $data): User
    {
        /** @var array{status: string} $outcome */
        $outcome = DB::transaction(function () use ($user, $data): array {
            /** @var User $lockedUser */
            $lockedUser = User::query()
                ->whereKey($user->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            // Idempotent: an already-verified user needs no code. This also
            // gracefully absorbs a double-submit from the client.
            if ($lockedUser->hasVerifiedEmail()) {
                return ['status' => 'already_verified'];
            }

            $token = $this->tokens->findCurrentUsableForUser($lockedUser, lockForUpdate: true);

            // One generic failure for wrong / expired / missing - never say which.
            if ($token === null) {
                return ['status' => 'invalid'];
            }

            if ($token->attempts >= self::MAX_ATTEMPTS) {
                return ['status' => 'too_many_attempts'];
            }

            $hash = hash('sha256', $data->code);

            if (! hash_equals($token->token_hash, $hash)) {
                // Return cleanly so the attempt increment commits before throwing.
                $this->tokens->incrementAttempts($token);

                return ['status' => 'invalid'];
            }

            if (! $this->tokens->consumeUsable($lockedUser, $token)) {
                return ['status' => 'invalid'];
            }

            $this->tokens->invalidateUsableForUser($lockedUser);

            $marked = User::query()
                ->whereKey($lockedUser->getKey())
                ->whereNull('email_verified_at')
                ->update(['email_verified_at' => now()]);

            if ($marked !== 1) {
                return ['status' => 'already_verified'];
            }

            return ['status' => 'verified'];
        });

        if ($outcome['status'] === 'too_many_attempts') {
            throw new TooManyVerificationAttemptsException;
        }

        if ($outcome['status'] === 'invalid') {
            throw new InvalidVerificationCodeException;
        }

        $user->refresh();

        if ($outcome['status'] === 'verified') {
            event(new Verified($user));
        }

        return $user;
    }
}
