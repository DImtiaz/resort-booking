<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Exceptions\BookingConflictException;
use App\Models\Booking;
use App\Models\BookingPhoto;
use App\Models\BookingRoom;
use App\Models\Guest;
use App\Models\Room;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * All booking writes go through here.
 *
 * Double-booking protection:
 *  1. Inside a transaction, the requested room rows are locked with SELECT ... FOR UPDATE (sorted by id,
 *     so two requests never deadlock). This is the FIRST read in the transaction: with MariaDB's
 *     REPEATABLE READ, a plain read before the lock would freeze an older snapshot and could miss a
 *     booking another user just committed.
 *  2. While holding the lock, the overlap rule is checked:
 *     existing.check_in < new.check_out AND existing.check_out > new.check_in (cancelled bookings ignored).
 *  3. As a last line of defence the DB refuses a second active night for the same room/date
 *     (UNIQUE room_id, night_date, active_flag); that error is turned into a BookingConflictException.
 *
 * Expected $data (validated by App\Livewire\Forms\BookingForm):
 *  [
 *    'check_in' => 'Y-m-d', 'check_out' => 'Y-m-d', 'adults' => 2, 'children' => 0,
 *    'source' => 'phone', 'notes' => null,
 *    'guest' => ['id' => ?int, 'name' => '...', 'phone' => '...', 'address' => ?, 'id_number' => ?],
 *    'rooms' => [['room_id' => 1, 'rent_mode' => 'auto'|'per_night'|'total', 'amount' => ?int], ...],
 *    'persons' => [['name' => '...', 'age' => ?int, 'id_number' => ?string], ...],
 *  ]
 */
class BookingService
{
    public function __construct(private RentCalculator $rents, private ImageService $images) {}

    public function create(array $data, User $by): Booking
    {
        $booking = $this->transaction(function () use ($data, $by) {
            $rooms = $this->lockAndCheckRooms($data['rooms'], $data['check_in'], $data['check_out']);

            $booking = Booking::query()->create($this->bookingAttributes($data) + [
                'guest_id' => $this->resolveGuest($data['guest'])->id,
                'status' => BookingStatus::Confirmed,
                'created_by' => $by->id,
            ]);

            $this->writeRoomsAndNights($booking, $rooms, $data['rooms']);
            $this->writePersons($booking, $data['persons'] ?? []);

            return $booking;
        });

        ActivityLogger::log('created', $booking, "Booking {$booking->booking_no}", null, $this->summary($booking));

        return $booking;
    }

    public function update(Booking $booking, array $data, User $by): Booking
    {
        $before = $this->summary($booking);
        // Read before the transaction: the room lock must be the transaction's first read.
        $keepRoomIds = $booking->bookingRooms()->pluck('room_id')->all();

        $this->transaction(function () use ($booking, $data, $keepRoomIds) {
            $rooms = $this->lockAndCheckRooms($data['rooms'], $data['check_in'], $data['check_out'], $booking, $keepRoomIds);

            $booking->update($this->bookingAttributes($data) + [
                'guest_id' => $this->resolveGuest($data['guest'])->id,
            ]);

            // Rebuild rooms and nights from the form (payments, photos, persons stay attached to the booking).
            $booking->bookingRooms()->delete();
            $this->writeRoomsAndNights($booking, $rooms, $data['rooms']);

            $booking->persons()->delete();
            $this->writePersons($booking, $data['persons'] ?? []);
        });

        $booking->refresh();
        ActivityLogger::log('updated', $booking, "Booking {$booking->booking_no}", $before, $this->summary($booking));

        return $booking;
    }

    public function cancel(Booking $booking, User $by): void
    {
        $booking->update([
            'status' => BookingStatus::Cancelled,
            'cancelled_at' => now(),
            'cancelled_by' => $by->id,
        ]); // Booking::updated clears active_flag on its nights → rooms are free again

        ActivityLogger::log('cancelled', $booking, "Booking {$booking->booking_no}", ['status' => 'confirmed'], ['status' => 'cancelled']);
    }

