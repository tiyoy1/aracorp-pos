<?php

namespace App\Filament\Resources\StockMovements\Pages;

use App\Filament\Exports\StockMovementExporter;
use App\Filament\Resources\StockMovements\StockMovementResource;
use Filament\Actions\CreateAction;
use Filament\Actions\ExportAction;
use Filament\Actions\Exports\Enums\ExportFormat;
use Filament\Resources\Pages\ListRecords;

class ListStockMovements extends ListRecords
{
    protected static string $resource = StockMovementResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ExportAction::make()->exporter(StockMovementExporter::class)->formats([ExportFormat::Csv, ExportFormat::Xlsx]),
            CreateAction::make(),
        ];
    }
}
