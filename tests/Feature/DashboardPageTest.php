<?php

namespace Tests\Feature;

use App\Filament\Pages\Dashboard;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DashboardPageTest extends TestCase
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

    public function test_compact_rupiah_format(): void
    {
        $page = new Dashboard;

        $this->assertSame('Rp 235,5 jt', $page->rp(235_548_000));
        $this->assertSame('Rp 2 jt', $page->rp(2_000_000));
        $this->assertSame('Rp 1,2 M', $page->rp(1_234_000_000));
        $this->assertSame('Rp 950.000', $page->rp(950_000));
        $this->assertSame('Rp 235.548.000', $page->rp(235_548_000, false));
    }

    public function test_range_change_requests_trend_charts_for_that_many_days(): void
    {
        Http::fake(['*/analytics/summary' => Http::response(['total_revenue' => 10]), '*' => Http::response([])]);

        Livewire::test(Dashboard::class)
            ->set('days', 30)
            ->assertDispatched('dashboard-data');

        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/analytics/revenue-chart?days=30'));
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/analytics/profit-trend?days=30'));
    }

    public function test_offline_analytics_shows_friendly_message(): void
    {
        Http::fake(['*' => Http::response(null, 500)]);

        Livewire::test(Dashboard::class)
            ->assertSee('Analytics is temporarily unavailable')
            ->assertDontSee('python analytics.py');
    }
}
