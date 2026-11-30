<?php

namespace Tests\Feature;

use App\Filament\Pages\StoreSettings;
use App\Models\User;
use App\Support\Settings;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_get_falls_back_to_argument_then_defaults(): void
    {
        $this->assertSame('AracorpPOS', Settings::get('store_name'));
        $this->assertSame('fallback', Settings::get('store_name', 'fallback'));
        $this->assertNull(Settings::get('unknown'));
        $this->assertSame('x', Settings::get('unknown', 'x'));
    }

    public function test_set_then_get_and_overwrite(): void
    {
        Settings::set('store_name', 'Toko');
        $this->assertSame('Toko', Settings::get('store_name'));

        Settings::set('store_name', 'Warung');
        $this->assertSame('Warung', Settings::get('store_name'));
        $this->assertSame(1, DB::table('settings')->count());
    }

    public function test_many_returns_array_keyed_by_key(): void
    {
        Settings::set('store_name', 'Toko');

        $this->assertSame(
            ['store_name' => 'Toko', 'tax_rate' => 11, 'store_phone' => null],
            Settings::many(['store_name', 'tax_rate', 'store_phone']),
        );
    }

    public function test_cache_is_used_and_cleared_on_set(): void
    {
        Settings::set('store_name', 'Toko');
        $this->assertSame('Toko', Settings::get('store_name'));
        $this->assertTrue(Cache::has('settings'));

        // Bypass set(): the cached value wins until the cache is forgotten.
        DB::table('settings')->update(['value' => json_encode('Direct')]);
        $this->assertSame('Toko', Settings::get('store_name'));

        Settings::set('store_address', 'Jl. Mawar');
        $this->assertFalse(Cache::has('settings'));
        $this->assertSame('Direct', Settings::get('store_name'));
    }

    public function test_types_survive_the_round_trip(): void
    {
        Settings::set('a', 5);
        Settings::set('b', 12.5);
        Settings::set('c', null);
        Settings::set('d', 'text');
        Settings::set('e', true);

        $this->assertSame(5, Settings::get('a'));
        $this->assertSame(12.5, Settings::get('b'));
        $this->assertNull(Settings::get('c', 'default'));
        $this->assertSame('text', Settings::get('d'));
        $this->assertTrue(Settings::get('e'));
    }

    public function test_store_settings_page_saves_numbers_as_numbers(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $owner = User::factory()->create();
        $owner->assignRole(Role::create(['name' => 'owner']));

        Livewire::actingAs($owner)->test(StoreSettings::class)
            ->fillForm(['store_name' => 'Toko', 'tax_mode' => 'exclusive', 'tax_rate' => '11', 'cashier_discount_cap_percent' => '5'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertIsNotString(Settings::get('tax_rate'));
        $this->assertIsNotString(Settings::get('cashier_discount_cap_percent'));
        $this->assertSame('Toko', Settings::get('store_name'));
    }
}
