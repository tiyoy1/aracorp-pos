<?php

namespace App\Observers;

use App\Models\StockMovement;
use App\Models\TransactionItem;

class TransactionItemObserver
{
    /**
     * Handle the TransactionItem "created" event.
     */
    public function created(TransactionItem $transactionItem): void
    {
        StockMovement::create([
            'transaction_item_id' => $transactionItem->id,
            'product_id' => $transactionItem->product_id,
            'type' => 'out',
            'quantity' => $transactionItem->quantity,
            'note' => 'Transaction #0'.$transactionItem->transaction_id,
        ]);
        $this->updateTransactionTotal($transactionItem);
    }

    public function creating(TransactionItem $transactionItem): void
    {
        $product = $transactionItem->product;

        if ($product->stock < $transactionItem->quantity) {
            throw new \RuntimeException("Insufficient stock for product : {$product->name}");
        }

        $transactionItem->price = $product->price;
        $transactionItem->cost_price = $product->cost_price;
        $transactionItem->subtotal = $transactionItem->price * $transactionItem->quantity;
    }

    public function updating(TransactionItem $transactionItem): void
    {
        if ($transactionItem->isDirty('quantity')) {
            $transactionItem->subtotal = $transactionItem->price * $transactionItem->quantity;
        }
    }

    /**
     * Handle the TransactionItem "updated" event.
     */
    public function updated(TransactionItem $transactionItem): void
    {
        if ($transactionItem->wasChanged('quantity')) {
            // Only adjust the ORIGINAL sale movement (type 'out'), not any
            // return movements that may exist against this same item
            $transactionItem->stockMovements()
                ->where('type', 'out')
                ->latest()
                ->first()
                ?->update([
                    'quantity' => $transactionItem->quantity,
                ]);
        }
        $this->updateTransactionTotal($transactionItem);
    }

    /**
     * Handle the TransactionItem "deleted" event.
     */
    public function deleting(TransactionItem $transactionItem): void
    {
        // Must run before the row is gone: the FK cascade would otherwise remove the
        // movements silently. Delete per model so StockMovementObserver restores stock.
        $transactionItem->stockMovements()->get()->each->delete();
    }

    public function deleted(TransactionItem $transactionItem): void
    {
        $this->updateTransactionTotal($transactionItem);
    }

    /**
     * Handle the TransactionItem "restored" event.
     */
    public function restored(TransactionItem $transactionItem): void
    {
        //
    }

    /**
     * Handle the TransactionItem "force deleted" event.
     */
    public function forceDeleted(TransactionItem $transactionItem): void
    {
        //
    }

    private function updateTransactionTotal(TransactionItem $transactionItem): void
    {
        $transaction = $transactionItem->transaction;
        $transaction->update([
            'total_price' => $transaction->transactionItems()->sum('subtotal'),
        ]);
    }
}
