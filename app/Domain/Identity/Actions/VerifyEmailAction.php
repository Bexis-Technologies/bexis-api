<?php

declare(strict_types=1);

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\DTOs\VerifyEmailData;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Repositories\EmailVerificationTokenRepositoryInterface;
use App\Shared\Exceptions\InvalidVerificationCodeException;
use Illuminate\Support\Facades\DB;

/**
 * Verifies a user's email from a submitted 6-digit code.
 *
 * Receives the authenticated user (from the controller) and a VerifyEmailData
 * DTO (from the Form Request) — never the HTTP request. Returns the freshly
 * verified user, or throws InvalidVerificationCodeException (→ 422).
 */
final class VerifyEmailAction
{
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

        // Only the hash was stored, so we hash the submitted code the same way
        // and look for a still-usable match belonging to THIS user.
        $hash = hash('sha256', $data->code);
        $token = $this->tokens->findUsableByHashForUser($user, $hash);

        // One generic failure for wrong / expired / missing — never say which.
        if ($token === null) {
            throw new InvalidVerificationCodeException;
        }

        // Burn the code and flip the user as a single unit: never consume the
        // token without verifying, nor verify without consuming.
        DB::transaction(function () use ($token, $user): void {
            $token->markConsumed();
            $user->markEmailAsVerified();
        });

        return $user;
    }
}
