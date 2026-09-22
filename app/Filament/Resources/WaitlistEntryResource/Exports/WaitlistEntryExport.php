<?php

declare(strict_types=1);

namespace App\Filament\Resources\WaitlistEntryResource\Exports;

use App\Domain\Waitlist\Models\WaitlistEntry;
use Filament\Actions\Exports\ExportColumn;
use Filament\Actions\Exports\Exporter;
use Filament\Actions\Exports\Models\Export;

class WaitlistEntryExport extends Exporter
{
    protected static ?string $model = WaitlistEntry::class;

    public function getJobConnection(): ?string
    {
        return 'sync';
    }

    public static function getColumns(): array
    {
        return [
            ExportColumn::make('name'),
            ExportColumn::make('email'),
            ExportColumn::make('type')
                ->formatStateUsing(fn ($state): string => $state instanceof \BackedEnum ? $state->value : (string) $state),
            ExportColumn::make('company'),
            ExportColumn::make('created_at')
                ->label('Signed Up')
                ->formatStateUsing(fn ($state): string => $state?->format('M j, Y g:i A') ?? ''),
        ];
    }

    public static function getCompletedNotificationBody(Export $export): string
    {
        $body = 'Your waitlist export has completed and the number of rows is ' . number_format($export->successful_rows) . '.';

        if ($url = $export->getDiskUrl()) {
            $body .= ' <a href="' . $url . '" target="_blank" class="underline">Download</a>';
        }

        return $body;
    }
}
