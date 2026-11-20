<?php

namespace App\Exceptions;

use RuntimeException;

/** Thrown when rooms are already booked (or disabled) for the requested dates. */
class BookingConflictException extends RuntimeException
{
    /** @param  list<string>  $roomNumbers */
    public function __construct(public readonly array $roomNumbers, public readonly string $reason = 'conflict')
    {
        parent::__construct(__($reason === 'inactive' ? 'bookings.room_inactive' : 'bookings.conflict', [
            'rooms' => implode(', ', $roomNumbers),
        ]));
    }
}
