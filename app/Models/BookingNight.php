<?php

namespace App\Models;

use App\Casts\DateOnly;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One night of one room in a booking, with the rent actually charged.
 *
 * room_id and active_flag exist for the DB-level double-booking guard:
 * UNIQUE (room_id, night_date, active_flag). They are filled automatically on create;
 * Booking keeps active_flag in sync when its status changes.
 */
#[Fillable(['booking_room_id', 'room_id', 'night_date', 'rent', 'is_weekend', 'is_custom', 'active_flag'])]
class BookingNight extends Model
{
    protected function casts(): array
    {
        return [
            'night_date' => DateOnly::class,
            'rent' => 'integer',
            'is_weekend' => 'boolean',
            'is_custom' => 'boolean',
            'active_flag' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (BookingNight $night) {
            $bookingRoom = $night->bookingRoom;
            $night->room_id ??= $bookingRoom->room_id;

            if (! array_key_exists('active_flag', $night->getAttributes())) {
                $night->active_flag = $bookingRoom->booking->isCancelled() ? null : 1;
            }
        });
    }

    /** @return BelongsTo<BookingRoom, $this> */
    public function bookingRoom(): BelongsTo
    {
        return $this->belongsTo(BookingRoom::class);
    }

    /** @return BelongsTo<Room, $this> */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }
}
