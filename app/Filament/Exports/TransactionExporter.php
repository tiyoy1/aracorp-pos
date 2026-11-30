<?php

namespace App\Filament\Exports;

use App\Models\Transaction;
use Filament\Actions\Exports\ExportColumn;
use Filament\Actions\Exports\Exporter;
use Filament\Actions\Exports\Models\Export;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Support\Number;

class TransactionExporter extends Exporter
{
    protected static ?string $model = Transaction::class;

    public static function getColumns(): array
    {
        return [
            ExportColumn::make('invoice_number'),
            ExportColumn::make('created_at')->formatStateUsing(fn ($state) => $state?->timezone(FilamentTimezone::get())->format('Y-m-d H:i')),
            ExportColumn::make('cashier.name'),
            ExportColumn::make('payment_method'),
            ExportColumn::make('subtotal'),
            ExportColumn::make('discount_amount'),
            ExportColumn::make('tax_amount'),
            ExportColumn::make('total_price'),
            ExportColumn::make('amount_paid'),
        ];
    }

    public static function getCompletedNotificationBody(Export $export): string
    {
        return 'Sales export finished: '.Number::format($export->successful_rows).' '.str('row')->plural($export->successful_rows).' exported.';
    }
}
