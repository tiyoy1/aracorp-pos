<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ReturnItem;
use App\Models\ReturnTransaction;
use App\Models\Transaction;
use App\Models\TransactionItem;
use App\Support\Pricing;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PricingTest extends TestCase
{
    use RefreshDatabase;

    private function mode(string $mode, float $rate = 11): void
    {
        Settings::set('tax_mode', $mode);
        Settings::set('tax_rate', $rate);
    }

    public function test_none_mode(): void
    {
        $this->assertSame(
            ['subtotal' => 100000.0, 'discount' => 0.0, 'tax' => 0.0, 'total' => 100000.0],
            Pricing::calculate(100000, 0),
        );
        $this->assertSame(
            ['subtotal' => 100000.0, 'discount' => 10000.0, 'tax' => 0.0, 'total' => 90000.0],
            Pricing::calculate(100000, 10000),
        );
    }

    public function test_inclusive_mode_extracts_tax_from_the_total(): void
    {
        $this->mode('inclusive');

        $this->assertSame(
            ['subtotal' => 111000.0, 'discount' => 0.0, 'tax' => 11000.0, 'total' => 111000.0],
            Pricing::calculate(111000, 0),
        );
        // 111,000 - 11,100 = 99,900 → tax 99,900 × 11/111 = 9,900
        $this->assertSame(
            ['subtotal' => 111000.0, 'discount' => 11100.0, 'tax' => 9900.0, 'total' => 99900.0],
            Pricing::calculate(111000, 11100),
        );
    }

    public function test_exclusive_mode_adds_tax_on_top(): void
    {
        $this->mode('exclusive');

        $this->assertSame(
            ['subtotal' => 100000.0, 'discount' => 0.0, 'tax' => 11000.0, 'total' => 111000.0],
            Pricing::calculate(100000, 0),
        );
        $this->assertSame(
            ['subtotal' => 100000.0, 'discount' => 10000.0, 'tax' => 9900.0, 'total' => 99900.0],
            Pricing::calculate(100000, 10000),
        );
    }

    public function test_discount_is_clamped(): void
    {
        $this->assertSame(0.0, Pricing::calculate(5000, -100)['discount']);

        $over = Pricing::calculate(5000, 9000);
        $this->assertSame(5000.0, $over['discount']);
        $this->assertSame(0.0, $over['total']);
    }

    public function test_tax_label(): void
    {
        $this->assertNull(Pricing::taxLabel());

        $this->mode('inclusive');
        $this->assertSame('PPN 11% (included)', Pricing::taxLabel());

        $this->mode('exclusive', 11.0);
        $this->assertSame('PPN 11%', Pricing::taxLabel());

        $this->mode('exclusive', 7.5);
        $this->assertSame('PPN 7.5%', Pricing::taxLabel());
    }

    public function test_refund_is_the_paid_share_of_the_line(): void
    {
        $this->mode('exclusive');
        $product = Product::create(['name' => 'Teh', 'price' => 10000, 'stock' => 20]);
        $transaction = Transaction::create(['invoice_number' => 'INV-1', 'discount_amount' => 10000]);
        TransactionItem::create(['transaction_id' => $transaction->id, 'product_id' => $product->id, 'quantity' => 10]);
        $transaction->refresh();

        // 100,000 − 10,000 discount + 9,900 tax
        $this->assertEquals(99900, $transaction->total_price);

        // Settings change later: the stored totals still drive the refund
        $this->mode('none');
        $this->assertSame(9990.0, Pricing::refundFor($transaction, 10000));

        $return = ReturnTransaction::create(['transaction_id' => $transaction->id, 'invoice_number' => 'RET-1']);
        $item = ReturnItem::create([
            'return_transaction_id' => $return->id,
            'transaction_item_id' => $transaction->transactionItems()->first()->id,
            'quantity' => 2,
        ]);
        $this->assertEquals(19980, $item->refresh()->refund_amount);
    }

    public function test_refund_without_a_stored_subtotal_is_the_line_amount(): void
    {
        $this->assertSame(500.0, Pricing::refundFor(new Transaction, 500));
    }

    public function test_recalculate_totals_runs_when_items_are_created(): void
    {
        $this->mode('exclusive');
        $a = Product::create(['name' => 'A', 'price' => 30000, 'stock' => 5]);
        $b = Product::create(['name' => 'B', 'price' => 20000, 'stock' => 5]);
        $transaction = Transaction::create(['invoice_number' => 'INV-2', 'discount_amount' => 5000]);

        TransactionItem::create(['transaction_id' => $transaction->id, 'product_id' => $a->id, 'quantity' => 1]);
        TransactionItem::create(['transaction_id' => $transaction->id, 'product_id' => $b->id, 'quantity' => 1]);

        $transaction->refresh();
        $this->assertEquals(50000, $transaction->subtotal);
        $this->assertEquals(5000, $transaction->discount_amount);
        $this->assertEquals(4950, $transaction->tax_amount);
        $this->assertEquals(49950, $transaction->total_price);
    }
}
