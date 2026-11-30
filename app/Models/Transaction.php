<?php

namespace App\Models;

use App\Support\Pricing;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Override;

class Transaction extends Model
{
    protected $fillable = ['invoice_number', 'subtotal', 'discount_amount', 'tax_amount', 'total_price', 'payment_method', 'amount_paid', 'cashier_id'];

    public function transactionItems(): HasMany
    {
        return $this->hasMany(TransactionItem::class);
    }

    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cashier_id');
    }

    public function returnTransactions(): HasMany
    {
        return $this->hasMany(ReturnTransaction::class);
    }

    /** Re-derives subtotal, tax and total from the lines and the stored discount. */
    public function recalculateTotals(): void
    {
        $p = Pricing::calculate((float) $this->transactionItems()->sum('subtotal'), (float) $this->discount_amount);

        $this->update([
            'subtotal' => $p['subtotal'],
            'discount_amount' => $p['discount'],
            'tax_amount' => $p['tax'],
            'total_price' => $p['total'],
        ]);
    }

    #[Override]
    public function __toString()
    {
        return $this->invoice_number;
    }
}
