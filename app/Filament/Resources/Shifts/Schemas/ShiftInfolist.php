<?php

namespace App\Filament\Resources\Shifts\Schemas;

use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ShiftInfolist
{
    public static function configure(Schema $schema): Schema
    {
        $s = fn (string $key) => fn ($record) => $record->summary()[$key];
        $method = fn (string $key) => fn ($record) => $record->summary()['by_method'][$key];

        return $schema
            ->components([
                Section::make('Shift')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('user.name')->label('Cashier'),
                        TextEntry::make('opening_cash')->label('Opening cash')->money('IDR'),
                        TextEntry::make('opened_at')->label('Opened')->dateTime('d M Y, H:i'),
                        TextEntry::make('closed_at')->label('Closed')->dateTime('d M Y, H:i')->placeholder('Still open'),
                        TextEntry::make('notes')->placeholder('—')->columnSpanFull(),
                    ]),

                Section::make('Sales')
                    ->columns(3)
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('sales_count')->label('Transactions')->state($s('sales_count')),
                        TextEntry::make('gross')->label('Gross')->state($s('gross'))->money('IDR'),
                        TextEntry::make('discount')->label('Discount')->state($s('discount'))->money('IDR'),
                        TextEntry::make('tax')->label('Tax')->state($s('tax'))->money('IDR'),
                        TextEntry::make('net')->label('Net')->state($s('net'))->money('IDR')->weight('bold'),
                        TextEntry::make('refunds')->label('Refunds')->state($s('refunds'))->money('IDR'),
                        TextEntry::make('cash')->label('Cash')->state($method('cash'))->money('IDR'),
                        TextEntry::make('qris')->label('QRIS')->state($method('qris'))->money('IDR'),
                        TextEntry::make('card')->label('Card')->state($method('card'))->money('IDR'),
                    ]),

                Section::make('Cash drawer')
                    ->columns(3)
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('expected')->label('Expected')->state($s('expected_cash'))->money('IDR'),
                        TextEntry::make('counted')->label('Counted')->state($s('counted_cash'))->money('IDR')->placeholder('—'),
                        TextEntry::make('variance')
                            ->label('Variance')
                            ->state($s('variance'))
                            ->money('IDR')
                            ->placeholder('—')
                            ->color(fn (?float $state): ?string => match (true) {
                                $state === null => null,
                                $state < 0 => 'danger',
                                $state > 0 => 'warning',
                                default => 'success',
                            }),
                    ]),
            ]);
    }
}
