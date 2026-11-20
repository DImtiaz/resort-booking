<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\BookingNight;
use App\Models\Room;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Builds the room × date grid for the availability screen.
 *
 * For each room, the visible days are turned into "segments": a free day, or a run of consecutive
 * nights of the same booking (drawn as one block with the guest's name).
 */
class AvailabilityService
{
    public function __construct(private BookingService $bookings, private RentCalculator $rents) {}

    /** @return list<CarbonImmutable> */
    public function days(CarbonImmutable $start, int $count): array
    {
        return array_map(fn ($i) => $start->addDays($i), range(0, $count - 1));
    }

    /**
     * @return Collection<int, object{room: Room, segments: list<array{type: string, date: string, span: int, booking?: Booking}>}>
     */
    public function grid(CarbonImmutable $start, int $count): Collection
    {
        $end = $start->addDays($count); // exclusive

        // One query for every active night in the window.
        $nights = BookingNight::query()
            ->where('active_flag', 1)
            ->where('night_date', '>=', $start->toDateString())
            ->where('night_date', '<', $end->toDateString())
            ->with('bookingRoom.booking.guest')
            ->get()
            ->groupBy('room_id')
            ->map(fn ($roomNights) => $roomNights->keyBy(fn (BookingNight $n) => $n->night_date->toDateString()));

        // Active rooms, plus disabled rooms that still have bookings in the window.
        $rooms = Room::query()->with('roomType')
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $nights->keys()))
            ->ordered()->get();

        return $rooms->map(function (Room $room) use ($nights, $start, $count) {
            $byDate = $nights->get($room->id, collect());
            $segments = [];

            foreach ($this->days($start, $count) as $day) {
                $date = $day->toDateString();
                $night = $byDate->get($date);
                $last = $segments ? count($segments) - 1 : null;

                if (! $night) {
                    $segments[] = ['type' => 'free', 'date' => $date, 'span' => 1];
                } elseif ($last !== null && $segments[$last]['type'] === 'booked'
                    && $segments[$last]['booking']->id === $night->bookingRoom->booking_id) {
                    $segments[$last]['span']++;
                } else {
                    $segments[] = ['type' => 'booked', 'date' => $date, 'span' => 1, 'booking' => $night->bookingRoom->booking];
                }
            }

            return (object) ['room' => $room, 'segments' => $segments];
        });
    }

    /**
     * Rooms free for the whole stay [from, to), with the standard rent for that stay.
     *
     * @return Collection<int, object{room: Room, total: int}>
     */
    public function freeRooms(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        $booked = $this->bookings->bookedRoomIds($from, $to);

        return Room::query()->with('roomType')->active()->whereNotIn('id', $booked)->ordered()->get()
            ->map(fn (Room $room) => (object) [
                'room' => $room,
                'total' => RentCalculator::sum($this->rents->suggest($room, $from, $to)),
            ]);
    }
}