    /** Un-cancel. Fails with BookingConflictException if a room was re-booked meanwhile. */
    public function restore(Booking $booking, User $by): void
    {
        // Read before the transaction: the room lock must be the transaction's first read.
        $roomRequests = $booking->bookingRooms()->get()->map(fn (BookingRoom $br) => ['room_id' => $br->room_id])->all();

        $this->transaction(function () use ($booking, $roomRequests) {
            $this->lockAndCheckRooms($roomRequests, $booking->check_in, $booking->check_out, $booking, array_column($roomRequests, 'room_id'));

            $booking->update(['status' => BookingStatus::Confirmed, 'cancelled_at' => null, 'cancelled_by' => null]);
        });

        ActivityLogger::log('restored', $booking, "Booking {$booking->booking_no}", ['status' => 'cancelled'], ['status' => 'confirmed']);
    }

    /** Owner only (checked by BookingPolicy). The model keeps a snapshot in the activity log. */
    public function delete(Booking $booking): void
    {
        $paths = $booking->photos()->pluck('path')->all();

        DB::transaction(fn () => $booking->delete());

        Storage::disk('local')->delete($paths);
    }

    /**
     * @param  list<UploadedFile>  $files
     */
    public function addPhotos(Booking $booking, array $files, User $by): void
    {
        foreach ($files as $file) {
            $booking->photos()->create([
                'path' => $this->images->storeAsJpeg($file, "booking-photos/{$booking->id}"),
                'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                'uploaded_by' => $by->id,
            ]);
        }

        if ($files) {
            ActivityLogger::log('updated', $booking, "Booking {$booking->booking_no}", null, ['photos_added' => count($files)]);
        }
    }

    public function deletePhoto(BookingPhoto $photo): void
    {
        $booking = $photo->booking;
        Storage::disk('local')->delete($photo->path);
        $photo->delete();

        ActivityLogger::log('updated', $booking, "Booking {$booking->booking_no}", null, ['photo_deleted' => $photo->original_name ?? $photo->path]);
    }

    /**
     * Ids of rooms that are occupied by another (non-cancelled) booking in [from, to).
     * Used by the booking form and the free-rooms search. Read-only; no locking.
     *
     * @return list<int>
     */
    public function bookedRoomIds(CarbonImmutable|string $from, CarbonImmutable|string $to, ?Booking $except = null): array
    {
        return BookingRoom::query()
            ->whereHas('booking', fn ($q) => $q->active()->overlapping($from, $to)
                ->when($except, fn ($q) => $q->whereKeyNot($except->id)))
            ->distinct()
            ->pluck('room_id')
            ->all();
    }

    // ---------------------------------------------------------------------------------------------

    /**
     * Lock the requested rooms and make sure they are free (and bookable) for the dates.
     *
     * @param  list<array{room_id:int}>  $roomRequests
     * @param  list<int>  $alreadyInBooking  rooms the booking already had (may stay even if now disabled)
     * @return Collection<int, Room> keyed by id
     */
    private function lockAndCheckRooms(array $roomRequests, $checkIn, $checkOut, ?Booking $except = null, array $alreadyInBooking = []): Collection
    {
        if (CarbonImmutable::parse($checkOut)->lte(CarbonImmutable::parse($checkIn)) || $roomRequests === []) {
            throw new \InvalidArgumentException('A booking needs at least one room and one night.');
        }

        $ids = collect($roomRequests)->pluck('room_id')->map(fn ($id) => (int) $id)->unique()->sort()->values()->all();

        // 1. Lock first (see class docblock).
        $rooms = Room::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');

        $inactive = $rooms->filter(fn (Room $r) => ! $r->is_active && ! in_array($r->id, $alreadyInBooking, true));
        if ($inactive->isNotEmpty()) {
            throw new BookingConflictException($inactive->pluck('number')->all(), 'inactive');
        }

        // 2. Overlap check while holding the locks.
        $bookedIds = $this->bookedRoomIds($checkIn, $checkOut, $except);
        $conflicts = $rooms->only($bookedIds);
        if ($conflicts->isNotEmpty()) {
            throw new BookingConflictException($conflicts->pluck('number')->values()->all());
        }

        return $rooms;
    }

