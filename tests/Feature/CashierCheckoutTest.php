<?php

namespace Tests\Feature;

use App\Filament\Pages\Cashier;
use App\Models\Product;
use App\Models\Shift;
use App\Models\Transaction;
use App\Models\User;
use App\Support\Settings;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CashierCheckoutTest extends TestCase
{
    use RefreshDatabase;

    private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Role::create(['name' => 'cashier']);
        $this->cashier = User::factory()->create();
        $this->cashier->assignRole('cashier');
        $this->actingAs($this->cashier);
        Shift::open($this->cashier, 0);
    }

    public function test_checkout_creates_transaction_and_decrements_stock(): void
    {
        $product = Product::create(['name' => 'Teh', 'price' => '7.50', 'stock' => 5]);

        Livewire::test(Cashier::class)
            ->call('addToCart', $product->id)
            ->call('addToCart', $product->id)
            ->set('amountPaid', '20')
            ->call('confirmOrder')
            ->assertSet('cart', [])
            ->assertSet('receipt.change', 5.0)
            ->assertDispatched('open-modal', id: 'receipt');

        $transaction = Transaction::sole();
        $this->assertEquals(15.00, (float) $transaction->total_price);
        $this->assertSame('cash', $transaction->payment_method);
        $this->assertEquals(20.00, (float) $transaction->amount_paid);
        $this->assertSame($this->cashier->id, $transaction->cashier_id);
        $this->assertMatchesRegularExpression('/^INV-\d{8}-\d{6}-[A-Z0-9]{4}$/', $transaction->invoice_number);
        $this->assertSame(3, $product->refresh()->stock);
        $this->assertDatabaseHas('stock_movements', ['product_id' => $product->id, 'user_id' => $this->cashier->id]);
    }

    public function test_category_filters_products_and_combines_with_search(): void
    {
        Product::create(['name' => 'Teh', 'category' => 'Drinks', 'price' => 5, 'stock' => 5]);
        Product::create(['name' => 'Tahu', 'category' => 'Food', 'price' => 5, 'stock' => 5]);
        Product::create(['name' => 'Kopi', 'category' => 'Drinks', 'price' => 5, 'stock' => 5]);

        $page = Livewire::test(Cashier::class)->call('setCategory', 'Drinks');
        $this->assertSame(['Kopi', 'Teh'], $page->instance()->getProducts()->pluck('name')->all());

        $page->set('search', 'Te');
        $this->assertSame(['Teh'], $page->instance()->getProducts()->pluck('name')->all());

        $page->set('search', 'Tahu'); // Food product, filtered out by the category
        $this->assertSame([], $page->instance()->getProducts()->pluck('name')->all());
    }

    public function test_invalid_category_resets_filter(): void
    {
        Product::create(['name' => 'Teh', 'category' => 'Drinks', 'price' => 5, 'stock' => 5]);

        Livewire::test(Cashier::class)
            ->call('setCategory', 'Drinks')
            ->assertSet('category', 'Drinks')
            ->call('setCategory', 'Nonexistent')
            ->assertSet('category', null)
            ->call('setCategory', 'Drinks')
            ->call('setCategory', '')
            ->assertSet('category', null)
            ->call('setCategory', 'Drinks')
            ->call('setCategory', null)
            ->assertSet('category', null);
    }

    public function test_category_resets_when_it_has_nothing_left_in_stock(): void
    {
        $drink = Product::create(['name' => 'Teh', 'category' => 'Drinks', 'price' => 5, 'stock' => 5]);
        Product::create(['name' => 'Tahu', 'category' => 'Food', 'price' => 5, 'stock' => 5]);

        $page = Livewire::test(Cashier::class)->call('setCategory', 'Drinks')->assertSet('category', 'Drinks');

        $drink->update(['stock' => 0]);

        $page->set('search', '')->assertSet('category', null);
    }

    public function test_categories_are_sorted_and_exclude_out_of_stock(): void
    {
        Product::create(['name' => 'A', 'category' => 'Snacks', 'price' => 5, 'stock' => 1]);
        Product::create(['name' => 'B', 'category' => 'Drinks', 'price' => 5, 'stock' => 1]);
        Product::create(['name' => 'C', 'category' => 'Drinks', 'price' => 5, 'stock' => 2]);
        Product::create(['name' => 'D', 'category' => 'Gone', 'price' => 5, 'stock' => 0]);
        Product::create(['name' => 'E', 'price' => 5, 'stock' => 3]);

        $this->assertSame(['Drinks', 'Snacks'], Livewire::test(Cashier::class)->instance()->getCategories());
    }

    public function test_checkout_rejects_cart_when_stock_ran_out_meanwhile(): void
    {
        $product = Product::create(['name' => 'Teh', 'price' => '7.50', 'stock' => 2]);

        $page = Livewire::test(Cashier::class)
            ->call('addToCart', $product->id)
            ->call('addToCart', $product->id);

        $product->update(['stock' => 1]); // another till sold one in the meantime

        $page->set('amountPaid', '20')->call('confirmOrder');

        $this->assertSame(0, Transaction::count());
        $this->assertSame(1, $product->refresh()->stock);
    }

    public function test_double_confirm_creates_one_sale(): void
    {
        $product = Product::create(['name' => 'Teh', 'price' => '7.50', 'stock' => 5]);

        Livewire::test(Cashier::class)
            ->call('addToCart', $product->id)
            ->set('amountPaid', '10')
            ->call('confirmOrder')
            ->set('amountPaid', '10')
            ->call('confirmOrder');

        $this->assertSame(1, Transaction::count());
        $this->assertSame(4, $product->refresh()->stock);
    }

    public function test_cash_below_total_is_rejected(): void
    {
        $product = Product::create(['name' => 'Teh', 'price' => '7.50', 'stock' => 5]);

        Livewire::test(Cashier::class)
            ->call('addToCart', $product->id)
            ->set('amountPaid', '5')
            ->call('confirmOrder')
            ->assertNotDispatched('open-modal');

        $this->assertSame(0, Transaction::count());
        $this->assertSame(5, $product->refresh()->stock);
    }

    public function test_non_cash_payment_records_exact_amount(): void
    {
        $product = Product::create(['name' => 'Teh', 'price' => '7.50', 'stock' => 5]);

        Livewire::test(Cashier::class)
            ->call('addToCart', $product->id)
            ->set('paymentMethod', 'qris')
            ->call('confirmOrder');

        $transaction = Transaction::sole();
        $this->assertSame('qris', $transaction->payment_method);
        $this->assertEquals(7.50, (float) $transaction->amount_paid);
    }

    // The browser clears the box itself (see the scan queue in cashier.blade.php)
    public function test_enter_adds_product_by_scanned_sku(): void
    {
        Product::create(['name' => 'Teh Botol', 'price' => '5', 'stock' => 5]);
        $scanned = Product::create(['name' => 'Kopi', 'sku' => '8991234567890', 'price' => '9', 'stock' => 5]);

        Livewire::test(Cashier::class)
            ->call('addFirstMatch', '8991234567890')
            ->assertReturned(true)
            ->assertSet("cart.{$scanned->id}.quantity", 1);
    }

    // Regression: the server used to rewrite `search` after each scan, wiping the next code a
    // fast scanner was already typing. Scans must not touch `search`, and must report misses.
    public function test_scanning_never_writes_the_search_box_and_reports_misses(): void
    {
        $scanned = Product::create(['name' => 'Kopi', 'sku' => '8991234567890', 'price' => '9', 'stock' => 5]);

        $page = Livewire::test(Cashier::class)->set('search', '89912');

        $this->assertTrue($page->instance()->addFirstMatch('8991234567890'));
        $this->assertTrue($page->instance()->addFirstMatch('8991234567890'));
        $this->assertFalse($page->instance()->addFirstMatch('no-such-code'));
        $this->assertSame('89912', $page->instance()->search);
        $this->assertSame(2, $page->instance()->cart[$scanned->id]['quantity']);
    }

    public function test_typed_quantity_is_capped_at_stock(): void
    {
        $product = Product::create(['name' => 'Teh', 'price' => '2', 'stock' => 3]);

        Livewire::test(Cashier::class)
            ->call('addToCart', $product->id)
            ->call('setQty', $product->id, 10)
            ->assertSet("cart.{$product->id}.quantity", 3)
            ->assertSet("cart.{$product->id}.subtotal", 6.0)
            ->call('setQty', $product->id, 0)
            ->assertSet('cart', []);
    }

    public function test_quick_amounts_round_up_to_common_notes(): void
    {
        $product = Product::create(['name' => 'Nasi', 'price' => '37500', 'stock' => 5]);

        $page = Livewire::test(Cashier::class)->call('addToCart', $product->id);

        $this->assertSame([37500.0, 40000.0, 50000.0, 100000.0], $page->instance()->getQuickAmounts());
    }

    public function test_percent_discount_is_stored_on_the_sale(): void
    {
        $product = Product::create(['name' => 'Teh', 'price' => '10000', 'stock' => 5]);

        Livewire::test(Cashier::class)
            ->call('addToCart', $product->id)
            ->set('discountType', 'percent')
            ->set('discountValue', '10')
            ->set('amountPaid', '10000')
            ->call('confirmOrder')
            ->assertSet('discountValue', '')
            ->assertSet('discountType', 'amount');

        $transaction = Transaction::sole();
        $this->assertEquals(10000, $transaction->subtotal);
        $this->assertEquals(1000, $transaction->discount_amount);
        $this->assertEquals(0, $transaction->tax_amount);
        $this->assertEquals(9000, $transaction->total_price);
        $this->assertGreaterThanOrEqual((float) $transaction->total_price, (float) $transaction->amount_paid);
    }

    public function test_amount_discount_is_stored_on_the_sale(): void
    {
        $product = Product::create(['name' => 'Teh', 'price' => '10000', 'stock' => 5]);

        Livewire::test(Cashier::class)
            ->call('addToCart', $product->id)
            ->set('discountValue', '500')
            ->set('amountPaid', '9500')
            ->call('confirmOrder');

        $transaction = Transaction::sole();
        $this->assertEquals(500, $transaction->discount_amount);
        $this->assertEquals(9500, $transaction->total_price);
    }

    public function test_cashier_is_blocked_over_the_discount_cap(): void
    {
        $product = Product::create(['name' => 'Teh', 'price' => '10000', 'stock' => 5]);

        $page = Livewire::test(Cashier::class)
            ->call('addToCart', $product->id)
            ->set('discountType', 'percent')
            ->set('discountValue', '11')
            ->set('amountPaid', '10000');

        $this->assertSame('Discount is over your 10% limit', $page->instance()->getDiscountError());
        $page->call('confirmOrder')->assertNotDispatched('open-modal');
        $this->assertSame(0, Transaction::count());

        $page->set('discountValue', '10')->call('confirmOrder')->assertDispatched('open-modal', id: 'receipt');
        $this->assertEquals(1000, Transaction::sole()->discount_amount);
    }

    public function test_manager_is_not_capped(): void
    {
        Role::create(['name' => 'manager']);
        $manager = User::factory()->create();
        $manager->assignRole('manager');
        $this->actingAs($manager);
        Shift::open($manager, 0);
        $product = Product::create(['name' => 'Teh', 'price' => '10000', 'stock' => 5]);

        $page = Livewire::test(Cashier::class)
            ->call('addToCart', $product->id)
            ->set('discountType', 'percent')
            ->set('discountValue', '50')
            ->set('amountPaid', '5000');

        $this->assertNull($page->instance()->maxDiscountPercent());
        $page->call('confirmOrder')->assertDispatched('open-modal', id: 'receipt');
        $this->assertEquals(5000, Transaction::sole()->total_price);
    }

    public function test_exclusive_tax_raises_the_cash_required(): void
    {
        Settings::set('tax_mode', 'exclusive');
        Settings::set('tax_rate', 11);
        $product = Product::create(['name' => 'Teh', 'price' => '10000', 'stock' => 5]);

        $page = Livewire::test(Cashier::class)
            ->call('addToCart', $product->id)
            ->set('amountPaid', '10000')
            ->call('confirmOrder')
            ->assertNotDispatched('open-modal');
        $this->assertSame(0, Transaction::count());

        $page->set('amountPaid', '11100')->call('confirmOrder')->assertDispatched('open-modal', id: 'receipt');

        $transaction = Transaction::sole();
        $this->assertEquals(10000, $transaction->subtotal);
        $this->assertEquals(1100, $transaction->tax_amount);
        $this->assertEquals(11100, $transaction->total_price);
    }

    public function test_receipt_carries_the_price_breakdown(): void
    {
        Settings::set('tax_mode', 'inclusive');
        $product = Product::create(['name' => 'Teh', 'price' => '11100', 'stock' => 5]);

        Livewire::test(Cashier::class)
            ->call('addToCart', $product->id)
            ->set('discountValue', '1110')
            ->set('amountPaid', '10000')
            ->call('confirmOrder')
            ->assertSet('receipt.subtotal', 11100.0)
            ->assertSet('receipt.discount', 1110.0)
            ->assertSet('receipt.tax', 990.0)
            ->assertSet('receipt.tax_label', 'PPN 11% (included)')
            ->assertSet('receipt.total', 9990.0);
    }

    public function test_users_without_a_role_cannot_access_the_panel(): void
    {
        $this->assertFalse(User::factory()->create()->canAccessPanel(Filament::getPanel('admin')));
        $this->assertTrue($this->cashier->canAccessPanel(Filament::getPanel('admin')));
    }
}
