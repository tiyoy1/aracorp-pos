<?php

namespace App\Filament\Resources\Products\Pages;

use App\Filament\Resources\Products\ProductResource;
use App\Models\StockMovement;
use Filament\Resources\Pages\CreateRecord;

class CreateProduct extends CreateRecord
{
    protected static string $resource = ProductResource::class;

    protected int $openingStock = 0;

    // Create at 0 and record the opening stock as a movement, so stock history reconciles
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $this->openingStock = (int) ($data['stock'] ?? 0);
        $data['stock'] = 0;

        return $data;
    }

    protected function afterCreate(): void
    {
        if ($this->openingStock > 0) {
            StockMovement::create([
                'product_id' => $this->record->id,
                'type' => 'in',
                'quantity' => $this->openingStock,
                'note' => 'Opening stock',
            ]);
        }
    }
}
