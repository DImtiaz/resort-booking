<?php

use App\Models\Booking;
use App\Models\Payment;
use App\Models\Room;
use App\Services\ReportService;
use App\Support\ReportPeriod;

test('report numbers on MariaDB match the definitions', function () {
    $r1 = Room::factory()->create(['general_rent' => 2000, 'weekend_rent' => 2500]);
    $r2 = Room::factory()->create(['general_rent' => 3000, 'weekend_rent' => 3500]);
    $a = Booking::factory()->dates('2026-12-14', '2026-12-16')->forRoom($r1)->create();
    $b = Booking::factory()->dates('2026-12-15', '2026-12-17')->forRoom($r2)->create();
    Booking::factory()->cancelled()->dates('2026-12-14', '2026-12-20')->forRoom($r2)->create();
    Payment::factory()->for($a)->create(['amount' => 1000, 'method' => 'cash', 'paid_on' => '2026-12-14']);
    Payment::factory()->for($b)->create(['amount' => 6000, 'method' => 'bkash', 'paid_on' => '2026-12-15']);

    $p = ReportPeriod::fromInput('custom', null, null, '2026-12-14', '2026-12-17');
    $s = app(ReportService::class)->summary($p);
    $m = app(ReportService::class)->moneyFor($p);

    expect($s['nights_sold'])->toBe(4)
        ->and($s['occupancy'])->toBe(50.0)
        ->and($s['daily']->pluck('occupied')->values()->all())->toBe([1, 2, 1, 0])
        ->and($s['daily']->pluck('departures')->values()->all())->toBe([0, 0, 1, 1])
        ->and($m['revenue'])->toBe(10000)
        ->and($m['revenue_by_day'])->toBe(['2026-12-14' => 2000, '2026-12-15' => 5000, '2026-12-16' => 3000])
        ->and($m['payments_by_method'])->toEqualCanonicalizing(['cash' => 1000, 'bkash' => 6000])
        ->and($m['outstanding'])->toBe(3000);
});
