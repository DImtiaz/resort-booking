<?php

namespace App\Policies;

use App\Models\Payment;
use App\Models\User;

/** Anyone records payments; only the owner corrects or removes them. */
class PaymentPolicy
{
    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Payment $payment): bool
    {
        return $user->isOwner();
    }

    public function delete(User $user, Payment $payment): bool
    {
        return $user->isOwner();
    }
}
