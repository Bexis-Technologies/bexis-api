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
        // Idempotent: an already-verified user needs no code. This also
        // gracefully absorbs a double-submit from the client.
        if ($user->hasVerifiedEmail()) {
            return $user;
        }

        $token = $this->tokens->findCurrentUsableForUser($user);

        // One generic failure for wrong / expired / missing - never say which.
        if ($token === null) {
            throw new InvalidVerificationCodeException;
        }

        if ($token->attempts >= self::MAX_ATTEMPTS) {
            throw new TooManyVerificationAttemptsException;
        }

        $hash = hash('sha256', $data->code);

        if (! hash_equals($token->token_hash, $hash)) {
            $this->tokens->incrementAttempts($token);

            throw new InvalidVerificationCodeException;
        }

        // Burn the code (and any other usable verification token) and flip the
        // user as a single unit: never consume without verifying, nor verify
        // without consuming.
        DB::transaction(function () use ($token, $user): void {
            $token->markConsumed();
            $this->tokens->invalidateUsableForUser($user);
            $user->markEmailAsVerified();
        });

        event(new Verified($user));

        return $user;
    }
}
