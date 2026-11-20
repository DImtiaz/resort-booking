<?php

namespace Database\Seeders;

use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Enums\PaymentMethod;
use App\Models\Booking;
use App\Models\Guest;
use App\Models\Room;
use App\Models\Setting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * ~100 bookings spread over the past and next 2 months, with payments,
 * for trying out the calendar and reports. Never double-books a room.
 */
class DemoBookingSeeder extends Seeder
{
    private const TARGET = 100;

    public function run(): void
    {
        fake()->seed(2026);

        $rooms = Room::query()->active()->get();
        $users = User::query()->get();
        $weekendDays = Setting::weekendDays();
        $guests = Guest::factory()->count(70)->create();
        $today = CarbonImmutable::today();

        $created = 0;
        for ($attempt = 0; $created < self::TARGET && $attempt < 5000; $attempt++) {
            $checkIn = $today->addDays(fake()->numberBetween(-60, 58));
            $checkOut = $checkIn->addDays(fake()->randomElement([1, 1, 2, 2, 2, 3, 3, 4, 5]));

            // Mostly single rooms; sometimes a group takes two rooms.
            $wanted = $rooms->random(fake()->boolean(12) ? 2 : 1);
            if (! $this->allFree($wanted, $checkIn, $checkOut)) {
                continue;
            }

            DB::transaction(function () use ($wanted, $checkIn, $checkOut, $guests, $users, $weekendDays, $today) {
                $cancelled = fake()->boolean(7);
                $booking = Booking::query()->create([
                    'booking_no' => Booking::nextNumber(),
                    'guest_id' => $guests->random()->id,
                    'check_in' => $checkIn,
                    'check_out' => $checkOut,
                    'adults' => fake()->numberBetween(1, 2 * $wanted->count()),
                    'children' => fake()->numberBetween(0, 2),
                    'source' => fake()->randomElement([BookingSource::Phone, BookingSource::Phone, BookingSource::Phone, BookingSource::WalkIn, BookingSource::Agent]),
                    'status' => $cancelled ? BookingStatus::Cancelled : BookingStatus::Confirmed,
                    'cancelled_at' => $cancelled ? now() : null,
                    'created_by' => $users->random()->id,
                    'created_at' => $checkIn->subDays(fake()->numberBetween(1, 20)),
                ]);

                $total = 0;
                foreach ($wanted as $room) {
                    $bookingRoom = $booking->bookingRooms()->create(['room_id' => $room->id]);
                    // Occasionally a negotiated discount (custom rent).
                    $custom = fake()->boolean(15) ? $room->general_rent - 500 : null;

                    for ($d = $checkIn; $d->lt($checkOut); $d = $d->addDay()) {
                        $isWeekend = in_array($d->dayOfWeekIso, $weekendDays, true);
                        $rent = $custom ?? ($isWeekend ? $room->weekend_rent : $room->general_rent);
                        $bookingRoom->nights()->create([
                            'night_date' => $d->toDateString(),
                            'rent' => $rent,
                            'is_weekend' => $isWeekend,
                            'is_custom' => $custom !== null,
                        ]);
                        $total += $rent;
                    }
                }

                foreach (range(1, $booking->adults) as $i) {
                    $booking->persons()->create(['name' => fake()->name(), 'age' => fake()->numberBetween(18, 65)]);
                }

                $this->addPayments($booking, $total, $cancelled, $users, $today);
            });

            $created++;
        }
    }

    /** @param Collection<int, Room> $rooms */
    private function allFree(Collection $rooms, CarbonInterface $from, CarbonInterface $to): bool
    {
        return ! Booking::query()->active()->overlapping($from, $to)
            ->whereHas('rooms', fn ($q) => $q->whereIn('rooms.id', $rooms->pluck('id')))
            ->exists();
    }

    /** @param Collection<int, User> $users */
    private function addPayments(Booking $booking, int $total, bool $cancelled, Collection $users, CarbonInterface $today): void
    {
        $pay = function (int $amount, CarbonInterface $on) use ($booking, $users) {
            $booking->payments()->create([
                'amount' => $amount,
                'method' => fake()->randomElement([PaymentMethod::Cash, PaymentMethod::Cash, PaymentMethod::Bkash, PaymentMethod::Nagad, PaymentMethod::Bank]),
                'paid_on' => $on->min(CarbonImmutable::today()),
                'reference' => null,
                'received_by' => $users->random()->id,
            ]);
        };

        $advanceDate = $booking->created_at->startOfDay();
        $advance = fake()->boolean(60) ? min($total, fake()->randomElement([1000, 1500, 2000])) : 0;

        if ($cancelled) {
            return;  // refunds are handled outside the system
        }
        if ($advance > 0) {
            $pay($advance, $advanceDate);
        }

        // Stays that have already started: most are settled at check-out, some still owe money.
        if ($booking->check_in->lte($today) && $total > $advance && fake()->boolean(85)) {
            $pay($total - $advance, $booking->check_out->min($today));
        }
    }
}
