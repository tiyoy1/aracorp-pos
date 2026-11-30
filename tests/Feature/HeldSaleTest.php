<?php

namespace Tests\Feature;

use App\Filament\Pages\Cashier;
use App\Models\HeldSale;
use App\Models\Product;
use App\Models\Shift;
use App\Models\StockMovement;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class HeldSaleTest extends TestCase
{
    use RefreshDatabase;

    private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Role::create(['name' => 'cashier']);
        $this->cashier = $this->makeCashier();
        Shift::open($this->cashier, 0);
        $this->actingAs($this->cashier);
    }

    private function makeCashier(): User
    {
        $user = User::factory()->create();
        $user->assignRole('cashier');

        return $user;
    }

    private function product(string $name, int $stock, int $price = 10000): Product
    {
        return Product::create(['name' => $name, 'price' => $price, 'stock' => $stock]);
    }

    private function holdFor(User $user, Product $product, int $quantity = 1): HeldSale
    {
        return HeldSale::create([
            'user_id' => $user->id,
            'label' => 'Other',
            'payment_method' => 'cash',
            'cart' => [[
                'product_id' => $product->id,
                'name' => $product->name,
                'price' => (float) $product->price,
                'quantity' => $quantity,
                'subtotal' => $quantity * $product->price,
            ]],
        ]);
    }

    public function test_hold_then_resume_round_trips_cart_and_payment_method(): void
    {
        $teh = $this->product('Teh', 10);
        $kopi = $this->product('Kopi', 5, 15000);

        $page = Livewire::test(Cashier::class)
            ->call('addToCart', $teh->id)
            ->call('addToCart', $teh->id)
            ->call('addToCart', $kopi->id)
            ->set('paymentMethod', 'qris')
            ->call('holdSale', 'Pak Budi')
            ->assertSet('cart', [])
            ->assertSet('amountPaid', '');

        $held = HeldSale::sole();
        $this->assertSame('Pak Budi', $held->label);
        $this->assertSame($this->cashier->id, $held->user_id);
        $this->assertSame('qris', $held->payment_method);

        $page->set('paymentMethod', 'cash')
            ->call('resumeHeldSale', $held->id)
            ->assertSet('paymentMethod', 'qris')
            ->assertSet("cart.{$teh->id}.quantity", 2)
            ->assertSet("cart.{$teh->id}.subtotal", 20000)
            ->assertSet("cart.{$kopi->id}.quantity", 1);

        $this->assertSame(0, HeldSale::count());
        // Holding never touches stock
        $this->assertSame(10, $teh->refresh()->stock);
        $this->assertSame(0, StockMovement::count());
    }

    public function test_default_label_when_none_given(): void
    {
        Livewire::test(Cashier::class)
            ->call('addToCart', $this->product('Teh', 3)->id)
            ->call('holdSale');

        $this->assertMatchesRegularExpression('/^Sale \d{2}:\d{2}$/', HeldSale::sole()->label);
    }

    public function test_resume_caps_quantity_and_drops_sold_out_lines(): void
    {
        $teh = $this->product('Teh', 10);
        $kopi = $this->product('Kopi', 5, 15000);
        $roti = $this->product('Roti', 5);
        $gone = $this->product('Gone', 5);

        $page = Livewire::test(Cashier::class);
        foreach ([$teh, $kopi, $roti, $gone] as $product) {
            $page->call('addToCart', $product->id);
            $page->call('setQty', $product->id, 4);
        }
        $page->call('holdSale');

        // Meanwhile: teh keeps enough, kopi drops to 2, roti sells out, 'gone' is deleted
        $kopi->update(['stock' => 2]);
        $roti->update(['stock' => 0]);
        $gone->delete();

        $page->call('resumeHeldSale', HeldSale::sole()->id)
            ->assertSet("cart.{$teh->id}.quantity", 4)
            ->assertSet("cart.{$kopi->id}.quantity", 2)
            ->assertSet("cart.{$kopi->id}.subtotal", 30000)
            ->assertSet("cart.{$roti->id}", null)
            ->assertSet("cart.{$gone->id}", null);

        $this->assertSame(0, HeldSale::count());
    }

    public function test_cannot_resume_over_a_non_empty_cart(): void
    {
        $teh = $this->product('Teh', 10);
        $held = $this->holdFor($this->cashier, $this->product('Kopi', 5));

        Livewire::test(Cashier::class)
            ->call('addToCart', $teh->id)
            ->call('resumeHeldSale', $held->id)
            ->assertSet("cart.{$teh->id}.quantity", 1)
            ->assertCount('cart', 1);

        $this->assertSame(1, HeldSale::count());
    }

    public function test_other_users_holds_are_invisible_and_untouchable(): void
    {
        $other = $this->makeCashier();
        $theirs = $this->holdFor($other, $this->product('Teh', 10));
        $mine = $this->holdFor($this->cashier, $this->product('Kopi', 5));

        $page = Livewire::test(Cashier::class);

        $this->assertSame([$mine->id], $page->instance()->getHeldSales()->pluck('id')->all());

        $page->call('resumeHeldSale', $theirs->id)->assertSet('cart', []);
        $page->call('deleteHeldSale', $theirs->id);
        $this->assertTrue(HeldSale::whereKey($theirs->id)->exists());

        $page->call('deleteHeldSale', $mine->id);
        $this->assertFalse(HeldSale::whereKey($mine->id)->exists());
    }

    public function test_held_sales_are_listed_newest_first(): void
    {
        $product = $this->product('Teh', 10);
        $first = $this->holdFor($this->cashier, $product);
        $second = $this->holdFor($this->cashier, $product);

        $ids = Livewire::test(Cashier::class)->instance()->getHeldSales()->pluck('id')->all();

        $this->assertSame([$second->id, $first->id], $ids);
    }

    public function test_holding_an_empty_cart_does_nothing(): void
    {
        Livewire::test(Cashier::class)->call('holdSale', 'Empty');

        $this->assertSame(0, HeldSale::count());
    }
}
