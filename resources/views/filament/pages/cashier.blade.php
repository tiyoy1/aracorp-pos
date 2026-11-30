<x-filament-panels::page>
@php
    $rp = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
    $products = $this->getProducts();
    $categories = $this->getCategories();
    $total = $this->getTotal();
    $totals = $this->getTotals();
    $taxLabel = \App\Support\Pricing::taxLabel();
    $discountError = $this->getDiscountError();
    $maxDiscountPercent = $this->maxDiscountPercent();
    $isCash = $paymentMethod === 'cash';
    $short = $isCash && $amountPaid !== '' && (float) $amountPaid < $total;
    $shift = $this->getShift();
    $heldSales = $shift ? $this->getHeldSales() : collect();
@endphp

<style>
    /* Brand colors come from the Filament panel (primary = orange) */
    .pos { --pos-accent: var(--primary-500); --pos-accent-strong: var(--primary-600); --pos-accent-soft: var(--primary-50);
           --pos-border: #E2E8F0; --pos-muted: #64748B; --pos-faint: #94A3B8; --pos-text: #0F172A;
           display: grid; grid-template-columns: minmax(0, 3fr) minmax(320px, 2fr); gap: 1.25rem; align-items: start; }

    .pos-left { display: flex; flex-direction: column; gap: 1rem; min-width: 0; }
    .pos-search-wrap { position: relative; }
    .pos-search-icon { position: absolute; left: 0.875rem; top: 50%; transform: translateY(-50%); width: 1.25rem; height: 1.25rem; color: var(--pos-faint); pointer-events: none; }
    .pos-search { width: 100%; padding: 0.8rem 1rem 0.8rem 2.75rem; border: 1.5px solid var(--pos-border); border-radius: 0.75rem;
                  background: #fff; color: var(--pos-text); font-size: 1rem; outline: none; }
    .pos-search:focus { border-color: var(--pos-accent); box-shadow: 0 0 0 3px var(--pos-accent-soft); }
    .pos-hint { font-size: 0.75rem; color: var(--pos-faint); margin-top: 0.375rem; }

    .pos-cats { display: flex; flex-wrap: nowrap; gap: 0.375rem; overflow-x: auto; margin-top: 0.625rem; padding-bottom: 0.25rem; }
    .pos-cats button { flex-shrink: 0; white-space: nowrap; padding: 0.35rem 0.8rem; border-radius: 1rem; border: 1.5px solid var(--pos-border); background: #fff; font-size: 0.8rem; font-weight: 600; color: #475569; cursor: pointer; }
    .pos-cats button:hover { border-color: var(--pos-accent); }
    .pos-cats button[aria-pressed="true"] { border-color: var(--pos-accent); background: var(--pos-accent-soft); color: var(--pos-accent-strong); }

    .pos-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 0.75rem;
                max-height: calc(100vh - 16rem); overflow-y: auto; padding: 0.125rem; }
    .pos-card { background: #fff; border: 1.5px solid var(--pos-border); border-radius: 0.875rem; padding: 0.875rem 1rem;
                text-align: left; cursor: pointer; transition: border-color .15s, box-shadow .15s; min-height: 5.5rem; }
    .pos-card:hover, .pos-card:focus-visible { border-color: var(--pos-accent); box-shadow: 0 4px 12px rgba(0,0,0,.06); outline: none; }
    .pos-card-name { font-weight: 600; color: var(--pos-text); font-size: 0.875rem; line-height: 1.3; }
    .pos-card-price { color: var(--pos-accent-strong); font-weight: 700; font-size: 0.9rem; margin-top: 0.375rem; }
    .pos-card-stock { color: var(--pos-faint); font-size: 0.75rem; margin-top: 0.125rem; }
    .pos-card-stock.low { color: #D97706; } .pos-card-stock.critical { color: #DC2626; }
    .pos-empty { grid-column: 1 / -1; text-align: center; padding: 3rem 1rem; color: var(--pos-faint); font-size: 0.875rem; }

    .pos-cart { background: #fff; border: 1.5px solid var(--pos-border); border-radius: 1rem; display: flex; flex-direction: column;
                max-height: calc(100vh - 9rem); position: sticky; top: 5rem; overflow: hidden; }
    .pos-cart-head { padding: 1rem 1.25rem; border-bottom: 1px solid var(--pos-border); display: flex; justify-content: space-between; align-items: center; }
    .pos-cart-title { font-weight: 700; color: var(--pos-text); display: flex; align-items: center; gap: 0.5rem; }
    .pos-badge { background: var(--pos-accent); color: #fff; font-size: 0.7rem; padding: 0.125rem 0.5rem; border-radius: 1rem; }
    .pos-link-danger { font-size: 0.8rem; color: #DC2626; background: none; border: 0; cursor: pointer; padding: 0.25rem 0.5rem; border-radius: 0.375rem; }
    .pos-link-danger:hover { background: #FEF2F2; }
    .pos-head-actions { display: flex; align-items: center; gap: 0.25rem; }
    .pos-link { font-size: 0.8rem; color: var(--pos-muted); background: none; border: 0; cursor: pointer; padding: 0.25rem 0.5rem; border-radius: 0.375rem; font-weight: 600; }
    .pos-link:hover { background: #F1F5F9; color: var(--pos-accent-strong); }
    .pos-held { --pos-border: #E2E8F0; --pos-muted: #64748B; --pos-faint: #94A3B8; --pos-text: #0F172A; --pos-accent-strong: var(--primary-600);
                display: flex; flex-direction: column; gap: 0.5rem; }
    .pos-held-row { display: flex; justify-content: space-between; align-items: center; gap: 0.75rem; padding: 0.75rem; border: 1px solid var(--pos-border); border-radius: 0.75rem; }
    .pos-held-name { font-weight: 600; color: var(--pos-text); font-size: 0.9rem; }
    .pos-held-meta { font-size: 0.75rem; color: var(--pos-muted); margin-top: 0.125rem; }
    .pos-held-actions { display: flex; align-items: center; gap: 0.25rem; flex-shrink: 0; }

    .pos-lines { flex: 1; overflow-y: auto; padding: 0.25rem 1.25rem; min-height: 6rem; }
    .pos-line { padding: 0.75rem 0; border-bottom: 1px dashed var(--pos-border); }
    .pos-line:last-child { border-bottom: 0; }
    .pos-line-top { display: flex; justify-content: space-between; gap: 0.5rem; }
    .pos-line-name { font-weight: 500; color: var(--pos-text); font-size: 0.875rem; }
    .pos-line-unit { font-size: 0.75rem; color: var(--pos-faint); }
    .pos-line-bottom { display: flex; justify-content: space-between; align-items: center; margin-top: 0.5rem; }
    .pos-icon-btn { width: 2rem; height: 2rem; border-radius: 0.5rem; border: 1px solid var(--pos-border); background: #fff; color: #475569;
                    display: inline-flex; align-items: center; justify-content: center; cursor: pointer; }
    .pos-icon-btn:hover { border-color: var(--pos-accent); color: var(--pos-accent-strong); }
    .pos-icon-btn.ghost { border-color: transparent; color: var(--pos-faint); }
    .pos-icon-btn.ghost:hover { color: #DC2626; background: #FEF2F2; }
    .pos-icon-btn svg { width: 1rem; height: 1rem; }
    .pos-qty { display: flex; align-items: center; gap: 0.375rem; }
    .pos-qty input { width: 3.25rem; text-align: center; border: 1px solid var(--pos-border); border-radius: 0.5rem; padding: 0.3rem; font-weight: 700; }
    .pos-line-sub { font-weight: 700; color: var(--pos-text); font-size: 0.9rem; }

    .pos-foot { border-top: 1px solid var(--pos-border); padding: 1rem 1.25rem; background: #F8FAFC; display: flex; flex-direction: column; gap: 0.75rem; }
    .pos-row { display: flex; justify-content: space-between; align-items: baseline; }
    .pos-total-label { color: var(--pos-muted); font-size: 0.875rem; }
    .pos-total { font-size: 1.6rem; font-weight: 800; color: var(--pos-text); letter-spacing: -0.02em; }
    .pos-disc { display: flex; gap: 0.5rem; align-items: center; }
    .pos-disc .pos-seg { grid-template-columns: repeat(2, 3rem); flex-shrink: 0; }
    .pos-disc .pos-seg button { padding: 0.45rem 0; }
    .pos-disc .pos-paid { flex: 1; min-width: 0; padding: 0.45rem 0.75rem; font-size: 0.9rem; }
    .pos-disc-note { font-size: 0.75rem; color: var(--pos-faint); margin-top: 0.25rem; }
    .pos-disc-error { font-size: 0.75rem; color: #DC2626; margin-top: 0.25rem; }
    .pos-sub { font-size: 0.85rem; color: var(--pos-text); font-weight: 600; }
    .pos-seg { display: grid; grid-template-columns: repeat(3, 1fr); gap: 0.375rem; }
    .pos-seg button { padding: 0.55rem; border-radius: 0.6rem; border: 1.5px solid var(--pos-border); background: #fff; font-weight: 600; font-size: 0.85rem; color: #475569; cursor: pointer; }
    .pos-seg button[aria-pressed="true"] { border-color: var(--pos-accent); background: var(--pos-accent-soft); color: var(--pos-accent-strong); }
    .pos-paid { width: 100%; border: 1.5px solid var(--pos-border); border-radius: 0.6rem; padding: 0.6rem 0.75rem; font-size: 1rem; font-weight: 600; }
    .pos-paid:focus { outline: none; border-color: var(--pos-accent); }
    .pos-paid.short { border-color: #DC2626; }
    .pos-chips { display: flex; flex-wrap: wrap; gap: 0.375rem; }
    .pos-chips button { padding: 0.3rem 0.6rem; border-radius: 1rem; border: 1px solid var(--pos-border); background: #fff; font-size: 0.75rem; cursor: pointer; }
    .pos-chips button:hover { border-color: var(--pos-accent); }
    .pos-change { font-weight: 700; font-size: 1.05rem; color: #059669; }
    .pos-change.short { color: #DC2626; font-size: 0.85rem; }
    .pos-pay { width: 100%; background: var(--pos-accent); color: #fff; font-weight: 700; font-size: 1rem; padding: 0.9rem; border-radius: 0.75rem; border: 0; cursor: pointer; }
    .pos-pay:hover { background: var(--pos-accent-strong); }
    .pos-pay:disabled { background: #E2E8F0; color: var(--pos-faint); cursor: not-allowed; }

    .pos-shift-status { font-size: 0.8rem; color: var(--pos-muted); margin-bottom: 0.5rem; }
    .pos-shift-card { --pos-accent: var(--primary-500); --pos-accent-strong: var(--primary-600); --pos-accent-soft: var(--primary-50);
                      --pos-border: #E2E8F0; --pos-muted: #64748B; --pos-faint: #94A3B8; --pos-text: #0F172A;
                      max-width: 420px; margin: 3rem auto; background: #fff; border: 1.5px solid var(--pos-border); border-radius: 1rem;
                      padding: 1.75rem; display: flex; flex-direction: column; gap: 0.875rem; }
    .pos-shift-card h2 { font-size: 1.15rem; font-weight: 700; color: var(--pos-text); }
    .pos-shift-card p { font-size: 0.875rem; color: var(--pos-muted); }
    .pos-shift-card label { font-size: 0.8rem; font-weight: 600; color: var(--pos-text); }
    .pos-shift-card .pos-paid { margin-top: 0.25rem; }

    /* Tablet / phone: stack, keep the total + Pay button reachable */
    @media (max-width: 1023px) {
        .pos { grid-template-columns: 1fr; }
        .pos-grid { max-height: none; }
        .pos-cart { position: static; max-height: none; }
        .pos-foot { position: sticky; bottom: 0; box-shadow: 0 -4px 12px rgba(0,0,0,.06); }
    }
</style>

@if(! $shift)
<div class="pos-shift-card">
    <h2>Open a shift to start selling</h2>
    <p>Count the cash in the drawer and enter it below. Sales are recorded against this shift until you close it.</p>
    <div>
        <label for="opening-cash">Opening cash in drawer</label>
        <input id="opening-cash" type="number" min="0" step="any" inputmode="numeric" wire:model="openingCash" wire:keydown.enter="openShift" placeholder="0" class="pos-paid" />
    </div>
    <button type="button" class="pos-pay" wire:click="openShift" wire:loading.attr="disabled" wire:target="openShift">
        <span wire:loading.remove wire:target="openShift">Open shift</span>
        <span wire:loading wire:target="openShift">Opening…</span>
    </button>
</div>
@else
<div class="pos" x-data x-on:close-modal.window="if ($event.detail?.id === 'receipt') $nextTick(() => $refs.search.focus())">

    {{-- Products --}}
    <div class="pos-left">
        <div>
            <p class="pos-shift-status">Shift open since {{ $shift->opened_at->timezone(\Filament\Support\Facades\FilamentTimezone::get())->format('H:i') }} · Opening {{ $rp($shift->opening_cash) }}</p>
            <div class="pos-search-wrap">
                <x-filament::icon icon="heroicon-o-magnifying-glass" class="pos-search-icon" />
                {{-- Scans are queued and sent one at a time, in order. The box is cleared here (not by the
                     server), so a fast scanner can type the next code while the previous one is processed. --}}
                <input
                    x-ref="search"
                    x-init="$el.focus()"
                    x-data="{
                        queue: [],
                        busy: false,
                        async scan(el) {
                            const code = el.value.trim();
                            el.value = '';
                            el.dispatchEvent(new Event('input'));
                            if (!code) return;
                            this.queue.push(code);
                            if (this.busy) return;
                            this.busy = true;
                            while (this.queue.length) {
                                const next = this.queue.shift();
                                const added = await $wire.addFirstMatch(next);
                                if (!added && el.value === '') { el.value = next; el.dispatchEvent(new Event('input')); }
                            }
                            this.busy = false;
                        },
                    }"
                    type="search"
                    wire:model.live.debounce.250ms="search"
                    x-on:keydown.enter.prevent="scan($el)"
                    placeholder="Search by name or scan barcode…"
                    aria-label="Search products or scan barcode"
                    autocomplete="off"
                    class="pos-search"
                />
            </div>
            <p class="pos-hint">Press Enter to add the scanned or only matching product.</p>
            @if(count($categories) >= 2)
                <div class="pos-cats" role="group" aria-label="Filter by category">
                    <button type="button" wire:click="setCategory(null)" aria-pressed="{{ $category === null ? 'true' : 'false' }}">All</button>
                    @foreach($categories as $cat)
                        <button type="button" wire:key="cat-{{ $loop->index }}" wire:click="setCategory(@js($cat))" aria-pressed="{{ $category === $cat ? 'true' : 'false' }}">{{ $cat }}</button>
                    @endforeach
                </div>
            @endif
        </div>

        <div class="pos-grid">
            @forelse($products as $product)
                <button
                    type="button"
                    class="pos-card"
                    wire:click="addToCart({{ $product->id }})"
                    wire:key="product-{{ $product->id }}"
                >
                    <p class="pos-card-name">{{ $product->name }}</p>
                    <p class="pos-card-price">{{ $rp($product->price) }}</p>
                    <p class="pos-card-stock {{ $product->stock <= 3 ? 'critical' : ($product->stock <= 10 ? 'low' : '') }}">
                        {{ $product->stock }} in stock
                    </p>
                </button>
            @empty
                <div class="pos-empty">{{ $category ? 'No products in ' . $category : 'No products found' }}</div>
            @endforelse
        </div>
    </div>

    {{-- Cart --}}
    <section class="pos-cart" aria-label="Current order">
        <div class="pos-cart-head">
            <span class="pos-cart-title">
                Order
                @if(!empty($cart))
                    <span class="pos-badge">{{ $count = collect($cart)->sum('quantity') }} {{ \Illuminate\Support\Str::plural('item', $count) }}</span>
                @endif
            </span>
            <span class="pos-head-actions">
                @if($heldSales->isNotEmpty())
                    <button type="button" class="pos-link" x-on:click="$dispatch('open-modal', { id: 'held-sales' })">Held ({{ $heldSales->count() }})</button>
                @endif
                @if(!empty($cart))
                    <button type="button" class="pos-link" x-on:click="const l = prompt('Name this sale (optional)'); if (l !== null) $wire.holdSale(l)">Hold</button>
                    <button type="button" class="pos-link-danger" wire:click="clearCart" wire:confirm="Clear the whole order?">Clear all</button>
                @endif
            </span>
        </div>

        <div class="pos-lines">
            @forelse($cart as $productId => $item)
                <div class="pos-line" wire:key="line-{{ $productId }}">
                    <div class="pos-line-top">
                        <div>
                            <div class="pos-line-name">{{ $item['name'] }}</div>
                            <div class="pos-line-unit">{{ $rp($item['price']) }} each</div>
                        </div>
                        <button type="button" class="pos-icon-btn ghost" wire:click="removeFromCart({{ $productId }})" aria-label="Remove {{ $item['name'] }}">
                            <x-filament::icon icon="heroicon-o-x-mark" />
                        </button>
                    </div>
                    <div class="pos-line-bottom">
                        <div class="pos-qty">
                            <button type="button" class="pos-icon-btn" wire:click="decreaseQty({{ $productId }})" aria-label="Decrease {{ $item['name'] }}">
                                <x-filament::icon icon="heroicon-o-minus" />
                            </button>
                            <input
                                type="number" min="0" inputmode="numeric"
                                value="{{ $item['quantity'] }}"
                                wire:change="setQty({{ $productId }}, $event.target.value)"
                                aria-label="Quantity of {{ $item['name'] }}"
                            />
                            <button type="button" class="pos-icon-btn" wire:click="addToCart({{ $productId }})" aria-label="Increase {{ $item['name'] }}">
                                <x-filament::icon icon="heroicon-o-plus" />
                            </button>
                        </div>
                        <span class="pos-line-sub">{{ $rp($item['subtotal']) }}</span>
                    </div>
                </div>
            @empty
                <div class="pos-empty">
                    No items yet<br>
                    <span style="font-size: 0.75rem;">Tap a product or scan a barcode</span>
                </div>
            @endforelse
        </div>

        <div class="pos-foot">
            @if(!empty($cart))
                <div>
                    <div class="pos-disc">
                        <div class="pos-seg" role="group" aria-label="Discount type">
                            <button type="button" wire:click="$set('discountType', 'amount')" aria-pressed="{{ $discountType === 'amount' ? 'true' : 'false' }}">Rp</button>
                            <button type="button" wire:click="$set('discountType', 'percent')" aria-pressed="{{ $discountType === 'percent' ? 'true' : 'false' }}">%</button>
                        </div>
                        <input
                            type="number" min="0" step="any" inputmode="decimal"
                            wire:model.live.debounce.300ms="discountValue"
                            placeholder="Discount"
                            aria-label="Discount"
                            class="pos-paid {{ $discountError ? 'short' : '' }}"
                        />
                    </div>
                    @if($maxDiscountPercent !== null)
                        <p class="pos-disc-note">Max {{ rtrim(rtrim(number_format($maxDiscountPercent, 2, '.', ''), '0'), '.') }}%</p>
                    @endif
                    @if($discountError)
                        <p class="pos-disc-error" role="alert">{{ $discountError }}</p>
                    @endif
                </div>
            @endif

            @if($totals['discount'] > 0 || $taxLabel !== null)
                <div style="display: flex; flex-direction: column; gap: 0.25rem;">
                    <div class="pos-row">
                        <span class="pos-total-label">Subtotal</span>
                        <span class="pos-sub">{{ $rp($totals['subtotal']) }}</span>
                    </div>
                    @if($totals['discount'] > 0)
                        <div class="pos-row">
                            <span class="pos-total-label">Discount</span>
                            <span class="pos-sub">−{{ $rp($totals['discount']) }}</span>
                        </div>
                    @endif
                    @if($taxLabel !== null)
                        <div class="pos-row">
                            <span class="pos-total-label">{{ $taxLabel }}</span>
                            <span class="pos-sub">{{ $rp($totals['tax']) }}</span>
                        </div>
                    @endif
                </div>
            @endif

            <div class="pos-row">
                <span class="pos-total-label">Total</span>
                <span class="pos-total">{{ $rp($total) }}</span>
            </div>

            <div class="pos-seg" role="group" aria-label="Payment method">
                @foreach(\App\Filament\Pages\Cashier::PAYMENT_METHODS as $key => $label)
                    <button type="button" wire:click="$set('paymentMethod', '{{ $key }}')" aria-pressed="{{ $paymentMethod === $key ? 'true' : 'false' }}">{{ $label }}</button>
                @endforeach
            </div>

            @if($isCash && $total > 0)
                <div>
                    <input
                        type="number" min="0" step="any" inputmode="numeric"
                        wire:model.live.debounce.300ms="amountPaid"
                        placeholder="Amount received"
                        aria-label="Amount received"
                        class="pos-paid {{ $short ? 'short' : '' }}"
                    />
                    <div class="pos-chips" style="margin-top: 0.5rem;">
                        @foreach($this->getQuickAmounts() as $i => $amount)
                            <button type="button" wire:click="setAmountPaid({{ $amount }})">{{ $i === 0 ? 'Exact' : $rp($amount) }}</button>
                        @endforeach
                    </div>
                </div>
                <div class="pos-row">
                    <span class="pos-total-label">Change</span>
                    @if($short)
                        <span class="pos-change short">{{ $rp($total - (float) $amountPaid) }} short</span>
                    @else
                        <span class="pos-change">{{ $rp($this->getChange()) }}</span>
                    @endif
                </div>
            @endif

            <button
                type="button"
                class="pos-pay"
                wire:click="confirmOrder"
                wire:loading.attr="disabled"
                wire:target="confirmOrder"
                @disabled(empty($cart) || $discountError || ($isCash && ($amountPaid === '' || $short)))
            >
                <span wire:loading.remove wire:target="confirmOrder">Pay {{ $total > 0 ? $rp($total) : '' }}</span>
                <span wire:loading wire:target="confirmOrder">Processing…</span>
            </button>
        </div>
    </section>
</div>

@if($heldSales->isNotEmpty())
<x-filament::modal id="held-sales" width="md" heading="Held sales">
    <div class="pos-held">
        @foreach($heldSales as $hold)
            <div class="pos-held-row" wire:key="hold-{{ $hold->id }}">
                <div>
                    <div class="pos-held-name">{{ $hold->label ?: 'Sale #' . $hold->id }}</div>
                    <div class="pos-held-meta">
                        {{ $hold->created_at->timezone(\Filament\Support\Facades\FilamentTimezone::get())->format('H:i') }}
                        · {{ collect($hold->cart)->sum('quantity') }} {{ \Illuminate\Support\Str::plural('item', collect($hold->cart)->sum('quantity')) }}
                        · {{ $rp(collect($hold->cart)->sum('subtotal')) }}
                    </div>
                </div>
                <div class="pos-held-actions">
                    <x-filament::button size="sm" wire:click="resumeHeldSale({{ $hold->id }})" x-on:click="$dispatch('close-modal', { id: 'held-sales' })">Resume</x-filament::button>
                    <x-filament::button size="sm" color="danger" outlined wire:click="deleteHeldSale({{ $hold->id }})" wire:confirm="Delete this held sale?">Delete</x-filament::button>
                </div>
            </div>
        @endforeach
    </div>
</x-filament::modal>
@endif
@endif

{{-- Receipt --}}
<x-filament::modal id="receipt" width="sm" :close-by-clicking-away="true">
    @if($receipt)
        @include('receipts.receipt', ['receipt' => $receipt, 'store' => \App\Support\Settings::many(['store_name','store_address','store_phone','store_tax_id','receipt_footer'])])
    @endif

    <x-slot name="footerActions">
        <x-filament::button icon="heroicon-o-printer" x-on:click="window.print()">Print</x-filament::button>
        <x-filament::button color="gray" x-on:click="$dispatch('close-modal', { id: 'receipt' })">New sale</x-filament::button>
    </x-slot>
</x-filament::modal>
</x-filament-panels::page>
