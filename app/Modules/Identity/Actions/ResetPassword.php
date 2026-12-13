<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Data\ResetPasswordData;
use App\Modules\Identity\Repositories\PasswordResetTokenRepositoryInterface;
use App\Modules\Identity\Repositories\UserRepositoryInterface;
use App\Shared\Exceptions\InvalidResetTokenException;
use Illuminate\Support\Facades\DB;

/**
 * Completes a password reset: validates the emailed token, sets the new
 * password, burns the token, and revokes every existing API token for the user.
 *
 * Mirrors VerifyEmailAction, with two differences that matter for an
 * unauthenticated flow: the user is found by email (not a bearer token), and a
 * successful reset revokes all Sanctum tokens — a reset is exactly the moment
 * you want any attacker who already holds a token kicked out.
 */
final class ResetPassword
{
    public function __construct(
        private readonly UserRepositoryInterface $users,
        private readonly PasswordResetTokenRepositoryInterface $tokens,
    ) {}

    public function execute(ResetPasswordData $data): void
    {
        $user = $this->users->findByEmail($data->email);

        // Unknown email → the same generic failure as a bad token. Never reveal which.
        if ($user === null) {
            throw new InvalidResetTokenException;
        }

        // Only the hash was stored, so hash the submitted token the same way and
        // look for a still-usable match belonging to THIS user.
        $hash = hash('sha256', $data->token);
        $token = $this->tokens->findUsableByHashForUser($user, $hash);

        if ($token === null) {
            throw new InvalidResetTokenException;
        }

        DB::transaction(function () use ($user, $token, $data): void {
            // Assigning plaintext is correct — the model's `password => 'hashed'`
            // cast hashes it on save. Never call Hash::make() by hand.
            $user->password = $data->password;
            $user->save();

            // Single-use: burn the token so the same link cannot reset twice.
            $token->markConsumed();

            // Revoke every Sanctum token. A password reset should end all
            // existing sessions, including any an attacker may already hold.
            $user->tokens()->delete();
        });
    }
}
