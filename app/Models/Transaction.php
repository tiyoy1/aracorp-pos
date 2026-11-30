<?php

namespace App\Models;

use App\Support\Pricing;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Override;

class Transaction extends Model
{
    public const PAYMENT_METHODS = ['cash' => 'Cash', 'qris' => 'QRIS', 'card' => 'Card'];

    protected $fillable = ['invoice_number', 'subtotal', 'discount_amount', 'tax_amount', 'total_price', 'payment_method', 'amount_paid', 'cashier_id', 'shift_id'];

    public function transactionItems(): HasMany
    {
        return $this->hasMany(TransactionItem::class);
    }

    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cashier_id');
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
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

    /** The single receipt builder, used by the Cashier modal and the reprint action. */
    public function receiptData(): array
    {
        $total = (float) $this->total_price;
        $paid = $this->amount_paid === null ? $total : (float) $this->amount_paid;

        return [
            'invoice' => $this->invoice_number,
            'time' => $this->created_at->timezone(FilamentTimezone::get())->format('d M Y, H:i'),
            'cashier' => $this->cashier?->name,
            'items' => $this->transactionItems()->with('product:id,name')->get()
                ->map(fn ($line) => ['name' => $line->product->name, 'quantity' => $line->quantity, 'price' => (float) $line->price, 'subtotal' => (float) $line->subtotal])
                ->all(),
            'subtotal' => (float) $this->subtotal,
            'discount' => (float) $this->discount_amount,
            'tax' => (float) $this->tax_amount,
            'tax_label' => Pricing::taxLabel(),
            'total' => $total,
            'method' => $this->payment_method === null ? '—' : (self::PAYMENT_METHODS[$this->payment_method] ?? $this->payment_method),
            'paid' => $paid,
            'change' => $paid - $total,
        ];
    }

    #[Override]
    public function __toString()
    {
        return $this->invoice_number;
    }
}
