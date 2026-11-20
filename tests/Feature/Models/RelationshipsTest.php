<?php

use App\Enums\BookingStatus;
use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\Guest;
use App\Models\Payment;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;

test('room type has many rooms and room belongs to type', function () {
    $type = RoomType::factory()->create();
    $rooms = Room::factory()->count(2)->for($type)->create();

    expect($type->rooms)->toHaveCount(2)
        ->and($rooms->first()->roomType->is($type))->toBeTrue();
});

test('booking links guest, rooms, nights, persons, photos and payments', function () {
    $staff = User::factory()->staff()->create();
    $guest = Guest::factory()->create();
    $roomA = Room::factory()->create(['general_rent' => 2000, 'weekend_rent' => 2500]);
    $roomB = Room::factory()->create(['general_rent' => 3000, 'weekend_rent' => 3500]);

    // Mon 2026-11-23 → Wed 2026-11-25 = 2 weekday nights
    $booking = Booking::factory()
        ->for($guest)
        ->dates('2026-11-23', '2026-11-25')
        ->forRoom($roomA)
        ->forRoom($roomB)
        ->create(['created_by' => $staff->id]);

    $booking->persons()->create(['name' => 'Karim', 'age' => 30]);
    $booking->photos()->create(['path' => 'guest-photos/x.jpg', 'uploaded_by' => $staff->id]);
    Payment::factory()->for($booking)->create(['received_by' => $staff->id, 'amount' => 1000]);

    $booking->refresh();

    expect($booking->guest->is($guest))->toBeTrue()
        ->and($guest->bookings)->toHaveCount(1)
        ->and($booking->creator->is($staff))->toBeTrue()
        ->and($booking->rooms->pluck('id')->all())->toEqualCanonicalizing([$roomA->id, $roomB->id])
        ->and($booking->bookingRooms)->toHaveCount(2)
        ->and($booking->nights)->toHaveCount(4)
        ->and($booking->persons->first()->name)->toBe('Karim')
        ->and($booking->photos->first()->uploader->is($staff))->toBeTrue()
        ->and($booking->payments->first()->receiver->is($staff))->toBeTrue()
        ->and($staff->createdBookings)->toHaveCount(1)
        ->and($staff->receivedPayments)->toHaveCount(1)
        ->and($roomA->bookings)->toHaveCount(1);
});

test('booking total, paid and due', function () {
    $room = Room::factory()->create(['general_rent' => 2000, 'weekend_rent' => 2500]);

    // Thu 2026-11-26 → Sun 2026-11-29: Thu (2000) + Fri (2500) + Sat (2500)
    $booking = Booking::factory()->dates('2026-11-26', '2026-11-29')->forRoom($room)->create();
    Payment::factory()->for($booking)->create(['amount' => 3000]);
    Payment::factory()->for($booking)->create(['amount' => 1000]);

    expect($booking->nightCount())->toBe(3)
        ->and($booking->totalAmount())->toBe(7000)
        ->and($booking->paidAmount())->toBe(4000)
        ->and($booking->dueAmount())->toBe(3000);
});

test('dates are stored without a time part', function () {
    $booking = Booking::factory()->dates('2026-12-01', '2026-12-03')->create();

    expect(DB::table('bookings')->where('id', $booking->id)->value('check_out'))->toBe('2026-12-03')
        ->and($booking->fresh()->check_in->toDateString())->toBe('2026-12-01');
});

test('deleting a booking removes its rooms, nights, persons and payments', function () {
    $booking = Booking::factory()->forRoom(Room::factory()->create())->create();
    $booking->persons()->create(['name' => 'A']);
    Payment::factory()->for($booking)->create();

    $booking->delete();

    expect(DB::table('booking_rooms')->count())->toBe(0)
        ->and(DB::table('booking_nights')->count())->toBe(0)
        ->and(DB::table('booking_persons')->count())->toBe(0)
        ->and(DB::table('payments')->count())->toBe(0);
});

test('user role helpers and casts', function () {
    $owner = User::factory()->owner()->create();
    $staff = User::factory()->create();

    expect($owner->role)->toBe(Role::Owner)
        ->and($owner->isOwner())->toBeTrue()
        ->and($staff->isStaff())->toBeTrue()
        ->and($staff->locale)->toBe('bn');
});

test('booking status is cast to enum', function () {
    expect(Booking::factory()->cancelled()->create()->status)->toBe(BookingStatus::Cancelled);
});

test('activity log stores changes as array', function () {
    $log = ActivityLog::query()->create([
        'action' => 'updated', 'subject_type' => 'room', 'subject_id' => 1,
        'description' => 'Room 101', 'changes' => ['before' => ['rent' => 1], 'after' => ['rent' => 2]],
    ]);

    expect($log->fresh()->changes['after']['rent'])->toBe(2);
});
