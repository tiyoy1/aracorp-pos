<?php

namespace App\Observers;

use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Support\Facades\Auth;

class StockMovementObserver
{
    public function creating(StockMovement $stockMovement): void
    {
        $stockMovement->user_id ??= Auth::id();
    }

    public function created(StockMovement $stockMovement): void
    {
        $this->adjust($stockMovement->product_id, $this->signed($stockMovement->type, $stockMovement->quantity));
    }

    public function updating(StockMovement $stockMovement): void
    {
        $old = $this->signed($stockMovement->getOriginal('type'), $stockMovement->getOriginal('quantity'));
        $new = $this->signed($stockMovement->type, $stockMovement->quantity);
        $oldProductId = $stockMovement->getOriginal('product_id');

        if ($oldProductId != $stockMovement->product_id) {
            $this->adjust($stockMovement->product_id, $new);
            $this->adjust($oldProductId, -$old, allowNegative: true);

            return;
        }

        $this->adjust($stockMovement->product_id, $new - $old);
    }

    public function deleted(StockMovement $stockMovement): void
    {
        // Reversal of a recorded movement: never blocked
        $this->adjust($stockMovement->product_id, -$this->signed($stockMovement->type, $stockMovement->quantity), allowNegative: true);
    }

    private function signed(?string $type, ?int $quantity): int
    {
        return $type === 'in' ? (int) $quantity : -(int) $quantity;
    }

    /**
     * The only place products.stock changes. The decrement is a single
     * conditional UPDATE, so two concurrent sales can't both pass the check.
     */
    private function adjust(int $productId, int $delta, bool $allowNegative = false): void
    {
        if ($delta === 0) {
            return;
        }

        $query = Product::whereKey($productId);

        if ($delta > 0) {
            $query->increment('stock', $delta);

            return;
        }

        if (! $allowNegative) {
            $query->where('stock', '>=', -$delta);
        }

        if ($query->decrement('stock', -$delta) === 0 && ! $allowNegative) {
            $name = Product::whereKey($productId)->value('name') ?? 'unknown';

            throw new \RuntimeException("Insufficient stock for product : {$name}");
        }
    }
}
