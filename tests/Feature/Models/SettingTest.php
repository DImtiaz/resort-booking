<?php

use App\Models\Setting;

test('settings fall back to defaults', function () {
    expect(Setting::get('currency_symbol'))->toBe('৳')
        ->and(Setting::weekendDays())->toBe([5, 6]);
});

test('settings can be saved and read back with their type', function () {
    Setting::set('weekend_days', [6, 7]);
    Setting::set('hotel_name', 'Blue Marine');

    expect(Setting::weekendDays())->toBe([6, 7])
        ->and(Setting::get('hotel_name'))->toBe('Blue Marine');
});
