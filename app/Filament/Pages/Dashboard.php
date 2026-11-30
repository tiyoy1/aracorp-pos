<?php

namespace App\Filament\Pages;

use App\Models\User;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;

class Dashboard extends Page
{
    // property => analytics endpoint
    private const ENDPOINTS = [
        'summary' => 'summary',
        'bestSellers' => 'best-sellers',
        'dailyRevenue' => 'daily-revenue',
        'lowStock' => 'low-stock',
        'today' => 'today',
        'revenueChart' => 'revenue-chart',
        'categoryChart' => 'category-chart',
        'hourlyChart' => 'hourly-chart',
        'profitSummary' => 'profit-summary',
        'profitToday' => 'profit-today',
        'profitTrend' => 'profit-trend',
        'profitByProduct' => 'profit-by-product',
    ];

    // Trend charts that follow the 7/14/30-day selector
    private const RANGED = ['revenue-chart', 'profit-trend'];

    public const RANGES = [7, 14, 30];

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-home';

    protected string $view = 'filament.pages.dashboard';

    protected static ?string $navigationLabel = 'Overview';

    protected static ?string $title = 'Overview';

    protected static ?int $navigationSort = -1;

    protected static string|\UnitEnum|null $navigationGroup = '';

    public int $days = 14;

    public array $summary = [];

    public array $bestSellers = [];

    public array $dailyRevenue = [];

    public array $lowStock = [];

    public array $today = [];

    public array $revenueChart = [];

    public array $categoryChart = [];

    public array $hourlyChart = [];

    public array $profitSummary = [];

    public array $profitToday = [];

    public array $profitTrend = [];

    public array $profitByProduct = [];

    public function mount(): void
    {
        /** @var User|null $user */
        $user = Auth::user();

        if ($user && $user->hasRole('cashier') && ! $user->hasAnyRole(['owner', 'manager'])) {
            $this->redirect('/admin/cashier');

            return;
        }

        $this->loadAnalytics();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('refresh')
                ->icon('heroicon-o-arrow-path')
                ->color('gray')
                ->action(fn () => $this->refresh()),
        ];
    }

    /**
     * All endpoints in parallel with a short timeout: when the analytics service is
     * down the page renders the offline state in ~2s instead of hanging.
     */
    public function loadAnalytics(): void
    {
        $base = config('services.analytics.url').'/analytics/';
        $headers = ['X-API-Key' => config('services.analytics.key')];
        $days = $this->days;

        $responses = Http::pool(fn (Pool $pool) => collect(self::ENDPOINTS)
            ->map(fn (string $path, string $prop) => $pool->as($prop)
                ->timeout(2)
                ->withHeaders($headers)
                ->get($base.$path, in_array($path, self::RANGED) ? ['days' => $days] : []))
            ->all());

        foreach (array_keys(self::ENDPOINTS) as $prop) {
            $response = $responses[$prop] ?? null;
            $this->{$prop} = $response instanceof Response && $response->successful()
                ? ($response->json() ?? [])
                : [];
        }
    }

    public function refresh(): void
    {
        $this->loadAnalytics();
        // Inline chart scripts don't re-run on a Livewire update, so push the new data to them
        $this->dispatch('dashboard-data', data: $this->chartData());
    }

    public function updatedDays(): void
    {
        if (! in_array($this->days, self::RANGES, true)) {
            $this->days = 14;
        }

        $this->refresh();
    }

    public function chartData(): array
    {
        return [
            'revenue' => $this->revenueChart,
            'category' => $this->categoryChart,
            'hourly' => $this->hourlyChart,
            'profit' => $this->profitTrend,
        ];
    }

    /** "Rp 235,5 jt" style for stat cards; the exact amount goes in a tooltip. */
    public function rp(float|int|string|null $value, bool $compact = true): string
    {
        $value = (float) $value;
        $abs = abs($value);

        if ($compact && $abs >= 1_000_000) {
            [$div, $unit] = $abs >= 1_000_000_000 ? [1_000_000_000, 'M'] : [1_000_000, 'jt'];
            $number = rtrim(rtrim(number_format($value / $div, 1, ',', '.'), '0'), ',');

            return "Rp {$number} {$unit}";
        }

        return 'Rp '.number_format($value, 0, ',', '.');
    }
}
