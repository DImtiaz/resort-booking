<?php

use App\Models\Booking;

/*
 * Existing booking: 2026-12-10 → 2026-12-13 (nights of 10, 11, 12).
 * Overlap rule: existing.check_in < new.check_out AND existing.check_out > new.check_in.
 */
beforeEach(function () {
    Booking::factory()->dates('2026-12-10', '2026-12-13')->create();
});

dataset('ranges', [
    'ends on existing check-in (allowed)' => ['2026-12-08', '2026-12-10', false],
    'starts on existing check-out (allowed)' => ['2026-12-13', '2026-12-15', false],
    'completely before' => ['2026-12-01', '2026-12-05', false],
    'overlaps start' => ['2026-12-09', '2026-12-11', true],
    'overlaps end' => ['2026-12-12', '2026-12-14', true],
    'inside' => ['2026-12-11', '2026-12-12', true],
    'surrounds' => ['2026-12-05', '2026-12-20', true],
    'identical' => ['2026-12-10', '2026-12-13', true],
]);

test('overlapping scope', function (string $from, string $to, bool $overlaps) {
    expect(Booking::query()->overlapping($from, $to)->exists())->toBe($overlaps);
})->with('ranges');

test('active scope ignores cancelled bookings', function () {
    Booking::factory()->cancelled()->dates('2026-12-20', '2026-12-22')->create();

    expect(Booking::query()->active()->overlapping('2026-12-20', '2026-12-21')->exists())->toBeFalse()
        ->and(Booking::query()->overlapping('2026-12-20', '2026-12-21')->exists())->toBeTrue();
});

test('next booking number increments and is padded', function () {
    Booking::factory()->create(['booking_no' => 'HB-00041']);

    expect(Booking::nextNumber())->toBe('HB-00042');
});
