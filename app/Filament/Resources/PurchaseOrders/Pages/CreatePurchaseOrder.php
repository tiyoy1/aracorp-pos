<?php

namespace App\Filament\Resources\PurchaseOrders\Pages;

use App\Filament\Resources\PurchaseOrders\PurchaseOrderResource;
use Filament\Resources\Pages\CreateRecord;

class CreatePurchaseOrder extends CreateRecord
{
    protected static string $resource = PurchaseOrderResource::class;

    protected bool $receiveAfterCreate = false;

    // Items are saved after the PO row, so create as draft and flip to "received"
    // afterwards; PurchaseOrderObserver then stocks the final items.
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $this->receiveAfterCreate = ($data['status'] ?? null) === 'received';
        $data['status'] = 'draft';

        return $data;
    }

    protected function afterCreate(): void
    {
        if ($this->receiveAfterCreate) {
            $this->record->update(['status' => 'received']);
        }
    }
}
