<?php

namespace App\Filament\Resources\Transactions\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class TransactionForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('total_price')
                    ->numeric()
                    ->nullable()
                    ->prefix('Rp'),
                TextInput::make('invoice_number')
                    ->required()
                    ->unique(ignoreRecord: true),
            ]);
    }
}
