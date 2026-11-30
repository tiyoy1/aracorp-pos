<?php

namespace App\Filament\Imports;

use App\Models\Product;
use App\Models\StockMovement;
use Filament\Actions\Imports\ImportColumn;
use Filament\Actions\Imports\Importer;
use Filament\Actions\Imports\Models\Import;
use Illuminate\Support\Number;

class ProductImporter extends Importer
{
    protected static ?string $model = Product::class;

    public static function getColumns(): array
    {
        return [
            ImportColumn::make('name')->requiredMapping()->rules(['required', 'max:255'])->example('Indomie Goreng'),
            ImportColumn::make('sku')->ignoreBlankState()->rules(['nullable', 'max:255'])->example('8992388101011'),
            ImportColumn::make('category')->ignoreBlankState()->rules(['nullable', 'max:255'])->example('Food'),
            ImportColumn::make('price')->requiredMapping()->numeric()->rules(['required', 'numeric', 'min:0'])->example('3500'),
            ImportColumn::make('cost_price')->ignoreBlankState()->numeric()->rules(['nullable', 'numeric', 'min:0'])->example('2800'),
            // Not a product column: becomes an `in` stock movement, and only for products created by this import
            ImportColumn::make('opening_stock')->integer()->rules(['nullable', 'integer', 'min:0'])->fillRecordUsing(fn () => null)->example('24'),
        ];
    }

    public function resolveRecord(): Product
    {
        $sku = trim((string) ($this->data['sku'] ?? ''));

        // stock has no DB default; it only ever changes through StockMovement
        return $sku !== ''
            ? Product::firstOrNew(['sku' => $sku], ['stock' => 0])
            : new Product(['stock' => 0]);
    }

    protected function afterCreate(): void
    {
        $quantity = (int) ($this->data['opening_stock'] ?? 0);

        if ($quantity > 0) {
            StockMovement::create([
                'product_id' => $this->record->id,
                'type' => 'in',
                'quantity' => $quantity,
                'note' => 'Import',
            ]);
        }
    }

    public static function getCompletedNotificationBody(Import $import): string
    {
        $body = 'Product import finished: '.Number::format($import->successful_rows).' '.str('row')->plural($import->successful_rows).' imported.';

        if ($failed = $import->getFailedRowsCount()) {
            $body .= ' '.Number::format($failed).' '.str('row')->plural($failed).' failed.';
        }

        return $body;
    }
}
