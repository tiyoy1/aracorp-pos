<?php

namespace App\Filament\Resources\PurchaseOrders\Pages;

use App\Filament\Resources\PurchaseOrders\PurchaseOrderResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditPurchaseOrder extends EditRecord
{
    protected static string $resource = PurchaseOrderResource::class;

    protected bool $receiveAfterSave = false;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            DeleteAction::make(),
        ];
    }

    // See CreatePurchaseOrder: flip to "received" only after the items are saved
    protected function mutateFormDataBeforeSave(array $data): array
    {
        if ($this->record->status === 'draft' && ($data['status'] ?? null) === 'received') {
            $this->receiveAfterSave = true;
            $data['status'] = 'draft';
        }

        return $data;
    }

    protected function afterSave(): void
    {
        if ($this->receiveAfterSave) {
            $this->record->update(['status' => 'received']);
        }
    }
}
