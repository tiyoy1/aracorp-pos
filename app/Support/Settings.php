<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class Settings
{
    public const DEFAULTS = [
        'store_name' => 'AracorpPOS',
        'store_address' => null,
        'store_phone' => null,
        'store_tax_id' => null,
        'receipt_footer' => 'Thank you!',
        'tax_mode' => 'none',
        'tax_rate' => 11,
        'cashier_discount_cap_percent' => 10,
    ];

    public static function get(string $key, mixed $default = null): mixed
    {
        $all = self::all();

        return array_key_exists($key, $all) ? $all[$key] : ($default ?? self::DEFAULTS[$key] ?? null);
    }

    public static function set(string $key, mixed $value): void
    {
        DB::table('settings')->upsert(
            [['key' => $key, 'value' => json_encode($value), 'created_at' => now(), 'updated_at' => now()]],
            ['key'],
            ['value', 'updated_at'],
        );

        Cache::forget('settings');
    }

    public static function many(array $keys): array
    {
        return collect($keys)->mapWithKeys(fn ($key) => [$key => self::get($key)])->all();
    }

    private static function all(): array
    {
        // Stored as JSON text so int/float/null/string survive the round trip.
        return Cache::rememberForever('settings', fn () => DB::table('settings')->pluck('value', 'key')
            ->map(fn ($v) => json_decode($v, true))->all());
    }
}
