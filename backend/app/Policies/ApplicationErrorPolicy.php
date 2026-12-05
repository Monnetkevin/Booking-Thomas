<?php

namespace App\Policies;

use App\Models\User;

/** Erreurs du serveur : lues par le super admin seulement. */
class ApplicationErrorPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isActiveSuperAdmin();
    }
}
