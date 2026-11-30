<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Shifts\ShiftResource;
use App\Models\HeldSale;
use App\Models\Product;
use App\Models\Shift;
use App\Models\Transaction;
use App\Models\TransactionItem;
use App\Models\User;
use App\Support\Pricing;
use App\Support\Settings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Facades\FilamentTimezone;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Cashier extends Page
{
    public const PAYMENT_METHODS = Transaction::PAYMENT_METHODS;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedComputerDesktop;

    protected static string|\UnitEnum|null $navigationGroup = 'Operations';

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.pages.cashier';

    protected static ?string $navigationLabel = 'Cashier';

    protected static ?string $title = 'Cashier';

    public string $search = '';

    // Keyed by product_id
    public array $cart = [];

    public string $paymentMethod = 'cash';

    // String so an empty input doesn't fail Livewire's type cast
    public string $amountPaid = '';

    // 'amount' (Rp) or 'percent'; string value so an empty input doesn't fail Livewire's type cast
    public string $discountType = 'amount';

    public string $discountValue = '';

    // Last completed sale, shown in the receipt modal
    public ?array $receipt = null;

    // String so an empty input doesn't fail Livewire's type cast
    public string $openingCash = '';

    public static function canAccess(): bool
    {
        /** @var User|null $user */
        $user = Auth::user();

        return $user?->hasAnyRole(['owner', 'manager', 'cashier']) ?? false;
    }

    public function getShift(): ?Shift
    {
        return Shift::currentFor(Auth::user());
    }

    public function openShift(): void
    {
        $this->validate(['openingCash' => ['required', 'numeric', 'min:0']]);

        try {
            Shift::open(Auth::user(), (float) $this->openingCash);
        } catch (\RuntimeException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();

            return;
        }

        $this->openingCash = '';
        Notification::make()->title('Shift opened')->success()->send();
    }

    public function closeShift(float $counted, ?string $notes = null): void
    {
        if (! $shift = $this->getShift()) {
            return;
        }

        $shift->close($counted, $notes);

        $this->redirect(ShiftResource::getUrl('print', ['record' => $shift]));
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('closeShift')
                ->label('Close shift')
                ->icon('heroicon-o-lock-closed')
                ->color('warning')
                ->visible(fn () => $this->getShift() !== null)
                ->modalHeading('Close shift')
                ->modalDescription(fn () => 'Expected in drawer: Rp '.number_format($this->getShift()?->expectedCash() ?? 0, 0, ',', '.'))
                ->form([
                    TextInput::make('counted_cash')->label('Counted cash')->numeric()->minValue(0)->required()->prefix('Rp'),
                    Textarea::make('notes')->rows(2),
                ])
                ->action(fn (array $data) => $this->closeShift((float) $data['counted_cash'], $data['notes'] ?? null)),
        ];
    }

    // null = all categories
    public ?string $category = null;

    /** Distinct, sorted categories that have something in stock */
    public function getCategories(): array
    {
        return Product::query()
            ->where('stock', '>', 0)
            ->whereNotNull('category')
            ->where('category', '!=', '')
            ->distinct()
            ->orderBy('category')
            ->pluck('category')
            ->values()
            ->all();
    }

    // Runs before every request: drop a category whose products all sold out, so the grid never sits empty with no active chip
    public function hydrate(): void
    {
        if ($this->category !== null && ! in_array($this->category, $this->getCategories(), true)) {
            $this->category = null;
        }
    }

    public function setCategory(?string $category): void
    {
        $this->category = in_array($category, $this->getCategories(), true) ? $category : null;
    }

    public function getProducts(?string $search = null): Collection
    {
        $term = trim($search ?? $this->search);

        return Product::query()
            ->where('stock', '>', 0)
            ->when($this->category, fn ($q, $category) => $q->where('category', $category))
            ->when($term !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%{$term}%")
                ->orWhere('sku', $term)))
            ->orderBy('name')
            ->get();
    }

    /**
     * Enter in the search box. A barcode scanner types the code then presses Enter.
     * The browser owns the search box during scanning: this method must NOT write
     * $this->search, or the response would wipe the next code the scanner is already
     * typing (scans got lost). Returns false when nothing matched so the browser can
     * put the term back.
     */
    public function addFirstMatch(?string $typed = null): bool
    {
        $term = trim($typed ?? $this->search);
        if ($term === '') {
            return false;
        }

        $product = Product::where('sku', $term)->first();
        if (! $product) {
            $matches = $this->getProducts($term);
            $product = $matches->count() === 1 ? $matches->first() : null;
        }

        if (! $product) {
            Notification::make()->title("No single product matches \"{$term}\"")->warning()->send();

            return false;
        }

        $this->addToCart($product->id);

        return true;
    }

    public function addToCart(int $productId): void
    {
        $product = Product::findOrFail($productId);
        $currentQty = $this->cart[$productId]['quantity'] ?? 0;

        if ($currentQty >= $product->stock) {
            Notification::make()->title("Not enough stock for {$product->name}")->danger()->send();

            return;
        }

        $this->cart[$productId] ??= [
            'product_id' => $product->id,
            'name' => $product->name,
            'price' => (float) $product->price,
            'quantity' => 0,
            'subtotal' => 0,
        ];

        $this->setLine($productId, $currentQty + 1);
    }

    public function decreaseQty(int $productId): void
    {
        if (isset($this->cart[$productId])) {
            $this->setQty($productId, $this->cart[$productId]['quantity'] - 1);
        }
    }

    // Typed quantity; capped at available stock
    public function setQty(int $productId, mixed $quantity): void
    {
        if (! isset($this->cart[$productId])) {
            return;
        }

        $quantity = (int) $quantity;
        if ($quantity <= 0) {
            $this->removeFromCart($productId);

            return;
        }

        $stock = (int) Product::whereKey($productId)->value('stock');
        if ($quantity > $stock) {
            Notification::make()->title("Only {$stock} of {$this->cart[$productId]['name']} in stock")->warning()->send();
            $quantity = $stock;
        }

        $this->setLine($productId, $quantity);
    }

    private function setLine(int $productId, int $quantity): void
    {
        $this->cart[$productId]['quantity'] = $quantity;
        $this->cart[$productId]['subtotal'] = $quantity * $this->cart[$productId]['price'];
    }

    public function removeFromCart(int $productId): void
    {
        unset($this->cart[$productId]);
    }

    public function clearCart(): void
    {
        $this->cart = [];
        $this->amountPaid = '';
        $this->resetDiscount();
    }

    private function resetDiscount(): void
    {
        $this->discountType = 'amount';
        $this->discountValue = '';
    }

    public function getItemsTotal(): float
    {
        return (float) collect($this->cart)->sum('subtotal');
    }

    public function getDiscountAmount(): float
    {
        $items = $this->getItemsTotal();
        $value = (float) $this->discountValue;
        $discount = $this->discountType === 'percent' ? $items * $value / 100 : $value;

        return round(max(0, min($discount, $items)), 2);
    }

    /** subtotal / discount / tax / total for the current cart */
    public function getTotals(): array
    {
        return Pricing::calculate($this->getItemsTotal(), $this->getDiscountAmount());
    }

    public function getTotal(): float
    {
        return $this->getTotals()['total'];
    }

    /** Max discount % for cashier-only users; null = no limit */
    public function maxDiscountPercent(): ?float
    {
        /** @var User|null $user */
        $user = Auth::user();

        return $user?->hasRole('cashier') && ! $user->hasAnyRole(['manager', 'owner'])
            ? (float) Settings::get('cashier_discount_cap_percent')
            : null;
    }

    public function getDiscountError(): ?string
    {
        $cap = $this->maxDiscountPercent();
        $items = $this->getItemsTotal();

        if ($cap === null || $items <= 0 || $this->getDiscountAmount() / $items * 100 <= $cap + 0.0001) {
            return null;
        }

        return 'Discount is over your '.rtrim(rtrim(number_format($cap, 2, '.', ''), '0'), '.').'% limit';
    }

    public function getChange(): float
    {
        return $this->paymentMethod === 'cash'
            ? max(0, (float) $this->amountPaid - $this->getTotal())
            : 0;
    }

    /** Exact amount plus the next round notes above the total, e.g. 37,500 → 37,500 / 40,000 / 50,000 / 100,000 */
    public function getQuickAmounts(): array
    {
        $total = $this->getTotal();
        if ($total <= 0) {
            return [];
        }

        $amounts = [$total];
        foreach ([10_000, 50_000, 100_000] as $step) {
            $amounts[] = ceil($total / $step) * $step;
        }

        return array_values(array_unique($amounts));
    }

    public function setAmountPaid(float $amount): void
    {
        $this->amountPaid = (string) $amount;
    }

    /** Park the current cart so the cashier can serve someone else; the cart is cleared */
    public function holdSale(string $label = ''): void
    {
        if (empty($this->cart)) {
            Notification::make()->title('Cart is empty')->warning()->send();

            return;
        }

        $label = trim($label) !== '' ? trim($label) : 'Sale '.now(FilamentTimezone::get())->format('H:i');

        HeldSale::create([
            'user_id' => Auth::id(),
            'label' => $label,
            'cart' => array_values($this->cart),
            'payment_method' => $this->paymentMethod,
        ]);

        $this->clearCart();
        Notification::make()->title("Sale held: {$label}")->success()->send();
    }

    /** The current user's parked sales, newest first */
    public function getHeldSales(): Collection
    {
        return HeldSale::where('user_id', Auth::id())->latest('id')->get();
    }

    public function resumeHeldSale(int $id): void
    {
        $held = HeldSale::where('user_id', Auth::id())->find($id);
        if (! $held) {
            return;
        }

        if (! empty($this->cart)) {
            Notification::make()->title('Finish or hold the current sale first')->warning()->send();

            return;
        }

        $products = Product::whereIn('id', collect($held->cart)->pluck('product_id'))->get()->keyBy('id');
        $adjusted = [];

        foreach ($held->cart as $line) {
            $stock = (int) ($products->get($line['product_id'])?->stock ?? 0);
            $quantity = min((int) $line['quantity'], $stock);

            if ($quantity < $line['quantity']) {
                $adjusted[] = $line['name'].($quantity > 0 ? " (now {$quantity})" : ' (sold out)');
            }
            if ($quantity <= 0) {
                continue;
            }

            // Keeps the price the line was rung up at; checkout re-prices from the product anyway
            $this->cart[$line['product_id']] = $line;
            $this->setLine($line['product_id'], $quantity);
        }

        $this->paymentMethod = array_key_exists($held->payment_method, self::PAYMENT_METHODS) ? $held->payment_method : 'cash';
        $held->delete();

        if ($adjusted) {
            Notification::make()->title('Stock changed while held')->body(implode(', ', $adjusted))->warning()->send();
        }
    }

    public function deleteHeldSale(int $id): void
    {
        HeldSale::where('user_id', Auth::id())->whereKey($id)->delete();
    }

    public function confirmOrder(): void
    {
        if (empty($this->cart)) {
            Notification::make()->title('Cart is empty')->warning()->send();

            return;
        }

        if (! $shift = $this->getShift()) {
            Notification::make()->title('Open a shift before selling')->danger()->send();

            return;
        }

        if (! array_key_exists($this->paymentMethod, self::PAYMENT_METHODS)) {
            $this->paymentMethod = 'cash';
        }

        if ($error = $this->getDiscountError()) {
            Notification::make()->title($error)->danger()->send();

            return;
        }

        $total = $this->getTotal();
        $paid = $this->paymentMethod === 'cash' ? (float) $this->amountPaid : $total;

        if ($paid < $total) {
            Notification::make()->title('Amount received is less than the total')->danger()->send();

            return;
        }

        try {
            $discount = $this->getDiscountAmount();

            $transaction = DB::transaction(function () use ($paid, $discount, $shift) {
                // Lock every product row involved, sorted by id to keep lock order
                // consistent across concurrent carts (prevents deadlocks)
                $productIds = collect($this->cart)->pluck('product_id')->sort()->values();

                $lockedProducts = Product::whereIn('id', $productIds)
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                // Re-verify stock against the freshly locked values, not the cart's
                foreach ($this->cart as $item) {
                    $product = $lockedProducts->get($item['product_id']);

                    if (! $product || $product->stock < $item['quantity']) {
                        throw new \RuntimeException('Not enough stock for '.($product->name ?? 'a product'));
                    }
                }

                $transaction = Transaction::create([
                    'invoice_number' => 'INV-'.now()->format('Ymd-His').'-'.Str::upper(Str::random(4)),
                    'discount_amount' => $discount,
                    'payment_method' => $this->paymentMethod,
                    'amount_paid' => $paid,
                    'cashier_id' => Auth::id(),
                    'shift_id' => $shift->id,
                ]);

                foreach ($this->cart as $item) {
                    TransactionItem::create([
                        'transaction_id' => $transaction->id,
                        'product_id' => $item['product_id'],
                        'quantity' => $item['quantity'],
                    ]);
                }

                $transaction->refresh();

                // Lines are priced from the product at save time; if a price changed while
                // the cart was open, the real total can exceed what the customer paid
                if ($this->paymentMethod === 'cash' && $paid < (float) $transaction->total_price) {
                    throw new \RuntimeException('Prices changed. New total: Rp '.number_format($transaction->total_price, 0, ',', '.'));
                }
                if ($this->paymentMethod !== 'cash') {
                    $transaction->update(['amount_paid' => $transaction->total_price]);
                }

                return $transaction;
            });
        } catch (\RuntimeException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();

            return;
        }

        $this->receipt = $transaction->receiptData();

        $this->cart = [];
        $this->search = '';
        $this->amountPaid = '';
        $this->paymentMethod = 'cash';
        $this->resetDiscount();

        Notification::make()->title('Sale completed')->body("Invoice {$transaction->invoice_number}")->success()->send();
        $this->dispatch('open-modal', id: 'receipt');
    }
}
