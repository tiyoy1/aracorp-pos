<?php

namespace App\Filament\Resources\Transactions\Schemas;

use App\Filament\Pages\Cashier;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;

class TransactionInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextEntry::make('invoice_number')
                    ->label('Invoice'),

                TextEntry::make('cashier.name')
                    ->label('Cashier')
                    ->placeholder('—'),

                TextEntry::make('subtotal')
                    ->label('Subtotal')
                    ->money('IDR')
                    ->visible(fn ($record) => $record->subtotal !== null),

                TextEntry::make('discount_amount')
                    ->label('Discount')
                    ->money('IDR')
                    ->visible(fn ($record) => $record->discount_amount > 0),

                TextEntry::make('tax_amount')
                    ->label('Tax')
                    ->money('IDR')
                    ->visible(fn ($record) => $record->tax_amount > 0),

                TextEntry::make('total_price')
                    ->label('Total')
                    ->money('IDR'),

                TextEntry::make('payment_method')
                    ->label('Payment')
                    ->formatStateUsing(fn (?string $state) => Cashier::PAYMENT_METHODS[$state] ?? $state)
                    ->badge()
                    ->placeholder('—'),

                TextEntry::make('amount_paid')
                    ->label('Paid')
                    ->money('IDR')
                    ->placeholder('—'),

                TextEntry::make('change')
                    ->label('Change')
                    ->state(fn ($record) => $record->amount_paid === null ? null : $record->amount_paid - $record->total_price)
                    ->money('IDR')
                    ->placeholder('—'),

                TextEntry::make('created_at')
                    ->label('Date')
                    ->dateTime('d M Y, H:i')
                    ->placeholder('-'),

                RepeatableEntry::make('transactionItems')
                    ->label('Items Sold')
                    ->schema([
                        TextEntry::make('product.name')
                            ->label('Product'),
                        TextEntry::make('quantity')
                            ->label('Qty Sold'),
                        TextEntry::make('price')
                            ->label('Unit Price')
                            ->money('IDR'),
                        TextEntry::make('subtotal')
                            ->label('Subtotal')
                            ->money('IDR'),
                    ])
                    ->columns(4)
                    ->columnSpanFull(),

                RepeatableEntry::make('returnTransactions')
                    ->label('Returns')
                    ->schema([
                        TextEntry::make('invoice_number')
                            ->label('Return #'),
                        TextEntry::make('total_refund')
                            ->label('Refunded')
                            ->money('IDR'),
                        TextEntry::make('created_at')
                            ->label('Date')
                            ->dateTime('d M Y, H:i'),
                        TextEntry::make('reason')
                            ->label('Reason')
                            ->placeholder('—'),
                    ])
                    ->columns(4)
                    ->columnSpanFull()
                    ->visible(fn ($record) => $record->returnTransactions->isNotEmpty()),
            ]);
    }
}
