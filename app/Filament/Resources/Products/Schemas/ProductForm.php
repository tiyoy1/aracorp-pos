<?php

namespace App\Filament\Resources\Products\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class ProductForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->required()
                    ->maxLength(255),

                TextInput::make('sku')
                    ->label('SKU / Barcode')
                    ->helperText('Scan or type the barcode. The cashier adds the product when this is scanned.')
                    ->maxLength(64)
                    ->unique(ignoreRecord: true),

                Select::make('category')
                    ->label('Category')
                    ->options([
                        'Electronics' => 'Electronics',
                        'Food' => 'Food',
                        'Beverages' => 'Beverages',
                        'Stationery' => 'Stationery',
                        'Clothing' => 'Clothing',
                        'Other' => 'Other',
                    ])
                    ->searchable()
                    ->required(),

                TextInput::make('cost_price')
                    ->label('Cost Price')
                    ->numeric()
                    ->prefix('Rp')
                    ->default(0)
                    ->helperText('Auto-updated when a Purchase Order is received. Can be set manually for new products.'),

                TextInput::make('price')
                    ->label('Selling Price')
                    ->required()
                    ->numeric()
                    ->prefix('Rp'),

                // Stock only changes through StockMovements (audit trail). On create this
                // becomes an "Opening stock" movement; afterwards use the "Adjust stock" action.
                TextInput::make('stock')
                    ->label(fn (string $operation) => $operation === 'create' ? 'Opening stock' : 'Stock')
                    ->numeric()
                    ->integer()
                    ->minValue(0)
                    ->default(0)
                    ->required(fn (string $operation) => $operation === 'create')
                    ->disabled(fn (string $operation) => $operation !== 'create')
                    ->helperText(fn (string $operation) => $operation === 'create' ? null : 'Use "Adjust stock" in the product list to change stock.'),
            ]);
    }
}
