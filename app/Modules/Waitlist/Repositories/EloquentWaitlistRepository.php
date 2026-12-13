<?php

declare(strict_types=1);

namespace App\Modules\Waitlist\Repositories;

use App\Modules\Waitlist\Enums\WaitlistType;
use App\Modules\Waitlist\Models\WaitlistEntry;
use Illuminate\Support\LazyCollection;

/**
 * Eloquent-backed implementation of the waitlist contract.
 */
final class EloquentWaitlistRepository implements WaitlistRepositoryInterface
{
    public function findByEmail(string $email): ?WaitlistEntry
    {
        return WaitlistEntry::query()->where('email', $email)->first();
    }

    public function create(WaitlistType $type, string $name, string $email, ?string $company): WaitlistEntry
    {
        return WaitlistEntry::create([
            'type' => $type,        // the enum cast (Layer 1c) stores its .value
            'name' => $name,
            'email' => $email,
            'company' => $company,  // null for job-seekers - that's fine, column is nullable
        ]);
    }

    public function cursorForExport(): LazyCollection
    {
        return WaitlistEntry::query()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->cursor();
    }
}
