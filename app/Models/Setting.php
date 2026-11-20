<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Simple key/value settings (hotel name, weekend days, ...). Values are stored as JSON.
 * Use Setting::get('hotel_name') / Setting::set('hotel_name', '...').
 */
#[Fillable(['key', 'value'])]
class Setting extends Model
{
    public const CACHE_KEY = 'settings.all';

    /** Defaults used when a key has never been saved. */
    public const DEFAULTS = [
        'hotel_name' => 'Hotel Saint Martin',
        'hotel_address' => "Saint Martin's Island, Teknaf, Cox's Bazar",
        'hotel_phone' => '',
        'hotel_logo' => null,
        // ISO-8601 day numbers (1 = Monday ... 7 = Sunday). A night is "weekend" when it STARTS on one of these days.
        'weekend_days' => [5, 6],
        'currency_symbol' => '৳',
        'receipt_footer' => '',
    ];

    protected function casts(): array
    {
        return ['value' => 'json'];
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $all = Cache::rememberForever(self::CACHE_KEY, fn () => static::query()->pluck('value', 'key')->all());

        return $all[$key] ?? $default ?? self::DEFAULTS[$key] ?? null;
    }

    public static function set(string $key, mixed $value): void
    {
        static::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::forget(self::CACHE_KEY);
    }

    /** @return list<int> */
    public static function weekendDays(): array
    {
        return array_map('intval', (array) static::get('weekend_days'));
    }
}
