<?php

namespace App\Support;

use App\Models\Transaction;

class Pricing
{
    /** @return array{subtotal: float, discount: float, tax: float, total: float} */
    public static function calculate(float $itemsTotal, float $discount): array
    {
        $mode = Settings::get('tax_mode');
        $rate = (float) Settings::get('tax_rate');
        $discount = max(0, min($discount, $itemsTotal));
        $net = $itemsTotal - $discount;

        [$tax, $total] = match ($mode) {
            'inclusive' => [$net * $rate / (100 + $rate), $net],
            'exclusive' => [$net * $rate / 100, $net + $net * $rate / 100],
            default => [0.0, $net],
        };

        return [
            'subtotal' => round($itemsTotal, 2),
            'discount' => round($discount, 2),
            'tax' => round($tax, 2),
            'total' => round($total, 2),
        ];
    }

    public static function taxLabel(): ?string
    {
        $mode = Settings::get('tax_mode');
        if (! in_array($mode, ['inclusive', 'exclusive'], true)) {
            return null;
        }

        $rate = rtrim(rtrim(number_format((float) Settings::get('tax_rate'), 2, '.', ''), '0'), '.');

        return "PPN {$rate}%".($mode === 'inclusive' ? ' (included)' : '');
    }

    /** A line's share of what the customer actually paid, from the sale's stored totals (not current settings). */
    public static function refundFor(Transaction $transaction, float $lineAmount): float
    {
        $subtotal = (float) $transaction->subtotal;

        return $subtotal > 0 ? round($lineAmount * (float) $transaction->total_price / $subtotal, 2) : $lineAmount;
    }
}
