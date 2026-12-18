<?php

namespace App\Policies;

use App\Models\User;

/** Journal de sécurité : lu par le super admin seulement. */
class SecurityLogEntryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isActiveSuperAdmin();
    }
}
