<?php

declare(strict_types=1);

namespace App\Modules\Waitlist\Actions;

use App\Modules\Waitlist\Models\WaitlistEntry;
use App\Modules\Waitlist\Repositories\WaitlistRepositoryInterface;
use Illuminate\Support\LazyCollection;

/**
 * Produces the admin CSV export as rows, one array per line.
 *
 * The action owns the data and the column order; the controller only turns the
 * rows into an HTTP download. Streaming keeps memory flat as the list grows.
 *
 * @phpstan-type CsvRow array<int, string|null>
 */
final class ExportWaitlistCsv
{
    public function __construct(
        private readonly WaitlistRepositoryInterface $waitlist,
    ) {}

    /**
     * @return LazyCollection<int, array<int, string|null>>
     */
    public function execute(): LazyCollection
    {
        return LazyCollection::make(function (): \Generator {
            yield ['Name', 'Email', 'Type', 'Company', 'Signed Up'];

            foreach ($this->waitlist->cursorForExport() as $entry) {
                yield $this->toRow($entry);
            }
        });
    }

    /**
     * @return array<int, string|null>
     */
    private function toRow(WaitlistEntry $entry): array
    {
        return [
            $entry->name,
            $entry->email,
            $entry->type->value,
            $entry->company,
            $entry->created_at?->format('M j, Y g:i A'),
        ];
    }
}
