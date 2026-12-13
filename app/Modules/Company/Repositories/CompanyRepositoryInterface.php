<?php

declare(strict_types=1);

namespace App\Modules\Company\Repositories;

use App\Modules\Company\Models\Company;

/**
 * Persistence contract for the Company aggregate.
 *
 * The domain and Actions depend on this interface, never on Eloquent directly.
 * The Eloquent implementation lives in App\Infrastructure\Persistence and is
 * bound to this interface in a service provider.
 */
interface CompanyRepositoryInterface
{
    /**
     * Whether a company already owns this slug. Backs unique-slug generation.
     */
    public function existsBySlug(string $slug): bool;

    /**
     * Persist a new company. `status` is not accepted from the caller — a new
     * company is always born `pending`.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): Company;
}
