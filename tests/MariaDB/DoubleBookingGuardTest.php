<?php

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\BookingNight;
use App\Models\Room;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/** Insert a raw night row, bypassing all model logic, as a buggy code path would. */
function insertNight(int $bookingRoomId, int $roomId, string $date, ?int $activeFlag): void
{
    DB::table('booking_nights')->insert([
        'booking_room_id' => $bookingRoomId,
        'room_id' => $roomId,
        'night_date' => $date,
        'rent' => 2000,
        'active_flag' => $activeFlag,
    ]);
}

test('the database rejects a second active night for the same room and date', function () {
    $room = Room::factory()->create();
    Booking::factory()->dates('2026-12-10', '2026-12-12')->forRoom($room)->create();

    $other = Booking::factory()->dates('2026-12-11', '2026-12-12')->create();
    $otherRoom = $other->bookingRooms()->create(['room_id' => $room->id]);

    expect(fn () => insertNight($otherRoom->id, $room->id, '2026-12-11', 1))
        ->toThrow(UniqueConstraintViolationException::class);
});

test('cancelled (NULL) nights do not block the same room and date', function () {
    $room = Room::factory()->create();
    $first = Booking::factory()->dates('2026-12-10', '2026-12-12')->forRoom($room)->create();
    $first->update(['status' => BookingStatus::Cancelled]);

    $second = Booking::factory()->dates('2026-12-10', '2026-12-12')->forRoom($room)->create();
    $third = Booking::factory()->cancelled()->dates('2026-12-10', '2026-12-12')->forRoom($room)->create();

    expect(BookingNight::query()->where('room_id', $room->id)->where('night_date', '2026-12-10')->count())->toBe(3)
        ->and(BookingNight::query()->where('room_id', $room->id)->where('night_date', '2026-12-10')->where('active_flag', 1)->count())->toBe(1);
});

test('checkout day can be the next guest check-in day at DB level', function () {
    $room = Room::factory()->create();
    Booking::factory()->dates('2026-12-10', '2026-12-12')->forRoom($room)->create();

    Booking::factory()->dates('2026-12-12', '2026-12-14')->forRoom($room)->create();

    expect(BookingNight::query()->where('room_id', $room->id)->where('active_flag', 1)->count())->toBe(4);
});

test('restoring a cancelled booking fails at DB level if the room was re-booked', function () {
    $room = Room::factory()->create();
    $old = Booking::factory()->dates('2026-12-10', '2026-12-12')->forRoom($room)->create();
    $old->update(['status' => BookingStatus::Cancelled]);
    Booking::factory()->dates('2026-12-11', '2026-12-13')->forRoom($room)->create();

    expect(fn () => $old->update(['status' => BookingStatus::Confirmed]))
        ->toThrow(UniqueConstraintViolationException::class);
});
