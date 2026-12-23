<?php

declare(strict_types=1);

namespace App\Modules\Identity\Repositories;

use App\Modules\Identity\Models\User;

/**
 * Persistence contract for user identity records.
 *
 * Users are independent identities; company memberships and candidate profiles
 * are persisted through their dedicated repositories.
 */
interface UserRepositoryInterface
{
    /**
     * Create a new user identity record.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): User;

    /**
     * Find a user by email address (case-insensitive), or null if none exists.
     */
    public function findByEmail(string $email): ?User;
}
