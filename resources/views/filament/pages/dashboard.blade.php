<x-filament-panels::page>
@assets
<script src="https://cdnjs.cloudflare.com/ajax/libs/apexcharts/3.54.1/apexcharts.min.js"></script>
@endassets

<style>
    .dash { display: flex; flex-direction: column; gap: 1.5rem; }

    .offline-card { background: #FFF7ED; border: 1.5px solid #FED7AA; border-radius: 1rem; padding: 2rem; text-align: center; color: #9A3412; }
    .offline-card p + p { color: #B45309; font-size: 0.875rem; margin-top: 0.25rem; }

    /* Stat cards: as many columns as fit, never squeezed below 200px */
    .stat-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; }
    .stat-card { background: #fff; border: 1.5px solid #E2E8F0; border-radius: 1rem; padding: 1.25rem 1.5rem;
                 box-shadow: 0 1px 4px rgba(0,0,0,.05); position: relative; overflow: hidden; min-width: 0; }
    .stat-card::before { content: ''; position: absolute; top: 0; left: 0; right: 0; height: 3px; }
    .stat-card.green::before { background: #10B981; } .stat-card.orange::before { background: #F46700; }
    .stat-card.blue::before { background: #3B82F6; }  .stat-card.amber::before { background: #F59E0B; }
    .stat-label { font-size: 0.7rem; font-weight: 600; text-transform: uppercase; letter-spacing: .08em; color: #94A3B8; margin-bottom: 0.5rem; }
    .stat-value { font-size: 1.5rem; font-weight: 800; color: #0F172A; letter-spacing: -0.025em; line-height: 1.1; white-space: nowrap; }
    .stat-value.green { color: #059669; } .stat-value.orange { color: #F46700; }
    .stat-value.blue { color: #2563EB; }  .stat-value.amber { color: #D97706; }

    .chart-grid-top { display: grid; grid-template-columns: minmax(0, 2fr) minmax(0, 1fr); gap: 1.5rem; }
    .card { background: #fff; border: 1.5px solid #E2E8F0; border-radius: 1rem; overflow: hidden; box-shadow: 0 1px 4px rgba(0,0,0,.05); min-width: 0; }
    .card-head { padding: 1rem 1.5rem; border-bottom: 1px solid #F1F5F9; background: #F8FAFC; display: flex; justify-content: space-between; align-items: center; gap: 1rem; }
    .card-title { font-weight: 700; color: #0F172A; font-size: 0.9rem; }
    .card-sub { font-size: 0.75rem; color: #94A3B8; }
    .card-body { padding: 1rem; }
    .chart-empty { text-align: center; padding: 3rem 1rem; color: #94A3B8; font-size: 0.875rem; }

    .range { display: inline-flex; border: 1px solid #E2E8F0; border-radius: 0.5rem; overflow: hidden; background: #fff; }
    .range button { padding: 0.3rem 0.7rem; font-size: 0.75rem; font-weight: 600; color: #64748B; border: 0; background: none; cursor: pointer; }
    .range button + button { border-left: 1px solid #E2E8F0; }
    .range button[aria-pressed="true"] { background: var(--primary-50); color: var(--primary-600); }

    .data-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 1.5rem; }
    .data-body { padding: 0 1.5rem; }
    .data-row { display: flex; justify-content: space-between; align-items: center; padding: 0.875rem 0; border-bottom: 1px solid #F1F5F9; gap: 1rem; }
    .data-row:last-child { border-bottom: 0; }
    .rank { width: 1.5rem; height: 1.5rem; border-radius: 50%; background: #F1F5F9; color: #64748B; font-size: .7rem; font-weight: 700;
            display: flex; align-items: center; justify-content: center; margin-right: .75rem; flex-shrink: 0; }
    .rank.gold { background: #FEF3C7; color: #D97706; } .rank.bronze { background: #FEF0E7; color: #B45309; }
    .data-name { color: #0F172A; font-size: .875rem; font-weight: 500; flex: 1; min-width: 0; }
    .data-right { text-align: right; white-space: nowrap; }
    .data-primary { font-weight: 700; color: #0F172A; font-size: .875rem; }
    .data-secondary { font-size: .75rem; color: #94A3B8; margin-top: .125rem; }

    .low-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(160px, 1fr)); gap: .75rem; padding: 1rem 1.5rem; }
    .pill { border-radius: .75rem; padding: .875rem 1rem; border: 1.5px solid; }
    .pill.danger { background: #FFF5F5; border-color: #FCA5A5; } .pill.warning { background: #FFFBEB; border-color: #FCD34D; }
    .pill-name { font-size: .8rem; font-weight: 500; color: #0F172A; }
    .pill-count { font-size: 1.25rem; font-weight: 800; margin-top: .25rem; }
    .pill.danger .pill-count { color: #EF4444; } .pill.warning .pill-count { color: #F59E0B; }
    .empty { text-align: center; padding: 2.5rem; color: #94A3B8; font-size: .875rem; }

    @media (max-width: 1023px) {
        .chart-grid-top, .data-grid { grid-template-columns: minmax(0, 1fr); }
    }
</style>

<div class="dash">

@if(empty($summary))
    <div class="offline-card">
        <p style="font-weight: 600;">Analytics is temporarily unavailable</p>
        <p>Sales and stock are not affected. Try Refresh in a moment.</p>
    </div>
@else

    {{-- Stat cards: compact amounts, exact value on hover --}}
    @php
        $stats = [
            ['Today\'s Revenue', $this->rp($today['revenue'] ?? 0), $this->rp($today['revenue'] ?? 0, false), 'green'],
            ['Today\'s Transactions', number_format($today['total_transactions'] ?? 0, 0, ',', '.'), null, 'orange'],
            ['Total Revenue', $this->rp($summary['total_revenue'] ?? 0), $this->rp($summary['total_revenue'] ?? 0, false), 'blue'],
            ['Avg Transaction', $this->rp($summary['average_transaction'] ?? 0), $this->rp($summary['average_transaction'] ?? 0, false), 'amber'],
            ['Today\'s Gross Profit', $this->rp($profitToday['gross_profit'] ?? 0), $this->rp($profitToday['gross_profit'] ?? 0, false), 'green'],
            ['Today\'s Margin', ($profitToday['margin_percent'] ?? 0).'%', null, 'orange'],
            ['Total Gross Profit', $this->rp($profitSummary['gross_profit'] ?? 0), $this->rp($profitSummary['gross_profit'] ?? 0, false), 'blue'],
            ['Overall Margin', ($profitSummary['margin_percent'] ?? 0).'%', null, 'amber'],
        ];
    @endphp
    <div class="stat-grid">
        @foreach($stats as [$label, $value, $exact, $color])
            <div class="stat-card {{ $color }}">
                <p class="stat-label">{{ $label }}</p>
                <p class="stat-value {{ $color }}" @if($exact && $exact !== $value) title="{{ $exact }}" @endif>{{ $value }}</p>
            </div>
        @endforeach
    </div>

    <div class="chart-grid-top">
        <div class="card">
            <div class="card-head">
                <div>
                    <p class="card-title">Revenue Trend</p>
                    <p class="card-sub">Last {{ $days }} days, net of refunds</p>
                </div>
                <div class="range" role="group" aria-label="Date range">
                    @foreach(\App\Filament\Pages\Dashboard::RANGES as $range)
                        <button type="button" wire:click="$set('days', {{ $range }})" aria-pressed="{{ $days === $range ? 'true' : 'false' }}">{{ $range }}d</button>
                    @endforeach
                </div>
            </div>
            <div class="card-body" wire:ignore><div id="revenueChart"></div></div>
        </div>

        <div class="card">
            <div class="card-head">
                <div>
                    <p class="card-title">Revenue by Category</p>
                    <p class="card-sub">All time</p>
                </div>
            </div>
            <div class="card-body" wire:ignore><div id="categoryChart"></div></div>
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <div>
                <p class="card-title">Revenue vs Gross Profit</p>
                <p class="card-sub">Last {{ $days }} days</p>
            </div>
        </div>
        <div class="card-body" wire:ignore><div id="profitChart"></div></div>
    </div>

    <div class="card">
        <div class="card-head">
            <div>
                <p class="card-title">Sales by Hour of Day</p>
                <p class="card-sub">All time, local time</p>
            </div>
        </div>
        <div class="card-body" wire:ignore><div id="hourlyChart"></div></div>
    </div>

    <div class="data-grid">
        <div class="card">
            <div class="card-head"><p class="card-title">Best Selling Products</p></div>
            <div class="data-body">
                @forelse($bestSellers as $index => $item)
                    <div class="data-row">
                        <div style="display:flex; align-items:center; flex:1; min-width:0;">
                            <div class="rank {{ $index === 0 ? 'gold' : ($index === 2 ? 'bronze' : '') }}">{{ $index + 1 }}</div>
                            <span class="data-name">{{ $item['name'] }}</span>
                        </div>
                        <div class="data-right">
                            <p class="data-primary">{{ $item['total_sold'] }} sold</p>
                            <p class="data-secondary">{{ $this->rp($item['total_revenue'], false) }}</p>
                        </div>
                    </div>
                @empty
                    <div class="empty">No sales yet</div>
                @endforelse
            </div>
        </div>

        <div class="card">
            <div class="card-head"><p class="card-title">Daily Revenue, Last 7 Days</p></div>
            <div class="data-body">
                @forelse($dailyRevenue as $day)
                    <div class="data-row">
                        <span class="data-name" style="color:#64748B;">{{ \Carbon\Carbon::parse($day['date'])->format('D, d M') }}</span>
                        <div class="data-right">
                            <p class="data-primary">{{ $this->rp($day['revenue'], false) }}</p>
                            <p class="data-secondary">{{ $day['total_transactions'] }} {{ \Illuminate\Support\Str::plural('transaction', $day['total_transactions']) }}</p>
                        </div>
                    </div>
                @empty
                    <div class="empty">No revenue yet</div>
                @endforelse
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-head"><p class="card-title">Profit by Product</p><p class="card-sub">Top 5 by revenue</p></div>
        <div class="data-body">
            @forelse($profitByProduct as $item)
                <div class="data-row">
                    <span class="data-name">{{ $item['name'] }}</span>
                    <div class="data-right">
                        <p class="data-primary" style="color: {{ $item['gross_profit'] > 0 ? '#059669' : '#EF4444' }};">{{ $this->rp($item['gross_profit'], false) }}</p>
                        <p class="data-secondary">{{ $item['margin_percent'] }}% margin</p>
                    </div>
                </div>
            @empty
                <div class="empty">No profit data yet</div>
            @endforelse
        </div>
    </div>

    @if(!empty($lowStock))
        <div class="card">
            <div class="card-head"><p class="card-title">Low Stock</p><p class="card-sub">10 or fewer left</p></div>
            <div class="low-grid">
                @foreach($lowStock as $product)
                    <div class="pill {{ $product['stock'] <= 3 ? 'danger' : 'warning' }}">
                        <p class="pill-name">{{ $product['name'] }}</p>
                        <p class="pill-count">{{ $product['stock'] }} left</p>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

@endif
</div>

@script
<script>
    const rp = (v) => 'Rp ' + new Intl.NumberFormat('id-ID').format(v);
    const day = (v) => new Date(v).toLocaleDateString('id-ID', { day: 'numeric', month: 'short' });
    const font = 'Inter, -apple-system, BlinkMacSystemFont, Segoe UI, sans-serif';
    const axis = { style: { colors: '#94A3B8', fontSize: '11px' } };
    const charts = {};

    // One place that (re)builds every chart; called on load and after each refresh
    function draw(id, hasData, options) {
        charts[id]?.destroy();
        delete charts[id];
        const el = document.getElementById(id);
        if (!el) return;
        if (!hasData) { el.innerHTML = '<div class="chart-empty">No data for this period</div>'; return; }
        el.innerHTML = '';
        charts[id] = new ApexCharts(el, { ...options, chart: { fontFamily: font, toolbar: { show: false }, width: '100%', redrawOnParentResize: true, ...options.chart } });
        charts[id].render();
    }

    function renderCharts(d) {
        draw('revenueChart', d.revenue?.dates?.length, {
            chart: { type: 'area', height: 280 },
            series: [{ name: 'Revenue', data: d.revenue?.values ?? [] }],
            xaxis: { categories: d.revenue?.dates ?? [], labels: { ...axis, formatter: day }, axisBorder: { show: false }, axisTicks: { show: false } },
            yaxis: { labels: { ...axis, formatter: rp } },
            colors: ['#F46700'],
            fill: { type: 'gradient', gradient: { shadeIntensity: 1, opacityFrom: 0.35, opacityTo: 0.02, stops: [0, 100] } },
            stroke: { curve: 'smooth', width: 2.5 },
            dataLabels: { enabled: false },
            grid: { borderColor: '#F1F5F9', strokeDashArray: 4, xaxis: { lines: { show: false } } },
            tooltip: { y: { formatter: rp } },
        });

        draw('categoryChart', d.category?.labels?.length, {
            chart: { type: 'donut', height: 280 },
            series: d.category?.values ?? [],
            labels: d.category?.labels ?? [],
            colors: ['#F46700', '#3B82F6', '#10B981', '#F59E0B', '#8B5CF6', '#EC4899'],
            legend: { position: 'bottom', labels: { colors: '#64748B' } },
            plotOptions: { pie: { donut: { size: '65%', labels: { show: true, total: {
                show: true, label: 'Total', color: '#64748B', fontSize: '13px',
                formatter: (w) => rp(w.globals.seriesTotals.reduce((a, b) => a + b, 0)),
            } } } } },
            dataLabels: { enabled: false },
            tooltip: { y: { formatter: rp } },
        });

        draw('profitChart', d.profit?.dates?.length, {
            chart: { type: 'line', height: 280 },
            series: [{ name: 'Revenue', data: d.profit?.revenue ?? [] }, { name: 'Gross Profit', data: d.profit?.profit ?? [] }],
            xaxis: { categories: d.profit?.dates ?? [], labels: { ...axis, formatter: day }, axisBorder: { show: false }, axisTicks: { show: false } },
            yaxis: { labels: { ...axis, formatter: rp } },
            colors: ['#3B82F6', '#10B981'],
            stroke: { curve: 'smooth', width: 2.5 },
            dataLabels: { enabled: false },
            grid: { borderColor: '#F1F5F9', strokeDashArray: 4 },
            legend: { position: 'top', labels: { colors: '#64748B' } },
            tooltip: { y: { formatter: rp } },
        });

        draw('hourlyChart', d.hourly?.hours?.length, {
            chart: { type: 'bar', height: 250 },
            series: [{ name: 'Transactions', data: d.hourly?.transactions ?? [] }, { name: 'Revenue', data: d.hourly?.revenue ?? [] }],
            xaxis: { categories: d.hourly?.hours ?? [], labels: { style: { colors: '#94A3B8', fontSize: '10px' }, rotate: -45 }, axisBorder: { show: false }, axisTicks: { show: false } },
            yaxis: [
                { title: { text: 'Transactions', style: { color: '#F46700' } }, labels: axis },
                { opposite: true, title: { text: 'Revenue', style: { color: '#3B82F6' } }, labels: { ...axis, formatter: rp } },
            ],
            colors: ['#F46700', '#3B82F6'],
            plotOptions: { bar: { borderRadius: 4, columnWidth: '60%' } },
            dataLabels: { enabled: false },
            grid: { borderColor: '#F1F5F9', strokeDashArray: 4 },
            legend: { position: 'top', labels: { colors: '#64748B' } },
            tooltip: { y: { formatter: (v, { seriesIndex }) => seriesIndex === 0 ? v + ' transactions' : rp(v) } },
        });
    }

    // Next frame: the panel layout must settle first, or ApexCharts measures a too-wide container
    requestAnimationFrame(() => renderCharts(@js($this->chartData())));
    // Refresh / range change: wait for Livewire to morph the DOM (offline ↔ online) before drawing
    $wire.on('dashboard-data', ({ data }) => requestAnimationFrame(() => renderCharts(data)));
</script>
@endscript
</x-filament-panels::page>
