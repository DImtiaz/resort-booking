<?php

use App\Enums\BookingStatus;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\BookingNight;
use App\Models\Payment;
use App\Models\Room;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;

test('nights copy room_id and are active for confirmed bookings', function () {
    $room = Room::factory()->create();
    Booking::factory()->dates('2026-12-01', '2026-12-03')->forRoom($room)->create();

    expect(BookingNight::query()->pluck('room_id')->unique()->all())->toBe([$room->id])
        ->and(BookingNight::query()->pluck('active_flag')->unique()->all())->toBe([1]);
});

test('nights of a booking created as cancelled are inactive', function () {
    Booking::factory()->cancelled()->forRoom(Room::factory()->create())->create();

    expect(BookingNight::query()->whereNotNull('active_flag')->count())->toBe(0);
});

test('cancelling clears active_flag and confirming again restores it', function () {
    $booking = Booking::factory()->forRoom(Room::factory()->create())->create();

    $booking->update(['status' => BookingStatus::Cancelled]);
    expect(BookingNight::query()->whereNotNull('active_flag')->count())->toBe(0);

    $booking->update(['status' => BookingStatus::Confirmed]);
    expect(BookingNight::query()->where('active_flag', 1)->count())->toBe($booking->nightCount());
});

test('a cancelled booking frees the room and cannot be restored once re-booked', function () {
    $room = Room::factory()->create();
    $old = Booking::factory()->dates('2026-12-01', '2026-12-03')->forRoom($room)->create();
    $old->update(['status' => BookingStatus::Cancelled]);

    Booking::factory()->dates('2026-12-02', '2026-12-04')->forRoom($room)->create();

    expect(fn () => $old->update(['status' => BookingStatus::Confirmed]))
        ->toThrow(UniqueConstraintViolationException::class);
});

test('moving a booking room to another room moves its nights too', function () {
    $booking = Booking::factory()->forRoom(Room::factory()->create())->create();
    $other = Room::factory()->create();

    $booking->bookingRooms()->first()->update(['room_id' => $other->id]);

    expect(BookingNight::query()->pluck('room_id')->unique()->all())->toBe([$other->id]);
});

test('deleting a booking hard-deletes it and keeps a snapshot in the activity log', function () {
    $owner = User::factory()->owner()->create();
    $room = Room::factory()->create(['number' => '101', 'general_rent' => 2000, 'weekend_rent' => 2500]);
    $booking = Booking::factory()->dates('2026-11-23', '2026-11-25')->forRoom($room)->create();
    $booking->persons()->create(['name' => 'Karim']);
    Payment::factory()->for($booking)->create(['amount' => 1500]);

    $this->actingAs($owner);
    $booking->delete();

    $log = ActivityLog::query()->sole();
    $before = $log->changes['before'];

    expect(Booking::query()->find($booking->id))->toBeNull()
        ->and($log->action)->toBe('deleted')
        ->and($log->user_id)->toBe($owner->id)
        ->and($log->subject_id)->toBe($booking->id)
        ->and($before['booking']['booking_no'])->toBe($booking->booking_no)
        ->and($before['guest']['phone'])->toBe($booking->guest->phone)
        ->and($before['rooms'][0]['room'])->toBe('101')
        ->and($before['rooms'][0]['nights'])->toHaveCount(2)
        ->and($before['persons'][0]['name'])->toBe('Karim')
        ->and($before['payments'][0]['amount'])->toBe(1500)
        ->and($before['total'])->toBe(4000)
        ->and($before['paid'])->toBe(1500);
});
