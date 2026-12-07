<?php

namespace App\Policies;

use App\Models\User;

/** Journal d'audit : lu par le super admin, jamais modifié depuis l'API. */
class AuditLogPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isActiveSuperAdmin();
    }
}
