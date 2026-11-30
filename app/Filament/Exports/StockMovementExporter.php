<?php

namespace App\Filament\Exports;

use App\Models\StockMovement;
use Filament\Actions\Exports\ExportColumn;
use Filament\Actions\Exports\Exporter;
use Filament\Actions\Exports\Models\Export;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Support\Number;

class StockMovementExporter extends Exporter
{
    protected static ?string $model = StockMovement::class;

    public static function getColumns(): array
    {
        return [
            ExportColumn::make('created_at')->formatStateUsing(fn ($state) => $state?->timezone(FilamentTimezone::get())->format('Y-m-d H:i')),
            ExportColumn::make('product.name'),
            ExportColumn::make('product.sku'),
            ExportColumn::make('type'),
            ExportColumn::make('quantity'),
            ExportColumn::make('note'),
            ExportColumn::make('user.name'),
        ];
    }

    public static function getCompletedNotificationBody(Export $export): string
    {
        return 'Stock movement export finished: '.Number::format($export->successful_rows).' '.str('row')->plural($export->successful_rows).' exported.';
    }
}
