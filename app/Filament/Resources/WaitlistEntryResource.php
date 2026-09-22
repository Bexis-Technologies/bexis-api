<?php

declare(strict_types=1);

namespace App\Filament\Resources;

use App\Domain\Waitlist\Models\WaitlistEntry;
use App\Filament\Resources\WaitlistEntryResource\Pages;
use App\Filament\Resources\WaitlistEntryResource\Exports\WaitlistEntryExport;
use App\Shared\Enums\WaitlistType;
use Filament\Actions;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class WaitlistEntryResource extends Resource
{
    protected static ?string $model = WaitlistEntry::class;

    protected static ?string $navigationIcon = 'heroicon-o-user-group';

    protected static ?string $navigationLabel = 'Waitlist';

    protected static ?string $modelLabel = 'Waitlist Entry';

    protected static ?string $modelLabelPlural = 'Waitlist Entries';

    protected static ?int $navigationSort = 1;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make()
                    ->schema([
                        Forms\Components\Select::make('type')
                            ->options(WaitlistType::class)
                            ->required()
                            ->native(false),
                        Forms\Components\TextInput::make('name')
                            ->required()
                            ->maxLength(255),
                        Forms\Components\TextInput::make('email')
                            ->email()
                            ->required()
                            ->maxLength(255),
                        Forms\Components\TextInput::make('company')
                            ->maxLength(255)
                            ->nullable(),
                        Forms\Components\DateTimePicker::make('confirmation_sent_at')
                            ->label('Confirmation Sent')
                            ->nullable(),
                    ])->columns(2),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('email')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('type')
                    ->badge()
                    ->color(fn (WaitlistType $state): string => match ($state) {
                        WaitlistType::Employer => 'info',
                        WaitlistType::Candidate => 'success',
                    }),
                Tables\Columns\TextColumn::make('company')
                    ->searchable()
                    ->placeholder('—'),
                Tables\Columns\TextColumn::make('confirmation_sent_at')
                    ->label('Sent')
                    ->dateTime('M j, Y g:i A')
                    ->placeholder('Not sent')
                    ->sortable(),
                Tables\Columns\TextColumn::make('created_at')
                    ->dateTime('M j, Y g:i A')
                    ->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('type')
                    ->options(WaitlistType::class),
                Tables\Filters\Filter::make('created_at')
                    ->form([
                        Forms\Components\DatePicker::make('created_from')
                            ->label('From')
                            ->placeholder('Start date'),
                        Forms\Components\DatePicker::make('created_until')
                            ->label('Until')
                            ->placeholder('End date'),
                    ])
                    ->query(function ($query, array $data): void {
                        $query
                            ->when($data['created_from'], fn ($q, $date) => $q->where('created_at', '>=', $date))
                            ->when($data['created_until'], fn ($q, $date) => $q->where('created_at', '<=', $date . ' 23:59:59'));
                    })
                    ->columns(2),
                Tables\Filters\Filter::make('today')
                    ->label('Today')
                    ->query(fn ($query) => $query->whereDate('created_at', today()))
                    ->toggle(),
                Tables\Filters\Filter::make('this_week')
                    ->label('This Week')
                    ->query(fn ($query) => $query->whereBetween('created_at', [now()->startOfWeek(), now()->endOfWeek()]))
                    ->toggle(),
                Tables\Filters\Filter::make('this_month')
                    ->label('This Month')
                    ->query(fn ($query) => $query->whereMonth('created_at', now()->month)->whereYear('created_at', now()->year))
                    ->toggle(),
            ])
            ->actions([
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\DeleteBulkAction::make(),
            ])
            ->headerActions([
                Actions\ExportAction::make()
                    ->exporter(WaitlistEntryExport::class),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListWaitlistEntries::route('/'),
        ];
    }
}
