<?php

use App\Exceptions\BookingConflictException;
use App\Models\Booking;
use App\Models\Room;
use App\Models\User;
use App\Services\BookingService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/** A second, independent connection to the test database (like a second staff member's request). */
function secondConnection(): PDO
{
    $c = config('database.connections.mariadb_testing');
    $pdo = new PDO("mysql:host={$c['host']};port={$c['port']};dbname={$c['database']}", $c['username'], $c['password']);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    return $pdo;
}

beforeEach(function () {
    $this->service = app(BookingService::class);
    $this->user = User::factory()->staff()->create();
    $this->actingAs($this->user);
    $this->room = Room::factory()->create(['number' => '101', 'general_rent' => 2000, 'weekend_rent' => 2500]);
});

test('overlapping booking is refused on MariaDB; checkout day = next check-in is allowed', function () {
    $this->service->create(bookingData(['check_in' => '2026-12-10', 'check_out' => '2026-12-13'], $this->room->id), $this->user);

    expect(fn () => $this->service->create(bookingData(['check_in' => '2026-12-12', 'check_out' => '2026-12-14'], $this->room->id), $this->user))
        ->toThrow(BookingConflictException::class);

    $next = $this->service->create(bookingData(['check_in' => '2026-12-13', 'check_out' => '2026-12-14'], $this->room->id), $this->user);

    expect($next->exists)->toBeTrue()->and(Booking::count())->toBe(2);
});

test('editing excludes the booking itself on MariaDB', function () {
    $b = $this->service->create(bookingData(['check_in' => '2026-12-10', 'check_out' => '2026-12-12'], $this->room->id), $this->user);

    $this->service->update($b, bookingData(['check_in' => '2026-12-09', 'check_out' => '2026-12-12'], $this->room->id), $this->user);

    expect($b->fresh()->nights()->count())->toBe(3);
});

test('the service locks room rows: it waits while another connection holds the room', function () {
    // The other connection holds a SHARED lock on the room. Plain reads, inserts and the FK checks on
    // booking_rooms are compatible with it, so ONLY an explicit SELECT ... FOR UPDATE has to wait.
    // (With an exclusive lock here the FK check alone would block, and the test would pass even without
    // lockForUpdate() in the service — verified by removing it.)
    $other = secondConnection();
    $other->beginTransaction();
    $other->query("SELECT id FROM rooms WHERE id = {$this->room->id} LOCK IN SHARE MODE")->fetchAll();

    DB::statement('SET SESSION innodb_lock_wait_timeout = 1');

    try {
        $this->service->create(bookingData([], $this->room->id), $this->user);
        $this->fail('Expected the booking to wait for the room lock');
    } catch (QueryException $e) {
        expect($e->getMessage())->toContain('Lock wait timeout');
    } finally {
        $other->rollBack();
        DB::statement('SET SESSION innodb_lock_wait_timeout = 50');
    }

    expect(Booking::count())->toBe(0);
});

test('a booking committed by another connection is seen after taking the lock', function () {
    // Simulate a colleague who booked the room and committed just before us.
    $other = secondConnection();
    $other->beginTransaction();
    $other->exec("INSERT INTO guests (name, phone, created_at, updated_at) VALUES ('Other', '01900000000', NOW(), NOW())");
    $guestId = $other->lastInsertId();
    $other->exec("INSERT INTO bookings (booking_no, guest_id, check_in, check_out, adults, children, source, status, created_at, updated_at)
                  VALUES ('HB-99999', {$guestId}, '2026-12-10', '2026-12-12', 1, 0, 'phone', 'confirmed', NOW(), NOW())");
    $bookingId = $other->lastInsertId();
    $other->exec("INSERT INTO booking_rooms (booking_id, room_id, created_at, updated_at) VALUES ({$bookingId}, {$this->room->id}, NOW(), NOW())");
    $other->commit();

    expect(fn () => $this->service->create(bookingData(['check_in' => '2026-12-11', 'check_out' => '2026-12-12'], $this->room->id), $this->user))
        ->toThrow(BookingConflictException::class);
});

test('the DB guard turns a sneaked-in duplicate night into a conflict, not a crash', function () {
    // Another process inserted an active night for this room WITHOUT a bookings row overlap (bypassing the app).
    $ghost = Booking::factory()->dates('2026-01-01', '2026-01-02')->create();
    $br = $ghost->bookingRooms()->create(['room_id' => $this->room->id]);
    DB::table('booking_nights')->insert(['booking_room_id' => $br->id, 'room_id' => $this->room->id, 'night_date' => '2026-12-10', 'rent' => 1, 'active_flag' => 1]);

    expect(fn () => $this->service->create(bookingData(['check_in' => '2026-12-10', 'check_out' => '2026-12-11'], $this->room->id), $this->user))
        ->toThrow(BookingConflictException::class);

    expect(Booking::count())->toBe(1); // the failed booking was rolled back
});

test('restore conflict on MariaDB', function () {
    $old = $this->service->create(bookingData([], $this->room->id), $this->user);
    $this->service->cancel($old, $this->user);
    $this->service->create(bookingData([], $this->room->id), $this->user);

    expect(fn () => $this->service->restore($old->fresh(), $this->user))->toThrow(BookingConflictException::class);
});
