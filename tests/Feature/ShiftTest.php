<?php

namespace Tests\Feature;

use App\Filament\Pages\Cashier;
use App\Filament\Resources\Shifts\Pages\ListShifts;
use App\Filament\Resources\Shifts\ShiftResource;
use App\Filament\Resources\Transactions\Pages\ViewTransaction;
use App\Models\Product;
use App\Models\ReturnItem;
use App\Models\ReturnTransaction;
use App\Models\Shift;
use App\Models\Transaction;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ShiftTest extends TestCase
{
    use RefreshDatabase;

    private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Role::create(['name' => 'cashier']);
        Role::create(['name' => 'manager']);
        $this->cashier = $this->makeUser('cashier');
        $this->actingAs($this->cashier);
    }

    private function makeUser(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    private function sell(Product $product, string $method): Transaction
    {
        Livewire::test(Cashier::class)
            ->call('addToCart', $product->id)
            ->set('paymentMethod', $method)
            ->set('amountPaid', '1000000')
            ->call('confirmOrder');

        return Transaction::latest('id')->first();
    }

    public function test_selling_without_a_shift_is_rejected(): void
    {
        $product = Product::create(['name' => 'Teh', 'price' => 10000, 'stock' => 5]);

        Livewire::test(Cashier::class)
            ->call('addToCart', $product->id)
            ->set('amountPaid', '10000')
            ->call('confirmOrder')
            ->assertNotDispatched('open-modal');

        $this->assertSame(0, Transaction::count());
        $this->assertSame(5, $product->refresh()->stock);
    }

    public function test_open_shift_through_the_page_and_no_second_one(): void
    {
        $page = Livewire::test(Cashier::class)
            ->set('openingCash', '-5')
            ->call('openShift')
            ->assertHasErrors('openingCash')
            ->set('openingCash', '100000')
            ->call('openShift')
            ->assertHasNoErrors()
            ->assertSet('openingCash', '');

        $shift = Shift::sole();
        $this->assertSame($this->cashier->id, $shift->user_id);
        $this->assertEquals(100000, $shift->opening_cash);

        $page->set('openingCash', '5')->call('openShift');
        $this->assertSame(1, Shift::count());

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('You already have an open shift');
        Shift::open($this->cashier, 0);
    }

    public function test_sales_are_tied_to_the_open_shift(): void
    {
        $shift = Shift::open($this->cashier, 0);
        $sale = $this->sell(Product::create(['name' => 'Teh', 'price' => 10000, 'stock' => 5]), 'cash');

        $this->assertSame($shift->id, $sale->shift_id);
    }

    public function test_expected_cash_close_and_summary(): void
    {
        $shift = Shift::open($this->cashier, 100000);
        $product = Product::create(['name' => 'Teh', 'price' => 50000, 'stock' => 10]);

        $cashSale = $this->sell($product, 'cash');
        $qrisSale = $this->sell($product, 'qris');

        foreach ([$cashSale, $qrisSale] as $sale) {
            $return = ReturnTransaction::create(['transaction_id' => $sale->id, 'shift_id' => $shift->id]);
            ReturnItem::create([
                'return_transaction_id' => $return->id,
                'transaction_item_id' => $sale->transactionItems()->first()->id,
                'quantity' => 1,
            ]);
        }

        // 100,000 opening + 50,000 cash sale - 50,000 cash refund (the QRIS refund never touches the drawer)
        $this->assertSame(100000.0, $shift->expectedCash());

        $shift->close(99000, 'short');
        $shift->refresh();

        $this->assertEquals(100000, $shift->expected_cash);
        $this->assertEquals(99000, $shift->counted_cash);
        $this->assertNotNull($shift->closed_at);
        $this->assertNull(Shift::currentFor($this->cashier));

        $s = $shift->summary();
        $this->assertSame(
            ['opening_cash', 'sales_count', 'gross', 'discount', 'tax', 'net', 'by_method', 'refunds', 'expected_cash', 'counted_cash', 'variance', 'opened_at', 'closed_at', 'cashier'],
            array_keys($s),
        );
        $this->assertSame(100000.0, $s['opening_cash']);
        $this->assertSame(2, $s['sales_count']);
        $this->assertSame(100000.0, $s['gross']);
        $this->assertSame(0.0, $s['discount']);
        $this->assertSame(0.0, $s['tax']);
        $this->assertSame(100000.0, $s['net']);
        $this->assertSame(['cash' => 50000.0, 'qris' => 50000.0, 'card' => 0.0], $s['by_method']);
        $this->assertSame(100000.0, $s['refunds']);
        $this->assertSame(100000.0, $s['expected_cash']);
        $this->assertSame(99000.0, $s['counted_cash']);
        $this->assertSame(-1000.0, $s['variance']);
        $this->assertSame($this->cashier->name, $s['cashier']);

        $this->expectException(\RuntimeException::class);
        $shift->close(1);
    }

    public function test_open_shift_summary_has_no_variance(): void
    {
        $s = Shift::open($this->cashier, 5000)->summary();

        $this->assertSame(5000.0, $s['expected_cash']);
        $this->assertNull($s['counted_cash']);
        $this->assertNull($s['variance']);
        $this->assertNull($s['closed_at']);
    }

    public function test_cashier_sees_only_their_own_shifts(): void
    {
        $mine = Shift::open($this->cashier, 0);
        $theirs = Shift::open($this->makeUser('cashier'), 0);

        Livewire::test(ListShifts::class)
            ->assertCanSeeTableRecords([$mine])
            ->assertCanNotSeeTableRecords([$theirs]);
    }

    public function test_manager_sees_every_shift(): void
    {
        $mine = Shift::open($this->cashier, 0);
        $this->actingAs($this->makeUser('manager'));

        Livewire::test(ListShifts::class)->assertCanSeeTableRecords([$mine]);
    }

    public function test_print_page_is_scoped_to_the_owner_of_the_shift(): void
    {
        $mine = Shift::open($this->cashier, 0);
        $theirs = Shift::open($this->makeUser('cashier'), 0);

        $this->get(ShiftResource::getUrl('print', ['record' => $mine]))->assertOk();
        $this->assertContains($this->get(ShiftResource::getUrl('print', ['record' => $theirs]))->status(), [403, 404]);
        $this->assertContains($this->get(ShiftResource::getUrl('view', ['record' => $theirs]))->status(), [403, 404]);
    }

    public function test_receipt_data_matches_the_cashier_receipt(): void
    {
        Shift::open($this->cashier, 0);
        $product = Product::create(['name' => 'Teh', 'price' => '7.50', 'stock' => 5]);

        $page = Livewire::test(Cashier::class)
            ->call('addToCart', $product->id)
            ->call('addToCart', $product->id)
            ->set('amountPaid', '20')
            ->call('confirmOrder');

        $receipt = Transaction::sole()->receiptData();

        $this->assertSame($receipt, $page->get('receipt'));
        $this->assertSame(['invoice', 'time', 'cashier', 'items', 'subtotal', 'discount', 'tax', 'tax_label', 'total', 'method', 'paid', 'change'], array_keys($receipt));
        $this->assertSame('Cash', $receipt['method']);
        $this->assertSame(5.0, $receipt['change']);
        $this->assertSame([['name' => 'Teh', 'quantity' => 2, 'price' => 7.5, 'subtotal' => 15.0]], $receipt['items']);
    }

    public function test_receipt_data_for_legacy_sales_without_payment_info(): void
    {
        Shift::open($this->cashier, 0);
        $sale = $this->sell(Product::create(['name' => 'Teh', 'price' => 10000, 'stock' => 5]), 'cash');
        $sale->update(['payment_method' => null, 'amount_paid' => null]);

        $receipt = $sale->refresh()->receiptData();

        $this->assertSame('—', $receipt['method']);
        $this->assertSame(10000.0, $receipt['paid']);
        $this->assertSame(0.0, $receipt['change']);
    }

    public function test_close_shift_redirects_to_the_print_page(): void
    {
        $shift = Shift::open($this->cashier, 0);

        Livewire::test(Cashier::class)
            ->call('closeShift', 0.0, 'done')
            ->assertRedirect(ShiftResource::getUrl('print', ['record' => $shift]));

        $this->assertNotNull($shift->refresh()->closed_at);
        $this->assertSame('done', $shift->notes);
    }

    public function test_reprint_modal_shows_the_receipt_and_returns_are_tied_to_the_shift(): void
    {
        $shift = Shift::open($this->cashier, 0);
        $sale = $this->sell(Product::create(['name' => 'Teh', 'price' => 10000, 'stock' => 5]), 'cash');
        $this->actingAs($manager = $this->makeUser('manager'));
        $managerShift = Shift::open($manager, 0);

        Livewire::test(ViewTransaction::class, ['record' => $sale->getRouteKey()])
            ->mountAction('reprint')
            ->assertSee($sale->invoice_number);

        $page = Livewire::test(ViewTransaction::class, ['record' => $sale->getRouteKey()])->mountAction('processReturn');
        $row = array_key_first($page->get('mountedActions.0.data.items'));
        $page->setActionData(['items' => [$row => ['transaction_item_id' => $sale->transactionItems()->first()->id, 'quantity' => 1]]])
            ->callMountedAction()
            ->assertNotified('Return processed successfully');

        $this->assertSame($managerShift->id, ReturnTransaction::sole()->shift_id);
        $this->assertNotSame($shift->id, ReturnTransaction::sole()->shift_id);
    }
}
