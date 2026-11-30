<?php

namespace App\Filament\Pages;

use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;

class Analytics extends Page
{
    protected static bool $shouldRegisterNavigation = false;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPresentationChartLine;

    protected static string|\UnitEnum|null $navigationGroup = 'Operations';

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.pages.analytics';

    protected static ?string $navigationLabel = 'Analytics';

    protected static ?string $title = '📊 Sales Analytics';

    // All analytics data
    public array $summary = [];

    public array $bestSellers = [];

    public array $dailyRevenue = [];

    public array $lowStock = [];

    public array $today = [];

    protected function analyticsUrl(): string
    {
        return config('services.analytics.url');
    }

    public static function canAccess(): bool
    {
        return Auth::user()?->hasAnyRole(['owner', 'manager']) ?? false;
    }

    public function mount(): void
    {
        $this->loadAnalytics();
    }

    public function loadAnalytics(): void
    {
        try {
            $this->summary = Http::timeout(5)->withHeaders(['X-API-Key' => config('services.analytics.key')])
                ->get("{$this->analyticsUrl()}/analytics/summary")
                ->json() ?? [];

            $this->bestSellers = Http::timeout(5)->withHeaders(['X-API-Key' => config('services.analytics.key')])
                ->get("{$this->analyticsUrl()}/analytics/best-sellers")
                ->json() ?? [];

            $this->dailyRevenue = Http::timeout(5)->withHeaders(['X-API-Key' => config('services.analytics.key')])
                ->get("{$this->analyticsUrl()}/analytics/daily-revenue")
                ->json() ?? [];

            $this->lowStock = Http::timeout(5)->withHeaders(['X-API-Key' => config('services.analytics.key')])
                ->get("{$this->analyticsUrl()}/analytics/low-stock")
                ->json() ?? [];

            $this->today = Http::timeout(5)->withHeaders(['X-API-Key' => config('services.analytics.key')])
                ->get("{$this->analyticsUrl()}/analytics/today")
                ->json() ?? [];

        } catch (\Exception $e) {
            // Python server unavailable — fail gracefully
            $this->summary = [];
            $this->bestSellers = [];
            $this->dailyRevenue = [];
            $this->lowStock = [];
            $this->today = [];
        }
    }

    // Refresh button
    public function refresh(): void
    {
        $this->loadAnalytics();
    }
}
