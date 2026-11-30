<?php

namespace App\Filament\Resources\Products\Tables;

use App\Models\Product;
use App\Models\StockMovement;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ProductsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Product Name')
                    ->searchable()
                    ->weight('semibold'),

                TextColumn::make('sku')
                    ->label('SKU')
                    ->searchable()
                    ->placeholder('—')
                    ->color('gray')
                    ->toggleable(),

                TextColumn::make('category')
                    ->label('Category')
                    ->badge()
                    ->color('primary')
                    ->searchable(),

                TextColumn::make('cost_price')
                    ->label('Cost')
                    ->money('IDR')
                    ->sortable()
                    ->color('gray'),

                TextColumn::make('price')
                    ->label('Price')
                    ->money('IDR')
                    ->sortable(),

                TextColumn::make('stock')
                    ->label('Stock')
                    ->numeric()
                    ->sortable()
                    ->badge()
                    ->color(fn (int $state): string => match (true) {
                        $state <= 3 => 'danger',
                        $state <= 10 => 'warning',
                        default => 'success',
                    }),

                TextColumn::make('created_at')
                    ->label('Created')
                    ->dateTime('d M Y')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('updated_at')
                    ->dateTime('d M Y')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('stock_status')
                    ->label('Stock')
                    ->options([
                        'out' => 'Out of stock',
                        'critical' => 'Critical',
                        'low' => 'Low',
                        'ok' => 'In stock',
                    ])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        'out' => $query->where('stock', 0),
                        'critical' => $query->whereBetween('stock', [1, 3]),
                        'low' => $query->whereBetween('stock', [4, 10]),
                        'ok' => $query->where('stock', '>', 10),
                        default => $query,
                    }),
            ])
            ->recordActions([
                Action::make('adjustStock')
                    ->label('Adjust stock')
                    ->icon('heroicon-o-arrows-up-down')
                    ->color('gray')
                    ->modalWidth('md')
                    ->schema([
                        ToggleButtons::make('type')
                            ->label('Direction')
                            ->options(['in' => 'Add', 'out' => 'Remove'])
                            ->colors(['in' => 'success', 'out' => 'danger'])
                            ->default('in')
                            ->inline()
                            ->required(),
                        TextInput::make('quantity')
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->required(),
                        TextInput::make('note')
                            ->label('Reason')
                            ->placeholder('e.g. stock count correction, damaged goods')
                            ->required()
                            ->maxLength(255),
                    ])
                    ->action(function (Product $record, array $data): void {
                        try {
                            StockMovement::create([
                                'product_id' => $record->id,
                                'type' => $data['type'],
                                'quantity' => (int) $data['quantity'],
                                'note' => $data['note'],
                            ]);
                        } catch (\RuntimeException $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();

                            return;
                        }

                        Notification::make()
                            ->title("Stock updated: {$record->refresh()->stock} in stock")
                            ->success()
                            ->send();
                    }),
                ViewAction::make(),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
