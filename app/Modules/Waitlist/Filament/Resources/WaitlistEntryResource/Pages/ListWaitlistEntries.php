<?php

declare(strict_types=1);

namespace App\Modules\Waitlist\Filament\Resources\WaitlistEntryResource\Pages;

use App\Modules\Waitlist\Filament\Resources\WaitlistEntryResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListWaitlistEntries extends ListRecords
{
    protected static string $resource = WaitlistEntryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('export')
                ->label('Export CSV')
                ->icon('heroicon-o-arrow-down-tray')
                ->url(route('admin.waitlist.export'))
                ->openUrlInNewTab(),
        ];
    }
}
