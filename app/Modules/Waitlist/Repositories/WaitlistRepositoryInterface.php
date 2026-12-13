<?php

declare(strict_types=1);

namespace App\Modules\Waitlist\Repositories;

use App\Modules\Waitlist\Enums\WaitlistType;
use App\Modules\Waitlist\Models\WaitlistEntry;
use Illuminate\Support\LazyCollection;

/**
 * Persistence contract for waitlist signups.
 *
 * Just the two operations the flow needs: look up by email (to make a repeat
 * submit idempotent) and create a new entry. No update/delete — a public
 * signup form neither edits nor removes rows.
 */
interface WaitlistRepositoryInterface
{
    public function findByEmail(string $email): ?WaitlistEntry;

    public function create(WaitlistType $type, string $name, string $email, ?string $company): WaitlistEntry;

    /**
     * Stream every entry, newest first, for the admin CSV export.
     *
     * @return LazyCollection<int, WaitlistEntry>
     */
    public function cursorForExport(): LazyCollection;
}
