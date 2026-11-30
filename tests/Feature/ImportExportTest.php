<?php

namespace Tests\Feature;

use App\Filament\Exports\StockMovementExporter;
use App\Filament\Exports\TransactionExporter;
use App\Filament\Imports\ProductImporter;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Filament\Actions\Imports\Jobs\ImportCsv;
use Filament\Actions\Imports\Models\Import;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ImportExportTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    /** Runs the same queued job Filament dispatches, inline, with one chunk of CSV rows keyed by header. */
    private function import(array $rows): Import
    {
        $import = Import::create([
            'file_name' => 'products.csv',
            'file_path' => 'products.csv',
            'importer' => ProductImporter::class,
            'total_rows' => count($rows),
            'user_id' => $this->user->id,
        ]);

        $columns = ['name', 'sku', 'category', 'price', 'cost_price', 'opening_stock'];

        ImportCsv::dispatchSync($import, $rows, array_combine($columns, $columns), []);

        return $import->refresh();
    }

    private function row(array $overrides = []): array
    {
        return $overrides + ['name' => 'Teh', 'sku' => 'TEH-1', 'category' => 'Drinks', 'price' => '5000', 'cost_price' => '3000', 'opening_stock' => '12'];
    }

    public function test_import_creates_products_with_one_opening_stock_movement(): void
    {
        $import = $this->import([
            $this->row(),
            $this->row(['name' => 'Kopi', 'sku' => 'KOPI-1', 'opening_stock' => '']),
        ]);

        $this->assertSame(2, $import->successful_rows);
        $teh = Product::where('sku', 'TEH-1')->sole();
        $this->assertSame(12, $teh->stock);
        $this->assertSame('Drinks', $teh->category);
        $this->assertEquals(3000, $teh->cost_price);

        $movement = StockMovement::sole();
        $this->assertSame([$teh->id, 'in', 12, 'Import'], [$movement->product_id, $movement->type, $movement->quantity, $movement->note]);
        $this->assertSame(0, Product::where('sku', 'KOPI-1')->value('stock'));
    }

    public function test_reimporting_a_sku_updates_price_but_never_stock(): void
    {
        $this->import([$this->row()]);
        $this->import([$this->row(['price' => '7500', 'opening_stock' => '99', 'cost_price' => '', 'category' => ''])]);

        $product = Product::where('sku', 'TEH-1')->sole();
        $this->assertEquals(7500, $product->price);
        $this->assertSame(12, $product->stock);
        // Blank optional cells keep the existing values
        $this->assertEquals(3000, $product->cost_price);
        $this->assertSame('Drinks', $product->category);
        $this->assertSame(1, StockMovement::count());
        $this->assertSame(1, Product::count());
    }

    public function test_row_without_sku_creates_a_new_product_each_time(): void
    {
        $this->import([$this->row(['sku' => '', 'opening_stock' => '3'])]);
        $this->import([$this->row(['sku' => '', 'opening_stock' => '3'])]);

        $this->assertSame(2, Product::count());
        $this->assertSame(2, StockMovement::count());
    }

    public function test_invalid_rows_are_reported_not_imported(): void
    {
        $import = $this->import([
            $this->row(['price' => '-1', 'sku' => 'BAD-1']),
            $this->row(['name' => '', 'sku' => 'BAD-2']),
            $this->row(['sku' => 'BAD-3', 'opening_stock' => '-4']),
        ]);

        $this->assertSame(0, $import->successful_rows);
        $this->assertSame(3, $import->failedRows()->count());
        $this->assertSame(0, Product::count());
        $this->assertStringContainsString('3 rows failed', ProductImporter::getCompletedNotificationBody($import));
    }

    public function test_exporter_columns(): void
    {
        $names = fn (string $exporter) => array_map(fn ($c) => $c->getName(), $exporter::getColumns());

        $this->assertSame(
            ['invoice_number', 'created_at', 'cashier.name', 'payment_method', 'subtotal', 'discount_amount', 'tax_amount', 'total_price', 'amount_paid'],
            $names(TransactionExporter::class),
        );
        $this->assertSame(
            ['created_at', 'product.name', 'product.sku', 'type', 'quantity', 'note', 'user.name'],
            $names(StockMovementExporter::class),
        );
    }
}
