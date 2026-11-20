<?php

namespace App\Policies;

use App\Models\Room;
use App\Models\User;

/** Everyone sees rooms; only the owner sets them up and changes rents. */
class RoomPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->isOwner();
    }

    public function update(User $user, Room $room): bool
    {
        return $user->isOwner();
    }
}