    /** Run in a transaction; turn the DB-level night guard into a friendly conflict error. */
    private function transaction(callable $callback): mixed
    {
        try {
            return DB::transaction($callback);
        } catch (UniqueConstraintViolationException $e) {
            if (str_contains($e->getMessage(), 'booking_nights')) {
                throw new BookingConflictException([]);
            }
            throw $e;
        }
    }

    /** @param  Collection<int, Room>  $rooms */
    private function writeRoomsAndNights(Booking $booking, Collection $rooms, array $roomRequests): void
    {
        foreach ($roomRequests as $request) {
            $room = $rooms[(int) $request['room_id']];
            $bookingRoom = $booking->bookingRooms()->create(['room_id' => $room->id]);

            $nights = $this->rents->forMode($room, $booking->check_in, $booking->check_out, $request['rent_mode'] ?? RentCalculator::MODE_AUTO, isset($request['amount']) ? (int) $request['amount'] : null);

            foreach ($nights as $night) {
                $bookingRoom->nights()->create([
                    'night_date' => $night['date'],
                    'rent' => $night['rent'],
                    'is_weekend' => $night['is_weekend'],
                    'is_custom' => $night['is_custom'],
                ]);
            }
        }
    }

    private function writePersons(Booking $booking, array $persons): void
    {
        foreach ($persons as $person) {
            if (filled($person['name'] ?? null)) {
                $booking->persons()->create([
                    'name' => trim($person['name']),
                    'age' => filled($person['age'] ?? null) ? (int) $person['age'] : null,
                    'id_number' => filled($person['id_number'] ?? null) ? trim($person['id_number']) : null,
                ]);
            }
        }
    }

    /**
     * The guest picked from the phone search is updated; otherwise reuse a guest with the same phone AND name,
     * or create a new one (family members often share a phone, so phone alone is not enough).
     */
    private function resolveGuest(array $guest): Guest
    {
        $attributes = [
            'name' => trim($guest['name']),
            'phone' => Guest::normalizePhone($guest['phone']),
            'address' => filled($guest['address'] ?? null) ? trim($guest['address']) : null,
            'id_number' => filled($guest['id_number'] ?? null) ? trim($guest['id_number']) : null,
        ];

        $existing = filled($guest['id'] ?? null)
            ? Guest::query()->find($guest['id'])
            : Guest::query()->where('phone', $attributes['phone'])->where('name', $attributes['name'])->first();

        if ($existing) {
            // Don't wipe stored details with empty fields.
            $existing->update(array_filter($attributes, fn ($v) => $v !== null));

            return $existing;
        }

        return Guest::query()->create($attributes);
    }

    private function bookingAttributes(array $data): array
    {
        return [
            'check_in' => $data['check_in'],
            'check_out' => $data['check_out'],
            'adults' => (int) $data['adults'],
            'children' => (int) ($data['children'] ?? 0),
            'source' => $data['source'],
            'notes' => filled($data['notes'] ?? null) ? trim($data['notes']) : null,
        ];
    }

    /** Short before/after description for the activity log. */
    private function summary(Booking $booking): array
    {
        $booking->load('guest', 'bookingRooms.room');

        return [
            'guest' => $booking->guest->name.' ('.$booking->guest->phone.')',
            'check_in' => $booking->check_in->toDateString(),
            'check_out' => $booking->check_out->toDateString(),
            'rooms' => $booking->bookingRooms->map(fn ($br) => $br->room->number)->implode(', '),
            'adults' => $booking->adults,
            'children' => $booking->children,
            'total' => $booking->totalAmount(),
            'status' => $booking->status->value,
        ];
    }
}
