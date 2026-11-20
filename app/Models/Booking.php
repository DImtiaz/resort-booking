<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\BookingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

/**
 * @property CarbonImmutable $check_in
 * @property CarbonImmutable $check_out
 * @property BookingStatus $status
 * @property BookingSource $source
 */
#[Fillable([
    'booking_no', 'guest_id', 'check_in', 'check_out', 'adults', 'children',
    'source', 'status', 'notes', 'created_by', 'cancelled_at', 'cancelled_by',
])]
class Booking extends Model
{
    /** @use HasFactory<BookingFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'check_in' => DateOnly::class,
            'check_out' => DateOnly::class,
            'adults' => 'integer',
            'children' => 'integer',
            'status' => BookingStatus::class,
            'source' => BookingSource::class,
            'cancelled_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Booking numbers come from the auto-increment id: race-free when two people save at once.
        static::creating(function (Booking $booking) {
            $booking->booking_no ??= 'TMP-'.bin2hex(random_bytes(6));
        });
        static::created(function (Booking $booking) {
            if (str_starts_with($booking->booking_no, 'TMP-')) {
                $booking->booking_no = static::numberFor($booking->id);
                $booking->saveQuietly();
            }
        });

        // Cancelled → nights get active_flag NULL (free the rooms); confirmed again → 1.
        static::updated(function (Booking $booking) {
            if ($booking->wasChanged('status')) {
                $booking->syncNightFlags();
            }
        });

        // Bookings are hard-deleted (owner only). Keep a full snapshot in the activity log first.
        static::deleting(function (Booking $booking) {
            ActivityLog::query()->create([
                'user_id' => auth()->id(),
                'action' => 'deleted',
                'subject_type' => 'booking',
                'subject_id' => $booking->id,
                'booking_id' => $booking->id,
                'description' => "Booking {$booking->booking_no} deleted",
                'changes' => ['before' => $booking->snapshot(), 'after' => null],
            ]);
        });
    }

    /** @return BelongsTo<Guest, $this> */
    public function guest(): BelongsTo
    {
        return $this->belongsTo(Guest::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /** @return HasMany<BookingRoom, $this> */
    public function bookingRooms(): HasMany
    {
        return $this->hasMany(BookingRoom::class);
    }

    /** @return BelongsToMany<Room, $this> */
    public function rooms(): BelongsToMany
    {
        return $this->belongsToMany(Room::class, 'booking_rooms')->withTimestamps();
    }

    /** @return HasManyThrough<BookingNight, BookingRoom, $this> */
    public function nights(): HasManyThrough
    {
        return $this->hasManyThrough(BookingNight::class, BookingRoom::class);
    }

    /** @return HasMany<BookingPerson, $this> */
    public function persons(): HasMany
    {
        return $this->hasMany(BookingPerson::class);
    }

    /** @return HasMany<BookingPhoto, $this> */
    public function photos(): HasMany
    {
        return $this->hasMany(BookingPhoto::class);
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** Non-cancelled bookings — the ones that occupy rooms. */
    public function scopeActive(Builder $query): void
    {
        $query->where('status', '!=', BookingStatus::Cancelled->value);
    }

    /**
     * Bookings that overlap [from, to). Two stays overlap when
     * existing.check_in < new.check_out AND existing.check_out > new.check_in,
     * so a check-out on the same day as the next check-in is allowed.
     */
    public function scopeOverlapping(Builder $query, CarbonInterface|string $from, CarbonInterface|string $to): void
    {
        $query->where('check_in', '<', CarbonImmutable::parse($to)->toDateString())
            ->where('check_out', '>', CarbonImmutable::parse($from)->toDateString());
    }

    /** "HB-00042" for id 42. Ids are never reused, so neither are booking numbers. */
    public static function numberFor(int $id): string
    {
        return sprintf('HB-%05d', $id);
    }

    /**
     * Recompute active_flag on all nights from the booking status.
     * Restoring a cancelled booking throws a UniqueConstraintViolationException
     * if a room was re-booked meanwhile — the DB refuses the double booking.
     */
    public function syncNightFlags(): void
    {
        BookingNight::query()
            ->whereIn('booking_room_id', $this->bookingRooms()->select('id'))
            ->update(['active_flag' => $this->isCancelled() ? null : 1]);
    }

    /**
     * Everything needed to understand a booking after it is gone (stored in the activity log on delete).
     *
     * @return array<string, mixed>
     */
    public function snapshot(): array
    {
        $this->loadMissing(['guest', 'bookingRooms.room', 'bookingRooms.nights', 'persons', 'payments', 'photos']);

        return [
            'booking' => $this->only(['id', 'booking_no', 'adults', 'children', 'notes', 'created_by', 'cancelled_by'])
                + [
                    'check_in' => $this->check_in->toDateString(),
                    'check_out' => $this->check_out->toDateString(),
                    'status' => $this->status->value,
                    'source' => $this->source->value,
                    'created_at' => $this->created_at?->toDateTimeString(),
                ],
            'guest' => $this->guest?->only(['id', 'name', 'phone', 'address', 'id_number']),
            'rooms' => $this->bookingRooms->map(fn (BookingRoom $br) => [
                'room_id' => $br->room_id,
                'room' => $br->room?->number,
                'nights' => $br->nights->map(fn (BookingNight $n) => [
                    'date' => $n->night_date->toDateString(),
                    'rent' => $n->rent,
                    'is_custom' => $n->is_custom,
                ])->all(),
            ])->all(),
            'persons' => $this->persons->map->only(['name', 'age', 'id_number'])->all(),
            'payments' => $this->payments->map(fn (Payment $p) => [
                'amount' => $p->amount,
                'method' => $p->method->value,
                'paid_on' => $p->paid_on->toDateString(),
                'reference' => $p->reference,
                'received_by' => $p->received_by,
            ])->all(),
            'photos' => $this->photos->pluck('path')->all(),
            'total' => $this->totalAmount(),
            'paid' => $this->paidAmount(),
        ];
    }

    public function isCancelled(): bool
    {
        return $this->status === BookingStatus::Cancelled;
    }

    /** Number of nights per room. */
    public function nightCount(): int
    {
        return (int) $this->check_in->diffInDays($this->check_out);
    }

    /** Total rent for all rooms and nights (whole taka). */
    public function totalAmount(): int
    {
        return (int) $this->nights()->sum('booking_nights.rent');
    }

    public function paidAmount(): int
    {
        return (int) $this->payments()->sum('amount');
    }

    public function dueAmount(): int
    {
        return $this->totalAmount() - $this->paidAmount();
    }
}
