<?php

namespace Tests\Feature;

use App\Filament\Pages\Cashier;
use App\Models\Product;
use App\Models\Transaction;
use App\Models\User;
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
    }

    public function test_checkout_creates_transaction_and_decrements_stock(): void
    {
        $product = Product::create(['name' => 'Teh', 'price' => '7.50', 'stock' => 5]);

        Livewire::test(Cashier::class)
            ->call('addToCart', $product->id)
            ->call('addToCart', $product->id)
            ->call('confirmOrder')
            ->assertSet('cart', []);

        $transaction = Transaction::sole();
        $this->assertEquals(15.00, (float) $transaction->total_price);
        $this->assertSame($this->cashier->id, $transaction->cashier_id);
        $this->assertMatchesRegularExpression('/^INV-\d{8}-\d{6}-[A-Z0-9]{4}$/', $transaction->invoice_number);
        $this->assertSame(3, $product->refresh()->stock);
        $this->assertDatabaseHas('stock_movements', ['product_id' => $product->id, 'user_id' => $this->cashier->id]);
    }

    public function test_checkout_rejects_cart_when_stock_ran_out_meanwhile(): void
    {
        $product = Product::create(['name' => 'Teh', 'price' => '7.50', 'stock' => 2]);

        $page = Livewire::test(Cashier::class)
            ->call('addToCart', $product->id)
            ->call('addToCart', $product->id);

        $product->update(['stock' => 1]); // another till sold one in the meantime

        $page->call('confirmOrder');

        $this->assertSame(0, Transaction::count());
        $this->assertSame(1, $product->refresh()->stock);
    }

    public function test_double_confirm_creates_one_sale(): void
    {
        $product = Product::create(['name' => 'Teh', 'price' => '7.50', 'stock' => 5]);

        Livewire::test(Cashier::class)
            ->call('addToCart', $product->id)
            ->call('confirmOrder')
            ->call('confirmOrder');

        $this->assertSame(1, Transaction::count());
        $this->assertSame(4, $product->refresh()->stock);
    }

    public function test_users_without_a_role_cannot_access_the_panel(): void
    {
        $this->assertFalse(User::factory()->create()->canAccessPanel(Filament::getPanel('admin')));
        $this->assertTrue($this->cashier->canAccessPanel(Filament::getPanel('admin')));
    }
}
