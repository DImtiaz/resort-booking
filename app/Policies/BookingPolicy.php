<?php

namespace App\Policies;

use App\Models\Booking;
use App\Models\User;

/** Staff and owner run bookings day to day; only the owner deletes permanently. */
class BookingPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Booking $booking): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    /** Cancelled bookings are restored first, then edited. */
    public function update(User $user, Booking $booking): bool
    {
        return ! $booking->isCancelled();
    }

    public function restore(User $user, Booking $booking): bool
    {
        return $booking->isCancelled();
    }

    public function cancel(User $user, Booking $booking): bool
    {
        return ! $booking->isCancelled();
    }

    public function delete(User $user, Booking $booking): bool
    {
        return $user->isOwner();
    }
}
