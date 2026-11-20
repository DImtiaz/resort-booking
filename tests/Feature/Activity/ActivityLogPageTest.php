<?php

use App\Models\ActivityLog;
use App\Models\Room;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\BookingService;
use Livewire\Livewire;

test('only the owner can open the activity log', function () {
    $this->actingAs(User::factory()->staff()->create())->get(route('activity-log'))->assertForbidden();
    $this->actingAs(User::factory()->owner()->create())->get(route('activity-log'))->assertOk();
});

test('it lists who did what and can be filtered', function () {
    $owner = User::factory()->owner()->create(['name' => 'Boss', 'locale' => 'en']);
    $staff = User::factory()->staff()->create(['name' => 'Rafiq']);
    $room = Room::factory()->create();

    $this->actingAs($staff);
    $booking = app(BookingService::class)->create(bookingData([], $room->id), $staff);
    app(BookingService::class)->cancel($booking, $staff);

    $this->actingAs($owner);
    $room->update(['general_rent' => 9999]);
    ActivityLogger::log('updated', $room, "Room {$room->number}", ['general_rent' => 1], ['general_rent' => 9999]);

    $this->get(route('activity-log'))->assertOk()
        ->assertSee('Rafiq')->assertSee('cancelled')->assertSee($booking->booking_no)->assertSee('9999');

    $types = fn (array $filters) => Livewire::test('pages::activity-log.index')->set($filters)->instance()->logs->pluck('subject_type')->unique()->values()->all();

    expect($types(['type' => 'room']))->toBe(['room'])
        ->and($types(['user' => (string) $staff->id]))->toBe(['booking'])
        ->and(Livewire::test('pages::activity-log.index')->set('from', '2000-01-01')->set('to', '2000-01-02')->instance()->logs->total())->toBe(0);
});

test('a deleted booking keeps its snapshot in the log', function () {
    $owner = User::factory()->owner()->create(['locale' => 'en']);
    $this->actingAs($owner);
    $booking = app(BookingService::class)->create(bookingData(['guest' => ['name' => 'Snapshot Guest', 'phone' => '01700000001']], Room::factory()->create()->id), $owner);
    app(BookingService::class)->delete($booking);

    $log = ActivityLog::query()->where('action', 'deleted')->sole();

    expect($log->booking_id)->toBe($booking->id);
    $this->get(route('activity-log'))->assertSee('Snapshot Guest');
});
