<?php

declare(strict_types=1);

namespace App\Filament\Resources;

use App\Domain\Waitlist\Models\WaitlistEntry;
use App\Filament\Resources\WaitlistEntryResource\Pages;
use App\Shared\Enums\WaitlistType;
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
            ])
            ->actions([
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\DeleteBulkAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListWaitlistEntries::route('/'),
        ];
    }
}
