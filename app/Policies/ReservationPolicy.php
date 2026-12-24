<?php

namespace App\Policies;

use App\Models\Reservation;
use App\Models\User;

class ReservationPolicy
{
    /**
     * Can the user browse reservations?
     */
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('reservations.view');
    }

    /**
     * Can the user view a single reservation?
     */
    public function view(User $user, Reservation $reservation): bool
    {
        return $user->hasPermission('reservations.view');
    }

    /**
     * Can the user hold stock?
     */
    public function create(User $user): bool
    {
        return $user->hasPermission('reservations.create');
    }

    /**
     * Can the user release a hold early?
     */
    public function release(User $user, Reservation $reservation): bool
    {
        return $user->hasPermission('reservations.release');
    }

    /**
     * Reservations change status; they are never edited or deleted.
     */
    public function update(User $user, Reservation $reservation): bool
    {
        return false;
    }

    public function delete(User $user, Reservation $reservation): bool
    {
        return false;
    }
}
