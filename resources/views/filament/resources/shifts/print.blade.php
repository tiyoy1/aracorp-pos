<x-filament-panels::page>
@php
    $rp = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
    $tz = \Filament\Support\Facades\FilamentTimezone::get();
    $sum = $this->record->summary();
    $store = $this->store;
    $variance = $sum['variance'];
@endphp

<style>
    .zreport { font-size: 12px; color: #000; background: #fff; width: 80mm; max-width: 100%; padding: 4mm; margin: 0 auto; border: 1px solid #E2E8F0; }
    /* theme.css forces Inter on * with !important; reports read better monospaced */
    .zreport, .zreport * { font-family: ui-monospace, 'Courier New', monospace !important; }
    .zreport-center { text-align: center; }
    .zreport-row { display: flex; justify-content: space-between; gap: 0.5rem; }
    .zreport hr { border: 0; border-top: 1px dashed #000; margin: 0.5rem 0; }
    .zreport-bold { font-weight: 700; }
    @media print {
        body * { visibility: hidden !important; }
        .zreport, .zreport * { visibility: visible !important; }
        .zreport { position: fixed; left: 0; top: 0; width: 80mm; border: 0; }
        @page { margin: 0; }
    }
</style>

<div class="flex gap-3 print:hidden">
    <x-filament::button icon="heroicon-o-printer" x-on:click="window.print()">Print</x-filament::button>
    <x-filament::button color="gray" tag="a" :href="\App\Filament\Resources\Shifts\ShiftResource::getUrl()">Back to shifts</x-filament::button>
</div>

<div class="zreport">
    <div class="zreport-center">
        <strong>{{ $store['store_name'] ?? '' }}</strong><br>
        @if(filled($store['store_address'] ?? null)){!! nl2br(e($store['store_address'])) !!}<br>@endif
        @if(filled($store['store_phone'] ?? null)){{ $store['store_phone'] }}<br>@endif
        @if(filled($store['store_tax_id'] ?? null))NPWP: {{ $store['store_tax_id'] }}<br>@endif
        <strong>Z-REPORT</strong><br>
        Shift close
    </div>
    <hr>
    <div class="zreport-row"><span>Cashier</span><span>{{ $sum['cashier'] }}</span></div>
    <div class="zreport-row"><span>Opened</span><span>{{ $sum['opened_at']?->timezone($tz)->format('d M Y, H:i') }}</span></div>
    <div class="zreport-row"><span>Closed</span><span>{{ $sum['closed_at']?->timezone($tz)->format('d M Y, H:i') ?? '—' }}</span></div>
    <hr>
    <div class="zreport-row"><span>Transactions</span><span>{{ $sum['sales_count'] }}</span></div>
    <div class="zreport-row"><span>Gross</span><span>{{ $rp($sum['gross']) }}</span></div>
    <div class="zreport-row"><span>Discount</span><span>{{ $rp($sum['discount']) }}</span></div>
    <div class="zreport-row"><span>Tax</span><span>{{ $rp($sum['tax']) }}</span></div>
    <div class="zreport-row zreport-bold"><span>Net</span><span>{{ $rp($sum['net']) }}</span></div>
    <hr>
    <div class="zreport-row"><span>Cash</span><span>{{ $rp($sum['by_method']['cash']) }}</span></div>
    <div class="zreport-row"><span>QRIS</span><span>{{ $rp($sum['by_method']['qris']) }}</span></div>
    <div class="zreport-row"><span>Card</span><span>{{ $rp($sum['by_method']['card']) }}</span></div>
    <div class="zreport-row"><span>Refunds</span><span>{{ $rp($sum['refunds']) }}</span></div>
    <hr>
    <div class="zreport-row"><span>Opening cash</span><span>{{ $rp($sum['opening_cash']) }}</span></div>
    <div class="zreport-row"><span>Expected cash</span><span>{{ $rp($sum['expected_cash']) }}</span></div>
    <div class="zreport-row"><span>Counted cash</span><span>{{ $sum['counted_cash'] !== null ? $rp($sum['counted_cash']) : '—' }}</span></div>
    <div class="zreport-row zreport-bold">
        <span>Variance @if($variance !== null && $variance < 0)(SHORT)@elseif($variance !== null && $variance > 0)(OVER)@endif</span>
        <span>{{ $variance !== null ? $rp($variance) : '—' }}</span>
    </div>
    @if(filled($this->record->notes))
        <hr>
        <div>Notes: {!! nl2br(e($this->record->notes)) !!}</div>
    @endif
    <hr>
    <div class="zreport-center">Printed {{ now()->timezone($tz)->format('d M Y, H:i') }}</div>
</div>
</x-filament-panels::page>
