<?php

use App\Models\Booking;
use App\Models\Room;
use Illuminate\Support\Facades\DB;

test('runs on MariaDB', function () {
    expect(DB::connection()->getDriverName())->toBe('mariadb')
        ->and(DB::connection()->getDatabaseName())->toEndWith('_test');
});

test('overlap rule on MariaDB, including checkout day = next check-in', function () {
    Booking::factory()->dates('2026-12-10', '2026-12-13')->forRoom(Room::factory()->create())->create();

    expect(Booking::query()->active()->overlapping('2026-12-13', '2026-12-15')->exists())->toBeFalse()
        ->and(Booking::query()->active()->overlapping('2026-12-08', '2026-12-10')->exists())->toBeFalse()
        ->and(Booking::query()->active()->overlapping('2026-12-12', '2026-12-14')->exists())->toBeTrue();
});

test('room rows can be locked for update inside a transaction', function () {
    $room = Room::factory()->create();

    $locked = DB::transaction(fn () => Room::query()->whereKey($room->id)->lockForUpdate()->first());

    expect($locked->is($room))->toBeTrue();
});
