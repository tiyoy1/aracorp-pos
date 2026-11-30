<?php

namespace App\Filament\Resources\Shifts\Pages;

use App\Filament\Resources\Shifts\ShiftResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;

class ViewShift extends ViewRecord
{
    protected static string $resource = ShiftResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('print')
                ->label('Print Z-report')
                ->icon('heroicon-o-printer')
                ->color('gray')
                ->url(fn () => ShiftResource::getUrl('print', ['record' => $this->record])),
        ];
    }
}
