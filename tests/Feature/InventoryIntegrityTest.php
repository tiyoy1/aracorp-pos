<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\ReturnItem;
use App\Models\ReturnTransaction;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\Transaction;
use App\Models\TransactionItem;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventoryIntegrityTest extends TestCase
{
    use RefreshDatabase;

    private function product(int $stock = 10, string $price = '12.50'): Product
    {
        return Product::create(['name' => 'Kopi', 'price' => $price, 'stock' => $stock]);
    }

    private function sell(Product $product, int $qty): TransactionItem
    {
        $transaction = Transaction::create(['invoice_number' => 'INV-'.uniqid()]);

        return TransactionItem::create([
            'transaction_id' => $transaction->id,
            'product_id' => $product->id,
            'quantity' => $qty,
        ]);
    }

    private function purchaseOrder(Product $product, int $qty): PurchaseOrder
    {
        $supplier = Supplier::create(['name' => 'Supplier A']);
        $po = PurchaseOrder::create(['supplier_id' => $supplier->id, 'invoice_number' => 'PO-1', 'status' => 'draft']);
        PurchaseOrderItem::create(['purchase_order_id' => $po->id, 'product_id' => $product->id, 'quantity' => $qty, 'cost_price' => 8]);

        return $po->refresh();
    }

    public function test_invoice_numbers_are_unique(): void
    {
        Transaction::create(['invoice_number' => 'INV-DUP']);

        $this->expectException(QueryException::class);
        Transaction::create(['invoice_number' => 'INV-DUP']);
    }

    public function test_price_keeps_cents(): void
    {
        $item = $this->sell($this->product(price: '12.50'), 2);

        $this->assertEquals(25.00, (float) $item->transaction->refresh()->total_price);
    }

    public function test_out_movement_cannot_exceed_stock(): void
    {
        $product = $this->product(stock: 1);

        $this->expectException(\RuntimeException::class);
        StockMovement::create(['product_id' => $product->id, 'type' => 'out', 'quantity' => 2]);
    }

    public function test_updating_movement_cannot_drive_stock_negative(): void
    {
        $product = $this->product(stock: 5);
        $movement = StockMovement::create(['product_id' => $product->id, 'type' => 'out', 'quantity' => 2]);

        try {
            $movement->update(['quantity' => 10]);
            $this->fail('Expected insufficient stock');
        } catch (\RuntimeException) {
        }

        $this->assertSame(3, $product->refresh()->stock);
    }

    public function test_quantity_change_updates_subtotal_stock_and_total(): void
    {
        $product = $this->product(stock: 10, price: '12.50');
        $item = $this->sell($product, 2);

        $item->update(['quantity' => 4]);

        $this->assertSame(6, $product->refresh()->stock);
        $this->assertEquals(50.00, (float) $item->refresh()->subtotal);
        $this->assertEquals(50.00, (float) $item->transaction->refresh()->total_price);
    }

    public function test_deleting_sale_line_restores_stock(): void
    {
        $product = $this->product(stock: 10);
        $item = $this->sell($product, 3);

        $item->delete();

        $this->assertSame(10, $product->refresh()->stock);
    }

    public function test_purchase_order_receives_once_and_cannot_reopen(): void
    {
        $product = $this->product(stock: 0);
        $po = $this->purchaseOrder($product, 5);

        $po->update(['status' => 'received']);
        $this->assertSame(5, $product->refresh()->stock);

        try {
            $po->update(['status' => 'draft']);
            $this->fail('Expected reopen to be blocked');
        } catch (\RuntimeException) {
        }

        $this->assertSame(5, $product->refresh()->stock);
    }

    public function test_received_purchase_order_items_are_locked(): void
    {
        $product = $this->product(stock: 0);
        $po = $this->purchaseOrder($product, 5);
        $po->update(['status' => 'received']);

        $this->expectException(\RuntimeException::class);
        $po->items()->first()->update(['quantity' => 50]);
    }

    public function test_return_restocks_at_original_price_and_blocks_over_return(): void
    {
        $product = $this->product(stock: 10, price: '12.50');
        $item = $this->sell($product, 3);
        $product->update(['price' => '99.00']); // later price change must not affect refund

        $return = ReturnTransaction::create(['transaction_id' => $item->transaction_id]);
        $returnItem = ReturnItem::create(['return_transaction_id' => $return->id, 'transaction_item_id' => $item->id, 'quantity' => 2]);

        $this->assertEquals(25.00, (float) $returnItem->refund_amount);
        $this->assertSame(9, $product->refresh()->stock);

        $this->expectException(\RuntimeException::class);
        ReturnItem::create(['return_transaction_id' => $return->id, 'transaction_item_id' => $item->id, 'quantity' => 2]);
    }
}
