<?php

namespace App\Policies;

use App\Models\RentalBooking;
use App\Models\User;

class RentalBookingPolicy
{
    public function view(User $user, RentalBooking $booking): bool
    {
        return $user->isAdmin()
            || $booking->customer_id === $user->id
            || ($booking->owner && $booking->owner->user_id === $user->id);
    }

    public function actAsCustomer(User $user, RentalBooking $booking): bool
    {
        return $booking->customer_id === $user->id;
    }

    public function actAsOwner(User $user, RentalBooking $booking): bool
    {
        return $user->isAdmin() || ($booking->owner && $booking->owner->user_id === $user->id);
    }
}
