<?php

namespace App\Filament\Resources\Shifts\Pages;

use App\Filament\Resources\Shifts\ShiftResource;
use App\Support\Settings;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;

class PrintShift extends Page
{
    use InteractsWithRecord;

    protected static string $resource = ShiftResource::class;

    protected string $view = 'filament.resources.shifts.print';

    public array $store = [];

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        $this->store = Settings::many(['store_name', 'store_address', 'store_phone', 'store_tax_id', 'receipt_footer']);
    }
}
