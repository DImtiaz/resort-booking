<?php

use App\Models\Booking;
use App\Models\Payment;
use App\Models\Room;
use App\Services\ReportService;
use App\Support\ReportPeriod;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->r1 = Room::factory()->create(['general_rent' => 2000, 'weekend_rent' => 2500]);
    $this->r2 = Room::factory()->create(['general_rent' => 3000, 'weekend_rent' => 3500]);
    $this->service = app(ReportService::class);

    // Mon 14 → Wed 16 Dec 2026, r1: 2 nights × 2000
    $this->a = Booking::factory()->dates('2026-12-14', '2026-12-16')->forRoom($this->r1)->create(['adults' => 2, 'children' => 1]);
    // Tue 15 → Thu 17, r2: 2 nights × 3000
    $this->b = Booking::factory()->dates('2026-12-15', '2026-12-17')->forRoom($this->r2)->create(['adults' => 1, 'children' => 0]);
    // Cancelled: never counted
    Booking::factory()->cancelled()->dates('2026-12-14', '2026-12-20')->forRoom($this->r2)->create();

    Payment::factory()->for($this->a)->create(['amount' => 1000, 'method' => 'cash', 'paid_on' => '2026-12-14']);
    Payment::factory()->for($this->b)->create(['amount' => 6000, 'method' => 'bkash', 'paid_on' => '2026-12-15']);
    Payment::factory()->for($this->b)->create(['amount' => 500, 'method' => 'cash', 'paid_on' => '2026-12-20']); // outside range
});

test('daily report counts nights, occupancy and arrivals for one date', function () {
    $s = $this->service->summary(ReportPeriod::fromInput('daily', '2026-12-15'));

    expect($s['nights_sold'])->toBe(2)            // r1 and r2 both occupied on the 15th
        ->and($s['occupancy'])->toBe(100.0)       // 2 / (2 rooms × 1 day)
        ->and($s['bookings']->pluck('id')->all())->toBe([$this->a->id, $this->b->id])
        ->and($s['guests'])->toBe(4)
        ->and($s['arrivals'])->toBe(1)
        ->and($s['departures'])->toBe(0);
});

test('custom range report and day-by-day rows', function () {
    $s = $this->service->summary(ReportPeriod::fromInput('custom', null, null, '2026-12-14', '2026-12-17'));

    expect($s['nights_sold'])->toBe(4)
        ->and($s['occupancy'])->toBe(50.0)        // 4 / (2 × 4)
        ->and($s['departures'])->toBe(2)          // 16th and 17th
        ->and($s['daily']->pluck('occupied')->values()->all())->toBe([1, 2, 1, 0])
        ->and($s['daily']->pluck('arrivals')->values()->all())->toBe([1, 1, 0, 0]);
});

test('money: revenue by booked nights, payments by method, outstanding dues', function () {
    $m = $this->service->moneyFor(ReportPeriod::fromInput('custom', null, null, '2026-12-14', '2026-12-17'));

    expect($m['revenue'])->toBe(4000 + 6000)
        ->and($m['payments_by_method'])->toEqualCanonicalizing(['cash' => 1000, 'bkash' => 6000])
        ->and($m['payments_total'])->toBe(7000)
        ->and($m['outstanding'])->toBe(3000)      // a: 4000 − 1000; b fully paid
        ->and($m['revenue_by_day'])->toBe(['2026-12-14' => 2000, '2026-12-15' => 5000, '2026-12-16' => 3000]);
});

test('monthly period covers the whole month and only counts nights inside it', function () {
    Booking::factory()->dates('2026-11-30', '2026-12-02')->forRoom($this->r1)->create(); // 1 night in Nov, 1 in Dec
    $p = ReportPeriod::fromInput('monthly', null, '2026-12');

    expect($p->from->toDateString())->toBe('2026-12-01')
        ->and($p->to->toDateString())->toBe('2026-12-31')
        ->and($p->days())->toBe(31)
        ->and($this->service->summary($p)['nights_sold'])->toBe(5)
        ->and($this->service->moneyFor($p)['revenue'])->toBe(10000 + 2000);
});

test('future bookings are not counted as outstanding', function () {
    expect($this->service->outstanding(CarbonImmutable::parse('2026-12-14')))->toBe(3000)  // only a has started
        ->and($this->service->outstanding(CarbonImmutable::parse('2026-12-13')))->toBe(0);
});

test('dashboard today numbers', function () {
    $today = $this->service->today(CarbonImmutable::parse('2026-12-15'));

    expect($today['arrivals']->pluck('id')->all())->toBe([$this->b->id])
        ->and($today['departures'])->toHaveCount(0)
        ->and($today['staying']->pluck('id')->all())->toBe([$this->a->id])
        ->and($today['occupied_count'])->toBe(2)
        ->and($today['free_rooms'])->toHaveCount(0);

    $money = $this->service->todayMoney(CarbonImmutable::parse('2026-12-15'));
    expect($money['collected_today'])->toBe(6000)
        ->and($money['month_revenue'])->toBe(10000)
        ->and($money['outstanding'])->toBe(3000);
});
