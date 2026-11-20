<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One room inside a booking. Holds that room's per-night rents. */
#[Fillable(['booking_id', 'room_id'])]
class BookingRoom extends Model
{
    protected static function booted(): void
    {
        // Nights carry a copy of room_id for the unique guard; keep it in sync.
        static::updated(function (BookingRoom $bookingRoom) {
            if ($bookingRoom->wasChanged('room_id')) {
                $bookingRoom->nights()->update(['room_id' => $bookingRoom->room_id]);
            }
        });
    }

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /** @return BelongsTo<Room, $this> */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    /** @return HasMany<BookingNight, $this> */
    public function nights(): HasMany
    {
        return $this->hasMany(BookingNight::class)->orderBy('night_date');
    }

    public function totalAmount(): int
    {
        return (int) $this->nights()->sum('rent');
    }
}
