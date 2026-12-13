<?php

namespace App\Policies;

use App\Models\RentalVehicle;
use App\Models\User;

class RentalVehiclePolicy
{
    public function update(User $user, RentalVehicle $vehicle): bool
    {
        return $user->isAdmin() || ($vehicle->owner && $vehicle->owner->user_id === $user->id);
    }

    public function delete(User $user, RentalVehicle $vehicle): bool
    {
        return $this->update($user, $vehicle);
    }
}
