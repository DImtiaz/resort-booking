<?php

namespace Database\Factories;

use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Guest;
use App\Models\Room;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Creates the booking row only. Use ->forRoom($room) to also attach a room
 * with per-night rents (general / weekend rate, Fri & Sat nights by default).
 *
 * @extends Factory<Booking>
 */
class BookingFactory extends Factory
{
    public function definition(): array
    {
        $checkIn = CarbonImmutable::today()->addDays(fake()->numberBetween(1, 30));

        return [
            'booking_no' => fake()->unique()->numerify('HB-T####'),
            'guest_id' => Guest::factory(),
            'check_in' => $checkIn,
            'check_out' => $checkIn->addDays(fake()->numberBetween(1, 3)),
            'adults' => fake()->numberBetween(1, 3),
            'children' => fake()->numberBetween(0, 2),
            'source' => BookingSource::Phone,
            'status' => BookingStatus::Confirmed,
            'notes' => null,
        ];
    }

    public function cancelled(): static
    {
        return $this->state(fn () => ['status' => BookingStatus::Cancelled, 'cancelled_at' => now()]);
    }

    public function dates(string $checkIn, string $checkOut): static
    {
        return $this->state(fn () => ['check_in' => $checkIn, 'check_out' => $checkOut]);
    }

    /** Attach a room and create one booking_nights row per night. */
    public function forRoom(Room $room, ?int $rentPerNight = null): static
    {
        return $this->afterCreating(function (Booking $booking) use ($room, $rentPerNight) {
            $bookingRoom = $booking->bookingRooms()->create(['room_id' => $room->id]);

            for ($date = $booking->check_in; $date->lt($booking->check_out); $date = $date->addDay()) {
                $isWeekend = in_array($date->dayOfWeekIso, [5, 6], true);
                $bookingRoom->nights()->create([
                    'night_date' => $date->toDateString(),
                    'rent' => $rentPerNight ?? ($isWeekend ? $room->weekend_rent : $room->general_rent),
                    'is_weekend' => $isWeekend,
                    'is_custom' => $rentPerNight !== null,
                ]);
            }
        });
    }
}
