<?php

namespace App\Filament\Resources\Shifts\Tables;

use App\Filament\Resources\Shifts\ShiftResource;
use App\Models\Shift;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class ShiftsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('user.name')
                    ->label('Cashier')
                    ->searchable()
                    ->weight('semibold'),

                TextColumn::make('opened_at')
                    ->label('Opened')
                    ->dateTime('d M Y, H:i')
                    ->sortable(),

                TextColumn::make('closed_at')
                    ->label('Closed')
                    ->dateTime('d M Y, H:i')
                    ->placeholder('Open')
                    ->sortable(),

                TextColumn::make('opening_cash')
                    ->label('Opening cash')
                    ->money('IDR')
                    ->color('gray'),

                TextColumn::make('expected_cash')
                    ->label('Expected')
                    ->money('IDR')
                    ->placeholder('—'),

                TextColumn::make('counted_cash')
                    ->label('Counted')
                    ->money('IDR')
                    ->placeholder('—'),

                TextColumn::make('variance')
                    ->label('Variance')
                    ->state(fn (Shift $record): ?float => $record->closed_at === null || $record->counted_cash === null
                        ? null
                        : (float) $record->counted_cash - (float) $record->expected_cash)
                    ->money('IDR')
                    ->placeholder('—')
                    ->color(fn (?float $state): ?string => match (true) {
                        $state === null => null,
                        $state < 0 => 'danger',
                        $state > 0 => 'warning',
                        default => 'success',
                    }),
            ])
            ->defaultSort('opened_at', 'desc')
            ->filters([
                TernaryFilter::make('closed')
                    ->label('Status')
                    ->placeholder('All')
                    ->trueLabel('Closed')
                    ->falseLabel('Open')
                    ->queries(
                        true: fn ($query) => $query->whereNotNull('closed_at'),
                        false: fn ($query) => $query->whereNull('closed_at'),
                        blank: fn ($query) => $query,
                    ),
            ])
            ->recordActions([
                ViewAction::make(),
                Action::make('zReport')
                    ->label('Z-report')
                    ->icon('heroicon-o-printer')
                    ->color('gray')
                    ->url(fn (Shift $record): string => ShiftResource::getUrl('print', ['record' => $record]))
                    ->visible(fn (Shift $record): bool => $record->closed_at !== null),
            ]);
    }
}
