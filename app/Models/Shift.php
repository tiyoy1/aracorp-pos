<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Shift extends Model
{
    protected $fillable = ['user_id', 'opened_at', 'opening_cash', 'closed_at', 'counted_cash', 'expected_cash', 'notes'];

    protected function casts(): array
    {
        return [
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
            'opening_cash' => 'decimal:2',
            'counted_cash' => 'decimal:2',
            'expected_cash' => 'decimal:2',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function returns(): HasMany
    {
        return $this->hasMany(ReturnTransaction::class);
    }

    public static function currentFor(User $user): ?Shift
    {
        return static::where('user_id', $user->id)->whereNull('closed_at')->latest('id')->first();
    }

    public static function open(User $user, float $openingCash): Shift
    {
        if (static::currentFor($user)) {
            throw new \RuntimeException('You already have an open shift');
        }

        return static::create(['user_id' => $user->id, 'opened_at' => now(), 'opening_cash' => $openingCash]);
    }

    public function expectedCash(): float
    {
        $cashSales = (float) $this->transactions()->where('payment_method', 'cash')->sum('total_price');
        $cashRefunds = (float) $this->returns()
            ->whereHas('transaction', fn ($q) => $q->where('payment_method', 'cash'))
            ->sum('total_refund');

        return round((float) $this->opening_cash + $cashSales - $cashRefunds, 2);
    }

    public function close(float $countedCash, ?string $notes = null): void
    {
        if ($this->closed_at) {
            throw new \RuntimeException('This shift is already closed');
        }

        $this->update([
            'counted_cash' => $countedCash,
            'expected_cash' => $this->expectedCash(),
            'notes' => $notes,
            'closed_at' => now(),
        ]);
    }

    public function summary(): array
    {
        $byMethod = $this->transactions()->selectRaw('payment_method, SUM(total_price) as total')->groupBy('payment_method')->pluck('total', 'payment_method');
        $totals = $this->transactions()->selectRaw('COUNT(*) as n, SUM(subtotal) as gross, SUM(discount_amount) as discount, SUM(tax_amount) as tax, SUM(total_price) as net')->first();
        $closed = $this->closed_at !== null;
        $expected = $closed ? (float) $this->expected_cash : $this->expectedCash();
        $counted = $this->counted_cash === null ? null : (float) $this->counted_cash;

        return [
            'opening_cash' => (float) $this->opening_cash,
            'sales_count' => (int) $totals->n,
            'gross' => (float) $totals->gross,
            'discount' => (float) $totals->discount,
            'tax' => (float) $totals->tax,
            'net' => (float) $totals->net,
            'by_method' => [
                'cash' => (float) ($byMethod['cash'] ?? 0),
                'qris' => (float) ($byMethod['qris'] ?? 0),
                'card' => (float) ($byMethod['card'] ?? 0),
            ],
            'refunds' => (float) $this->returns()->sum('total_refund'),
            'expected_cash' => $expected,
            'counted_cash' => $counted,
            'variance' => $closed && $counted !== null ? round($counted - $expected, 2) : null,
            'opened_at' => $this->opened_at,
            'closed_at' => $this->closed_at,
            'cashier' => $this->user?->name,
        ];
    }
}
