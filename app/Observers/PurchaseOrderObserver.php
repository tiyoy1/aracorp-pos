<?php

namespace App\Observers;

use App\Models\PurchaseOrder;
use App\Models\StockMovement;
use Illuminate\Support\Facades\DB;

class PurchaseOrderObserver
{
    public function updating(PurchaseOrder $purchaseOrder): void
    {
        // Re-opening would let the same PO be received (and stocked) twice
        if ($purchaseOrder->isDirty('status') && $purchaseOrder->getOriginal('status') === 'received') {
            throw new \RuntimeException('A received purchase order cannot be changed back to draft.');
        }
    }

    /**
     * Fires when status changes to 'received'.
     * Filament's Create/Edit pages flip the status only after the items are saved, so
     * this always sees the final items.
     */
    public function updated(PurchaseOrder $purchaseOrder): void
    {
        if ($purchaseOrder->wasChanged('status') && $purchaseOrder->status === 'received') {
            DB::transaction(fn () => $this->receiveStock($purchaseOrder));
        }
    }

    private function receiveStock(PurchaseOrder $purchaseOrder): void
    {
        // Fresh query: the loaded relation may predate the items just saved
        foreach ($purchaseOrder->items()->with('product')->get() as $item) {
            // Create stock movement — StockMovementObserver handles the actual stock increment
            StockMovement::create([
                'product_id' => $item->product_id,
                'type'       => 'in',
                'quantity'   => $item->quantity,
                'note'       => 'PO #' . $purchaseOrder->invoice_number,
            ]);

            // Update product's current cost price to the latest purchase cost
            $item->product->update([
                'cost_price' => $item->cost_price,
            ]);
        }
    }
}
