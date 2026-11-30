<style>
    /* Receipt */
    .receipt { font-size: 12px; color: #000; }
    /* theme.css forces Inter on * with !important; receipts read better monospaced */
    .receipt, .receipt * { font-family: ui-monospace, 'Courier New', monospace !important; }
    .receipt-center { text-align: center; }
    .receipt-row { display: flex; justify-content: space-between; gap: 0.5rem; }
    .receipt hr { border: 0; border-top: 1px dashed #000; margin: 0.5rem 0; }
    .receipt-total { font-weight: 700; font-size: 14px; }
    @media print {
        body * { visibility: hidden !important; }
        .receipt, .receipt * { visibility: visible !important; }
        .receipt { position: fixed; left: 0; top: 0; width: 80mm; padding: 4mm; }
        @page { margin: 0; }
    }
</style>
@php
    $rp = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
@endphp
<div class="receipt">
    <div class="receipt-center">
        <strong>{{ $store['store_name'] ?? '' }}</strong><br>
        @if(filled($store['store_address'] ?? null)){!! nl2br(e($store['store_address'])) !!}<br>@endif
        @if(filled($store['store_phone'] ?? null)){{ $store['store_phone'] }}<br>@endif
        @if(filled($store['store_tax_id'] ?? null))NPWP: {{ $store['store_tax_id'] }}<br>@endif
        {{ $receipt['invoice'] }}<br>
        {{ $receipt['time'] }} · {{ $receipt['cashier'] }}
    </div>
    <hr>
    @foreach($receipt['items'] as $line)
        <div>{{ $line['name'] }}</div>
        <div class="receipt-row">
            <span>{{ $line['quantity'] }} × {{ number_format($line['price'], 0, ',', '.') }}</span>
            <span>{{ number_format($line['subtotal'], 0, ',', '.') }}</span>
        </div>
    @endforeach
    <hr>
    @php
        $discount = (float) ($receipt['discount'] ?? 0);
        $taxLabel = $receipt['tax_label'] ?? null;
        $tax = (float) ($receipt['tax'] ?? 0);
    @endphp
    @if(isset($receipt['subtotal']) && ($discount > 0 || $taxLabel))
        <div class="receipt-row"><span>Subtotal</span><span>{{ $rp($receipt['subtotal']) }}</span></div>
    @endif
    @if($discount > 0)
        <div class="receipt-row"><span>Discount</span><span>−{{ $rp($discount) }}</span></div>
    @endif
    @if($taxLabel)
        @if(str_contains($taxLabel, 'included'))
            <div class="receipt-row"><span>DPP</span><span>{{ $rp($receipt['total'] - $tax) }}</span></div>
        @endif
        <div class="receipt-row"><span>{{ $taxLabel }}</span><span>{{ $rp($tax) }}</span></div>
    @endif
    <div class="receipt-row receipt-total"><span>TOTAL</span><span>{{ $rp($receipt['total']) }}</span></div>
    <div class="receipt-row"><span>{{ $receipt['method'] }}</span><span>{{ $rp($receipt['paid']) }}</span></div>
    <div class="receipt-row"><span>Change</span><span>{{ $rp($receipt['change']) }}</span></div>
    <hr>
    <div class="receipt-center">{{ $store['receipt_footer'] ?? '' }}</div>
</div>
