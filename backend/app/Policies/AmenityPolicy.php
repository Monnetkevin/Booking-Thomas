<?php

namespace App\Policies;

use App\Models\Amenity;
use App\Models\User;

/** Catalogue des équipements : administrateur actif seulement. */
class AmenityPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isActiveAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isActiveAdmin();
    }

    public function update(User $user, Amenity $amenity): bool
    {
        return $user->isActiveAdmin();
    }

    public function delete(User $user, Amenity $amenity): bool
    {
        return $user->isActiveAdmin();
    }
}
