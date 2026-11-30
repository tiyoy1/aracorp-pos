<?php

namespace Tests\Feature;

use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminIntegrityUiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Role::create(['name' => 'manager']);
        $manager = User::factory()->create();
        $manager->assignRole('manager');
        $this->actingAs($manager);
    }

    public function test_opening_stock_is_recorded_as_a_movement(): void
    {
        Livewire::test(CreateProduct::class)
            ->fillForm(['name' => 'Kopi', 'category' => 'Beverages', 'price' => 10000, 'cost_price' => 6000, 'stock' => 12])
            ->call('create')
            ->assertHasNoFormErrors();

        $product = Product::sole();
        $this->assertSame(12, $product->stock);
        $this->assertSame(1, StockMovement::where('product_id', $product->id)->where('type', 'in')->where('quantity', 12)->count());
    }

    public function test_product_edit_cannot_change_stock(): void
    {
        $product = Product::create(['name' => 'Kopi', 'category' => 'Beverages', 'price' => 10000, 'stock' => 5]);

        Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
            ->fillForm(['stock' => 999, 'name' => 'Kopi Susu'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(5, $product->refresh()->stock);
        $this->assertSame('Kopi Susu', $product->name);
    }

    public function test_adjust_stock_action_records_movement_and_blocks_overdraw(): void
    {
        $product = Product::create(['name' => 'Kopi', 'category' => 'Beverages', 'price' => 10000, 'stock' => 5]);

        Livewire::test(ListProducts::class)
            ->callTableAction('adjustStock', $product, ['type' => 'out', 'quantity' => 2, 'note' => 'Damaged']);
        $this->assertSame(3, $product->refresh()->stock);
        $this->assertDatabaseHas('stock_movements', ['product_id' => $product->id, 'type' => 'out', 'quantity' => 2, 'note' => 'Damaged']);

        Livewire::test(ListProducts::class)
            ->callTableAction('adjustStock', $product, ['type' => 'out', 'quantity' => 50, 'note' => 'Oops']);
        $this->assertSame(3, $product->refresh()->stock);
    }

    public function test_sales_and_stock_log_cannot_be_hand_edited(): void
    {
        $this->get('/admin/transactions/create')->assertNotFound();
        $this->get('/admin/transaction-items/create')->assertNotFound();

        $product = Product::create(['name' => 'Kopi', 'category' => 'Beverages', 'price' => 10000, 'stock' => 5]);
        $movement = StockMovement::create(['product_id' => $product->id, 'type' => 'in', 'quantity' => 1]);
        $this->get("/admin/stock-movements/{$movement->id}/edit")->assertNotFound();
    }
}
