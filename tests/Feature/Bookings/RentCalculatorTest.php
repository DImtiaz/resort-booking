<?php

use App\Models\Room;
use App\Models\Setting;
use App\Services\RentCalculator;

beforeEach(function () {
    $this->room = Room::factory()->make(['general_rent' => 2000, 'weekend_rent' => 2500]);
    $this->calc = new RentCalculator([5, 6]); // Fri + Sat nights
});

test('a stay has one night per date from check-in up to (not including) check-out', function () {
    $nights = $this->calc->nightsBetween('2026-12-03', '2026-12-06');

    expect(array_map(fn ($d) => $d->toDateString(), $nights))->toBe(['2026-12-03', '2026-12-04', '2026-12-05'])
        ->and($this->calc->nightsBetween('2026-12-03', '2026-12-03'))->toBe([]);
});

test('Friday and Saturday nights use the weekend rent', function () {
    // Thu 3 Dec → Mon 7 Dec 2026: Thu, Fri, Sat, Sun nights
    $nights = $this->calc->suggest($this->room, '2026-12-03', '2026-12-07');

    expect(array_column($nights, 'rent'))->toBe([2000, 2500, 2500, 2000])
        ->and(array_column($nights, 'is_weekend'))->toBe([false, true, true, false])
        ->and(RentCalculator::sum($nights))->toBe(9000);
});

test('checking out on Friday does not charge a Friday night', function () {
    // Wed 2 → Fri 4: Wed and Thu nights only
    expect(array_column($this->calc->suggest($this->room, '2026-12-02', '2026-12-04'), 'rent'))->toBe([2000, 2000]);
});

test('a Saturday-to-Sunday stay is one weekend night', function () {
    expect(array_column($this->calc->suggest($this->room, '2026-12-05', '2026-12-06'), 'rent'))->toBe([2500]);
});

test('weekend days come from settings', function () {
    Setting::set('weekend_days', [6, 7]); // Sat + Sun

    $nights = (new RentCalculator)->suggest($this->room, '2026-12-04', '2026-12-07'); // Fri, Sat, Sun

    expect(array_column($nights, 'rent'))->toBe([2000, 2500, 2500]);
});

test('custom per-night rent overrides every night', function () {
    $nights = $this->calc->perNight($this->room, '2026-12-03', '2026-12-06', 1800);

    expect(array_column($nights, 'rent'))->toBe([1800, 1800, 1800])
        ->and(array_unique(array_column($nights, 'is_custom')))->toBe([true])
        ->and(array_column($nights, 'is_weekend'))->toBe([false, true, true]);
});

test('custom flat total is split into whole taka and adds up exactly', function (int $total, array $expected) {
    $nights = $this->calc->flatTotal($this->room, '2026-12-03', '2026-12-06', $total);

    expect(array_column($nights, 'rent'))->toBe($expected)
        ->and(RentCalculator::sum($nights))->toBe($total);
})->with([
    'divides evenly' => [6000, [2000, 2000, 2000]],
    'remainder to last nights' => [5000, [1666, 1667, 1667]],
    'one taka remainder' => [4501, [1500, 1500, 1501]],
    'free stay' => [0, [0, 0, 0]],
]);

test('forMode dispatches on the form rent mode', function () {
    expect(RentCalculator::sum($this->calc->forMode($this->room, '2026-12-03', '2026-12-05', 'auto')))->toBe(4500)
        ->and(RentCalculator::sum($this->calc->forMode($this->room, '2026-12-03', '2026-12-05', 'per_night', 1000)))->toBe(2000)
        ->and(RentCalculator::sum($this->calc->forMode($this->room, '2026-12-03', '2026-12-05', 'total', 3333)))->toBe(3333);
});
