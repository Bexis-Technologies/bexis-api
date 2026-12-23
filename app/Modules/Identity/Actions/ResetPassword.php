<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Data\ResetPasswordData;
use App\Modules\Identity\Repositories\PasswordResetTokenRepositoryInterface;
use App\Modules\Identity\Repositories\UserRepositoryInterface;
use App\Shared\Exceptions\InvalidResetTokenException;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Completes a password reset: validates the emailed token, sets the new
 * password, rotates the remember token, burns the reset token, revokes every
 * Sanctum API token, and deletes every persisted web session for the user.
 *
 * Mirrors VerifyEmailAction, with two differences that matter for an
 * unauthenticated flow: the user is found by email (not a bearer token), and a
 * successful reset terminates all existing sessions and API tokens — a reset is
 * exactly the moment you want any attacker who already holds credentials kicked out.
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
        // atomically claim a still-usable match inside the transaction.
        $hash = hash('sha256', $data->token);

        DB::transaction(function () use ($user, $hash, $data): void {
            if (! $this->tokens->consumeUsableByHashForUser($user, $hash)) {
                throw new InvalidResetTokenException;
            }

            // Assigning plaintext is correct — the model's `password => 'hashed'`
            // cast hashes it on save. Never call Hash::make() by hand.
            $user->password = $data->password;

            // Rotate remember_token so any existing remember-me cookie is immediately invalid.
            $user->setRememberToken(Str::random(60));
            $user->save();

            // Burn any other usable reset tokens for the user.
            $this->tokens->invalidateUsableForUser($user);

            // Revoke every Sanctum personal access token.
            $user->tokens()->delete();

            // Invalidate persisted database web sessions only when the database
            // session driver is active (other drivers are invalidated via
            // Laravel's AuthenticateSession middleware on password hash change).
            if (config('session.driver') === 'database') {
                $sessionConnection = config('session.connection');
                $sessionTable = (string) config('session.table', 'sessions');

                if (Schema::connection($sessionConnection)->hasTable($sessionTable)) {
                    DB::connection($sessionConnection)
                        ->table($sessionTable)
                        ->where('user_id', $user->getKey())
                        ->delete();
                }
            }
        });

        event(new PasswordReset($user));
    }
}
