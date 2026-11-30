<?php

namespace App\Observers;

use App\Models\PurchaseOrderItem;

class PurchaseOrderItemObserver
{
    public function saving(PurchaseOrderItem $item): void
    {
        $this->guardReceived($item);
        $item->subtotal = $item->quantity * $item->cost_price;
    }

    public function deleting(PurchaseOrderItem $item): void
    {
        $this->guardReceived($item);
    }

    // Stock was already added for a received PO; editing its lines would desync stock
    private function guardReceived(PurchaseOrderItem $item): void
    {
        if ($item->purchaseOrder?->status === 'received') {
            throw new \RuntimeException('Items of a received purchase order cannot be changed.');
        }
    }

    public function created(PurchaseOrderItem $item): void
    {
        $this->updatePurchaseOrderTotal($item);
    }

    public function updated(PurchaseOrderItem $item): void
    {
        $this->updatePurchaseOrderTotal($item);
    }

    public function deleted(PurchaseOrderItem $item): void
    {
        $this->updatePurchaseOrderTotal($item);
    }

    private function updatePurchaseOrderTotal(PurchaseOrderItem $item): void
    {
        $po = $item->purchaseOrder;
        $po->update([
            'total_cost' => $po->items()->sum('subtotal'),
        ]);
    }
}
