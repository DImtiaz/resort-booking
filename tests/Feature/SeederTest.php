<?php

use App\Enums\Role;
use App\Models\Booking;
use App\Models\Room;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;

test('database seeder creates users, rooms and ~100 non-overlapping demo bookings', function () {
    $this->seed(DatabaseSeeder::class);

    expect(User::query()->where('email', 'owner@hotel.local')->first()->role)->toBe(Role::Owner)
        ->and(User::query()->where('email', 'staff@hotel.local')->first()->role)->toBe(Role::Staff)
        ->and(Room::count())->toBe(10)
        ->and(Booking::count())->toBe(100);

    foreach (Room::all() as $room) {
        $stays = $room->bookings()->active()->orderBy('check_in')->get();
        for ($i = 1; $i < $stays->count(); $i++) {
            expect($stays[$i]->check_in->gte($stays[$i - 1]->check_out))->toBeTrue("Room {$room->number} is double booked");
        }
    }
});
